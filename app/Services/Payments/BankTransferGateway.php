<?php

namespace App\Services\Payments;

use App\Contracts\PaymentGateway;
use App\Models\CheckoutOrder;

class BankTransferGateway implements PaymentGateway
{
    public function __construct(private readonly PaymentConfiguration $configuration) {}

    public function key(): string
    {
        return 'bank_transfer';
    }

    public function available(): bool
    {
        return $this->configuration->bankTransferAvailable();
    }

    public function initiate(CheckoutOrder $order): array
    {
        return [
            'type' => 'redirect',
            'url' => route('checkout.show', [
                'checkoutOrder' => $order,
                'token' => $order->public_token,
            ]),
        ];
    }
}
