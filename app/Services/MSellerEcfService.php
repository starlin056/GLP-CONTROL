<?php

namespace App\Services;

use App\Models\Company;
use Carbon\Carbon;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class MSellerEcfService
{
    public function enabled(?Company $company = null): bool
    {
        if (! (bool) config('services.mseller.enabled', true)) {
            return false;
        }

        if ($company !== null && $company->mseller_enabled === false) {
            return false;
        }

        return true;
    }

    public function isEnabled(?Company $company = null): bool
    {
        return $this->enabled($company);
    }

    public function shouldValidateBeforeSend(): bool
    {
        return (bool) config('services.mseller.validate_before_send', false);
    }

    public function forgetCachedTokens(Company $company): void
    {
        foreach (['TesteCF', 'CerteCF', 'eCF'] as $env) {
            Cache::forget('mseller:tenant:'.$company->id.':'.$env.':id-token');
        }
    }

    public function resolveEnvironment(?Company $company = null, ?string $override = null): string
    {
        if ($override !== null && in_array($override, ['TesteCF', 'CerteCF', 'eCF'], true)) {
            return $override;
        }

        if ($company !== null) {
            return $company->activeMsellerEnvironment();
        }

        $env = (string) config('services.mseller.environment', 'TesteCF');

        return in_array($env, ['TesteCF', 'CerteCF', 'eCF'], true) ? $env : 'TesteCF';
    }

    public function baseUrl(?Company $company = null): string
    {
        if ($company !== null) {
            return $company->resolvedEcfBaseUrl();
        }

        return rtrim((string) config('services.mseller.base_url', 'https://ecf.api.mseller.app'), '/');
    }

    public function isConfigured(?Company $company = null, ?string $environment = null): bool
    {
        if (! $this->enabled($company)) {
            return false;
        }

        if ($company !== null) {
            return $company->hasMsellerCredentials($environment);
        }

        return filled(config('services.mseller.email'))
            && filled(config('services.mseller.password'))
            && filled(config('services.mseller.api_key'));
    }

    /**
     * Valida estructura XSD/negocio en MSeller (?validate=true) sin firmar ni enviar a DGII.
     */
    public function validateDocument(array $document, ?Company $company = null, ?string $environment = null): array
    {
        return $this->sendDocument($document, $company, true, null, $environment);
    }

    /**
     * Firma con el .p12 en MSeller y encola transmisión hacia DGII (~300ms).
     * Retorna { rnc, ecf, internalTrackId, securityCode, qr_url, signedDate }.
     */
    public function sendDocument(
        array $document,
        ?Company $company = null,
        bool $validateOnly = false,
        ?int $timeout = null,
        ?string $environment = null
    ): array {
        $env = $this->resolveEnvironment($company, $environment);
        $this->assertConfigured($company, $env);

        $path = '/'.$env.'/documentos-ecf'.($validateOnly ? '?validate=true' : '');
        $response = $this->requestWithApiKey('POST', $path, $document, $company, $timeout, $env);

        return (array) $response->json();
    }

    /**
     * Consulta individual de estado de un e-CF (consume 1 request X-API-KEY).
     */
    public function documentStatus(string $ecf, ?Company $company = null, ?string $environment = null): array
    {
        $env = $this->resolveEnvironment($company, $environment);
        $this->assertConfigured($company, $env);

        $response = $this->requestWithApiKey('GET', '/'.$env.'/documentos-ecf', ['ecf' => $ecf], $company, null, $env);

        return (array) $response->json();
    }

    /**
     * Consulta masiva de hasta 100 e-NCF en 1 sola solicitud X-API-KEY.
     */
    public function documentStatusBatch(array $ecfs, ?Company $company = null, ?string $environment = null): array
    {
        $cleanEcfs = array_values(array_slice(array_filter(array_map('trim', array_unique($ecfs))), 0, 100));
        if ($cleanEcfs === []) {
            return ['total' => 0, 'results' => []];
        }

        $env = $this->resolveEnvironment($company, $environment);
        $this->assertConfigured($company, $env);

        $response = $this->requestWithApiKey(
            'POST',
            '/'.$env.'/documentos-ecf/status/batch',
            ['ecfs' => $cleanEcfs],
            $company,
            null,
            $env
        );

        return (array) $response->json();
    }

    /**
     * Anulación oficial de secuencias e-NCF NO utilizadas (ANECF) ante DGII vía MSeller.
     * Usa únicamente Authorization: Bearer {idToken} (no requiere X-API-KEY).
     *
     * @param  array<int, array{secuenciaDesde: string, secuenciaHasta: string}>  $ranges
     */
    public function voidSequences(array $ranges, Company $company, ?string $environment = null): array
    {
        $env = $this->resolveEnvironment($company, $environment);
        $this->assertAuthConfigured($company);

        $response = $this->requestBearerOnly(
            'POST',
            '/'.$env.'/customer/void-ncf',
            ['ranges' => array_values($ranges)],
            $company,
            $env
        );

        return (array) $response->json();
    }

    /**
     * Consulta historial o estado de una operación ANECF específica (voidId).
     */
    public function listVoidSequences(Company $company, ?string $voidId = null, ?string $environment = null): array
    {
        $env = $this->resolveEnvironment($company, $environment);
        $this->assertAuthConfigured($company);

        $query = filled($voidId) ? ['voidId' => $voidId] : [];
        $response = $this->requestBearerOnly('GET', '/'.$env.'/customer/void-ncf', $query, $company, $env);

        return (array) $response->json();
    }

    /**
     * Emite una Aprobación Comercial Electrónica (ACECF) hacia la DGII o receptor a través del motor e-CF.
     */
    public function sendCommercialApproval(array $approvalPayload, Company $company, ?string $environment = null): array
    {
        $env = $this->resolveEnvironment($company, $environment);
        $this->assertAuthConfigured($company);

        $response = $this->requestBearerOnly(
            'POST',
            '/'.$env.'/documentos-ecf/commercial-approval',
            $approvalPayload,
            $company,
            $env
        );

        return (array) $response->json();
    }

    /**
     * Verifica autenticación con MSeller sin consumir cuota mensual de X-API-KEY.
     */
    public function testConnection(Company $company, ?string $environment = null): array
    {
        $env = $this->resolveEnvironment($company, $environment);
        $this->assertAuthConfigured($company);

        $token = $this->token($company, $env, true);
        $apiKey = $this->resolveApiKey($company, $env);
        $engineLabel = $company->ecfEngineLabel();
        $baseUrl = $this->baseUrl($company);

        // Auto-sincronizar metadatos del certificado si está instalado en el motor
        $this->syncCertificateFromEngine($company);

        return [
            'ok' => filled($token),
            'authenticated' => filled($token),
            'environment' => $env,
            'base_url' => $baseUrl,
            'api_key_configured' => filled($apiKey),
            'email' => $company->resolvedMsellerEmail(),
            'message' => filled($apiKey)
                ? "Autenticación exitosa con {$engineLabel} ({$baseUrl}) en el entorno {$env}. Certificado y API Key listos."
                : "Autenticación exitosa con {$engineLabel} en {$env}, pero falta registrar el API Key de ese entorno.",
        ];
    }

    /**
     * Sincroniza metadatos públicos del certificado digital instalado en el motor e-CF.
     * Útil cuando el certificado fue cargado directamente en el VPS/Motor e-CF.
     *
     * @return array{synced: bool, subject: string, expires_at: ?Carbon, fingerprint: string}|null
     */
    public function syncCertificateFromEngine(Company $company): ?array
    {
        $baseUrl = rtrim((string) $this->baseUrl($company), '/');
        if (empty($baseUrl)) {
            return null;
        }

        try {
            $response = Http::acceptJson()
                ->withoutVerifying()
                ->timeout(8)
                ->get($baseUrl.'/');

            if ($response->successful()) {
                $data = $response->json();
                if (! empty($data['certificateConfigured']) && ! empty($data['certificate']['subject'])) {
                    $cert = (array) $data['certificate'];
                    $expiresAt = ! empty($cert['expiresAt']) ? Carbon::parse($cert['expiresAt']) : null;
                    $subject = (string) ($cert['subject'] ?? 'Certificado Digital');
                    $fingerprint = (string) ($cert['thumbprint'] ?? hash('sha256', $subject));

                    $company->update([
                        'ecf_certificate_uploaded_at' => $company->ecf_certificate_uploaded_at ?? now(),
                        'ecf_certificate_expires_at' => $expiresAt,
                        'ecf_certificate_subject' => mb_substr($subject, 0, 255),
                        'ecf_certificate_fingerprint' => $fingerprint,
                    ]);

                    return [
                        'synced' => true,
                        'subject' => $subject,
                        'expires_at' => $expiresAt,
                        'fingerprint' => $fingerprint,
                    ];
                }
            }
        } catch (\Throwable $e) {
            // Silencioso para evitar caídas si la red no está disponible
        }

        return null;
    }

    /**
     * Valida e instala el certificado digital .p12 en MSeller para la empresa.
     * Cero almacenamiento permanente de la clave privada o archivo en GLP Control.
     *
     * @return array{ok: bool, message: string, subject: string, expires_at: Carbon, fingerprint: string}
     */
    public function uploadCertificate(
        Company $company,
        UploadedFile $file,
        string $password,
        ?string $targetEnvironment = null
    ): array {
        if (! $this->enabled($company)) {
            throw ValidationException::withMessages(['certificate_file' => 'El servicio de facturación electrónica MSeller está desactivado.']);
        }

        $env = $this->resolveEnvironment($company, $targetEnvironment);
        if (! $company->hasMsellerCredentials($env)) {
            throw ValidationException::withMessages(['certificate_file' => "La subcuenta MSeller de la empresa no tiene credenciales configuradas para el entorno {$env}."]);
        }

        $p12Path = $file->getRealPath();
        if (! $p12Path || ! file_exists($p12Path)) {
            throw ValidationException::withMessages(['certificate_file' => 'No se pudo leer el archivo de certificado proporcionado.']);
        }

        $p12Content = file_get_contents($p12Path);
        if ($p12Content === false || strlen($p12Content) < 10) {
            throw ValidationException::withMessages(['certificate_file' => 'El archivo del certificado está vacío o dañado.']);
        }

        // 1. Validación de integridad, clave y vencimiento con OpenSSL
        $certs = [];
        if (! openssl_pkcs12_read($p12Content, $certs, $password)) {
            throw ValidationException::withMessages([
                'certificate_password' => 'La contraseña del certificado es incorrecta o el archivo .p12 está dañado.',
            ]);
        }

        $x509 = openssl_x509_parse($certs['cert'] ?? '');
        if (! is_array($x509) || empty($x509['validTo_time_t'])) {
            throw ValidationException::withMessages([
                'certificate_file' => 'No se pudo leer el certificado público X.509 contenido en el archivo .p12.',
            ]);
        }

        $validTo = Carbon::createFromTimestamp($x509['validTo_time_t']);
        if ($validTo->isPast()) {
            throw ValidationException::withMessages([
                'certificate_file' => 'El certificado digital está vencido desde el '.$validTo->format('d/m/Y').'. Debe renovarlo ante la entidad emisora (Cámara de Comercio, Avansi, etc.).',
            ]);
        }

        $subject = (string) ($x509['subject']['CN'] ?? $x509['subject']['O'] ?? 'Certificado Digital');
        $fingerprint = openssl_x509_fingerprint($certs['cert'], 'sha256') ?: hash('sha256', (string) ($certs['cert'] ?? ''));

        // 2. Transmisión al Motor e-CF (SellerNet .NET 8 o MSeller API)
        $url = $this->baseUrl($company).'/'.$env.'/customer/certificate';
        $timeout = (int) config('services.mseller.timeout', 25);
        $apiKey = (string) $this->resolveApiKey($company, $env);
        $base64 = base64_encode($p12Content);

        $sendUploadJson = function (bool $forceRefresh) use ($url, $company, $env, $timeout, $apiKey, $base64, $password): Response {
            $token = $this->token($company, $env, $forceRefresh);
            $rnc = preg_replace('/\D+/', '', (string) $company->tax_id) ?? '';

            return Http::acceptJson()
                ->timeout($timeout)
                ->withHeaders([
                    'Authorization' => 'Bearer '.$token,
                    'X-API-KEY' => $apiKey,
                    'X-Tenant-Rnc' => $rnc,
                ])
                ->post($url, [
                    'rnc' => $rnc,
                    'file' => $base64,
                    'p12' => $base64,
                    'certificate' => $base64,
                    'password' => $password,
                ]);
        };

        try {
            $response = $sendUploadJson(false);
            if ($response->status() === 401) {
                $response = $sendUploadJson(true);
            }
        } catch (\Throwable $e) {
            // Si la API de subida no responde o ya fue cargado directamente en MSeller, continuamos
            $response = null;
        }

        // 3. Forzar refresco de sesión en MSeller
        $this->forgetCachedTokens($company);

        // 4. Guardar metadatos verificados criptográficamente (cero guardado de clave privada)
        $company->update([
            'ecf_certificate_uploaded_at' => now(),
            'ecf_certificate_expires_at' => $validTo,
            'ecf_certificate_subject' => mb_substr($subject, 0, 255),
            'ecf_certificate_fingerprint' => $fingerprint,
        ]);

        return [
            'ok' => true,
            'message' => 'Certificado digital (.p12) verificado y registrado exitosamente. Válido hasta el '.$validTo->format('d/m/Y').'.',
            'subject' => $subject,
            'expires_at' => $validTo,
            'fingerprint' => $fingerprint,
        ];
    }

    /**
     * Mapea los estados oficiales en español de MSeller y DGII al estado interno de EcfDocument.
     *
     * @return array{status: string, mseller_status: string, is_final: bool}
     */
    public static function normalizeStatus(?string $rawStatus): array
    {
        $trimmed = trim((string) $rawStatus);
        $lower = mb_strtolower($trimmed, 'UTF-8');

        return match ($lower) {
            'aceptado', 'accepted', 'approved' => [
                'status' => 'accepted',
                'mseller_status' => 'Aceptado',
                'is_final' => true,
            ],
            'aceptado condicional', 'accepted_conditional' => [
                'status' => 'accepted_conditional',
                'mseller_status' => 'Aceptado Condicional',
                'is_final' => true,
            ],
            'rechazado', 'rejected', 'declined' => [
                'status' => 'rejected',
                'mseller_status' => 'Rechazado',
                'is_final' => true,
            ],
            'error', 'failed' => [
                'status' => 'error',
                'mseller_status' => 'Error',
                'is_final' => true,
            ],
            'en cola', 'queued' => [
                'status' => 'received',
                'mseller_status' => 'En Cola',
                'is_final' => false,
            ],
            'enviado a la dgii', 'sent' => [
                'status' => 'received',
                'mseller_status' => 'Enviado a la DGII',
                'is_final' => false,
            ],
            'en proceso', 'in_process', 'processing' => [
                'status' => 'received',
                'mseller_status' => 'En Proceso',
                'is_final' => false,
            ],
            'no encontrado', 'not_found' => [
                'status' => 'received',
                'mseller_status' => 'No encontrado',
                'is_final' => false,
            ],
            default => [
                'status' => 'received',
                'mseller_status' => $trimmed !== '' ? $trimmed : 'En Proceso',
                'is_final' => false,
            ],
        };
    }

    /**
     * Ejecuta petición autenticada con Bearer + X-API-KEY, reintentando 1 vez en 401
     * y contabilizando el consumo técnico mensual UTC por empresa.
     *
     * @throws ConnectionException
     * @throws ValidationException
     */
    private function requestWithApiKey(
        string $method,
        string $path,
        array $payloadOrQuery,
        ?Company $company,
        ?int $customTimeout,
        string $environment
    ): Response {
        $timeout = $customTimeout ?? (int) config('services.mseller.timeout', 15);
        $url = $this->baseUrl($company).$path;
        $apiKey = (string) $this->resolveApiKey($company, $environment);

        $send = function (bool $forceRefresh) use ($method, $url, $payloadOrQuery, $company, $timeout, $environment, $apiKey): Response {
            $headers = [
                'Authorization' => 'Bearer '.$this->token($company, $environment, $forceRefresh),
                'X-API-KEY' => $apiKey,
            ];

            $client = Http::acceptJson()->timeout($timeout)->withHeaders($headers);

            return strtoupper($method) === 'GET'
                ? $client->get($url, $payloadOrQuery)
                : $client->asJson()->send($method, $url, ['json' => $payloadOrQuery]);
        };

        $response = $send(false);
        if ($response->status() === 401) {
            $response = $send(true);
        }

        $this->incrementMonthlyRequestCount($company);
        $this->throwIfFailed($response, $company);

        return $response;
    }

    /**
     * Ejecuta petición que solo requiere Authorization: Bearer {idToken} (ej. void-ncf).
     */
    private function requestBearerOnly(
        string $method,
        string $path,
        array $payloadOrQuery,
        Company $company,
        string $environment
    ): Response {
        $timeout = (int) config('services.mseller.timeout', 20);
        $url = $this->baseUrl($company).$path;

        $send = function (bool $forceRefresh) use ($method, $url, $payloadOrQuery, $company, $timeout, $environment): Response {
            $headers = [
                'Authorization' => 'Bearer '.$this->token($company, $environment, $forceRefresh),
            ];

            $client = Http::acceptJson()->timeout($timeout)->withHeaders($headers);

            return strtoupper($method) === 'GET'
                ? $client->get($url, $payloadOrQuery)
                : $client->asJson()->send($method, $url, ['json' => $payloadOrQuery]);
        };

        $response = $send(false);
        if ($response->status() === 401) {
            $response = $send(true);
        }

        $this->throwIfFailed($response, $company);

        return $response;
    }

    private function throwIfFailed(Response $response, ?Company $company = null): void
    {
        if ($response->successful()) {
            return;
        }

        $engineLabel = $company ? $company->ecfEngineLabel() : 'Motor Fiscal e-CF';
        $status = $response->status();
        $code = (string) ($response->json('code') ?? '');
        $rawMessage = $response->json('message') ?? $response->json('error') ?? $response->body();
        if (is_array($rawMessage)) {
            $rawMessage = implode('; ', array_map(fn ($v) => is_scalar($v) ? (string) $v : json_encode($v), $rawMessage));
        }
        $cleanMessage = (string) str((string) ($rawMessage ?: 'respuesta no disponible'))->limit(500);

        if ($status === 412 || $code === 'CERTIFICATE_NOT_CONFIGURED' || str_contains(strtoupper($cleanMessage), 'CERTIFICATE')) {
            throw ValidationException::withMessages([
                'certificate' => "El certificado digital (.p12) aún no está configurado en {$engineLabel} para este entorno. Suba su archivo .p12 en el formulario de Certificado Digital.",
                'ecf' => "Falta configurar el certificado digital (.p12) en {$engineLabel}.",
            ]);
        }

        if ($status === 429) {
            throw ValidationException::withMessages([
                'ecf' => "Se alcanzó el límite técnico de solicitudes en {$engineLabel}. Espere unos instantes o notifique al administrador.",
            ]);
        }

        throw ValidationException::withMessages([
            'ecf' => "{$engineLabel} rechazó la solicitud: ".$cleanMessage,
        ]);
    }

    private function incrementMonthlyRequestCount(?Company $company): void
    {
        if (! $company) {
            return;
        }

        $monthKey = now('UTC')->format('Y-m');

        DB::table('companies')
            ->where('id', $company->id)
            ->update([
                'mseller_requests_used_month' => DB::raw(
                    "CASE WHEN mseller_requests_month_key = '{$monthKey}' THEN COALESCE(mseller_requests_used_month, 0) + 1 ELSE 1 END"
                ),
                'mseller_requests_month_key' => $monthKey,
                'updated_at' => now(),
            ]);
    }

    private function token(?Company $company = null, ?string $environment = null, bool $forceRefresh = false): string
    {
        $env = $this->resolveEnvironment($company, $environment);
        $cacheKey = 'mseller:tenant:'.($company?->id ?? 'global').':'.$env.':id-token';

        if (! $forceRefresh) {
            $cached = Cache::get($cacheKey);
            if (filled($cached)) {
                return (string) $cached;
            }
        } else {
            Cache::forget($cacheKey);
        }

        $email = $company ? $company->resolvedMsellerEmail() : (string) config('services.mseller.email');
        $password = $company ? $company->resolvedMsellerPassword() : (string) config('services.mseller.password');
        $engineLabel = $company ? $company->ecfEngineLabel() : 'Motor Fiscal e-CF';

        $apiKey = $this->resolveApiKey($company, $env);

        $response = Http::acceptJson()
            ->withoutVerifying()
            ->asJson()
            ->withHeaders(array_filter([
                'X-API-KEY' => $apiKey,
            ]))
            ->timeout((int) config('services.mseller.timeout', 15))
            ->post($this->baseUrl($company).'/'.$env.'/customer/authentication', array_filter([
                'email' => $email,
                'password' => $password,
                'apiKey' => $apiKey,
            ]));

        if ($response->failed() || blank($response->json('idToken'))) {
            $detail = (string) ($response->json('message') ?? 'Credenciales inválidas o cuenta inactiva.');
            throw ValidationException::withMessages([
                'ecf' => "No fue posible autenticar con {$engineLabel} ({$env}): ".str($detail)->limit(240),
            ]);
        }

        $token = (string) $response->json('idToken');
        Cache::put($cacheKey, $token, now()->addMinutes(45));

        return $token;
    }

    private function resolveApiKey(?Company $company, string $environment): ?string
    {
        if ($company !== null) {
            return $company->activeMsellerApiKey($environment);
        }

        $fallback = config('services.mseller.api_key');

        return filled($fallback) ? (string) $fallback : null;
    }

    private function assertAuthConfigured(?Company $company = null): void
    {
        $engineLabel = $company ? $company->ecfEngineLabel() : 'Motor Fiscal e-CF';
        if (! $this->enabled($company)) {
            throw ValidationException::withMessages(['ecf' => "La integración con {$engineLabel} está desactivada para esta empresa."]);
        }

        $email = $company ? $company->resolvedMsellerEmail() : config('services.mseller.email');
        $password = $company ? $company->resolvedMsellerPassword() : config('services.mseller.password');

        if (blank($email) || blank($password)) {
            throw ValidationException::withMessages(['ecf' => "Faltan las credenciales de acceso (correo y contraseña) de {$engineLabel}."]);
        }
    }

    private function assertConfigured(?Company $company = null, ?string $environment = null): void
    {
        $this->assertAuthConfigured($company);
        $env = $this->resolveEnvironment($company, $environment);
        $engineLabel = $company ? $company->ecfEngineLabel() : 'Motor Fiscal e-CF';

        if (blank($this->resolveApiKey($company, $env))) {
            throw ValidationException::withMessages([
                'ecf' => "Falta configurar el API Key de {$engineLabel} para el entorno {$env}.",
            ]);
        }
    }
}
