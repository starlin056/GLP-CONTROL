<?php

namespace App\Services\Payments;

use App\Models\CheckoutOrder;
use App\Models\License;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FinancialIncidentService
{
    private const ORDER_STATUSES = [
        'refunded' => 'refunded',
        'chargeback' => 'disputed',
        'reversed' => 'reversed',
    ];

    /**
     * @return array{order: CheckoutOrder, payment: Payment, license: ?License, already_recorded: bool}
     */
    public function record(CheckoutOrder $checkoutOrder, User $master, string $action, string $notes): array
    {
        if (! array_key_exists($action, self::ORDER_STATUSES)) {
            throw ValidationException::withMessages(['action' => 'La incidencia financiera seleccionada no es válida.']);
        }

        return DB::transaction(function () use ($checkoutOrder, $master, $action, $notes): array {
            $order = CheckoutOrder::lockForUpdate()->findOrFail($checkoutOrder->id);
            $targetOrderStatus = self::ORDER_STATUSES[$action];
            $payment = $order->payments()->latest('id')->lockForUpdate()->firstOrFail();
            $license = License::where('checkout_order_id', $order->id)->lockForUpdate()->first();

            if ($order->status === $targetOrderStatus && $payment->status === $action) {
                return compact('order', 'payment', 'license') + ['already_recorded' => true];
            }

            if ($order->status !== 'activated' || $payment->status !== 'paid') {
                throw ValidationException::withMessages([
                    'action' => 'Solo se puede registrar una incidencia sobre una orden activada y pagada.',
                ]);
            }

            $incident = [
                'type' => $action,
                'notes' => $notes,
                'recorded_by' => $master->id,
                'recorded_at' => now()->toIso8601String(),
            ];
            $metadata = $payment->metadata ?? [];
            $metadata['financial_incident'] = $incident;

            $payment->update([
                'status' => $action,
                'refunded_at' => $action === 'refunded' ? now() : null,
                'metadata' => $metadata,
            ]);
            $order->update([
                'status' => $targetOrderStatus,
                'notes' => trim(implode("\n", array_filter([
                    $order->notes,
                    strtoupper($action).': '.$notes,
                ]))),
            ]);
            if ($license) {
                $license->update([
                    'status' => 'suspended',
                    'notes' => trim(implode("\n", array_filter([
                        $license->notes,
                        'Suspendida por '.str_replace('_', ' ', $action).': '.$notes,
                    ]))),
                ]);
            }

            $eventId = 'manual-'.$action.'-'.$payment->id;
            PaymentEvent::firstOrCreate(
                ['provider_event_id' => $eventId],
                [
                    'checkout_order_id' => $order->id,
                    'payment_id' => $payment->id,
                    'provider' => $payment->provider,
                    'event_type' => 'payment.'.$action,
                    'status' => 'processed',
                    'payload_hash' => hash('sha256', $eventId.'|'.$notes),
                    'payload' => $incident,
                    'processed_at' => now(),
                ],
            );

            return [
                'order' => $order->fresh(),
                'payment' => $payment->fresh(),
                'license' => $license?->fresh(),
                'already_recorded' => false,
            ];
        });
    }
}
