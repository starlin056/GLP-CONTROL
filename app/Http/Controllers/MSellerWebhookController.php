<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\EcfDocument;
use App\Models\EcfStatusLog;
use App\Services\MSellerEcfService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MSellerWebhookController extends Controller
{
    public function handle(Request $request): JsonResponse
    {
        if ($request->isMethod('get')) {
            return response()->json([
                'ok' => true,
                'status' => 'active',
                'service' => 'MSeller e-CF Webhook Receiver',
                'message' => 'El endpoint de webhook está activo y listo para recibir eventos POST firmados de MSeller.',
            ], 200);
        }

        $rawBody = (string) $request->getContent();
        $signatureHeader = (string) $request->header('X-Ecf-Signature', '');

        if ($signatureHeader === '') {
            return response()->json(['error' => 'Missing signature'], 401);
        }

        $parsed = $this->parseSignature($signatureHeader);
        if (! $parsed) {
            return response()->json(['error' => 'Invalid signature format'], 401);
        }

        if (abs(time() - $parsed['timestamp']) > 300) {
            return response()->json(['error' => 'Expired webhook timestamp'], 401);
        }

        $payload = json_decode($rawBody, true);
        if (! is_array($payload)) {
            return response()->json(['error' => 'Invalid JSON payload'], 400);
        }

        $company = $this->resolveCompanyAndVerify($payload, $rawBody, $parsed['timestamp'], $parsed['hash']);
        if ($company === false) {
            return response()->json(['error' => 'Signature verification failed'], 401);
        }

        // Evento de prueba desde el panel de MSeller o Portal e-CF SellerNet (ignorado para documentos reales, responde 200 OK)
        $eventHeader = strtoupper(trim((string) $request->header('X-Ecf-Event', '')));
        $eventPayload = strtoupper(trim((string) ($payload['eventType'] ?? $payload['event'] ?? '')));
        $isTestEvent = filter_var($request->header('X-Ecf-Test', false), FILTER_VALIDATE_BOOLEAN)
            || filter_var($payload['test'] ?? false, FILTER_VALIDATE_BOOLEAN)
            || filter_var(($payload['data'] ?? [])['test'] ?? false, FILTER_VALIDATE_BOOLEAN)
            || filter_var($payload['is_test'] ?? false, FILTER_VALIDATE_BOOLEAN)
            || $eventHeader === 'WEBHOOK_PING_TEST'
            || $eventPayload === 'WEBHOOK_PING_TEST'
            || str_starts_with($eventPayload, 'TEST')
            || str_ends_with($eventPayload, '_TEST');

        if ($isTestEvent) {
            \Illuminate\Support\Facades\Log::info('MSeller Webhook [TEST EVENT IGNORED]: Evento de prueba recibido e ignorado correctamente.', [
                'event' => $eventPayload ?: ($eventHeader ?: 'TEST'),
                'deliveryId' => $request->header('X-Ecf-Delivery-Id'),
                'company_id' => $company instanceof Company ? $company->id : null,
                'eNCF' => $payload['eNCF'] ?? $payload['encf'] ?? null,
            ]);

            return response()->json([
                'ok' => true,
                'received' => true,
                'test' => true,
                'event' => $eventPayload ?: ($eventHeader ?: 'TEST'),
                'company_id' => $company instanceof Company ? $company->id : null,
                'message' => 'Test event received and acknowledged cleanly.',
            ], 200);
        }

        $deliveryId = trim((string) $request->header('X-Ecf-Delivery-Id', ''));
        if ($deliveryId !== '' && EcfStatusLog::where('delivery_id', $deliveryId)->exists()) {
            return response()->json(['received' => true, 'duplicate' => true], 200);
        }

        $event = strtoupper((string) ($request->header('X-Ecf-Event') ?: ($payload['event'] ?? 'DOCUMENT_STATUS_UPDATE')));
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : $payload;
        $encf = (string) ($data['ecf'] ?? $data['encf'] ?? $data['eNCF'] ?? '');

        $ecfDoc = null;
        if ($encf !== '') {
            $query = EcfDocument::query()->where('encf', $encf);
            if ($company instanceof Company) {
                $query->where(function ($q) use ($company) {
                    $q->where('company_id', $company->id)
                        ->orWhereHas('invoice', fn ($iq) => $iq->where('company_id', $company->id));
                });
            }
            $ecfDoc = $query->latest('id')->first();
        }

        if ($event === 'DOCUMENT_STATUS_UPDATE' && $ecfDoc) {
            $rawStatus = (string) ($data['status'] ?? $data['estado'] ?? '');
            $mapped = MSellerEcfService::normalizeStatus($rawStatus);
            $previousStatus = $ecfDoc->status;

            $updates = [
                'status' => $mapped['status'],
                'mseller_status' => $mapped['mseller_status'],
            ];

            if (filled($data['trackId'] ?? $data['dgiiTrackId'] ?? null)) {
                $updates['dgii_track_id'] = (string) ($data['trackId'] ?? $data['dgiiTrackId']);
            }
            if (filled($data['internalTrackId'] ?? null)) {
                $updates['internal_track_id'] = (string) $data['internalTrackId'];
            }
            if (filled($data['securityCode'] ?? null) && blank($ecfDoc->security_code)) {
                $updates['security_code'] = (string) $data['securityCode'];
            }
            if (filled($data['qr_url'] ?? $data['qrUrl'] ?? null)) {
                $updates['qr_url'] = (string) ($data['qr_url'] ?? $data['qrUrl']);
            }
            if (is_array($data['messages'] ?? $data['mensajes'] ?? null)) {
                $updates['dgii_messages'] = $data['messages'] ?? $data['mensajes'];
            }

            if (in_array($mapped['status'], ['accepted', 'accepted_conditional'], true)) {
                $updates['accepted_at'] = $ecfDoc->accepted_at ?: now();
                $updates['last_error'] = null;
                $updates['is_contingency'] = false;
            } elseif ($mapped['status'] === 'rejected' || $mapped['status'] === 'error') {
                $updates['rejected_at'] = now();
                $updates['last_error'] = (string) ($data['message'] ?? $data['error'] ?? ($data['messages'][0]['valor'] ?? 'Documento rechazado por DGII.'));
            }

            $ecfDoc->update($updates);

            EcfStatusLog::create([
                'company_id' => $company instanceof Company ? $company->id : $ecfDoc->company_id,
                'ecf_document_id' => $ecfDoc->id,
                'encf' => $encf,
                'event_type' => $event,
                'delivery_id' => $deliveryId !== '' ? $deliveryId : null,
                'from_status' => $previousStatus,
                'to_status' => $mapped['status'],
                'mseller_status' => $mapped['mseller_status'],
                'payload' => $payload,
            ]);

            return response()->json(['received' => true], 200);
        }

        if ($event === 'COMMERCIAL_APPROVAL' && $ecfDoc) {
            $approvalState = strtolower((string) ($data['approvalStatus'] ?? $data['status'] ?? 'approved'));
            $ecfDoc->update([
                'commercial_approval_status' => str_contains($approvalState, 'rej') || str_contains($approvalState, 'rech') ? 'rejected' : 'approved',
            ]);

            EcfStatusLog::create([
                'company_id' => $company instanceof Company ? $company->id : $ecfDoc->company_id,
                'ecf_document_id' => $ecfDoc->id,
                'encf' => $encf,
                'event_type' => $event,
                'delivery_id' => $deliveryId !== '' ? $deliveryId : null,
                'from_status' => $ecfDoc->status,
                'to_status' => $ecfDoc->status,
                'mseller_status' => $ecfDoc->mseller_status,
                'payload' => $payload,
            ]);

            return response()->json(['received' => true], 200);
        }

        // INCOMING_INVOICE u otros eventos de auditoría
        EcfStatusLog::create([
            'company_id' => $company instanceof Company ? $company->id : $ecfDoc?->company_id,
            'ecf_document_id' => $ecfDoc?->id,
            'encf' => $encf !== '' ? $encf : null,
            'event_type' => $event,
            'delivery_id' => $deliveryId !== '' ? $deliveryId : null,
            'from_status' => $ecfDoc?->status,
            'to_status' => $ecfDoc?->status,
            'mseller_status' => $ecfDoc?->mseller_status,
            'payload' => $payload,
        ]);

        return response()->json(['received' => true], 200);
    }

    /**
     * @return array{timestamp: int, hash: string}|null
     */
    private function parseSignature(string $header): ?array
    {
        $parts = explode(',', $header);
        $timestamp = null;
        $hash = null;

        foreach ($parts as $part) {
            [$k, $v] = array_pad(explode('=', trim($part), 2), 2, null);
            if ($k === 't' && is_numeric($v)) {
                $timestamp = (int) $v;
            } elseif ($k === 'sha256' && filled($v)) {
                $hash = strtolower(trim($v));
            }
        }

        if ($timestamp === null || $hash === null) {
            return null;
        }

        return ['timestamp' => $timestamp, 'hash' => $hash];
    }

    /**
     * Verifica HMAC-SHA256("{timestamp}.{rawBody}", secret) contra la empresa correspondiente o secreto global.
     */
    private function resolveCompanyAndVerify(array $payload, string $rawBody, int $timestamp, string $providedHash): Company|null|false
    {
        $signedMessage = $timestamp.'.'.$rawBody;
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : $payload;
        $rnc = preg_replace('/\D+/', '', (string) ($data['rnc'] ?? $data['rncEmisor'] ?? $payload['rnc'] ?? ''));

        // 1. Intentar con la empresa que coincide con el RNC
        if ($rnc !== '') {
            $matched = Company::query()->get()->filter(
                fn (Company $c) => preg_replace('/\D+/', '', (string) $c->tax_id) === $rnc
            );
            foreach ($matched as $candidate) {
                $secret = (string) ($candidate->mseller_webhook_secret ?? '');
                if ($secret !== '' && $this->verifyHash($signedMessage, $secret, $providedHash)) {
                    return $candidate;
                }
            }
        }

        // 2. Si no coincide el RNC o es un evento de prueba con RNC ficticio, probar contra empresas con secreto
        $allWithSecrets = Company::query()->whereNotNull('mseller_webhook_secret')->get();
        foreach ($allWithSecrets as $candidate) {
            $secret = (string) ($candidate->mseller_webhook_secret ?? '');
            if ($secret !== '' && $this->verifyHash($signedMessage, $secret, $providedHash)) {
                return $candidate;
            }
        }

        // 3. Fallback a secretos globales explícitos en .env (MSELLER_WEBHOOK_SECRET o SELLERNET_WEBHOOK_SECRET)
        $globalSecrets = array_filter(array_unique([
            trim((string) config('services.mseller.webhook_secret', '')),
            trim((string) config('services.sellernet.env_webhook_secret', '')),
            app()->environment(['local', 'testing']) ? trim((string) config('services.sellernet.webhook_secret', '')) : '',
        ]), fn (string $s) => $s !== '');

        foreach ($globalSecrets as $globalSecret) {
            if ($this->verifyHash($signedMessage, $globalSecret, $providedHash)) {
                return $allWithSecrets->first() ?: Company::first();
            }
        }

        return false;
    }

    private function verifyHash(string $signedMessage, string $secret, string $providedHash): bool
    {
        $cleanSecret = str_starts_with($secret, 'whsec_') ? substr($secret, 6) : $secret;

        return hash_equals(hash_hmac('sha256', $signedMessage, $secret), $providedHash)
            || hash_equals(hash_hmac('sha256', $signedMessage, $cleanSecret), $providedHash);
    }
}

