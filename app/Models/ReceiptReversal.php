<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReceiptReversal extends Model
{
    public $timestamps = false;

    protected $fillable = ['customer_receipt_id', 'reversed_by', 'reason', 'created_at'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function receipt(): BelongsTo { return $this->belongsTo(CustomerReceipt::class, 'customer_receipt_id'); }
    public function actor(): BelongsTo { return $this->belongsTo(User::class, 'reversed_by'); }
}
