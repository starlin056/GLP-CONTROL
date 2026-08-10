<?php

namespace App\Services\Payments;

use App\Models\PaymentSetting;
use Illuminate\Support\Facades\Schema;

class PaymentConfiguration
{
    /** @return array<string, mixed> */
    public function bankTransfer(): array
    {
        $fallback = config('payments.bank_transfer');
        if (! Schema::hasTable('payment_settings')) {
            return $fallback;
        }

        $setting = PaymentSetting::first();
        if (! $setting) {
            return $fallback;
        }

        return [
            'enabled' => $setting->bank_transfer_enabled,
            'bank_name' => $setting->bank_name,
            'account_holder' => $setting->account_holder,
            'account_type' => $setting->account_type,
            'account_number' => $setting->account_number,
            'identity' => $setting->identity,
            'instructions' => $setting->instructions,
        ];
    }

    public function bankTransferAvailable(): bool
    {
        return (bool) ($this->bankTransfer()['enabled'] ?? false);
    }
}
