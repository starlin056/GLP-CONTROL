<?php

namespace App\Services;

use App\Models\Company;
use App\Models\EcfDocument;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Concilia por lotes los e-CF locales pendientes (e.g. heredados de MSeller) contra el estado oficial DGII vía Motor propio.
 */
class EcfReconciliationService
{
    public function __construct(private readonly MSellerEcfService $mseller) {}

    /**
     * @param  array<int, string>  $statuses
     * @return array{
     *   ok: bool,
     *   processed: int,
     *   last_id: int,
     *   remaining: int,
     *   total_pending: int,
     *   accepted: int,
     *   accepted_conditional: int,
     *   rejected: int,
     *   not_found: int,
     *   still_pending: int,
     *   errors: int,
     *   items: array<int, array<string, mixed>>
     * }
     */
    public function reconcileBatch(
        Company $company,
        ?string $environment = null,
        int $batchSize = 25,
        array $statuses = ['received', 'queued', 'sending'],
        int $afterId = 0
    ): array {
        $batchSize = max(1, min(100, $batchSize));
        $normalizedEnv = ($environment !== null && $environment !== '' && $environment !== 'all')
            ? $environment
            : null;

        $baseQuery = EcfDocument::query()
            ->where('company_id', $company->id)
            ->whereIn('status', $statuses)
            ->when($normalizedEnv !== null, fn ($q) => $q->where('environment', $normalizedEnv));

        $docs = (clone $baseQuery)
            ->with('invoice')
            ->when($afterId > 0, fn ($q) => $q->where('id', '>', $afterId))
            ->orderBy('id')
            ->limit($batchSize)
            ->get();

        if ($docs->isEmpty()) {
            return [
                'ok' => true,
                'processed' => 0,
                'last_id' => $afterId,
                'remaining' => 0,
                'total_pending' => (clone $baseQuery)->count(),
                'accepted' => 0,
                'accepted_conditional' => 0,
                'rejected' => 0,
                'not_found' => 0,
                'still_pending' => 0,
                'errors' => 0,
                'items' => [],
            ];
        }

        $companyRnc = preg_replace('/\D+/', '', (string) $company->tax_id) ?? '';
        $summary = [
            'ok' => true,
            'processed' => 0,
            'last_id' => (int) $docs->last()->id,
            'remaining' => 0,
            'total_pending' => 0,
            'accepted' => 0,
            'accepted_conditional' => 0,
            'rejected' => 0,
            'not_found' => 0,
            'still_pending' => 0,
            'errors' => 0,
            'items' => [],
        ];

        foreach ($docs->groupBy(fn (EcfDocument $doc): string => $doc->environment ?: $company->activeMsellerEnvironment()) as $env => $envDocs) {
            $payloadItems = $envDocs->map(function (EcfDocument $doc) use ($companyRnc): array {
                $buyerTaxId = preg_replace('/\D+/', '', (string) ($doc->invoice?->customer_tax_id ?? '')) ?? '';

                return array_filter([
                    'encf' => (string) $doc->encf,
                    'securityCode' => filled($doc->security_code) ? (string) $doc->security_code : null,
                    'rncComprador' => $buyerTaxId !== '' ? $buyerTaxId : null,
                    'tipoEcf' => $this->resolveTipoEcf($doc),
                    'montoTotal' => $doc->invoice?->total !== null ? (float) $doc->invoice->total : null,
                    'rnc' => $companyRnc !== '' ? $companyRnc : null,
                ], fn ($value): bool => $value !== null && $value !== '');
            })->values()->all();

            try {
                $response = $this->mseller->reconcileDocumentStatusesFromEngine($company, (string) $env, $payloadItems);
            } catch (Throwable $e) {
                Log::warning('Error consultando lote de conciliación DGII en el motor fiscal.', [
                    'company_id' => $company->id,
                    'environment' => $env,
                    'count' => $envDocs->count(),
                    'error' => $e->getMessage(),
                ]);
                $summary['ok'] = false;
                foreach ($envDocs as $doc) {
                    $summary['processed']++;
                    $summary['errors']++;
                    $summary['items'][] = [
                        'id' => $doc->id,
                        'encf' => $doc->encf,
                        'status' => $doc->status,
                        'label' => $doc->statusLabel(),
                        'error' => $e->getMessage(),
                    ];
                }
                continue;
            }

            $rowsByEncf = $this->indexResponseRows($response);
            foreach ($envDocs as $doc) {
                $summary['processed']++;
                $key = strtoupper(trim((string) $doc->encf));
                $row = $rowsByEncf[$key] ?? null;

                if (! is_array($row)) {
                    $summary['still_pending']++;
                    $summary['items'][] = [
                        'id' => $doc->id,
                        'encf' => $doc->encf,
                        'status' => $doc->status,
                        'label' => $doc->statusLabel(),
                        'message' => 'Sin respuesta puntual del motor para este comprobante.',
                    ];
                    continue;
                }

                $outcome = $this->applyRemoteResult($doc, $row);
                $summary[$outcome['counter']]++;
                $summary['items'][] = $outcome['item'];
            }
        }

        $summary['remaining'] = (clone $baseQuery)->where('id', '>', $summary['last_id'])->count();
        $summary['total_pending'] = (clone $baseQuery)->count();

        return $summary;
    }

    /**
     * @param  array<string, mixed>  $response
     * @return array<string, array<string, mixed>>
     */
    private function indexResponseRows(array $response): array
    {
        $rows = $response['results'] ?? $response['items'] ?? (array_is_list($response) ? $response : []);
        if (! is_array($rows)) {
            return [];
        }

        $indexed = [];
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $encf = strtoupper(trim((string) ($row['encf'] ?? $row['eNCF'] ?? '')));
            if ($encf !== '') {
                $indexed[$encf] = $row;
            }
        }

        return $indexed;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{counter: string, item: array<string, mixed>}
     */
    private function applyRemoteResult(EcfDocument $doc, array $row): array
    {
        $rawCode = $row['codigo'] ?? $row['code'] ?? null;
        $rawEstado = trim((string) ($row['estado'] ?? $row['status'] ?? $row['msellerStatus'] ?? ''));
        $estadoLower = mb_strtolower($rawEstado);
        $messages = $row['mensajes'] ?? $row['messages'] ?? null;
        $diagnostic = $this->extractDiagnostic($row, $messages);
        $trackId = trim((string) ($row['trackId'] ?? $row['track_id'] ?? ''));

        $mapped = $this->mapOutcome($rawCode, $estadoLower, $rawEstado, $row);
        if ($mapped['status'] === null) {
            return [
                'counter' => 'errors',
                'item' => [
                    'id' => $doc->id,
                    'encf' => $doc->encf,
                    'status' => $doc->status,
                    'label' => $doc->statusLabel(),
                    'message' => $diagnostic ?: 'Error consultando estado en DGII.',
                ],
            ];
        }

        $beforeStatus = $doc->status;
        $existingPayload = is_array($doc->response_payload) ? $doc->response_payload : [];

        // Nunca reescribir security_code para respetar el modelo inmutable Ley 32-23
        $updates = [
            'status' => $mapped['status'],
            'mseller_status' => $mapped['label'],
            'response_payload' => array_merge($existingPayload, [
                'reconciled_at' => now()->toIso8601String(),
                'reconciliation' => $row,
            ]),
        ];

        if ($trackId !== '' && blank($doc->dgii_track_id)) {
            $updates['dgii_track_id'] = $trackId;
        }
        if (is_array($messages) && $messages !== []) {
            $updates['dgii_messages'] = $messages;
        }

        if (in_array($mapped['status'], ['accepted', 'accepted_conditional'], true)) {
            $updates['accepted_at'] = $doc->accepted_at ?? now();
            $updates['last_error'] = $mapped['status'] === 'accepted_conditional' ? $diagnostic : null;
        } elseif ($mapped['status'] === 'rejected') {
            $updates['rejected_at'] = $doc->rejected_at ?? now();
            $updates['last_error'] = $diagnostic ?: 'Rechazado por la DGII durante conciliación.';
        } elseif ($mapped['status'] === 'not_found') {
            $updates['last_error'] = $diagnostic ?: 'La DGII indicó código 0 (No encontrado) para este comprobante.';
        }

        $doc->forceFill($updates)->save();

        if ($beforeStatus !== $mapped['status']) {
            $doc->statusLogs()->create([
                'company_id' => $doc->company_id,
                'encf' => $doc->encf,
                'event_type' => 'dgii.reconciliation',
                'from_status' => $beforeStatus,
                'to_status' => $mapped['status'],
                'mseller_status' => $mapped['label'],
                'payload' => $row,
                'created_at' => now(),
            ]);
        }

        return [
            'counter' => $mapped['counter'],
            'item' => [
                'id' => $doc->id,
                'encf' => $doc->encf,
                'status' => $doc->status,
                'label' => $mapped['label'],
                'message' => $doc->last_error,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{status: ?string, label: string, counter: string}
     */
    private function mapOutcome(mixed $rawCode, string $estadoLower, string $rawEstado, array $row): array
    {
        if ($rawCode === 0 || $rawCode === '0' || str_contains($estadoLower, 'no encontrado')) {
            return ['status' => 'not_found', 'label' => 'No encontrado en DGII', 'counter' => 'not_found'];
        }
        if ($rawCode === 4 || $rawCode === '4' || str_contains($estadoLower, 'aceptado condicional')) {
            return ['status' => 'accepted_conditional', 'label' => 'Aceptado Condicional', 'counter' => 'accepted_conditional'];
        }
        if ($rawCode === 1 || $rawCode === '1' || $estadoLower === 'aceptado' || str_contains($estadoLower, 'aceptad')) {
            return ['status' => 'accepted', 'label' => 'Aceptado', 'counter' => 'accepted'];
        }
        if ($rawCode === 2 || $rawCode === '2' || str_contains($estadoLower, 'rechazad')) {
            return ['status' => 'rejected', 'label' => 'Rechazado', 'counter' => 'rejected'];
        }
        if (($row['ok'] ?? true) === false && $rawCode === null && ! str_contains($estadoLower, 'proceso')) {
            return ['status' => null, 'label' => 'Error de consulta', 'counter' => 'errors'];
        }
        if ($rawCode === 3 || $rawCode === '3' || str_contains($estadoLower, 'proceso') || str_contains($estadoLower, 'recibid') || str_contains($estadoLower, 'cola') || $estadoLower === '') {
            return ['status' => 'received', 'label' => $rawEstado !== '' ? $rawEstado : 'En Proceso DGII', 'counter' => 'still_pending'];
        }

        return ['status' => null, 'label' => 'Error de consulta', 'counter' => 'errors'];
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function extractDiagnostic(array $row, mixed $messages): ?string
    {
        if (is_array($messages)) {
            $diagnostic = EcfDocument::formatResponseDiagnostics(['messages' => $messages]);
            if (filled($diagnostic)) {
                return $diagnostic;
            }
        }

        $text = trim((string) ($row['errorMessage'] ?? $row['message'] ?? $row['error'] ?? ''));

        return $text !== '' ? $text : null;
    }

    private function resolveTipoEcf(EcfDocument $doc): string
    {
        $source = trim((string) ($doc->document_type ?: $doc->encf));
        if (preg_match('/(\d{2})/', $source, $match)) {
            return $match[1];
        }

        return '32';
    }
}
