<?php

namespace Tests\Feature;

use App\Jobs\SendEcfDocument;
use App\Models\CashShift;
use App\Models\Company;
use App\Models\Dispenser;
use App\Models\EcfDocument;
use App\Models\FiscalAuthorization;
use App\Models\InventoryMovement;
use App\Models\Invoice;
use App\Models\InvoiceTemplate;
use App\Models\Sale;
use App\Models\Station;
use App\Models\Tank;
use App\Models\User;
use App\Services\InvoiceService;
use App\Services\MSellerEcfService;
use App\Services\SalesService;
use App\Services\ZarelaFactEcfService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ZarelaFactPartnerWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.zarelafact.provider' => 'zarelafact',
            'services.zarelafact.enabled' => true,
            'services.zarelafact.partner_key' => 'test-partner-key-feature',
            'services.zarelafact.base_url' => 'https://api.zarelafact.test/partner/v1',
            'services.zarelafact.browser_origin' => 'https://erp.test.com',
            'services.zarelafact.environment' => 'testecf',
            'services.mseller.enabled' => false,
        ]);
    }

    public function test_endpoints_for_provisioning_certificate_and_certification(): void
    {
        [$user, $shift, $dispenser, $company] = $this->setupOperationalEnv();

        Http::fake([
            'https://api.zarelafact.test/partner/v1/fiscal-accounts/by-external-id/*' => Http::response([
                'fiscalAccountId' => 'b8c8d6e2-0000-0000-0000-000000000001',
                'externalTenantId' => $company->ensureExternalTenantId(),
                'status' => 'active',
            ], 200),
            'https://api.zarelafact.test/partner/v1/fiscal-accounts/b8c8d6e2-0000-0000-0000-000000000001/certificate-upload-sessions' => Http::response([
                'uploadId' => 'up-feat-1',
                'uploadUrl' => 'https://api.zarelafact.test/uploads/up-feat-1',
                'uploadToken' => 'token-upload-jwt',
                'expiresAt' => now()->addMinutes(30)->toIso8601String(),
            ], 201),
            'https://api.zarelafact.test/partner/v1/fiscal-accounts/b8c8d6e2-0000-0000-0000-000000000001/certification-sessions' => Http::response([
                'fiscalAccountId' => 'b8c8d6e2-0000-0000-0000-000000000001',
                'url' => 'https://app.zarelafact.test/embedded/certification?token=abc',
                'expiresAt' => now()->addMinutes(120)->toIso8601String(),
            ], 201),
            'https://api.zarelafact.test/partner/v1/fiscal-accounts/b8c8d6e2-0000-0000-0000-000000000001/production' => Http::response([
                'state' => 'active',
                'fiscalAccountId' => 'b8c8d6e2-0000-0000-0000-000000000001',
            ], 200),
        ]);

        // 1. Provisioning endpoint
        $resProv = $this->actingAs($user)->postJson(route('company.ecf.provision'));
        $resProv->assertOk()->assertJson(['success' => true]);
        $company->refresh();
        $this->assertSame('b8c8d6e2-0000-0000-0000-000000000001', $company->zarelafact_fiscal_account_id);

        // 2. Certificate session endpoint
        $resCert = $this->actingAs($user)->postJson(route('company.ecf.certificate-session'));
        $resCert->assertOk()->assertJson(['uploadUrl' => 'https://api.zarelafact.test/uploads/up-feat-1']);

        // 3. Certification session endpoint
        $resCertSess = $this->actingAs($user)->postJson(route('company.ecf.certification-session'));
        $resCertSess->assertOk()->assertJson(['url' => 'https://app.zarelafact.test/embedded/certification?token=abc']);

        // 4. Production state endpoint
        $resProd = $this->actingAs($user)->getJson(route('company.ecf.production-state'));
        $resProd->assertOk()->assertJson(['state' => 'active']);
    }

    public function test_e31_credito_fiscal_emission(): void
    {
        [$user, $shift, $dispenser, $company] = $this->setupOperationalEnv();
        $company->update(['zarelafact_fiscal_account_id' => 'acc-feat-e31']);

        FiscalAuthorization::create([
            'company_id' => $company->id,
            'document_type' => 'E31',
            'series' => 'E31',
            'authorized_from' => 1,
            'authorized_to' => 100,
            'valid_until' => now()->addYear(),
            'active' => true,
        ]);

        Http::fake([
            'https://api.zarelafact.test/partner/v1/fiscal-accounts/acc-feat-e31/testecf/documents?validate=true' => Http::response(['valid' => true], 200),
            'https://api.zarelafact.test/partner/v1/fiscal-accounts/acc-feat-e31/testecf/documents' => Http::response([
                'result' => [
                    'documentId' => 'doc-e31-123',
                    'internalTrackId' => 'dgii-e31-track',
                    'printing' => [
                        'securityCode' => 'sec-e31',
                        'qrUrl' => 'https://ecf.dgii.gov.do/qr/e31',
                    ],
                ],
            ], 201),
            'https://api.zarelafact.test/partner/v1/fiscal-accounts/acc-feat-e31/testecf/documents/status/batch' => Http::response([
                'documents' => [['status' => 'accepted']],
            ], 200),
        ]);

        $response = $this->actingAs($user)->post(route('sales.store'), [
            'cash_shift_id' => $shift->id,
            'dispenser_id' => $dispenser->id,
            'operator_id' => $user->id,
            'quantity_mode' => 'gallons',
            'gallons' => 20,
            'payment_method' => 'cash',
            'amount_received' => 2000,
            'document_type' => 'E31',
            'customer_name' => 'Transportes Caribe, SRL',
            'customer_tax_id' => '130123456',
        ]);

        $response->assertRedirect();

        $ecfDocument = EcfDocument::firstOrFail();
        $this->assertSame('E31', $ecfDocument->document_type);
        $this->assertSame('accepted', $ecfDocument->status);
        $this->assertSame('doc-e31-123', $ecfDocument->request_id);
        $this->assertSame('sec-e31', $ecfDocument->security_code);
        $this->assertSame('https://ecf.dgii.gov.do/qr/e31', $ecfDocument->qr_url);

        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), '/documents') || str_contains($request->url(), '?validate=true')) {
                return false;
            }
            $data = $request->data();
            $ecf = $data['document']['ECF'] ?? null;
            if (! $ecf) {
                return false;
            }

            return ($ecf['Encabezado']['IdDoc']['TipoeCF'] ?? null) === 31
                && ($ecf['Encabezado']['Comprador']['RNCComprador'] ?? null) === '130123456'
                && ($ecf['Encabezado']['Comprador']['RazonSocialComprador'] ?? null) === 'Transportes Caribe, SRL';
        });
    }

    public function test_sale_void_generates_e34_credit_note_with_informacion_referencia(): void
    {
        [$user, $shift, $dispenser, $company] = $this->setupOperationalEnv();
        $company->update(['zarelafact_fiscal_account_id' => 'acc-feat-e34']);

        FiscalAuthorization::create([
            'company_id' => $company->id,
            'document_type' => 'E34',
            'series' => 'E34',
            'authorized_from' => 1,
            'authorized_to' => 100,
            'valid_until' => now()->addYear(),
            'active' => true,
        ]);

        Http::fake([
            'https://api.zarelafact.test/partner/v1/fiscal-accounts/acc-feat-e34/testecf/documents?validate=true' => Http::response(['valid' => true], 200),
            'https://api.zarelafact.test/partner/v1/fiscal-accounts/acc-feat-e34/testecf/documents' => Http::response([
                'result' => [
                    'documentId' => 'doc-resp-id',
                    'internalTrackId' => 'track-resp-id',
                    'printing' => [
                        'securityCode' => 'sec-code',
                        'qrUrl' => 'https://ecf.dgii.gov.do/qr/test',
                    ],
                ],
            ], 201),
            'https://api.zarelafact.test/partner/v1/fiscal-accounts/acc-feat-e34/testecf/documents/status/batch' => Http::response([
                'documents' => [['status' => 'accepted']],
            ], 200),
        ]);

        // 1. Emit original E32 sale
        $this->actingAs($user)->post(route('sales.store'), [
            'cash_shift_id' => $shift->id,
            'dispenser_id' => $dispenser->id,
            'operator_id' => $user->id,
            'quantity_mode' => 'gallons',
            'gallons' => 10,
            'payment_method' => 'cash',
            'amount_received' => 1000,
            'document_type' => 'E32',
            'customer_name' => 'Consumidor Final',
        ])->assertRedirect();

        $sale = Sale::firstOrFail();
        $origInvoice = $sale->invoice;

        // 2. Void sale with reason
        $salesService = app(SalesService::class);
        $voidedSale = $salesService->void($sale, $user, 'Error en lectura del dispensador');

        $this->assertSame('voided', $voidedSale->status);

        // Verify E34 credit note was created
        $creditNote = Invoice::where('document_type', 'E34')->firstOrFail();
        $this->assertSame($origInvoice->id, $creditNote->reference_invoice_id);
        $this->assertSame('1', $creditNote->modification_code);
        $this->assertSame('Error en lectura del dispensador', $creditNote->modification_reason);

        // Verify EcfDocument for E34 was created and sent
        $e34Doc = EcfDocument::where('invoice_id', $creditNote->id)->firstOrFail();
        $this->assertSame('E34', $e34Doc->document_type);
        $this->assertSame('accepted', $e34Doc->status);

        // Verify InformacionReferencia was sent to ZarelaFact
        Http::assertSent(function ($request) use ($origInvoice) {
            if (! str_contains($request->url(), '/documents') || str_contains($request->url(), '?validate=true')) {
                return false;
            }
            $ecf = $request->data()['document']['ECF'] ?? [];
            $idDoc = $ecf['Encabezado']['IdDoc'] ?? [];
            $ref = $ecf['InformacionReferencia'] ?? [];

            return ($idDoc['TipoeCF'] ?? null) === 34
                && ($ref['NCFModificado'] ?? null) === $origInvoice->ncf
                && ($ref['CodigoModificacion'] ?? null) === '1';
        });
    }

    private function setupOperationalEnv(): array
    {
        $company = Company::create(['legal_name' => 'GLP Operaciones, SRL', 'tax_id' => '1-33-81616-4']);
        $template = InvoiceTemplate::create([
            'company_id' => $company->id,
            'code' => 'thermal',
            'name' => 'Térmica 80 mm',
            'description' => 'Recibo autorizado para caja',
            'paper_size' => 'LASER_80MM',
            'show_qr' => true,
            'show_tax_breakdown' => true,
            'footer_text' => 'Gracias por su compra',
            'primary_color' => '#111827',
            'accent_color' => '#004EF5',
            'active' => true,
        ]);
        $company->update(['selected_invoice_template_id' => $template->id]);

        $station = Station::create([
            'company_id' => $company->id,
            'code' => 'TEST',
            'name' => 'Estación Test',
            'sale_price_per_gallon' => 100,
            'sale_tax_rate' => 0,
        ]);

        $tank = Tank::create([
            'station_id' => $station->id,
            'code' => 'TK-1',
            'name' => 'Tanque',
            'nominal_capacity_gallons' => 2000,
            'operational_capacity_gallons' => 1800,
            'minimum_reserve_gallons' => 100,
            'average_cost_per_gallon' => 60,
        ]);

        $dispenser = Dispenser::create([
            'station_id' => $station->id,
            'tank_id' => $tank->id,
            'code' => 'D-01',
            'status' => 'available',
        ]);

        $user = User::factory()->create([
            'company_id' => $company->id,
            'station_id' => $station->id,
            'role' => 'owner',
        ]);

        FiscalAuthorization::create([
            'company_id' => $company->id,
            'document_type' => 'E32',
            'series' => 'E32',
            'authorized_from' => 1,
            'authorized_to' => 100,
            'valid_until' => now()->addYear(),
            'active' => true,
        ]);

        InventoryMovement::create([
            'station_id' => $station->id,
            'tank_id' => $tank->id,
            'user_id' => $user->id,
            'type' => 'purchase_receipt',
            'quantity_gallons' => 1500,
            'unit_cost' => 60,
            'idempotency_key' => 'test-opening-stock',
        ]);

        $shift = CashShift::create([
            'station_id' => $station->id,
            'opened_by' => $user->id,
            'shift_number' => 'T-001',
            'opening_cash' => 500,
            'status' => 'open',
            'opened_at' => now(),
        ]);

        return [$user, $shift, $dispenser, $company, $station, $tank];
    }
}
