<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MaintenanceTask extends Model
{
    protected $fillable = [
        'company_id', 'station_id', 'maintainable_type', 'maintainable_id', 'assigned_to', 'created_by', 'completed_by',
        'title', 'description', 'maintenance_type', 'priority', 'status', 'scheduled_for', 'due_date',
        'repeat_interval_days', 'vendor', 'estimated_cost', 'actual_cost', 'completion_notes', 'completed_at',
        'next_due_date', 'attachment_path',
    ];

    protected function casts(): array
    {
        return [
            'scheduled_for' => 'datetime',
            'due_date' => 'date',
            'completed_at' => 'datetime',
            'next_due_date' => 'date',
            'estimated_cost' => 'decimal:2',
            'actual_cost' => 'decimal:2',
        ];
    }

    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
    public function station(): BelongsTo { return $this->belongsTo(Station::class); }
    public function maintainable(): MorphTo { return $this->morphTo(); }
    public function assignee(): BelongsTo { return $this->belongsTo(User::class, 'assigned_to'); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function completer(): BelongsTo { return $this->belongsTo(User::class, 'completed_by'); }
    public function reminders(): HasMany { return $this->hasMany(MaintenanceReminder::class); }

    public function getIsOverdueAttribute(): bool
    {
        return ! in_array($this->status, ['completed', 'cancelled'], true) && $this->due_date?->isBefore(today());
    }

    public function getDaysUntilDueAttribute(): int
    {
        return today()->diffInDays($this->due_date, false);
    }
}
