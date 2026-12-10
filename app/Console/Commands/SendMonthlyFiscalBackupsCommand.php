<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Services\FiscalBackupService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class SendMonthlyFiscalBackupsCommand extends Command
{
    protected $signature = 'backups:send-monthly {--month= : Mes YYYY-MM a respaldar (por defecto el mes calendario anterior)} {--company= : ID específico de empresa}';

    protected $description = 'Genera y envía por correo el respaldo fiscal mensual en ZIP organizado por tipo de comprobante.';

    public function handle(FiscalBackupService $backups): int
    {
        $monthOption = trim((string) ($this->option('month') ?? ''));
        $anchor = $monthOption !== ''
            ? Carbon::createFromFormat('Y-m', $monthOption)->startOfMonth()
            : now()->subMonthNoOverflow()->startOfMonth();

        $from = $anchor->copy()->startOfMonth()->startOfDay();
        $to = $anchor->copy()->endOfMonth()->endOfDay();

        $companies = Company::query()
            ->where('active', true)
            ->when($this->option('company'), fn ($q, $id) => $q->whereKey((int) $id))
            ->get();

        $sentCount = 0;
        $skippedCount = 0;

        foreach ($companies as $company) {
            $res = $backups->sendPeriodBackup(
                $company,
                $from,
                $to,
                "Cierre Contable Mensual ({$anchor->format('Y-m')})",
                true
            );

            if ($res['sent']) {
                $sentCount++;
                $this->info("✓ {$company->legal_name}: {$res['message']}");
            } else {
                $skippedCount++;
                $this->line("• {$company->legal_name}: {$res['message']}");
            }
        }

        $this->info("Finalizado: {$sentCount} respaldos enviados, {$skippedCount} omitidos/sin comprobantes.");

        return self::SUCCESS;
    }
}
