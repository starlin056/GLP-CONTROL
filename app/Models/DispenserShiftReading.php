<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DispenserShiftReading extends Model
{
    protected $fillable = [
        'cash_shift_id', 'dispenser_id', 'opened_by', 'closed_by', 'opening_totalizer',
        'closing_totalizer', 'meter_gallons', 'registered_gallons', 'difference_gallons',
        'opened_at', 'closed_at',
    ];

    protected function casts(): array
    {
        return [
            'opening_totalizer' => 'decimal:4', 'closing_totalizer' => 'decimal:4',
            'meter_gallons' => 'decimal:4', 'registered_gallons' => 'decimal:4',
            'difference_gallons' => 'decimal:4', 'opened_at' => 'datetime', 'closed_at' => 'datetime',
        ];
    }

    public function shift(): BelongsTo { return $this->belongsTo(CashShift::class, 'cash_shift_id'); }
    public function dispenser(): BelongsTo { return $this->belongsTo(Dispenser::class); }
    public function opener(): BelongsTo { return $this->belongsTo(User::class, 'opened_by'); }
    public function closer(): BelongsTo { return $this->belongsTo(User::class, 'closed_by'); }
}
