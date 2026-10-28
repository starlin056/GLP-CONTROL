<?php

namespace Tests\Feature;

use App\Jobs\SendEcfDocument;
use App\Jobs\SyncEcfDocument;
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
use App\Services\MSellerEcfService;
use App\Services\ZarelaFactEcfService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ZarelaFactWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.zarelafact.provider' => 'zarelafact',
            'services.zarelafact.enabled' => true,
            'services.zarelafact.environment' => 'testecf',
            'services.zarelafact.base_url' => 'https://api.zarelafact.test/partner/v1',
            'services.zarelafact.partner_key' => 'partner-key-test',
            'services.zarelafact.fiscal_account_id' => 'acc-testing-123',
            'services.zarelafact.validate_before_send' => true,
            'services.mseller.enabled' => false,
        ]);
    }

    public function test_sale_creates_ecf_document_and_syncs_with_zarelafact(): void
    {
        Http::fake([
            'https://api.zarelafact.test/partner/v1/fiscal-accounts/acc-testing-123/testecf/documents?validate=true' => Http::response([
                'valid' => true,
            ], 200),
            'https://api.zarelafact.test/partner/v1/fiscal-accounts/acc-testing-123/testecf/documents' => Http::response([
                'valid' => true,
                'documentId' => 'doc-zrl-999',
                'internalTrackId' => 'dgii-track-123',
                'securityCode' => 'sec-456',
                'qr_url' => 'https://ecf.dgii.gov.do/qr/123',
            ], 201),
            'https://api.zarelafact.test/partner/v1/fiscal-accounts/acc-testing-123/testecf/documents/status/batch' => Http::response([
                'documents' => [
                    ['status' => 'accepted', 'documentId' => 'doc-zrl-999'],
                ],
            ], 200),
        ]);

        [$user, $shift, $dispenser] = $this->setupShiftAndDispenser();

        $response = $this->actingAs($user)->post(route('sales.store'), [
            'cash_shift_id' => $shift->id,
            'dispenser_id' => $dispenser->id,
            'operator_id' => $user->id,
            'quantity_mode' => 'gallons',
            'gallons' => 10,
            'payment_method' => 'cash',
            'amount_received' => 1000,
            'document_type' => 'E32',
            'customer_name' => 'Consumidor Final',
        ]);

        $response->assertRedirect();

        $sale = Sale::firstOrFail();
        $ecfDocument = EcfDocument::firstOrFail();

        $this->assertSame($sale->id, $ecfDocument->sale_id);
        $this->assertSame('testecf', $ecfDocument->environment);
        $this->assertSame('E32', $ecfDocument->document_type);
        $this->assertSame('accepted', $ecfDocument->status);
        $this->assertSame('doc-zrl-999', $ecfDocument->request_id);
        $this->assertSame('dgii-track-123', $ecfDocument->internal_track_id);
        $this->assertSame('sec-456', $ecfDocument->security_code);
        $this->assertSame('https://ecf.dgii.gov.do/qr/123', $ecfDocument->qr_url);
        $this->assertNotNull($ecfDocument->accepted_at);

        // Verify sales receipt view displays ZarelaFact
        $receipt = $this->actingAs($user)->get(route('sales.show', $sale));
        $receipt->assertOk();
        $receipt->assertSeeText('e-CF (ZarelaFact): ACCEPTED');
        $receipt->assertSeeText('Seguimiento dgii-track-123');
    }

    public function test_company_index_displays_zarelafact_information(): void
    {
        [$user] = $this->setupShiftAndDispenser();

        $response = $this->actingAs($user)->get(route('company.index'));

        $response->assertOk();
        $response->assertSeeText('e-CF / ZarelaFact');
        $response->assertSeeText('Documentos e-CF con ZarelaFact');
        $response->assertSeeText('ZarelaFact');
        $response->assertSeeText('testecf');
        $response->assertSeeText('acc-testing-123');
    }

    public function test_sync_job_leaves_document_in_process_for_retry(): void
    {
        Http::fake([
            'https://api.zarelafact.test/partner/v1/fiscal-accounts/acc-testing-123/testecf/documents/status/batch' => Http::response([
                'documents' => [
                    ['status' => 'in_process', 'documentId' => 'doc-zrl-999'],
                ],
            ], 200),
        ]);

        [$user, $shift, $dispenser, $company, $station, $tank] = $this->setupShiftAndDispenser();

        $invoice = Invoice::create([
            'company_id' => $company->id,
            'station_id' => $station->id,
            'issued_by' => $user->id,
            'public_token' => 'token-test-123',
            'verification_signature' => 'sig-test-123',
            'customer_name' => 'Consumidor Final',
            'document_type' => 'E32',
            'ncf' => 'E320000000001',
            'sequence' => 1,
            'issued_at' => now(),
            'subtotal' => 1000,
            'tax' => 0,
            'total' => 1000,
            'currency' => 'DOP',
            'status' => 'issued',
        ]);

        $sale = Sale::create([
            'station_id' => $station->id,
            'tank_id' => $tank->id,
            'cash_shift_id' => $shift->id,
            'dispenser_id' => $dispenser->id,
            'operator_id' => $user->id,
            'cashier_id' => $user->id,
            'invoice_id' => $invoice->id,
            'sale_number' => 'V-TEST-001',
            'product_name' => 'GLP',
            'unit_price' => 100,
            'gallons' => 10,
            'subtotal' => 1000,
            'tax_rate' => 0,
            'tax' => 0,
            'total' => 1000,
            'payment_method' => 'cash',
            'amount_received' => 1000,
            'change_due' => 0,
            'status' => 'completed',
            'sold_at' => now(),
        ]);

        $ecfDocument = EcfDocument::create([
            'invoice_id' => $invoice->id,
            'sale_id' => $sale->id,
            'environment' => 'testecf',
            'document_type' => 'E32',
            'encf' => 'E320000000001',
            'status' => 'received',
            'request_id' => 'doc-zrl-999',
        ]);

        $syncJob = new SyncEcfDocument($ecfDocument->id);
        $syncJob->handle(app(MSellerEcfService::class), app(ZarelaFactEcfService::class));

        $ecfDocument->refresh();
        // Status should remain received (not prematurely marked rejected or accepted)
        $this->assertSame('received', $ecfDocument->status);
    }

    private function setupShiftAndDispenser(): array
    {
        $company = Company::create(['legal_name' => 'GLP Test, SRL', 'tax_id' => '1-01-12345-6']);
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
