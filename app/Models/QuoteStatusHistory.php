<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuoteStatusHistory extends Model
{
    public $timestamps = false;

    protected $fillable = ['quote_id', 'user_id', 'from_status', 'to_status', 'note', 'created_at'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function quote(): BelongsTo { return $this->belongsTo(Quote::class); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
}
