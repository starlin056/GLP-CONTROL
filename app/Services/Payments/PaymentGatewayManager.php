<?php

namespace App\Services\Payments;

use App\Contracts\PaymentGateway;
use InvalidArgumentException;

class PaymentGatewayManager
{
    /** @var array<string, PaymentGateway> */
    private array $gateways;

    public function __construct(BankTransferGateway $bankTransfer, CardNetGateway $cardNet, PayPalGateway $payPal)
    {
        $this->gateways = [
            $bankTransfer->key() => $bankTransfer,
            $cardNet->key() => $cardNet,
            $payPal->key() => $payPal,
        ];
    }

    public function gateway(string $key): PaymentGateway
    {
        return $this->gateways[$key] ?? throw new InvalidArgumentException("Pasarela no reconocida: {$key}");
    }

    /** @return array<string, bool> */
    public function availability(): array
    {
        return collect($this->gateways)->map(fn (PaymentGateway $gateway) => $gateway->available())->all();
    }
}
