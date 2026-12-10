<?php

namespace App\Jobs;

use App\Models\EcfDocument;
use App\Models\EcfStatusLog;
use App\Services\EcfPayloadBuilder;
use App\Services\MSellerEcfService;
use App\Services\ZarelaFactEcfService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

class SendEcfDocument implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $timeout = 60;

    public function __construct(
        public int $ecfDocumentId,
        public ?int $customTimeout = null
    ) {}

    public function handle(
        MSellerEcfService $mseller,
        ZarelaFactEcfService $zarelaFact,
        EcfPayloadBuilder $builder
    ): void {
        $ecf = EcfDocument::with([
            'company',
            'invoice.items',
            'invoice.fiscalAuthorization',
            'invoice.referenceInvoice',
            'invoice.company',
            'sale.station.company',
        ])->findOrFail($this->ecfDocumentId);

        if ($ecf->isFinalStatus()) {
            return;
        }

        $company = $ecf->company ?: $ecf->sale?->station?->company ?: $ecf->invoice?->company;
        if (! $ecf->company_id && $company) {
            $ecf->company_id = $company->id;
        }

        $payload = $builder->build($ecf);
        $previousStatus = $ecf->status;
        $ecf->update([
            'company_id' => $ecf->company_id,
            'document_payload' => $payload,
            'status' => 'validating',
            'attempts_count' => (int) $ecf->attempts_count + 1,
        ]);

        $isZarelaFact = (bool) config('services.zarelafact.enabled')
            && config('services.zarelafact.provider') === 'zarelafact';
        $providerName = $isZarelaFact ? 'ZarelaFact' : 'MSeller';

        try {
            $validateBeforeSend = $isZarelaFact
                ? (bool) config('services.zarelafact.validate_before_send', true)
                : (bool) config('services.mseller.validate_before_send', false);

            if ($validateBeforeSend) {
                $validation = $isZarelaFact
                    ? $zarelaFact->validateDocument($payload, $company)
                    : $mseller->validateDocument($payload, $company, $ecf->environment ?: null);

                $ecf->update(['validation_response' => $validation]);
                if (array_key_exists('valid', $validation) && ($validation['valid'] ?? false) !== true) {
                    $this->reject($ecf, (string) ($validation['message'] ?? "{$providerName} no validó el documento."));

                    return;
                }
            }

            $response = $isZarelaFact
                ? $zarelaFact->sendDocument($payload, $company)
                : $mseller->sendDocument($payload, $company, false, $this->customTimeout, $ecf->environment ?: null);

            $printing = $response['result']['printing'] ?? $response['printing'] ?? [];
            $rawStatus = (string) ($response['status'] ?? $response['estado'] ?? 'En Cola');
            $mapped = MSellerEcfService::normalizeStatus($rawStatus);

            $isRejected = in_array($mapped['status'], ['rejected', 'error'], true);

            $ecf->update([
                'status' => $mapped['is_final'] ? $mapped['status'] : 'received',
                'mseller_status' => $mapped['mseller_status'],
                'encf' => $response['ecf'] ?? $response['eNcf'] ?? $response['encf'] ?? $ecf->encf,
                'request_id' => $response['result']['documentId'] ?? $response['documentId'] ?? $response['id'] ?? $response['correlationId'] ?? null,
                'internal_track_id' => $response['result']['internalTrackId'] ?? $response['internalTrackId'] ?? $response['trackId'] ?? $response['documentId'] ?? null,
                'dgii_track_id' => $response['dgiiTrackId'] ?? $response['trackId'] ?? $ecf->dgii_track_id,
                'security_code' => $printing['securityCode'] ?? $response['securityCode'] ?? $response['codigoSeguridad'] ?? $ecf->security_code,
                'qr_url' => $printing['qrUrl'] ?? $response['qr_url'] ?? $response['qrUrl'] ?? $response['qr'] ?? $response['qrCode'] ?? $ecf->qr_url,
                'signed_date' => $printing['signedDate'] ?? $response['signedDate'] ?? $response['fechaHoraFirma'] ?? $ecf->signed_date,
                'signed_xml' => filled($response['signedXml'] ?? null) ? (string) $response['signedXml'] : $ecf->signed_xml,
                'dgii_messages' => is_array($response['messages'] ?? $response['mensajes'] ?? null) ? ($response['messages'] ?? $response['mensajes']) : $ecf->dgii_messages,
                'response_payload' => $response,
                'sent_at' => now(),
                'accepted_at' => in_array($mapped['status'], ['accepted', 'accepted_conditional'], true) ? now() : $ecf->accepted_at,
                'rejected_at' => $isRejected ? now() : $ecf->rejected_at,
                'is_contingency' => false,
                'last_error' => ($isRejected || $mapped['status'] === 'accepted_conditional')
                    ? (EcfDocument::formatResponseDiagnostics($response) ?? ($isRejected ? 'Documento rechazado por DGII.' : null))
                    : null,
            ]);

            if ($ecf->invoice && $ecf->invoice->is_contingency) {
                $ecf->invoice->update(['is_contingency' => false, 'contingency_type' => null]);
            }

            EcfStatusLog::create([
                'company_id' => $company?->id,
                'ecf_document_id' => $ecf->id,
                'encf' => $ecf->encf,
                'event_type' => 'SUBMITTED',
                'from_status' => $previousStatus,
                'to_status' => $ecf->status,
                'mseller_status' => $ecf->mseller_status,
                'payload' => [
                    'provider' => $providerName,
                    'internalTrackId' => $ecf->internal_track_id,
                    'securityCode' => $ecf->security_code,
                ],
            ]);

            if ($isZarelaFact && filled($ecf->fresh()->request_id)) {
                SyncEcfDocument::dispatch($ecf->id)->delay(now()->addSeconds(30));
            } elseif (! $isZarelaFact && ! $ecf->isFinalStatus() && config('queue.default') !== 'sync') {
                SyncEcfDocument::dispatch($ecf->id)->delay(now()->addSeconds(30));
            }
        } catch (ConnectionException $exception) {
            // Decreto 587-24: Contingencia por falta de conectividad (ventana de 72 horas para transmitir)
            $deadline = $ecf->contingency_deadline_at ?: now()->addHours(72);
            $ecf->update([
                'status' => 'contingency_connectivity',
                'mseller_status' => 'Contingencia Conectividad (72h)',
                'is_contingency' => true,
                'contingency_deadline_at' => $deadline,
                'last_error' => 'Sin conectividad temporal con el proveedor fiscal. Encolado para retransmisión automática (plazo 72h): '.$exception->getMessage(),
            ]);
            if ($ecf->invoice) {
                $ecf->invoice->update([
                    'is_contingency' => true,
                    'contingency_type' => 'connectivity_72h',
                ]);
            }

            EcfStatusLog::create([
                'company_id' => $company?->id,
                'ecf_document_id' => $ecf->id,
                'encf' => $ecf->encf,
                'event_type' => 'CONTINGENCY_CONNECTIVITY',
                'from_status' => $previousStatus,
                'to_status' => 'contingency_connectivity',
                'mseller_status' => 'Contingencia Conectividad (72h)',
                'payload' => ['deadline' => $deadline->toIso8601String(), 'error' => $exception->getMessage()],
            ]);
        } catch (ValidationException $exception) {
            $this->reject($ecf, collect($exception->errors())->flatten()->first() ?: "{$providerName} rechazó el documento.");
        } catch (Throwable $exception) {
            $ecf->update(['status' => 'error', 'mseller_status' => 'Error', 'last_error' => $exception->getMessage()]);
            Log::error('e-CF submission failed', [
                'ecf_document_id' => $ecf->id,
                'provider' => $providerName,
                'exception' => $exception,
            ]);
            throw $exception;
        }
    }

    private function reject(EcfDocument $ecf, string $message): void
    {
        $ecf->update([
            'status' => 'rejected',
            'mseller_status' => 'Rechazado',
            'rejected_at' => now(),
            'last_error' => $message,
        ]);
    }
}
