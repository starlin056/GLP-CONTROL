<?php

namespace Tests\Feature;

use App\Models\BankTransferSubmission;
use App\Models\CashShift;
use App\Models\CheckoutOrder;
use App\Models\CommercialPlan;
use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomerTaxProfile;
use App\Models\Dispenser;
use App\Models\EcfDocument;
use App\Models\FiscalAuthorization;
use App\Models\InventoryMovement;
use App\Models\Invoice;
use App\Models\InvoiceTemplate;
use App\Models\License;
use App\Models\Payment;
use App\Models\Sale;
use App\Models\Station;
use App\Models\Tank;
use App\Models\User;
use App\Notifications\CustomerInvoiceMailNotification;
use App\Notifications\LicenseRenewalBackupNotification;
use App\Services\FiscalBackupService;
use App\Services\Payments\OrderActivationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;
use ZipArchive;

class FiscalBackupAndEmailTest extends TestCase
{
    use RefreshDatabase;

    public function test_fiscal_backup_zip_organizes_by_month_and_type_with_csv_indexes_and_voided_suffix(): void
    {
        [$user, , , , $company] = $this->setupPosEnvironment();
        $company->update(['backup_email' => 'contabilidad@peguerogas.com']);

        Invoice::create([
            'company_id' => $company->id,
            'public_token' => (string) \Illuminate\Support\Str::uuid(),
            'verification_signature' => hash('sha256', 'inv-oct-e31'),
            'document_type' => 'E31',
            'ncf' => 'E310000000010',
            'issued_at' => '2026-10-15 10:00:00',
            'customer_name' => 'Cliente Corporativo SRL',
            'customer_tax_id' => '131880681',
            'customer_type' => 'taxpayer',
            'subtotal' => 1000,
            'tax' => 180,
            'total' => 1180,
            'currency' => 'DOP',
            'status' => 'issued',
            'issued_by' => $user->id,
        ]);

        Invoice::create([
            'company_id' => $company->id,
            'public_token' => (string) \Illuminate\Support\Str::uuid(),
            'verification_signature' => hash('sha256', 'inv-oct-e32-void'),
            'document_type' => 'E32',
            'ncf' => 'E320000000020',
            'issued_at' => '2026-10-20 11:30:00',
            'customer_name' => 'Consumidor final',
            'customer_type' => 'consumer',
            'subtotal' => 500,
            'tax' => 90,
            'total' => 590,
            'currency' => 'DOP',
            'status' => 'voided',
            'issued_by' => $user->id,
        ]);

        Invoice::create([
            'company_id' => $company->id,
            'public_token' => (string) \Illuminate\Support\Str::uuid(),
            'verification_signature' => hash('sha256', 'inv-nov-e32'),
            'document_type' => 'E32',
            'ncf' => 'E320000000021',
            'issued_at' => '2026-11-05 09:15:00',
            'customer_name' => 'Consumidor final',
            'customer_type' => 'consumer',
            'subtotal' => 2000,
            'tax' => 360,
            'total' => 2360,
            'currency' => 'DOP',
            'status' => 'issued',
            'issued_by' => $user->id,
        ]);

        $response = $this->actingAs($user)->post(route('company.backups.download'), [
            'period_mode' => 'range',
            'date_from' => '2026-10-01',
            'date_to' => '2026-11-30',
        ]);

        $response->assertOk();
        $zipFilePath = $response->baseResponse->getFile()->getPathname();
        $this->assertFileExists($zipFilePath);

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($zipFilePath) === true);

        $entries = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entries[] = $zip->getNameIndex($i);
        }
        $zip->close();

        $this->assertContains('2026-10_Octubre/E31_Credito_Fiscal_Electronico/RI_131090257_E310000000010_2026-10-15.pdf', $entries);
        $this->assertContains('2026-10_Octubre/E32_Consumo_Electronico/RI_131090257_E320000000020_2026-10-20_ANULADA.pdf', $entries);
        $this->assertContains('2026-10_Octubre/INDICE_2026-10.csv', $entries);
        $this->assertContains('2026-11_Noviembre/E32_Consumo_Electronico/RI_131090257_E320000000021_2026-11-05.pdf', $entries);
        $this->assertContains('2026-11_Noviembre/INDICE_2026-11.csv', $entries);
        $this->assertContains('RESUMEN_CONTABLE_GENERAL.csv', $entries);
    }

    public function test_license_quick_renew_and_bank_transfer_send_backup_zip_and_signed_download_works(): void
    {
        Notification::fake();

        [$owner, , , , $company] = $this->setupPosEnvironment();
        $company->update(['backup_email' => 'respaldo@peguerogas.com']);

        $plan = CommercialPlan::firstOrCreate(
            ['code' => 'profesional-test'],
            ['name' => 'Profesional', 'price' => 4500, 'max_users' => 10, 'max_stations' => 3, 'active' => true, 'billing_cycle' => 'monthly']
        );
        $license = License::where('company_id', $company->id)->firstOrFail();
        $license->update([
            'commercial_plan_id' => $plan->id,
            'starts_at' => now()->subMonth()->startOfMonth()->addDays(14),
            'ends_at' => now()->addDays(15),
        ]);

        Invoice::create([
            'company_id' => $company->id,
            'public_token' => (string) \Illuminate\Support\Str::uuid(),
            'verification_signature' => hash('sha256', 'inv-renew-test'),
            'document_type' => 'E32',
            'ncf' => 'E320000000033',
            'issued_at' => now()->subMonth()->startOfMonth()->addDays(5),
            'customer_name' => 'Consumidor final',
            'customer_type' => 'consumer',
            'subtotal' => 800,
            'tax' => 144,
            'total' => 944,
            'currency' => 'DOP',
            'status' => 'issued',
            'issued_by' => $owner->id,
        ]);

        $master = User::factory()->create(['role' => 'master', 'is_master' => true, 'active' => true, 'must_change_password' => false]);

        $this->actingAs($master)->post(route('master.licenses.quick-renew', $license), [
            'extension' => 'monthly',
        ])->assertRedirect();

        Notification::assertSentOnDemand(
            LicenseRenewalBackupNotification::class,
            function (LicenseRenewalBackupNotification $notification, array $channels, AnonymousNotifiable $notifiable): bool {
                $target = $notifiable->routes['mail'] ?? null;
                $mail = $notification->toMail($notifiable);

                return $target === 'respaldo@peguerogas.com'
                    && $notification->attachArchive === true
                    && count($mail->attachments) === 1
                    && str_ends_with($mail->attachments[0]['options']['as'] ?? '', '.zip');
            }
        );

        // Verifica que el enlace firmado de respaldo funciona con firma y rechaza sin firma
        $backups = app(FiscalBackupService::class);
        $archive = $backups->buildArchive($company, now()->subMonth()->startOfMonth(), now());
        $signedUrl = URL::temporarySignedRoute('backups.signed-download', now()->addDays(7), [
            'company' => $company->id,
            'file' => $archive['file_name'],
        ]);

        $this->get($signedUrl)->assertOk()->assertHeader('Content-Type', 'application/zip');
        $this->get(strtok($signedUrl, '?'))->assertForbidden();

        // Verifica notificación grande > 15 MB renderizando enlace firmado en vez de adjunto
        $largeNotification = new LicenseRenewalBackupNotification(
            company: $company,
            archive: array_merge($archive, ['size_bytes' => 16 * 1024 * 1024]),
            reason: 'Prueba Volumen Alto',
            attachArchive: false,
            signedDownloadUrl: $signedUrl
        );
        $largeMail = $largeNotification->toMail(new AnonymousNotifiable);
        $this->assertCount(0, $largeMail->attachments);
        $this->assertSame($signedUrl, $largeMail->actionUrl);

        // Verifica trigger desde OrderActivationService::activateBankTransfer en renovación
        $this->seed(\Database\Seeders\AccessControlSeeder::class);
        $license->update([
            'starts_at' => now()->subMonth()->startOfMonth()->addDays(10),
            'fiscal_cycle_starts_at' => now()->subMonth()->startOfMonth()->addDays(10),
        ]);
        Notification::fake();
        $order = CheckoutOrder::create([
            'uuid' => (string) \Illuminate\Support\Str::uuid(),
            'public_token' => \Illuminate\Support\Str::random(40),
            'order_type' => 'renewal',
            'company_id' => $company->id,
            'user_id' => $owner->id,
            'commercial_plan_id' => $plan->id,
            'payment_method' => 'bank_transfer',
            'status' => 'pending_verification',
            'currency' => 'DOP',
            'subtotal' => 4500,
            'tax' => 0,
            'total' => 4500,
            'plan_snapshot' => [
                'code' => $plan->code,
                'name' => $plan->name,
                'price' => $plan->price,
                'max_users' => $plan->max_users,
                'max_stations' => $plan->max_stations,
                'renewal_period' => 'monthly',
                'months' => 1,
            ],
            'expires_at' => now()->addDay(),
            'company_legal_name' => $company->legal_name,
            'company_tax_id' => $company->tax_id,
            'station_name' => 'Estación Central',
            'customer_name' => $owner->name,
            'customer_email' => $owner->email,
        ]);
        $payment = Payment::create([
            'checkout_order_id' => $order->id,
            'provider' => 'bank_transfer',
            'idempotency_key' => 'bank-test-'.\Illuminate\Support\Str::uuid(),
            'amount' => 4500,
            'currency' => 'DOP',
            'status' => 'pending_verification',
        ]);
        BankTransferSubmission::create([
            'checkout_order_id' => $order->id,
            'payment_id' => $payment->id,
            'bank_name' => 'Banco Popular Dominicano',
            'account_holder' => $owner->name,
            'reference' => 'REF-TEST-9988',
            'transferred_at' => now(),
            'amount' => 4500,
            'receipt_path' => 'transfers/test.png',
            'receipt_sha256' => hash('sha256', 'receipt-bytes'),
            'status' => 'pending',
        ]);

        app(OrderActivationService::class)->activateBankTransfer($order, $master);

        Notification::assertSentOnDemand(LicenseRenewalBackupNotification::class);
    }

    public function test_pos_customer_email_lookup_preservation_auto_send_and_manual_resend(): void
    {
        Notification::fake();

        [$user, , , $dispenser, $company] = $this->setupPosEnvironment();
        $company->update([
            'auto_email_invoices' => true,
            'auto_email_attach_xml' => true,
        ]);

        FiscalAuthorization::create([
            'company_id' => $company->id,
            'document_type' => 'E31',
            'series' => 'E31',
            'authorized_from' => 1,
            'authorized_to' => 50,
            'valid_until' => '2028-12-31',
            'active' => true,
        ]);
        FiscalAuthorization::create([
            'company_id' => $company->id,
            'document_type' => 'E32',
            'series' => 'E32',
            'authorized_from' => 1,
            'authorized_to' => 50,
            'active' => true,
        ]);

        $profile = CustomerTaxProfile::create([
            'company_id' => $company->id,
            'tax_id' => '131880681',
            'identification_type' => 'RNC',
            'legal_name' => 'EMPRESA CLIENTE SRL',
            'trade_name' => 'EMPRESA CLIENTE',
            'address' => 'Av. 27 de Febrero',
            'tax_status' => 'ACTIVO',
            'source' => 'dgii',
            'last_verified_at' => now(),
        ]);

        Customer::create([
            'company_id' => $company->id,
            'tax_id' => '131880681',
            'legal_name' => 'EMPRESA CLIENTE SRL',
            'email' => 'facturas@cliente.do',
            'type' => 'business',
            'active' => true,
        ]);

        // 1. lookupCustomer devuelve el email guardado
        $this->actingAs($user)
            ->getJson(route('sales.customer-rnc', ['customer_tax_id' => '131-88068-1']))
            ->assertOk()
            ->assertJsonPath('customer_email', 'facturas@cliente.do');

        $this->actingAs($user)->post(route('cash.open'), [
            'opening_cash' => 500,
            'readings' => [$dispenser->id => 0],
        ])->assertRedirect();
        $shift = CashShift::firstOrFail();

        // 2. Venta E31 con correo envía notificación automáticamente
        $this->actingAs($user)->post(route('sales.store'), [
            'cash_shift_id' => $shift->id,
            'dispenser_id' => $dispenser->id,
            'operator_id' => $user->id,
            'quantity_mode' => 'gallons',
            'gallons' => 5,
            'payment_method' => 'cash',
            'amount_received' => 1000,
            'document_type' => 'E31',
            'customer_tax_profile_id' => $profile->id,
            'customer_tax_id' => '131880681',
            'customer_name' => 'EMPRESA CLIENTE SRL',
            'customer_email' => 'nuevo@cliente.do',
        ])->assertRedirect();

        $sale1 = Sale::with('invoice')->latest('id')->firstOrFail();
        $this->assertSame('nuevo@cliente.do', $sale1->invoice->customer_email);
        $this->assertSame('nuevo@cliente.do', $sale1->invoice->emailed_to);
        $this->assertNotNull($sale1->invoice->emailed_at);

        Notification::assertSentOnDemand(
            CustomerInvoiceMailNotification::class,
            function (CustomerInvoiceMailNotification $notification, array $channels, AnonymousNotifiable $notifiable): bool {
                $mail = $notification->toMail($notifiable);

                return ($notifiable->routes['mail'] ?? null) === 'nuevo@cliente.do'
                    && count($mail->rawAttachments) >= 1
                    && str_starts_with($mail->rawAttachments[0]['name'] ?? '', 'RI_131090257_E31');
            }
        );

        // 3. Reenvío manual en sales.show actualiza emailed_to
        $this->actingAs($user)->post(route('invoices.email', $sale1->invoice), [
            'email' => 'auditoria@cliente.do',
        ])->assertRedirect();

        $sale1->invoice->refresh();
        $this->assertSame('auditoria@cliente.do', $sale1->invoice->emailed_to);

        // 4. Omitir customer_email no borra el email del Customer ni falla aunque el mailer falle
        $customerBefore = Customer::where('tax_id', '131880681')->firstOrFail();
        $this->assertSame('nuevo@cliente.do', $customerBefore->email);

        Notification::shouldReceive('route')->andThrow(new \RuntimeException('SMTP caído temporalmente'));
        $this->actingAs($user)->post(route('sales.store'), [
            'cash_shift_id' => $shift->id,
            'dispenser_id' => $dispenser->id,
            'operator_id' => $user->id,
            'quantity_mode' => 'gallons',
            'gallons' => 2,
            'payment_method' => 'cash',
            'amount_received' => 500,
            'document_type' => 'E31',
            'customer_tax_profile_id' => $profile->id,
            'customer_tax_id' => '131880681',
            'customer_name' => 'EMPRESA CLIENTE SRL',
        ])->assertRedirect();

        $customerAfter = Customer::where('tax_id', '131880681')->firstOrFail();
        $this->assertSame('nuevo@cliente.do', $customerAfter->email);
        $this->assertSame(2, Sale::count());
    }

    public function test_date_range_inputs_override_default_month_and_support_single_day_bounds(): void
    {
        Storage::fake('local');
        [, $station, , , $company] = $this->setupPosEnvironment();
        $master = User::factory()->create(['role' => 'master', 'is_master' => true, 'active' => true, 'must_change_password' => false]);

        $invDay05 = $this->createBackupTestInvoice($company, $station, 'E320000000101', '2026-11-05 10:00:00');
        $invDay10 = $this->createBackupTestInvoice($company, $station, 'E320000000102', '2026-11-10 14:30:00');
        $this->createBackupTestInvoice($company, $station, 'E320000000103', '2026-11-15 09:15:00');

        // 1. Even if period_mode remains "month" (default HTML select), filled date_from/date_to must win
        $download = $this->actingAs($master)->post(route('master.companies.backups.download', $company), [
            'period_mode' => 'month',
            'month' => '2026-11',
            'date_from' => '2026-11-10',
            'date_to' => '2026-11-10',
        ]);
        $download->assertOk();

        $zipPath = $download->getFile()->getPathname();
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($zipPath) === true);
        $entries = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entries[] = $zip->getNameIndex($i);
        }
        $zip->close();

        $pdfEntries = array_values(array_filter($entries, static fn (string $name): bool => str_ends_with($name, '.pdf')));
        $this->assertCount(1, $pdfEntries);
        $this->assertStringContainsString($invDay10->ncf, $pdfEntries[0]);

        // 2. Single date_from without date_to must scope to that single day
        $this->actingAs($master)->postJson(route('master.companies.backups.prepare', $company), [
            'period_mode' => 'range',
            'date_from' => '2026-11-10',
        ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('total', 1)
            ->assertJsonPath('done', true)
            ->assertJsonPath('from', '2026-11-10')
            ->assertJsonPath('to', '2026-11-10');

        // 3. Single date_to without date_from must not fail after_or_equal:date_from validation
        $singleToResp = $this->actingAs($master)->postJson(route('master.companies.backups.download', $company), [
            'period_mode' => 'range',
            'date_to' => '2026-11-05',
        ]);
        $singleToResp
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('total_invoices', 1);

        $signedUrl = (string) $singleToResp->json('download_url');
        $this->assertNotEmpty($signedUrl);
        $this->get($signedUrl)->assertOk();

        // 4. Inverted range returns clear 422 validation error
        $this->actingAs($master)->postJson(route('master.companies.backups.download', $company), [
            'period_mode' => 'range',
            'date_from' => '2026-11-15',
            'date_to' => $invDay05->issued_at->toDateString(),
        ])->assertStatus(422)->assertJsonValidationErrors('date_to');
    }

    public function test_progressive_batch_prepare_caches_pdfs_and_json_download_and_email_work(): void
    {
        Storage::fake('local');
        Notification::fake();
        [, $station, , , $company] = $this->setupPosEnvironment();
        $company->update(['backup_email' => 'contabilidad@peguerogas.com']);
        $master = User::factory()->create(['role' => 'master', 'is_master' => true, 'active' => true, 'must_change_password' => false]);

        foreach (range(1, 4) as $seq) {
            $this->createBackupTestInvoice($company, $station, 'E32000000020'.$seq, "2026-11-11 08:0{$seq}:00");
        }

        // Batch 1 (2 uncached PDFs)
        $batch1 = $this->actingAs($master)->postJson(route('master.companies.backups.prepare', $company), [
            'period_mode' => 'month',
            'month' => '2026-11',
            'after_id' => 0,
            'render_limit' => 2,
        ])->assertOk();

        $batch1->assertJsonPath('total', 4)
            ->assertJsonPath('completed', 2)
            ->assertJsonPath('remaining', 2)
            ->assertJsonPath('rendered_now', 2)
            ->assertJsonPath('cache_hits', 0)
            ->assertJsonPath('done', false);

        // Batch 2 (remaining 2 uncached PDFs)
        $batch2 = $this->actingAs($master)->postJson(route('master.companies.backups.prepare', $company), [
            'period_mode' => 'month',
            'month' => '2026-11',
            'after_id' => $batch1->json('last_id'),
            'render_limit' => 2,
        ])->assertOk();

        $batch2->assertJsonPath('total', 4)
            ->assertJsonPath('completed', 4)
            ->assertJsonPath('remaining', 0)
            ->assertJsonPath('rendered_now', 2)
            ->assertJsonPath('cache_hits', 0)
            ->assertJsonPath('done', true);

        // Batch repeat uses disk cache with zero Dompdf re-renders
        $this->actingAs($master)->postJson(route('master.companies.backups.prepare', $company), [
            'period_mode' => 'month',
            'month' => '2026-11',
            'after_id' => 0,
            'render_limit' => 4,
        ])->assertOk()
            ->assertJsonPath('rendered_now', 0)
            ->assertJsonPath('cache_hits', 4)
            ->assertJsonPath('done', true);

        // Final JSON email works cleanly
        $this->actingAs($master)->postJson(route('master.companies.backups.email', $company), [
            'period_mode' => 'month',
            'month' => '2026-11',
        ])->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('delivery_mode', 'attachment');

        Notification::assertSentOnDemand(
            LicenseRenewalBackupNotification::class,
            static fn ($n, $ch, AnonymousNotifiable $notifiable): bool => ($notifiable->routes['mail'] ?? null) === 'contabilidad@peguerogas.com'
        );
    }

    public function test_master_company_mseller_and_purchases_pages_include_csp_nonce_on_all_inline_scripts(): void
    {
        Storage::fake('local');
        [$owner, $station, , , $company] = $this->setupPosEnvironment();
        $inv = $this->createBackupTestInvoice($company, $station, 'E320000000493', '2026-11-11 18:31:17');
        EcfDocument::create([
            'company_id' => $company->id,
            'invoice_id' => $inv->id,
            'environment' => 'eCF',
            'document_type' => 'E32',
            'encf' => 'E320000000493',
            'status' => 'queued',
            'internal_track_id' => '381eef56-528e-4309-9c1f-9ed575dcfcb4',
            'security_code' => 'IAG67w',
        ]);

        $master = User::factory()->create(['role' => 'master', 'is_master' => true, 'active' => true, 'must_change_password' => false]);

        foreach ([
            [$master, route('master.companies.show', ['company' => $company->id, 'tab' => 'mseller', 'ecf_env' => 'eCF'])],
            [$owner, route('company.index')],
        ] as [$actor, $url]) {
            $response = $this->actingAs($actor)->get($url);
            $response->assertOk();

            $cspHeader = (string) $response->headers->get('Content-Security-Policy', '');
            $this->assertMatchesRegularExpression("/'nonce-([^']+)'/", $cspHeader);
            preg_match("/'nonce-([^']+)'/", $cspHeader, $m);
            $nonce = $m[1];

            $html = $response->getContent();
            preg_match_all('/<script\b([^>]*)>/i', $html, $scripts);
            foreach ($scripts[1] as $attrs) {
                if (preg_match('/\bsrc=/i', $attrs)) {
                    continue;
                }
                $this->assertStringContainsString('nonce="'.$nonce.'"', $attrs, "Inline <script> missing matching CSP nonce at {$url}.");
            }

            $this->assertStringContainsString('data-fiscal-backup-form', $html);
        }

        $masterHtml = $this->actingAs($master)
            ->get(route('master.companies.show', ['company' => $company->id, 'tab' => 'mseller', 'ecf_env' => 'eCF']))
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString('id="btn-master-reconcile-dgii"', $masterHtml);
        $this->assertStringContainsString(route('master.companies.backups.prepare', $company), $masterHtml);

        $this->actingAs($owner)->postJson(route('company.backups.prepare'), [
            'period_mode' => 'month',
            'month' => '2026-11',
            'after_id' => 0,
            'render_limit' => 5,
        ])->assertOk()->assertJsonPath('total', 1)->assertJsonPath('done', true);

        $this->actingAs($owner)->postJson(route('company.backups.download'), [
            'period_mode' => 'month',
            'month' => '2026-11',
        ])->assertOk()->assertJsonPath('ok', true)->assertJsonPath('total_invoices', 1);

        $editModalHtml = view('purchases.partials.edit-modal', [
            'cspNonce' => 'unit-test-nonce',
            'suppliers' => collect(),
            'purchasePdfEnabled' => true,
        ])->render();
        preg_match_all('/<script\b([^>]*)>/i', $editModalHtml, $modalScripts);
        $this->assertNotEmpty($modalScripts[1]);
        foreach ($modalScripts[1] as $attrs) {
            $this->assertStringContainsString('nonce="unit-test-nonce"', $attrs);
        }
    }

    private function createBackupTestInvoice(Company $company, Station $station, string $ncf, string $issuedAt): Invoice
    {
        return Invoice::create([
            'company_id' => $company->id,
            'station_id' => $station->id,
            'public_token' => 'tok-'.strtolower($ncf).'-'.uniqid(),
            'verification_signature' => hash('sha256', $ncf.'|'.uniqid()),
            'document_type' => substr($ncf, 0, 3),
            'ncf' => $ncf,
            'sequence' => (int) preg_replace('/\D+/', '', substr($ncf, 3)),
            'issued_at' => $issuedAt,
            'customer_name' => 'Cliente de Prueba',
            'subtotal' => 100.00,
            'tax' => 18.00,
            'total' => 118.00,
            'currency' => 'DOP',
            'status' => 'issued',
        ]);
    }

    private function setupPosEnvironment(): array
    {
        $company = Company::create([
            'legal_name' => 'PEGUERO GAS SRL',
            'trade_name' => 'PEGUERO GAS',
            'tax_id' => '131090257',
            'address' => 'Sabana de la Mar',
            'phone' => '809-702-8683',
            'email' => 'peguerogas@peguerogas.com',
        ]);
        $template = InvoiceTemplate::create([
            'company_id' => $company->id,
            'code' => 'a4_classic',
            'name' => 'A4 Clásica',
            'description' => 'Diseño clásico para respaldo contable.',
            'paper_size' => 'A4',
            'show_qr' => true,
            'show_tax_breakdown' => true,
            'primary_color' => '#111827',
            'accent_color' => '#2563eb',
            'active' => true,
        ]);
        $company->update(['selected_invoice_template_id' => $template->id]);
        $station = Station::create([
            'company_id' => $company->id,
            'code' => 'EST-01',
            'name' => 'Estación Central',
            'sale_price_per_gallon' => 137.20,
            'sale_tax_rate' => 18,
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
        $user = User::factory()->create([
            'company_id' => $company->id,
            'station_id' => $station->id,
            'role' => 'owner',
            'active' => true,
            'must_change_password' => false,
        ]);
        InventoryMovement::create([
            'station_id' => $station->id,
            'tank_id' => $tank->id,
            'user_id' => $user->id,
            'type' => 'purchase_receipt',
            'quantity_gallons' => 3000,
            'unit_cost' => 95,
            'idempotency_key' => 'test-open-'.uniqid(),
        ]);

        return [$user, $station, $tank, $dispenser, $company];
    }
}
