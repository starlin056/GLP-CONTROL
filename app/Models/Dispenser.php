<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Dispenser extends Model
{
    protected $fillable = ['station_id', 'tank_id', 'code', 'brand', 'model', 'serial_number', 'hose_count', 'unit', 'mode', 'current_totalizer_gallons', 'last_calibrated_at', 'calibration_due_at', 'status'];
    protected function casts(): array { return ['current_totalizer_gallons' => 'decimal:4', 'last_calibrated_at' => 'date', 'calibration_due_at' => 'date']; }
    public function station(): BelongsTo { return $this->belongsTo(Station::class); }
    public function tank(): BelongsTo { return $this->belongsTo(Tank::class); }
    public function shiftReadings(): HasMany { return $this->hasMany(DispenserShiftReading::class); }
    public function sales(): HasMany { return $this->hasMany(Sale::class); }
}
