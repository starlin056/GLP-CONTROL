<?php

namespace App\Services\Payments;

use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class PayPalApiClient
{
    public function available(): bool
    {
        $config = config('payments.paypal');

        return (bool) ($config['enabled'] ?? false)
            && filled($config['client_id'] ?? null)
            && filled($config['client_secret'] ?? null);
    }

    public function clientId(): string
    {
        return (string) config('payments.paypal.client_id');
    }

    /** @return array{id: string, status: string} */
    public function createOrder(string $referenceId, float $amount, string $currency, string $description): array
    {
        $value = number_format($amount, 2, '.', '');
        $response = $this->request('post', '/v2/checkout/orders', [
            'intent' => 'CAPTURE',
            'purchase_units' => [[
                'reference_id' => $referenceId,
                'description' => mb_substr($description, 0, 127),
                'amount' => [
                    'currency_code' => strtoupper($currency),
                    'value' => $value,
                ],
            ]],
        ]);

        return [
            'id' => (string) ($response['id'] ?? ''),
            'status' => (string) ($response['status'] ?? ''),
        ];
    }

    /** @return array<string, mixed> */
    public function captureOrder(string $paypalOrderId): array
    {
        return $this->request('post', '/v2/checkout/orders/'.urlencode($paypalOrderId).'/capture', []);
    }

    /** @return array{capture_id: string, amount: float, currency: string, status: string} */
    public function parseCapture(array $payload): array
    {
        $unit = $payload['purchase_units'][0] ?? [];
        $capture = $unit['payments']['captures'][0] ?? [];
        $amount = $capture['amount'] ?? [];

        return [
            'capture_id' => (string) ($capture['id'] ?? ''),
            'amount' => (float) ($amount['value'] ?? 0),
            'currency' => strtoupper((string) ($amount['currency_code'] ?? '')),
            'status' => strtoupper((string) ($capture['status'] ?? '')),
            'reference_id' => (string) ($unit['reference_id'] ?? ''),
            'paypal_order_id' => (string) ($payload['id'] ?? ''),
        ];
    }

    /** @param array<string, string|null> $headers */
    public function verifyWebhookSignature(array $headers, array $event): bool
    {
        $webhookId = (string) config('payments.paypal.webhook_id');
        if ($webhookId === '' || ! $this->available()) {
            return false;
        }

        foreach (['auth_algo', 'cert_url', 'transmission_id', 'transmission_sig', 'transmission_time'] as $header) {
            if (blank($headers[$header] ?? null)) {
                return false;
            }
        }

        $response = $this->request('post', '/v1/notifications/verify-webhook-signature', [
            'auth_algo' => $headers['auth_algo'],
            'cert_url' => $headers['cert_url'],
            'transmission_id' => $headers['transmission_id'],
            'transmission_sig' => $headers['transmission_sig'],
            'transmission_time' => $headers['transmission_time'],
            'webhook_id' => $webhookId,
            'webhook_event' => $event,
        ]);

        return ($response['verification_status'] ?? '') === 'SUCCESS';
    }

    /** @param array<string, mixed> $body */
    private function request(string $method, string $path, array $body): array
    {
        $base = rtrim((string) config('payments.paypal.api_base'), '/');
        $token = $this->accessToken();

        try {
            $pending = Http::withToken($token)
                ->acceptJson()
                ->asJson()
                ->timeout((int) config('payments.paypal.timeout', 20));

            $response = $method === 'get'
                ? $pending->get($base.$path)->throw()
                : $pending->{$method}($base.$path, $body)->throw();
        } catch (RequestException $exception) {
            throw new RuntimeException('PayPal API error: '.$exception->getMessage(), 0, $exception);
        }

        return $response->json() ?? [];
    }

    private function accessToken(): string
    {
        $cacheKey = 'paypal_access_token_'.(config('payments.paypal.mode') === 'live' ? 'live' : 'sandbox');

        return Cache::remember($cacheKey, now()->addMinutes(50), function (): string {
            $base = rtrim((string) config('payments.paypal.api_base'), '/');
            $response = Http::asForm()
                ->withBasicAuth(
                    (string) config('payments.paypal.client_id'),
                    (string) config('payments.paypal.client_secret'),
                )
                ->acceptJson()
                ->timeout((int) config('payments.paypal.timeout', 20))
                ->post($base.'/v1/oauth2/token', ['grant_type' => 'client_credentials'])
                ->throw();

            $token = (string) ($response->json('access_token') ?? '');
            if ($token === '') {
                throw new RuntimeException('PayPal no devolvió access_token.');
            }

            return $token;
        });
    }
}
