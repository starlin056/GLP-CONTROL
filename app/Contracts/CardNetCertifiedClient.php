<?php

namespace App\Contracts;

use App\Models\CheckoutOrder;

interface CardNetCertifiedClient
{
    /** @return array{type: string, url: string} */
    public function initiate(CheckoutOrder $order): array;
}
