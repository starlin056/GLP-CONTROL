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

        try {
            $accountNumber = $setting->account_number ?: ($fallback['account_number'] ?? null);
        } catch (\Throwable) {
            $accountNumber = $fallback['account_number'] ?? null;
        }

        try {
            $identity = $setting->identity ?: ($fallback['identity'] ?? null);
        } catch (\Throwable) {
            $identity = $fallback['identity'] ?? null;
        }

        return [
            'enabled' => $setting->bank_transfer_enabled,
            'bank_name' => $setting->bank_name ?: ($fallback['bank_name'] ?? null),
            'account_holder' => $setting->account_holder ?: ($fallback['account_holder'] ?? null),
            'account_type' => $setting->account_type ?: ($fallback['account_type'] ?? null),
            'account_number' => $accountNumber,
            'identity' => $identity,
            'phone' => $setting->phone ?: ($fallback['phone'] ?? null),
            'email' => $setting->email ?: ($fallback['email'] ?? null),
            'instructions' => $setting->instructions ?: ($fallback['instructions'] ?? null),
        ];
    }

    public function bankTransferAvailable(): bool
    {
        return (bool) ($this->bankTransfer()['enabled'] ?? false);
    }

    public function payPalAvailable(): bool
    {
        return app(PayPalApiClient::class)->available();
    }
}
