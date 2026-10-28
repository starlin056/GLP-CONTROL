<?php

namespace Tests\Feature;

use App\Models\CommercialPlan;
use App\Models\Company;
use App\Models\Payment;
use App\Models\Sale;
use App\Models\Station;
use App\Models\User;
use App\Services\Payments\PayPalCheckoutService;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SecurityBaselineTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlSeeder::class);
    }

    public function test_public_checkout_rejects_an_existing_company_tax_id(): void
    {
        $plan = CommercialPlan::where('code', 'esencial')->firstOrFail();
        Company::create(['legal_name' => 'Empresa existente', 'tax_id' => '131111111']);

        $this->post(route('checkout.store', $plan), [
            'customer_name' => 'Cliente Nuevo',
            'customer_email' => 'nuevo@example.com',
            'customer_phone' => '8095550101',
            'company_legal_name' => 'Otra empresa',
            'company_tax_id' => '131111111',
            'station_name' => 'Estación',
            'payment_method' => 'bank_transfer',
            'terms' => '1',
        ])->assertSessionHasErrors('company_tax_id');

        $this->assertDatabaseCount('checkout_orders', 0);
    }

    public function test_unsigned_paypal_webhook_is_rejected(): void
    {
        $this->postJson(route('webhooks.paypal'), ['event_type' => 'PAYMENT.CAPTURE.COMPLETED', 'id' => 'evt-1'])
            ->assertStatus(401);
    }

    public function test_paypal_capture_rejects_a_different_order_id(): void
    {
        config()->set('payments.paypal.enabled', true);
        config()->set('payments.paypal.client_id', 'test-client');
        config()->set('payments.paypal.client_secret', 'test-secret');
        config()->set('payments.paypal.api_base', 'https://api-m.sandbox.paypal.com');
        Http::fake([
            'api-m.sandbox.paypal.com/v1/oauth2/token' => Http::response(['access_token' => 'token-abc', 'expires_in' => 3600]),
            'api-m.sandbox.paypal.com/*' => Http::response([
                'purchase_units' => [[
                    'reference_id' => 'local-order',
                    'payments' => ['captures' => [[
                        'id' => 'CAP-1', 'status' => 'COMPLETED',
                        'amount' => ['currency_code' => 'DOP', 'value' => '10.00'],
                    ]]],
                ]],
            ]),
        ]);
        $plan = CommercialPlan::where('code', 'esencial')->firstOrFail();
        $company = Company::create(['legal_name' => 'GLP Demo']);
        $user = User::factory()->create(['company_id' => $company->id, 'role' => 'admin']);
        $order = \App\Models\CheckoutOrder::create([
            'uuid' => (string) Str::uuid(),
            'public_token' => Str::random(64),
            'request_ip_hash' => 'hash',
            'commercial_plan_id' => $plan->id,
            'company_id' => $company->id,
            'user_id' => $user->id,
            'customer_name' => $user->name,
            'customer_email' => $user->email,
            'company_legal_name' => $company->legal_name,
            'station_name' => 'Demo',
            'payment_method' => 'paypal',
            'order_type' => 'renewal',
            'status' => 'pending_payment',
            'currency' => 'DOP',
            'subtotal' => 10,
            'tax' => 0,
            'total' => 10,
            'plan_snapshot' => ['name' => 'Esencial'],
            'expires_at' => now()->addHour(),
        ]);
        Payment::create([
            'checkout_order_id' => $order->id,
            'provider' => 'paypal',
            'idempotency_key' => hash('sha256', $order->uuid.'|paypal'),
            'status' => 'pending',
            'amount' => 10,
            'currency' => 'DOP',
            'metadata' => ['paypal_order_id' => 'ORDER-STORED'],
        ]);

        $this->expectException(ValidationException::class);
        app(PayPalCheckoutService::class)->captureAndActivate($order, 'ORDER-OTHER', $user);
    }

    public function test_non_master_cannot_mass_assign_master_flag(): void
    {
        $user = User::create([
            'name' => 'Operador',
            'email' => 'operador@example.com',
            'password' => 'secret-password',
            'is_master' => true,
            'active' => true,
        ]);

        $this->assertFalse($user->fresh()->is_master);
    }

    public function test_positive_sale_rejects_credit_and_debit_note_types(): void
    {
        $company = Company::create(['legal_name' => 'Fiscal']);
        $station = Station::create(['company_id' => $company->id, 'code' => 'F-01', 'name' => 'Fiscal']);
        $user = User::factory()->create(['company_id' => $company->id, 'station_id' => $station->id, 'role' => 'owner']);

        $this->actingAs($user)->post(route('sales.store'), [
            'cash_shift_id' => 999,
            'dispenser_id' => 999,
            'operator_id' => $user->id,
            'quantity_mode' => 'gallons',
            'gallons' => 1,
            'payment_method' => 'cash',
            'amount_received' => 100,
            'document_type' => 'E34',
        ])->assertSessionHasErrors('document_type');
    }

    public function test_search_does_not_reveal_another_station_sale(): void
    {
        $company = Company::create(['legal_name' => 'Dos sucursales']);
        $first = Station::create(['company_id' => $company->id, 'code' => 'A', 'name' => 'Norte']);
        $second = Station::create(['company_id' => $company->id, 'code' => 'B', 'name' => 'Sur']);
        $user = User::factory()->create(['company_id' => $company->id, 'station_id' => $first->id, 'role' => 'owner']);
        \App\Models\License::where('company_id', $company->id)->update(['max_stations' => 2, 'max_users' => 10]);
        $tank = \App\Models\Tank::create(['station_id' => $second->id, 'code' => 'T', 'name' => 'Tanque', 'nominal_capacity_gallons' => 100, 'operational_capacity_gallons' => 100]);
        $dispenser = \App\Models\Dispenser::create(['station_id' => $second->id, 'tank_id' => $tank->id, 'code' => 'D', 'status' => 'available']);
        $shift = \App\Models\CashShift::create([
            'station_id' => $second->id, 'opened_by' => $user->id, 'shift_number' => 'T-SEC',
            'opening_cash' => 0, 'status' => 'open', 'opened_at' => now(),
        ]);
        Sale::create([
            'station_id' => $second->id, 'tank_id' => $tank->id, 'cash_shift_id' => $shift->id,
            'dispenser_id' => $dispenser->id, 'cashier_id' => $user->id, 'sale_number' => 'V-OCULTA',
            'gallons' => 1, 'unit_price' => 10, 'subtotal' => 10, 'total' => 10,
            'payment_method' => 'cash', 'customer_name' => 'Cliente Oculto Sur', 'status' => 'completed', 'sold_at' => now(),
        ]);

        $this->actingAs($user)->getJson(route('search', ['q' => 'Oculto']))
            ->assertOk()
            ->assertJsonMissing(['title' => 'Cliente Oculto Sur']);
    }
}
