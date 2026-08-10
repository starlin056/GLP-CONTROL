<?php

namespace App\Notifications;

use App\Models\MaintenanceTask;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class MaintenanceDueNotification extends Notification
{
    use Queueable;

    public function __construct(public MaintenanceTask $task, public string $reminderType)
    {
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        $label = match ($this->reminderType) {
            'overdue' => 'Mantenimiento vencido',
            'due_today' => 'Mantenimiento programado para hoy',
            default => 'Mantenimiento próximo',
        };

        return [
            'title' => $label,
            'message' => $this->task->title,
            'task_id' => $this->task->id,
            'due_date' => $this->task->due_date?->format('Y-m-d'),
            'priority' => $this->task->priority,
            'reminder_type' => $this->reminderType,
            'url' => route('maintenance.index'),
        ];
    }
}
