<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerTaxVerification extends Model
{
    protected $fillable = [
        'company_id', 'customer_tax_profile_id', 'tax_id', 'source', 'http_status',
        'result_status', 'verification_hash', 'response_payload', 'verified_at',
    ];

    protected function casts(): array
    {
        return [
            'response_payload' => 'encrypted:array',
            'verified_at' => 'datetime',
        ];
    }

    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
    public function profile(): BelongsTo { return $this->belongsTo(CustomerTaxProfile::class, 'customer_tax_profile_id'); }
}
