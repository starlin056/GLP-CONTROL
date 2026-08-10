<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TankReading extends Model
{
    protected $fillable = ['tank_id', 'user_id', 'measured_at', 'received_at', 'level_percent', 'volume_gallons', 'theoretical_gallons_at_reading', 'difference_gallons', 'temperature', 'source', 'quality', 'observation', 'external_id'];
    protected function casts(): array { return ['measured_at' => 'datetime', 'received_at' => 'datetime', 'level_percent' => 'decimal:4', 'volume_gallons' => 'decimal:4', 'theoretical_gallons_at_reading' => 'decimal:4', 'difference_gallons' => 'decimal:4', 'temperature' => 'decimal:3']; }
    public function tank(): BelongsTo { return $this->belongsTo(Tank::class); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
}
