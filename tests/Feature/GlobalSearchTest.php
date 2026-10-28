<?php

namespace Tests\Feature;

use App\Models\CommercialPlan;
use App\Models\Company;
use App\Models\CustomerTaxProfile;
use App\Models\License;
use App\Models\Station;
use App\Models\SystemModule;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GlobalSearchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlSeeder::class);
        config()->set('security.mfa.required', false);
    }

    public function test_admin_can_find_clients_and_sales_aliases(): void
    {
        $company = Company::create(['legal_name' => 'Estación Norte SRL']);
        $station = Station::create(['company_id' => $company->id, 'code' => 'N-01', 'name' => 'Norte']);
        $admin = User::factory()->create([
            'company_id' => $company->id,
            'station_id' => $station->id,
            'role' => 'admin',
            'active' => true,
            'must_change_password' => false,
        ]);

        CustomerTaxProfile::create([
            'company_id' => $company->id,
            'tax_id' => '131234567',
            'identification_type' => 'RNC',
            'legal_name' => 'Cliente Corporativo XYZ',
            'trade_name' => 'XYZ Gas',
            'source' => 'manual',
        ]);

        $plan = CommercialPlan::create([
            'code' => 'busqueda-comercial',
            'name' => 'Búsqueda comercial',
            'price' => 1000,
            'currency' => 'DOP',
            'billing_period_days' => 30,
            'max_users' => 10,
            'max_stations' => 2,
            'modules_configured' => true,
            'active' => true,
            'sort_order' => 90,
        ]);
        $plan->modules()->sync(SystemModule::query()->whereIn('key', ['customers', 'sales'])->pluck('id'));
        License::where('company_id', $company->id)->update(['commercial_plan_id' => $plan->id, 'max_stations' => 2]);

        $response = $this->actingAs($admin)->getJson(route('search', ['q' => 'clientes']));
        $response->assertOk();
        $response->assertJsonFragment(['title' => 'Clientes y crédito']);

        $response = $this->actingAs($admin)->getJson(route('search', ['q' => 'XYZ']));
        $response->assertOk();
        $response->assertJsonFragment(['title' => 'Cliente Corporativo XYZ']);

        $this->actingAs($admin)->get(route('dashboard'))->assertOk()->assertSee('id="global-search-button"', false);
    }

    public function test_cashier_cannot_see_suppliers_in_global_search(): void
    {
        $company = Company::create(['legal_name' => 'Estación Sur']);
        $station = Station::create(['company_id' => $company->id, 'code' => 'S-01', 'name' => 'Sur']);
        $cashier = User::factory()->create([
            'company_id' => $company->id,
            'station_id' => $station->id,
            'role' => 'cashier',
            'active' => true,
            'must_change_password' => false,
        ]);

        Supplier::create([
            'company_id' => $company->id,
            'legal_name' => 'Proveedor Secreto GLP',
            'active' => true,
        ]);

        $response = $this->actingAs($cashier)->getJson(route('search', ['q' => 'Proveedor Secreto']));
        $response->assertOk();
        $response->assertJsonMissing(['title' => 'Proveedor Secreto GLP']);
    }
}
