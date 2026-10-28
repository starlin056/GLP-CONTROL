<?php

namespace Tests\Feature;

use App\Models\CommercialInquiry;
use App\Models\CommercialPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PublicLandingTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_home_explains_the_product_and_links_checkout(): void
    {
        $plan = CommercialPlan::where('code', 'profesional')->firstOrFail();

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Controla tu estación de GLP desde un solo lugar.', false)
            ->assertSee('Solicitar demostración')
            ->assertSee('Planes en pesos dominicanos')
            ->assertSee('RD$')
            ->assertSee('7,900')
            ->assertSee('cada 30 días')
            ->assertSee('Demostración visual')
            ->assertSee(route('checkout.create', $plan->code), false)
            ->assertSee(route('legal.privacy'))
            ->assertSee(route('login'))
            ->assertDontSee('+12.4%')
            ->assertDontSee('185,420');
    }

    public function test_authenticated_visitor_sees_the_panel_link(): void
    {
        $user = User::factory()->create(['is_master' => true, 'must_change_password' => false]);

        $this->actingAs($user)->get(route('home'))
            ->assertOk()
            ->assertSee('Ir a mi panel')
            ->assertSee(route('master.dashboard'), false);
    }

    public function test_demo_request_is_stored_once_and_rejects_invalid_input(): void
    {
        Mail::fake();

        $this->post(route('demo.store'), [
            'contact_name' => 'Ana Pérez',
            'company_name' => 'Estación Palma',
            'phone' => '809-555-0101',
            'email' => 'ana@estacion-palma.test',
            'message' => 'Quiero ver el punto de venta.',
            'privacy' => '1',
        ])->assertRedirect(route('home').'#demostracion');

        $this->assertSame(1, CommercialInquiry::count());
        $this->get(route('home'))->assertSee('Recibimos su solicitud de demostración');

        $this->post(route('demo.store'), [
            'contact_name' => 'Ana Pérez',
            'company_name' => 'Estación Palma',
            'phone' => '809-555-0101',
            'email' => 'ana@estacion-palma.test',
            'privacy' => '1',
        ])->assertRedirect(route('home').'#demostracion');
        $this->assertSame(1, CommercialInquiry::count());
    }

    public function test_demo_request_rejects_invalid_input(): void
    {
        $this->from(route('home'))->post(route('demo.store'), [
            'contact_name' => '',
            'company_name' => 'Otra',
            'phone' => '123',
            'email' => 'no-es-correo',
        ])->assertSessionHasErrors(['contact_name', 'email', 'privacy']);

        $this->assertSame(0, CommercialInquiry::count());
    }

    public function test_demo_honeypot_does_not_store_the_inquiry(): void
    {
        Mail::fake();

        $this->post(route('demo.store'), [
            'contact_name' => 'Bot',
            'company_name' => 'Spam',
            'phone' => '809-555-0199',
            'email' => 'bot@example.test',
            'privacy' => '1',
            'website' => 'https://spam.test',
        ])->assertRedirect(route('home').'#demostracion');

        $this->assertSame(0, CommercialInquiry::count());
    }
}
