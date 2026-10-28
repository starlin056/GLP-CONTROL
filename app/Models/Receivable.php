<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Receivable extends Model
{
    protected $fillable = [
        'company_id', 'station_id', 'customer_id', 'invoice_id', 'currency',
        'original_amount', 'issued_at', 'due_at', 'status',
    ];

    protected function casts(): array
    {
        return [
            'original_amount' => 'decimal:2',
            'issued_at' => 'datetime',
            'due_at' => 'datetime',
        ];
    }

    public function resolveRouteBinding($value, $field = null)
    {
        $receivable = static::query()->where($field ?? $this->getRouteKeyName(), $value)->firstOrFail();
        $user = auth()->user();
        abort_unless($user && (int) $receivable->company_id === (int) $user->company_id, 404);

        return $receivable;
    }

    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
    public function station(): BelongsTo { return $this->belongsTo(Station::class); }
    public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }
    public function invoice(): BelongsTo { return $this->belongsTo(Invoice::class); }
    public function movements(): HasMany { return $this->hasMany(ReceivableMovement::class); }
    public function allocations(): HasMany { return $this->hasMany(ReceiptAllocation::class); }
}
