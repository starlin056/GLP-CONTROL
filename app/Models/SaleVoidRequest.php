<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SaleVoidRequest extends Model
{
    protected $fillable = [
        'sale_id', 'station_id', 'requested_by', 'reviewed_by', 'status',
        'authorization_method', 'reason', 'review_notes', 'requested_at', 'reviewed_at',
    ];

    protected function casts(): array
    {
        return ['requested_at' => 'datetime', 'reviewed_at' => 'datetime'];
    }

    public function sale(): BelongsTo { return $this->belongsTo(Sale::class); }
    public function requester(): BelongsTo { return $this->belongsTo(User::class, 'requested_by'); }
    public function reviewer(): BelongsTo { return $this->belongsTo(User::class, 'reviewed_by'); }
    public function station(): BelongsTo { return $this->belongsTo(Station::class); }
}
