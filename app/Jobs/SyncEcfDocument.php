<?php

namespace App\Jobs;

use App\Models\EcfDocument;
use App\Models\EcfStatusLog;
use App\Services\MSellerEcfService;
use App\Services\ZarelaFactEcfService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

class SyncEcfDocument implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 4;
    public array $backoff = [30, 90, 180, 300];

    public function __construct(public int $ecfDocumentId, public bool $force = false) {}

    public function handle(MSellerEcfService $mseller, ZarelaFactEcfService $zarelaFact): void
    {
        $ecf = EcfDocument::with(['company', 'sale.station.company', 'invoice.company'])->find($this->ecfDocumentId);
        if (! $ecf || (! $this->force && $ecf->isFinalStatus())) {
            return;
        }

        $isZarelaFact = (bool) config('services.zarelafact.enabled')
            && config('services.zarelafact.provider') === 'zarelafact';

        if ($isZarelaFact && blank($ecf->request_id)) {
            return;
        }

        $company = $ecf->company ?: $ecf->sale?->station?->company ?: $ecf->invoice?->company;

        $response = $isZarelaFact
            ? $zarelaFact->documentStatus((string) $ecf->request_id, $company)
            : $mseller->documentStatus((string) $ecf->encf, $company, $ecf->environment ?: null);

        $result = $response['documents'][0] ?? $response['results'][0] ?? $response[0] ?? $response;
        $rawStatus = (string) ($result['status'] ?? $result['estado'] ?? '');
        $mapped = MSellerEcfService::normalizeStatus($rawStatus);

        $previousStatus = $ecf->status;
        $updates = [
            'response_payload' => $response,
            'mseller_status' => $mapped['mseller_status'],
        ];

        if (filled($result['internalTrackId'] ?? null)) {
            $updates['internal_track_id'] = (string) $result['internalTrackId'];
        }
        if (filled($result['trackId'] ?? $result['dgiiTrackId'] ?? null)) {
            $updates['dgii_track_id'] = (string) ($result['trackId'] ?? $result['dgiiTrackId']);
        }
        if (filled($result['securityCode'] ?? $result['codigoSeguridad'] ?? null) && blank($ecf->security_code)) {
            $updates['security_code'] = (string) ($result['securityCode'] ?? $result['codigoSeguridad']);
        }
        if (filled($result['qr_url'] ?? $result['qrUrl'] ?? $result['qr'] ?? null)) {
            $updates['qr_url'] = (string) ($result['qr_url'] ?? $result['qrUrl'] ?? $result['qr']);
        }
        if (filled($result['signedDate'] ?? null)) {
            $updates['signed_date'] = (string) $result['signedDate'];
        }
        if (filled($result['signedXml'] ?? null)) {
            $updates['signed_xml'] = (string) $result['signedXml'];
        }
        if (is_array($result['messages'] ?? $result['mensajes'] ?? null)) {
            $updates['dgii_messages'] = $result['messages'] ?? $result['mensajes'];
        }

        if (in_array($mapped['status'], ['accepted', 'accepted_conditional'], true)) {
            $updates['status'] = $mapped['status'];
            $updates['accepted_at'] = $ecf->accepted_at ?: now();
            $updates['last_error'] = $mapped['status'] === 'accepted_conditional'
                ? EcfDocument::formatResponseDiagnostics($result)
                : null;
            $updates['is_contingency'] = false;
        } elseif ($mapped['status'] === 'rejected' || $mapped['status'] === 'error') {
            $updates['status'] = $mapped['status'];
            $updates['rejected_at'] = now();
            $updates['last_error'] = EcfDocument::formatResponseDiagnostics($result) ?? 'El proveedor o la DGII rechazó el e-CF.';
        } elseif (! $this->force && $this->attempts() < $this->tries) {
            $ecf->update($updates);
            $delay = $this->backoff[$this->attempts() - 1] ?? 60;
            $this->release($delay);

            return;
        }

        $ecf->update($updates);

        if ($previousStatus !== $ecf->status) {
            EcfStatusLog::create([
                'company_id' => $company?->id ?? $ecf->company_id,
                'ecf_document_id' => $ecf->id,
                'encf' => $ecf->encf,
                'event_type' => 'STATUS_SYNC',
                'from_status' => $previousStatus,
                'to_status' => $ecf->status,
                'mseller_status' => $ecf->mseller_status,
                'payload' => is_array($result) ? $result : ['raw' => $result],
            ]);
        }
    }

    public function failed(Throwable $exception): void
    {
        Log::error('e-CF status synchronization failed', [
            'ecf_document_id' => $this->ecfDocumentId,
            'exception' => $exception,
        ]);
    }
}
