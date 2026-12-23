<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MonthlyInvoiceDispatchLog extends Model
{
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_SENT = 'sent';
    public const STATUS_PARTIAL = 'partial';
    public const STATUS_FAILED = 'failed';
    public const STATUS_SKIPPED_EMPTY = 'skipped_empty';
    public const STATUS_SKIPPED_NO_RECIPIENTS = 'skipped_no_recipients';

    protected $fillable = [
        'company_id',
        'period_month',
        'status',
        'package',
        'delivery_mode',
        'total_invoices',
        'valid_invoices',
        'voided_invoices',
        'total_amount',
        'recipients_json',
        'delivered_recipients_json',
        'failed_recipients_json',
        'files_json',
        'attempts',
        'error_message',
        'started_at',
        'sent_at',
    ];

    protected function casts(): array
    {
        return [
            'total_invoices' => 'integer',
            'valid_invoices' => 'integer',
            'voided_invoices' => 'integer',
            'total_amount' => 'float',
            'recipients_json' => 'array',
            'delivered_recipients_json' => 'array',
            'failed_recipients_json' => 'array',
            'files_json' => 'array',
            'attempts' => 'integer',
            'started_at' => 'datetime',
            'sent_at' => 'datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_SENT => 'Enviado',
            self::STATUS_PARTIAL => 'Envío parcial (reintentando)',
            self::STATUS_FAILED => 'Error SMTP',
            self::STATUS_SKIPPED_EMPTY => 'Sin facturas en el mes',
            self::STATUS_SKIPPED_NO_RECIPIENTS => 'Sin correos configurados',
            default => 'En proceso',
        };
    }
}
