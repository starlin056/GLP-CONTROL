<?php

namespace App\Services\Payments;

use App\Models\CheckoutOrder;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PayPalCheckoutService
{
    public function __construct(
        private readonly PayPalApiClient $paypal,
        private readonly OrderActivationService $activation,
        private readonly CheckoutNotificationService $notifications,
    ) {}

    /** @return array{paypal_order_id: string, checkout_order_uuid: string, client_id: string} */
    public function createPayPalOrderForCheckout(CheckoutOrder $order): array
    {
        abort_unless($this->paypal->available(), 503, 'PayPal no está disponible.');

        $paypalOrder = $this->paypal->createOrder(
            (string) $order->uuid,
            (float) $order->total,
            (string) $order->currency,
            'Licencia GLP Control · '.$order->company_legal_name,
        );

        if ($paypalOrder['id'] === '') {
            throw ValidationException::withMessages(['paypal' => 'PayPal no devolvió un identificador de orden.']);
        }

        DB::transaction(function () use ($order, $paypalOrder): void {
            $locked = CheckoutOrder::lockForUpdate()->findOrFail($order->id);
            if ($locked->expires_at->isPast()) {
                throw ValidationException::withMessages(['order' => 'La orden expiró.']);
            }

            $payment = Payment::firstOrCreate(
                ['checkout_order_id' => $locked->id, 'provider' => 'paypal'],
                [
                    'provider_transaction_id' => $paypalOrder['id'],
                    'idempotency_key' => hash('sha256', $locked->uuid.'|paypal|create'),
                    'status' => 'pending',
                    'amount' => $locked->total,
                    'currency' => $locked->currency,
                    'metadata' => ['paypal_order_id' => $paypalOrder['id']],
                ],
            );

            $payment->update([
                'provider_transaction_id' => $paypalOrder['id'],
                'metadata' => array_merge($payment->metadata ?? [], ['paypal_order_id' => $paypalOrder['id']]),
            ]);
        });

        return [
            'paypal_order_id' => $paypalOrder['id'],
            'checkout_order_uuid' => (string) $order->uuid,
            'client_id' => $this->paypal->clientId(),
        ];
    }

    /** @return array{status: string, already_activated: bool} */
    public function captureAndActivate(CheckoutOrder $order, string $paypalOrderId, User $actor): array
    {
        abort_unless($this->paypal->available(), 503, 'PayPal no está disponible.');

        if ($order->payment_method !== 'paypal') {
            throw ValidationException::withMessages(['payment' => 'La orden no utiliza PayPal.']);
        }

        $payload = $this->paypal->captureOrder($paypalOrderId);
        $capture = $this->paypal->parseCapture($payload);

        if ($capture['status'] !== 'COMPLETED' || $capture['capture_id'] === '') {
            throw ValidationException::withMessages(['paypal' => 'PayPal no confirmó la captura del pago.']);
        }

        $payment = $order->payments()->where('provider', 'paypal')->latest('id')->first();
        $storedOrderId = (string) ($payment->metadata['paypal_order_id'] ?? '');
        if ($storedOrderId === '' || ! hash_equals($storedOrderId, $paypalOrderId)) {
            throw ValidationException::withMessages(['paypal' => 'La orden de PayPal no corresponde a este checkout.']);
        }
        if ($order->expires_at?->isPast()) {
            throw ValidationException::withMessages(['order' => 'La orden expiró antes de confirmar el pago.']);
        }
        $referenceId = (string) ($capture['reference_id'] ?? '');
        if ($referenceId !== '' && ! hash_equals($referenceId, (string) $order->uuid)) {
            throw ValidationException::withMessages(['paypal' => 'La referencia capturada no corresponde a la orden local.']);
        }

        $result = $this->activation->activatePayPalCapture(
            $order,
            $capture['capture_id'],
            $capture['amount'],
            $capture['currency'],
            $actor,
        );

        if (! $result['already_activated']) {
            try {
                $this->notifications->send($result['order'], 'payment_approved');
            } catch (\Throwable $exception) {
                report($exception);
            }
        }

        PaymentEvent::firstOrCreate(
            ['provider' => 'paypal', 'provider_event_id' => 'capture-request-'.$capture['capture_id']],
            [
                'checkout_order_id' => $order->id,
                'payment_id' => $order->payments()->where('provider', 'paypal')->latest('id')->value('id'),
                'event_type' => 'paypal.capture.request',
                'status' => 'processed',
                'payload_hash' => hash('sha256', $paypalOrderId),
                'payload' => ['paypal_order_id' => $paypalOrderId],
                'processed_at' => now(),
            ],
        );

        return [
            'status' => 'activated',
            'already_activated' => $result['already_activated'],
        ];
    }
}
