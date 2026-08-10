<?php

namespace App\Services;

use App\Models\CustomerTaxProfile;
use App\Models\CustomerTaxVerification;
use Carbon\Carbon;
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
        if ($profile?->last_verified_at?->gte(now()->subDays($cacheDays))) {
            return $profile;
        }

        $baseUrl = rtrim((string) config('services.rnc_lookup.base_url'), '/');
        try {
            $response = Http::acceptJson()
                ->timeout((int) config('services.rnc_lookup.timeout', 5))
                ->retry(1, 250)
                ->get($baseUrl.'/api/v1/rnc/'.$normalized);
        } catch (\Throwable) {
            throw ValidationException::withMessages(['customer_tax_id' => 'El servicio de consulta RNC no está disponible. Inténtelo nuevamente.']);
        }

        $payload = $response->json();
        $hash = hash('sha256', json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $data = is_array($payload) ? ($payload['data'] ?? []) : [];
        $resultStatus = strtoupper((string) ($data['estado'] ?? 'NO_ENCONTRADO'));

        if (! $response->successful() || ! ($payload['exito'] ?? false) || blank($data['razon_social'] ?? null)) {
            CustomerTaxVerification::create([
                'company_id' => $companyId,
                'customer_tax_profile_id' => $profile?->id,
                'tax_id' => $normalized,
                'source' => 'rnc_lookup_api',
                'http_status' => $response->status(),
                'result_status' => $resultStatus,
                'verification_hash' => $hash,
                'response_payload' => is_array($payload) ? $payload : ['body' => (string) $response->body()],
                'verified_at' => now(),
            ]);

            throw ValidationException::withMessages(['customer_tax_id' => 'El RNC no pudo ser verificado. Revise el número e inténtelo nuevamente.']);
        }

        $startedAt = null;
        if (filled($data['fecha_inicio'] ?? null)) {
            try {
                $startedAt = Carbon::createFromFormat('d/m/Y', $data['fecha_inicio'])->toDateString();
            } catch (\Throwable) {
                $startedAt = null;
            }
        }

        $profile = CustomerTaxProfile::updateOrCreate(
            ['company_id' => $companyId, 'tax_id' => $normalized],
            [
                'identification_type' => strlen($normalized) === 9 ? 'rnc' : 'cedula',
                'legal_name' => trim((string) $data['razon_social']),
                'trade_name' => filled($data['nombre_comercial'] ?? null) ? trim((string) $data['nombre_comercial']) : null,
                'address' => filled($data['direccion'] ?? null) ? trim((string) $data['direccion']) : null,
                'economic_activity' => filled($data['actividad_economica'] ?? null) ? trim((string) $data['actividad_economica']) : null,
                'started_at' => $startedAt,
                'tax_status' => $resultStatus,
                'payment_regime' => filled($data['regimen_pago'] ?? null) ? trim((string) $data['regimen_pago']) : null,
                'source' => 'rnc_lookup_api',
                'verification_hash' => $hash,
                'last_verified_at' => now(),
                'source_payload' => $payload,
            ],
        );

        CustomerTaxVerification::create([
            'company_id' => $companyId,
            'customer_tax_profile_id' => $profile->id,
            'tax_id' => $normalized,
            'source' => 'rnc_lookup_api',
            'http_status' => $response->status(),
            'result_status' => $resultStatus,
            'verification_hash' => $hash,
            'response_payload' => $payload,
            'verified_at' => now(),
        ]);

        return $profile;
    }
}
