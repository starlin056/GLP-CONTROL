<?php

namespace Tests\Feature;

use App\Models\CommercialPlan;
use App\Models\Company;
use App\Models\License;
use App\Models\LicenseAssignment;
use App\Models\Station;
use App\Models\User;
use App\Services\LicenseService;
use App\Services\Payments\OrderActivationService;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LicenseRenewalAndPaymentWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlSeeder::class);
        config()->set('security.mfa.required', false);
        \App\Models\PaymentSetting::query()->delete();
        \App\Models\PaymentSetting::create([
            'bank_transfer_enabled' => true,
            'bank_name' => 'Banco Popular Dominicano',
            'account_holder' => 'Pedro Starlin Ureña Cruz',
            'account_type' => 'Cuenta Corriente',
            'account_number' => '808883540',
            'identity' => 'Pedro Starlin Ureña Cruz',
            'phone' => '829-943-7780',
            'email' => 'starlin056@gmail.com',
            'instructions' => 'Transfiera el monto exacto y adjunte el comprobante.',
        ]);
    }

    public function test_license_health_flags_should_notify_renewal_when_3_days_or_fewer(): void
    {
        $company = Company::create(['legal_name' => 'GLP Central SRL', 'trade_name' => 'Central Gas']);
        $service = app(LicenseService::class);

        // Licencia con 10 días restantes: NO debe notificar renovación urgente
        $license = License::create([
            'company_id' => $company->id,
            'name' => 'Plan Estación',
            'starts_at' => now()->subDays(20),
            'ends_at' => now()->addDays(10),
            'max_users' => 5,
            'status' => 'active',
        ]);

        $health = $service->getCompanyLicenseHealth($company);
        $this->assertFalse($health['should_notify_renewal']);

        // Licencia con 3 días restantes: DEBE notificar renovación urgente
        $license->update(['ends_at' => now()->addDays(3)]);
        $health = $service->getCompanyLicenseHealth($company);
        $this->assertTrue($health['should_notify_renewal']);
        $this->assertStringContainsString('3 días', $health['renewal_warning_message']);

        // Licencia con 1 día restante: DEBE notificar renovación urgente
        $license->update(['ends_at' => now()->addDay()]);
        $health = $service->getCompanyLicenseHealth($company);
        $this->assertTrue($health['should_notify_renewal']);
    }

    public function test_persistent_warning_banner_appears_in_app_when_license_expires_in_3_days_or_fewer(): void
    {
        $company = Company::create(['legal_name' => 'Estación Caribe']);
        $station = Station::create(['company_id' => $company->id, 'code' => 'CAR-01', 'name' => 'Caribe Gas']);
        $admin = User::factory()->create([
            'company_id' => $company->id,
            'station_id' => $station->id,
            'role' => 'admin',
            'active' => true,
            'must_change_password' => false,
        ]);

        // Ajustar la licencia automática del factory a 2 días restantes
        License::where('company_id', $company->id)->update([
            'name' => 'Plan Esencial',
            'starts_at' => now()->subDays(27),
            'ends_at' => now()->addDays(2),
            'status' => 'active',
        ]);

        LicenseAssignment::where('user_id', $admin->id)->update([
            'expires_at' => now()->addDays(2),
        ]);

        $response = $this->actingAs($admin)->get(route('dashboard'));
        $response->assertOk();
        $response->assertSee('Aviso de Licencia:');
        $response->assertSee('Pagar Licencia Ahora');
        $response->assertSee(route('license.pay'));
    }

    public function test_login_fails_with_exact_inactive_license_message_and_signed_renewal_link(): void
    {
        $company = Company::create(['legal_name' => 'Gas del Cibao', 'trade_name' => 'Cibao GLP']);
        $station = Station::create(['company_id' => $company->id, 'code' => 'CIB-01', 'name' => 'Estación Cibao']);
        $user = User::factory()->create([
            'email' => 'gerente@cibaoglp.do',
            'password' => Hash::make('ClaveSegura-2026!'),
            'company_id' => $company->id,
            'station_id' => $station->id,
            'role' => 'admin',
            'active' => true,
            'must_change_password' => false,
        ]);

        $plan = CommercialPlan::where('code', 'esencial')->first() ?? CommercialPlan::first();

        // Expirar la licencia automática del factory
        License::where('company_id', $company->id)->update([
            'commercial_plan_id' => $plan->id,
            'name' => 'Plan Cibao',
            'starts_at' => now()->subMonths(2),
            'ends_at' => now()->subDays(2),
            'status' => 'expired',
        ]);

        LicenseAssignment::where('user_id', $user->id)->update([
            'expires_at' => now()->subDays(2),
        ]);

        $response = $this->from(route('login'))->post(route('login.store'), [
            'email' => 'gerente@cibaoglp.do',
            'password' => 'ClaveSegura-2026!',
            'access_type' => 'tenant',
        ]);

        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors(['email' => 'La cuenta está inactiva por licencia.']);
        $response->assertSessionHas('license_expired_notice');

        $notice = session('license_expired_notice');
        $this->assertNotEmpty($notice['renewal_url']);
        $this->assertSame('Gas del Cibao', $notice['company_name']);

        // La vista de login muestra el mensaje exacto y el botón para renovar
        $loginView = $this->get(route('login'));
        $loginView->assertOk();
        $loginView->assertSee('La cuenta está inactiva por licencia.');
        $loginView->assertSee('Renovar Licencia y Transferir');

        // Acceder a la URL firmada de renovación carga la pantalla Pagar Licencia
        $renewalView = $this->get($notice['renewal_url']);
        $renewalView->assertOk();
        $renewalView->assertSee('Pagar y Renovar Licencia');
        $renewalView->assertSee('Banco Popular Dominicano');
        $renewalView->assertSee('808883540');
        $renewalView->assertSee('Pedro Starlin Ureña Cruz');
    }

    public function test_renewal_page_displays_official_banco_popular_details_and_contact_info(): void
    {
        $company = Company::create(['legal_name' => 'Estación del Sol', 'trade_name' => 'Sol GLP']);
        $station = Station::create(['company_id' => $company->id, 'code' => 'SOL-01', 'name' => 'Sol Central']);
        $admin = User::factory()->create([
            'company_id' => $company->id,
            'station_id' => $station->id,
            'role' => 'admin',
            'active' => true,
            'must_change_password' => false,
        ]);

        $plan = CommercialPlan::where('code', 'esencial')->first() ?? CommercialPlan::first();

        License::where('company_id', $company->id)->update([
            'commercial_plan_id' => $plan->id,
            'name' => 'Plan Esencial Sol',
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDays(20),
            'status' => 'active',
        ]);

        $response = $this->actingAs($admin)->get(route('license.pay'));
        $response->assertOk();

        // Datos oficiales del Banco Popular Dominicano solicitados por el usuario
        $response->assertSee('Banco Popular Dominicano');
        $response->assertSee('Cuenta Corriente');
        $response->assertSee('808883540');
        $response->assertSee('Pedro Starlin Ureña Cruz');
        $response->assertSee('829-943-7780');
        $response->assertSee('starlin056@gmail.com');
        $response->assertSee('10%');
    }

    public function test_one_year_renewal_applies_10_percent_discount_in_pricing(): void
    {
        $company = Company::create(['legal_name' => 'Empresa Test Descuento']);
        $plan = CommercialPlan::where('code', 'esencial')->first() ?? CommercialPlan::first();
        $monthlyPrice = (float) $plan->price; // Ej. 3900.00
        $yearlySubtotal = $monthlyPrice * 12; // 46800.00
        $expectedDiscount = round($yearlySubtotal * 0.10, 2); // 4680.00
        $expectedTotal = round($yearlySubtotal - $expectedDiscount, 2); // 42120.00

        $station = Station::create(['company_id' => $company->id, 'code' => 'TEST-01', 'name' => 'Estación Test']);
        $admin = User::factory()->create([
            'company_id' => $company->id,
            'station_id' => $station->id,
            'role' => 'admin',
            'active' => true,
            'must_change_password' => false,
        ]);

        License::where('company_id', $company->id)->update([
            'commercial_plan_id' => $plan->id,
            'name' => 'Licencia Test',
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDays(5),
            'status' => 'active',
        ]);

        $response = $this->actingAs($admin)->get(route('license.pay'));
        $response->assertOk();
        $response->assertSee(number_format($expectedTotal, 2));
        $response->assertSee(number_format($expectedDiscount, 2));
    }

    public function test_client_can_submit_bank_transfer_receipt_for_one_year_renewal(): void
    {
        Storage::fake('local');

        $company = Company::create(['legal_name' => 'GLP Dominicana SRL']);
        $station = Station::create(['company_id' => $company->id, 'code' => 'DOM-01', 'name' => 'GLP Principal']);
        $admin = User::factory()->create([
            'company_id' => $company->id,
            'station_id' => $station->id,
            'role' => 'admin',
            'active' => true,
            'must_change_password' => false,
        ]);

        $plan = CommercialPlan::where('code', 'esencial')->first() ?? CommercialPlan::first();
        $monthlyPrice = (float) $plan->price;
        $yearlyTotal = round(($monthlyPrice * 12) * 0.90, 2);

        License::where('company_id', $company->id)->update([
            'commercial_plan_id' => $plan->id,
            'name' => 'Plan Esencial',
            'starts_at' => now()->subDays(28),
            'ends_at' => now()->addDays(2),
            'status' => 'active',
        ]);

        $file = UploadedFile::fake()->image('comprobante_banco_popular.png', 400, 300);

        $response = $this->actingAs($admin)->post(route('license.pay.submit'), [
            'renewal_period' => '1_year',
            'bank_name' => 'Banco Popular Dominicano',
            'account_holder' => 'Pedro Starlin Ureña Cruz',
            'reference' => 'BPD-REF-998877',
            'transferred_at' => now()->format('Y-m-d\TH:i'),
            'amount' => $yearlyTotal,
            'receipt' => $file,
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('status');

        $this->assertDatabaseHas('checkout_orders', [
            'company_id' => $company->id,
            'order_type' => 'renewal',
            'renewal_period' => '1_year',
            'payment_method' => 'bank_transfer',
            'status' => 'pending_review',
            'total' => $yearlyTotal,
            'days_to_add' => 365,
        ]);

        $this->assertDatabaseHas('bank_transfer_submissions', [
            'bank_name' => 'Banco Popular Dominicano',
            'reference' => 'BPD-REF-998877',
            'status' => 'pending',
        ]);
    }

    public function test_master_activation_extends_existing_license_by_365_days_for_annual_renewal(): void
    {
        Storage::fake('local');

        $master = User::factory()->create([
            'email' => 'master@glpcontrol.do',
            'password' => Hash::make('MasterSegura123!'),
            'is_master' => true,
            'active' => true,
            'must_change_password' => false,
        ]);

        $company = Company::create(['legal_name' => 'Estación Renovada SRL']);
        $station = Station::create(['company_id' => $company->id, 'code' => 'EST-REN', 'name' => 'Estación']);
        $user = User::factory()->create([
            'email' => 'cliente@estacionrenovada.do',
            'company_id' => $company->id,
            'station_id' => $station->id,
            'role' => 'admin',
            'active' => true,
            'must_change_password' => false,
        ]);

        $plan = CommercialPlan::where('code', 'esencial')->first() ?? CommercialPlan::first();
        $monthlyPrice = (float) $plan->price;
        $yearlyTotal = round(($monthlyPrice * 12) * 0.90, 2);

        $initialEndsAt = now()->addDays(2);
        License::where('company_id', $company->id)->update([
            'commercial_plan_id' => $plan->id,
            'name' => 'Licencia Activa',
            'starts_at' => now()->subDays(28),
            'ends_at' => $initialEndsAt,
            'status' => 'active',
        ]);
        $license = License::where('company_id', $company->id)->first();

        LicenseAssignment::where('user_id', $user->id)->update([
            'expires_at' => $initialEndsAt,
        ]);

        // Cliente envía comprobante por 1 año
        $file = UploadedFile::fake()->image('recibo_transferencia.png', 400, 300);
        $this->actingAs($user)->post(route('license.pay.submit'), [
            'renewal_period' => '1_year',
            'bank_name' => 'Banco Popular Dominicano',
            'account_holder' => 'Pedro Starlin Ureña Cruz',
            'reference' => 'TRANSF-100200',
            'transferred_at' => now()->format('Y-m-d\TH:i'),
            'amount' => $yearlyTotal,
            'receipt' => $file,
        ]);

        $order = \App\Models\CheckoutOrder::where('company_id', $company->id)->latest('id')->first();
        $this->assertNotNull($order);
        $this->assertSame('pending_review', $order->status);

        // Master aprueba la transferencia
        $activationService = app(OrderActivationService::class);
        $result = $activationService->activateBankTransfer($order, $master);

        $this->assertSame('activated', $result['order']->status);
        $license->refresh();

        // La fecha de vencimiento debe extenderse 365 días a partir de la fecha de vencimiento existente (no cortarla)
        $expectedNewEndsAt = $initialEndsAt->copy()->addDays(365);
        $this->assertEqualsWithDelta($expectedNewEndsAt->timestamp, $license->ends_at->timestamp, 120);
        $this->assertSame('active', $license->status);

        // Las asignaciones de usuario también se actualizan
        $assignment = LicenseAssignment::where('user_id', $user->id)->first();
        $this->assertEqualsWithDelta($expectedNewEndsAt->timestamp, $assignment->expires_at->timestamp, 120);
        $this->assertSame('active', $assignment->status);
    }
}
