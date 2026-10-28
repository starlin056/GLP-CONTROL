<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReceiptAllocation extends Model
{
    protected $fillable = ['customer_receipt_id', 'receivable_id', 'amount', 'idempotency_key'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }

    public function receipt(): BelongsTo { return $this->belongsTo(CustomerReceipt::class, 'customer_receipt_id'); }
    public function receivable(): BelongsTo { return $this->belongsTo(Receivable::class); }
}
