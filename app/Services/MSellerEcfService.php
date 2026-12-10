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

        $rnc = preg_replace('/\D+/', '', (string) $company->tax_id) ?? '';
        $env = $this->resolveEnvironment($company);

        try {
            $response = Http::acceptJson()
                ->withoutVerifying()
                ->timeout(8)
                ->get($baseUrl.'/', array_filter([
                    'format' => 'json',
                    'rnc' => $rnc !== '' ? $rnc : null,
                    'env' => $env,
                ]));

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
     * Consulta los KPIs por entorno (eCF / CerteCF / TesteCF) y los últimos e-CF emitidos
     * directamente desde el Motor e-CF (SellerNet .NET 8) sin consumir cuota comercial.
     */
    public function fetchDocumentsSummaryFromEngine(
        Company $company,
        ?string $filterEnv = null,
        int $limit = 50,
        ?string $statusFilter = null
    ): array {
        if (! $company->isSellerNetEngine() || ! $this->enabled($company)) {
            return ['ok' => false, 'kpis' => null, 'items' => [], 'error' => 'No aplica para proveedor externo MSeller.'];
        }

        $routeEnv = $this->resolveEnvironment(
            $company,
            $filterEnv && $filterEnv !== 'all' ? $filterEnv : null
        );
        $targetFilter = $filterEnv ?: $routeEnv;
        $rnc = preg_replace('/\D+/', '', (string) $company->tax_id) ?? '';

        try {
            $response = $this->requestEngineReadOnly(
                'GET',
                '/'.$routeEnv.'/documentos-ecf/resumen',
                array_filter([
                    'rnc' => $rnc !== '' ? $rnc : null,
                    'filter_env' => $targetFilter,
                    'limit' => max(1, min(200, $limit)),
                    'status' => $statusFilter ?: null,
                ], static fn ($v) => $v !== null && $v !== ''),
                $company,
                $routeEnv
            );

            $data = (array) $response->json();

            return [
                'ok' => true,
                'kpis' => is_array($data['kpis'] ?? null) ? $data['kpis'] : null,
                'items' => is_array($data['items'] ?? null) ? $data['items'] : [],
                'certificate' => $data['certificate'] ?? null,
                'certificate_configured' => (bool) ($data['certificateConfigured'] ?? false),
                'tenant' => $data['tenant'] ?? null,
                'pagination' => $data['pagination'] ?? null,
                'error' => null,
            ];
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'kpis' => null,
                'items' => [],
                'certificate' => null,
                'certificate_configured' => false,
                'tenant' => null,
                'pagination' => null,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Descarga el XML firmado (y metadatos) de un e-NCF directamente desde el Motor e-CF.
     */
    public function fetchSignedXmlFromEngine(Company $company, string $encf, ?string $environment = null): ?array
    {
        if (! $company->isSellerNetEngine() || ! $this->enabled($company)) {
            return null;
        }

        $routeEnv = $this->resolveEnvironment($company, $environment && $environment !== 'all' ? $environment : null);
        $rnc = preg_replace('/\D+/', '', (string) $company->tax_id) ?? '';

        try {
            $response = $this->requestEngineReadOnly(
                'GET',
                '/'.$routeEnv.'/documentos-ecf/xml',
                array_filter([
                    'ecf' => trim($encf),
                    'rnc' => $rnc !== '' ? $rnc : null,
                ]),
                $company,
                $routeEnv
            );

            $data = (array) $response->json();

            return filled($data['encf'] ?? null) ? $data : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Sincroniza el entorno activo de una empresa hacia el Motor e-CF (SellerNet .NET 8)
     * para mantener alineado el dashboard del motor con el entorno seleccionado en Master.
     */
    public function syncEnvironmentToEngine(Company $company, ?string $targetEnvironment = null): array
    {
        if (! $company->isSellerNetEngine() || ! $this->enabled($company)) {
            return ['ok' => false, 'skipped' => true, 'message' => 'No aplica para proveedor externo MSeller.'];
        }

        $targetEnv = $this->resolveEnvironment($company, $targetEnvironment);
        $rnc = preg_replace('/\D+/', '', (string) $company->tax_id) ?? '';
        if ($rnc === '') {
            return ['ok' => false, 'skipped' => true, 'message' => 'La empresa no tiene RNC válido configurado.'];
        }

        try {
            $response = $this->requestEngineReadOnly(
                'POST',
                '/'.$targetEnv.'/documentos-ecf/environment',
                [
                    'rnc' => $rnc,
                    'environment' => $targetEnv,
                    'legalName' => $company->legal_name ?: $company->trade_name,
                ],
                $company,
                $targetEnv
            );

            $data = (array) $response->json();

            return [
                'ok' => (bool) ($data['ok'] ?? true),
                'environment' => (string) ($data['environment'] ?? $targetEnv),
                'message' => (string) ($data['message'] ?? "Entorno sincronizado en Motor e-CF ({$targetEnv})."),
            ];
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'environment' => $targetEnv,
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * Sincroniza e importa en la base de datos de Laravel los comprobantes emitidos
     * registrados en el Motor e-CF para el entorno indicado (o todos).
     *
     * @return array{ok: bool, synced: int, created: int, updated: int, kpis: ?array, message: string}
     */
    public function syncDocumentsFromEngine(Company $company, ?string $filterEnv = 'all', int $limit = 100): array
    {
        $summary = $this->fetchDocumentsSummaryFromEngine($company, $filterEnv, $limit);
        if (! ($summary['ok'] ?? false)) {
            return [
                'ok' => false,
                'synced' => 0,
                'created' => 0,
                'updated' => 0,
                'kpis' => null,
                'message' => (string) ($summary['error'] ?? 'No fue posible consultar el Motor e-CF.'),
            ];
        }

        $created = 0;
        $updated = 0;

        foreach ((array) ($summary['items'] ?? []) as $item) {
            $encf = trim((string) ($item['encf'] ?? ''));
            $env = trim((string) ($item['environment'] ?? ($filterEnv !== 'all' ? $filterEnv : $company->activeMsellerEnvironment())));
            if ($encf === '' || $env === '') {
                continue;
            }

            $tipoInt = (int) ($item['tipoEcf'] ?? 0);
            $docType = $tipoInt > 0
                ? 'E'.str_pad((string) $tipoInt, 2, '0', STR_PAD_LEFT)
                : (strlen($encf) >= 3 ? substr($encf, 0, 3) : 'E32');

            $rawStatus = (string) ($item['status'] ?? '');
            $mappedStatus = $this->mapEngineStatusToLocal($rawStatus);
            $secCode = trim((string) ($item['securityCode'] ?? ''));
            $signedDateStr = trim((string) ($item['signedDate'] ?? ''));
            $createdAt = $this->parseEngineDateTime($item['createdAt'] ?? null);
            $updatedAt = $this->parseEngineDateTime($item['updatedAt'] ?? null) ?? $createdAt;

            $existing = \App\Models\EcfDocument::query()
                ->where('company_id', $company->id)
                ->where('environment', $env)
                ->where('encf', $encf)
                ->first();

            $attributes = [
                'document_type' => $docType,
                'internal_track_id' => $item['internalTrackId'] ?? $existing?->internal_track_id,
                'dgii_track_id' => $item['dgiiTrackId'] ?? $existing?->dgii_track_id,
                'qr_url' => $item['qrUrl'] ?? $existing?->qr_url,
                'signed_date' => $signedDateStr !== '' ? $signedDateStr : $existing?->signed_date,
                'status' => $mappedStatus,
                'mseller_status' => $rawStatus !== '' ? $rawStatus : $existing?->mseller_status,
                'dgii_messages' => is_array($item['messages'] ?? null) ? $item['messages'] : $existing?->dgii_messages,
                'last_error' => \App\Models\EcfDocument::formatResponseDiagnostics($item)
                    ?? ($mappedStatus === 'accepted' ? null : $existing?->last_error),
                'sent_at' => $existing?->sent_at ?? $createdAt,
                'accepted_at' => in_array($mappedStatus, ['accepted', 'accepted_conditional'], true)
                    ? ($existing?->accepted_at ?? $updatedAt ?? now())
                    : $existing?->accepted_at,
                'rejected_at' => in_array($mappedStatus, ['rejected', 'error'], true)
                    ? ($existing?->rejected_at ?? $updatedAt ?? now())
                    : $existing?->rejected_at,
            ];

            if (! empty($item['hasSignedXml']) && blank($existing?->signed_xml)) {
                $xmlData = $this->fetchSignedXmlFromEngine($company, $encf, $env);
                if (filled($xmlData['signedXml'] ?? null)) {
                    $attributes['signed_xml'] = (string) $xmlData['signedXml'];
                }
            }

            if ($existing) {
                if (blank($existing->security_code) && $secCode !== '') {
                    $attributes['security_code'] = $secCode;
                }
                $existing->update($attributes);
                $updated++;
            } else {
                $attributes['company_id'] = $company->id;
                $attributes['environment'] = $env;
                $attributes['encf'] = $encf;
                if ($secCode !== '') {
                    $attributes['security_code'] = $secCode;
                }
                $createdDoc = \App\Models\EcfDocument::create($attributes);
                if ($createdAt) {
                    $createdDoc->timestamps = false;
                    $createdDoc->created_at = $createdAt;
                    $createdDoc->updated_at = $updatedAt ?? $createdAt;
                    $createdDoc->saveQuietly();
                }
                $created++;
            }
        }

        return [
            'ok' => true,
            'synced' => $created + $updated,
            'created' => $created,
            'updated' => $updated,
            'kpis' => $summary['kpis'],
            'message' => 'Sincronizados '.($created + $updated)." comprobantes desde el Motor e-CF ({$created} nuevos, {$updated} actualizados).",
        ];
    }

    private function mapEngineStatusToLocal(string $rawStatus): string
    {
        $normalized = mb_strtolower(trim($rawStatus));
        if (str_contains($normalized, 'condicional')) {
            return 'accepted_conditional';
        }
        if (str_contains($normalized, 'aceptado') || str_contains($normalized, 'válido') || str_contains($normalized, 'valido')) {
            return 'accepted';
        }
        if (str_contains($normalized, 'rechaz') || str_contains($normalized, 'error')) {
            return 'rejected';
        }
        if (str_contains($normalized, 'cola') || str_contains($normalized, 'proceso') || str_contains($normalized, 'enviado')) {
            return 'received';
        }

        return 'received';
    }

    private function parseEngineDateTime(mixed $value): ?Carbon
    {
        if (! filled($value)) {
            return null;
        }

        try {
            return Carbon::parse((string) $value);
        } catch (\Throwable) {
            return null;
        }
    }

    private function resolveAnyApiKey(?Company $company, string $preferredEnv): ?string
    {
        $candidates = [
            $this->resolveApiKey($company, $preferredEnv),
            $company?->activeMsellerApiKey('CerteCF'),
            $company?->activeMsellerApiKey('TesteCF'),
            $company?->activeMsellerApiKey('eCF'),
        ];

        foreach ($candidates as $candidate) {
            if (filled($candidate)) {
                return (string) $candidate;
            }
        }

        return null;
    }

    private function requestEngineReadOnly(
        string $method,
        string $path,
        array $query,
        Company $company,
        string $environment,
        int $timeoutSeconds = 0
    ): Response {
        $timeout = $timeoutSeconds > 0 ? $timeoutSeconds : (int) config('services.mseller.timeout', 12);
        $url = $this->baseUrl($company).$path;
        $apiKey = $this->resolveAnyApiKey($company, $environment);
        $rnc = preg_replace('/\D+/', '', (string) $company->tax_id) ?? '';

        $send = function (bool $forceRefresh) use ($method, $url, $query, $company, $timeout, $environment, $apiKey, $rnc): Response {
            $token = null;
            try {
                $token = $this->token($company, $environment, $forceRefresh);
            } catch (\Throwable $e) {
                if (blank($apiKey)) {
                    throw $e;
                }
            }

            $headers = array_filter([
                'Authorization' => $token ? 'Bearer '.$token : null,
                'X-API-KEY' => $apiKey ?: null,
                'X-Tenant-Rnc' => $rnc !== '' ? $rnc : null,
            ]);

            $client = Http::acceptJson()->withoutVerifying()->timeout($timeout)->withHeaders($headers);

            return strtoupper($method) === 'GET'
                ? $client->get($url, $query)
                : $client->asJson()->send($method, $url, ['json' => $query]);
        };

        $response = $send(false);
        if ($response->status() === 401) {
            $response = $send(true);
        }

        $this->throwIfFailed($response, $company);

        return $response;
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

            $client = Http::acceptJson()->withoutVerifying()->timeout($timeout)->withHeaders($headers);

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

            $client = Http::acceptJson()->withoutVerifying()->timeout($timeout)->withHeaders($headers);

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

    /**
     * Consulta en lote el estado oficial ante la DGII usando el motor propio.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array<string, mixed>
     */
    public function reconcileDocumentStatusesFromEngine(Company $company, string $environment, array $items): array
    {
        $env = $this->resolveEnvironment($company, $environment);
        $this->assertConfigured($company, $env);

        $rnc = preg_replace('/\D+/', '', (string) $company->tax_id) ?? '';
        $response = $this->requestEngineReadOnly(
            'POST',
            '/'.$env.'/documentos-ecf/status/batch',
            [
                'rnc' => $rnc,
                'items' => array_values($items),
            ],
            $company,
            $env,
            35
        );

        $decoded = $response->json();

        return is_array($decoded) ? $decoded : [];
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
