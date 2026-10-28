<?php

namespace App\Services;

use App\Models\Company;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class ZarelaFactEcfService
{
    public function enabled(): bool
    {
        return (bool) config('services.zarelafact.enabled', false);
    }

    public function environment(): string
    {
        return strtolower((string) config('services.zarelafact.environment', 'testecf'));
    }

    public function browserOrigin(): string
    {
        $configured = (string) config('services.zarelafact.browser_origin');
        if (filled($configured)) {
            $origin = $configured;
        } elseif (app()->bound('request') && request()->header('Origin')) {
            $origin = request()->header('Origin');
        } elseif (app()->bound('request') && request()->getSchemeAndHttpHost()) {
            $origin = request()->getSchemeAndHttpHost();
        } else {
            $origin = (string) config('app.url', 'http://localhost');
        }

        $parts = parse_url($origin);
        $scheme = $parts['scheme'] ?? 'http';
        $host = $parts['host'] ?? 'localhost';
        $port = isset($parts['port']) ? ':'.$parts['port'] : '';

        return "{$scheme}://{$host}{$port}";
    }

    public function provisionAccount(Company $company): array
    {
        $externalTenantId = $company->ensureExternalTenantId();
        $cleanRnc = preg_replace('/\D+/', '', (string) $company->tax_id);

        $payload = [
            'rnc' => $cleanRnc,
            'legalName' => (string) ($company->legal_name ?: $company->trade_name),
        ];

        if (filled($company->trade_name)) {
            $payload['commercialName'] = (string) $company->trade_name;
        }
        if (filled($company->email)) {
            $payload['fiscalEmail'] = (string) $company->email;
        }
        if (filled($company->phone)) {
            $payload['phone'] = (string) $company->phone;
        }
        if (filled($company->address)) {
            $payload['address'] = (string) $company->address;
        }

        try {
            $response = $this->request(
                'put',
                '/fiscal-accounts/by-external-id/'.rawurlencode($externalTenantId),
                $payload
            );
        } catch (ValidationException $e) {
            $existing = $this->findExistingAccountByRnc($cleanRnc);
            if ($existing && filled($existing['fiscalAccountId'] ?? null)) {
                $company->update([
                    'external_tenant_id' => $existing['externalTenantId'] ?? $externalTenantId,
                    'zarelafact_fiscal_account_id' => (string) $existing['fiscalAccountId'],
                ]);

                return $existing;
            }

            throw $e;
        }

        $fiscalAccountId = $response['fiscalAccountId'] ?? null;
        if (filled($fiscalAccountId)) {
            $company->update(['zarelafact_fiscal_account_id' => (string) $fiscalAccountId]);
        }

        return $response;
    }

    public function findExistingAccountByRnc(string $rnc): ?array
    {
        try {
            $response = $this->request('get', '/fiscal-accounts', ['rnc' => $rnc]);
            $items = $response['items'] ?? [];
            foreach ($items as $item) {
                if (($item['rnc'] ?? '') === $rnc) {
                    return $item;
                }
            }
        } catch (\Throwable) {
            // Ignorar y dejar que el flujo principal maneje el error
        }

        return null;
    }

    public function createCertificateUploadSession(Company $company): array
    {
        $accountId = $this->resolveAccountId($company);

        return $this->request(
            'post',
            '/fiscal-accounts/'.$accountId.'/certificate-upload-sessions',
            ['browserOrigin' => $this->browserOrigin()]
        );
    }

    public function createCertificationSession(Company $company): array
    {
        $accountId = $this->resolveAccountId($company);

        return $this->request(
            'post',
            '/fiscal-accounts/'.$accountId.'/certification-sessions',
            ['browserOrigin' => $this->browserOrigin()]
        );
    }

    public function getProductionState(Company $company): array
    {
        $accountId = $this->resolveAccountId($company);

        $response = $this->request(
            'get',
            '/fiscal-accounts/'.$accountId.'/production',
            []
        );

        $state = $response['state'] ?? null;
        if (filled($state)) {
            $company->update(['zarelafact_production_state' => (string) $state]);
        }

        return $response;
    }

    public function isProductionActive(Company $company): bool
    {
        return $company->zarelafact_production_state === 'active';
    }

    public function validateDocument(array $document, ?Company $company = null): array
    {
        $accountId = $this->resolveAccountId($company);

        return $this->request(
            'post',
            '/fiscal-accounts/'.$accountId.'/'.$this->environment().'/documents?validate=true',
            ['document' => $document]
        );
    }

    public function sendDocument(array $document, ?Company $company = null): array
    {
        $accountId = $this->resolveAccountId($company);

        if ($this->environment() === 'production' && $company && ! $this->isProductionActive($company)) {
            throw ValidationException::withMessages([
                'ecf' => 'La empresa no tiene la autorización de producción activa en ZarelaFact. Complete la certificación DGII antes de emitir comprobantes reales.',
            ]);
        }

        return $this->request(
            'post',
            '/fiscal-accounts/'.$accountId.'/'.$this->environment().'/documents',
            ['document' => $document],
            ['Prefer' => 'wait=10']
        );
    }

    public function documentStatus(string|array $documentIds, ?Company $company = null): array
    {
        $accountId = $this->resolveAccountId($company);
        $ids = is_array($documentIds) ? array_values($documentIds) : [$documentIds];

        return $this->request(
            'post',
            '/fiscal-accounts/'.$accountId.'/'.$this->environment().'/documents/status/batch',
            ['documentIds' => $ids]
        );
    }

    public function resolveAccountId(?Company $company = null): string
    {
        $id = $company?->zarelafact_fiscal_account_id
            ?: config('services.zarelafact.fiscal_account_id');

        if (blank($id)) {
            throw ValidationException::withMessages([
                'ecf' => 'La cuenta fiscal de la empresa no está vinculada en ZarelaFact.',
            ]);
        }

        return rawurlencode((string) $id);
    }

    private function request(string $method, string $path, array $payload, array $headers = []): array
    {
        $this->assertConfigured();

        $curlOptions = [
            CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
        ];
        if (defined('CURLSSLOPT_NO_REVOKE')) {
            $curlOptions[CURLOPT_SSL_OPTIONS] = CURLSSLOPT_NO_REVOKE;
        }

        $client = Http::baseUrl(rtrim((string) config('services.zarelafact.base_url'), '/'))
            ->withOptions(['curl' => $curlOptions])
            ->acceptJson()
            ->withHeaders([
                'X-PARTNER-KEY' => (string) config('services.zarelafact.partner_key'),
                ...$headers,
            ])
            ->timeout((int) config('services.zarelafact.timeout', 25));

        try {
            if ($method === 'get') {
                $response = $client->get($path, $payload);
            } else {
                $response = $client->asJson()->{$method}($path, $payload);
            }
        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            throw ValidationException::withMessages([
                'ecf' => 'Error de conexión con la API de ZarelaFact: '.$e->getMessage(),
            ]);
        }

        if ($response->successful()) {
            return [...((array) $response->json()), '_http_status' => $response->status()];
        }

        throw ValidationException::withMessages([
            'ecf' => $this->errorMessage($response),
        ]);
    }

    private function assertConfigured(): void
    {
        if (! $this->enabled() || blank(config('services.zarelafact.partner_key'))) {
            throw ValidationException::withMessages([
                'ecf' => 'La integración ZarelaFact Partner no está configurada o permanece desactivada.',
            ]);
        }
    }

    private function errorMessage(Response $response): string
    {
        $body = $response->json();
        $message = is_array($body)
            ? ($body['message'] ?? $body['error'] ?? null)
            : null;

        if (is_array($body) && empty($message) && ! empty($body['errors'])) {
            $message = is_array($body['errors'])
                ? implode(', ', array_map(function ($e) {
                    if (is_array($e)) {
                        return ($e['field'] ?? '').': '.($e['message'] ?? json_encode($e));
                    }
                    return (string) $e;
                }, $body['errors']))
                : (string) $body['errors'];
        }

        if (is_string($message) && $message !== '') {
            return 'ZarelaFact rechazó la solicitud: '.str($message)->limit(500);
        }

        return 'ZarelaFact rechazó la solicitud con HTTP '.$response->status().'.';
    }
}
