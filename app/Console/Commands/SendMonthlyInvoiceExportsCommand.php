<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Services\MonthlyInvoiceAutoSendService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class SendMonthlyInvoiceExportsCommand extends Command
{
    protected $signature = 'invoices:send-monthly-exports
        {--month= : Mes YYYY-MM a enviar (por defecto el mes calendario anterior)}
        {--company= : ID específico de empresa}
        {--force : Ignora la restricción de día 1 y horario 01:00–05:00 AM para pruebas administrativas}
        {--resend : Permite reenviar un mes que ya fue marcado como enviado}
        {--dry-run : Simula el proceso sin generar archivos ni enviar correos}';

    protected $description = 'Envía automáticamente por correo el paquete mensual de facturas (ZIP + Excel) los días 1 de cada mes entre 01:00 AM y 05:00 AM.';

    public function handle(MonthlyInvoiceAutoSendService $autoSender): int
    {
        $now = now(MonthlyInvoiceAutoSendService::TIMEZONE);
        $force = (bool) $this->option('force');
        $resend = (bool) $this->option('resend');
        $dryRun = (bool) $this->option('dry-run');

        if (! $force && ! $autoSender->isWithinDispatchWindow($now)) {
            $this->line(sprintf(
                'Fuera de la ventana autorizada (día 1 de cada mes, 01:00–05:00 AM %s). Hora actual: %s. Use --force para pruebas.',
                MonthlyInvoiceAutoSendService::TIMEZONE,
                $now->format('Y-m-d H:i')
            ));

            return self::SUCCESS;
        }

        $monthOption = trim((string) ($this->option('month') ?? ''));
        if ($monthOption !== '') {
            if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $monthOption)) {
                $this->error('El parámetro --month debe tener formato YYYY-MM (ej. 2026-12).');

                return self::FAILURE;
            }
            $anchor = Carbon::createFromFormat('Y-m', $monthOption, MonthlyInvoiceAutoSendService::TIMEZONE)->startOfMonth();
        } else {
            $anchor = $now->copy()->subMonthNoOverflow()->startOfMonth();
        }

        $companies = Company::query()
            ->where('active', true)
            ->when($this->option('company'), fn ($q, $id) => $q->whereKey((int) $id))
            ->when(! $force, fn ($q) => $q->where('monthly_auto_send_enabled', true))
            ->orderBy('id')
            ->get();

        if ($companies->isEmpty()) {
            $this->info('No se encontraron empresas elegibles para el envío automático mensual.');

            return self::SUCCESS;
        }

        $sentCount = 0;
        $skippedCount = 0;
        $failedCount = 0;

        foreach ($companies as $company) {
            // Re-verificar ventana antes de iniciar cada empresa si no es --force
            if (! $force && ! $autoSender->isWithinDispatchWindow(now(MonthlyInvoiceAutoSendService::TIMEZONE))) {
                $this->warn('Ventana 01:00–05:00 AM concluida; deteniendo procesamiento restante limpiamente.');
                break;
            }

            $res = $autoSender->dispatchCompanyForMonth(
                company: $company,
                monthAnchor: $anchor,
                force: $force,
                resend: $resend,
                dryRun: $dryRun,
                now: $now
            );

            if ($res['sent']) {
                $sentCount++;
                $this->info("✓ {$company->legal_name}: {$res['message']}");
            } elseif (in_array($res['status'], ['failed', 'partial'], true)) {
                $failedCount++;
                $this->warn("✗ {$company->legal_name}: {$res['message']}");
            } else {
                $skippedCount++;
                $this->line("• {$company->legal_name}: {$res['message']}");
            }
        }

        $this->info("Finalizado ({$anchor->format('Y-m')}): {$sentCount} enviados, {$skippedCount} omitidos, {$failedCount} con error/parciales.");

        return $failedCount > 0 && $sentCount === 0 && ! $dryRun ? self::FAILURE : self::SUCCESS;
    }
}
