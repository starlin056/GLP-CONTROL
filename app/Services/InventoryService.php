<?php

namespace App\Services;

use App\Models\InventoryAdjustment;
use App\Models\InventoryMovement;
use App\Models\InventoryPurchase;
use App\Models\Tank;
use App\Models\TankReading;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventoryService
{
    public function recordManualReading(Tank $tank, User $user, array $data): TankReading
    {
        return DB::transaction(function () use ($tank, $user, $data) {
            $tank = Tank::whereKey($tank->id)->lockForUpdate()->firstOrFail();
            $volume = (float) $data['volume_gallons'];
            if ($volume > (float) $tank->operational_capacity_gallons) {
                throw ValidationException::withMessages([
                    'volume_gallons' => 'La lectura física no puede superar la capacidad operativa del tanque.',
                ]);
            }

            $theoretical = (float) $this->theoreticalGallons($tank);

            return TankReading::create([
                ...$data,
                'level_percent' => round(($volume / (float) $tank->operational_capacity_gallons) * 100, 4),
                'theoretical_gallons_at_reading' => $theoretical,
                'difference_gallons' => round($volume - $theoretical, 4),
                'tank_id' => $tank->id,
                'user_id' => $user->id,
                'source' => 'manual',
                'received_at' => now(),
            ]);
        });
    }

    public function receivePurchase(Tank $tank, User $user, array $data): InventoryPurchase
    {
        return DB::transaction(fn (): InventoryPurchase => InventoryPurchase::create([
            ...$data,
            'station_id' => $tank->station_id,
            'tank_id' => $tank->id,
            'user_id' => $user->id,
            'status' => 'draft',
            'received_at' => now(),
        ]));
    }

    public function adjust(Tank $tank, User $user, array $data): InventoryAdjustment
    {
        return DB::transaction(function () use ($tank, $user, $data) {
            $tank = Tank::whereKey($tank->id)->lockForUpdate()->firstOrFail();
            $quantity = (float) $data['quantity_gallons'];
            $result = (float) $this->theoreticalGallons($tank) + $quantity;

            if ($result < 0 || $result > (float) $tank->operational_capacity_gallons) {
                throw ValidationException::withMessages([
                    'quantity_gallons' => 'El ajuste dejaría el inventario fuera de los límites operativos del tanque.',
                ]);
            }

            $adjustment = InventoryAdjustment::create([
                ...$data,
                'station_id' => $tank->station_id,
                'tank_id' => $tank->id,
                'user_id' => $user->id,
                'status' => 'approved',
            ]);
            InventoryMovement::create([
                'station_id' => $tank->station_id,
                'tank_id' => $tank->id,
                'user_id' => $user->id,
                'type' => 'authorized_adjustment',
                'quantity_gallons' => $quantity,
                'reference_type' => InventoryAdjustment::class,
                'reference_id' => $adjustment->id,
                'idempotency_key' => 'adjustment:'.$adjustment->id,
                'observation' => $data['observation'],
            ]);

            return $adjustment;
        });
    }

    public function theoreticalGallons(Tank $tank): string
    {
        return (string) InventoryMovement::where('tank_id', $tank->id)
            ->selectRaw('COALESCE(SUM(quantity_gallons), 0) AS total')
            ->value('total');
    }

    public function replenishmentSnapshot(Tank $tank): array
    {
        $current = (float) $this->theoreticalGallons($tank);
        $capacity = max(0, (float) $tank->operational_capacity_gallons);
        $reserve = max(0, (float) $tank->minimum_reserve_gallons);
        $reorderPoint = min($capacity, max($capacity * 0.25, $reserve * 1.25));
        $status = $current <= $reserve ? 'critical' : ($current <= $reorderPoint ? 'low' : 'normal');

        return [
            'current_gallons' => $current,
            'operational_capacity_gallons' => $capacity,
            'minimum_reserve_gallons' => $reserve,
            'reorder_point_gallons' => $reorderPoint,
            'status' => $status,
            'level_percent' => $capacity > 0 ? min(100, max(0, ($current / $capacity) * 100)) : 0,
        ];
    }

    public function approvePurchase(InventoryPurchase $purchase, User $user, bool $allowSelfApproval = false): void
    {
        DB::transaction(function () use ($purchase, $user, $allowSelfApproval): void {
            $purchase = InventoryPurchase::whereKey($purchase->id)->lockForUpdate()->firstOrFail();

            if (! in_array($purchase->status, ['draft', 'pending_review'], true)) {
                throw ValidationException::withMessages(['purchase' => 'Solo se pueden aprobar compras pendientes.']);
            }
            if (! $allowSelfApproval && (int) $purchase->user_id === (int) $user->id) {
                throw ValidationException::withMessages(['purchase' => 'La compra debe ser aprobada por otro usuario autorizado.']);
            }

            $tank = Tank::whereKey($purchase->tank_id)->lockForUpdate()->firstOrFail();
            $currentGallons = (float) $this->theoreticalGallons($tank);
            $incomingGallons = (float) $purchase->gallons_received;
            $result = $currentGallons + $incomingGallons;

            if ($incomingGallons <= 0 || $result > (float) $tank->operational_capacity_gallons) {
                throw ValidationException::withMessages([
                    'purchase' => 'La compra excedería la capacidad operativa disponible del tanque.',
                ]);
            }

            $incomingCost = (float) ($purchase->total_cost
                ?: (($purchase->gallons_invoiced ?: $incomingGallons) * $purchase->unit_cost));
            $newAverage = $result > 0
                ? (($currentGallons * (float) $tank->average_cost_per_gallon + $incomingCost) / $result)
                : 0;

            InventoryMovement::create([
                'station_id' => $purchase->station_id,
                'tank_id' => $purchase->tank_id,
                'user_id' => $user->id,
                'type' => 'purchase_receipt',
                'quantity_gallons' => $incomingGallons,
                'unit_cost' => $incomingGallons > 0 ? $incomingCost / $incomingGallons : 0,
                'reference_type' => InventoryPurchase::class,
                'reference_id' => $purchase->id,
                'idempotency_key' => 'purchase:'.$purchase->id,
                'observation' => 'Entrada por compra aprobada '.$purchase->invoice_number,
            ]);
            $tank->update(['average_cost_per_gallon' => $newAverage]);
            $purchase->update([
                'status' => 'approved',
                'approved_by' => $user->id,
                'approved_at' => now(),
            ]);
        }, 3);
    }
}
