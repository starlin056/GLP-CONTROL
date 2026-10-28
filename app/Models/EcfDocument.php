<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class EcfDocument extends Model
{
    protected $fillable = [
        'company_id',
        'invoice_id',
        'sale_id',
        'cash_shift_id',
        'issued_by',
        'environment',
        'document_type',
        'encf',
        'status',
        'mseller_status',
        'request_id',
        'internal_track_id',
        'dgii_track_id',
        'security_code',
        'qr_url',
        'signed_date',
        'document_payload',
        'validation_response',
        'response_payload',
        'signed_xml',
        'dgii_messages',
        'commercial_approval_status',
        'is_contingency',
        'contingency_deadline_at',
        'attempts_count',
        'last_error',
        'sent_at',
        'accepted_at',
        'rejected_at',
    ];

    protected function casts(): array
    {
        return [
            'document_payload' => 'encrypted:array',
            'validation_response' => 'encrypted:array',
            'response_payload' => 'encrypted:array',
            'signed_xml' => 'encrypted',
            'dgii_messages' => 'array',
            'is_contingency' => 'boolean',
            'contingency_deadline_at' => 'datetime',
            'attempts_count' => 'integer',
            'sent_at' => 'datetime',
            'accepted_at' => 'datetime',
            'rejected_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(function (self $doc): void {
            if (filled($doc->security_code) || filled($doc->internal_track_id) || $doc->status === 'accepted') {
                throw new LogicException('Los comprobantes electrónicos firmados o transmitidos son inmutables (conservación obligatoria de 10 años según Ley 32-23).');
            }
        });

        static::updating(function (self $doc): void {
            $originalCode = $doc->getOriginal('security_code');
            if (filled($originalCode) && $doc->isDirty('security_code') && $doc->security_code !== $originalCode) {
                throw new LogicException('El código de seguridad criptográfico de un e-CF firmado no puede alterarse.');
            }
        });
    }

    public function isFinalStatus(): bool
    {
        return in_array($this->status, ['accepted', 'accepted_conditional', 'rejected'], true);
    }

    public function statusLabel(): string
    {
        if (filled($this->mseller_status)) {
            return (string) $this->mseller_status;
        }

        return match ($this->status) {
            'accepted' => 'Aceptado',
            'accepted_conditional' => 'Aceptado Condicional',
            'rejected' => 'Rechazado',
            'received' => 'Enviado a la DGII',
            'validating' => 'Validando',
            'contingency_connectivity' => 'Contingencia Conectividad (72h)',
            'error' => 'Error de transmisión',
            default => 'En Cola',
        };
    }

    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
    public function invoice(): BelongsTo { return $this->belongsTo(Invoice::class); }
    public function sale(): BelongsTo { return $this->belongsTo(Sale::class); }
    public function cashShift(): BelongsTo { return $this->belongsTo(CashShift::class); }
    public function issuer(): BelongsTo { return $this->belongsTo(User::class, 'issued_by'); }
    public function statusLogs(): HasMany { return $this->hasMany(EcfStatusLog::class); }
}
