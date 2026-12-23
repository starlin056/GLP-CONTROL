<?php

namespace Tests\Feature;

use App\Models\CashShift;
use App\Models\Company;
use App\Models\CompanyMonthlyInvoiceRecipient;
use App\Models\Dispenser;
use App\Models\EcfDocument;
use App\Models\Invoice;
use App\Models\InvoiceTemplate;
use App\Models\MonthlyInvoiceDispatchLog;
use App\Models\Role;
use App\Models\Sale;
use App\Models\Station;
use App\Models\Tank;
use App\Models\User;
use App\Notifications\InvoiceExportMailNotification;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class MonthlyInvoiceAutoEmailTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('security.mfa.required', false);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * @return array{0: User, 1: Station, 2: Tank, 3: Dispenser, 4: Company}
     */
    private function setupTenant(string $name = 'Peguero Gas SRL', string $rnc = '131090257'): array
    {
        $this->seed(\Database\Seeders\AccessControlSeeder::class);
        $ownerRole = Role::where('slug', 'owner')->firstOrFail();

        $company = Company::create([
            'legal_name' => $name,
            'trade_name' => $name,
            'tax_id' => $rnc,
            'email' => 'facturacion@peguerogas.com',
            'active' => true,
            'monthly_auto_send_enabled' => true,
            'monthly_auto_send_package' => 'zip_excel',
            'monthly_auto_send_window_start' => '01:00',
            'monthly_auto_send_window_end' => '05:00',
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
            'code' => 'EST-'.Str::upper(Str::random(4)),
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
            'role_id' => $ownerRole->id,
            'role' => 'owner',
            'active' => true,
            'must_change_password' => false,
        ]);

        return [$owner, $station, $tank, $dispenser, $company];
    }

    private function createInvoice(
        Company $company,
        Station $station,
        Tank $tank,
        Dispenser $dispenser,
        User $user,
        string $ncf,
        string $issuedAt,
        float $total = 1500.00
    ): Invoice {
        $invoice = Invoice::create([
            'company_id' => $company->id,
            'station_id' => $station->id,
            'invoice_template_id' => $company->selected_invoice_template_id,
            'public_token' => (string) Str::uuid(),
            'verification_signature' => hash('sha256', $ncf.'-'.Str::random(8)),
            'document_type' => substr($ncf, 0, 3),
            'ncf' => $ncf,
            'sequence' => (int) preg_replace('/\D+/', '', substr($ncf, 3)),
            'issued_at' => $issuedAt,
            'customer_name' => 'Cliente Mensual',
            'customer_type' => 'consumer',
            'payment_condition' => 'cash',
            'subtotal' => $total,
            'tax' => 0,
            'total' => $total,
            'currency' => 'DOP',
            'status' => 'issued',
            'issued_by' => $user->id,
        ]);

        $invoice->items()->create([
            'description' => 'GLP Propano',
            'quantity' => 10,
            'unit_code' => '43',
            'good_or_service' => 1,
            'unit_price' => round($total / 10, 4),
            'tax_rate' => 0,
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
            'sale_number' => 'VTA-'.Str::upper(Str::random(6)),
            'idempotency_key' => 'sale-'.Str::uuid(),
            'gallons' => 10,
            'unit_price' => round($total / 10, 4),
            'subtotal' => $total,
            'tax_rate' => 0,
            'tax' => 0,
            'total' => $total,
            'cost_per_gallon' => 95,
            'total_cost' => 950,
            'payment_method' => 'cash',
            'customer_name' => 'Cliente Mensual',
            'customer_type' => 'consumer',
            'status' => 'completed',
            'sold_at' => $issuedAt,
        ]);

        EcfDocument::create([
            'company_id' => $company->id,
            'invoice_id' => $invoice->id,
            'environment' => 'eCF',
            'document_type' => substr($ncf, 0, 3),
            'encf' => $ncf,
            'status' => 'accepted',
            'security_code' => 'ABC123',
            'dgii_track_id' => 'TRK-'.Str::random(8),
        ]);

        return $invoice;
    }

    public function test_manual_email_export_saves_recipients_automatically_and_supports_recipient_management(): void
    {
        Storage::fake('local');
        Notification::fake();

        config([
            'mail.from.address' => 'info@peguerogas.com',
            'mail.from.name' => 'Peguero Gas · GLP Control',
        ]);

        [$owner, $station, $tank, $dispenser, $company] = $this->setupTenant();
        [$otherOwner, , , , $otherCompany] = $this->setupTenant('Otra Estacion SRL', '131090258');

        $this->createInvoice($company, $station, $tank, $dispenser, $owner, 'E320000000001', '2026-01-15 10:00:00');

        // 1. Envío manual desde /exportar-facturas guarda automáticamente ambos correos
        $this->actingAs($owner)->postJson(route('invoice-exports.email'), [
            'date_from' => '2026-01-01',
            'date_to' => '2026-01-31',
            'email_package' => 'zip_excel',
            'recipient_email' => 'contabilidad@peguerogas.com, gerencia@peguerogas.com',
            'save_recipients' => true,
        ])->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('saved_recipients.0', 'contabilidad@peguerogas.com')
            ->assertJsonPath('saved_recipients.1', 'gerencia@peguerogas.com');

        $this->assertDatabaseHas('company_monthly_invoice_recipients', [
            'company_id' => $company->id,
            'email' => 'contabilidad@peguerogas.com',
            'active' => true,
        ]);
        $this->assertDatabaseHas('company_monthly_invoice_recipients', [
            'company_id' => $company->id,
            'email' => 'gerencia@peguerogas.com',
            'active' => true,
        ]);

        // 2. La página precarga los correos guardados y muestra el remitente oficial info@peguerogas.com
        $page = $this->actingAs($owner)->get(route('invoice-exports.index'));
        $page->assertOk();
        $page->assertSee('info@peguerogas.com');
        $page->assertSee('contabilidad@peguerogas.com');
        $page->assertSee('gerencia@peguerogas.com');

        // 3. Agregar nuevo destinatario, pausarlo, cambiar configuración y aislar por empresa
        $this->actingAs($owner)->post(route('invoice-exports.recipients.store'), [
            'email' => 'auditoria@peguerogas.com',
            'label' => 'Auditoría Externa',
        ])->assertRedirect();

        $auditoria = CompanyMonthlyInvoiceRecipient::where('company_id', $company->id)
            ->where('email', 'auditoria@peguerogas.com')
            ->firstOrFail();

        // Otra empresa no puede modificar ni eliminar destinatarios ajenos
        $this->actingAs($otherOwner)
            ->patch(route('invoice-exports.recipients.toggle', $auditoria))
            ->assertNotFound();
        $this->actingAs($otherOwner)
            ->delete(route('invoice-exports.recipients.destroy', $auditoria))
            ->assertNotFound();

        // Pausar y luego eliminar propio
        $this->actingAs($owner)
            ->patch(route('invoice-exports.recipients.toggle', $auditoria))
            ->assertRedirect();
        $this->assertFalse($auditoria->fresh()->active);

        $this->actingAs($owner)
            ->delete(route('invoice-exports.recipients.destroy', $auditoria))
            ->assertRedirect();
        $this->assertDatabaseMissing('company_monthly_invoice_recipients', ['id' => $auditoria->id]);

        // Actualizar configuración mensual
        $this->actingAs($owner)->post(route('invoice-exports.schedule.update'), [
            'monthly_auto_send_enabled' => '1',
            'monthly_auto_send_package' => 'zip_excel',
            'monthly_auto_send_note' => 'Cierre fiscal mensual Peguero Gas',
        ])->assertRedirect();

        $company->refresh();
        $this->assertTrue($company->monthly_auto_send_enabled);
        $this->assertSame('zip_excel', $company->monthly_auto_send_package);
        $this->assertSame('01:00', $company->monthly_auto_send_window_start);
        $this->assertSame('05:00', $company->monthly_auto_send_window_end);
        $this->assertSame('Cierre fiscal mensual Peguero Gas', $company->monthly_auto_send_note);
        $this->assertNotEquals($otherCompany->id, $company->id);
    }

    public function test_monthly_command_enforces_day_one_01_to_05_am_window_is_idempotent_and_attaches_files(): void
    {
        Storage::fake('local');
        Notification::fake();

        config(['mail.from.address' => 'info@peguerogas.com']);

        [$owner, $station, $tank, $dispenser, $company] = $this->setupTenant();
        $this->createInvoice($company, $station, $tank, $dispenser, $owner, 'E310000000101', '2026-01-10 09:00:00', 2400.00);
        $this->createInvoice($company, $station, $tank, $dispenser, $owner, 'E320000000102', '2026-01-25 14:30:00', 1100.00);

        CompanyMonthlyInvoiceRecipient::create([
            'company_id' => $company->id,
            'email' => 'contabilidad@peguerogas.com',
            'label' => 'Contabilidad',
            'active' => true,
            'source' => 'manual_send',
        ]);
        CompanyMonthlyInvoiceRecipient::create([
            'company_id' => $company->id,
            'email' => 'gerencia@peguerogas.com',
            'label' => 'Gerencia',
            'active' => true,
            'source' => 'manual_send',
        ]);
        CompanyMonthlyInvoiceRecipient::create([
            'company_id' => $company->id,
            'email' => 'pausado@peguerogas.com',
            'active' => false,
            'source' => 'settings',
        ]);

        // 1. Fuera de horario (Día 1 a las 08:30 AM RD) -> NO envía
        Carbon::setTestNow(Carbon::create(2026, 2, 1, 8, 30, 0, 'America/Santo_Domingo'));
        Artisan::call('invoices:send-monthly-exports');
        Notification::assertNothingSent();

        // 2. Día 2 a las 02:00 AM RD -> NO envía
        Carbon::setTestNow(Carbon::create(2026, 2, 2, 2, 0, 0, 'America/Santo_Domingo'));
        Artisan::call('invoices:send-monthly-exports');
        Notification::assertNothingSent();

        // 3. Día 1 a las 01:30 AM RD -> SÍ envía facturas de enero 2026 con adjunto a ambos activos (y NO al pausado)
        Carbon::setTestNow(Carbon::create(2026, 2, 1, 1, 30, 0, 'America/Santo_Domingo'));
        $exitCode = Artisan::call('invoices:send-monthly-exports');
        $this->assertSame(0, $exitCode);

        Notification::assertSentOnDemandTimes(InvoiceExportMailNotification::class, 2);

        foreach (['contabilidad@peguerogas.com', 'gerencia@peguerogas.com'] as $expectedEmail) {
            Notification::assertSentOnDemand(
                InvoiceExportMailNotification::class,
                static function (InvoiceExportMailNotification $notification, array $channels, AnonymousNotifiable $notifiable) use ($expectedEmail): bool {
                    if (($notifiable->routes['mail'] ?? null) !== $expectedEmail) {
                        return false;
                    }
                    $mail = $notification->toMail($notifiable);

                    return count($mail->attachments) === 2
                        && $notification->signedLinkDays === 15
                        && (int) ($notification->summary['total_count'] ?? 0) === 2;
                }
            );
        }

        $log = MonthlyInvoiceDispatchLog::where('company_id', $company->id)
            ->where('period_month', '2026-01')
            ->firstOrFail();

        $this->assertSame(MonthlyInvoiceDispatchLog::STATUS_SENT, $log->status);
        $this->assertSame(2, $log->total_invoices);
        $this->assertSame('attachment', $log->delivery_mode);
        $this->assertEqualsCanonicalizing(['contabilidad@peguerogas.com', 'gerencia@peguerogas.com'], $log->delivered_recipients_json);

        // 4. Idempotencia: segunda corrida dentro de la misma ventana (02:00 AM) NO vuelve a enviar
        Carbon::setTestNow(Carbon::create(2026, 2, 1, 2, 0, 0, 'America/Santo_Domingo'));
        Artisan::call('invoices:send-monthly-exports');
        Notification::assertSentOnDemandTimes(InvoiceExportMailNotification::class, 2);
    }

    public function test_partial_delivery_retries_only_failed_recipient_within_window(): void
    {
        Storage::fake('local');
        Notification::fake();

        [$owner, $station, $tank, $dispenser, $company] = $this->setupTenant();
        $this->createInvoice($company, $station, $tank, $dispenser, $owner, 'E320000000301', '2026-01-12 11:00:00', 950.00);

        CompanyMonthlyInvoiceRecipient::create([
            'company_id' => $company->id,
            'email' => 'ok@peguerogas.com',
            'active' => true,
            'source' => 'manual_send',
        ]);
        CompanyMonthlyInvoiceRecipient::create([
            'company_id' => $company->id,
            'email' => 'reintento@peguerogas.com',
            'active' => true,
            'source' => 'manual_send',
        ]);

        // Simular que el ciclo de las 01:05 entregó a ok@peguerogas.com y falló reintento@peguerogas.com
        MonthlyInvoiceDispatchLog::create([
            'company_id' => $company->id,
            'period_month' => '2026-01',
            'status' => MonthlyInvoiceDispatchLog::STATUS_PARTIAL,
            'package' => 'zip_excel',
            'recipients_json' => ['ok@peguerogas.com', 'reintento@peguerogas.com'],
            'delivered_recipients_json' => ['ok@peguerogas.com'],
            'failed_recipients_json' => ['reintento@peguerogas.com'],
            'attempts' => 1,
            'started_at' => Carbon::create(2026, 2, 1, 1, 5, 0, 'America/Santo_Domingo'),
        ]);

        // Ciclo de las 02:05 AM debe reintentar SOLO a reintento@peguerogas.com
        Carbon::setTestNow(Carbon::create(2026, 2, 1, 2, 5, 0, 'America/Santo_Domingo'));
        Artisan::call('invoices:send-monthly-exports');

        Notification::assertSentOnDemandTimes(InvoiceExportMailNotification::class, 1);
        Notification::assertSentOnDemand(
            InvoiceExportMailNotification::class,
            static fn ($n, $ch, AnonymousNotifiable $notifiable): bool => ($notifiable->routes['mail'] ?? null) === 'reintento@peguerogas.com'
        );

        $log = MonthlyInvoiceDispatchLog::where('company_id', $company->id)
            ->where('period_month', '2026-01')
            ->firstOrFail();

        $this->assertSame(MonthlyInvoiceDispatchLog::STATUS_SENT, $log->status);
        $this->assertSame(2, $log->attempts);
        $this->assertEqualsCanonicalizing(['ok@peguerogas.com', 'reintento@peguerogas.com'], $log->delivered_recipients_json);
        $this->assertSame([], $log->failed_recipients_json);
    }
}
