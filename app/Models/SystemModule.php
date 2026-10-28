<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SystemModule extends Model
{
    protected $fillable = ['key', 'name', 'group_name', 'route_name', 'icon', 'kind', 'is_required', 'sort_order', 'active'];
    protected function casts(): array { return ['active' => 'boolean', 'is_required' => 'boolean']; }
    public function permissions(): HasMany { return $this->hasMany(Permission::class); }
}
