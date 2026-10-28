<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EcfStatusLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'company_id',
        'ecf_document_id',
        'encf',
        'event_type',
        'delivery_id',
        'from_status',
        'to_status',
        'mseller_status',
        'payload',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
    public function ecfDocument(): BelongsTo { return $this->belongsTo(EcfDocument::class); }
}

