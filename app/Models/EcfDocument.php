<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EcfDocument extends Model
{
    protected $fillable = [
        'invoice_id', 'sale_id', 'environment', 'document_type', 'encf', 'status', 'request_id',
        'internal_track_id', 'security_code', 'qr_url', 'document_payload', 'validation_response',
        'response_payload', 'last_error', 'sent_at', 'accepted_at', 'rejected_at',
    ];

    protected function casts(): array
    {
        return [
            'document_payload' => 'encrypted:array',
            'validation_response' => 'encrypted:array',
            'response_payload' => 'encrypted:array',
            'sent_at' => 'datetime',
            'accepted_at' => 'datetime',
            'rejected_at' => 'datetime',
        ];
    }

    public function invoice(): BelongsTo { return $this->belongsTo(Invoice::class); }
    public function sale(): BelongsTo { return $this->belongsTo(Sale::class); }
}
