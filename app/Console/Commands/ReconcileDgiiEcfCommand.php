<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Services\EcfReconciliationService;
use Illuminate\Console\Command;

class ReconcileDgiiEcfCommand extends Command
{
    protected $signature = 'ecf:reconcile-dgii
                            {--company= : ID o RNC de la empresa}
                            {--ecf-env=eCF : Entorno e-CF (eCF, CerteCF, TesteCF o all)}
                            {--batch=25 : Comprobantes por lote}
                            {--max=500 : Máximo total de comprobantes por empresa}';

    protected $description = 'Concilia en lotes contra la DGII los comprobantes electrónicos en estado pendiente (ej. heredados de MSeller).';

    public function handle(EcfReconciliationService $reconciler): int
    {
        $companyOpt = trim((string) $this->option('company'));
        $env = trim((string) $this->option('ecf-env')) ?: 'eCF';
        $batch = max(1, min(100, (int) $this->option('batch')));
        $max = max(1, (int) $this->option('max'));

        $companies = Company::query()
            ->when($companyOpt !== '', function ($q) use ($companyOpt) {
                $cleanRnc = preg_replace('/\D+/', '', $companyOpt);
                $q->where('id', ctype_digit($companyOpt) ? (int) $companyOpt : 0)
                    ->orWhere('tax_id', $companyOpt)
                    ->when($cleanRnc !== '', fn ($inner) => $inner->orWhere('tax_id', $cleanRnc));
            })
            ->where('active', true)
            ->get();

        if ($companies->isEmpty()) {
            $this->warn('No se encontraron empresas activas que coincidan con el criterio.');

            return self::SUCCESS;
        }

        foreach ($companies as $company) {
            $this->info("Conciliando {$company->legal_name} (RNC: {$company->tax_id}) en entorno [{$env}]...");
            $afterId = 0;
            $processedTotal = 0;
            $totals = [
                'accepted' => 0,
                'accepted_conditional' => 0,
                'rejected' => 0,
                'not_found' => 0,
                'still_pending' => 0,
                'errors' => 0,
            ];

            while ($processedTotal < $max) {
                $chunk = min($batch, $max - $processedTotal);
                $result = $reconciler->reconcileBatch($company, $env, $chunk, ['received', 'queued', 'sending'], $afterId);
                if ($result['processed'] === 0) {
                    break;
                }

                $processedTotal += $result['processed'];
                $afterId = $result['last_id'];
                foreach ($totals as $key => $val) {
                    $totals[$key] += (int) ($result[$key] ?? 0);
                }

                $this->line(sprintf(
                    '  Lote procesado: %d | Aceptados: %d | Cond.: %d | No enc.: %d | Rechazados: %d | Pendientes: %d | Restantes: %d',
                    $result['processed'],
                    $result['accepted'],
                    $result['accepted_conditional'],
                    $result['not_found'],
                    $result['rejected'],
                    $result['still_pending'],
                    $result['remaining']
                ));

                if ($result['remaining'] <= 0) {
                    break;
                }
            }

            $this->table(
                ['Procesados', 'Aceptados', 'Condicionales', 'No encontrados (0)', 'Rechazados', 'Siguen en Proceso', 'Errores'],
                [[
                    $processedTotal,
                    $totals['accepted'],
                    $totals['accepted_conditional'],
                    $totals['not_found'],
                    $totals['rejected'],
                    $totals['still_pending'],
                    $totals['errors'],
                ]]
            );
        }

        return self::SUCCESS;
    }
}
