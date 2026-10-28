<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\FiscalAuthorization;
use App\Models\Station;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FiscalAuthorizationManagementTest extends TestCase
{
    use RefreshDatabase;

    private function setupFiscalUser(): array
    {
        $company = Company::create(['legal_name' => 'Empresa Fiscal Test', 'tax_id' => '1-01-12345-6']);
        $station = Station::create(['company_id' => $company->id, 'code' => 'ST01', 'name' => 'Estación Central']);
        $user = User::factory()->create([
            'company_id' => $company->id,
            'station_id' => $station->id,
            'role' => 'owner',
            'password' => bcrypt('Admin-Password-123!'),
        ]);

        return [$user, $company];
    }

    public function test_can_create_new_fiscal_authorization(): void
    {
        [$user, $company] = $this->setupFiscalUser();

        $response = $this->actingAs($user)->post(route('company.fiscal.store'), [
            'document_type' => 'E32',
            'series' => 'E32',
            'authorized_from' => 1,
            'authorized_to' => 5000,
            'registered_at' => now()->toDateString(),
            'valid_until' => now()->addYear()->toDateString(),
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('status');

        $this->assertDatabaseHas('fiscal_authorizations', [
            'company_id' => $company->id,
            'document_type' => 'E32',
            'series' => 'E32',
            'authorized_from' => 1,
            'authorized_to' => 5000,
        ]);
    }

    public function test_store_prevents_duplicate_unique_constraint_violation_with_friendly_validation(): void
    {
        [$user, $company] = $this->setupFiscalUser();

        FiscalAuthorization::create([
            'company_id' => $company->id,
            'document_type' => 'E32',
            'series' => 'E32',
            'authorized_from' => 1,
            'authorized_to' => 1000,
            'registered_at' => now()->toDateString(),
            'valid_until' => now()->addYear()->toDateString(),
            'active' => true,
        ]);

        // Attempt to insert duplicate E32 with series E32 for the same company
        $response = $this->actingAs($user)->post(route('company.fiscal.store'), [
            'document_type' => 'E32',
            'series' => 'E32',
            'authorized_from' => 1001,
            'authorized_to' => 2000,
            'registered_at' => now()->toDateString(),
            'valid_until' => now()->addYear()->toDateString(),
        ]);

        $response->assertSessionHasErrors('series');
        $this->assertNotSame(500, $response->getStatusCode());
    }

    public function test_can_update_existing_fiscal_authorization(): void
    {
        [$user, $company] = $this->setupFiscalUser();

        $auth = FiscalAuthorization::create([
            'company_id' => $company->id,
            'document_type' => 'E32',
            'series' => 'E32',
            'authorized_from' => 1,
            'authorized_to' => 1000,
            'used_count' => 0,
            'registered_at' => now()->toDateString(),
            'valid_until' => now()->addYear()->toDateString(),
            'active' => true,
        ]);

        $newValidUntil = now()->addYears(2)->toDateString();

        $response = $this->actingAs($user)->put(route('company.fiscal.update', $auth), [
            'document_type' => 'E32',
            'series' => 'E32',
            'authorized_from' => 1,
            'authorized_to' => 100000000000,
            'registered_at' => now()->toDateString(),
            'valid_until' => $newValidUntil,
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('status');

        $auth->refresh();
        $this->assertEquals(100000000000, $auth->authorized_to);
        $this->assertEquals($newValidUntil, $auth->valid_until->toDateString());
    }

    public function test_update_requires_admin_password_when_used_count_is_greater_than_zero(): void
    {
        [$user, $company] = $this->setupFiscalUser();

        $auth = FiscalAuthorization::create([
            'company_id' => $company->id,
            'document_type' => 'E32',
            'series' => 'E32',
            'authorized_from' => 1,
            'authorized_to' => 1000,
            'used_count' => 11,
            'registered_at' => now()->toDateString(),
            'valid_until' => now()->addYear()->toDateString(),
            'active' => true,
        ]);

        // Attempt without password
        $response = $this->actingAs($user)->put(route('company.fiscal.update', $auth), [
            'document_type' => 'E32',
            'series' => 'E32',
            'authorized_from' => 1,
            'authorized_to' => 5000,
            'registered_at' => now()->toDateString(),
            'valid_until' => now()->addYear()->toDateString(),
        ]);
        $response->assertSessionHasErrors('admin_password');

        // Attempt with wrong password
        $responseWrong = $this->actingAs($user)->put(route('company.fiscal.update', $auth), [
            'document_type' => 'E32',
            'series' => 'E32',
            'authorized_from' => 1,
            'authorized_to' => 5000,
            'registered_at' => now()->toDateString(),
            'valid_until' => now()->addYear()->toDateString(),
            'admin_password' => 'Wrong-Password!',
        ]);
        $responseWrong->assertSessionHasErrors('admin_password');

        // Attempt with correct password
        $responseCorrect = $this->actingAs($user)->put(route('company.fiscal.update', $auth), [
            'document_type' => 'E32',
            'series' => 'E32',
            'authorized_from' => 1,
            'authorized_to' => 5000,
            'registered_at' => now()->toDateString(),
            'valid_until' => now()->addYear()->toDateString(),
            'admin_password' => 'Admin-Password-123!',
        ]);
        $responseCorrect->assertRedirect();
        $responseCorrect->assertSessionHas('status');

        $auth->refresh();
        $this->assertEquals(5000, $auth->authorized_to);
    }

    public function test_cannot_reduce_authorized_to_below_used_count(): void
    {
        [$user, $company] = $this->setupFiscalUser();

        $auth = FiscalAuthorization::create([
            'company_id' => $company->id,
            'document_type' => 'E32',
            'series' => 'E32',
            'authorized_from' => 1,
            'authorized_to' => 1000,
            'used_count' => 11,
            'registered_at' => now()->toDateString(),
            'valid_until' => now()->addYear()->toDateString(),
            'active' => true,
        ]);

        // Attempt to reduce authorized_to below 11
        $response = $this->actingAs($user)->put(route('company.fiscal.update', $auth), [
            'document_type' => 'E32',
            'series' => 'E32',
            'authorized_from' => 1,
            'authorized_to' => 10,
            'registered_at' => now()->toDateString(),
            'valid_until' => now()->addYear()->toDateString(),
            'admin_password' => 'Admin-Password-123!',
        ]);

        $response->assertSessionHasErrors('authorized_to');
    }
}
