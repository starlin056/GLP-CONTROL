<?php

namespace App\Services;

use App\Models\MaintenanceReminder;
use App\Models\MaintenanceTask;
use App\Models\User;
use App\Notifications\MaintenanceDueNotification;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;

class MaintenanceReminderService
{
    public function sendForStation(?int $stationId = null): int
    {
        $today = today();
        $tasks = MaintenanceTask::query()
            ->with(['assignee', 'station'])
            ->whereIn('status', ['scheduled', 'in_progress'])
            ->when($stationId, fn ($query) => $query->where('station_id', $stationId))
            ->whereDate('due_date', '<=', $today->copy()->addDays(7))
            ->get();

        $sent = 0;
        foreach ($tasks as $task) {
            $days = (int) $today->diffInDays($task->due_date, false);
            $type = $days < 0 ? 'overdue' : ($days === 0 ? 'due_today' : (in_array($days, [1, 3, 7], true) ? 'due_soon' : null));
            if (! $type) {
                continue;
            }

            foreach ($this->recipients($task) as $recipient) {
                $alreadySent = MaintenanceReminder::query()
                    ->where('maintenance_task_id', $task->id)
                    ->where('user_id', $recipient->id)
                    ->where('reminder_type', $type)
                    ->whereDate('reminder_date', $today)
                    ->exists();

                if ($alreadySent) {
                    continue;
                }

                try {
                    MaintenanceReminder::create([
                        'maintenance_task_id' => $task->id,
                        'user_id' => $recipient->id,
                        'reminder_type' => $type,
                        'reminder_date' => $today->toDateString(),
                        'sent_at' => now(),
                    ]);
                } catch (UniqueConstraintViolationException) {
                    // Otro proceso pudo generar el mismo recordatorio en paralelo.
                    continue;
                }

                $recipient->notify(new MaintenanceDueNotification($task, $type));
                $sent++;
            }
        }

        return $sent;
    }

    private function recipients(MaintenanceTask $task): Collection
    {
        $users = User::query()
            ->where('company_id', $task->company_id)
            ->where('station_id', $task->station_id)
            ->where('active', true)->get()
            ->filter(fn (User $user) => $user->can('maintenance.view'))->values();

        if ($task->assignee && $task->assignee->active) {
            $users->push($task->assignee);
        }

        return $users->unique('id')->values();
    }
}
