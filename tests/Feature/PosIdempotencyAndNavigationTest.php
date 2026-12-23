<?php

namespace Tests\Feature;

use App\Models\CashShift;
use App\Models\Company;
use App\Models\Dispenser;
use App\Models\FiscalAuthorization;
use App\Models\InventoryMovement;
use App\Models\Invoice;
use App\Models\Sale;
use App\Models\Station;
use App\Models\Tank;
use App\Models\User;
use App\Services\GlobalSearchService;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class PosIdempotencyAndNavigationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlSeeder::class);
        config()->set('security.mfa.required', false);
    }

    public function test_double_post_with_same_idempotency_key_creates_only_one_sale_and_invoice(): void
    {
        [$owner, $station, $tank, $dispenser] = $this->setupPosEnvironment();

        $this->actingAs($owner)->post(route('cash.open'), [
            'opening_cash' => 1000,
            'readings' => [$dispenser->id => 100],
        ])->assertRedirect();

        $shift = CashShift::firstOrFail();
        $idempotencyKey = (string) Str::uuid();

        $payload = [
            'cash_shift_id' => $shift->id,
            'dispenser_id' => $dispenser->id,
            'operator_id' => $owner->id,
            'quantity_mode' => 'amount',
            'sale_amount' => 1000,
            'payment_method' => 'cash',
            'amount_received' => 1000,
            'document_type' => 'E32',
            'customer_name' => 'Consumidor final',
            'idempotency_key' => $idempotencyKey,
        ];

        $this->actingAs($owner)->post(route('sales.store'), $payload)->assertRedirect();
        $this->actingAs($owner)->post(route('sales.store'), $payload)->assertRedirect();

        $this->assertSame(1, Sale::count());
        $this->assertSame(1, Invoice::count());
        $this->assertSame(1, InventoryMovement::where('type', 'sale')->count());
    }

    public function test_six_group_sidebar_respects_role_permissions_and_places_audit_and_profile_correctly(): void
    {
        [$owner, $station] = $this->setupPosEnvironment();

        $roles = [
            'cashier' => ['see' => ['Turno y ventas', 'Punto de venta', 'Turnos y caja'], 'dont_see' => ['Abastecimiento', 'Administración', 'Auditoría']],
            'dispatcher' => ['see' => ['Turno y ventas', 'Panel principal', 'Inventario y equipos', 'Dispensadores'], 'dont_see' => ['Administración', 'Abastecimiento', 'Punto de venta']],
            'supervisor' => ['see' => ['Turno y ventas', 'Inventario y equipos', 'Facturación e informes'], 'dont_see' => ['Licencia']],
            'inventory' => ['see' => ['Inventario y equipos', 'Abastecimiento'], 'dont_see' => ['Administración', 'Punto de venta']],
            'accountant' => ['see' => ['Turno y ventas', 'Abastecimiento', 'Facturación e informes', 'Administración', 'Licencia'], 'dont_see' => ['Punto de venta', 'Auditoría']],
            'auditor' => ['see' => ['Facturación e informes', 'Auditoría', 'Reportes'], 'dont_see' => ['Administración']],
            'admin' => ['see' => ['Turno y ventas', 'Clientes y crédito', 'Inventario y equipos', 'Abastecimiento', 'Facturación e informes', 'Administración', 'Auditoría'], 'dont_see' => []],
            'owner' => ['see' => ['Turno y ventas', 'Clientes y crédito', 'Inventario y equipos', 'Abastecimiento', 'Facturación e informes', 'Administración', 'Auditoría', 'Licencia'], 'dont_see' => []],
        ];

        foreach ($roles as $role => $expectations) {
            $user = $role === 'owner'
                ? $owner
                : User::factory()->create([
                    'company_id' => $owner->company_id,
                    'station_id' => $station->id,
                    'role' => $role,
                    'active' => true,
                ]);

            $response = $this->actingAs($user)->get(route('dashboard'))->assertOk();
            $html = $response->getContent();

            preg_match('/<aside\b[^>]*id="sidebar"[^>]*>.*?<\/aside>/s', $html, $sidebarMatch);
            $sidebarHtml = $sidebarMatch[0] ?? '';
            $this->assertNotEmpty($sidebarHtml, "Sidebar markup should be present for role {$role}");

            // Mi perfil must NOT be inside the sidebar (moved to header account menu)
            $this->assertStringNotContainsString('Mi perfil', $sidebarHtml, "Sidebar should not contain Mi perfil for role {$role}");
            $this->assertStringContainsString('Mi perfil', $html, "Navbar should contain Mi perfil for role {$role}");

            foreach ($expectations['see'] as $expectedLabel) {
                $this->assertStringContainsString($expectedLabel, $sidebarHtml, "Role {$role} should see '{$expectedLabel}' in sidebar");
            }
            foreach ($expectations['dont_see'] as $forbiddenLabel) {
                $this->assertStringNotContainsString($forbiddenLabel, $sidebarHtml, "Role {$role} should NOT see '{$forbiddenLabel}' in sidebar");
            }
        }

        // Verify Auditoría is inside Facturación e informes group (before Administración)
        $ownerHtml = $this->actingAs($owner)->get(route('dashboard'))->assertOk()->getContent();
        preg_match('/<aside\b[^>]*id="sidebar"[^>]*>.*?<\/aside>/s', $ownerHtml, $sidebarMatch);
        $sidebar = $sidebarMatch[0] ?? '';
        $reportsPos = strpos($sidebar, 'Facturación e informes');
        $auditPos = strpos($sidebar, 'Auditoría');
        $adminPos = strpos($sidebar, 'Administración');
        $this->assertNotFalse($reportsPos);
        $this->assertNotFalse($auditPos);
        $this->assertNotFalse($adminPos);
        $this->assertGreaterThan($reportsPos, $auditPos);
        $this->assertLessThan($adminPos, $auditPos);
    }

    public function test_master_layout_renders_unified_drawer_shell_and_nine_destinations(): void
    {
        $master = User::factory()->create([
            'company_id' => null,
            'station_id' => null,
            'is_master' => true,
            'active' => true,
            'must_change_password' => false,
        ]);

        $this->actingAs($master)->get(route('master.dashboard'))
            ->assertOk()
            ->assertSee('name="csrf-token"', false)
            ->assertSee('id="sidebar"', false)
            ->assertSee('id="open-sidebar"', false)
            ->assertSee('id="close-sidebar"', false)
            ->assertSee('data-app-scroll', false)
            ->assertSee('Panel general')
            ->assertSee('Empresas')
            ->assertSee('Licencias')
            ->assertSee('Planes comerciales')
            ->assertSee('Pagos y órdenes')
            ->assertSee('Motor e-CF / DGII')
            ->assertSee('Usuarios')
            ->assertSee('Roles y permisos')
            ->assertSee('Auditoría global');
    }

    public function test_global_search_aliases_deduplication_and_permission_gating(): void
    {
        [$owner, $station] = $this->setupPosEnvironment();
        $cashier = User::factory()->create([
            'company_id' => $owner->company_id,
            'station_id' => $station->id,
            'role' => 'cashier',
            'active' => true,
        ]);

        $service = app(GlobalSearchService::class);
        $extractScreenUrls = static function (array $result): array {
            $screensGroup = collect($result['groups'] ?? [])->firstWhere('key', 'screens');

            return collect($screensGroup['items'] ?? [])->pluck('url')->all();
        };

        $cajaUrls = $extractScreenUrls($service->search($owner, 'caja'));
        $this->assertContains(route('cash.index'), $cajaUrls);
        $this->assertSame(count($cajaUrls), count(array_unique($cajaUrls)), 'Screen results must be deduplicated');

        $carteraUrls = $extractScreenUrls($service->search($owner, 'cartera'));
        $this->assertContains(route('receivables.index'), $carteraUrls);

        $facturasUrls = $extractScreenUrls($service->search($owner, 'facturas'));
        $this->assertContains(route('invoice-control.index'), $facturasUrls);

        // Cashier must not receive admin/audit/suppliers screens
        $cashierAuditUrls = $extractScreenUrls($service->search($cashier, 'auditoria'));
        $this->assertEmpty($cashierAuditUrls);
    }

    private function setupPosEnvironment(): array
    {
        $company = Company::create(['legal_name' => 'GLP Nav & POS SRL', 'active' => true]);
        $station = Station::create([
            'company_id' => $company->id,
            'code' => 'NP-01',
            'name' => 'Estación Central',
            'sale_price_per_gallon' => 100.00,
        ]);
        $tank = Tank::create([
            'station_id' => $station->id,
            'code' => 'TK-NP',
            'name' => 'Tanque Principal',
            'nominal_capacity_gallons' => 5000,
            'operational_capacity_gallons' => 5000,
            'minimum_reserve_gallons' => 250,
            'average_cost_per_gallon' => 60,
        ]);
        $dispenser = Dispenser::create([
            'station_id' => $station->id,
            'tank_id' => $tank->id,
            'code' => 'M-01',
            'name' => 'Manguera 1',
            'active' => true,
        ]);
        $owner = User::factory()->create([
            'company_id' => $company->id,
            'station_id' => $station->id,
            'role' => 'owner',
            'active' => true,
        ]);
        InventoryMovement::create([
            'station_id' => $station->id,
            'tank_id' => $tank->id,
            'user_id' => $owner->id,
            'type' => 'purchase_receipt',
            'quantity_gallons' => 2500,
            'unit_cost' => 60,
            'idempotency_key' => 'nav-pos-seed-stock',
        ]);
        FiscalAuthorization::create([
            'company_id' => $company->id,
            'document_type' => 'E32',
            'series' => 'E32',
            'authorized_from' => 1,
            'authorized_to' => 1000,
            'current_number' => 0,
            'active' => true,
            'valid_until' => now()->addYear(),
        ]);

        return [$owner, $station, $tank, $dispenser];
    }
}
