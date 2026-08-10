<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CashShift extends Model
{
    protected $fillable = [
        'station_id', 'opened_by', 'submitted_by', 'approved_by', 'shift_number',
        'opened_at', 'submitted_at', 'closed_at', 'opening_cash', 'expected_cash',
        'counted_cash', 'cash_difference', 'status', 'opening_notes', 'closing_notes',
        'expected_payment_totals', 'counted_payment_totals', 'payment_differences',
        'expected_reconciliation_total', 'counted_reconciliation_total', 'reconciliation_difference',
    ];

    protected function casts(): array
    {
        return [
            'opened_at' => 'datetime', 'submitted_at' => 'datetime', 'closed_at' => 'datetime',
            'opening_cash' => 'decimal:2', 'expected_cash' => 'decimal:2',
            'counted_cash' => 'decimal:2', 'cash_difference' => 'decimal:2',
            'expected_payment_totals' => 'array', 'counted_payment_totals' => 'array',
            'payment_differences' => 'array',
            'expected_reconciliation_total' => 'decimal:2',
            'counted_reconciliation_total' => 'decimal:2',
            'reconciliation_difference' => 'decimal:2',
        ];
    }

    public function station(): BelongsTo { return $this->belongsTo(Station::class); }
    public function opener(): BelongsTo { return $this->belongsTo(User::class, 'opened_by'); }
    public function submitter(): BelongsTo { return $this->belongsTo(User::class, 'submitted_by'); }
    public function approver(): BelongsTo { return $this->belongsTo(User::class, 'approved_by'); }
    public function readings(): HasMany { return $this->hasMany(DispenserShiftReading::class); }
    public function sales(): HasMany { return $this->hasMany(Sale::class); }
    public function cashMovements(): HasMany { return $this->hasMany(CashMovement::class); }
}
