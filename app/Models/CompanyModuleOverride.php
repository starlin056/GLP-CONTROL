<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompanyModuleOverride extends Model
{
    protected $fillable = ['company_id', 'system_module_id', 'effect', 'expires_at', 'reason', 'created_by'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime'];
    }

    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
    public function module(): BelongsTo { return $this->belongsTo(SystemModule::class, 'system_module_id'); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
}
