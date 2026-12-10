<?php

namespace Tests\Feature;

use App\Models\CommercialPlan;
use App\Models\Company;
use App\Models\License;
use App\Models\LicenseAssignment;
use App\Models\Station;
use App\Models\User;
use App\Services\LicenseService;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserManualAndLicenseIndicatorTest extends TestCase
{
    use RefreshDatabase;

    public function test_license_health_calculates_correct_colors_and_days(): void
    {
        $company = Company::create(['legal_name' => 'Estación Sol', 'trade_name' => 'Sol GLP']);
        $service = app(LicenseService::class);

        // Sin licencia
        $health = $service->getCompanyLicenseHealth($company);
        $this->assertFalse($health['has_license']);
        $this->assertSame(0, $health['days_remaining']);

        // Licencia óptima (> 15 días, verde)
        $license = License::create([
            'company_id' => $company->id,
            'name' => 'Licencia Anual Pro',
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDays(30),
            'max_users' => 5,
            'max_stations' => 2,
            'status' => 'active',
        ]);

        $health = $service->getCompanyLicenseHealth($company);
        $this->assertTrue($health['has_license']);
        $this->assertSame('optimal', $health['status']);
        $this->assertSame('emerald', $health['color']);
        $this->assertStringContainsString('bg-emerald-500', $health['dot_class']);
        $this->assertGreaterThanOrEqual(29, $health['days_remaining']);
        $this->assertGreaterThan(0, $health['progress_percent']);
        $this->assertLessThan(56.55, $health['dash_offset']);

        // Licencia de advertencia (6-15 días, amarillo/ámbar)
        $license->update(['ends_at' => now()->addDays(10)]);
        $health = $service->getCompanyLicenseHealth($company);
        $this->assertSame('warning', $health['status']);
        $this->assertSame('amber', $health['color']);
        $this->assertStringContainsString('bg-amber-500', $health['dot_class']);

        // Licencia crítica (1-5 días, rojo)
        $license->update(['ends_at' => now()->addDays(3)]);
        $health = $service->getCompanyLicenseHealth($company);
        $this->assertSame('critical', $health['status']);
        $this->assertSame('rose', $health['color']);
        $this->assertStringContainsString('bg-rose-500', $health['dot_class']);

        // Licencia vencida (círculo se queda completamente vacío al vencer)
        $license->update(['ends_at' => now()->subDay(), 'status' => 'expired']);
        $health = $service->getCompanyLicenseHealth($company);
        $this->assertSame('expired', $health['status']);
        $this->assertSame(0, $health['days_remaining']);
        $this->assertTrue($health['is_expired']);
        $this->assertSame(0.0, (float) $health['progress_percent']);
        $this->assertSame(56.55, (float) $health['dash_offset']);

        // Si el cliente renueva y paga: la licencia se reactiva y el círculo vuelve a llenarse en verde
        $license->update([
            'status' => 'active',
            'starts_at' => now(),
            'ends_at' => now()->addYear(),
        ]);
        $health = $service->getCompanyLicenseHealth($company);
        $this->assertSame('optimal', $health['status']);
        $this->assertSame('emerald', $health['color']);
        $this->assertFalse($health['is_expired']);
        $this->assertGreaterThanOrEqual(364, $health['days_remaining']);
        $this->assertGreaterThanOrEqual(99.0, (float) $health['progress_percent']);
    }

    public function test_navbar_displays_license_indicator_and_user_manual_link(): void
    {
        $this->seed(AccessControlSeeder::class);
        config()->set('security.mfa.required', false);

        $company = Company::create(['legal_name' => 'Gas Caribe']);
        $station = Station::create(['company_id' => $company->id, 'code' => 'GC1', 'name' => 'Estación Caribe']);
        $user = User::factory()->create([
            'company_id' => $company->id,
            'station_id' => $station->id,
            'role' => 'cashier',
            'active' => true,
            'must_change_password' => false,
        ]);

        $license = License::create([
            'company_id' => $company->id,
            'name' => 'Plan Estación 2026',
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDays(25),
            'max_users' => 5,
            'max_stations' => 1,
            'status' => 'active',
        ]);

        LicenseAssignment::create([
            'license_id' => $license->id,
            'user_id' => $user->id,
            'status' => 'active',
            'activated_at' => now(),
            'expires_at' => $license->ends_at,
        ]);

        $response = $this->actingAs($user)->get(route('dashboard'));
        $response->assertOk();

        // Verifica que se renderiza el indicador de licencia y su círculo de progreso dinámico
        $response->assertSee('id="license-menu-button"', false);
        $response->assertSee('id="license-popover"', false);
        $response->assertSee('id="license-progress-circle"', false);
        $response->assertSee('stroke-dasharray="56.55"', false);
        $response->assertSee('Renueva en');
        $response->assertSee('border-emerald-400');
        $response->assertSee('días');
        $response->assertSee('bg-emerald-500');

        // Verifica que el enlace a Manual de usuario aparece en el menú de perfil
        $response->assertSee(route('user-manual.index'), false);
        $response->assertSee('Manual de usuario');
    }

    public function test_expired_license_shows_renewal_notice_on_login(): void
    {
        $this->seed(AccessControlSeeder::class);
        $company = Company::create(['legal_name' => 'GLP Express', 'trade_name' => 'Express Gas']);
        $station = Station::create(['company_id' => $company->id, 'code' => 'EXP', 'name' => 'Estación Express']);
        $user = User::factory()->create([
            'email' => 'operador@glpexpress.do',
            'company_id' => $company->id,
            'station_id' => $station->id,
            'role' => 'cashier',
            'active' => true,
            'must_change_password' => false,
        ]);

        // Expirar la licencia automática del factory
        License::where('company_id', $company->id)->update([
            'name' => 'Plan Vencido',
            'starts_at' => now()->subMonths(2),
            'ends_at' => now()->subDay(),
            'status' => 'expired',
        ]);
        LicenseAssignment::where('user_id', $user->id)->update([
            'expires_at' => now()->subDay(),
        ]);

        $response = $this->from(route('login'))->post(route('login.store'), [
            'email' => 'operador@glpexpress.do',
            'password' => 'password',
            'access_type' => 'tenant',
        ]);

        $response->assertRedirect(route('login'));
        $response->assertSessionHas('license_expired_notice');
        $this->assertGuest();

        // Al cargar la vista de login, se ve el panel de renovación
        $loginView = $this->get(route('login'));
        $loginView->assertOk();
        $loginView->assertSee('Licencia vencida · Renovación requerida');
        $loginView->assertSee('GLP Express');
        $loginView->assertSee('Ver planes y renovar');
    }

    public function test_user_manual_page_renders_successfully(): void
    {
        $this->seed(AccessControlSeeder::class);
        config()->set('security.mfa.required', false);

        $company = Company::create(['legal_name' => 'Estación Central']);
        $station = Station::create(['company_id' => $company->id, 'code' => 'CEN', 'name' => 'Central GLP']);
        $user = User::factory()->create([
            'company_id' => $company->id,
            'station_id' => $station->id,
            'role' => 'admin',
            'active' => true,
            'must_change_password' => false,
        ]);

        $license = License::create([
            'company_id' => $company->id,
            'name' => 'Plan Anual',
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDays(20),
            'max_users' => 10,
            'max_stations' => 2,
            'status' => 'active',
        ]);

        LicenseAssignment::create([
            'license_id' => $license->id,
            'user_id' => $user->id,
            'status' => 'active',
            'activated_at' => now(),
            'expires_at' => $license->ends_at,
        ]);

        $response = $this->actingAs($user)->get(route('user-manual.index'));
        $response->assertOk();

        // Verificar secciones clave del manual
        $response->assertSee('Manual de Usuario Interactivo');
        $response->assertSee('manual-search-input', false);
        $response->assertSee('Punto de Venta y Ventas');
        $response->assertSee('Turnos y Cuadre de Caja');
        $response->assertSee('Inventario y Tanques');
        $response->assertSee('Dispensadores y Precios');
        $response->assertSee('Compras y Proveedores');
        $response->assertSee('Facturación Fiscal y DGII');
        $response->assertSee('Mantenimiento Preventivo');
        $response->assertSee('Preguntas Frecuentes de Operación');
    }

    public function test_license_indicator_renders_ecf_plan_count_and_popover(): void
    {
        $this->seed(AccessControlSeeder::class);
        config()->set('security.mfa.required', false);

        $company = Company::create(['legal_name' => 'Estación Santiago SRL', 'trade_name' => 'Santiago Gas']);
        $station = Station::create(['company_id' => $company->id, 'code' => 'STG', 'name' => 'Santiago GLP']);
        $user = User::factory()->create([
            'company_id' => $company->id,
            'station_id' => $station->id,
            'role' => 'admin',
            'active' => true,
            'must_change_password' => false,
        ]);

        $company->licenses()->delete();

        $license = License::create([
            'company_id' => $company->id,
            'name' => 'Plan Estándar 100',
            'starts_at' => now()->subDays(5),
            'ends_at' => now()->addDays(25),
            'max_users' => 5,
            'max_stations' => 2,
            'max_fiscal_invoices' => 100,
            'hard_max_fiscal_invoices' => 300,
            'fiscal_cycle_starts_at' => now()->subDays(5),
            'status' => 'active',
        ]);

        LicenseAssignment::create([
            'license_id' => $license->id,
            'user_id' => $user->id,
            'status' => 'active',
            'activated_at' => now(),
            'expires_at' => $license->ends_at,
        ]);

        \App\Models\Invoice::create([
            'company_id' => $company->id,
            'public_token' => (string) \Illuminate\Support\Str::uuid(),
            'verification_signature' => hash('sha256', 'E31000000001'),
            'ncf' => 'E31000000001',
            'sequence' => 1,
            'document_type' => 'E31',
            'currency' => 'DOP',
            'customer_name' => 'Cliente Test',
            'issued_at' => now()->subHour(),
            'subtotal' => 500,
            'tax' => 90,
            'total' => 590,
            'status' => 'issued',
        ]);

        $response = $this->actingAs($user)->get(route('dashboard'));
        $response->assertOk();
        $response->assertSee('1/100 e-CF');
        $response->assertSee('e-CF del Plan (DGII):');
        $response->assertSee('Disponibles:');
        $response->assertSee('99');
        $response->assertSee('style="width: 1%"', false);

        // Al renovar la licencia, el ciclo se reinicia a 0 e-CF consumidos
        $license->update([
            'ends_at' => now()->addDays(30),
            'fiscal_cycle_starts_at' => now(),
        ]);

        $renewedResponse = $this->actingAs($user)->get(route('dashboard'));
        $renewedResponse->assertOk();
        $renewedResponse->assertSee('0/100 e-CF');
        $renewedResponse->assertSee('100');
    }
}
