<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BankTransferSubmission extends Model
{
    protected $fillable = [
        'checkout_order_id', 'payment_id', 'bank_name', 'account_holder', 'reference',
        'transferred_at', 'amount', 'receipt_path', 'receipt_sha256', 'receipt_size_bytes',
        'receipt_mime_type', 'scan_status', 'status',
        'reviewed_by', 'reviewed_at', 'review_notes',
    ];

    protected function casts(): array
    {
        return [
            'transferred_at' => 'datetime',
            'amount' => 'decimal:2',
            'reviewed_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(CheckoutOrder::class, 'checkout_order_id');
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
