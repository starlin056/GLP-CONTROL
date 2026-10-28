<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Station;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ResponsiveLayoutTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlSeeder::class);
        config()->set('security.mfa.required', false);
    }

    public function test_dashboard_includes_responsive_shell_markers(): void
    {
        $company = Company::create(['legal_name' => 'Responsive GLP']);
        $station = Station::create(['company_id' => $company->id, 'code' => 'R-01', 'name' => 'Central']);
        $admin = User::factory()->create([
            'company_id' => $company->id,
            'station_id' => $station->id,
            'role' => 'admin',
            'active' => true,
            'must_change_password' => false,
        ]);

        $this->actingAs($admin)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('id="global-search-button"', false)
            ->assertSee('flex-wrap', false);

        $master = User::factory()->create([
            'is_master' => true,
            'company_id' => null,
            'active' => true,
            'must_change_password' => false,
        ]);

        $this->actingAs($master)->get(route('master.licenses.index'))
            ->assertOk()
            ->assertSee('data-responsive-table', false);
    }
}
