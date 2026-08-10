<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CommercialPlan extends Model
{
    protected $fillable = [
        'code', 'name', 'price', 'currency', 'billing_period_days', 'description',
        'max_users', 'max_stations', 'features', 'featured', 'active', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'billing_period_days' => 'integer',
            'max_users' => 'integer',
            'max_stations' => 'integer',
            'features' => 'array',
            'featured' => 'boolean',
            'active' => 'boolean',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'code';
    }

    public function orders(): HasMany
    {
        return $this->hasMany(CheckoutOrder::class);
    }
}
