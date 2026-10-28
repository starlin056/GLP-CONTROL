<?php

namespace App\Services\Payments;

use App\Contracts\PaymentGateway;
use App\Models\CheckoutOrder;
use Illuminate\Validation\ValidationException;

class PayPalGateway implements PaymentGateway
{
    public function __construct(private readonly PayPalApiClient $client) {}

    public function key(): string
    {
        return 'paypal';
    }

    public function available(): bool
    {
        return $this->client->available();
    }

    public function initiate(CheckoutOrder $order): array
    {
        if (! $this->available()) {
            throw ValidationException::withMessages([
                'payment_method' => 'PayPal no está configurado. Use transferencia bancaria.',
            ]);
        }

        return [
            'type' => 'redirect',
            'url' => route('checkout.paypal.show', [
                'checkoutOrder' => $order,
                'token' => $order->public_token,
            ]),
        ];
    }
}
