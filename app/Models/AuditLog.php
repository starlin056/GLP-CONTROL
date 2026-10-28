<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class AuditLog extends Model
{
    public $timestamps = false;
    protected $fillable = ['company_id', 'target_company_id', 'station_id', 'user_id', 'action', 'module', 'auditable_type', 'auditable_id', 'metadata', 'ip_address', 'user_agent', 'previous_hash', 'integrity_hash', 'created_at'];
    protected function casts(): array { return ['metadata' => 'array', 'created_at' => 'datetime']; }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
    public function station(): BelongsTo { return $this->belongsTo(Station::class); }
    public function auditable(): MorphTo { return $this->morphTo(); }

    public function metadataSummary(): string
    {
        return collect($this->metadata ?? [])->map(function ($value, $key): string {
            if (is_array($value)) {
                $value = json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '—';
            } elseif (is_bool($value)) {
                $value = $value ? 'sí' : 'no';
            } elseif ($value === null) {
                $value = '—';
            } elseif (! is_scalar($value)) {
                $value = json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '—';
            }

            return $key.': '.$value;
        })->implode(' · ');
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Los eventos de auditoría son inmutables.'));
        static::deleting(fn () => throw new \LogicException('Los eventos de auditoría son inmutables.'));
    }
}
