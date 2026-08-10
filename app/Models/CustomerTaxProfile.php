<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CustomerTaxProfile extends Model
{
    protected $fillable = [
        'company_id', 'tax_id', 'identification_type', 'legal_name', 'trade_name', 'address',
        'economic_activity', 'started_at', 'tax_status', 'payment_regime', 'source',
        'verification_hash', 'last_verified_at', 'source_payload',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'date',
            'last_verified_at' => 'datetime',
            'source_payload' => 'encrypted:array',
        ];
    }

    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
    public function verifications(): HasMany { return $this->hasMany(CustomerTaxVerification::class); }
}
