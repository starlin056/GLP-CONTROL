<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Dispenser;
use App\Models\MaintenanceTask;
use App\Models\Station;
use App\Models\Tank;
use App\Models\User;
use App\Services\MaintenanceReminderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MaintenanceWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_maintenance_can_be_scheduled_and_reminders_are_idempotent(): void
    {
        [$user, $station, $tank] = $this->setupStation();

        $this->actingAs($user)->post(route('maintenance.store'), [
            'asset_type' => 'tank', 'asset_id' => $tank->id, 'title' => 'Inspección de válvula',
            'maintenance_type' => 'inspection', 'priority' => 'high', 'due_date' => today()->toDateString(),
            'assigned_to' => $user->id, 'description' => 'Revisar hermeticidad y corrosión.',
        ])->assertRedirect();

        $task = MaintenanceTask::firstOrFail();
        $service = app(MaintenanceReminderService::class);
        $sent = $service->sendForStation($station->id);
        $this->assertSame(1, $sent);
        $this->assertSame(0, $service->sendForStation($station->id));
        $this->assertDatabaseHas('maintenance_reminders', ['maintenance_task_id' => $task->id, 'user_id' => $user->id, 'reminder_type' => 'due_today']);
        $this->assertCount(1, $user->fresh()->unreadNotifications);
    }

    public function test_completing_recurring_maintenance_creates_the_next_task_without_erasing_history(): void
    {
        [$user, , $tank] = $this->setupStation();
        $task = MaintenanceTask::create([
            'company_id' => $user->company_id, 'station_id' => $user->station_id, 'maintainable_type' => Tank::class,
            'maintainable_id' => $tank->id, 'created_by' => $user->id, 'assigned_to' => $user->id,
            'title' => 'Certificación anual', 'maintenance_type' => 'certification', 'priority' => 'critical',
            'status' => 'scheduled', 'due_date' => today(), 'repeat_interval_days' => 365,
        ]);

        $this->actingAs($user)->patch(route('maintenance.complete', $task), ['completion_notes' => 'Certificado renovado.'])->assertRedirect();

        $this->assertSame('completed', $task->fresh()->status);
        $this->assertSame(2, MaintenanceTask::count());
        $nextTask = MaintenanceTask::where('status', 'scheduled')->firstOrFail();
        $this->assertSame(today()->addDays(365)->toDateString(), $nextTask->due_date->toDateString());
    }

    private function setupStation(): array
    {
        $company = Company::create(['legal_name' => 'GLP Mantenimiento, SRL', 'tax_id' => '1-01-98765-4']);
        $station = Station::create(['company_id' => $company->id, 'code' => 'MT-01', 'name' => 'Estación Mantenimiento', 'sale_price_per_gallon' => 100, 'sale_tax_rate' => 0]);
        $tank = Tank::create(['station_id' => $station->id, 'code' => 'TK-MT', 'name' => 'Tanque principal', 'nominal_capacity_gallons' => 5000, 'operational_capacity_gallons' => 4500, 'minimum_reserve_gallons' => 250, 'average_cost_per_gallon' => 60]);
        Dispenser::create(['station_id' => $station->id, 'tank_id' => $tank->id, 'code' => 'D-MT-01', 'status' => 'available']);
        $user = User::factory()->create(['company_id' => $company->id, 'station_id' => $station->id, 'role' => 'owner', 'active' => true]);

        return [$user, $station, $tank];
    }
}
