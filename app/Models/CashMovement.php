<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class CashMovement extends Model
{
    protected $fillable = [
        'station_id', 'cash_shift_id', 'user_id', 'type', 'direction', 'payment_method', 'payment_reference',
        'amount', 'reference_type', 'reference_id', 'idempotency_key', 'description',
    ];

    protected function casts(): array { return ['amount' => 'decimal:2']; }

    public function station(): BelongsTo { return $this->belongsTo(Station::class); }
    public function shift(): BelongsTo { return $this->belongsTo(CashShift::class, 'cash_shift_id'); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function reference(): MorphTo { return $this->morphTo(); }
}
