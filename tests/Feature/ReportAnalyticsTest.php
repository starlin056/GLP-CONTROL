<?php

namespace Tests\Feature;

use App\Models\CashShift;
use App\Models\Company;
use App\Models\Dispenser;
use App\Models\DispenserShiftReading;
use App\Models\InventoryMovement;
use App\Models\MaintenanceTask;
use App\Models\Sale;
use App\Models\Station;
use App\Models\Tank;
use App\Models\TankReading;
use App\Models\User;
use App\Services\ReportAnalyticsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    public function test_report_combines_productivity_loss_and_equipment_signals(): void
    {
        [$station, $tank, $dispenser, $user] = $this->stationFixture();

        InventoryMovement::create([
            'station_id' => $station->id,
            'tank_id' => $tank->id,
            'user_id' => $user->id,
            'type' => 'purchase_receipt',
            'quantity_gallons' => 1000,
            'idempotency_key' => 'report-stock',
        ]);
        $shift = CashShift::create([
            'station_id' => $station->id,
            'opened_by' => $user->id,
            'shift_number' => 'T-REPORT-1',
            'opened_at' => now()->subHours(8),
            'submitted_at' => now()->subHour(),
            'opening_cash' => 1000,
            'expected_cash' => 1500,
            'counted_cash' => 1450,
            'cash_difference' => -50,
            'status' => 'pending_approval',
        ]);
        DispenserShiftReading::create([
            'cash_shift_id' => $shift->id,
            'dispenser_id' => $dispenser->id,
            'opened_by' => $user->id,
            'closed_by' => $user->id,
            'opening_totalizer' => 100,
            'closing_totalizer' => 112,
            'meter_gallons' => 12,
            'registered_gallons' => 10,
            'difference_gallons' => 2,
            'opened_at' => now()->subHours(8),
            'closed_at' => now()->subHour(),
        ]);
        Sale::create([
            'station_id' => $station->id,
            'tank_id' => $tank->id,
            'cash_shift_id' => $shift->id,
            'dispenser_id' => $dispenser->id,
            'operator_id' => $user->id,
            'cashier_id' => $user->id,
            'sale_number' => 'V-REPORT-1',
            'gallons' => 10,
            'unit_price' => 100,
            'subtotal' => 1000,
            'total' => 1000,
            'cost_per_gallon' => 60,
            'total_cost' => 600,
            'payment_method' => 'cash',
            'status' => 'completed',
            'sold_at' => now()->subHour(),
        ]);
        TankReading::create([
            'tank_id' => $tank->id,
            'user_id' => $user->id,
            'measured_at' => now(),
            'received_at' => now(),
            'level_percent' => 9.85,
            'volume_gallons' => 985,
            'theoretical_gallons_at_reading' => 1000,
            'difference_gallons' => -15,
            'source' => 'manual',
            'quality' => 'valid',
            'observation' => 'Lectura de control',
        ]);
        MaintenanceTask::create([
            'company_id' => $station->company_id,
            'station_id' => $station->id,
            'maintainable_type' => Dispenser::class,
            'maintainable_id' => $dispenser->id,
            'created_by' => $user->id,
            'title' => 'Calibración preventiva',
            'priority' => 'critical',
            'status' => 'scheduled',
            'due_date' => today()->subDay(),
        ]);

        $report = app(ReportAnalyticsService::class)->build($station, 30);

        $this->assertSame(1, $report['sales']['count']);
        $this->assertSame(1000.0, $report['sales']['revenue']);
        $this->assertSame(400.0, $report['sales']['gross_margin']);
        $this->assertSame(1000.0, $report['inventory']['current']);
        $this->assertSame(1, $report['equipment']['maintenance_overdue']);
        $this->assertSame(50.0, $report['leakage']->firstWhere('key', 'cash')['estimated_amount']);
        $this->assertGreaterThan(0, $report['estimated_loss']);
        $this->assertTrue($report['findings']->contains(fn ($finding) => $finding['title'] === 'Diferencia física relevante en tanque'));
        $this->assertTrue($report['findings']->contains(fn ($finding) => $finding['title'] === 'Mantenimiento vencido'));
        $this->assertSame(0.0, $report['credit']['charged']);
        $this->assertSame(0.0, $report['credit']['collected']);
        $this->assertSame(0, $report['credit']['open_count']);
        $this->assertCount(1, $report['active_days']);
        $this->assertLessThanOrEqual(6, $report['trend']->count());
    }

    public function test_report_route_uses_allowed_period_and_renders_executive_sections(): void
    {
        [$station, $tank, $dispenser, $user] = $this->stationFixture();

        $response = $this->actingAs($user)->get(route('reports.index', ['period' => 7]));

        $response->assertOk()
            ->assertSee('Centro de control ejecutivo')
            ->assertSee('Resumen inteligente')
            ->assertSee('Acciones prioritarias')
            ->assertSee('Ventas por día')
            ->assertSee('Facturación a crédito')
            ->assertSee('Cobros aplicados a facturas')
            ->assertSee('Facturas pendientes');
    }

    private function stationFixture(): array
    {
        $company = Company::create(['legal_name' => 'Empresa de prueba']);
        $station = Station::create([
            'company_id' => $company->id,
            'code' => 'EST-REPORT',
            'name' => 'Estación de reporte',
            'sale_price_per_gallon' => 100,
        ]);
        $tank = Tank::create([
            'station_id' => $station->id,
            'code' => 'TK-REPORT',
            'name' => 'Tanque de reporte',
            'nominal_capacity_gallons' => 12000,
            'operational_capacity_gallons' => 10000,
            'minimum_reserve_gallons' => 1000,
        ]);
        $dispenser = Dispenser::create([
            'station_id' => $station->id,
            'tank_id' => $tank->id,
            'code' => 'D-REPORT',
            'status' => 'available',
        ]);
        $user = User::factory()->create([
            'company_id' => $company->id,
            'station_id' => $station->id,
            'role' => 'owner',
            'active' => true,
        ]);

        return [$station, $tank, $dispenser, $user];
    }
}
