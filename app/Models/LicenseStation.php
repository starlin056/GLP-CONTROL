<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LicenseStation extends Model
{
    protected $table = 'license_station';

    protected $fillable = ['license_id', 'station_id', 'status'];

    public function license(): BelongsTo { return $this->belongsTo(License::class); }
    public function station(): BelongsTo { return $this->belongsTo(Station::class); }
}
