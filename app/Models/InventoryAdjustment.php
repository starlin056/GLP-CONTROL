<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InventoryAdjustment extends Model
{
    protected $fillable = ['station_id', 'tank_id', 'user_id', 'quantity_gallons', 'reason', 'observation', 'status'];
    protected function casts(): array { return ['quantity_gallons' => 'decimal:4']; }
}
