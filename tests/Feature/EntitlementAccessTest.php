<?php

namespace Tests\Feature;

use App\Models\CommercialPlan;
use App\Models\Company;
use App\Models\CompanyModuleOverride;
use App\Models\License;
use App\Models\Station;
use App\Models\SystemModule;
use App\Models\User;
use App\Services\EffectiveAccessService;
use App\Services\LicenseService;
use App\Services\PlanChangeService;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class EntitlementAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlSeeder::class);
    }

    public function test_unconfigured_plan_includes_base_commercial_modules(): void
    {
        [$owner] = $this->tenant('owner');

        $this->assertTrue($owner->can('sales.view'));
        $this->assertTrue($owner->can('customers.view'));
        $this->assertTrue($owner->can('quotes.view'));
        $this->assertTrue($owner->can('receivables.view'));
        $this->actingAs($owner)->get(route('customers.index'))->assertOk();
        $this->actingAs($owner)->get(route('quotes.index'))->assertOk();
    }

    public function test_plan_without_module_denies_owner_and_direct_url(): void
    {
        [$owner, $company] = $this->tenant('owner');
        $this->configurePlan($company, ['sales']);

        $this->assertFalse($owner->fresh()->can('customers.view'));
        $this->actingAs($owner)->get(route('customers.index'))->assertForbidden();
    }

    public function test_enabled_module_still_requires_role_permission(): void
    {
        [$cashier, $company] = $this->tenant('cashier');
        $this->configurePlan($company, ['customers', 'sales']);

        $this->assertFalse($cashier->fresh()->can('customers.view'));
        $this->actingAs($cashier)->get(route('customers.index'))->assertForbidden();
    }

    public function test_owner_can_open_module_included_in_plan(): void
    {
        [$owner, $company] = $this->tenant('owner');
        $this->configurePlan($company, ['customers', 'sales']);

        $this->assertTrue($owner->fresh()->can('customers.view'));
        $this->actingAs($owner)->get(route('customers.index'))->assertOk();
    }

    public function test_quote_module_requires_customers_dependency(): void
    {
        [$owner, $company] = $this->tenant('owner');
        $this->configurePlan($company, ['quotes', 'sales']);

        $this->assertFalse(app(EffectiveAccessService::class)->allowsModule($owner->fresh(), 'quotes'));
    }

    public function test_deny_override_beats_plan_and_expired_grant_is_ignored(): void
    {
        [$owner, $company] = $this->tenant('owner');
        $this->configurePlan($company, ['sales', 'customers']);
        $module = SystemModule::where('key', 'customers')->firstOrFail();
        CompanyModuleOverride::create([
            'company_id' => $company->id,
            'system_module_id' => $module->id,
            'effect' => 'deny',
            'reason' => 'Suspensión temporal del módulo',
            'expires_at' => now()->addDay(),
        ]);
        $this->assertFalse($owner->fresh()->can('customers.view'));

        CompanyModuleOverride::query()->update(['expires_at' => now()->subMinute()]);
        $this->assertTrue($owner->fresh()->can('customers.view'));
    }

    public function test_license_payment_remains_available_when_company_module_is_absent(): void
    {
        [$owner, $company] = $this->tenant('admin');
        $this->configurePlan($company, ['sales']);

        $this->assertFalse($owner->fresh()->can('company.view'));
        $this->assertTrue($owner->fresh()->can('licensing.pay'));
    }

    public function test_user_and_station_caps_keep_a_deterministic_subset(): void
    {
        $company = Company::create(['legal_name' => 'Cupos']);
        $first = Station::create(['company_id' => $company->id, 'code' => 'A', 'name' => 'Primera']);
        $second = Station::create(['company_id' => $company->id, 'code' => 'B', 'name' => 'Segunda']);
        $owner = User::factory()->create(['company_id' => $company->id, 'station_id' => $first->id, 'role' => 'owner', 'last_login_at' => now()]);
        $cashier = User::factory()->create(['company_id' => $company->id, 'station_id' => $second->id, 'role' => 'cashier', 'last_login_at' => now()]);
        $license = License::where('company_id', $company->id)->firstOrFail();
        $license->update(['max_users' => 1, 'max_stations' => 1]);

        $service = app(LicenseService::class);
        $this->assertTrue($service->userHasAccess($owner->fresh()));
        $this->assertFalse($service->userHasAccess($cashier->fresh()));

        $license->update(['max_users' => 5]);
        $this->assertTrue($service->userHasAccess($owner->fresh()));
        $this->assertFalse($service->userHasAccess($cashier->fresh(['station'])));
    }

    public function test_manual_downgrade_revokes_extra_seats_without_deleting_users_or_charging(): void
    {
        [$owner, $company] = $this->tenant('owner');
        $cashier = User::factory()->create(['company_id' => $company->id, 'station_id' => $owner->station_id, 'role' => 'cashier']);
        $plan = CommercialPlan::create([
            'code' => 'cupo-1', 'name' => 'Cupo uno', 'price' => 100, 'currency' => 'DOP',
            'billing_period_days' => 30, 'max_users' => 1, 'max_stations' => 1,
            'max_fiscal_invoices' => 10, 'extra_fiscal_invoice_price' => 1, 'allow_overage' => false,
            'modules_configured' => false, 'active' => true, 'sort_order' => 80,
        ]);
        $master = User::factory()->create(['is_master' => true, 'active' => true, 'must_change_password' => false]);

        $event = app(PlanChangeService::class)->apply($master, $company, $plan, 'Reducción solicitada por la empresa', [$owner->id]);

        $this->assertDatabaseHas('users', ['id' => $cashier->id]);
        $this->assertDatabaseHas('license_user', ['user_id' => $cashier->id, 'status' => 'revoked']);
        $this->assertDatabaseHas('license_user', ['user_id' => $owner->id, 'status' => 'active']);
        $this->assertSame('manual_no_charge', \App\Models\CompanySubscription::where('company_id', $company->id)->firstOrFail()->billing_policy);
        $this->assertSame(0, \App\Models\Payment::count());
        app(PlanChangeService::class)->apply($master, $company, $plan, 'Reducción solicitada por la empresa', [$owner->id], [], 'plan-change-1');
        $event = app(PlanChangeService::class)->apply($master, $company, $plan, 'Reducción solicitada por la empresa', [$owner->id], [], 'plan-change-1');
        $this->assertSame(1, \App\Models\EntitlementEvent::where('idempotency_key', 'plan-change-1')->count());
        $this->assertNotNull($event->id);
    }

    private function tenant(string $role): array
    {
        $company = Company::create(['legal_name' => 'Empresa '.$role.' '.Str::random(4)]);
        $station = Station::create(['company_id' => $company->id, 'code' => strtoupper(substr($role, 0, 3)).random_int(10, 99), 'name' => 'Principal']);
        $user = User::factory()->create([
            'company_id' => $company->id,
            'station_id' => $station->id,
            'role' => $role,
            'active' => true,
            'must_change_password' => false,
        ]);

        return [$user, $company, $station];
    }

    private function configurePlan(Company $company, array $modules): CommercialPlan
    {
        $plan = CommercialPlan::create([
            'code' => 'plan-'.Str::lower(Str::random(8)),
            'name' => 'Plan configurado',
            'price' => 1000,
            'currency' => 'DOP',
            'billing_period_days' => 30,
            'max_users' => 20,
            'max_stations' => 5,
            'modules_configured' => true,
            'active' => true,
            'sort_order' => 50,
        ]);
        $plan->modules()->sync(SystemModule::whereIn('key', $modules)->pluck('id'));
        License::where('company_id', $company->id)->update([
            'commercial_plan_id' => $plan->id,
            'max_users' => 20,
            'max_stations' => 5,
        ]);

        return $plan;
    }
}
