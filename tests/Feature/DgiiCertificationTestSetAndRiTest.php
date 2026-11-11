<?php

namespace Tests\Feature;

use App\Models\CommercialPlan;
use App\Models\Company;
use App\Models\EcfDocument;
use App\Models\License;
use App\Models\LicenseAssignment;
use App\Models\User;
use App\Services\InvoiceService;
use App\Services\MSellerEcfService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DgiiCertificationTestSetAndRiTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;
    private User $masterUser;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.zarelafact.enabled' => false,
            'services.zarelafact.provider' => 'mseller',
            'services.mseller.enabled' => true,
            'services.mseller.base_url' => 'https://ecf.api.mseller.app',
            'security.mfa.required' => false,
        ]);

        $plan = CommercialPlan::create([
            'code' => 'plan-cert-' . uniqid(),
            'name' => 'Plan Certificación DGII',
            'price' => 1300.00,
            'currency' => 'DOP',
            'billing_period_days' => 30,
            'max_users' => 5,
            'max_stations' => 2,
            'max_fiscal_invoices' => 500,
            'hard_max_fiscal_invoices' => 1000,
            'extra_fiscal_invoice_price' => 2.50,
            'allow_overage' => true,
            'sort_order' => 1,
            'active' => true,
        ]);

        $this->company = Company::create([
            'legal_name' => 'PEGUERO GAS SRL',
            'trade_name' => 'PEGUERO GAS',
            'tax_id' => '131090257',
            'address' => 'KM 1 carretera Valle Sabana de la Mar',
            'phone' => '809-555-0101',
            'mseller_email' => 'peguero@example.com',
            'mseller_password' => 'SecretPass#2026',
            'mseller_environment' => 'CerteCF',
            'mseller_enabled' => true,
            'mseller_api_key_certecf' => 'test_key_certecf',
            'active' => true,
        ]);

        $license = License::create([
            'company_id' => $this->company->id,
            'commercial_plan_id' => $plan->id,
            'name' => 'Licencia Activa Certificación',
            'status' => 'active',
            'max_users' => 5,
            'max_stations' => 2,
            'max_fiscal_invoices' => 500,
            'hard_max_fiscal_invoices' => 1000,
            'extra_fiscal_invoice_price' => 2.50,
            'allow_overage' => true,
            'starts_at' => now()->subDays(5),
            'ends_at' => now()->addDays(25),
            'fiscal_cycle_starts_at' => now()->subDays(5),
        ]);

        $this->masterUser = User::factory()->create([
            'company_id' => null,
            'name' => 'Master Admin',
            'email' => 'master@example.com',
            'role' => 'master',
            'is_master' => true,
            'active' => true,
            'must_change_password' => false,
        ]);
    }

    public function test_run_cert_test_set_generates_e32_standard_and_e32_greater_than_250k_and_references(): void
    {
        Http::fake([
            '*customer/authentication' => Http::response(['idToken' => 'fake_token'], 200),
            '*documentos-ecf*' => Http::response([
                'status' => 'Firmado OK (Prueba)',
                'securityCode' => 'abc123',
                'signedDate' => '11-11-2026 15:30:00',
                'qr_url' => 'https://ecf.dgii.gov.do/certecf/consulta?rnc=131090257&encf=E320000000002',
            ], 200),
        ]);

        $response = $this->actingAs($this->masterUser)
            ->post(route('master.companies.mseller.cert-set', $this->company), [
                'environment' => 'CerteCF',
                'document_type' => 'all',
                'mode' => 'validate',
                'redirect_to' => 'engine',
            ]);

        $response->assertRedirect(route('master.ecf-engine.index', ['company_id' => $this->company->id]));

        // Total 11 comprobantes registrados
        $docs = EcfDocument::where('company_id', $this->company->id)->get();
        $this->assertCount(11, $docs);

        // Validar E32 estándar
        $e32Std = $docs->firstWhere('encf', 'E320000000001');
        $this->assertNotNull($e32Std);
        $payloadStd = $e32Std->document_payload;
        $this->assertEquals(1500.00, $payloadStd['ECF']['Encabezado']['Totales']['MontoTotal']);
        $this->assertSame('PEGUERO GAS SRL', $payloadStd['ECF']['Encabezado']['Emisor']['RazonSocialEmisor']);

        // Validar E32 > 250K
        $e32Big = $docs->firstWhere('encf', 'E320000000002');
        $this->assertNotNull($e32Big);
        $payloadBig = $e32Big->document_payload;
        $this->assertEquals(255000.00, $payloadBig['ECF']['Encabezado']['Totales']['MontoTotal']);
        $this->assertSame('131000001', $payloadBig['ECF']['Encabezado']['Comprador']['RNCComprador']);
        $this->assertSame('CLIENTE CONSUMO MAYOR SRL', $payloadBig['ECF']['Encabezado']['Comprador']['RazonSocialComprador']);

        // Validar E33 con referencia a E31
        $e33 = $docs->firstWhere('encf', 'E330000000001');
        $this->assertNotNull($e33);
        $this->assertSame('E310000000001', $e33->document_payload['ECF']['InformacionReferencia']['NCFModificado']);

        // Validar E34 con referencia a E31
        $e34 = $docs->firstWhere('encf', 'E340000000001');
        $this->assertNotNull($e34);
        $this->assertSame('E310000000001', $e34->document_payload['ECF']['InformacionReferencia']['NCFModificado']);

        // Validar E43 Gastos Menores
        $e43 = $docs->firstWhere('encf', 'E430000000001');
        $this->assertNotNull($e43);
        $this->assertArrayNotHasKey('Comprador', $e43->document_payload['ECF']['Encabezado']);
    }

    public function test_print_and_pdf_endpoints_for_test_ecf_documents(): void
    {
        $doc = EcfDocument::create([
            'company_id' => $this->company->id,
            'invoice_id' => null,
            'environment' => 'CerteCF',
            'document_type' => 'E32',
            'encf' => 'E320000000002',
            'status' => 'accepted',
            'security_code' => '99zzAA',
            'signed_date' => '11-11-2026 14:10:05',
            'qr_url' => 'https://ecf.dgii.gov.do/test',
            'document_payload' => [
                'ECF' => [
                    'Encabezado' => [
                        'Emisor' => ['RazonSocialEmisor' => 'PEGUERO GAS SRL', 'RNCEmisor' => '131090257'],
                        'Comprador' => ['RazonSocialComprador' => 'CLIENTE CONSUMO MAYOR SRL', 'RNCComprador' => '131000001'],
                        'Totales' => ['MontoTotal' => '255000.00', 'MontoExento' => '255000.00'],
                    ],
                    'DetallesItems' => [
                        'Item' => [
                            ['NombreItem' => 'GLP Despacho Mayor', 'CantidadItem' => 1886.0947, 'PrecioUnitarioItem' => 135.20, 'MontoItem' => 255000.00],
                        ],
                    ],
                ],
            ],
        ]);

        // 1. Vista web de impresión (print)
        $printResponse = $this->actingAs($this->masterUser)
            ->get(route('master.companies.ecf.print', ['company' => $this->company, 'ecfDocument' => $doc]));

        $printResponse->assertOk();
        $printResponse->assertSee('PEGUERO GAS SRL');
        $printResponse->assertSee('CLIENTE CONSUMO MAYOR SRL');
        $printResponse->assertSee('99zzAA');
        $printResponse->assertSee('Código de Seguridad:');
        $printResponse->assertSee('Fecha Firma Digital:');

        // 2. Descarga PDF directa (pdf)
        $pdfResponse = $this->actingAs($this->masterUser)
            ->get(route('master.companies.ecf.pdf', ['company' => $this->company, 'ecfDocument' => $doc]));

        $pdfResponse->assertOk();
        $pdfResponse->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_download_certification_zip_bundles_all_ris(): void
    {
        EcfDocument::create([
            'company_id' => $this->company->id,
            'environment' => 'CerteCF',
            'document_type' => 'E31',
            'encf' => 'E310000000001',
            'status' => 'accepted',
            'security_code' => 'sec001',
            'signed_date' => '11-11-2026 14:10:05',
            'document_payload' => ['ECF' => ['Encabezado' => ['Totales' => ['MontoTotal' => 1500.00]]]],
        ]);

        $zipResponse = $this->actingAs($this->masterUser)
            ->get(route('master.companies.ecf.ri-zip', ['company' => $this->company]));

        $zipResponse->assertOk();
        $zipResponse->assertHeader('content-type', 'application/zip');
    }
}
