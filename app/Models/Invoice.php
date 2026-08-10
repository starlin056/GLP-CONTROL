<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Invoice extends Model
{
    protected $fillable = [
        'company_id', 'station_id', 'issued_by', 'invoice_template_id', 'template_snapshot', 'fiscal_authorization_id',
        'public_token', 'verification_signature', 'document_type', 'ncf', 'sequence', 'issued_at',
        'customer_name', 'customer_tax_id', 'customer_type', 'customer_tax_profile_id', 'customer_address', 'customer_trade_name', 'customer_tax_status', 'subtotal', 'tax', 'total', 'currency', 'status',
        'voided_at', 'void_reason',
    ];

    protected function casts(): array
    {
        return [
            'issued_at' => 'datetime',
            'voided_at' => 'datetime',
            'template_snapshot' => 'array',
            'subtotal' => 'decimal:2',
            'tax' => 'decimal:2',
            'total' => 'decimal:2',
        ];
    }

    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
    public function station(): BelongsTo { return $this->belongsTo(Station::class); }
    public function issuer(): BelongsTo { return $this->belongsTo(User::class, 'issued_by'); }
    public function template(): BelongsTo { return $this->belongsTo(InvoiceTemplate::class, 'invoice_template_id'); }
    public function fiscalAuthorization(): BelongsTo { return $this->belongsTo(FiscalAuthorization::class); }
    public function sale(): HasOne { return $this->hasOne(Sale::class); }
    public function customerTaxProfile(): BelongsTo { return $this->belongsTo(CustomerTaxProfile::class); }
    public function ecfDocument(): HasOne { return $this->hasOne(EcfDocument::class); }
}
