<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReceivableMovement extends Model
{
    public $timestamps = false;

    protected $fillable = ['receivable_id', 'type', 'amount', 'idempotency_key', 'metadata', 'created_at'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'metadata' => 'array', 'created_at' => 'datetime'];
    }

    public function receivable(): BelongsTo { return $this->belongsTo(Receivable::class); }
}
