<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EntitlementEvent extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'company_id', 'actor_id', 'event_type', 'from_plan_id', 'to_plan_id',
        'reason', 'before', 'after', 'idempotency_key', 'created_at',
    ];

    protected function casts(): array
    {
        return ['before' => 'array', 'after' => 'array', 'created_at' => 'datetime'];
    }

    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
    public function actor(): BelongsTo { return $this->belongsTo(User::class, 'actor_id'); }
    public function fromPlan(): BelongsTo { return $this->belongsTo(CommercialPlan::class, 'from_plan_id'); }
    public function toPlan(): BelongsTo { return $this->belongsTo(CommercialPlan::class, 'to_plan_id'); }
}
