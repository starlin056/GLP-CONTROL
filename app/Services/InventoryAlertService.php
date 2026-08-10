<?php

namespace App\Services;

use App\Models\InventoryAlert;
use App\Models\Tank;
use App\Models\User;
use App\Notifications\InventoryLevelNotification;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;

class InventoryAlertService
{
    public function __construct(private readonly InventoryService $inventory)
    {
    }

    public function sendForStation(?int $stationId = null): int
    {
        $tanks = Tank::query()
            ->with('station')
            ->where('status', 'active')
            ->when($stationId, fn ($query) => $query->where('station_id', $stationId))
            ->get();

        $sent = 0;
        foreach ($tanks as $tank) {
            $snapshot = $this->inventory->replenishmentSnapshot($tank);
            if ($snapshot['status'] === 'normal') {
                continue;
            }

            foreach ($this->recipients($tank) as $recipient) {
                $alreadySent = InventoryAlert::query()
                    ->where('tank_id', $tank->id)
                    ->where('user_id', $recipient->id)
                    ->where('alert_type', $snapshot['status'])
                    ->whereDate('alert_date', today())
                    ->exists();

                if ($alreadySent) {
                    continue;
                }

                try {
                    InventoryAlert::create([
                        'tank_id' => $tank->id,
                        'user_id' => $recipient->id,
                        'alert_type' => $snapshot['status'],
                        'alert_date' => today()->toDateString(),
                        'current_gallons' => $snapshot['current_gallons'],
                        'reorder_point_gallons' => $snapshot['reorder_point_gallons'],
                        'minimum_reserve_gallons' => $snapshot['minimum_reserve_gallons'],
                        'sent_at' => now(),
                    ]);
                } catch (UniqueConstraintViolationException) {
                    // Otro proceso pudo generar la misma alerta simultáneamente.
                    continue;
                }

                $recipient->notify(new InventoryLevelNotification(
                    $tank,
                    $snapshot['status'],
                    $snapshot['current_gallons'],
                    $snapshot['reorder_point_gallons'],
                    $snapshot['minimum_reserve_gallons'],
                ));
                $sent++;
            }
        }

        return $sent;
    }

    private function recipients(Tank $tank): Collection
    {
        return User::query()
            ->where('company_id', $tank->station->company_id)
            ->where('station_id', $tank->station_id)
            ->where('active', true)->get()
            ->filter(fn (User $user) => $user->can('inventory.view'))->values();
    }
}
