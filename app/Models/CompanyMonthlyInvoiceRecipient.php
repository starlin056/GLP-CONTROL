<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompanyMonthlyInvoiceRecipient extends Model
{
    protected $fillable = [
        'company_id',
        'email',
        'label',
        'active',
        'source',
        'added_by',
        'last_sent_at',
    ];

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'last_sent_at' => 'datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'added_by');
    }
}
