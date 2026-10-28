<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentSetting extends Model
{
    protected $fillable = [
        'bank_transfer_enabled', 'bank_name', 'account_holder', 'account_type',
        'account_number', 'identity', 'phone', 'email', 'instructions', 'cardnet_requested',
        'cardnet_status', 'cardnet_notes', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'bank_transfer_enabled' => 'boolean',
            'account_number' => 'encrypted',
            'identity' => 'encrypted',
            'cardnet_requested' => 'boolean',
        ];
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
