<?php

namespace App\Jobs;

use App\Models\Company;
use App\Models\EcfDocument;
use App\Models\EcfStatusLog;
use App\Services\MSellerEcfService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

class SyncPendingEcfBatchJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public function __construct(public ?int $companyId = null) {}

    public function handle(MSellerEcfService $mseller): void
    {
        if (config('services.zarelafact.provider') === 'zarelafact' && config('services.zarelafact.enabled')) {
            return;
        }

        // 1. Reintentar documentos en contingencia de conectividad o pendientes de envío inicial
        $retryQuery = EcfDocument::query()
            ->whereIn('status', ['pending', 'contingency_connectivity'])
            ->where('attempts_count', '<', 10);

        if ($this->companyId) {
            $retryQuery->where('company_id', $this->companyId);
        }

        foreach ($retryQuery->limit(50)->get() as $pendingDoc) {
            SendEcfDocument::dispatch($pendingDoc->id);
        }

        // 2. Consultar en lote (hasta 100 por llamada) los e-CF ya recibidos por MSeller pero aún no finales
        $pendingSyncQuery = EcfDocument::with(['company', 'invoice.company'])
            ->where('status', 'received')
            ->whereNotNull('encf');

        if ($this->companyId) {
            $pendingSyncQuery->where('company_id', $this->companyId);
        }

        $grouped = $pendingSyncQuery->limit(300)->get()->groupBy(function (EcfDocument $doc): string {
            $compId = $doc->company_id ?: $doc->invoice?->company_id ?: 0;

            return $compId.'|'.($doc->environment ?: 'TesteCF');
        });

        foreach ($grouped as $groupKey => $docs) {
            [$compId, $environment] = explode('|', $groupKey, 2);
            $company = (int) $compId > 0 ? Company::find((int) $compId) : null;

            if (! $mseller->isConfigured($company, $environment)) {
                continue;
            }

            foreach ($docs->chunk(100) as $chunk) {
                $encfs = $chunk->pluck('encf')->filter()->values()->all();
                if ($encfs === []) {
                    continue;
                }

                try {
                    $batchResponse = $mseller->documentStatusBatch($encfs, $company, $environment);
                    $results = $batchResponse['results'] ?? $batchResponse['documents'] ?? [];
                    $byEncf = collect($results)->keyBy(fn ($item) => (string) ($item['ecf'] ?? $item['encf'] ?? ''));

                    foreach ($chunk as $doc) {
                        $item = $byEncf->get((string) $doc->encf);
                        if (! is_array($item)) {
                            continue;
                        }

                        $mapped = MSellerEcfService::normalizeStatus((string) ($item['status'] ?? $item['estado'] ?? ''));
                        $prevStatus = $doc->status;

                        $updates = [
                            'mseller_status' => $mapped['mseller_status'],
                        ];

                        if (filled($item['internalTrackId'] ?? null)) {
                            $updates['internal_track_id'] = (string) $item['internalTrackId'];
                        }
                        if (filled($item['trackId'] ?? null)) {
                            $updates['dgii_track_id'] = (string) $item['trackId'];
                        }
                        if (filled($item['securityCode'] ?? null) && blank($doc->security_code)) {
                            $updates['security_code'] = (string) $item['securityCode'];
                        }
                        if (filled($item['qr_url'] ?? $item['qrUrl'] ?? null)) {
                            $updates['qr_url'] = (string) ($item['qr_url'] ?? $item['qrUrl']);
                        }

                        if (in_array($mapped['status'], ['accepted', 'accepted_conditional'], true)) {
                            $updates['status'] = $mapped['status'];
                            $updates['accepted_at'] = $doc->accepted_at ?: now();
                            $updates['last_error'] = null;
                            $updates['is_contingency'] = false;
                        } elseif (in_array($mapped['status'], ['rejected', 'error'], true)) {
                            $updates['status'] = $mapped['status'];
                            $updates['rejected_at'] = now();
                            $updates['last_error'] = (string) ($item['message'] ?? $item['error'] ?? 'Rechazado por DGII.');
                        }

                        $doc->update($updates);

                        if ($prevStatus !== $doc->status) {
                            EcfStatusLog::create([
                                'company_id' => $company?->id ?? $doc->company_id,
                                'ecf_document_id' => $doc->id,
                                'encf' => $doc->encf,
                                'event_type' => 'SYNC_BATCH',
                                'from_status' => $prevStatus,
                                'to_status' => $doc->status,
                                'mseller_status' => $doc->mseller_status,
                                'payload' => $item,
                            ]);
                        }
                    }
                } catch (Throwable $e) {
                    Log::warning('Batch e-CF sync failed for tenant', [
                        'company_id' => $company?->id,
                        'environment' => $environment,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        }
    }
}

