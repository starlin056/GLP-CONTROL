<?php

namespace App\Console\Commands;

use App\Services\MaintenanceReminderService;
use Illuminate\Console\Command;

class SendMaintenanceReminders extends Command
{
    protected $signature = 'maintenance:reminders {--station= : Limitar el proceso a una estación}';
    protected $description = 'Envía recordatorios de mantenimientos próximos y vencidos';

    public function handle(MaintenanceReminderService $reminders): int
    {
        $sent = $reminders->sendForStation($this->option('station') ? (int) $this->option('station') : null);
        $this->info("Recordatorios generados: {$sent}");

        return self::SUCCESS;
    }
}
