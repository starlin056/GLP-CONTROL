<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class License extends Model
{
    protected $fillable = [
        'company_id', 'commercial_plan_id', 'checkout_order_id', 'payment_id', 'name',
        'starts_at', 'ends_at', 'max_users', 'max_stations',
        'max_fiscal_invoices', 'extra_fiscal_invoice_price', 'allow_overage', 'hard_max_fiscal_invoices', 'fiscal_cycle_starts_at',
        'status', 'notes', 'created_by',
    ];
    protected function casts(): array {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'fiscal_cycle_starts_at' => 'datetime',
            'max_users' => 'integer',
            'max_stations' => 'integer',
            'max_fiscal_invoices' => 'integer',
            'extra_fiscal_invoice_price' => 'decimal:2',
            'allow_overage' => 'boolean',
            'hard_max_fiscal_invoices' => 'integer',
        ];
    }
    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function assignments(): HasMany { return $this->hasMany(LicenseAssignment::class); }
    public function stations(): BelongsToMany { return $this->belongsToMany(Station::class, 'license_station')->withPivot('status')->withTimestamps(); }
    public function commercialPlan(): BelongsTo { return $this->belongsTo(CommercialPlan::class); }
    public function checkoutOrder(): BelongsTo { return $this->belongsTo(CheckoutOrder::class); }
    public function payment(): BelongsTo { return $this->belongsTo(Payment::class); }
    public function isCurrentlyActive(): bool { return $this->status === 'active' && $this->starts_at?->lte(now()) && $this->ends_at?->gte(now()); }
}
