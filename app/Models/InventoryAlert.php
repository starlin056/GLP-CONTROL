<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryAlert extends Model
{
    protected $fillable = [
        'tank_id', 'user_id', 'alert_type', 'alert_date', 'current_gallons',
        'reorder_point_gallons', 'minimum_reserve_gallons', 'sent_at',
    ];

    protected function casts(): array
    {
        return [
            'alert_date' => 'date',
            'current_gallons' => 'decimal:4',
            'reorder_point_gallons' => 'decimal:4',
            'minimum_reserve_gallons' => 'decimal:4',
            'sent_at' => 'datetime',
        ];
    }

    public function tank(): BelongsTo { return $this->belongsTo(Tank::class); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
}
