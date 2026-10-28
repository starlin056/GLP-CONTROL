<?php

namespace App\Console\Commands;

use App\Jobs\SyncPendingEcfBatchJob;
use Illuminate\Console\Command;

class SyncPendingEcfCommand extends Command
{
    protected $signature = 'ecf:sync-pending {--company= : ID de empresa opcional}';
    protected $description = 'Reintenta e-CF en contingencia de conectividad y sincroniza en lote estados pendientes con MSeller.';

    public function handle(): int
    {
        $companyId = $this->option('company') ? (int) $this->option('company') : null;
        SyncPendingEcfBatchJob::dispatchSync($companyId);
        $this->info('Sincronización masiva de e-CF ejecutada correctamente.');

        return self::SUCCESS;
    }
}

