<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Dispenser;
use App\Models\Station;
use App\Models\Tank;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DispenserManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_authorized_user_can_create_a_real_dispenser_for_own_station(): void
    {
        config()->set('security.mfa.required', false);
        [$user, $station, $tank] = $this->setupStation();

        $this->actingAs($user)->post(route('dispensers.store'), [
            'tank_id' => $tank->id,
            'code' => 'M-01',
            'brand' => 'Gilbarco',
            'model' => 'Encore',
            'serial_number' => 'SER-001',
            'current_totalizer_gallons' => 15420.25,
            'last_calibrated_at' => '2026-07-01',
            'calibration_due_at' => '2027-07-01',
            'status' => 'available',
        ])->assertRedirect(route('dispensers.index'));

        $this->assertDatabaseHas('dispensers', [
            'station_id' => $station->id,
            'tank_id' => $tank->id,
            'code' => 'M-01',
            'current_totalizer_gallons' => 15420.25,
            'hose_count' => 1,
            'mode' => 'manual',
        ]);
    }

    public function test_dispenser_cannot_use_foreign_tank_or_duplicate_station_code(): void
    {
        config()->set('security.mfa.required', false);
        [$user, $station, $tank] = $this->setupStation();
        [, , $foreignTank] = $this->setupStation('Otra empresa', 'OTHER');
        $payload = ['tank_id' => $tank->id, 'code' => 'M-01', 'current_totalizer_gallons' => 10, 'status' => 'available'];

        $this->actingAs($user)->post(route('dispensers.store'), $payload)->assertRedirect();
        $this->actingAs($user)->post(route('dispensers.store'), $payload)->assertSessionHasErrors('code');
        $this->actingAs($user)->post(route('dispensers.store'), [...$payload, 'tank_id' => $foreignTank->id, 'code' => 'M-02'])
            ->assertSessionHasErrors('tank_id');
        $this->assertSame(1, Dispenser::where('station_id', $station->id)->count());
    }

    public function test_totalizer_cannot_be_reduced_by_regular_edit(): void
    {
        config()->set('security.mfa.required', false);
        [$user, $station, $tank] = $this->setupStation();
        $dispenser = Dispenser::create(['station_id' => $station->id, 'tank_id' => $tank->id, 'code' => 'M-01', 'current_totalizer_gallons' => 500, 'status' => 'available']);

        $this->actingAs($user)->put(route('dispensers.update', $dispenser), [
            'current_totalizer_gallons' => 499,
            'status' => 'available',
        ])->assertSessionHasErrors('current_totalizer_gallons');

        $this->assertSame('500.0000', $dispenser->fresh()->current_totalizer_gallons);
    }

    private function setupStation(string $companyName = 'Empresa dispensadores', string $code = 'MAIN'): array
    {
        $company = Company::create(['legal_name' => $companyName]);
        $station = Station::create(['company_id' => $company->id, 'code' => $code, 'name' => 'Estación principal']);
        $tank = Tank::create(['station_id' => $station->id, 'code' => 'TK-01', 'name' => 'Tanque principal', 'nominal_capacity_gallons' => 10000, 'operational_capacity_gallons' => 8500, 'minimum_reserve_gallons' => 500]);
        $user = User::factory()->create(['company_id' => $company->id, 'station_id' => $station->id, 'role' => 'owner']);

        return [$user, $station, $tank];
    }
}
