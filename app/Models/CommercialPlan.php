<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CommercialPlan extends Model
{
    protected $fillable = [
        'code', 'name', 'price', 'currency', 'billing_period_days', 'description',
        'max_users', 'max_stations', 'max_fiscal_invoices', 'extra_fiscal_invoice_price', 'allow_overage', 'hard_max_fiscal_invoices',
        'features', 'annual_price', 'modules_configured', 'featured', 'active', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'billing_period_days' => 'integer',
            'max_users' => 'integer',
            'max_stations' => 'integer',
            'max_fiscal_invoices' => 'integer',
            'extra_fiscal_invoice_price' => 'decimal:2',
            'allow_overage' => 'boolean',
            'hard_max_fiscal_invoices' => 'integer',
            'features' => 'array',
            'annual_price' => 'decimal:2',
            'modules_configured' => 'boolean',
            'featured' => 'boolean',
            'active' => 'boolean',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'code';
    }

    public function orders(): HasMany
    {
        return $this->hasMany(CheckoutOrder::class);
    }

    public function modules(): BelongsToMany
    {
        return $this->belongsToMany(SystemModule::class, 'commercial_plan_module');
    }

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'commercial_plan_permission');
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(CompanySubscription::class);
    }

    public function monthlyDays(): int
    {
        $days = (int) ($this->billing_period_days ?: 30);

        return ($days >= 1 && $days <= 31) ? $days : 30;
    }

    public function listedAnnualPrice(): float
    {
        if ($this->annual_price !== null) {
            return (float) $this->annual_price;
        }

        return round((float) $this->price * 12 * 0.9, 2);
    }

    public static function daysForCycle(string $cycle, ?self $plan = null): int
    {
        return $cycle === 'annual' ? 365 : ($plan?->monthlyDays() ?? 30);
    }
}
