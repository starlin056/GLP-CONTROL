<?php

namespace App\Services;

use App\Support\Money;
use Illuminate\Validation\ValidationException;

class PricingTaxService
{
    public function line(string|int|float $quantity, string|int|float $unitPrice, string|int|float $discount = 0, string|int|float $taxRate = 0): array
    {
        if (Money::cmp($quantity, '0', 4) <= 0) {
            throw ValidationException::withMessages(['items' => 'La cantidad debe ser mayor que cero.']);
        }
        if (Money::cmp($unitPrice, '0', 4) < 0 || Money::cmp($discount, '0') < 0 || Money::cmp($taxRate, '0') < 0) {
            throw ValidationException::withMessages(['items' => 'Precio, descuento e impuesto no pueden ser negativos.']);
        }

        $gross = Money::mul($quantity, $unitPrice);
        if (Money::cmp($discount, $gross) > 0) {
            throw ValidationException::withMessages(['items' => 'El descuento no puede superar el importe de la partida.']);
        }
        $net = Money::sub($gross, $discount);
        $tax = Money::percent($net, $taxRate);

        return [
            'net' => $net,
            'tax' => $tax,
            'total' => Money::add($net, $tax),
        ];
    }

    public function summarize(array $lines): array
    {
        $subtotal = '0.00';
        $discount = '0.00';
        $tax = '0.00';
        $total = '0.00';
        foreach ($lines as $line) {
            $subtotal = Money::add($subtotal, $line['net']);
            $discount = Money::add($discount, $line['discount'] ?? '0.00');
            $tax = Money::add($tax, $line['tax']);
            $total = Money::add($total, $line['total']);
        }

        return compact('subtotal', 'discount', 'tax', 'total');
    }
}
