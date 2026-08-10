<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Supplier extends Model
{
    protected $fillable = ['company_id', 'legal_name', 'trade_name', 'tax_id', 'contact_name', 'phone', 'email', 'address', 'notes', 'active'];
    protected function casts(): array { return ['active' => 'boolean']; }
    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
    public function purchases(): HasMany { return $this->hasMany(InventoryPurchase::class); }
}
