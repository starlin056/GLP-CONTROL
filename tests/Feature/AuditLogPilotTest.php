<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Role;
use App\Models\Station;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuditLogPilotTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlSeeder::class);
        config()->set('security.mfa.required', false);
    }

    public function test_auditor_sees_company_scope_accessible_labels_and_expandable_full_detail(): void
    {
        [$company, $station, $auditor] = $this->createCompanyUser('auditor');
        $longObservation = 'Verificación completa de auditoría sin truncamiento para revisión detallada del evento #998123456789';

        AuditLog::create([
            'company_id' => $company->id,
            'station_id' => $station->id,
            'user_id' => $auditor->id,
            'module' => 'sales',
            'action' => 'void_approved',
            'metadata' => [
                'sale_number' => 'V-20261223-000099',
                'reason' => $longObservation,
                'nested' => ['status' => 'voided', 'approved' => true],
            ],
            'ip_address' => '10.20.30.40',
            'created_at' => now(),
        ]);

        $response = $this->actingAs($auditor)->get(route('audit.index'));

        $response->assertOk()
            ->assertSee('Auditoría de la empresa')
            ->assertSee('Historial protegido e inmutable de acciones sensibles realizadas en la empresa.')
            ->assertDontSee('acciones realizadas en la estación')
            ->assertSee('for="audit-module"', false)
            ->assertSee('id="audit-module"', false)
            ->assertSee('for="audit-action"', false)
            ->assertSee('id="audit-action"', false)
            ->assertSee('<details', false)
            ->assertSee($longObservation)
            ->assertSee('10.20.30.40');
    }

    public function test_filters_are_preserved_across_pagination_and_empty_state_offers_reset(): void
    {
        [$company, $station, $auditor] = $this->createCompanyUser('auditor');

        for ($i = 1; $i <= 25; $i++) {
            AuditLog::create([
                'company_id' => $company->id,
                'station_id' => $station->id,
                'user_id' => $auditor->id,
                'module' => 'sales',
                'action' => 'created',
                'metadata' => ['sale_number' => sprintf('V-PAGE-%02d', $i)],
                'ip_address' => '192.168.10.'.$i,
                'created_at' => now()->subMinutes($i),
            ]);
        }

        AuditLog::create([
            'company_id' => $company->id,
            'station_id' => $station->id,
            'user_id' => $auditor->id,
            'module' => 'cash',
            'action' => 'opened',
            'metadata' => ['shift_number' => 'T-UNMATCHED-01'],
            'ip_address' => '192.168.10.99',
            'created_at' => now(),
        ]);

        $pageOne = $this->actingAs($auditor)->get(route('audit.index', [
            'module' => 'sales',
            'action' => 'created',
        ]));

        $pageOne->assertOk()
            ->assertSee('Filtros activos:')
            ->assertSee('V-PAGE-01')
            ->assertDontSee('T-UNMATCHED-01')
            ->assertDontSee('V-PAGE-25')
            ->assertSee('module=sales', false)
            ->assertSee('action=created', false);

        $pageTwo = $this->actingAs($auditor)->get(route('audit.index', [
            'module' => 'sales',
            'action' => 'created',
            'page' => 2,
        ]));

        $pageTwo->assertOk()
            ->assertSee('V-PAGE-25')
            ->assertDontSee('V-PAGE-01')
            ->assertDontSee('T-UNMATCHED-01');

        $empty = $this->actingAs($auditor)->get(route('audit.index', [
            'module' => 'sales',
            'action' => 'opened',
        ]));

        $empty->assertOk()
            ->assertSee('No hay eventos que coincidan con los filtros')
            ->assertSee('Ver todos los eventos')
            ->assertDontSee('<table', false);
    }

    public function test_unauthorized_role_gets_forbidden_and_company_isolation_is_enforced(): void
    {
        [$companyA, $stationA, $auditorA] = $this->createCompanyUser('auditor', 'Empresa Alfa');
        [$companyB, $stationB, $auditorB] = $this->createCompanyUser('auditor', 'Empresa Beta');

        $cashierRole = Role::where('slug', 'cashier')->firstOrFail();
        $cashierA = User::factory()->create([
            'company_id' => $companyA->id,
            'station_id' => $stationA->id,
            'role' => 'cashier',
            'role_id' => $cashierRole->id,
            'active' => true,
            'must_change_password' => false,
        ]);

        AuditLog::create([
            'company_id' => $companyA->id,
            'station_id' => $stationA->id,
            'user_id' => $auditorA->id,
            'module' => 'sales',
            'action' => 'created',
            'metadata' => ['marker' => 'ALFA-ONLY-EVENT'],
            'created_at' => now(),
        ]);

        AuditLog::create([
            'company_id' => $companyB->id,
            'station_id' => $stationB->id,
            'user_id' => $auditorB->id,
            'module' => 'sales',
            'action' => 'created',
            'metadata' => ['marker' => 'BETA-SECRET-EVENT'],
            'created_at' => now(),
        ]);

        $this->actingAs($cashierA)->get(route('audit.index'))->assertForbidden();

        $this->actingAs($auditorA)->get(route('audit.index'))
            ->assertOk()
            ->assertSee('ALFA-ONLY-EVENT')
            ->assertDontSee('BETA-SECRET-EVENT');
    }

    /** @return array{0: Company, 1: Station, 2: User} */
    private function createCompanyUser(string $roleSlug, string $companyName = 'GLP Auditoría SRL'): array
    {
        $company = Company::create(['legal_name' => $companyName]);
        $station = Station::create([
            'company_id' => $company->id,
            'code' => 'ST-'.substr(md5($companyName), 0, 4),
            'name' => 'Estación '.$companyName,
        ]);
        $role = Role::where('slug', $roleSlug)->firstOrFail();
        $user = User::factory()->create([
            'company_id' => $company->id,
            'station_id' => $station->id,
            'role' => $roleSlug,
            'role_id' => $role->id,
            'active' => true,
            'must_change_password' => false,
        ]);

        return [$company, $station, $user];
    }
}
