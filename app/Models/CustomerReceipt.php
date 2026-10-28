<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class CustomerReceipt extends Model
{
    protected $fillable = [
        'company_id', 'station_id', 'customer_id', 'received_by', 'number', 'amount', 'unapplied_amount',
        'currency', 'payment_method', 'reference', 'status', 'received_at', 'idempotency_key',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'unapplied_amount' => 'decimal:2',
            'received_at' => 'datetime',
        ];
    }

    public function resolveRouteBinding($value, $field = null)
    {
        $receipt = static::query()->where($field ?? $this->getRouteKeyName(), $value)->firstOrFail();
        $user = auth()->user();
        abort_unless($user && (int) $receipt->company_id === (int) $user->company_id, 404);

        return $receipt;
    }

    public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }
    public function receiver(): BelongsTo { return $this->belongsTo(User::class, 'received_by'); }
    public function allocations(): HasMany { return $this->hasMany(ReceiptAllocation::class); }
    public function reversal(): HasOne { return $this->hasOne(ReceiptReversal::class); }
}
