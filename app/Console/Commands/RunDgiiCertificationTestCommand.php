<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\EcfDocument;
use App\Models\Invoice;
use App\Services\EcfPayloadBuilder;
use App\Services\MSellerEcfService;
use Illuminate\Console\Command;
use Throwable;

class RunDgiiCertificationTestCommand extends Command
{
    protected $signature = 'dgii:cert-test
        {--company= : ID de la empresa (por defecto la primera activa)}
        {--env= : Ambiente opcional (TesteCF, CerteCF, eCF)}
        {--type=all : Tipo de e-CF a probar (all, E31, E32, E33, E34, E41, E43, E44, E45, E46, E47)}
        {--setup-local : Configura automáticamente E-CF / SellerNet en http://127.0.0.1:8080 e instala certificado .p12 de prueba}
        {--send : Si se especifica, transmite el documento a la DGII además de firmarlo/validarlo}';

    protected $description = 'Valida o transmite el Set de Pruebas de los 10 tipos de e-CF contra el motor SellerNet / DGII';

    public function handle(MSellerEcfService $ecfService, EcfPayloadBuilder $builder): int
    {
        $companyId = $this->option('company');
        $company = $companyId
            ? Company::find($companyId)
            : Company::query()->where('active', true)->orderBy('id')->first();

        if (! $company) {
            $this->error('No se encontró una empresa activa para ejecutar las pruebas.');

            return self::FAILURE;
        }

        if ($this->option('setup-local')) {
            $this->setupLocalSellerNet($company, $ecfService);
            $company->refresh();
        }

        $env = $this->option('env') ?: $company->activeMsellerEnvironment();
        $sendLive = (bool) $this->option('send');
        $requestedType = strtoupper((string) $this->option('type'));

        $this->info("Empresa: {$company->legal_name} (RNC: {$company->tax_id})");
        $this->info('Ambiente: '.$env.' | Modo: '.($sendLive ? 'ENVÍO REAL A DGII' : 'VALIDACIÓN Y FIRMA (?validate=true)'));

        $testDefinitions = [
            'E31' => [
                'type' => 'E31',
                'encf' => 'E310000000001',
                'customer_name' => 'CLIENTE CREDITO FISCAL DGII SRL',
                'customer_tax_id' => '131000001',
                'customer_type' => 'taxpayer',
                'subtotal' => 1500.00,
                'tax' => 0.00,
                'total' => 1500.00,
                'item_desc' => 'GLP Propano a Granel',
            ],
            'E32' => [
                'type' => 'E32',
                'encf' => 'E320000000001',
                'customer_name' => 'Consumidor Final',
                'customer_tax_id' => null,
                'customer_type' => 'consumer',
                'subtotal' => 1500.00,
                'tax' => 0.00,
                'total' => 1500.00,
                'item_desc' => 'GLP Consumo Estación',
            ],
            'E32_250K' => [
                'type' => 'E32',
                'encf' => 'E320000000002',
                'customer_name' => 'CLIENTE CONSUMO MAYOR SRL',
                'customer_tax_id' => '131000001',
                'customer_type' => 'consumer',
                'subtotal' => 255000.00,
                'tax' => 0.00,
                'total' => 255000.00,
                'item_desc' => 'GLP Comercial Despacho Mayor a 250K',
            ],
            'E33' => [
                'type' => 'E33',
                'encf' => 'E330000000001',
                'customer_name' => 'CLIENTE CREDITO FISCAL DGII SRL',
                'customer_tax_id' => '131000001',
                'customer_type' => 'taxpayer',
                'subtotal' => 500.00,
                'tax' => 0.00,
                'total' => 500.00,
                'item_desc' => 'Cargo por Ajuste Nota de Débito',
                'ref_ncf' => 'E310000000001',
                'mod_code' => '1',
                'mod_reason' => 'Ajuste de prueba certificación DGII',
            ],
            'E34' => [
                'type' => 'E34',
                'encf' => 'E340000000001',
                'customer_name' => 'CLIENTE CREDITO FISCAL DGII SRL',
                'customer_tax_id' => '131000001',
                'customer_type' => 'taxpayer',
                'subtotal' => 500.00,
                'tax' => 0.00,
                'total' => 500.00,
                'item_desc' => 'Descuento por Corrección Nota de Crédito',
                'ref_ncf' => 'E310000000001',
                'mod_code' => '1',
                'mod_reason' => 'Ajuste de prueba certificación DGII',
            ],
            'E41' => [
                'type' => 'E41',
                'encf' => 'E410000000001',
                'customer_name' => 'PROVEEDOR INFORMAL DE SERVICIOS',
                'customer_tax_id' => '131000001',
                'customer_type' => 'taxpayer',
                'subtotal' => 1500.00,
                'tax' => 0.00,
                'total' => 1500.00,
                'item_desc' => 'Servicios Informales de Mantenimiento',
            ],
            'E43' => [
                'type' => 'E43',
                'encf' => 'E430000000001',
                'customer_name' => $company->legal_name,
                'customer_tax_id' => null,
                'customer_type' => 'taxpayer',
                'subtotal' => 1500.00,
                'tax' => 0.00,
                'total' => 1500.00,
                'item_desc' => 'Gastos Menores de Operación Estación',
            ],
            'E44' => [
                'type' => 'E44',
                'encf' => 'E440000000001',
                'customer_name' => 'EMPRESA ZONA FRANCA REGIMEN ESPECIAL',
                'customer_tax_id' => '131000001',
                'customer_type' => 'taxpayer',
                'subtotal' => 1500.00,
                'tax' => 0.00,
                'total' => 1500.00,
                'item_desc' => 'GLP para Régimen Especial Exonerado',
            ],
            'E45' => [
                'type' => 'E45',
                'encf' => 'E450000000001',
                'customer_name' => 'INSTITUCION GUBERNAMENTAL OFICIAL',
                'customer_tax_id' => '131000001',
                'customer_type' => 'taxpayer',
                'subtotal' => 1500.00,
                'tax' => 0.00,
                'total' => 1500.00,
                'item_desc' => 'GLP para Entidad Gubernamental',
            ],
            'E46' => [
                'type' => 'E46',
                'encf' => 'E460000000001',
                'customer_name' => 'CARIBBEAN ENERGY IMPORTERS LLC',
                'customer_tax_id' => null,
                'customer_type' => 'taxpayer',
                'subtotal' => 1500.00,
                'tax' => 0.00,
                'total' => 1500.00,
                'item_desc' => 'GLP para Exportación Internacional',
            ],
            'E47' => [
                'type' => 'E47',
                'encf' => 'E470000000001',
                'customer_name' => 'GLOBAL ENERGY CONSULTING GROUP LLC',
                'customer_tax_id' => 'EXT-0001',
                'customer_type' => 'taxpayer',
                'subtotal' => 1500.00,
                'tax' => 0.00,
                'total' => 1500.00,
                'item_desc' => 'Servicios Técnicos Extranjeros de Asesoría',
                'foreign_currency' => 'USD',
                'exchange_rate' => 60.00,
            ],
        ];

        $keysToRun = match ($requestedType) {
            'ALL' => array_keys($testDefinitions),
            'E32' => ['E32', 'E32_250K'],
            default => isset($testDefinitions[$requestedType]) ? [$requestedType] : array_keys($testDefinitions),
        };

        $rows = [];
        $hasFailure = false;

        foreach ($keysToRun as $key) {
            $def = $testDefinitions[$key];
            $docType = $def['type'];
            $encf = $def['encf'];

            $sampleInvoice = new Invoice([
                'company_id' => $company->id,
                'document_type' => $docType,
                'ncf' => $encf,
                'issued_at' => now(),
                'customer_name' => $def['customer_name'],
                'customer_tax_id' => $def['customer_tax_id'],
                'customer_type' => $def['customer_type'],
                'subtotal' => number_format((float) $def['subtotal'], 2, '.', ''),
                'tax' => number_format((float) $def['tax'], 2, '.', ''),
                'total' => number_format((float) $def['total'], 2, '.', ''),
                'payment_condition' => 'cash',
                'modification_code' => $def['mod_code'] ?? null,
                'modification_reason' => $def['mod_reason'] ?? null,
                'replaced_ncf' => $def['ref_ncf'] ?? null,
                'foreign_currency' => $def['foreign_currency'] ?? null,
                'exchange_rate' => $def['exchange_rate'] ?? null,
                'additional_ecf_data' => array_filter([
                    'ncf_modificado' => $def['ref_ncf'] ?? null,
                    'fecha_ncf_modificado' => isset($def['ref_ncf']) ? now()->format('Y-m-d') : null,
                    'codigo_modificacion' => $def['mod_code'] ?? null,
                    'razon_modificacion' => $def['mod_reason'] ?? null,
                ]),
            ]);
            $sampleInvoice->setRelation('company', $company);
            $sampleInvoice->setRelation('items', collect());

            $sampleEcf = new EcfDocument([
                'company_id' => $company->id,
                'document_type' => $docType,
                'encf' => $encf,
                'environment' => $env,
            ]);
            $sampleEcf->setRelation('invoice', $sampleInvoice);
            $sampleEcf->setRelation('company', $company);

            try {
                $payload = $builder->build($sampleEcf);
                $res = $ecfService->sendDocument($payload, $company, ! $sendLive, 25, $env);

                $secCode = (string) ($res['securityCode'] ?? '—');
                $status = (string) ($res['status'] ?? ($res['valid'] ?? false ? 'Firmado OK (Prueba)' : 'OK'));
                $mappedStatus = $sendLive
                    ? (str_contains(mb_strtolower($status), 'aceptado') ? 'accepted' : 'received')
                    : 'accepted';

                $existingDoc = EcfDocument::query()
                    ->where('company_id', $company->id)
                    ->where('environment', $env)
                    ->where('encf', $encf)
                    ->whereNull('invoice_id')
                    ->first();

                $docAttrs = [
                    'company_id' => $company->id,
                    'invoice_id' => null,
                    'environment' => $env,
                    'document_type' => $docType,
                    'encf' => $encf,
                    'status' => $mappedStatus,
                    'mseller_status' => $status,
                    'internal_track_id' => $res['internalTrackId'] ?? ('cert-'.strtolower($docType).'-'.uniqid()),
                    'dgii_track_id' => $res['dgiiTrackId'] ?? $res['trackId'] ?? null,
                    'security_code' => $existingDoc?->security_code ?: ($res['securityCode'] ?? null),
                    'qr_url' => $res['qr_url'] ?? $res['qrUrl'] ?? null,
                    'signed_date' => $res['signedDate'] ?? null,
                    'signed_xml' => $res['signedXml'] ?? $res['xml'] ?? null,
                    'document_payload' => $payload,
                    'response_payload' => $res,
                    'sent_at' => now(),
                    'accepted_at' => $mappedStatus === 'accepted' ? now() : null,
                ];

                if ($existingDoc) {
                    $existingDoc->update($docAttrs);
                } else {
                    EcfDocument::create($docAttrs);
                }

                $rows[] = [$docType, $encf, 'OK', $secCode, $status];
            } catch (Throwable $e) {
                $hasFailure = true;
                $rows[] = [$docType, $encf, 'ERROR', '—', mb_substr($e->getMessage(), 0, 80)];
            }
        }

        $this->table(['Tipo', 'e-NCF', 'Resultado', 'SecurityCode', 'Estado / Detalle'], $rows);

        return $hasFailure ? self::FAILURE : self::SUCCESS;
    }

    private function setupLocalSellerNet(Company $company, MSellerEcfService $ecfService): void
    {
        $baseUrl = rtrim((string) config('services.mseller.sellernet_url', 'http://127.0.0.1:8080'), '/');

        $company->update([
            'ecf_engine_mode' => 'sellernet',
            'ecf_custom_base_url' => $baseUrl,
            'mseller_enabled' => true,
            'mseller_environment' => 'TesteCF',
            'mseller_email' => 'ecf@glpcontrol.local',
            'mseller_password' => 'ChangeThisStrongPassword!2026',
            'mseller_api_key_testecf' => 'glp_testecf_key_2026',
            'mseller_api_key_certecf' => 'glp_certecf_key_2026',
            'mseller_api_key_ecf' => 'glp_ecf_prod_key_2026',
            'mseller_webhook_secret' => 'whsec_local_sellernet_secret_2026',
            'mseller_monthly_req_limit' => 999999,
        ]);

        $ecfService->forgetCachedTokens($company);

        $config = [
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
            'digest_alg' => 'sha256',
        ];
        foreach ([getenv('OPENSSL_CONF') ?: null, 'C:/xampp/apache/conf/openssl.cnf', 'C:/xampp/php/extras/ssl/openssl.cnf'] as $conf) {
            if ($conf && is_file($conf)) {
                $config['config'] = $conf;
                break;
            }
        }

        $privKey = openssl_pkey_new($config);
        $csr = openssl_csr_new([
            'countryName' => 'DO',
            'stateOrProvinceName' => 'Distrito Nacional',
            'localityName' => 'Santo Domingo',
            'organizationName' => $company->legal_name ?: 'PEGUERO GAS SRL',
            'commonName' => ($company->trade_name ?: $company->legal_name ?: 'PEGUERO GAS').' TesteCF',
        ], $privKey, $config);
        $x509 = openssl_csr_sign($csr, null, $privKey, 365, $config, random_int(1000, 999999));
        $p12Bytes = '';
        openssl_pkcs12_export($x509, $p12Bytes, $privKey, 'TestPass123!');

        $tmpPath = tempnam(sys_get_temp_dir(), 'ecf_p12_') ?: (sys_get_temp_dir().'/ecf_test_'.uniqid().'.p12');
        file_put_contents($tmpPath, $p12Bytes);

        $uploadedFile = new \Illuminate\Http\UploadedFile($tmpPath, 'test-local.p12', 'application/x-pkcs12', null, true);
        $res = $ecfService->uploadCertificate($company, $uploadedFile, 'TestPass123!', 'TesteCF');
        @unlink($tmpPath);

        $this->info("✓ E-CF / SellerNet activado en {$baseUrl} · {$res['message']}");
    }
}
