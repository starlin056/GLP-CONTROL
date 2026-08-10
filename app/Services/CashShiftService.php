<?php

namespace App\Services;

use App\Models\CashMovement;
use App\Models\CashShift;
use App\Models\Dispenser;
use App\Models\DispenserShiftReading;
use App\Models\Station;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CashShiftService
{
    public const RECONCILIATION_CHANNELS = ['cash', 'card', 'bonogas', 'transfer', 'cheque'];

    public function open(Station $station, User $user, array $data): CashShift
    {
        return DB::transaction(function () use ($station, $user, $data) {
            Station::whereKey($station->id)->lockForUpdate()->firstOrFail();
            $exists = CashShift::where('station_id', $station->id)
                ->whereIn('status', ['open', 'pending_approval'])->lockForUpdate()->exists();
            if ($exists) {
                throw ValidationException::withMessages(['opening_cash' => 'Ya existe un turno abierto o pendiente de aprobación en esta estación.']);
            }

            $dispensers = Dispenser::where('station_id', $station->id)
                ->where('status', 'available')->orderBy('code')->lockForUpdate()->get();
            if ($dispensers->isEmpty()) {
                throw ValidationException::withMessages(['readings' => 'No hay mangueras disponibles para abrir el turno.']);
            }

            $readings = collect($data['readings'] ?? []);
            foreach ($dispensers as $dispenser) {
                $value = $readings->get((string) $dispenser->id, $readings->get($dispenser->id));
                if ($value === null || (float) $value < (float) $dispenser->current_totalizer_gallons) {
                    throw ValidationException::withMessages([
                        "readings.{$dispenser->id}" => "La apertura de {$dispenser->code} no puede ser menor que su último totalizador.",
                    ]);
                }
            }

            $shift = CashShift::create([
                'station_id' => $station->id,
                'opened_by' => $user->id,
                'shift_number' => 'TMP-'.Str::random(20),
                'opened_at' => now(),
                'opening_cash' => $data['opening_cash'],
                'opening_notes' => $data['opening_notes'] ?? null,
                'status' => 'open',
            ]);
            $shift->update(['shift_number' => 'T-'.now()->format('Ymd').'-'.str_pad((string) $shift->id, 5, '0', STR_PAD_LEFT)]);

            foreach ($dispensers as $dispenser) {
                $opening = (float) ($readings->get((string) $dispenser->id, $readings->get($dispenser->id)));
                DispenserShiftReading::create([
                    'cash_shift_id' => $shift->id,
                    'dispenser_id' => $dispenser->id,
                    'opened_by' => $user->id,
                    'opening_totalizer' => $opening,
                    'opened_at' => now(),
                ]);
                $dispenser->update(['current_totalizer_gallons' => $opening]);
            }

            return $shift->fresh(['readings.dispenser', 'opener']);
        });
    }

    public function addManualMovement(CashShift $shift, User $user, array $data): CashMovement
    {
        return DB::transaction(function () use ($shift, $user, $data) {
            $shift = CashShift::whereKey($shift->id)->lockForUpdate()->firstOrFail();
            if ($shift->status !== 'open') {
                throw ValidationException::withMessages(['amount' => 'Solo se permiten movimientos en un turno abierto.']);
            }

            return CashMovement::create([
                'station_id' => $shift->station_id,
                'cash_shift_id' => $shift->id,
                'user_id' => $user->id,
                'type' => $data['type'],
                'direction' => $data['type'] === 'income' ? 'in' : 'out',
                'payment_method' => 'cash',
                'amount' => $data['amount'],
                'idempotency_key' => 'manual:'.Str::uuid(),
                'description' => $data['description'],
            ]);
        });
    }

    public function submitClose(CashShift $shift, User $user, array $data): CashShift
    {
        return DB::transaction(function () use ($shift, $user, $data) {
            $shift = CashShift::whereKey($shift->id)->lockForUpdate()->firstOrFail();
            if ($shift->status !== 'open') {
                throw ValidationException::withMessages(['counted_cash' => 'El turno ya no está abierto.']);
            }

            $readings = collect($data['readings'] ?? []);
            $allowMeterReset = filter_var($data['meter_reset'] ?? false, FILTER_VALIDATE_BOOLEAN)
                && ($user->is_master || in_array($user->roleSlug(), ['owner', 'admin'], true));
            $shiftReadings = $shift->readings()->with('dispenser')->lockForUpdate()->get();
            foreach ($shiftReadings as $reading) {
                $closing = $readings->get((string) $reading->dispenser_id, $readings->get($reading->dispenser_id));
                $registeredGallons = round((float) $shift->sales()->where('dispenser_id', $reading->dispenser_id)->where('status', 'completed')->sum('gallons'), 4);
                if ($closing === null || ((float) $closing < (float) $reading->opening_totalizer && ! $allowMeterReset)) {
                    throw ValidationException::withMessages([
                        "readings.{$reading->dispenser_id}" => "El cierre de {$reading->dispenser->code} no puede ser menor que la apertura.",
                    ]);
                }

                $meterGallons = (float) $closing < (float) $reading->opening_totalizer
                    ? $registeredGallons
                    : round((float) $closing - (float) $reading->opening_totalizer, 4);
                $reading->update([
                    'closed_by' => $user->id,
                    'closing_totalizer' => $closing,
                    'meter_gallons' => $meterGallons,
                    'registered_gallons' => $registeredGallons,
                    'difference_gallons' => round($meterGallons - $registeredGallons, 4),
                    'closed_at' => now(),
                ]);
                $reading->dispenser->update(['current_totalizer_gallons' => $closing]);
            }

            $movementTotals = $shift->cashMovements()
                ->selectRaw("payment_method, SUM(CASE WHEN direction = 'in' THEN amount ELSE -amount END) AS net_amount")
                ->groupBy('payment_method')
                ->pluck('net_amount', 'payment_method');
            $expectedPayments = [];
            $countedPayments = [];
            $paymentDifferences = [];
            $submittedCounts = $data['counted_payments'] ?? [];

            foreach (self::RECONCILIATION_CHANNELS as $method) {
                $expectedMethod = round((float) ($movementTotals[$method] ?? 0), 2);
                if ($method === 'cash') {
                    $expectedMethod = round((float) $shift->opening_cash + $expectedMethod, 2);
                }
                if ($expectedMethod > 0 && ! array_key_exists($method, $submittedCounts)) {
                    throw ValidationException::withMessages([
                        "counted_payments.{$method}" => 'Debe registrar el total contado o verificado para este método de pago.',
                    ]);
                }

                $countedMethod = round((float) ($submittedCounts[$method] ?? 0), 2);
                $expectedPayments[$method] = $expectedMethod;
                $countedPayments[$method] = $countedMethod;
                $paymentDifferences[$method] = round($countedMethod - $expectedMethod, 2);
            }

            $expected = $expectedPayments['cash'];
            $counted = $countedPayments['cash'];
            $expectedReconciliationTotal = round(array_sum($expectedPayments), 2);
            $countedReconciliationTotal = round(array_sum($countedPayments), 2);

            $shift->update([
                'submitted_by' => $user->id,
                'submitted_at' => now(),
                'expected_cash' => $expected,
                'counted_cash' => $counted,
                'cash_difference' => round($counted - $expected, 2),
                'expected_payment_totals' => $expectedPayments,
                'counted_payment_totals' => $countedPayments,
                'payment_differences' => $paymentDifferences,
                'expected_reconciliation_total' => $expectedReconciliationTotal,
                'counted_reconciliation_total' => $countedReconciliationTotal,
                'reconciliation_difference' => round($countedReconciliationTotal - $expectedReconciliationTotal, 2),
                'closing_notes' => $data['closing_notes'] ?? null,
                'status' => 'pending_approval',
            ]);

            return $shift->fresh(['readings.dispenser', 'sales', 'cashMovements', 'submitter']);
        });
    }

    public function approveClose(CashShift $shift, User $user, bool $allowSelfApproval = false): CashShift
    {
        return DB::transaction(function () use ($shift, $user, $allowSelfApproval) {
            $shift = CashShift::whereKey($shift->id)->lockForUpdate()->firstOrFail();
            if ($shift->status !== 'pending_approval') {
                throw ValidationException::withMessages(['shift' => 'El turno no está pendiente de aprobación.']);
            }

            if (! $allowSelfApproval && ((int) $shift->opened_by === (int) $user->id || (int) $shift->submitted_by === (int) $user->id)) {
                throw ValidationException::withMessages([
                    'shift' => 'El usuario que abrió o cuadró el turno no puede aprobar su propio cierre.',
                ]);
            }

            $shift->update(['approved_by' => $user->id, 'closed_at' => now(), 'status' => 'closed']);
            return $shift->fresh(['approver']);
        });
    }
}
