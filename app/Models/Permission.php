<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Permission extends Model
{
    protected $fillable = ['system_module_id', 'key', 'name', 'description'];
    public function module(): BelongsTo { return $this->belongsTo(SystemModule::class, 'system_module_id'); }
    public function roles(): BelongsToMany { return $this->belongsToMany(Role::class); }
}
