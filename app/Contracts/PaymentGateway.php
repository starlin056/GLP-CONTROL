<?php

namespace App\Contracts;

use App\Models\CheckoutOrder;

interface PaymentGateway
{
    public function key(): string;

    public function available(): bool;

    /** @return array{type:string,url?:string,message?:string} */
    public function initiate(CheckoutOrder $order): array;
}
