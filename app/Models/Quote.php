<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Quote extends Model
{
    protected $fillable = [
        'company_id', 'station_id', 'customer_id', 'created_by', 'number', 'status', 'issued_on', 'valid_until',
        'currency', 'payment_terms', 'credit_days', 'notes', 'conditions', 'subtotal', 'discount_total', 'tax_total',
        'total', 'invoice_id', 'sale_id', 'idempotency_key',
    ];

    protected function casts(): array
    {
        return [
            'issued_on' => 'date', 'valid_until' => 'date', 'credit_days' => 'integer',
            'subtotal' => 'decimal:2', 'discount_total' => 'decimal:2', 'tax_total' => 'decimal:2', 'total' => 'decimal:2',
        ];
    }

    public function resolveRouteBinding($value, $field = null)
    {
        $quote = static::query()->where($field ?? $this->getRouteKeyName(), $value)->firstOrFail();
        $user = auth()->user();
        abort_unless($user && (int) $quote->company_id === (int) $user->company_id, 404);

        return $quote;
    }

    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
    public function station(): BelongsTo { return $this->belongsTo(Station::class); }
    public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }
    public function author(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function invoice(): BelongsTo { return $this->belongsTo(Invoice::class); }
    public function sale(): BelongsTo { return $this->belongsTo(Sale::class); }
    public function items(): HasMany { return $this->hasMany(QuoteItem::class); }
    public function histories(): HasMany { return $this->hasMany(QuoteStatusHistory::class); }
}
