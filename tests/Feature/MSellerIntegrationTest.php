<?php

namespace Tests\Feature;

use App\Jobs\SendEcfDocument;
use App\Jobs\SyncPendingEcfBatchJob;
use App\Models\CashShift;
use App\Models\CommercialPlan;
use App\Models\Company;
use App\Models\Dispenser;
use App\Models\EcfDocument;
use App\Models\EcfSequenceVoid;
use App\Models\EcfStatusLog;
use App\Models\FiscalAuthorization;
use App\Models\InventoryMovement;
use App\Models\Invoice;
use App\Models\License;
use App\Models\LicenseAssignment;
use App\Models\Station;
use App\Models\Tank;
use App\Models\User;
use App\Services\EcfPayloadBuilder;
use App\Services\InvoiceService;
use App\Services\MSellerEcfService;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use LogicException;
use Tests\TestCase;

class MSellerIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlSeeder::class);
        config([
            'security.mfa.required' => false,
            'services.zarelafact.enabled' => false,
            'services.zarelafact.provider' => 'mseller',
            'services.mseller.enabled' => true,
            'services.mseller.base_url' => 'https://ecf.api.mseller.app',
            'services.mseller.validate_before_send' => false,
            'services.rnc_lookup.enforce_verification' => false,
        ]);
    }

    private function createOperationalTenant(array $companyOverrides = []): array
    {
        $plan = CommercialPlan::create([
            'code' => 'plan-mseller-' . uniqid(),
            'name' => 'Plan Profesional GLP',
            'price' => 1300.00,
            'currency' => 'DOP',
            'billing_period_days' => 30,
            'max_users' => 5,
            'max_stations' => 2,
            'max_fiscal_invoices' => 150,
            'hard_max_fiscal_invoices' => 500,
            'extra_fiscal_invoice_price' => 2.50,
            'allow_overage' => true,
            'sort_order' => 1,
            'active' => true,
        ]);

        $company = Company::create(array_merge([
            'legal_name' => 'Estación Caribe Gas SRL',
            'trade_name' => 'Caribe Gas',
            'tax_id' => '130862346',
            'address' => 'Av. 27 de Febrero #100, Santo Domingo',
            'mseller_email' => 'ecf@caribegas.do',
            'mseller_password' => 'SecretTenant#2026',
            'mseller_api_key_testecf' => 'key-test-caribe',
            'mseller_api_key_certecf' => 'key-cert-caribe',
            'mseller_api_key_ecf' => 'key-prod-caribe',
            'mseller_webhook_secret' => 'whsec_caribe_secret_2026',
            'mseller_environment' => 'CerteCF',
            'mseller_enabled' => true,
            'active' => true,
        ], $companyOverrides));

        $station = Station::create([
            'company_id' => $company->id,
            'name' => 'Estación Principal',
            'code' => 'EST-' . $company->id,
            'address' => 'Av. Principal #10',
            'sale_price_per_gallon' => 137.20,
            'sale_tax_rate' => 0,
            'active' => true,
        ]);

        $tank = Tank::create([
            'station_id' => $station->id,
            'code' => 'TK-1',
            'name' => 'Tanque GLP 1',
            'nominal_capacity_gallons' => 10000,
            'operational_capacity_gallons' => 9000,
            'minimum_reserve_gallons' => 100,
            'average_cost_per_gallon' => 95.00,
        ]);

        $dispenser = Dispenser::create([
            'station_id' => $station->id,
            'tank_id' => $tank->id,
            'code' => 'M1',
            'status' => 'available',
        ]);

        $admin = User::factory()->create([
            'company_id' => $company->id,
            'station_id' => $station->id,
            'role' => 'owner',
            'active' => true,
            'must_change_password' => false,
            'password' => bcrypt('AdminPass#2026!'),
        ]);

        InventoryMovement::create([
            'station_id' => $station->id,
            'tank_id' => $tank->id,
            'user_id' => $admin->id,
            'type' => 'entry',
            'quantity_gallons' => 5000,
            'unit_cost' => 95.00,
            'idempotency_key' => 'init-stock-' . $tank->id,
            'observation' => 'Carga inicial de prueba',
        ]);

        $company->licenses()->delete();
        $license = License::create([
            'company_id' => $company->id,
            'commercial_plan_id' => $plan->id,
            'name' => 'Licencia Activa',
            'status' => 'active',
            'max_users' => 5,
            'max_stations' => 2,
            'max_fiscal_invoices' => 150,
            'hard_max_fiscal_invoices' => 500,
            'extra_fiscal_invoice_price' => 2.50,
            'allow_overage' => true,
            'starts_at' => now()->subDays(5),
            'ends_at' => now()->addDays(25),
            'fiscal_cycle_starts_at' => now()->subDays(5),
        ]);

        LicenseAssignment::create([
            'license_id' => $license->id,
            'user_id' => $admin->id,
            'status' => 'active',
            'activated_at' => now()->subDays(5),
            'expires_at' => $license->ends_at,
        ]);

        $shift = CashShift::create([
            'station_id' => $station->id,
            'opened_by' => $admin->id,
            'shift_number' => 'T-' . $station->id . '-001',
            'opening_cash' => 1000,
            'status' => 'open',
            'opened_at' => now(),
        ]);

        foreach (['E31', 'E32', 'E33', 'E34', 'E41', 'E43', 'E44', 'E45', 'E46', 'E47'] as $docType) {
            FiscalAuthorization::create([
                'company_id' => $company->id,
                'document_type' => $docType,
                'series' => $docType,
                'authorized_from' => 1,
                'authorized_to' => 500,
                'used_count' => 0,
                'registered_at' => now()->subDay(),
                'valid_until' => now()->addYear(),
                'active' => true,
            ]);
        }

        return [$company, $station, $tank, $dispenser, $admin, $shift, $license];
    }

    public function test_mseller_authenticates_on_the_server_and_validates_without_sending(): void
    {
        config([
            'services.mseller.enabled' => true,
            'services.mseller.environment' => 'TesteCF',
            'services.mseller.base_url' => 'https://ecf.api.mseller.app',
            'services.mseller.email' => 'test@example.com',
            'services.mseller.password' => 'secret',
            'services.mseller.api_key' => 'test-api-key',
        ]);
        Http::fake([
            '*customer/authentication' => Http::response(['idToken' => 'server-token'], 200),
            '*documentos-ecf?validate=true' => Http::response(['valid' => true], 200),
        ]);

        $result = app(MSellerEcfService::class)->validateDocument(['ECF' => ['Encabezado' => ['Version' => '1.0']]]);

        $this->assertTrue($result['valid']);
        Http::assertSent(fn ($request) => str_contains($request->url(), '/customer/authentication') && $request->data()['email'] === 'test@example.com');
        Http::assertSent(fn ($request) => str_contains($request->url(), 'documentos-ecf?validate=true') && $request->header('X-API-KEY')[0] === 'test-api-key' && $request->header('Authorization')[0] === 'Bearer server-token');
    }

    public function test_multi_tenant_credentials_are_isolated_encrypted_cached_and_detect_missing_p12(): void
    {
        [$companyA] = $this->createOperationalTenant([
            'legal_name' => 'Tenant Alpha SRL',
            'tax_id' => '131111111',
            'mseller_email' => 'alpha@tenant.do',
            'mseller_password' => 'AlphaPass123!',
            'mseller_api_key_certecf' => 'alpha-cert-key',
            'mseller_environment' => 'CerteCF',
        ]);

        [$companyB] = $this->createOperationalTenant([
            'legal_name' => 'Tenant Beta SRL',
            'tax_id' => '132222222',
            'mseller_email' => 'beta@tenant.do',
            'mseller_password' => 'BetaPass456!',
            'mseller_api_key_ecf' => 'beta-prod-key',
            'mseller_environment' => 'eCF',
        ]);

        // Verificar cifrado real en base de datos (nunca en texto plano)
        $rawRowA = DB::table('companies')->where('id', $companyA->id)->first();
        $this->assertNotSame('AlphaPass123!', $rawRowA->mseller_password);
        $this->assertNotSame('alpha-cert-key', $rawRowA->mseller_api_key_certecf);

        $authCalls = 0;
        Http::fake(function ($request) use (&$authCalls) {
            if (str_contains($request->url(), '/CerteCF/customer/authentication')) {
                $authCalls++;
                return Http::response(['idToken' => 'token-alpha-certecf'], 200);
            }
            if (str_contains($request->url(), '/eCF/customer/authentication')) {
                return Http::response(['idToken' => 'token-beta-ecf'], 200);
            }
            if (str_contains($request->url(), '/CerteCF/documentos-ecf')) {
                $this->assertSame('alpha-cert-key', $request->header('X-API-KEY')[0] ?? null);
                $this->assertSame('Bearer token-alpha-certecf', $request->header('Authorization')[0] ?? null);
                return Http::response(['ecf' => 'E320000000001', 'securityCode' => 'AB12CD', 'status' => 'En Cola'], 200);
            }
            if (str_contains($request->url(), '/eCF/documentos-ecf')) {
                $this->assertSame('beta-prod-key', $request->header('X-API-KEY')[0] ?? null);
                $this->assertSame('Bearer token-beta-ecf', $request->header('Authorization')[0] ?? null);
                return Http::response(['code' => 'CERTIFICATE_NOT_CONFIGURED', 'message' => 'Certificate not configured'], 412);
            }

            return Http::response([], 404);
        });

        $service = app(MSellerEcfService::class);

        // Dos llamadas seguidas para Company A deben reutilizar el idToken en caché (1 solo login)
        $service->sendDocument(['ECF' => []], $companyA);
        $service->sendDocument(['ECF' => []], $companyA);
        $this->assertSame(1, $authCalls);
        $this->assertSame(2, (int) $companyA->fresh()->mseller_requests_used_month);

        // Company B sin certificado .p12 cargado en MSeller recibe mensaje claro en español
        try {
            $service->sendDocument(['ECF' => []], $companyB);
            $this->fail('Debió lanzar ValidationException por falta de certificado .p12 (412).');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('certificate', $e->errors());
        }
    }

    public function test_payload_builder_generates_valid_dgii_structures_for_all_10_ecf_types(): void
    {
        [$company, $station, $tank, $dispenser, $admin] = $this->createOperationalTenant();
        $invoiceService = app(InvoiceService::class);
        $builder = app(EcfPayloadBuilder::class);

        // Desactivar MSeller temporalmente para emitir las 10 facturas locales y validar estructura pura del PayloadBuilder
        $company->update(['mseller_enabled' => false]);

        $baseSaleInvoice = $invoiceService->issue($admin, [
            'document_type' => 'E31',
            'customer_name' => 'Industrias Dominicanas SRL',
            'customer_tax_id' => '101010101',
            'customer_type' => 'taxpayer',
            'subtotal' => 1000,
            'tax' => 0,
            'total' => 1000,
            'items' => [['description' => 'GLP Granel', 'quantity' => 10, 'unit_price' => 100, 'tax_rate' => 0, 'line_total' => 1000]],
        ]);

        $cases = [
            'E31' => $baseSaleInvoice,
            'E32' => $invoiceService->issue($admin, [
                'document_type' => 'E32',
                'customer_name' => 'Consumidor final',
                'subtotal' => 500,
                'tax' => 0,
                'total' => 500,
                'items' => [['description' => 'GLP Vehicular', 'quantity' => 5, 'unit_price' => 100, 'tax_rate' => 0, 'line_total' => 500]],
            ]),
            'E33' => $invoiceService->issue($admin, [
                'document_type' => 'E33',
                'reference_invoice_id' => $baseSaleInvoice->id,
                'modification_code' => '3',
                'modification_reason' => 'Cargo diferencial de precio',
                'customer_name' => 'Industrias Dominicanas SRL',
                'customer_tax_id' => '101010101',
                'subtotal' => 150,
                'tax' => 0,
                'total' => 150,
                'items' => [['description' => 'Ajuste débito', 'quantity' => 1, 'unit_price' => 150, 'tax_rate' => 0, 'line_total' => 150]],
            ]),
            'E34' => $invoiceService->issue($admin, [
                'document_type' => 'E34',
                'reference_invoice_id' => $baseSaleInvoice->id,
                'modification_code' => '1',
                'modification_reason' => 'Anulación de operación',
                'customer_name' => 'Industrias Dominicanas SRL',
                'customer_tax_id' => '101010101',
                'subtotal' => 1000,
                'tax' => 0,
                'total' => 1000,
                'items' => [['description' => 'Reversión GLP', 'quantity' => 10, 'unit_price' => 100, 'tax_rate' => 0, 'line_total' => 1000]],
            ]),
            'E41' => $invoiceService->issue($admin, [
                'document_type' => 'E41',
                'customer_name' => 'Juan Pérez Proveedor Informal',
                'customer_tax_id' => '00112345678',
                'subtotal' => 2000,
                'tax' => 360,
                'withholding_itbis' => 360,
                'withholding_isr' => 200,
                'total' => 2360,
                'items' => [['description' => 'Mantenimiento pintura', 'quantity' => 1, 'good_or_service' => 2, 'billing_indicator' => 1, 'unit_price' => 2000, 'tax_rate' => 18, 'withholding_itbis' => 360, 'withholding_isr' => 200, 'line_total' => 2360]],
            ]),
            'E43' => $invoiceService->issue($admin, [
                'document_type' => 'E43',
                'customer_name' => 'Peajes y parqueos',
                'subtotal' => 450,
                'tax' => 0,
                'total' => 450,
                'items' => [['description' => 'Peaje autopista', 'quantity' => 1, 'good_or_service' => 2, 'billing_indicator' => 4, 'unit_price' => 450, 'tax_rate' => 0, 'line_total' => 450]],
            ]),
            'E44' => $invoiceService->issue($admin, [
                'document_type' => 'E44',
                'customer_name' => 'Zona Franca Industrial SRL',
                'customer_tax_id' => '130998877',
                'subtotal' => 3000,
                'tax' => 0,
                'total' => 3000,
                'items' => [['description' => 'GLP Régimen Especial', 'quantity' => 30, 'unit_price' => 100, 'tax_rate' => 0, 'line_total' => 3000]],
            ]),
            'E45' => $invoiceService->issue($admin, [
                'document_type' => 'E45',
                'customer_name' => 'Ministerio de Obras Públicas',
                'customer_tax_id' => '401007551',
                'subtotal' => 5000,
                'tax' => 0,
                'total' => 5000,
                'items' => [['description' => 'Suministro Estatal GLP', 'quantity' => 50, 'unit_price' => 100, 'tax_rate' => 0, 'line_total' => 5000]],
            ]),
            'E46' => $invoiceService->issue($admin, [
                'document_type' => 'E46',
                'customer_name' => 'Caribbean Energy Corp',
                'additional_ecf_data' => ['foreign_id' => 'US-774411'],
                'subtotal' => 8000,
                'tax' => 0,
                'total' => 8000,
                'items' => [['description' => 'Exportación GLP', 'quantity' => 80, 'billing_indicator' => 3, 'unit_price' => 100, 'tax_rate' => 0, 'line_total' => 8000]],
            ]),
            'E47' => $invoiceService->issue($admin, [
                'document_type' => 'E47',
                'customer_name' => 'Cloud Telemetry LLC',
                'additional_ecf_data' => ['foreign_id' => 'US-99887766'],
                'subtotal' => 10000,
                'tax' => 0,
                'withholding_isr' => 2700,
                'total' => 10000,
                'items' => [['description' => 'Licencia software telemetría exterior', 'quantity' => 1, 'good_or_service' => 2, 'billing_indicator' => 4, 'unit_price' => 10000, 'tax_rate' => 0, 'withholding_isr' => 2700, 'line_total' => 10000]],
            ]),
        ];

        foreach ($cases as $code => $inv) {
            $ecf = new EcfDocument(['company_id' => $company->id, 'document_type' => $code, 'encf' => $inv->ncf]);
            $ecf->setRelation('invoice', $inv);
            $ecf->setRelation('company', $company);

            $built = $builder->build($ecf);
            $this->assertArrayHasKey('ECF', $built, "Falta nodo raíz ECF en {$code}");
            $header = $built['ECF']['Encabezado'];
            $this->assertSame((int) substr($code, 1), $header['IdDoc']['TipoeCF'], "TipoeCF inválido en {$code}");

            if (in_array($code, ['E32', 'E34'], true)) {
                $this->assertArrayNotHasKey('FechaVencimientoSecuencia', $header['IdDoc'], "{$code} no debe incluir FechaVencimientoSecuencia");
            }
            if (in_array($code, ['E33', 'E34'], true)) {
                $this->assertSame($baseSaleInvoice->ncf, $built['ECF']['InformacionReferencia']['NCFModificado'] ?? null);
            }
            if ($code === 'E41') {
                $this->assertEquals('360.00', $header['Totales']['TotalITBISRetenido']);
                $this->assertEquals('200.00', $header['Totales']['TotalISRRetencion']);
            }
            if ($code === 'E43') {
                $this->assertArrayNotHasKey('Comprador', $header, 'E43 Gastos Menores no lleva Comprador');
                $this->assertArrayNotHasKey('TipoPago', $header['IdDoc'], 'E43 no lleva TipoPago');
            }
            if ($code === 'E46') {
                $this->assertArrayHasKey('Transporte', $header);
                $this->assertSame('0.00', $header['Totales']['TotalITBIS3']);
            }
            if ($code === 'E47') {
                $this->assertSame('US-99887766', $header['Comprador']['IdentificadorExtranjero'] ?? null);
                $this->assertEquals('2700.00', $header['Totales']['TotalISRRetencion']);
            }
        }
    }

    public function test_pos_sale_fast_sync_renders_dgii_qr_and_security_code_and_enforces_250k_e32_threshold(): void
    {
        [$company, $station, $tank, $dispenser, $admin, $shift] = $this->createOperationalTenant();

        // Asegurar suficiente stock para probar >= RD$ 250,000 (2,000 gal * 137.20 = RD$ 274,400)
        $tank->update(['nominal_capacity_gallons' => 20000, 'operational_capacity_gallons' => 18000]);

        Http::fake([
            '*customer/authentication' => Http::response(['idToken' => 'pos-fast-token'], 200),
            '*documentos-ecf' => Http::response([
                'rnc' => '130862346',
                'ecf' => 'E320000000001',
                'internalTrackId' => 'trk-fast-001',
                'securityCode' => 'X9K4P2',
                'signedDate' => '28-10-2026 09:15:00',
                'qr_url' => 'https://ecf.dgii.gov.do/CerteCF/ConsultaTimbreFC?RncEmisor=130862346&ENCF=E320000000001&MontoTotal=500.00&CodigoSeguridad=X9K4P2',
                'status' => 'En Cola',
            ], 200),
        ]);

        // 1. Venta normal E32 < RD$ 250,000 sin RNC (Consumidor final): firma en ~300ms y guarda Código de Seguridad + QR DGII
        $resp = $this->actingAs($admin)->post(route('sales.store'), [
            'cash_shift_id' => $shift->id,
            'dispenser_id' => $dispenser->id,
            'operator_id' => $admin->id,
            'quantity_mode' => 'amount',
            'sale_amount' => 500.00,
            'payment_method' => 'cash',
            'amount_received' => 500.00,
            'document_type' => 'E32',
            'customer_name' => 'Consumidor final',
        ]);

        $resp->assertRedirect();
        $ecfDoc = EcfDocument::latest('id')->firstOrFail();
        $this->assertSame('X9K4P2', $ecfDoc->security_code);
        $this->assertSame('28-10-2026 09:15:00', $ecfDoc->signed_date);
        $this->assertStringContainsString('ecf.dgii.gov.do', (string) $ecfDoc->qr_url);

        // Verificar Representación Impresa en pantalla de recibo / venta
        $this->actingAs($admin)->get(route('sales.show', $ecfDoc->sale_id))
            ->assertOk()
            ->assertSee('X9K4P2')
            ->assertSee('28-10-2026 09:15:00')
            ->assertSee('Consulta oficial DGII');

        // 2. Venta E32 >= RD$ 250,000 SIN identificar al comprador debe ser bloqueada por Norma DGII
        $blockedResp = $this->actingAs($admin)
            ->from(route('sales.index'))
            ->post(route('sales.store'), [
                'cash_shift_id' => $shift->id,
                'dispenser_id' => $dispenser->id,
                'operator_id' => $admin->id,
                'quantity_mode' => 'amount',
                'sale_amount' => 260000.00,
                'payment_method' => 'transfer',
                'payment_reference' => 'TRF-260K',
                'document_type' => 'E32',
                'customer_name' => 'Consumidor final',
            ]);

        $blockedResp->assertRedirect(route('sales.index'));
        $blockedResp->assertSessionHasErrors('customer_tax_id');
    }

    public function test_webhook_hmac_verification_replay_protection_idempotency_and_spanish_status_mapping(): void
    {
        [$company, $station, $tank, $dispenser, $admin] = $this->createOperationalTenant([
            'tax_id' => '130862346',
            'mseller_webhook_secret' => 'whsec_super_secret_hmac',
        ]);
        $company->update(['mseller_enabled' => false]);

        $invoice = app(InvoiceService::class)->issue($admin, [
            'document_type' => 'E32',
            'subtotal' => 300,
            'total' => 300,
            'items' => [['description' => 'GLP', 'quantity' => 2, 'unit_price' => 150, 'tax_rate' => 0, 'line_total' => 300]],
        ]);

        $ecfDoc = EcfDocument::create([
            'company_id' => $company->id,
            'invoice_id' => $invoice->id,
            'environment' => 'CerteCF',
            'document_type' => 'E32',
            'encf' => $invoice->ncf,
            'status' => 'received',
            'mseller_status' => 'En Cola',
            'security_code' => 'ZX98CV',
        ]);

        $payloadArray = [
            'event' => 'DOCUMENT_STATUS_UPDATE',
            'data' => [
                'rnc' => '130862346',
                'ecf' => $invoice->ncf,
                'status' => 'Aceptado',
                'trackId' => 'dgii-track-9988',
            ],
        ];
        $rawJson = json_encode($payloadArray, JSON_UNESCAPED_SLASHES);

        // 1. Firma inválida => 401
        $this->call('POST', route('webhooks.mseller.ecf'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_ECF_SIGNATURE' => 't=' . time() . ',sha256=deadbeef',
        ], $rawJson)->assertStatus(401);

        // 2. Replay attack (> 300 segundos) => 401
        $oldTs = time() - 600;
        $oldHash = hash_hmac('sha256', $oldTs . '.' . $rawJson, 'whsec_super_secret_hmac');
        $this->call('POST', route('webhooks.mseller.ecf'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_ECF_SIGNATURE' => "t={$oldTs},sha256={$oldHash}",
        ], $rawJson)->assertStatus(401);

        // 3. Ping de prueba desde el portal MSeller (X-Ecf-Test: true) => 200
        $nowTs = time();
        $validHash = hash_hmac('sha256', $nowTs . '.' . $rawJson, 'whsec_super_secret_hmac');
        $this->call('POST', route('webhooks.mseller.ecf'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_ECF_SIGNATURE' => "t={$nowTs},sha256={$validHash}",
            'HTTP_X_ECF_TEST' => 'true',
        ], $rawJson)->assertOk()->assertJson(['received' => true, 'test' => true]);

        // 4. Evento real firmado => actualiza a 'accepted' ('Aceptado') y guarda dgii_track_id
        $this->call('POST', route('webhooks.mseller.ecf'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_ECF_SIGNATURE' => "t={$nowTs},sha256={$validHash}",
            'HTTP_X_ECF_EVENT' => 'DOCUMENT_STATUS_UPDATE',
            'HTTP_X_ECF_DELIVERY_ID' => 'deliv-unique-001',
        ], $rawJson)->assertOk()->assertJson(['received' => true]);

        $ecfDoc->refresh();
        $this->assertSame('accepted', $ecfDoc->status);
        $this->assertSame('Aceptado', $ecfDoc->mseller_status);
        $this->assertSame('dgii-track-9988', $ecfDoc->dgii_track_id);
        $this->assertNotNull($ecfDoc->accepted_at);

        // 5. Reintento con mismo X-Ecf-Delivery-Id => idempotente (no duplica EcfStatusLog)
        $this->call('POST', route('webhooks.mseller.ecf'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_ECF_SIGNATURE' => "t={$nowTs},sha256={$validHash}",
            'HTTP_X_ECF_DELIVERY_ID' => 'deliv-unique-001',
        ], $rawJson)->assertOk()->assertJson(['duplicate' => true]);

        $this->assertSame(1, EcfStatusLog::where('delivery_id', 'deliv-unique-001')->count());
    }

    public function test_batch_status_sync_updates_multiple_pending_ecfs_in_single_api_call(): void
    {
        [$company, $station, $tank, $dispenser, $admin] = $this->createOperationalTenant();
        $company->update(['mseller_enabled' => false]);
        $invoiceService = app(InvoiceService::class);

        $inv1 = $invoiceService->issue($admin, ['document_type' => 'E32', 'subtotal' => 100, 'total' => 100]);
        $inv2 = $invoiceService->issue($admin, ['document_type' => 'E32', 'subtotal' => 200, 'total' => 200]);

        $company->update(['mseller_enabled' => true]);

        $doc1 = EcfDocument::create(['company_id' => $company->id, 'invoice_id' => $inv1->id, 'environment' => 'CerteCF', 'document_type' => 'E32', 'encf' => $inv1->ncf, 'status' => 'received']);
        $doc2 = EcfDocument::create(['company_id' => $company->id, 'invoice_id' => $inv2->id, 'environment' => 'CerteCF', 'document_type' => 'E32', 'encf' => $inv2->ncf, 'status' => 'received']);

        $batchRequests = 0;
        Http::fake(function ($request) use (&$batchRequests, $inv1, $inv2) {
            if (str_contains($request->url(), '/customer/authentication')) {
                return Http::response(['idToken' => 'batch-token'], 200);
            }
            if (str_contains($request->url(), '/documentos-ecf/status/batch')) {
                $batchRequests++;
                return Http::response([
                    'total' => 2,
                    'results' => [
                        ['ecf' => $inv1->ncf, 'status' => 'Aceptado', 'trackId' => 'trk-1'],
                        ['ecf' => $inv2->ncf, 'status' => 'Aceptado Condicional', 'trackId' => 'trk-2'],
                    ],
                ], 200);
            }

            return Http::response([], 404);
        });

        SyncPendingEcfBatchJob::dispatchSync($company->id);

        $this->assertSame(1, $batchRequests);
        $this->assertSame('accepted', $doc1->fresh()->status);
        $this->assertSame('accepted_conditional', $doc2->fresh()->status);
    }

    public function test_administrative_ecf_issuance_and_anecf_unused_sequence_voiding_with_guards(): void
    {
        [$company, $station, $tank, $dispenser, $admin] = $this->createOperationalTenant();

        Http::fake([
            '*customer/authentication' => Http::response(['idToken' => 'admin-token'], 200),
            '*documentos-ecf' => Http::response([
                'ecf' => 'E340000000001',
                'internalTrackId' => 'adm-trk-1',
                'securityCode' => 'NC9911',
                'signedDate' => '28-10-2026 10:00:00',
                'qr_url' => 'https://ecf.dgii.gov.do/CerteCF/ConsultaTimbre?ENCF=E340000000001',
                'status' => 'Aceptado',
            ], 200),
            '*customer/void-ncf' => Http::response([
                'voidId' => 'void-anecf-77',
                'status' => 'Aceptado',
                'totalVoided' => 10,
                'fechaHoraAnulacion' => '28-10-2026 10:05:00',
            ], 200),
        ]);

        // Emitir factura original E31 para luego aplicarle Nota de Crédito E34 desde Control de Facturas
        $origE31 = app(InvoiceService::class)->issue($admin, [
            'document_type' => 'E31',
            'customer_name' => 'Constructora Nacional SRL',
            'customer_tax_id' => '101999888',
            'customer_type' => 'taxpayer',
            'subtotal' => 1000,
            'tax' => 0,
            'total' => 1000,
            'items' => [['description' => 'GLP', 'quantity' => 10, 'unit_price' => 100, 'tax_rate' => 0, 'line_total' => 1000]],
        ]);

        // 1. Emitir E34 desde InvoiceControlController
        $e34Resp = $this->actingAs($admin)->post(route('invoice-control.ecf.store'), [
            'admin_password' => 'AdminPass#2026!',
            'document_type' => 'E34',
            'referenced_invoice_id' => $origE31->id,
            'modification_code' => 1,
            'modification_reason' => 'Devolución acordada con el cliente',
            'customer_name' => 'Constructora Nacional SRL',
            'customer_tax_id' => '101999888',
            'description' => 'Reversión GLP Constructora',
            'quantity' => 10,
            'unit_price' => 100,
            'tax_rate' => 0,
            'indicador_bien_servicio' => 1,
        ]);

        $creditNote = Invoice::where('document_type', 'E34')->latest('id')->firstOrFail();
        $e34Resp->assertRedirect(route('invoices.print', $creditNote));
        $this->assertSame($origE31->id, $creditNote->reference_invoice_id);

        // Verificar vista de impresión dedicada de e-CF administrativos
        $this->actingAs($admin)->get(route('invoices.print', $creditNote))
            ->assertOk()
            ->assertSee($creditNote->ncf)
            ->assertSee($origE31->ncf)
            ->assertSee('NC9911');

        // 2. Intentar ANECF sobre secuencia YA EMITIDA (secuencia 1 de E31) => bloqueado por Norma 01-2020
        $blockedVoid = $this->actingAs($admin)
            ->from(route('invoice-control.index'))
            ->post(route('invoice-control.ecf.void-sequences'), [
                'admin_password' => 'AdminPass#2026!',
                'document_type' => 'E31',
                'sequence_from' => 1,
                'sequence_to' => 5,
                'reason' => 'Intento inválido sobre secuencia usada',
            ]);
        $blockedVoid->assertRedirect(route('invoice-control.index'));
        $blockedVoid->assertSessionHasErrors('sequence_from');

        // 3. ANECF sobre rango virgen NO utilizado (secuencias 401 a 410 de E31) => transmitido y registrado
        $validVoid = $this->actingAs($admin)
            ->from(route('invoice-control.index'))
            ->post(route('invoice-control.ecf.void-sequences'), [
                'admin_password' => 'AdminPass#2026!',
                'document_type' => 'E31',
                'sequence_from' => 401,
                'sequence_to' => 410,
                'reason' => 'Baja de rango sobrante por cierre de serie',
            ]);
        $validVoid->assertRedirect(route('invoice-control.index'));
        $validVoid->assertSessionHasNoErrors();

        $voidRecord = EcfSequenceVoid::where('company_id', $company->id)->firstOrFail();
        $this->assertSame(10, $voidRecord->total_voided);
        $this->assertSame('void-anecf-77', $voidRecord->void_id);
    }

    public function test_connectivity_contingency_72h_and_10_year_ecf_immutability_guard(): void
    {
        [$company, $station, $tank, $dispenser, $admin, $shift] = $this->createOperationalTenant();

        Http::fake(function () {
            throw new ConnectionException('Simulated ISP outage at station');
        });

        // Al caer el internet, la venta en pista NO se pierde: se registra en contingencia de conectividad (72h)
        $resp = $this->actingAs($admin)->post(route('sales.store'), [
            'cash_shift_id' => $shift->id,
            'dispenser_id' => $dispenser->id,
            'operator_id' => $admin->id,
            'quantity_mode' => 'amount',
            'sale_amount' => 400.00,
            'payment_method' => 'cash',
            'amount_received' => 400.00,
            'document_type' => 'E32',
            'customer_name' => 'Consumidor final',
        ]);

        $resp->assertRedirect();
        $ecfDoc = EcfDocument::latest('id')->firstOrFail();
        $this->assertSame('contingency_connectivity', $ecfDoc->status);
        $this->assertTrue($ecfDoc->is_contingency);
        $this->assertNotNull($ecfDoc->contingency_deadline_at);

        // El recibo muestra la leyenda de contingencia Decreto 587-24
        $this->actingAs($admin)->get(route('sales.show', $ecfDoc->sale_id))
            ->assertOk()
            ->assertSee('COMPROBANTE EMITIDO EN CONTINGENCIA');

        // Cuando luego se firma y acepta, la guardia de conservación de 10 años impide borrar o alterar el código de seguridad
        $ecfDoc->update([
            'status' => 'accepted',
            'security_code' => 'IMMU10',
            'signed_date' => '28-10-2026 11:00:00',
            'accepted_at' => now(),
            'is_contingency' => false,
        ]);

        try {
            $ecfDoc->delete();
            $this->fail('Debió impedir eliminar un EcfDocument (conservación legal de 10 años).');
        } catch (LogicException $e) {
            $this->assertStringContainsString('10 años', $e->getMessage());
        }

        try {
            $ecfDoc->update(['security_code' => 'TAMPER']);
            $this->fail('Debió impedir alterar el security_code de un e-CF firmado.');
        } catch (LogicException $e) {
            $this->assertStringContainsString('alterarse', mb_strtolower($e->getMessage()));
        }
    }

    public function test_master_provisioning_company_certification_panel_and_cash_shift_ecf_summary(): void
    {
        [$company, $station, $tank, $dispenser, $admin, $shift] = $this->createOperationalTenant();
        $master = User::factory()->create(['role' => 'master', 'is_master' => true, 'active' => true]);

        Http::fake([
            '*customer/authentication' => Http::response(['idToken' => 'diag-token'], 200),
            '*documentos-ecf?validate=true' => Http::response(['valid' => true, 'status' => 'OK'], 200),
            '*documentos-ecf' => Http::response([
                'ecf' => 'E320000000001',
                'securityCode' => 'SHFT99',
                'signedDate' => '28-10-2026 12:00:00',
                'qr_url' => 'https://ecf.dgii.gov.do/eCF/ConsultaTimbreFC?ENCF=E320000000001',
                'status' => 'Aceptado',
            ], 200),
        ]);

        // 1. Master aprovisiona credenciales MSeller multi-tenant cifradas
        $this->actingAs($master)->get(route('master.companies.show', ['company' => $company, 'tab' => 'mseller']))
            ->assertOk()
            ->assertSee('Aprovisionamiento Multi-Tenant Cifrado');

        $this->actingAs($master)->put(route('master.companies.mseller.update', $company), [
            'mseller_email' => 'produccion@caribegas.do',
            'mseller_password' => 'ProdPass#2026',
            'mseller_api_key_ecf' => 'prod-api-key-999',
            'mseller_webhook_secret' => 'whsec_prod_999',
            'mseller_environment' => 'eCF',
            'ecf_certification_status' => 'production',
            'mseller_monthly_req_limit' => 6000,
        ])->assertRedirect(route('master.companies.show', ['company' => $company, 'tab' => 'mseller']));

        $company->refresh();
        $this->assertSame('eCF', $company->activeMsellerEnvironment());
        $this->assertTrue($company->isElectronicIssuerInProduction());

        // 2. Master tiene la guía de asistencia DGII con los datos de IT SOLUCLICK, y el cliente tiene el onboarding asistido
        $this->actingAs($master)->get(route('master.companies.show', ['company' => $company, 'tab' => 'mseller']))
            ->assertOk()
            ->assertSee('IT SOLUCLICK SRL')
            ->assertSee('130862346');

        $this->actingAs($admin)->get(route('company.index'))
            ->assertOk()
            ->assertSee('Emisión Electrónica')
            ->assertSee('Paso 1 · Identidad Fiscal');

        $this->actingAs($admin)->postJson(route('company.ecf.mseller.test-invoice'))
            ->assertOk()
            ->assertJson(['ok' => true]);

        // 3. Venta en el turno y verificación del resumen de transmisión e-CF en el cierre de turno (CashShift)
        $this->actingAs($admin)->post(route('sales.store'), [
            'cash_shift_id' => $shift->id,
            'dispenser_id' => $dispenser->id,
            'operator_id' => $admin->id,
            'quantity_mode' => 'amount',
            'sale_amount' => 350.00,
            'payment_method' => 'cash',
            'amount_received' => 350.00,
            'document_type' => 'E32',
            'customer_name' => 'Consumidor final',
        ])->assertRedirect();

        $this->actingAs($admin)->get(route('cash.show', $shift))
            ->assertOk()
            ->assertSee('Conciliación Fiscal e-CF del Turno')
            ->assertSee('E32');
    }

    public function test_webhook_ping_test_and_sellernet_env_secret_return_200_without_polluting_logs(): void
    {
        [$company, $station, $tank, $dispenser, $admin] = $this->createOperationalTenant([
            'tax_id' => '131090257',
            'mseller_webhook_secret' => null,
        ]);

        // 1. GET health probe returns 200 active
        $this->getJson(route('webhooks.mseller.ecf'))
            ->assertOk()
            ->assertJson(['ok' => true, 'status' => 'active']);

        // 2. Ping de prueba WEBHOOK_PING_TEST firmado con SELLERNET_WEBHOOK_SECRET global del .env
        config()->set('services.mseller.webhook_secret', null);
        config()->set('services.sellernet.env_webhook_secret', 'whsec_test_sellernet_env_99');

        $pingPayload = json_encode([
            'event' => 'WEBHOOK_PING_TEST',
            'rnc' => '131090257',
            'timestamp' => now()->toIso8601String(),
            'message' => 'Prueba de conectividad Webhook firmada con HMAC-SHA256 desde el Portal e-CF.',
        ], JSON_UNESCAPED_SLASHES);

        $ts = time();
        $sig = hash_hmac('sha256', $ts.'.'.$pingPayload, 'whsec_test_sellernet_env_99');

        $this->call('POST', route('webhooks.mseller.ecf'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_ECF_SIGNATURE' => "t={$ts},sha256={$sig}",
            'HTTP_X_ECF_EVENT' => 'WEBHOOK_PING_TEST',
            'HTTP_X_ECF_DELIVERY_ID' => 'ping-test-001',
        ], $pingPayload)
            ->assertOk()
            ->assertJson([
                'ok' => true,
                'received' => true,
                'test' => true,
                'event' => 'WEBHOOK_PING_TEST',
                'company_id' => $company->id,
            ]);

        $this->assertSame(0, EcfStatusLog::where('event_type', 'WEBHOOK_PING_TEST')->count());
    }

    public function test_ecf_payload_rounds_item_quantity_to_dgii_two_decimal_limit(): void
    {
        [$company, , , , $admin] = $this->createOperationalTenant();
        $company->update(['mseller_enabled' => false]);

        $invoice = app(InvoiceService::class)->issue($admin, [
            'document_type' => 'E32',
            'customer_name' => 'Consumidor final',
            'subtotal' => 1410.00,
            'tax' => 0,
            'total' => 1410.00,
            'items' => [[
                'description' => 'GLP',
                'quantity' => 10.429,
                'unit_price' => 135.20,
                'tax_rate' => 0,
                'line_total' => 1410.00,
            ]],
        ]);

        $ecf = new EcfDocument([
            'company_id' => $company->id,
            'document_type' => 'E32',
            'encf' => $invoice->ncf,
        ]);
        $ecf->setRelation('invoice', $invoice);
        $ecf->setRelation('company', $company);

        $payload = app(EcfPayloadBuilder::class)->build($ecf);
        $item = $payload['ECF']['DetallesItems']['Item'][0];

        $this->assertSame(10.43, $item['CantidadItem']);
        $this->assertSame(1410.0, $item['MontoItem']);
        $this->assertSame(10.429, (float) $invoice->fresh()->items->first()->quantity);
    }

    public function test_ecf_quantity_that_rounds_to_zero_is_rejected_before_reserving_ncf(): void
    {
        [$company, , , , $admin] = $this->createOperationalTenant();
        $company->update(['mseller_enabled' => false]);

        try {
            app(InvoiceService::class)->issue($admin, [
                'document_type' => 'E32',
                'customer_name' => 'Consumidor final',
                'subtotal' => 1.00,
                'tax' => 0,
                'total' => 1.00,
                'items' => [[
                    'description' => 'GLP',
                    'quantity' => 0.004,
                    'unit_price' => 135.20,
                    'tax_rate' => 0,
                    'line_total' => 1.00,
                ]],
            ]);

            $this->fail('La cantidad inferior a 0.005 no puede redondearse a cero en un e-CF.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('items.0.quantity', $exception->errors());
        }

        $this->assertSame(0, Invoice::where('company_id', $company->id)->count());
        $this->assertSame(0, (int) FiscalAuthorization::where('company_id', $company->id)->value('used_count'));
    }
}
