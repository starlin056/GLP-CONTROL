<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Station extends Model
{
    protected $fillable = ['company_id', 'code', 'name', 'address', 'timezone', 'sale_price_per_gallon', 'sale_tax_rate', 'active'];
    protected function casts(): array { return ['sale_price_per_gallon' => 'decimal:4', 'sale_tax_rate' => 'decimal:2', 'active' => 'boolean']; }
    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
    public function tanks(): HasMany { return $this->hasMany(Tank::class); }
    public function dispensers(): HasMany { return $this->hasMany(Dispenser::class); }
    public function cashShifts(): HasMany { return $this->hasMany(CashShift::class); }
    public function sales(): HasMany { return $this->hasMany(Sale::class); }
}
