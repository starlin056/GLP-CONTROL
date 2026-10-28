<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EcfSequenceVoid extends Model
{
    protected $fillable = [
        'company_id',
        'created_by',
        'environment',
        'void_id',
        'status',
        'total_voided',
        'fecha_hora_anulacion',
        'file_name',
        'ranges',
        'reason',
        'dgii_response',
    ];

    protected function casts(): array
    {
        return [
            'total_voided' => 'integer',
            'ranges' => 'array',
            'dgii_response' => 'array',
        ];
    }

    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
}

