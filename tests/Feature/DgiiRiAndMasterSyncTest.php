<?php

namespace Tests\Feature;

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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DgiiRiAndMasterSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_e31_sale_show_and_pdf_render_dgii_ri_with_expiration_and_qr(): void
    {
        [$user, $station, $tank, $dispenser, $company] = $this->setupCompanyAndPos();

        FiscalAuthorization::create([
            'company_id' => $company->id,
            'document_type' => 'E31',
            'series' => 'E31',
            'authorized_from' => 4,
            'authorized_to' => 100,
            'valid_until' => '2027-12-31',
            'active' => true,
        ]);

        $this->actingAs($user)->post(route('cash.open'), [
            'opening_cash' => 500,
            'readings' => [$dispenser->id => 0],
        ])->assertRedirect();

        $shift = CashShift::firstOrFail();

        $this->actingAs($user)->post(route('sales.store'), [
            'cash_shift_id' => $shift->id,
            'dispenser_id' => $dispenser->id,
            'operator_id' => $user->id,
            'quantity_mode' => 'gallons',
            'gallons' => 10,
            'payment_method' => 'cash',
            'amount_received' => 1500,
            'document_type' => 'E31',
            'customer_name' => 'SUPERMERCADO RD SRL',
            'customer_tax_id' => '131880681',
        ])->assertRedirect();

        $sale = Sale::with('invoice')->firstOrFail();
        $invoice = $sale->invoice;
        $this->assertNotNull($invoice);
        $this->assertSame('E310000000004', $invoice->ncf);

        EcfDocument::create([
            'company_id' => $company->id,
            'invoice_id' => $invoice->id,
            'sale_id' => $sale->id,
            'environment' => 'eCF',
            'document_type' => 'E31',
            'encf' => $invoice->ncf,
            'status' => 'accepted',
            'security_code' => 'AB12CD',
            'signed_date' => '13-11-2026 14:25:00',
            'qr_url' => 'https://ecf.dgii.gov.do/ecf/consulta?RncEmisor=131090257&ENCF=E310000000004&CodigoSeguridad=AB12CD',
        ]);

        $response = $this->actingAs($user)->get(route('sales.show', $sale));
        $response->assertOk();
        $response->assertSee('Factura de Crédito Fiscal Electrónico');
        $response->assertSee('e-NCF: E310000000004');
        $response->assertSee('Fecha Vencimiento: 31-12-2027');
        $response->assertSee('PEGUERO GAS SRL');
        $response->assertSee('SUPERMERCADO RD SRL');
        $response->assertSee('AB12CD');
        $response->assertSee('Consulta oficial DGII');
        $response->assertSee(route('invoices.pdf', $invoice));

        $pdfResponse = $this->actingAs($user)->get(route('invoices.pdf', $invoice));
        $pdfResponse->assertOk();
        $pdfResponse->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_e32_sale_omits_fiscal_expiration_date_per_dgii_rules(): void
    {
        [$user, $station, $tank, $dispenser, $company] = $this->setupCompanyAndPos();

        FiscalAuthorization::create([
            'company_id' => $company->id,
            'document_type' => 'E32',
            'series' => 'E32',
            'authorized_from' => 1,
            'authorized_to' => 100,
            'valid_until' => '2027-12-31',
            'active' => true,
        ]);

        $this->actingAs($user)->post(route('cash.open'), [
            'opening_cash' => 500,
            'readings' => [$dispenser->id => 0],
        ])->assertRedirect();

        $shift = CashShift::firstOrFail();

        $this->actingAs($user)->post(route('sales.store'), [
            'cash_shift_id' => $shift->id,
            'dispenser_id' => $dispenser->id,
            'operator_id' => $user->id,
            'quantity_mode' => 'gallons',
            'gallons' => 5,
            'payment_method' => 'cash',
            'amount_received' => 1000,
            'document_type' => 'E32',
            'customer_name' => 'Consumidor final',
        ])->assertRedirect();

        $sale = Sale::with('invoice')->firstOrFail();
        $this->assertSame('E320000000001', $sale->invoice->ncf);

        $response = $this->actingAs($user)->get(route('sales.show', $sale));
        $response->assertOk();
        $response->assertSee('Factura de Consumo Electrónica');
        $response->assertSee('e-NCF: E320000000001');
        $response->assertDontSee('Fecha Vencimiento:');

        $printResponse = $this->actingAs($user)->get(route('invoices.print', $sale->invoice));
        $printResponse->assertOk();
        $printResponse->assertSee('e-NCF: E320000000001');
        $printResponse->assertDontSee('Fecha Vencimiento:');
    }

    public function test_master_company_environment_filter_loads_and_syncs_motor_documents(): void
    {
        config([
            'security.mfa.required' => false,
            'services.mseller.enabled' => true,
            'services.zarelafact.enabled' => false,
            'services.zarelafact.provider' => 'mseller',
        ]);

        $company = Company::create([
            'legal_name' => 'PEGUERO GAS SRL',
            'trade_name' => 'PEGUERO GAS',
            'tax_id' => '131090257',
            'ecf_engine_mode' => 'sellernet',
            'ecf_custom_base_url' => 'https://ecf.peguerogas.com',
            'mseller_enabled' => true,
            'mseller_environment' => 'TesteCF',
            'mseller_email' => 'starlin056@gmail.com',
            'mseller_password' => 'SecretPass#2026',
            'mseller_api_key_testecf' => 'glp_test_key',
            'mseller_api_key_certecf' => 'glp_cert_key',
            'mseller_api_key_ecf' => 'glp_prod_key',
            'ecf_certification_status' => 'production',
            'active' => true,
        ]);

        FiscalAuthorization::create([
            'company_id' => $company->id,
            'document_type' => 'E31',
            'series' => 'E31',
            'authorized_from' => 1,
            'authorized_to' => 100,
            'valid_until' => '2027-12-31',
            'active' => true,
        ]);

        $master = User::factory()->create([
            'company_id' => null,
            'name' => 'Master Admin',
            'email' => 'master-sync@example.com',
            'role' => 'master',
            'is_master' => true,
            'active' => true,
            'must_change_password' => false,
        ]);

        Http::fake([
            'https://ecf.peguerogas.com/*' => function ($request) {
                $url = $request->url();
                if (str_contains($url, 'customer/authentication')) {
                    return Http::response(['idToken' => 'fake_motor_token'], 200);
                }
                if (str_contains($url, '/documentos-ecf/resumen')) {
                    return Http::response([
                        'ok' => true,
                        'rnc' => '131090257',
                        'environment' => 'CerteCF',
                        'filterEnv' => 'CerteCF',
                        'certificateConfigured' => true,
                        'certificate' => [
                            'subject' => 'CN=STARLIN PEGUERO POLANCO',
                            'expiresAt' => '2028-10-30',
                            'environment' => 'CerteCF',
                        ],
                        'kpis' => [
                            'total' => 146,
                            'produccionCount' => 0,
                            'certificacionCount' => 146,
                            'pruebasCount' => 0,
                            'filteredTotal' => 146,
                            'acceptedCount' => 140,
                            'rejectedCount' => 6,
                            'pendingCount' => 0,
                            'totalAmount' => 450000.00,
                        ],
                        'items' => [
                            [
                                'internalTrackId' => 'TRK-CERT-001',
                                'environment' => 'CerteCF',
                                'rncEmisor' => '131090257',
                                'rncComprador' => '131880681',
                                'encf' => 'E310000000004',
                                'tipoEcf' => 31,
                                'montoTotal' => 1500.00,
                                'fechaEmision' => '13-11-2026',
                                'securityCode' => 'XYZ789',
                                'qrUrl' => 'https://ecf.dgii.gov.do/certecf/consulta?encf=E310000000004',
                                'signedDate' => '13-11-2026 12:00:00',
                                'dgiiTrackId' => 'DGII-TRACK-444',
                                'status' => 'Aceptado',
                                'hasSignedXml' => true,
                                'createdAt' => '2026-11-13T12:00:00Z',
                                'updatedAt' => '2026-11-13T12:00:05Z',
                            ],
                        ],
                    ], 200);
                }
                if (str_contains($url, '/documentos-ecf/xml')) {
                    return Http::response([
                        'encf' => 'E310000000004',
                        'environment' => 'CerteCF',
                        'signedXml' => '<ECF><Encabezado><IdDoc><eNCF>E310000000004</eNCF></IdDoc></Encabezado></ECF>',
                    ], 200);
                }

                return Http::response([
                    'ok' => true,
                    'certificateConfigured' => true,
                    'certificate' => [
                        'subject' => 'CN=STARLIN PEGUERO POLANCO',
                        'expiresAt' => '2028-10-30',
                        'environment' => 'CerteCF',
                    ],
                ], 200);
            },
        ]);

        // 1. Filtrar por CerteCF carga los 146 comprobantes del Motor en la UI Master sin tenerlos aún en MySQL
        $viewResponse = $this->actingAs($master)->get(route('master.companies.show', [
            'company' => $company,
            'tab' => 'mseller',
            'ecf_env' => 'CerteCF',
        ]));

        $viewResponse->assertOk();
        $viewResponse->assertSee('Checklist Pre-Producción DGII');
        $viewResponse->assertSee('146');
        $viewResponse->assertSee('E310000000004');
        $viewResponse->assertSee('XYZ789');

        // 2. Sincronizar comprobantes persiste el E310000000004 en base de datos Laravel + XML
        $syncResponse = $this->actingAs($master)->post(route('master.companies.mseller.sync-documents', $company), [
            'ecf_env' => 'CerteCF',
        ]);
        $syncResponse->assertRedirect(route('master.companies.show', ['company' => $company, 'tab' => 'mseller', 'ecf_env' => 'CerteCF']));

        $synced = EcfDocument::where('company_id', $company->id)->where('encf', 'E310000000004')->first();
        $this->assertNotNull($synced);
        $this->assertSame('CerteCF', $synced->environment);
        $this->assertSame('accepted', $synced->status);
        $this->assertSame('XYZ789', $synced->security_code);
        $this->assertStringContainsString('<eNCF>E310000000004</eNCF>', (string) $synced->signed_xml);

        // 3. Re-sincronizar no falla por guardia de inmutabilidad de security_code
        $this->actingAs($master)->post(route('master.companies.mseller.sync-documents', $company), [
            'ecf_env' => 'CerteCF',
        ])->assertRedirect();
        $this->assertSame(1, EcfDocument::where('company_id', $company->id)->where('encf', 'E310000000004')->count());
    }

    public function test_sale_sync_ecf_fetches_and_renders_multiple_dgii_rejection_messages(): void
    {
        config([
            'services.mseller.enabled' => true,
            'services.zarelafact.enabled' => false,
            'services.zarelafact.provider' => 'mseller',
        ]);

        [$user, $station, $tank, $dispenser, $company] = $this->setupCompanyAndPos();
        $company->update([
            'ecf_engine_mode' => 'sellernet',
            'ecf_custom_base_url' => 'https://ecf.peguerogas.com',
            'mseller_enabled' => true,
            'mseller_environment' => 'TesteCF',
            'mseller_email' => 'starlin056@gmail.com',
            'mseller_password' => 'SecretPass#2026',
            'mseller_api_key_testecf' => 'glp_test_key',
        ]);

        FiscalAuthorization::create([
            'company_id' => $company->id,
            'document_type' => 'E31',
            'series' => 'E31',
            'authorized_from' => 1,
            'authorized_to' => 100,
            'valid_until' => '2026-12-15',
            'active' => true,
        ]);

        $this->actingAs($user)->post(route('cash.open'), [
            'opening_cash' => 500,
            'readings' => [$dispenser->id => 0],
        ])->assertRedirect();

        $shift = CashShift::firstOrFail();

        $this->actingAs($user)->post(route('sales.store'), [
            'cash_shift_id' => $shift->id,
            'dispenser_id' => $dispenser->id,
            'operator_id' => $user->id,
            'quantity_mode' => 'amount',
            'sale_amount' => 100,
            'payment_method' => 'cash',
            'amount_received' => 100,
            'document_type' => 'E31',
            'customer_name' => 'VOCAUTO UH IMPORT & SERVICE SRL',
            'customer_tax_id' => '132653025',
        ])->assertRedirect();

        $sale = Sale::with('invoice.ecfDocument')->firstOrFail();
        EcfDocument::updateOrCreate(
            ['invoice_id' => $sale->invoice->id],
            [
                'company_id' => $company->id,
                'sale_id' => $sale->id,
                'environment' => 'TesteCF',
                'document_type' => 'E31',
                'encf' => $sale->invoice->ncf,
                'status' => 'received',
                'internal_track_id' => 'ba76a27d3703433c9c498a33cd8c8487',
            ]
        );

        Http::fake([
            'https://ecf.peguerogas.com/TesteCF/customer/authentication' => Http::response([
                'idToken' => 'token-sync-test',
                'expiresIn' => 7200,
            ], 200),
            'https://ecf.peguerogas.com/TesteCF/documentos-ecf*' => Http::response([
                'rnc' => '131090257',
                'ecf' => $sale->invoice->ncf,
                'status' => 'Rechazado',
                'dgiiTrackId' => '022e482d-a84e-4e50-8967-0fdb4468b053',
                'message' => '[1001] Secuencia eNCF duplicada o no autorizada en TesteCF',
                'messages' => [
                    ['codigo' => 1001, 'valor' => 'Secuencia eNCF duplicada o no autorizada en TesteCF'],
                    ['codigo' => 2004, 'valor' => 'Fecha de vencimiento invalida para el lote'],
                ],
            ], 200),
        ]);

        $this->actingAs($user)
            ->post(route('sales.sync-ecf', $sale))
            ->assertRedirect();

        $page = $this->actingAs($user)->get(route('sales.show', $sale));
        $page->assertOk();
        $page->assertSee('Motivo DGII:');
        $page->assertSee('[1001] Secuencia eNCF duplicada o no autorizada en TesteCF');
        $page->assertSee('[2004] Fecha de vencimiento invalida para el lote');
        $page->assertSee('022e482d-a84e-4e50-8967-0fdb4468b053');
    }

    public function test_master_update_mseller_syncs_environment_with_ecf_engine(): void
    {
        config([
            'services.mseller.enabled' => true,
            'services.zarelafact.enabled' => false,
            'services.zarelafact.provider' => 'mseller',
        ]);

        [, , , , $company] = $this->setupCompanyAndPos();
        $company->update([
            'ecf_engine_mode' => 'sellernet',
            'ecf_custom_base_url' => 'https://ecf.peguerogas.com',
            'mseller_enabled' => true,
            'mseller_environment' => 'TesteCF',
            'mseller_email' => 'starlin056@gmail.com',
            'mseller_password' => 'SecretPass#2026',
            'mseller_api_key_ecf' => 'glp_prod_key',
        ]);

        $master = User::factory()->create(['role' => 'master', 'is_master' => true, 'active' => true, 'must_change_password' => false]);

        Http::fake([
            'https://ecf.peguerogas.com/eCF/customer/authentication' => Http::response([
                'idToken' => 'token-env-sync',
                'expiresIn' => 7200,
            ], 200),
            'https://ecf.peguerogas.com/eCF/documentos-ecf/environment' => Http::response([
                'ok' => true,
                'rnc' => '131090257',
                'environment' => 'eCF',
                'message' => 'Entorno actualizado a eCF',
            ], 200),
        ]);

        $response = $this->actingAs($master)->put(route('master.companies.mseller.update', $company), [
            'ecf_engine_mode' => 'sellernet',
            'ecf_custom_base_url' => 'https://ecf.peguerogas.com',
            'mseller_environment' => 'eCF',
            'ecf_certification_status' => 'production',
            'mseller_enabled' => '1',
            'mseller_email' => 'starlin056@gmail.com',
        ]);

        $response->assertRedirect(route('master.companies.show', ['company' => $company, 'tab' => 'mseller']));
        $response->assertSessionHas('status', static fn (string $msg): bool => str_contains($msg, 'Motor e-CF actualizado a eCF.'));

        $company->refresh();
        $this->assertSame('eCF', $company->activeMsellerEnvironment());

        Http::assertSent(static function ($request): bool {
            return $request->url() === 'https://ecf.peguerogas.com/eCF/documentos-ecf/environment'
                && ($request['rnc'] ?? null) === '131090257'
                && ($request['environment'] ?? null) === 'eCF';
        });
    }

    private function setupCompanyAndPos(): array
    {
        $company = Company::create(['legal_name' => 'PEGUERO GAS SRL', 'trade_name' => 'PEGUERO GAS', 'tax_id' => '131090257', 'address' => 'Av. Principal #10', 'phone' => '809-555-0100']);
        $template = InvoiceTemplate::create([
            'company_id' => $company->id,
            'code' => 'thermal_80',
            'name' => 'Térmica 80 mm',
            'description' => 'Recibo láser 80 mm',
            'paper_size' => 'LASER_80MM',
            'show_qr' => true,
            'show_tax_breakdown' => true,
            'footer_text' => 'Gracias por su compra.',
            'primary_color' => '#111827',
            'accent_color' => '#004EF5',
            'active' => true,
        ]);
        $company->update(['selected_invoice_template_id' => $template->id]);
        $station = Station::create(['company_id' => $company->id, 'code' => 'EST-01', 'name' => 'Estación 1', 'sale_price_per_gallon' => 137.20, 'sale_tax_rate' => 18]);
        $tank = Tank::create(['station_id' => $station->id, 'code' => 'TK-1', 'name' => 'Tanque 1', 'nominal_capacity_gallons' => 2000, 'operational_capacity_gallons' => 1800, 'minimum_reserve_gallons' => 100, 'average_cost_per_gallon' => 90]);
        $dispenser = Dispenser::create(['station_id' => $station->id, 'tank_id' => $tank->id, 'code' => 'D-01', 'status' => 'available']);
        $user = User::factory()->create(['company_id' => $company->id, 'station_id' => $station->id, 'role' => 'owner', 'must_change_password' => false]);
        InventoryMovement::create(['station_id' => $station->id, 'tank_id' => $tank->id, 'user_id' => $user->id, 'type' => 'purchase_receipt', 'quantity_gallons' => 1500, 'unit_cost' => 90, 'idempotency_key' => 'ri-test-opening-'.uniqid()]);

        return [$user, $station, $tank, $dispenser, $company];
    }
}
