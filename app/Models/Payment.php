<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Payment extends Model
{
    protected $fillable = [
        'checkout_order_id', 'provider', 'provider_transaction_id', 'idempotency_key',
        'status', 'amount', 'currency', 'authorization_code', 'card_brand',
        'card_last_four', 'paid_at', 'refunded_at', 'metadata',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'paid_at' => 'datetime',
            'refunded_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(CheckoutOrder::class, 'checkout_order_id');
    }

    public function bankTransfer(): HasOne
    {
        return $this->hasOne(BankTransferSubmission::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(PaymentEvent::class);
    }
}
