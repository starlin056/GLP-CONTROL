<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryMovement extends Model
{
    protected $fillable = ['station_id', 'tank_id', 'user_id', 'type', 'quantity_gallons', 'unit_cost', 'reference_type', 'reference_id', 'idempotency_key', 'observation'];
    protected function casts(): array { return ['quantity_gallons' => 'decimal:4', 'unit_cost' => 'decimal:4']; }
    public function tank(): BelongsTo { return $this->belongsTo(Tank::class); }
    public function station(): BelongsTo { return $this->belongsTo(Station::class); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
}
