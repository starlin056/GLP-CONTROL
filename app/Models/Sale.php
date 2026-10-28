<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Sale extends Model
{
    protected $fillable = [
        'station_id', 'tank_id', 'cash_shift_id', 'dispenser_id', 'operator_id', 'cashier_id', 'customer_id',
        'invoice_id', 'sale_number', 'idempotency_key', 'gallons', 'unit_price', 'subtotal', 'tax_rate', 'tax',
        'total', 'cost_per_gallon', 'total_cost', 'payment_method', 'payment_reference', 'amount_received',
        'change_due', 'customer_name', 'customer_tax_id', 'customer_type', 'status', 'sold_at', 'voided_at',
        'customer_tax_profile_id', 'customer_address', 'customer_trade_name', 'customer_tax_status',
        'voided_by', 'void_reason',
    ];

    protected function casts(): array
    {
        return [
            'gallons' => 'decimal:4', 'unit_price' => 'decimal:4', 'subtotal' => 'decimal:2',
            'tax_rate' => 'decimal:2', 'tax' => 'decimal:2', 'total' => 'decimal:2',
            'cost_per_gallon' => 'decimal:4', 'total_cost' => 'decimal:2',
            'amount_received' => 'decimal:2', 'change_due' => 'decimal:2',
            'sold_at' => 'datetime', 'voided_at' => 'datetime',
        ];
    }

    public function station(): BelongsTo { return $this->belongsTo(Station::class); }
    public function tank(): BelongsTo { return $this->belongsTo(Tank::class); }
    public function shift(): BelongsTo { return $this->belongsTo(CashShift::class, 'cash_shift_id'); }
    public function dispenser(): BelongsTo { return $this->belongsTo(Dispenser::class); }
    public function operator(): BelongsTo { return $this->belongsTo(User::class, 'operator_id'); }
    public function cashier(): BelongsTo { return $this->belongsTo(User::class, 'cashier_id'); }
    public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }
    public function items(): HasMany { return $this->hasMany(SaleItem::class); }
    public function invoice(): BelongsTo { return $this->belongsTo(Invoice::class); }
    public function voider(): BelongsTo { return $this->belongsTo(User::class, 'voided_by'); }
    public function cashMovements(): MorphMany { return $this->morphMany(CashMovement::class, 'reference'); }
    public function voidRequests(): HasMany { return $this->hasMany(SaleVoidRequest::class); }
    public function customerTaxProfile(): BelongsTo { return $this->belongsTo(CustomerTaxProfile::class); }
}
