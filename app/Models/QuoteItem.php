<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuoteItem extends Model
{
    protected $fillable = [
        'quote_id', 'catalog_item_id', 'item_type', 'description', 'quantity', 'unit',
        'unit_price', 'discount_amount', 'tax_rate', 'tax_amount', 'line_total',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4', 'unit_price' => 'decimal:4', 'discount_amount' => 'decimal:2',
            'tax_rate' => 'decimal:4', 'tax_amount' => 'decimal:2', 'line_total' => 'decimal:2',
        ];
    }

    public function quote(): BelongsTo { return $this->belongsTo(Quote::class); }
    public function catalogItem(): BelongsTo { return $this->belongsTo(CatalogItem::class); }
}
