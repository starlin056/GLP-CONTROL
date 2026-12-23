<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Dispenser;
use App\Models\InventoryMovement;
use App\Models\Station;
use App\Models\Tank;
use App\Models\User;
use App\Services\InventoryService;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TankGaugeCoherenceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlSeeder::class);
        config()->set('security.mfa.required', false);
    }

    public function test_tank_gauge_thresholds_are_identical_across_dashboard_inventory_and_pos(): void
    {
        [$user, $station, $tank] = $this->createStationWithTank();
        $inventory = app(InventoryService::class);

        // 1) 1,251 gal -> Normal (reorder point is 1,250 for 5,000 cap / 250 reserve)
        $this->setStock($station, $tank, $user, 1251);
        $snap = $inventory->tankGaugeSnapshot($tank->fresh());
        $this->assertSame('normal', $snap['display_status']);
        $this->assertSame(1250.0, (float) $snap['reorder_point_gallons']);
        $this->assertSame(1001.0, (float) $snap['saleable_gallons']);
        $this->assertConsistentAcrossViews($user, 'data-tank-status="normal"', 'Normal');

        // 2) 1,250 gal -> Reponer pronto (low)
        $this->setStock($station, $tank, $user, 1250);
        $snap = $inventory->tankGaugeSnapshot($tank->fresh());
        $this->assertSame('low', $snap['display_status']);
        $this->assertConsistentAcrossViews($user, 'data-tank-status="low"', 'Reponer pronto');

        // 3) 1,000 gal -> Reponer pronto (low)
        $this->setStock($station, $tank, $user, 1000);
        $snap = $inventory->tankGaugeSnapshot($tank->fresh());
        $this->assertSame('low', $snap['display_status']);
        $this->assertConsistentAcrossViews($user, 'data-tank-status="low"', 'Reponer pronto');

        // 4) Purchase raises stock from 1,000 (low) to 1,500 (normal)
        InventoryMovement::create([
            'station_id' => $station->id,
            'tank_id' => $tank->id,
            'user_id' => $user->id,
            'type' => 'purchase_receipt',
            'quantity_gallons' => 500,
            'unit_cost' => 60,
            'idempotency_key' => 'purchase-amber-to-green',
        ]);
        $snap = $inventory->tankGaugeSnapshot($tank->fresh());
        $this->assertSame('normal', $snap['display_status']);
        $this->assertSame(1500.0, (float) $snap['current_gallons']);
        $this->assertConsistentAcrossViews($user, 'data-tank-status="normal"', 'Normal');

        // 5) 250 gal -> Reserva alcanzada (critical)
        $this->setStock($station, $tank, $user, 250);
        $snap = $inventory->tankGaugeSnapshot($tank->fresh());
        $this->assertSame('critical', $snap['display_status']);
        $this->assertSame(0.0, (float) $snap['saleable_gallons']);
        $this->assertConsistentAcrossViews($user, 'data-tank-status="critical"', 'Reserva alcanzada');

        // 6) 0 gal -> Tanque vacío (empty)
        $this->setStock($station, $tank, $user, 0);
        $snap = $inventory->tankGaugeSnapshot($tank->fresh());
        $this->assertSame('empty', $snap['display_status']);
        $this->assertConsistentAcrossViews($user, 'data-tank-status="empty"', 'Tanque vacío');
    }

    public function test_unconfigured_station_tank_renders_gracefully_without_404_on_pos(): void
    {
        $company = Company::create(['legal_name' => 'Sin Tanque SRL']);
        $station = Station::create(['company_id' => $company->id, 'code' => 'ST-01', 'name' => 'Estación Nueva', 'sale_price_per_gallon' => 137.20]);
        $user = User::factory()->create(['company_id' => $company->id, 'station_id' => $station->id, 'role' => 'owner', 'active' => true]);

        $this->actingAs($user)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('data-tank-status="unconfigured"', false)
            ->assertSee('Sin configurar');

        $this->actingAs($user)->get(route('inventory.index'))
            ->assertOk()
            ->assertSee('data-tank-status="unconfigured"', false)
            ->assertSee('Sin configurar');

        $this->actingAs($user)->get(route('sales.index'))
            ->assertOk()
            ->assertSee('data-tank-status="unconfigured"', false)
            ->assertSee('Sin configurar');
    }

    private function assertConsistentAcrossViews(User $user, string $statusAttr, string $label): void
    {
        foreach (['dashboard', 'inventory.index', 'sales.index'] as $routeName) {
            $this->actingAs($user)->get(route($routeName))
                ->assertOk()
                ->assertSee($statusAttr, false)
                ->assertSee($label);
        }
    }

    private function setStock(Station $station, Tank $tank, User $user, float $targetGallons): void
    {
        InventoryMovement::where('tank_id', $tank->id)->delete();
        if ($targetGallons > 0) {
            InventoryMovement::create([
                'station_id' => $station->id,
                'tank_id' => $tank->id,
                'user_id' => $user->id,
                'type' => 'purchase_receipt',
                'quantity_gallons' => $targetGallons,
                'unit_cost' => 60,
                'idempotency_key' => 'stock-set-'.$targetGallons.'-'.uniqid(),
            ]);
        }
    }

    private function createStationWithTank(): array
    {
        $company = Company::create(['legal_name' => 'GLP Coherencia SRL', 'active' => true]);
        $station = Station::create([
            'company_id' => $company->id,
            'code' => 'COH-01',
            'name' => 'Estación Coherencia',
            'sale_price_per_gallon' => 137.20,
        ]);
        $tank = Tank::create([
            'station_id' => $station->id,
            'code' => 'TK-01',
            'name' => 'Tanque Principal',
            'nominal_capacity_gallons' => 5000,
            'operational_capacity_gallons' => 5000,
            'minimum_reserve_gallons' => 250,
            'average_cost_per_gallon' => 60,
        ]);
        Dispenser::create([
            'station_id' => $station->id,
            'tank_id' => $tank->id,
            'code' => 'M-01',
            'name' => 'Manguera 1',
            'active' => true,
        ]);
        $user = User::factory()->create([
            'company_id' => $company->id,
            'station_id' => $station->id,
            'role' => 'owner',
            'active' => true,
        ]);

        return [$user, $station, $tank];
    }
}
