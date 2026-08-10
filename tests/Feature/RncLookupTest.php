<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\CustomerTaxProfile;
use App\Models\Dispenser;
use App\Models\InvoiceTemplate;
use App\Models\Station;
use App\Models\Tank;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RncLookupTest extends TestCase
{
    use RefreshDatabase;

    public function test_rnc_lookup_is_tenant_scoped_and_persists_verified_business_data(): void
    {
        [$user, $station] = $this->setupUser();
        Http::fake([
            'api-dgii.dominicantechnology.com/*' => Http::response([
                'exito' => true,
                'fuente' => 'Interna',
                'data' => [
                    'rnc' => '133626268',
                    'razon_social' => 'RAXLOR SYSTEMS SRL',
                    'actividad_economica' => 'DISEÑO Y DESARROLLO DE SOFTWARE',
                    'fecha_inicio' => '04/02/2026',
                    'estado' => 'ACTIVO',
                    'regimen_pago' => 'NORMAL',
                ],
            ], 200),
        ]);

        $response = $this->actingAs($user)->getJson(route('sales.customer-rnc', ['customer_tax_id' => '133-626268']))
            ->assertOk()
            ->assertJsonPath('tax_id', '133626268')
            ->assertJsonPath('legal_name', 'RAXLOR SYSTEMS SRL')
            ->assertJsonPath('tax_status', 'ACTIVO');

        $profile = CustomerTaxProfile::firstOrFail();
        $this->assertSame($user->company_id, $profile->company_id);
        $this->assertSame('rnc', $profile->identification_type);
        $this->assertSame('04/02/2026', $profile->started_at->format('d/m/Y'));
        $this->assertSame($profile->id, $response->json('id'));

        $this->actingAs($user)->getJson(route('sales.customer-rnc', ['customer_tax_id' => '133626268']))->assertOk();
        Http::assertSentCount(1);
    }

    private function setupUser(): array
    {
        $company = Company::create(['legal_name' => 'GLP Test, SRL', 'tax_id' => '1-01-12345-6']);
        $template = InvoiceTemplate::create(['company_id' => $company->id, 'code' => 'thermal', 'name' => 'Térmica', 'description' => 'Recibo', 'paper_size' => 'LASER_80MM', 'show_qr' => true, 'show_tax_breakdown' => true, 'footer_text' => 'Gracias', 'primary_color' => '#111827', 'accent_color' => '#004EF5', 'active' => true]);
        $company->update(['selected_invoice_template_id' => $template->id]);
        $station = Station::create(['company_id' => $company->id, 'code' => 'TEST', 'name' => 'Estación Test', 'sale_price_per_gallon' => 100, 'sale_tax_rate' => 0]);
        $tank = Tank::create(['station_id' => $station->id, 'code' => 'TK-1', 'name' => 'Tanque', 'nominal_capacity_gallons' => 2000, 'operational_capacity_gallons' => 1800, 'minimum_reserve_gallons' => 100, 'average_cost_per_gallon' => 60]);
        Dispenser::create(['station_id' => $station->id, 'tank_id' => $tank->id, 'code' => 'D-01', 'status' => 'available']);
        $user = User::factory()->create(['company_id' => $company->id, 'station_id' => $station->id, 'role' => 'owner']);

        return [$user, $station];
    }
}
