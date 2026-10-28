<?php

namespace Tests\Feature;

use App\Models\CheckoutOrder;
use App\Models\CommercialPlan;
use App\Models\PaymentSetting;
use App\Models\Role;
use App\Models\User;
use App\Services\Payments\PaymentConfiguration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PaymentCheckoutWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_checkout_uses_server_price_and_hides_uncertified_cardnet(): void
    {
        $plan = CommercialPlan::where('code', 'esencial')->firstOrFail();
        config()->set('payments.cardnet', [
            'enabled' => true,
            'certified' => true,
            'integration_ready' => true,
            'merchant_id' => 'configured-but-no-certified-client',
            'terminal_id' => 'terminal',
            'endpoint' => 'https://payments.invalid',
            'api_key' => 'test-key',
            'webhook_secret' => 'test-secret',
        ]);

        $this->get(route('checkout.create', $plan))
            ->assertOk()
            ->assertSee('Transferencia bancaria')
            ->assertSee('Se habilitará después de completar')
            ->assertSee(route('legal.terms'))
            ->assertSee(route('legal.privacy'))
            ->assertSee(route('legal.security'))
            ->assertDontSee('name="payment_method" value="cardnet"', false);

        $this->fakeActiveRnc('132000001', 'Cliente GLP SRL', 'Cliente GLP');
        $this->post(route('checkout.store', $plan), [
            'customer_name' => 'Cliente Prueba',
            'customer_email' => 'cliente@example.com',
            'customer_phone' => '8095550000',
            'company_legal_name' => 'Cliente GLP SRL',
            'company_trade_name' => 'Cliente GLP',
            'company_tax_id' => '132000001',
            'station_name' => 'Estación Cliente',
            'payment_method' => 'bank_transfer',
            'terms' => '1',
            'price' => '1.00',
        ])->assertRedirect();

        $order = CheckoutOrder::firstOrFail();
        $this->assertSame((float) $plan->price, (float) $order->total);
        $this->assertSame('pending_payment', $order->status);
        $acceptance = $order->events()->where('event_type', 'order.created')->firstOrFail()->payload['legal_acceptance'];
        $this->assertSame(config('legal.version'), $acceptance['terms_version']);
        $this->assertSame(config('legal.version'), $acceptance['privacy_version']);
        $this->assertSame(config('legal.version'), $acceptance['security_policy_version']);
        $this->assertNotEmpty($acceptance['accepted_at']);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $acceptance['request_ip_hash']);

        $this->post(route('checkout.store', $plan), [
            'customer_name' => 'Cliente Prueba',
            'customer_email' => 'cliente@example.com',
            'company_legal_name' => 'Cliente GLP SRL',
            'station_name' => 'Estación Cliente',
            'payment_method' => 'cardnet',
            'terms' => '1',
        ])->assertSessionHasErrors('payment_method');
    }

    public function test_bank_transfer_approval_provisions_company_license_and_administrator_once(): void
    {
        Storage::fake('local');
        $plan = CommercialPlan::where('code', 'profesional')->firstOrFail();
        Role::create([
            'name' => 'Administrador',
            'slug' => 'admin',
            'description' => 'Administrador de empresa',
            'is_system' => true,
            'active' => true,
        ]);
        $master = User::factory()->create([
            'name' => 'Master',
            'email' => 'master@example.com',
            'password' => Hash::make('Master-Segura-2026!'),
            'is_master' => true,
            'must_change_password' => false,
        ]);

        $this->fakeActiveRnc('132000009', 'Nueva Empresa GLP SRL', 'Nueva GLP');
        $this->post(route('checkout.store', $plan), [
            'customer_name' => 'Administradora Cliente',
            'customer_email' => 'admin@cliente.test',
            'customer_phone' => '8095551111',
            'company_legal_name' => 'Nueva Empresa GLP SRL',
            'company_trade_name' => 'Nueva GLP',
            'company_tax_id' => '132000009',
            'station_name' => 'Estación Norte',
            'payment_method' => 'bank_transfer',
            'terms' => '1',
        ])->assertRedirect();
        $order = CheckoutOrder::firstOrFail();

        $this->post(route('checkout.transfer.store', [
            'checkoutOrder' => $order,
            'token' => $order->public_token,
        ]), [
            'token' => $order->public_token,
            'bank_name' => 'Banco de Prueba',
            'account_holder' => 'Nueva Empresa GLP SRL',
            'reference' => 'TRX-UNICA-001',
            'transferred_at' => now()->format('Y-m-d H:i:s'),
            'amount' => $order->total,
            'receipt' => UploadedFile::fake()->image('comprobante.jpg'),
        ])->assertRedirect();

        $this->assertSame('pending_review', $order->fresh()->status);
        $this->actingAs($master)->post(route('master.payments.approve', $order), [
            'admin_password' => 'Master-Segura-2026!',
            'review_notes' => 'Monto y referencia confirmados.',
        ])->assertOk()->assertSee('Licencia activada');

        $order->refresh();
        $this->assertSame('activated', $order->status);
        $this->assertNotNull($order->company_id);
        $this->assertNotNull($order->user_id);
        $this->assertDatabaseHas('licenses', [
            'checkout_order_id' => $order->id,
            'commercial_plan_id' => $plan->id,
            'max_users' => $plan->max_users,
            'max_stations' => $plan->max_stations,
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('users', [
            'id' => $order->user_id,
            'company_id' => $order->company_id,
            'email' => 'admin@cliente.test',
            'must_change_password' => true,
        ]);
        $this->assertDatabaseCount('licenses', 1);

        $this->actingAs($master)->post(route('master.payments.approve', $order), [
            'admin_password' => 'Master-Segura-2026!',
        ])->assertOk();
        $this->assertDatabaseCount('licenses', 1);

        $this->actingAs($master)->post(route('master.payments.issue', $order), [
            'action' => 'chargeback',
            'notes' => 'Contracargo CB-2026-001 confirmado por el banco.',
            'admin_password' => 'Master-Segura-2026!',
        ])->assertRedirect(route('master.payments.show', $order));

        $order->refresh();
        $this->assertSame('disputed', $order->status);
        $this->assertDatabaseHas('payments', [
            'checkout_order_id' => $order->id,
            'status' => 'chargeback',
        ]);
        $this->assertDatabaseHas('licenses', [
            'checkout_order_id' => $order->id,
            'status' => 'suspended',
        ]);
        $this->assertDatabaseHas('payment_events', [
            'checkout_order_id' => $order->id,
            'event_type' => 'payment.chargeback',
            'status' => 'processed',
        ]);
        $this->assertDatabaseHas('companies', ['id' => $order->company_id]);
        $this->assertDatabaseHas('users', ['id' => $order->user_id]);
        $this->assertDatabaseCount('licenses', 1);
    }

    public function test_public_checkout_rejects_random_identity_and_an_unknown_rnc(): void
    {
        $plan = CommercialPlan::where('code', 'esencial')->firstOrFail();
        Http::fake([
            'rnc.megaplus.com.do/*' => Http::response(['error' => true, 'mensaje' => 'No encontrado'], 404),
        ]);

        $this->post(route('checkout.store', $plan), [
            'customer_name' => 'juan',
            'customer_email' => 'scscscscscs@gmail.com',
            'customer_phone' => 'scscscsc',
            'company_legal_name' => 'scssccscsc',
            'company_trade_name' => 'scscssc',
            'company_tax_id' => 'scscsccssssssssss',
            'station_name' => 'Estación principal',
            'payment_method' => 'bank_transfer',
            'terms' => '1',
        ])->assertSessionHasErrors(['customer_name', 'customer_email', 'customer_phone', 'company_tax_id', 'company_trade_name']);

        $this->assertDatabaseCount('checkout_orders', 0);
    }

    public function test_master_payment_settings_encrypt_sensitive_bank_data(): void
    {
        $master = User::factory()->create([
            'password' => Hash::make('Master-Segura-2026!'),
            'is_master' => true,
            'must_change_password' => false,
        ]);

        $this->actingAs($master)->put(route('master.payments.settings.update'), [
            'bank_transfer_enabled' => '1',
            'bank_name' => 'Banco Comercial',
            'account_holder' => 'GLP Control SRL',
            'account_type' => 'Corriente',
            'account_number' => '1234567890',
            'identity' => '131000001',
            'instructions' => 'Use el UUID de la orden como referencia.',
            'cardnet_status' => 'requested',
            'cardnet_notes' => 'Afiliación comercial en proceso.',
        ])->assertRedirect();

        $settings = PaymentSetting::firstOrFail();
        $this->assertSame('1234567890', $settings->account_number);
        $this->assertSame('131000001', $settings->identity);
        $this->assertNotSame('1234567890', DB::table('payment_settings')->value('account_number'));
        $this->assertNotSame('131000001', DB::table('payment_settings')->value('identity'));

        $bank = app(PaymentConfiguration::class)->bankTransfer();
        $this->assertTrue($bank['enabled']);
        $this->assertSame('Banco Comercial', $bank['bank_name']);
        $this->assertSame('1234567890', $bank['account_number']);
    }

    public function test_security_headers_are_present_on_public_pages(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Content-Security-Policy');
    }

    private function fakeActiveRnc(string $rnc, string $legalName, string $tradeName = ''): void
    {
        Http::fake([
            'rnc.megaplus.com.do/*' => Http::response([
                'error' => false,
                'nombre_razon_social' => $legalName,
                'nombre_comercial' => $tradeName,
                'estado' => 'ACTIVO',
                'rnc_consultado' => $rnc,
            ], 200),
        ]);
    }
}
