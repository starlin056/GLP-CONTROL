<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Station;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SystemUpdatesAndRoadmapTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $company = Company::create([
            'legal_name' => 'GLP Dominicana, SRL',
            'trade_name' => 'GLP Dominicana',
            'tax_id' => '130999999',
        ]);

        $station = Station::create([
            'company_id' => $company->id,
            'code' => 'ST-01',
            'name' => 'Estación Central',
        ]);

        $this->user = User::factory()->create([
            'name' => 'Carlos Administrador',
            'email' => 'carlos@glpdominicana.com',
            'password' => Hash::make('ClaveSegura-2026!'),
            'company_id' => $company->id,
            'station_id' => $station->id,
            'role' => 'admin',
            'active' => true,
            'must_change_password' => false,
        ]);
    }

    public function test_guest_is_redirected_to_login_from_system_updates(): void
    {
        $response = $this->getJson(route('system-updates'));
        $response->assertUnauthorized();
    }

    public function test_authenticated_user_receives_complete_updates_and_roadmap(): void
    {
        $response = $this->actingAs($this->user)->getJson(route('system-updates'));

        $response->assertOk()
            ->assertJsonStructure([
                'version',
                'title',
                'subtitle',
                'items' => [
                    '*' => ['tag', 'tag_color', 'icon', 'title', 'message'],
                ],
                'notice',
            ]);

        $data = $response->json();
        $this->assertSame(config('app.version'), $data['version']);

        $titlesAndMessages = collect($data['items'])->map(fn($item) => $item['title'] . ' ' . $item['message'])->implode(' ');

        // Verificaciones de Seguridad (2FA, Dispositivos)
        $this->assertStringContainsString('2FA', $titlesAndMessages);
        $this->assertStringContainsString('Recordar este dispositivo', $titlesAndMessages);

        // Verificaciones de Optimización y Rendimiento
        $this->assertStringContainsString('Rendimiento', $titlesAndMessages);
        $this->assertStringContainsString('Optimizad', $titlesAndMessages);

        // Verificaciones de Facturación Electrónica DGII
        $this->assertStringContainsString('Facturación Electrónica DGII', $titlesAndMessages);
        $this->assertStringContainsString('e-CF', $titlesAndMessages);
        $this->assertStringContainsString('E31', $titlesAndMessages);
        $this->assertStringContainsString('E32', $titlesAndMessages);
        $this->assertStringContainsString('E34', $titlesAndMessages);

        // Verificaciones de Buscador Global
        $this->assertStringContainsString('Buscador Global Inteligente', $titlesAndMessages);
        $this->assertStringContainsString('Ctrl+K', $titlesAndMessages);

        // Verificaciones de Diseño Responsivo y Multiplataforma
        $this->assertStringContainsString('Responsivo Multiplataforma', $titlesAndMessages);
        $this->assertStringContainsString('PWA', $titlesAndMessages);

        // Verificaciones de Delivery y Reparto de Gas a Domicilio
        $this->assertStringContainsString('Delivery', $titlesAndMessages);
        $this->assertStringContainsString('domicilio', $titlesAndMessages);

        // Verificaciones de Ventas en Línea
        $this->assertStringContainsString('Ventas en Línea', $titlesAndMessages);
        $this->assertStringContainsString('Consulta de RNC y cédula ante la DGII', $titlesAndMessages);
        $this->assertStringContainsString('cuentas por cobrar', $titlesAndMessages);
        $this->assertStringContainsString('Cobro mensual de 30 días', $titlesAndMessages);

        // Verificaciones de Renovación de Licencia y 10% de descuento
        $this->assertStringContainsString('10%', $titlesAndMessages);
        $this->assertStringContainsString('Banco Popular', $titlesAndMessages);

        // Verificación de Estados (completadas vs en desarrollo)
        $items = collect($data['items']);
        $this->assertTrue($items[0]['priority'] ?? false);
        $this->assertStringContainsString('Producción Oficial DGII', $items[0]['title']);
        $this->assertTrue($items[1]['priority'] ?? false);
        $this->assertStringContainsString('Facturación Electrónica DGII', $items[1]['title']);
        $this->assertStringContainsString('MSeller', $items[1]['title']);
        $this->assertTrue($items[2]['priority'] ?? false);
        $this->assertStringContainsString('Buscador Global', $items[2]['title']);
        $this->assertStringContainsString('Cotizaciones de gas propano en el punto de venta', $items[3]['title']);
        $this->assertStringContainsString('descuento en porcentaje', $items[3]['message']);
        $this->assertSame('2026.11.05-v1.0.0.2', $data['revision']);

        $completedItems = $items->where('status', 'completed');
        $inProgressItems = $items->where('status', 'in_progress');
        $pendingItems = $items->where('status', 'pending');

        $this->assertGreaterThanOrEqual(4, $completedItems->count());
        $this->assertTrue($completedItems->pluck('title')->contains(fn($t) => str_contains($t, 'Facturación Electrónica DGII')));
        $this->assertTrue($completedItems->pluck('title')->contains(fn($t) => str_contains($t, 'Buscador Global')));
        $this->assertTrue($completedItems->pluck('title')->contains(fn($t) => str_contains($t, 'Responsivo Multiplataforma')));
        $this->assertTrue($inProgressItems->pluck('title')->contains(fn($t) => str_contains($t, 'Delivery')));
        $this->assertTrue($pendingItems->pluck('title')->contains(fn($t) => str_contains($t, 'Ventas en Línea')));

        // Verificación de Notice
        $this->assertStringContainsString('GLP Control', $data['notice']);
        $this->assertStringContainsString('Facturación Electrónica DGII', $data['notice']);
    }

    public function test_navbar_and_sidebar_contain_updates_trigger_and_version(): void
    {
        $response = $this->actingAs($this->user)->get(route('dashboard'));

        $response->assertOk();
        $response->assertSee('v' . config('app.version'));
        $response->assertSee('open-system-updates-btn');
        $response->assertSee('system-updates-modal');
        $response->assertSee('dashboard-updates-banner');
        $response->assertSee('dismiss-dashboard-banner');
        $response->assertSee('Novedades');
        $response->assertSee('Nuevas Funciones Listas');
        $response->assertSee('Facturación e-CF DGII');
        $response->assertSee('Buscador Global (Ctrl+K)');
        $response->assertSee('Diseño Responsivo y PWA');
        $response->assertSee('Consulta de RNC DGII');
        $response->assertSee('Cobro mensual de 30 días');
        $response->assertSee('data-announce-updates="0"', false);
        $response->assertSee('cotizaciones de gas propano en el punto de venta', false);
    }

    public function test_login_opens_the_updates_notice_on_the_next_screen(): void
    {
        $this->user->company->forceFill(['active' => true])->save();

        $this->post(route('login.store'), [
            'email' => $this->user->email,
            'password' => 'ClaveSegura-2026!',
            'access_type' => 'tenant',
        ])->assertRedirect(route('dashboard'));

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('data-announce-updates="1"', false);

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('data-announce-updates="0"', false);
    }
}
