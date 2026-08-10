<?php

namespace App\Console\Commands;

use App\Services\InventoryAlertService;
use Illuminate\Console\Command;

class SendInventoryAlerts extends Command
{
    protected $signature = 'inventory:alerts {--station= : Limitar el proceso a una estación}';
    protected $description = 'Envía alertas de inventario bajo y crítico para los tanques';

    public function handle(InventoryAlertService $alerts): int
    {
        $sent = $alerts->sendForStation($this->option('station') ? (int) $this->option('station') : null);
        $this->info("Alertas de inventario generadas: {$sent}");

        return self::SUCCESS;
    }
}
