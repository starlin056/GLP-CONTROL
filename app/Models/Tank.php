<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Tank extends Model
{
    protected $fillable = ['station_id', 'code', 'name', 'serial_number', 'manufacturer', 'model', 'nominal_capacity_gallons', 'operational_capacity_gallons', 'minimum_reserve_gallons', 'average_cost_per_gallon', 'meter_type', 'status'];
    protected function casts(): array { return ['nominal_capacity_gallons' => 'decimal:4', 'operational_capacity_gallons' => 'decimal:4', 'minimum_reserve_gallons' => 'decimal:4', 'average_cost_per_gallon' => 'decimal:4']; }
    public function station(): BelongsTo { return $this->belongsTo(Station::class); }
    public function dispensers(): HasMany { return $this->hasMany(Dispenser::class); }
    public function readings(): HasMany { return $this->hasMany(TankReading::class); }
    public function movements(): HasMany { return $this->hasMany(InventoryMovement::class); }
}
