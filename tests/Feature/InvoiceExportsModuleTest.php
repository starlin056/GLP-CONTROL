<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\CashShift;
use App\Models\Company;
use App\Models\Dispenser;
use App\Models\EcfDocument;
use App\Models\Invoice;
use App\Models\InvoiceTemplate;
use App\Models\Sale;
use App\Models\Station;
use App\Models\Tank;
use App\Models\User;
use App\Notifications\InvoiceExportMailNotification;
use App\Services\InvoiceExportService;
use Database\Seeders\AccessControlSeeder;
use DOMDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;
use ZipArchive;

class InvoiceExportsModuleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlSeeder::class);
        config()->set('security.mfa.required', false);
    }

    public function test_index_filters_sold_invoices_by_date_range_type_status_payment_search_and_csp(): void
    {
        Storage::fake('local');
        [$owner, $station, $tank, $dispenser, $company] = $this->setupTenant('Estacion Norte SRL', '131090257');
        [, $otherStation, , , $otherCompany] = $this->setupTenant('Otra Empresa SRL', '131999999');

        $invOct = $this->createSoldInvoice($company, $station, $tank, $dispenser, $owner, [
            'document_type' => 'E32',
            'ncf' => 'E320000000001',
            'issued_at' => '2026-10-25 10:00:00',
            'customer_name' => 'Cliente Octubre',
            'subtotal' => 500,
            'tax' => 0,
            'total' => 500,
            'payment_method' => 'cash',
        ]);
        $invNov1 = $this->createSoldInvoice($company, $station, $tank, $dispenser, $owner, [
            'document_type' => 'E31',
            'ncf' => 'E310000000011',
            'issued_at' => '2026-11-01 08:30:00',
            'customer_name' => 'Industrias Caribe SRL',
            'customer_tax_id' => '131880681',
            'subtotal' => 2000,
            'tax' => 360,
            'total' => 2360,
            'payment_method' => 'transfer',
            'payment_reference' => 'TRF-8811',
            'gallons' => 15.5,
        ]);
        $invNov2 = $this->createSoldInvoice($company, $station, $tank, $dispenser, $owner, [
            'document_type' => 'E32',
            'ncf' => 'E320000000012',
            'issued_at' => '2026-11-30 22:15:00',
            'customer_name' => 'Consumidor final',
            'subtotal' => 1000,
            'tax' => 0,
            'total' => 1000,
            'status' => 'voided',
            'payment_method' => 'cash',
            'gallons' => 7.25,
        ]);
        $invNovAdminNote = Invoice::create([
            'company_id' => $company->id,
            'station_id' => $station->id,
            'issued_by' => $owner->id,
            'public_token' => (string) Str::uuid(),
            'verification_signature' => hash('sha256', 'note-e34'),
            'document_type' => 'E34',
            'ncf' => 'E340000000099',
            'issued_at' => '2026-11-15 12:00:00',
            'customer_name' => 'Industrias Caribe SRL',
            'subtotal' => 200,
            'tax' => 36,
            'total' => 236,
            'currency' => 'DOP',
            'status' => 'issued',
        ]);
        $invOtherCompany = Invoice::create([
            'company_id' => $otherCompany->id,
            'station_id' => $otherStation->id,
            'public_token' => (string) Str::uuid(),
            'verification_signature' => hash('sha256', 'other-co'),
            'document_type' => 'E31',
            'ncf' => 'E310000009999',
            'issued_at' => '2026-11-12 10:00:00',
            'customer_name' => 'Cliente Ajeno',
            'subtotal' => 9000,
            'tax' => 0,
            'total' => 9000,
            'currency' => 'DOP',
            'status' => 'issued',
        ]);

        // 1. Rango 01/11/2026 al 30/11/2026 con alcance default (facturas vendidas)
        $response = $this->actingAs($owner)->get(route('invoice-exports.index', [
            'date_from' => '2026-11-01',
            'date_to' => '2026-11-30',
        ]));
        $response->assertOk()
            ->assertSee($invNov1->ncf)
            ->assertSee($invNov2->ncf)
            ->assertDontSee($invOct->ncf)
            ->assertDontSee($invNovAdminNote->ncf)
            ->assertDontSee($invOtherCompany->ncf)
            ->assertSee('data-invoice-export-form', false);

        // Verificar CSP estricta (sin scripts inline sin nonce ni manejadores onclick/onchange)
        $html = $response->getContent();
        $this->assertDoesNotMatchRegularExpression('/\son(click|change|submit)\s*=/i', $html);
        $cspHeader = (string) $response->headers->get('Content-Security-Policy', '');
        if ($cspHeader !== '' && preg_match("/'nonce-([^']+)'/", $cspHeader, $match)) {
            preg_match_all('/<script\b([^>]*)>/i', $html, $scripts);
            foreach ($scripts[1] as $attrs) {
                if (! preg_match('/\bsrc=/i', $attrs)) {
                    $this->assertStringContainsString('nonce="'.$match[1].'"', $attrs);
                }
            }
        }

        // 2. Alcance "all" incluye nota de crédito E34
        $this->actingAs($owner)->get(route('invoice-exports.index', [
            'date_from' => '2026-11-01',
            'date_to' => '2026-11-30',
            'scope' => 'all',
        ]))->assertOk()->assertSee($invNovAdminNote->ncf);

        // 3. Filtro por método de pago + tipo + estado
        $this->actingAs($owner)->get(route('invoice-exports.index', [
            'date_from' => '2026-11-01',
            'date_to' => '2026-11-30',
            'document_type' => 'E31',
            'status' => 'issued',
            'payment_method' => 'transfer',
            'search' => 'Caribe',
        ]))->assertOk()
            ->assertSee($invNov1->ncf)
            ->assertDontSee($invNov2->ncf);
    }

    public function test_zip_export_with_progressive_prepare_includes_pdfs_excel_and_csvs_and_signed_download(): void
    {
        Storage::fake('local');
        [$owner, $station, $tank, $dispenser, $company] = $this->setupTenant('Estacion ZIP SRL', '131090257');

        $inv1 = $this->createSoldInvoice($company, $station, $tank, $dispenser, $owner, [
            'document_type' => 'E31',
            'ncf' => 'E310000000101',
            'issued_at' => '2026-11-03 09:00:00',
            'customer_name' => 'Transportes Este SRL',
            'customer_tax_id' => '131880681',
            'subtotal' => 1500,
            'tax' => 270,
            'total' => 1770,
            'payment_method' => 'card',
            'gallons' => 12.5,
        ]);
        $inv2 = $this->createSoldInvoice($company, $station, $tank, $dispenser, $owner, [
            'document_type' => 'E32',
            'ncf' => 'E320000000102',
            'issued_at' => '2026-11-18 16:45:00',
            'customer_name' => 'Consumidor final',
            'subtotal' => 800,
            'tax' => 0,
            'total' => 800,
            'status' => 'voided',
            'payment_method' => 'cash',
            'gallons' => 6.0,
        ]);
        $this->createSoldInvoice($company, $station, $tank, $dispenser, $owner, [
            'document_type' => 'E32',
            'ncf' => 'E320000000199',
            'issued_at' => '2026-12-01 08:00:00',
            'customer_name' => 'Cliente Diciembre',
            'subtotal' => 500,
            'tax' => 0,
            'total' => 500,
        ]);

        // 1. Preparación progresiva en lotes (lote 1 de 1)
        $batch1 = $this->actingAs($owner)->postJson(route('invoice-exports.prepare'), [
            'date_from' => '2026-11-01',
            'date_to' => '2026-11-30',
            'after_id' => 0,
            'render_limit' => 1,
        ])->assertOk();

        $batch1->assertJsonPath('ok', true)
            ->assertJsonPath('total', 2)
            ->assertJsonPath('completed', 1)
            ->assertJsonPath('remaining', 1)
            ->assertJsonPath('rendered_now', 1)
            ->assertJsonPath('done', false);

        // Lote 2 completa los PDFs
        $batch2 = $this->actingAs($owner)->postJson(route('invoice-exports.prepare'), [
            'date_from' => '2026-11-01',
            'date_to' => '2026-11-30',
            'after_id' => $batch1->json('last_id'),
            'render_limit' => 1,
        ])->assertOk();

        $batch2->assertJsonPath('completed', 2)
            ->assertJsonPath('remaining', 0)
            ->assertJsonPath('done', true);

        // Repetición usa 100% caché de disco (0 re-renderizados)
        $this->actingAs($owner)->postJson(route('invoice-exports.prepare'), [
            'date_from' => '2026-11-01',
            'date_to' => '2026-11-30',
            'after_id' => 0,
            'render_limit' => 5,
        ])->assertOk()
            ->assertJsonPath('rendered_now', 0)
            ->assertJsonPath('cache_hits', 2);

        // 2. Generar ZIP vía JSON y descargar con enlace firmado
        $zipResp = $this->actingAs($owner)->postJson(route('invoice-exports.zip'), [
            'date_from' => '2026-11-01',
            'date_to' => '2026-11-30',
        ])->assertOk();

        $zipResp->assertJsonPath('ok', true)
            ->assertJsonPath('total_invoices', 2)
            ->assertJsonPath('valid_invoices', 1)
            ->assertJsonPath('voided_invoices', 1);

        $signedUrl = (string) $zipResp->json('download_url');
        $download = $this->actingAs($owner)->get($signedUrl);
        $download->assertOk()->assertHeader('Content-Type', 'application/zip');

        $zipPath = $download->baseResponse->getFile()->getPathname();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($zipPath) === true);

        $entries = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entries[] = $zip->getNameIndex($i);
        }

        $this->assertContains('2026-11_Noviembre/E31_Credito_Fiscal_Electronico/RI_131090257_E310000000101_2026-11-03.pdf', $entries);
        $this->assertContains('2026-11_Noviembre/E32_Consumo_Electronico/RI_131090257_E320000000102_2026-11-18_ANULADA.pdf', $entries);
        $this->assertContains('2026-11_Noviembre/INDICE_2026-11.csv', $entries);
        $this->assertContains('RESUMEN_CONTABLE_GENERAL.csv', $entries);
        $this->assertContains('Facturas_Vendidas_131090257_2026-11-01_al_2026-11-30.xlsx', $entries);

        // Verificar que diciembre NO está incluido
        foreach ($entries as $entry) {
            $this->assertStringNotContainsString('E320000000199', $entry);
        }
        $zip->close();

        // 3. Descarga síncrona directa sin JSON también funciona
        $syncZip = $this->actingAs($owner)->post(route('invoice-exports.zip'), [
            'date_from' => '2026-11-01',
            'date_to' => '2026-11-30',
        ]);
        $syncZip->assertOk()->assertHeader('Content-Type', 'application/zip');

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'invoice_export_zip',
            'company_id' => $company->id,
        ]);
    }

    public function test_consolidated_pdf_export_generates_valid_pdf_respects_manual_selection_and_max_limit(): void
    {
        Storage::fake('local');
        [$owner, $station, $tank, $dispenser, $company] = $this->setupTenant('Estacion PDF SRL', '131090257');

        $inv1 = $this->createSoldInvoice($company, $station, $tank, $dispenser, $owner, [
            'document_type' => 'E31',
            'ncf' => 'E310000000301',
            'issued_at' => '2026-11-05 10:15:00',
            'customer_name' => 'Constructora Alpha SRL',
            'customer_tax_id' => '131880681',
            'subtotal' => 2500,
            'tax' => 450,
            'total' => 2950,
            'payment_method' => 'cheque',
            'payment_reference' => 'CHQ-9001',
            'gallons' => 20.0,
        ]);
        $inv2 = $this->createSoldInvoice($company, $station, $tank, $dispenser, $owner, [
            'document_type' => 'E32',
            'ncf' => 'E320000000302',
            'issued_at' => '2026-11-22 14:20:00',
            'customer_name' => 'Consumidor final',
            'subtotal' => 1200,
            'tax' => 0,
            'total' => 1200,
            'status' => 'voided',
            'payment_method' => 'cash',
            'gallons' => 9.5,
        ]);

        // 1. PDF consolidado del rango completo con portada contable
        $pdfResp = $this->actingAs($owner)->postJson(route('invoice-exports.pdf'), [
            'date_from' => '2026-11-01',
            'date_to' => '2026-11-30',
            'include_summary_cover' => true,
        ])->assertOk();

        $pdfResp->assertJsonPath('ok', true)
            ->assertJsonPath('total_invoices', 2)
            ->assertJsonPath('valid_invoices', 1)
            ->assertJsonPath('voided_invoices', 1);

        $signedUrl = (string) $pdfResp->json('download_url');
        $download = $this->actingAs($owner)->get($signedUrl);
        $download->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $pdfBytes = file_get_contents($download->baseResponse->getFile()->getPathname());
        $this->assertNotFalse($pdfBytes);
        $this->assertStringStartsWith('%PDF-', $pdfBytes);
        $this->assertGreaterThan(2000, strlen($pdfBytes));

        // 2. Selección manual por invoice_ids sin portada
        $selectedResp = $this->actingAs($owner)->postJson(route('invoice-exports.pdf'), [
            'date_from' => '2026-11-01',
            'date_to' => '2026-11-30',
            'invoice_ids' => [$inv1->id],
            'include_summary_cover' => false,
        ])->assertOk();

        $selectedResp->assertJsonPath('ok', true)
            ->assertJsonPath('total_invoices', 1)
            ->assertJsonPath('valid_invoices', 1)
            ->assertJsonPath('voided_invoices', 0);

        // 3. Descarga síncrona directa
        $syncPdf = $this->actingAs($owner)->post(route('invoice-exports.pdf'), [
            'date_from' => '2026-11-01',
            'date_to' => '2026-11-30',
            'invoice_ids' => [$inv2->id],
        ]);
        $syncPdf->assertOk()->assertHeader('Content-Type', 'application/pdf');

        // 4. Si se supera el límite configurado (mínimo interno 10), se rechaza con 422 claro
        config()->set('app.invoice_export_pdf_max', 10);
        for ($i = 1; $i <= 10; $i++) {
            $this->createSoldInvoice($company, $station, $tank, $dispenser, $owner, [
                'document_type' => 'E32',
                'ncf' => 'E3200000004'.str_pad((string) $i, 2, '0', STR_PAD_LEFT),
                'issued_at' => '2026-11-10 10:00:00',
                'subtotal' => 100,
                'tax' => 0,
                'total' => 100,
            ]);
        }
        $this->actingAs($owner)->postJson(route('invoice-exports.pdf'), [
            'date_from' => '2026-11-01',
            'date_to' => '2026-11-30',
        ])->assertStatus(422)->assertJsonPath('ok', false);

        $this->assertTrue(AuditLog::where('action', 'invoice_export_pdf')->where('company_id', $company->id)->exists());
    }

    public function test_excel_xlsx_export_generates_valid_three_sheet_ooxml_workbook_with_totals_and_formula_safety(): void
    {
        Storage::fake('local');
        [$owner, $station, $tank, $dispenser, $company] = $this->setupTenant('Estacion Excel & Gas SRL', '131090257');

        $this->createSoldInvoice($company, $station, $tank, $dispenser, $owner, [
            'document_type' => 'E31',
            'ncf' => 'E310000000501',
            'issued_at' => '2026-11-08 11:30:00',
            'customer_name' => '=SUM(A1:A5) & Cliente Especial Ñ',
            'customer_tax_id' => '131880681',
            'subtotal' => 3000,
            'tax' => 540,
            'total' => 3540,
            'payment_method' => 'bonogas',
            'gallons' => 25.0,
        ]);
        $this->createSoldInvoice($company, $station, $tank, $dispenser, $owner, [
            'document_type' => 'E32',
            'ncf' => 'E320000000502',
            'issued_at' => '2026-11-19 15:00:00',
            'customer_name' => 'Venta Anulada Prueba',
            'subtotal' => 9999,
            'tax' => 0,
            'total' => 9999,
            'status' => 'voided',
            'payment_method' => 'cash',
            'gallons' => 50.0,
        ]);

        $excelResp = $this->actingAs($owner)->postJson(route('invoice-exports.excel'), [
            'date_from' => '2026-11-01',
            'date_to' => '2026-11-30',
        ])->assertOk();

        $excelResp->assertJsonPath('ok', true)
            ->assertJsonPath('total_invoices', 2)
            ->assertJsonPath('valid_invoices', 1)
            ->assertJsonPath('voided_invoices', 1)
            ->assertJsonPath('total_amount', 3540);

        $signedUrl = (string) $excelResp->json('download_url');
        $download = $this->actingAs($owner)->get($signedUrl);
        $download->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $xlsxPath = $download->baseResponse->getFile()->getPathname();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($xlsxPath) === true);

        $expectedParts = [
            '[Content_Types].xml',
            '_rels/.rels',
            'xl/workbook.xml',
            'xl/_rels/workbook.xml.rels',
            'xl/styles.xml',
            'xl/worksheets/sheet1.xml',
            'xl/worksheets/sheet2.xml',
            'xl/worksheets/sheet3.xml',
        ];

        // Validar que cada XML interno es 100% bien formado
        foreach ($expectedParts as $part) {
            $xml = $zip->getFromName($part);
            $this->assertIsString($xml, "Falta la parte OOXML {$part}");
            $dom = new DOMDocument;
            $this->assertTrue($dom->loadXML($xml), "XML inválido en {$part}");
        }

        $workbookXml = (string) $zip->getFromName('xl/workbook.xml');
        $this->assertStringContainsString('name="Facturas"', $workbookXml);
        $this->assertStringContainsString('name="Resumen"', $workbookXml);
        $this->assertStringContainsString('name="Detalle_Items"', $workbookXml);

        // Validar orden ECMA-376: autoFilter ANTES de mergeCells
        $sheet1Xml = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $autoFilterPos = strpos($sheet1Xml, '<autoFilter ');
        $mergeCellsPos = strpos($sheet1Xml, '<mergeCells ');
        $this->assertNotFalse($autoFilterPos);
        $this->assertNotFalse($mergeCellsPos);
        $this->assertLessThan($mergeCellsPos, $autoFilterPos, 'ECMA-376 exige <autoFilter> antes de <mergeCells>.');

        // Validar datos, sanitización de fórmulas y totales netos (3540, excluyendo 9999 anulada)
        $this->assertStringContainsString('E310000000501', $sheet1Xml);
        $this->assertStringContainsString('E320000000502', $sheet1Xml);
        $this->assertStringContainsString("'=SUM(A1:A5) &amp; Cliente Especial Ñ", $sheet1Xml);
        $this->assertStringContainsString('<v>3540</v>', $sheet1Xml);
        $this->assertStringContainsString('ANULADA', $sheet1Xml);

        $sheet2Xml = (string) $zip->getFromName('xl/worksheets/sheet2.xml');
        $this->assertStringContainsString('RESUMEN CONTABLE DE FACTURAS', $sheet2Xml);
        $this->assertStringContainsString('BONOGAS', $sheet2Xml);

        $sheet3Xml = (string) $zip->getFromName('xl/worksheets/sheet3.xml');
        $this->assertStringContainsString('GLP Propano', $sheet3Xml);

        $zip->close();

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'invoice_export_excel',
            'company_id' => $company->id,
        ]);
    }

    public function test_authorization_multi_tenant_isolation_and_validation_boundaries(): void
    {
        Storage::fake('local');
        [$ownerA, $stationA, $tankA, $dispenserA, $companyA] = $this->setupTenant('Empresa A SRL', '131000001');
        [$ownerB, $stationB, $tankB, $dispenserB, $companyB] = $this->setupTenant('Empresa B SRL', '131000002');

        $accountantA = User::factory()->create([
            'company_id' => $companyA->id,
            'station_id' => $stationA->id,
            'role' => 'accountant',
            'active' => true,
            'must_change_password' => false,
        ]);
        $cashierA = User::factory()->create([
            'company_id' => $companyA->id,
            'station_id' => $stationA->id,
            'role' => 'cashier',
            'active' => true,
            'must_change_password' => false,
        ]);

        $invA = $this->createSoldInvoice($companyA, $stationA, $tankA, $dispenserA, $ownerA, [
            'document_type' => 'E32',
            'ncf' => 'E320000000701',
            'issued_at' => '2026-11-10 10:00:00',
            'subtotal' => 400,
            'tax' => 0,
            'total' => 400,
        ]);
        $invB = $this->createSoldInvoice($companyB, $stationB, $tankB, $dispenserB, $ownerB, [
            'document_type' => 'E32',
            'ncf' => 'E320000000801',
            'issued_at' => '2026-11-10 10:00:00',
            'subtotal' => 700,
            'tax' => 0,
            'total' => 700,
        ]);

        // Contador (tiene reports.view) SÍ puede acceder y exportar
        $this->actingAs($accountantA)->get(route('invoice-exports.index', [
            'date_from' => '2026-11-01',
            'date_to' => '2026-11-30',
        ]))->assertOk()->assertSee($invA->ncf);

        $excelByAccountant = $this->actingAs($accountantA)->postJson(route('invoice-exports.excel'), [
            'date_from' => '2026-11-01',
            'date_to' => '2026-11-30',
        ])->assertOk();

        // Cajero NO puede acceder ni exportar
        $this->actingAs($cashierA)->get(route('invoice-exports.index'))->assertForbidden();
        $this->actingAs($cashierA)->postJson(route('invoice-exports.prepare'), ['date_from' => '2026-11-01', 'date_to' => '2026-11-30'])->assertForbidden();
        $this->actingAs($cashierA)->postJson(route('invoice-exports.zip'), ['date_from' => '2026-11-01', 'date_to' => '2026-11-30'])->assertForbidden();
        $this->actingAs($cashierA)->postJson(route('invoice-exports.pdf'), ['date_from' => '2026-11-01', 'date_to' => '2026-11-30'])->assertForbidden();
        $this->actingAs($cashierA)->postJson(route('invoice-exports.excel'), ['date_from' => '2026-11-01', 'date_to' => '2026-11-30'])->assertForbidden();

        // Aislamiento multi-tenant: Empresa A no puede exportar invoice_ids de Empresa B
        $this->actingAs($ownerA)->postJson(route('invoice-exports.excel'), [
            'date_from' => '2026-11-01',
            'date_to' => '2026-11-30',
            'invoice_ids' => [$invB->id],
        ])->assertStatus(422);

        // Empresa B no puede descargar archivo firmado de Empresa A ni sin firma
        $signedUrlA = (string) $excelByAccountant->json('download_url');
        $this->actingAs($ownerB)->get($signedUrlA)->assertForbidden();
        $this->actingAs($ownerA)->get(strtok($signedUrlA, '?'))->assertForbidden();

        // Rango de fechas invertido -> 422
        $this->actingAs($ownerA)->postJson(route('invoice-exports.excel'), [
            'date_from' => '2026-11-30',
            'date_to' => '2026-11-01',
        ])->assertStatus(422)->assertJsonValidationErrors('date_to');

        // Rango vacío -> 422 en los 3 formatos
        foreach (['invoice-exports.zip', 'invoice-exports.pdf', 'invoice-exports.excel'] as $routeName) {
            $this->actingAs($ownerA)->postJson(route($routeName), [
                'date_from' => '2025-01-01',
                'date_to' => '2025-01-31',
            ])->assertStatus(422)->assertJsonPath('ok', false);
        }

        // Cajero también bloqueado para envío de correo
        $this->actingAs($cashierA)->postJson(route('invoice-exports.email'), [
            'date_from' => '2026-11-01',
            'date_to' => '2026-11-30',
            'recipient_email' => 'contable@example.com',
        ])->assertForbidden();
    }

    public function test_email_export_sends_zip_and_excel_to_accountant_supports_full_package_and_signed_fallback(): void
    {
        Storage::fake('local');
        Notification::fake();

        [$owner, $station, $tank, $dispenser, $company] = $this->setupTenant('Peguero Gas SRL', '131090257');
        $company->update(['backup_email' => 'contabilidad@peguerogas.com']);

        $this->createSoldInvoice($company, $station, $tank, $dispenser, $owner, [
            'document_type' => 'E31',
            'ncf' => 'E310000000901',
            'issued_at' => '2026-11-06 09:30:00',
            'customer_name' => 'Distribuidora Sur SRL',
            'customer_tax_id' => '131880681',
            'subtotal' => 1800,
            'tax' => 324,
            'total' => 2124,
            'payment_method' => 'transfer',
            'gallons' => 14.0,
        ]);
        $this->createSoldInvoice($company, $station, $tank, $dispenser, $owner, [
            'document_type' => 'E32',
            'ncf' => 'E320000000902',
            'issued_at' => '2026-11-21 15:10:00',
            'customer_name' => 'Consumidor final',
            'subtotal' => 900,
            'tax' => 0,
            'total' => 900,
            'payment_method' => 'cash',
            'gallons' => 7.0,
        ]);

        // 1. Envío de paquete por defecto (ZIP + Excel .xlsx) a múltiples correos
        $resp = $this->actingAs($owner)->postJson(route('invoice-exports.email'), [
            'date_from' => '2026-11-01',
            'date_to' => '2026-11-30',
            'email_package' => 'zip_excel',
            'recipient_email' => 'contable@firma.do, starlin056@gmail.com',
            'email_note' => 'Facturas de noviembre para declaración 607.',
        ])->assertOk();

        $resp->assertJsonPath('ok', true)
            ->assertJsonPath('package', 'zip_excel')
            ->assertJsonPath('delivery_mode', 'attachment')
            ->assertJsonPath('total_invoices', 2)
            ->assertJsonCount(2, 'recipients')
            ->assertJsonCount(2, 'files');

        foreach (['contable@firma.do', 'starlin056@gmail.com'] as $expectedEmail) {
            Notification::assertSentOnDemand(
                InvoiceExportMailNotification::class,
                function (InvoiceExportMailNotification $notification, array $channels, AnonymousNotifiable $notifiable) use ($expectedEmail): bool {
                    if (($notifiable->routes['mail'] ?? null) !== $expectedEmail) {
                        return false;
                    }
                    $mail = $notification->toMail($notifiable);
                    $attachedNames = array_map(static fn (array $a): string => (string) ($a['options']['as'] ?? ''), $mail->attachments);
                    $hasZip = collect($attachedNames)->contains(static fn (string $n): bool => str_ends_with($n, '.zip'));
                    $hasXlsx = collect($attachedNames)->contains(static fn (string $n): bool => str_ends_with($n, '.xlsx'));

                    $renderedHtml = (string) $mail->render();
                    $renderedText = view('emails.invoices.export-package-text', $mail->viewData)->render();

                    return count($mail->attachments) === 2
                        && $hasZip
                        && $hasXlsx
                        && str_contains($renderedHtml, 'GLP')
                        && str_contains($renderedHtml, 'CONTROL')
                        && str_contains($renderedHtml, 'Peguero Gas')
                        && str_contains($renderedHtml, '131090257')
                        && str_contains($renderedHtml, 'declaración 607')
                        && str_contains($renderedHtml, 'Adjunto directamente en este correo')
                        && str_contains($renderedHtml, '3,024.00')
                        && str_contains($renderedText, 'declaración 607')
                        && str_contains($renderedText, 'Peguero Gas');
                }
            );
        }

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'invoice_export_email',
            'company_id' => $company->id,
        ]);

        // 2. Envío de paquete completo (ZIP + PDF consolidado + Excel .xlsx) usando correo respaldo por defecto
        Notification::fake();
        $fullResp = $this->actingAs($owner)->postJson(route('invoice-exports.email'), [
            'date_from' => '2026-11-01',
            'date_to' => '2026-11-30',
            'email_package' => 'all',
        ])->assertOk();

        $fullResp->assertJsonPath('ok', true)
            ->assertJsonPath('package', 'all')
            ->assertJsonPath('recipients.0', 'contabilidad@peguerogas.com')
            ->assertJsonCount(3, 'files');

        Notification::assertSentOnDemand(
            InvoiceExportMailNotification::class,
            function (InvoiceExportMailNotification $notification, array $channels, AnonymousNotifiable $notifiable): bool {
                $mail = $notification->toMail($notifiable);
                $names = array_map(static fn (array $a): string => (string) ($a['options']['as'] ?? ''), $mail->attachments);

                return ($notifiable->routes['mail'] ?? null) === 'contabilidad@peguerogas.com'
                    && count($mail->attachments) === 3
                    && collect($names)->contains(static fn (string $n): bool => str_ends_with($n, '.zip'))
                    && collect($names)->contains(static fn (string $n): bool => str_ends_with($n, '.pdf'))
                    && collect($names)->contains(static fn (string $n): bool => str_ends_with($n, '.xlsx'));
            }
        );

        // 3. Fallback a enlace firmado público (7 días) cuando supera el límite SMTP
        Notification::fake();
        $service = app(InvoiceExportService::class);
        $filters = $service->normalizeFilters(['date_from' => '2026-11-01', 'date_to' => '2026-11-30']);
        $largeResult = $service->sendByEmail(
            company: $company,
            filters: $filters,
            package: 'zip_excel',
            rawRecipients: 'contable@firma.do',
            maxAttachmentBytes: 1
        );

        $this->assertTrue($largeResult['ok']);
        $this->assertSame('signed_link', $largeResult['delivery_mode']);
        $publicSignedUrl = (string) $largeResult['files'][0]['signed_url'];
        $this->assertNotEmpty($publicSignedUrl);

        Notification::assertSentOnDemand(
            InvoiceExportMailNotification::class,
            function (InvoiceExportMailNotification $notification, array $channels, AnonymousNotifiable $notifiable) use ($publicSignedUrl): bool {
                $mail = $notification->toMail($notifiable);
                $renderedHtml = (string) $mail->render();

                return ($notifiable->routes['mail'] ?? null) === 'contable@firma.do'
                    && count($mail->attachments) === 0
                    && str_contains($renderedHtml, 'Enlace de descarga segura (válido 7 días)')
                    && str_contains($renderedHtml, 'Descargar ')
                    && str_contains($renderedHtml, e($publicSignedUrl));
            }
        );

        // El contable puede descargar desde el correo sin iniciar sesión; sin firma es 403
        $this->get($publicSignedUrl)->assertOk();
        $this->get(strtok($publicSignedUrl, '?'))->assertForbidden();

        // 4. Correo inválido devuelve 422 claro
        $this->actingAs($owner)->postJson(route('invoice-exports.email'), [
            'date_from' => '2026-11-01',
            'date_to' => '2026-11-30',
            'recipient_email' => 'correo-no-valido',
        ])->assertStatus(422)->assertJsonValidationErrors('recipient_email');

        // 5. Prueba rápida SMTP: detecta mailer=array/log y valida envío real cuando es smtp
        config(['mail.default' => 'log']);
        $this->actingAs($owner)->postJson(route('invoice-exports.email-test'), [
            'recipient_email' => 'starlin056@gmail.com',
        ])->assertStatus(422)->assertJsonPath('ok', false);

        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.host' => 'smtp.hostinger.com',
            'mail.mailers.smtp.port' => 465,
            'mail.from.address' => 'soporte@funtrekrd.com',
        ]);
        Mail::shouldReceive('raw')->once();
        $this->actingAs($owner)->postJson(route('invoice-exports.email-test'), [
            'recipient_email' => 'starlin056@gmail.com',
        ])->assertOk()->assertJsonPath('ok', true);
    }

    public function test_production_ecf_company_defaults_to_serie_e_production_and_excludes_serie_b_and_test_invoices(): void
    {
        Storage::fake('local');
        [$owner, $station, $tank, $dispenser, $company] = $this->setupTenant('Peguero Gas Produccion SRL', '131090257');
        $company->update([
            'ecf_certification_status' => 'production',
            'mseller_environment' => 'eCF',
        ]);

        // 1. Factura B02 antigua de pruebas (04/11/2026) -> NO debe salir por defecto
        $invSerieB = $this->createSoldInvoice($company, $station, $tank, $dispenser, $owner, [
            'document_type' => 'B02',
            'ncf' => 'B0200005606',
            'issued_at' => '2026-11-04 17:10:00',
            'subtotal' => 800,
            'tax' => 0,
            'total' => 800,
        ]);

        // 2. Factura E32 de certificación CerteCF -> NO debe salir por defecto
        $invCert = $this->createSoldInvoice($company, $station, $tank, $dispenser, $owner, [
            'document_type' => 'E32',
            'ncf' => 'E320000000005',
            'issued_at' => '2026-11-06 10:00:00',
            'subtotal' => 500,
            'tax' => 0,
            'total' => 500,
        ]);
        EcfDocument::create([
            'company_id' => $company->id,
            'invoice_id' => $invCert->id,
            'environment' => 'CerteCF',
            'document_type' => 'E32',
            'encf' => $invCert->ncf,
            'status' => 'accepted',
        ]);

        // 3. Factura E32 local sin ecfDocument -> NO debe salir en modo Solo Producción DGII
        $invLocalE32 = $this->createSoldInvoice($company, $station, $tank, $dispenser, $owner, [
            'document_type' => 'E32',
            'ncf' => 'E320000000006',
            'issued_at' => '2026-11-07 10:00:00',
            'subtotal' => 600,
            'tax' => 0,
            'total' => 600,
        ]);

        // 4. Facturas reales de PRODUCCIÓN DGII (eCF): E32 aceptada + E31 recibida
        $invProdE32 = $this->createSoldInvoice($company, $station, $tank, $dispenser, $owner, [
            'document_type' => 'E32',
            'ncf' => 'E320000001654',
            'issued_at' => '2026-11-30 18:36:00',
            'subtotal' => 14100,
            'tax' => 0,
            'total' => 14100,
            'payment_method' => 'bonogas',
        ]);
        EcfDocument::create([
            'company_id' => $company->id,
            'invoice_id' => $invProdE32->id,
            'environment' => 'eCF',
            'document_type' => 'E32',
            'encf' => $invProdE32->ncf,
            'status' => 'accepted',
            'security_code' => 'ABC123',
        ]);

        $invProdE31 = $this->createSoldInvoice($company, $station, $tank, $dispenser, $owner, [
            'document_type' => 'E31',
            'ncf' => 'E310000000420',
            'issued_at' => '2026-11-29 12:00:00',
            'customer_name' => 'Cliente Real SRL',
            'customer_tax_id' => '131880681',
            'subtotal' => 2000,
            'tax' => 360,
            'total' => 2360,
        ]);
        EcfDocument::create([
            'company_id' => $company->id,
            'invoice_id' => $invProdE31->id,
            'environment' => 'eCF',
            'document_type' => 'E31',
            'encf' => $invProdE31->ncf,
            'status' => 'received',
        ]);

        // Al abrir /exportar-facturas sin filtros extra, SOLO deben salir las 2 de Producción Serie E (eCF)
        $this->actingAs($owner)->get(route('invoice-exports.index', [
            'date_from' => '2026-11-01',
            'date_to' => '2026-11-30',
        ]))->assertOk()
            ->assertSee($invProdE32->ncf)
            ->assertSee($invProdE31->ncf)
            ->assertDontSee($invSerieB->ncf)
            ->assertDontSee($invCert->ncf)
            ->assertDontSee($invLocalE32->ncf)
            ->assertSee('Producción DGII (eCF · Serie E)');

        // Al exportar Excel, Preparar, ZIP, PDF consolidado y Correo sin especificar scope/ecf_env,
        // todos heredan el filtro de producción (solo las 2 facturas eCF = RD$ 16,460) y consultan ecf_documents sin errores SQL
        $this->actingAs($owner)->postJson(route('invoice-exports.prepare'), [
            'date_from' => '2026-11-01',
            'date_to' => '2026-11-30',
            'after_id' => 0,
            'render_limit' => 8,
        ])->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('total', 2)
            ->assertJsonPath('done', true);

        $this->actingAs($owner)->postJson(route('invoice-exports.zip'), [
            'date_from' => '2026-11-01',
            'date_to' => '2026-11-30',
        ])->assertOk()
            ->assertJsonPath('total_invoices', 2)
            ->assertJsonPath('total_amount', 16460);

        $this->actingAs($owner)->postJson(route('invoice-exports.pdf'), [
            'date_from' => '2026-11-01',
            'date_to' => '2026-11-30',
        ])->assertOk()
            ->assertJsonPath('total_invoices', 2)
            ->assertJsonPath('total_amount', 16460);

        $this->actingAs($owner)->postJson(route('invoice-exports.excel'), [
            'date_from' => '2026-11-01',
            'date_to' => '2026-11-30',
        ])->assertOk()
            ->assertJsonPath('total_invoices', 2)
            ->assertJsonPath('total_amount', 16460);

        Notification::fake();
        $this->actingAs($owner)->postJson(route('invoice-exports.email'), [
            'date_from' => '2026-11-01',
            'date_to' => '2026-11-30',
            'email_package' => 'zip_excel',
            'recipient_email' => 'contable@peguerogas.com',
        ])->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('total_invoices', 2)
            ->assertJsonPath('total_amount', 16460);

        // Si el usuario elige "Solo Producción DGII Aceptadas", solo incluye la E32 aceptada
        $this->actingAs($owner)->postJson(route('invoice-exports.excel'), [
            'date_from' => '2026-11-01',
            'date_to' => '2026-11-30',
            'scope' => 'electronic_sales',
            'ecf_env' => 'production_accepted',
        ])->assertOk()
            ->assertJsonPath('total_invoices', 1)
            ->assertJsonPath('total_amount', 14100);

        // Si el usuario elige explícitamente "Solo Serie B", sí muestra B0200005606
        $this->actingAs($owner)->get(route('invoice-exports.index', [
            'date_from' => '2026-11-01',
            'date_to' => '2026-11-30',
            'scope' => 'serie_b',
        ]))->assertOk()
            ->assertSee($invSerieB->ncf)
            ->assertDontSee($invProdE32->ncf);
    }

    public function test_pdf_cache_survives_live_company_counter_updates_and_decoupled_email_reuses_prebuilt_files(): void
    {
        Storage::fake('local');
        Notification::fake();

        [$owner, $station, $tank, $dispenser, $company] = $this->setupTenant('Peguero Gas Rapido SRL', '131090257');
        [$otherOwner, $otherStation, $otherTank, $otherDispenser, $otherCompany] = $this->setupTenant('Otra Estacion SRL', '131999999');

        $inv1 = $this->createSoldInvoice($company, $station, $tank, $dispenser, $owner, [
            'document_type' => 'E32',
            'ncf' => 'E320000002001',
            'issued_at' => '2026-11-10 10:00:00',
            'subtotal' => 1000,
            'tax' => 0,
            'total' => 1000,
            'gallons' => 7.4,
        ]);
        $inv2 = $this->createSoldInvoice($company, $station, $tank, $dispenser, $owner, [
            'document_type' => 'E31',
            'ncf' => 'E310000002002',
            'issued_at' => '2026-11-12 11:00:00',
            'customer_name' => 'Industrias Peña & Niño',
            'customer_tax_id' => '131880681',
            'subtotal' => 2000,
            'tax' => 360,
            'total' => 2360,
            'gallons' => 14.8,
        ]);

        // 1. Primera pasada de preparación renderiza ambos PDFs
        $firstPrep = $this->actingAs($owner)->postJson(route('invoice-exports.prepare'), [
            'date_from' => '2026-11-01',
            'date_to' => '2026-11-30',
            'render_limit' => 40,
            'max_seconds' => 6,
        ])->assertOk();
        $firstPrep->assertJsonPath('rendered_now', 2)->assertJsonPath('done', true);

        // 2. Simular ventas en vivo actualizando mseller_requests_used_month y companies.updated_at
        \Illuminate\Support\Facades\DB::table('companies')
            ->where('id', $company->id)
            ->update([
                'mseller_requests_used_month' => 999,
                'mseller_requests_month_key' => '2026-11',
                'updated_at' => now()->addMinutes(5),
            ]);

        // 3. Segunda pasada DEBE lograr 100% cache hits (0 PDFs re-renderizados)
        $secondPrep = $this->actingAs($owner)->postJson(route('invoice-exports.prepare'), [
            'date_from' => '2026-11-01',
            'date_to' => '2026-11-30',
            'render_limit' => 40,
            'max_seconds' => 6,
        ])->assertOk();
        $secondPrep->assertJsonPath('rendered_now', 0)
            ->assertJsonPath('cache_hits', 2)
            ->assertJsonPath('done', true);

        // 4. Flujo desacoplado: Excel -> ZIP (reutilizando Excel) -> Correo (reutilizando ambos sin reconstruir)
        $excelResp = $this->actingAs($owner)->postJson(route('invoice-exports.excel'), [
            'date_from' => '2026-11-01',
            'date_to' => '2026-11-30',
        ])->assertOk();
        $excelFile = (string) $excelResp->json('file_name');
        $this->assertStringEndsWith('.xlsx', $excelFile);

        $zipResp = $this->actingAs($owner)->postJson(route('invoice-exports.zip'), [
            'date_from' => '2026-11-01',
            'date_to' => '2026-11-30',
            'existing_excel_file' => $excelFile,
        ])->assertOk();
        $zipFile = (string) $zipResp->json('file_name');
        $this->assertStringEndsWith('.zip', $zipFile);

        // Verificar que StreamingZipWriter produjo un ZIP 100% estándar legible por ZipArchive
        $zipPath = app(InvoiceExportService::class)->resolveStoredExportPath($company->id, $zipFile);
        $this->assertNotNull($zipPath);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($zipPath) === true);
        $entries = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entries[] = $zip->getNameIndex($i);
        }
        $this->assertContains('2026-11_Noviembre/E32_Consumo_Electronico/RI_131090257_E320000002001_2026-11-10.pdf', $entries);
        $this->assertContains('2026-11_Noviembre/E31_Credito_Fiscal_Electronico/RI_131090257_E310000002002_2026-11-12.pdf', $entries);
        $this->assertContains('2026-11_Noviembre/INDICE_2026-11.csv', $entries);
        $this->assertContains('RESUMEN_CONTABLE_GENERAL.csv', $entries);
        $pdfSample = $zip->getFromName('2026-11_Noviembre/E32_Consumo_Electronico/RI_131090257_E320000002001_2026-11-10.pdf');
        $this->assertIsString($pdfSample);
        $this->assertStringStartsWith('%PDF-', $pdfSample);
        $zip->close();

        // Correo reutilizando los archivos precompilados
        $mailResp = $this->actingAs($owner)->postJson(route('invoice-exports.email'), [
            'date_from' => '2026-11-01',
            'date_to' => '2026-11-30',
            'email_package' => 'zip_excel',
            'recipient_email' => 'contable@peguerogas.com',
            'prebuilt_excel_file' => $excelFile,
            'prebuilt_zip_file' => $zipFile,
        ])->assertOk();

        $mailResp->assertJsonPath('ok', true)
            ->assertJsonPath('files.0.file_name', $excelFile)
            ->assertJsonPath('files.1.file_name', $zipFile);

        // 5. Aislamiento multiempresa: otra empresa NO puede reutilizar un prebuilt_zip_file ajeno
        $this->createSoldInvoice($otherCompany, $otherStation, $otherTank, $otherDispenser, $otherOwner, [
            'document_type' => 'E32',
            'ncf' => 'E320000009999',
            'issued_at' => '2026-11-15 10:00:00',
            'subtotal' => 500,
            'tax' => 0,
            'total' => 500,
        ]);
        $otherMailResp = $this->actingAs($otherOwner)->postJson(route('invoice-exports.email'), [
            'date_from' => '2026-11-01',
            'date_to' => '2026-11-30',
            'email_package' => 'zip_excel',
            'recipient_email' => 'otro@empresa.com',
            'prebuilt_zip_file' => $zipFile,
        ])->assertOk();
        $this->assertNotSame($zipFile, (string) $otherMailResp->json('files.1.file_name'));

        // 6. Si cambia un dato fiscal visible de la empresa (ej. razón social), la caché sí se invalida correctamente
        $company->update(['legal_name' => 'Peguero Gas Nuevo Nombre SRL']);
        $this->assertFalse(app(\App\Services\FiscalBackupService::class)->isInvoicePdfCached($company->fresh(), $inv1));
    }

    private function setupTenant(string $legalName, string $rnc): array
    {
        $company = Company::create([
            'legal_name' => $legalName,
            'trade_name' => $legalName,
            'tax_id' => $rnc,
            'address' => 'Santo Domingo, RD',
            'phone' => '809-555-0100',
            'email' => strtolower(Str::slug($legalName)).'@example.com',
        ]);
        $template = InvoiceTemplate::create([
            'company_id' => $company->id,
            'code' => 'a4_classic',
            'name' => 'A4 Clásica',
            'description' => 'Diseño oficial',
            'paper_size' => 'A4',
            'show_qr' => true,
            'show_tax_breakdown' => true,
            'primary_color' => '#0f172a',
            'accent_color' => '#2563eb',
            'active' => true,
        ]);
        $company->update(['selected_invoice_template_id' => $template->id]);

        $station = Station::create([
            'company_id' => $company->id,
            'code' => 'EST-'.Str::upper(Str::random(3)),
            'name' => 'Estación Principal',
            'sale_price_per_gallon' => 137.20,
            'sale_tax_rate' => 0,
        ]);
        $tank = Tank::create([
            'station_id' => $station->id,
            'code' => 'TK-01',
            'name' => 'Tanque Principal',
            'nominal_capacity_gallons' => 5000,
            'operational_capacity_gallons' => 4500,
            'minimum_reserve_gallons' => 100,
            'average_cost_per_gallon' => 95,
        ]);
        $dispenser = Dispenser::create([
            'station_id' => $station->id,
            'tank_id' => $tank->id,
            'code' => 'M-01',
            'status' => 'available',
        ]);
        $owner = User::factory()->create([
            'company_id' => $company->id,
            'station_id' => $station->id,
            'role' => 'owner',
            'active' => true,
            'must_change_password' => false,
        ]);

        return [$owner, $station, $tank, $dispenser, $company];
    }

    /**
     * @param  array<string, mixed>  $attrs
     */
    private function createSoldInvoice(
        Company $company,
        Station $station,
        Tank $tank,
        Dispenser $dispenser,
        User $user,
        array $attrs
    ): Invoice {
        $docType = (string) ($attrs['document_type'] ?? 'E32');
        $ncf = (string) ($attrs['ncf'] ?? ($docType.str_pad((string) random_int(1, 999999999), 10, '0', STR_PAD_LEFT)));
        $issuedAt = (string) ($attrs['issued_at'] ?? '2026-11-15 10:00:00');
        $subtotal = (float) ($attrs['subtotal'] ?? 1000);
        $tax = (float) ($attrs['tax'] ?? 0);
        $total = (float) ($attrs['total'] ?? ($subtotal + $tax));
        $status = (string) ($attrs['status'] ?? 'issued');
        $gallons = (float) ($attrs['gallons'] ?? 10.0);
        $paymentMethod = (string) ($attrs['payment_method'] ?? 'cash');

        $invoice = Invoice::create([
            'company_id' => $company->id,
            'station_id' => $station->id,
            'issued_by' => $user->id,
            'invoice_template_id' => $company->selected_invoice_template_id,
            'public_token' => (string) Str::uuid(),
            'verification_signature' => hash('sha256', $ncf.'|'.uniqid()),
            'document_type' => $docType,
            'ncf' => $ncf,
            'sequence' => (int) preg_replace('/\D+/', '', substr($ncf, 3)),
            'issued_at' => $issuedAt,
            'customer_name' => (string) ($attrs['customer_name'] ?? 'Consumidor final'),
            'customer_tax_id' => $attrs['customer_tax_id'] ?? null,
            'customer_type' => $docType === 'E31' ? 'taxpayer' : 'consumer',
            'subtotal' => $subtotal,
            'tax' => $tax,
            'total' => $total,
            'currency' => 'DOP',
            'payment_condition' => $paymentMethod === 'credit' ? 'credit' : 'cash',
            'status' => $status,
            'voided_at' => $status === 'voided' ? $issuedAt : null,
            'void_reason' => $status === 'voided' ? 'Error de digitación de prueba' : null,
        ]);

        $invoice->items()->create([
            'description' => 'GLP Propano',
            'quantity' => $gallons,
            'unit_code' => '43',
            'good_or_service' => 1,
            'unit_price' => $gallons > 0 ? round($subtotal / $gallons, 4) : $subtotal,
            'tax_rate' => $subtotal > 0 ? round(($tax / $subtotal) * 100, 2) : 0,
            'line_total' => $total,
        ]);

        $shift = CashShift::firstOrCreate(
            ['station_id' => $station->id, 'status' => 'open'],
            [
                'opened_by' => $user->id,
                'shift_number' => 'TUR-'.$station->id.'-001',
                'opened_at' => $issuedAt,
                'opening_cash' => 1000,
            ]
        );

        Sale::create([
            'station_id' => $station->id,
            'tank_id' => $tank->id,
            'cash_shift_id' => $shift->id,
            'dispenser_id' => $dispenser->id,
            'operator_id' => $user->id,
            'cashier_id' => $user->id,
            'invoice_id' => $invoice->id,
            'sale_number' => 'VTA-'.str_pad((string) $invoice->id, 6, '0', STR_PAD_LEFT),
            'idempotency_key' => 'sale-'.Str::uuid(),
            'gallons' => $gallons,
            'unit_price' => $gallons > 0 ? round($total / $gallons, 4) : $total,
            'subtotal' => $subtotal,
            'tax_rate' => $subtotal > 0 ? round(($tax / $subtotal) * 100, 2) : 0,
            'tax' => $tax,
            'total' => $total,
            'cost_per_gallon' => 95,
            'total_cost' => round($gallons * 95, 2),
            'payment_method' => $paymentMethod === 'credit' ? 'cash' : $paymentMethod,
            'payment_reference' => $attrs['payment_reference'] ?? null,
            'customer_name' => $invoice->customer_name,
            'customer_tax_id' => $invoice->customer_tax_id,
            'customer_type' => $invoice->customer_type,
            'status' => $status === 'voided' ? 'voided' : 'completed',
            'sold_at' => $issuedAt,
        ]);

        return $invoice;
    }
}
