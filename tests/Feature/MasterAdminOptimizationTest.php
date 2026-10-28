<?php

namespace Tests\Feature;

use App\Models\CommercialPlan;
use App\Models\Company;
use App\Models\License;
use App\Models\LicenseAssignment;
use App\Models\Role;
use App\Models\Station;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MasterAdminOptimizationTest extends TestCase
{
    use RefreshDatabase;

    private User $master;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlSeeder::class);
        config()->set('security.mfa.required', false);

        $this->master = User::factory()->create([
            'role' => 'master',
            'is_master' => true,
            'active' => true,
            'must_change_password' => false,
        ]);
    }

    public function test_master_dashboard_renders_performance_charts_and_metrics(): void
    {
        $company = Company::create(['legal_name' => 'Empresa Alfa', 'trade_name' => 'Alfa GLP']);
        $station = Station::create(['company_id' => $company->id, 'code' => 'ALF1', 'name' => 'Estación Alfa']);

        License::create([
            'company_id' => $company->id,
            'name' => 'Plan Anual Alfa',
            'starts_at' => now()->subMonths(2),
            'ends_at' => now()->addDays(12), // Próxima a vencer
            'max_users' => 10,
            'max_stations' => 2,
            'status' => 'active',
        ]);

        $response = $this->actingAs($this->master)->get(route('master.dashboard'));
        $response->assertOk();

        // Métricas clave del panel
        $response->assertSee('Empresas SaaS');
        $response->assertSee('Licencias Activas');
        $response->assertSee('Asientos en Uso');
        $response->assertSee('Total Recaudado');

        // Gráficos de rendimiento en SVG
        $response->assertSee('Rendimiento Histórico (Últimos 6 Meses)');
        $response->assertSee('Salud de Licencias');

        // Centro de operaciones y tabla de vencimientos
        $response->assertSee('Centro de Operaciones Rápidas');
        $response->assertSee('Vencimientos Críticos en los Próximos 30 Días');
        $response->assertSee('Alfa GLP');
        $response->assertSee('+30d');
        $response->assertSee('+1 Año');
    }

    public function test_master_can_quick_renew_license_by_preset(): void
    {
        $company = Company::create(['legal_name' => 'Empresa Beta', 'trade_name' => 'Beta GLP']);
        $station = Station::create(['company_id' => $company->id, 'code' => 'BET1', 'name' => 'Estación Beta']);
        $user = User::factory()->create([
            'company_id' => $company->id,
            'station_id' => $station->id,
            'role' => 'cashier',
            'active' => true,
        ]);

        $currentEndsAt = now()->addDays(10);
        $license = License::create([
            'company_id' => $company->id,
            'name' => 'Plan Beta',
            'starts_at' => now()->subMonths(1),
            'ends_at' => $currentEndsAt,
            'max_users' => 5,
            'max_stations' => 1,
            'status' => 'active',
        ]);

        $assignment = LicenseAssignment::create([
            'license_id' => $license->id,
            'user_id' => $user->id,
            'status' => 'active',
            'activated_at' => now()->subMonths(1),
            'expires_at' => $currentEndsAt,
        ]);

        // Renovación rápida por 1 año (+365 días sobre el vencimiento actual)
        $response = $this->actingAs($this->master)->post(route('master.licenses.quick-renew', $license), [
            'extension' => '1_year',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('status');

        $license->refresh();
        $assignment->refresh();

        $this->assertSame('active', $license->status);
        $this->assertEquals($currentEndsAt->copy()->addDays(365)->format('Y-m-d H:i'), $license->ends_at->format('Y-m-d H:i'));
        $this->assertEquals($license->ends_at->format('Y-m-d H:i'), $assignment->expires_at->format('Y-m-d H:i'));

        // Probar renovación de licencia ya vencida (+30 días desde hoy)
        $license->update([
            'status' => 'expired',
            'ends_at' => now()->subDays(5),
        ]);

        $response = $this->actingAs($this->master)->post(route('master.licenses.quick-renew', $license), [
            'extension' => '30_days',
        ]);

        $response->assertRedirect();
        $license->refresh();
        $this->assertSame('active', $license->status);
        $this->assertTrue($license->ends_at->isFuture());
        $this->assertGreaterThanOrEqual(29, now()->diffInDays($license->ends_at));
    }

    public function test_master_can_filter_and_search_licenses(): void
    {
        $comp1 = Company::create(['legal_name' => 'Empresa Delta SRL', 'trade_name' => 'Delta Gas', 'tax_id' => '131000111']);
        $comp2 = Company::create(['legal_name' => 'Empresa Omega SRL', 'trade_name' => 'Omega Gas', 'tax_id' => '131000222']);

        $lic1 = License::create([
            'company_id' => $comp1->id,
            'name' => 'Plan Delta Anual',
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDays(15), // Próxima a vencer
            'max_users' => 5,
            'status' => 'active',
        ]);

        $lic2 = License::create([
            'company_id' => $comp2->id,
            'name' => 'Plan Omega Extra',
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDays(300), // Lejana
            'max_users' => 10,
            'status' => 'active',
        ]);

        // Búsqueda por nombre de empresa
        $response = $this->actingAs($this->master)->get(route('master.licenses.index', ['search' => 'Delta']));
        $response->assertOk();
        $response->assertSee('Plan Delta Anual');
        $response->assertDontSee('Plan Omega Extra');

        // Búsqueda por RNC
        $responseRnc = $this->actingAs($this->master)->get(route('master.licenses.index', ['search' => '131000222']));
        $responseRnc->assertOk();
        $responseRnc->assertSee('Plan Omega Extra');
        $responseRnc->assertDontSee('Plan Delta Anual');

        // Filtro por próximas a vencer
        $responseExpiring = $this->actingAs($this->master)->get(route('master.licenses.index', ['status' => 'expiring_soon']));
        $responseExpiring->assertOk();
        $responseExpiring->assertSee('Plan Delta Anual');
        $responseExpiring->assertDontSee('Plan Omega Extra');
    }

    public function test_master_can_toggle_license_status_instantly(): void
    {
        $company = Company::create(['legal_name' => 'Empresa Gamma', 'trade_name' => 'Gamma GLP']);
        $license = License::create([
            'company_id' => $company->id,
            'name' => 'Plan Gamma',
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addMonths(6),
            'max_users' => 5,
            'status' => 'active',
        ]);

        // Suspender
        $response = $this->actingAs($this->master)->patch(route('master.licenses.toggle-status', $license));
        $response->assertRedirect();
        $license->refresh();
        $this->assertSame('suspended', $license->status);

        // Reactivar
        $response = $this->actingAs($this->master)->patch(route('master.licenses.toggle-status', $license));
        $response->assertRedirect();
        $license->refresh();
        $this->assertSame('active', $license->status);
    }

    public function test_master_can_assign_a_free_trial_of_another_plan(): void
    {
        $company = Company::create(['legal_name' => 'Empresa Trial', 'trade_name' => 'Trial GLP']);
        Station::create(['company_id' => $company->id, 'code' => 'TR1', 'name' => 'Principal']);
        $owner = User::factory()->create([
            'company_id' => $company->id,
            'role' => 'owner',
            'active' => true,
        ]);
        $current = CommercialPlan::create([
            'code' => 'esencial-test', 'name' => 'Esencial test', 'price' => 1500, 'currency' => 'DOP',
            'billing_period_days' => 30, 'max_users' => 3, 'max_stations' => 1, 'active' => true, 'sort_order' => 1,
        ]);
        $trial = CommercialPlan::create([
            'code' => 'profesional-test', 'name' => 'Profesional test', 'price' => 3500, 'currency' => 'DOP',
            'billing_period_days' => 30, 'max_users' => 10, 'max_stations' => 3, 'active' => true, 'sort_order' => 2,
        ]);
        $license = License::create([
            'company_id' => $company->id,
            'commercial_plan_id' => $current->id,
            'name' => 'Licencia trial',
            'starts_at' => now()->subMonth(),
            'ends_at' => now()->addYear(),
            'max_users' => 3,
            'max_stations' => 1,
            'status' => 'active',
        ]);
        LicenseAssignment::create([
            'license_id' => $license->id,
            'user_id' => $owner->id,
            'status' => 'active',
            'activated_at' => now()->subMonth(),
            'expires_at' => $license->ends_at,
            'assigned_by' => $this->master->id,
        ]);

        $response = $this->actingAs($this->master)->post(route('master.licenses.change-plan', $license), [
            'commercial_plan_id' => $trial->id,
            'access_mode' => 'trial',
            'trial_days' => 14,
            'reason' => 'Prueba gratis del plan profesional',
            'keep_user_ids' => [$owner->id],
        ]);

        $response->assertRedirect();
        $response->assertSessionHasNoErrors();
        $license->refresh();
        $this->assertSame($trial->id, $license->commercial_plan_id);
        $this->assertSame(10, $license->max_users);
        $this->assertTrue($license->ends_at->between(now()->addDays(13), now()->addDays(15)));
        $this->assertSame(0, \App\Models\Payment::count());
        $this->actingAs($this->master)->get(route('master.licenses.index'))->assertOk()->assertSee('Cambiar plan');
    }

    public function test_a_thirty_day_plan_activates_one_month_and_annual_billing_lasts_a_year(): void
    {
        $company = Company::create(['legal_name' => 'Empresa Mes', 'trade_name' => 'Mes GLP']);
        $plan = CommercialPlan::create([
            'code' => 'mes-test', 'name' => 'Plan mensual', 'price' => 1500, 'annual_price' => 15000, 'currency' => 'DOP',
            'billing_period_days' => 30, 'max_users' => 4, 'max_stations' => 1, 'max_fiscal_invoices' => 40,
            'extra_fiscal_invoice_price' => 1.5, 'active' => true, 'sort_order' => 1,
        ]);
        $starts = now()->startOfMinute();

        $this->actingAs($this->master)->post(route('master.licenses.store'), [
            'company_id' => $company->id,
            'commercial_plan_id' => $plan->id,
            'billing_cycle' => 'monthly',
            'name' => 'Licencia que no debe durar un año',
            'starts_at' => $starts->format('Y-m-d H:i:s'),
            'ends_at' => $starts->copy()->addYear()->format('Y-m-d H:i:s'),
            'max_users' => 99,
            'status' => 'active',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $monthly = License::where('company_id', $company->id)->firstOrFail();
        $this->assertSame(4, $monthly->max_users);
        $this->assertTrue($monthly->ends_at->between($starts->copy()->addDays(29), $starts->copy()->addDays(31)));

        $this->actingAs($this->master)->post(route('master.licenses.store'), [
            'company_id' => $company->id,
            'commercial_plan_id' => $plan->id,
            'billing_cycle' => 'annual',
            'name' => 'Licencia anual',
            'starts_at' => $starts->format('Y-m-d H:i:s'),
            'ends_at' => $starts->copy()->addDays(30)->format('Y-m-d H:i:s'),
            'max_users' => 4,
            'status' => 'active',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $annual = License::where('company_id', $company->id)->where('name', 'Licencia anual')->firstOrFail();
        $this->assertTrue($annual->ends_at->between($starts->copy()->addDays(364), $starts->copy()->addDays(366)));

        $this->actingAs($this->master)->post(route('master.licenses.quick-renew', $monthly), [
            'extension' => 'monthly',
        ])->assertRedirect();
        $monthly->refresh();
        $this->assertTrue($monthly->ends_at->between($starts->copy()->addDays(59), $starts->copy()->addDays(61)));

        $this->actingAs($this->master)->get(route('master.plans.index'))
            ->assertOk()
            ->assertSee('Precio mensual')
            ->assertSee('Precio anual')
            ->assertSee('Días del cobro mensual');
        $this->actingAs($this->master)->get(route('master.licenses.index'))
            ->assertOk()
            ->assertSee('+1 mes')
            ->assertSee('+1 año')
            ->assertSee('Cobro mensual desde hoy');

        $this->actingAs($this->master)->post(route('master.licenses.change-plan', $annual), [
            'commercial_plan_id' => $plan->id,
            'access_mode' => 'monthly',
            'reason' => 'Corregir la vigencia a cobro mensual',
            'keep_user_ids' => [],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $annual->refresh();
        $this->assertTrue($annual->ends_at->between(now()->addDays(29), now()->addDays(31)));
        $this->assertSame(0, \App\Models\Payment::count());
    }

    public function test_switching_to_monthly_reopens_a_thirty_day_window_instead_of_adding_a_year(): void
    {
        $company = Company::create(['legal_name' => 'Empresa Anual', 'trade_name' => 'Anual GLP']);
        $plan = CommercialPlan::create([
            'code' => 'anual-guardado', 'name' => 'Plan con duración anual guardada', 'price' => 2000, 'currency' => 'DOP',
            'billing_period_days' => 365, 'max_users' => 5, 'max_stations' => 1, 'active' => true, 'sort_order' => 3,
        ]);
        $license = License::create([
            'company_id' => $company->id,
            'commercial_plan_id' => $plan->id,
            'name' => 'Licencia de un año',
            'starts_at' => now()->subYear(),
            'ends_at' => now()->addYear(),
            'max_users' => 5,
            'max_stations' => 1,
            'status' => 'active',
        ]);

        $this->actingAs($this->master)->post(route('master.licenses.change-plan', $license), [
            'commercial_plan_id' => $plan->id,
            'access_mode' => 'monthly',
            'reason' => 'Pasar esta licencia a cobro mensual',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $license->refresh();
        $this->assertTrue($license->starts_at->greaterThan(now()->subMinute()));
        $this->assertTrue($license->ends_at->between(now()->addDays(29), now()->addDays(31)));
        $this->assertLessThan(32, $license->starts_at->diffInDays($license->ends_at));
        $this->assertSame(30, $plan->fresh()->monthlyDays());
    }
}
