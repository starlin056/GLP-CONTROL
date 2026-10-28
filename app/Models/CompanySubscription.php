<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompanySubscription extends Model
{
    protected $fillable = [
        'company_id', 'commercial_plan_id', 'license_id', 'status', 'source',
        'billing_policy', 'starts_at', 'ends_at', 'external_reference',
    ];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }

    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
    public function plan(): BelongsTo { return $this->belongsTo(CommercialPlan::class, 'commercial_plan_id'); }
    public function license(): BelongsTo { return $this->belongsTo(License::class); }
}
