<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class CheckoutOrder extends Model
{
    protected $fillable = [
        'uuid', 'public_token', 'request_ip_hash', 'commercial_plan_id', 'company_id', 'user_id',
        'customer_name', 'customer_email', 'customer_phone', 'company_legal_name',
        'company_trade_name', 'company_tax_id', 'station_name', 'station_code',
        'payment_method', 'order_type', 'renewal_period', 'status', 'currency',
        'subtotal', 'tax', 'discount_amount', 'discount_percent', 'days_to_add', 'total',
        'fiscal_invoices_included', 'fiscal_invoices_used', 'fiscal_invoices_extra', 'fiscal_extra_amount',
        'plan_snapshot', 'expires_at', 'paid_at', 'activated_at', 'notes',
    ];

    protected $hidden = ['public_token'];

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2',
            'tax' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'discount_percent' => 'decimal:2',
            'days_to_add' => 'integer',
            'total' => 'decimal:2',
            'fiscal_invoices_included' => 'integer',
            'fiscal_invoices_used' => 'integer',
            'fiscal_invoices_extra' => 'integer',
            'fiscal_extra_amount' => 'decimal:2',
            'plan_snapshot' => 'array',
            'expires_at' => 'datetime',
            'paid_at' => 'datetime',
            'activated_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(CommercialPlan::class, 'commercial_plan_id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function administrator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function bankTransfers(): HasMany
    {
        return $this->hasMany(BankTransferSubmission::class);
    }

    public function license(): HasOne
    {
        return $this->hasOne(License::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(PaymentEvent::class);
    }

    public function hasValidPublicToken(?string $token): bool
    {
        return is_string($token) && hash_equals($this->public_token, $token);
    }
}
