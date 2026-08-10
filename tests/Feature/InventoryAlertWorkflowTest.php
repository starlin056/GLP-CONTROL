<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\InventoryMovement;
use App\Models\Station;
use App\Models\Tank;
use App\Models\User;
use App\Services\InventoryAlertService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InventoryAlertWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_critical_inventory_creates_one_idempotent_notification(): void
    {
        [$user, $station, $tank] = $this->setupTank();

        $service = app(InventoryAlertService::class);
        $this->assertSame(1, $service->sendForStation($station->id));
        $this->assertSame(0, $service->sendForStation($station->id));

        $this->assertDatabaseHas('inventory_alerts', [
            'tank_id' => $tank->id,
            'user_id' => $user->id,
            'alert_type' => 'critical',
        ]);
        $this->assertSame('Inventario crítico de GLP', $user->fresh()->notifications->first()->data['title']);
    }

    public function test_low_inventory_uses_automatic_reorder_point(): void
    {
        [$user, $station, $tank] = $this->setupTank();
        InventoryMovement::create([
            'station_id' => $station->id,
            'tank_id' => $tank->id,
            'user_id' => $user->id,
            'type' => 'purchase_receipt',
            'quantity_gallons' => 1000,
            'unit_cost' => 60,
            'idempotency_key' => 'inventory-alert-low-test',
        ]);

        $this->assertSame(1, app(InventoryAlertService::class)->sendForStation($station->id));
        $this->assertDatabaseHas('inventory_alerts', ['tank_id' => $tank->id, 'alert_type' => 'low', 'reorder_point_gallons' => 1250]);
    }

    private function setupTank(): array
    {
        $company = Company::create(['legal_name' => 'GLP Alertas, SRL']);
        $station = Station::create(['company_id' => $company->id, 'code' => 'AL-01', 'name' => 'Estación Alertas']);
        $tank = Tank::create([
            'station_id' => $station->id,
            'code' => 'TK-AL',
            'name' => 'Tanque principal',
            'nominal_capacity_gallons' => 5000,
            'operational_capacity_gallons' => 5000,
            'minimum_reserve_gallons' => 250,
            'average_cost_per_gallon' => 60,
        ]);
        $user = User::factory()->create(['company_id' => $company->id, 'station_id' => $station->id, 'role' => 'owner', 'active' => true]);

        return [$user, $station, $tank];
    }
}
