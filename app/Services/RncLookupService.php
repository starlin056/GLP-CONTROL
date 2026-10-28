<?php

namespace App\Services;

use App\Models\CustomerTaxProfile;
use App\Models\CustomerTaxVerification;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class RncLookupService
{
    public static function normalize(string $taxId): string
    {
        return preg_replace('/\D+/', '', trim($taxId));
    }

    public function lookup(int $companyId, string $taxId): CustomerTaxProfile
    {
        $normalized = self::normalize($taxId);
        if (! in_array(strlen($normalized), [9, 11], true)) {
            throw ValidationException::withMessages(['customer_tax_id' => 'El RNC debe tener 9 dígitos o la cédula 11 dígitos.']);
        }

        $profile = CustomerTaxProfile::where('company_id', $companyId)->where('tax_id', $normalized)->first();
        $cacheDays = max(1, (int) config('services.rnc_lookup.cache_days', 30));
        if ($profile?->last_verified_at?->gte(now()->subDays($cacheDays)) && $this->isActive($profile->tax_status)) {
            return $profile;
        }

        try {
            $official = $this->consult($taxId);
        } catch (ValidationException $exception) {
            $this->recordVerification($companyId, $profile?->id, $normalized, 422, 'RECHAZADO', hash('sha256', $normalized), []);
            throw $exception;
        }

        $profile = CustomerTaxProfile::updateOrCreate(
            ['company_id' => $companyId, 'tax_id' => $official['tax_id']],
            [
                'identification_type' => $official['identification_type'],
                'legal_name' => $official['legal_name'],
                'trade_name' => $official['trade_name'],
                'address' => $official['address'],
                'economic_activity' => $official['economic_activity'],
                'started_at' => $official['started_at'],
                'tax_status' => $official['tax_status'],
                'payment_regime' => $official['payment_regime'],
                'source' => 'rnc_lookup_api',
                'verification_hash' => $official['verification_hash'],
                'last_verified_at' => now(),
                'source_payload' => $official['payload'],
            ],
        );

        $this->recordVerification($companyId, $profile->id, $official['tax_id'], $official['http_status'], $official['tax_status'], $official['verification_hash'], $official['payload']);

        return $profile;
    }

    /** @return array<string, mixed> */
    public function consult(string $taxId): array
    {
        $normalized = self::normalize($taxId);
        if (! in_array(strlen($normalized), [9, 11], true)) {
            throw ValidationException::withMessages(['customer_tax_id' => 'El RNC debe tener 9 dígitos o la cédula 11 dígitos.']);
        }

        $cacheKey = 'rnc-consulta:'.$normalized;
        $cached = Cache::get($cacheKey);
        if (is_array($cached) && $this->isActive($cached['tax_status'] ?? null)) {
            return $cached;
        }

        $official = $this->requestOfficialRecord($normalized);
        Cache::put($cacheKey, $official, now()->addDays(max(1, (int) config('services.rnc_lookup.cache_days', 30))));

        return $official;
    }

    /** @return array<string, mixed> */
    private function requestOfficialRecord(string $normalized): array
    {
        $baseUrl = rtrim((string) config('services.rnc_lookup.base_url'), '/');
        try {
            $response = Http::acceptJson()
                ->timeout((int) config('services.rnc_lookup.timeout', 5))
                ->retry(1, 250)
                ->get($baseUrl.'/api/consulta', ['rnc' => $normalized]);
        } catch (\Throwable) {
            throw ValidationException::withMessages(['customer_tax_id' => 'El servicio de consulta RNC no está disponible. Inténtelo nuevamente.']);
        }

        $payload = $response->json();
        $payload = is_array($payload) ? $payload : [];
        $hash = hash('sha256', json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $resultStatus = strtoupper(trim((string) ($payload['estado'] ?? 'NO_ENCONTRADO')));
        $legalName = trim((string) ($payload['nombre_razon_social'] ?? ''));
        $found = $response->successful() && ($payload['error'] ?? true) === false && $legalName !== '';

        if (! $found) {
            throw ValidationException::withMessages(['customer_tax_id' => 'El RNC o la cédula no existe en la DGII. Use el número real del contribuyente.']);
        }

        if (! $this->isActive($resultStatus)) {
            throw ValidationException::withMessages(['customer_tax_id' => "El contribuyente está {$resultStatus}. Solo se aceptan RNC o cédulas activos."]);
        }

        $startedAt = null;
        if (filled($payload['fecha_inicio'] ?? null)) {
            try {
                $startedAt = Carbon::createFromFormat('d/m/Y', $payload['fecha_inicio'])->toDateString();
            } catch (\Throwable) {
                $startedAt = null;
            }
        }

        return [
            'tax_id' => $normalized,
            'identification_type' => strlen($normalized) === 9 ? 'rnc' : 'cedula',
            'legal_name' => $legalName,
            'trade_name' => filled($payload['nombre_comercial'] ?? null) ? trim((string) $payload['nombre_comercial']) : null,
            'address' => filled($payload['direccion'] ?? null) ? trim((string) $payload['direccion']) : null,
            'economic_activity' => filled($payload['actividad_economica'] ?? null) ? trim((string) $payload['actividad_economica']) : null,
            'started_at' => $startedAt,
            'tax_status' => $resultStatus,
            'payment_regime' => filled($payload['regimen_de_pagos'] ?? null) ? trim((string) $payload['regimen_de_pagos']) : null,
            'verification_hash' => $hash,
            'http_status' => $response->status(),
            'payload' => $payload,
        ];
    }

    private function isActive(?string $status): bool
    {
        return strtoupper(trim((string) $status)) === 'ACTIVO';
    }

    private function recordVerification(int $companyId, ?int $profileId, string $taxId, int $httpStatus, string $resultStatus, string $hash, array $payload): void
    {
        CustomerTaxVerification::create([
            'company_id' => $companyId,
            'customer_tax_profile_id' => $profileId,
            'tax_id' => $taxId,
            'source' => 'rnc_lookup_api',
            'http_status' => $httpStatus,
            'result_status' => $resultStatus,
            'verification_hash' => $hash,
            'response_payload' => $payload,
            'verified_at' => now(),
        ]);
    }
}
