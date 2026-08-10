<?php

namespace App\Services\Payments;

use App\Contracts\PaymentGateway;
use App\Contracts\CardNetCertifiedClient;
use App\Models\CheckoutOrder;
use Illuminate\Validation\ValidationException;

class CardNetGateway implements PaymentGateway
{
    public function key(): string
    {
        return 'cardnet';
    }

    public function available(): bool
    {
        $config = config('payments.cardnet');

        return app()->bound(CardNetCertifiedClient::class)
            && (bool) ($config['enabled'] ?? false)
            && (bool) ($config['certified'] ?? false)
            && (bool) ($config['integration_ready'] ?? false)
            && filled($config['merchant_id'] ?? null)
            && filled($config['terminal_id'] ?? null)
            && filled($config['endpoint'] ?? null)
            && filled($config['api_key'] ?? null)
            && filled($config['webhook_secret'] ?? null);
    }

    public function initiate(CheckoutOrder $order): array
    {
        if (! $this->available()) {
            throw ValidationException::withMessages([
                'payment_method' => 'CardNET estará disponible cuando finalice la afiliación y certificación del comercio. Puede completar el pago mediante transferencia bancaria.',
            ]);
        }

        return app(CardNetCertifiedClient::class)->initiate($order);
    }
}
