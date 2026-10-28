<?php

namespace App\Http\Controllers;

use App\Models\CheckoutOrder;
use App\Models\PaymentEvent;
use App\Models\User;
use App\Services\Payments\OrderActivationService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

class PayPalWebhookController extends Controller
{
    public function handle(Request $request, OrderActivationService $activation, \App\Services\Payments\PayPalApiClient $paypal): Response
    {
        $verified = $paypal->verifyWebhookSignature([
            'auth_algo' => $request->header('PAYPAL-AUTH-ALGO'),
            'cert_url' => $request->header('PAYPAL-CERT-URL'),
            'transmission_id' => $request->header('PAYPAL-TRANSMISSION-ID'),
            'transmission_sig' => $request->header('PAYPAL-TRANSMISSION-SIG'),
            'transmission_time' => $request->header('PAYPAL-TRANSMISSION-TIME'),
        ], $request->all());
        if (! $verified) {
            return response('Firma de PayPal inválida', 401);
        }

        $payload = $request->all();
        $eventType = (string) ($payload['event_type'] ?? '');
        $eventId = (string) ($payload['id'] ?? hash('sha256', $request->getContent()));

        if (PaymentEvent::where('provider', 'paypal')->where('provider_event_id', 'webhook-'.$eventId)->exists()) {
            return response('OK', 200);
        }

        PaymentEvent::create([
            'provider' => 'paypal',
            'provider_event_id' => 'webhook-'.$eventId,
            'event_type' => $eventType !== '' ? $eventType : 'webhook.received',
            'status' => 'received',
            'payload_hash' => hash('sha256', (string) $request->getContent()),
            'payload' => $payload,
        ]);

        if ($eventType !== 'PAYMENT.CAPTURE.COMPLETED') {
            return response('OK', 200);
        }

        $resource = $payload['resource'] ?? [];
        $captureId = (string) ($resource['id'] ?? '');
        $amountValue = (float) data_get($resource, 'amount.value', 0);
        $currency = strtoupper((string) data_get($resource, 'amount.currency_code', ''));

        if ($captureId === '' || PaymentEvent::where('provider', 'paypal')->where('provider_event_id', $captureId)->exists()) {
            return response('OK', 200);
        }

        $referenceId = (string) data_get($resource, 'custom_id', '');
        if ($referenceId === '') {
            $referenceId = (string) data_get($resource, 'invoice_id', '');
        }
        $paypalOrderId = (string) data_get($payload, 'resource.supplementary_data.related_ids.order_id', '');

        $order = null;
        if ($referenceId !== '') {
            $order = CheckoutOrder::query()->where('uuid', $referenceId)->where('payment_method', 'paypal')->first();
        }
        if (! $order && $paypalOrderId !== '') {
            $order = CheckoutOrder::query()
                ->where('payment_method', 'paypal')
                ->whereHas('payments', fn ($query) => $query->where('provider', 'paypal')->where('provider_transaction_id', $paypalOrderId))
                ->first();
        }

        if (! $order) {
            Log::warning('PayPal webhook sin orden coincidente', ['reference' => $referenceId, 'capture' => $captureId]);

            return response('Orden no encontrada', 422);
        }

        try {
            $actor = $order->administrator ?? User::where('is_master', true)->where('active', true)->firstOrFail();
            $activation->activatePayPalCapture($order, $captureId, $amountValue, $currency, $actor);
        } catch (\Throwable $exception) {
            Log::error('PayPal webhook no pudo activar orden', [
                'order' => $order->uuid,
                'message_hash' => hash('sha256', $exception->getMessage()),
            ]);

            return response('No se pudo activar la orden', 422);
        }

        return response('OK', 200);
    }
}
