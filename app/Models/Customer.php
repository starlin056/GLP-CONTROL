<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Customer extends Model
{
    protected $fillable = [
        'company_id', 'primary_station_id', 'customer_tax_profile_id', 'type', 'legal_name', 'trade_name',
        'tax_id', 'email', 'phone', 'address', 'province', 'municipality', 'segment', 'notes', 'active', 'blocked',
    ];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'blocked' => 'boolean'];
    }

    public function resolveRouteBinding($value, $field = null)
    {
        $customer = static::query()->where($field ?? $this->getRouteKeyName(), $value)->firstOrFail();
        $user = auth()->user();
        abort_unless($user && (int) $customer->company_id === (int) $user->company_id, 404);

        return $customer;
    }

    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
    public function primaryStation(): BelongsTo { return $this->belongsTo(Station::class, 'primary_station_id'); }
    public function taxProfile(): BelongsTo { return $this->belongsTo(CustomerTaxProfile::class, 'customer_tax_profile_id'); }
    public function stations(): BelongsToMany { return $this->belongsToMany(Station::class, 'customer_station'); }
    public function creditTerms(): HasOne { return $this->hasOne(CustomerCreditTerm::class); }
    public function quotes(): HasMany { return $this->hasMany(Quote::class); }
    public function receivables(): HasMany { return $this->hasMany(Receivable::class); }
    public function receipts(): HasMany { return $this->hasMany(CustomerReceipt::class); }
}
