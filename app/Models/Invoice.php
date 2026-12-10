<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Invoice extends Model
{
    public const DGII_ECF_TYPES = [
        'E31' => 'Factura de Crédito Fiscal Electrónica',
        'E32' => 'Factura de Consumo Electrónica',
        'E33' => 'Nota de Débito Electrónica',
        'E34' => 'Nota de Crédito Electrónica',
        'E41' => 'Comprobante Electrónico de Compras',
        'E43' => 'Comprobante Electrónico para Gastos Menores',
        'E44' => 'Comprobante Electrónico para Regímenes Especiales',
        'E45' => 'Comprobante Electrónico Gubernamental',
        'E46' => 'Comprobante Electrónico para Exportaciones',
        'E47' => 'Comprobante Electrónico para Pagos al Exterior',
        'B01' => 'Factura de Crédito Fiscal (Contingencia Serie B)',
        'B02' => 'Factura de Consumo (Contingencia Serie B)',
        'B04' => 'Nota de Crédito (Contingencia Serie B)',
        'B14' => 'Regímenes Especiales (Contingencia Serie B)',
        'B15' => 'Comprobante Gubernamental (Contingencia Serie B)',
    ];

    protected $fillable = [
        'company_id', 'station_id', 'issued_by', 'invoice_template_id', 'template_snapshot', 'fiscal_authorization_id',
        'reference_invoice_id', 'modification_code', 'modification_reason', 'indicador_nota_credito',
        'public_token', 'verification_signature', 'document_type', 'ncf', 'sequence', 'issued_at',
        'customer_id', 'customer_name', 'customer_tax_id', 'customer_type', 'customer_tax_profile_id',
        'customer_address', 'customer_email', 'customer_trade_name', 'customer_tax_status',
        'subtotal', 'tax', 'withholding_itbis', 'withholding_isr', 'total',
        'currency', 'foreign_currency', 'exchange_rate', 'payment_condition',
        'additional_ecf_data', 'is_contingency', 'contingency_type', 'replaced_ncf',
        'status', 'voided_at', 'void_reason', 'emailed_at', 'emailed_to',
    ];

    protected function casts(): array
    {
        return [
            'issued_at' => 'datetime',
            'voided_at' => 'datetime',
            'emailed_at' => 'datetime',
            'template_snapshot' => 'array',
            'additional_ecf_data' => 'array',
            'indicador_nota_credito' => 'integer',
            'subtotal' => 'decimal:2',
            'tax' => 'decimal:2',
            'withholding_itbis' => 'decimal:2',
            'withholding_isr' => 'decimal:2',
            'total' => 'decimal:2',
            'exchange_rate' => 'decimal:4',
            'is_contingency' => 'boolean',
        ];
    }

    public function documentTypeLabel(): string
    {
        return self::DGII_ECF_TYPES[$this->document_type] ?? (string) $this->document_type;
    }

    public function isElectronic(): bool
    {
        return str_starts_with((string) $this->document_type, 'E');
    }

    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
    public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }
    public function items(): HasMany { return $this->hasMany(InvoiceItem::class); }
    public function receivable(): HasOne { return $this->hasOne(Receivable::class); }
    public function station(): BelongsTo { return $this->belongsTo(Station::class); }
    public function issuer(): BelongsTo { return $this->belongsTo(User::class, 'issued_by'); }
    public function template(): BelongsTo { return $this->belongsTo(InvoiceTemplate::class, 'invoice_template_id'); }
    public function fiscalAuthorization(): BelongsTo { return $this->belongsTo(FiscalAuthorization::class); }
    public function sale(): HasOne { return $this->hasOne(Sale::class); }
    public function customerTaxProfile(): BelongsTo { return $this->belongsTo(CustomerTaxProfile::class); }
    public function ecfDocument(): HasOne { return $this->hasOne(EcfDocument::class); }
    public function referenceInvoice(): BelongsTo { return $this->belongsTo(Invoice::class, 'reference_invoice_id'); }
    public function referencedInvoice(): BelongsTo { return $this->referenceInvoice(); }
    public function creditNotes(): HasMany { return $this->hasMany(Invoice::class, 'reference_invoice_id'); }
}
