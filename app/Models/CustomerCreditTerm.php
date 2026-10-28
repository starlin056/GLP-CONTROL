<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerCreditTerm extends Model
{
    protected $fillable = ['customer_id', 'credit_limit', 'credit_days'];

    protected function casts(): array
    {
        return ['credit_limit' => 'decimal:2', 'credit_days' => 'integer'];
    }

    public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }
}
