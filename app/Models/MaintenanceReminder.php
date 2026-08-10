<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MaintenanceReminder extends Model
{
    protected $fillable = ['maintenance_task_id', 'user_id', 'reminder_type', 'reminder_date', 'sent_at'];

    protected function casts(): array
    {
        return ['reminder_date' => 'date', 'sent_at' => 'datetime'];
    }

    public function task(): BelongsTo { return $this->belongsTo(MaintenanceTask::class, 'maintenance_task_id'); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
}
