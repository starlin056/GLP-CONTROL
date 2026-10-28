<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CatalogItem extends Model
{
    protected $fillable = ['company_id', 'sku', 'name', 'item_type', 'unit', 'price', 'tax_rate', 'active'];

    protected function casts(): array
    {
        return ['price' => 'decimal:4', 'tax_rate' => 'decimal:4', 'active' => 'boolean'];
    }

    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
}
