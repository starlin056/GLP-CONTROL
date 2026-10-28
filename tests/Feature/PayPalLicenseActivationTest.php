<?php

namespace Tests\Feature;

use App\Models\CheckoutOrder;
use App\Models\CommercialPlan;
use App\Models\Company;
use App\Models\License;
use App\Models\Payment;
use App\Models\Station;
use App\Models\User;
use App\Services\Payments\OrderActivationService;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class PayPalLicenseActivationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlSeeder::class);
        config()->set('payments.paypal.enabled', true);
        config()->set('payments.paypal.mode', 'sandbox');
        config()->set('payments.paypal.client_id', 'test-client');
        config()->set('payments.paypal.client_secret', 'test-secret');
        config()->set('payments.paypal.api_base', 'https://api-m.sandbox.paypal.com');
    }

    public function test_paypal_capture_extends_license_end_date(): void
    {
        Http::fake([
            'api-m.sandbox.paypal.com/v1/oauth2/token' => Http::response(['access_token' => 'token-abc', 'expires_in' => 3600]),
            'api-m.sandbox.paypal.com/v2/checkout/orders/*' => Http::response([
                'purchase_units' => [[
                    'payments' => [
                        'captures' => [[
                            'id' => 'CAP-123',
                            'status' => 'COMPLETED',
                            'amount' => ['currency_code' => 'DOP', 'value' => '1500.00'],
                        ]],
                    ],
                ]],
            ]),
        ]);

        $plan = CommercialPlan::create([
            'code' => 'starter',
            'name' => 'Starter',
            'price' => 1500,
            'currency' => 'DOP',
            'billing_period_days' => 30,
            'max_users' => 5,
            'max_stations' => 1,
            'active' => true,
        ]);
        $company = Company::create(['legal_name' => 'GLP Demo']);
        $station = Station::create(['company_id' => $company->id, 'code' => 'D-01', 'name' => 'Demo']);
        $admin = User::factory()->create([
            'company_id' => $company->id,
            'station_id' => $station->id,
            'role' => 'admin',
            'active' => true,
            'must_change_password' => false,
        ]);
        License::where('company_id', $company->id)->delete();
        $license = License::create([
            'company_id' => $company->id,
            'commercial_plan_id' => $plan->id,
            'name' => 'Plan',
            'starts_at' => now()->subDays(10),
            'ends_at' => now()->addDays(5),
            'max_users' => 5,
            'status' => 'active',
        ]);

        $order = CheckoutOrder::create([
            'uuid' => (string) Str::uuid(),
            'public_token' => Str::random(64),
            'request_ip_hash' => 'hash',
            'commercial_plan_id' => $plan->id,
            'company_id' => $company->id,
            'user_id' => $admin->id,
            'customer_name' => $admin->name,
            'customer_email' => $admin->email,
            'customer_phone' => '8090000000',
            'company_legal_name' => $company->legal_name,
            'station_name' => $station->name,
            'payment_method' => 'paypal',
            'order_type' => 'renewal',
            'renewal_period' => '1_month',
            'status' => 'pending_payment',
            'currency' => 'DOP',
            'subtotal' => 1500,
            'tax' => 0,
            'total' => 1500,
            'days_to_add' => 30,
            'plan_snapshot' => $plan->toArray(),
            'expires_at' => now()->addDay(),
        ]);

        Payment::create([
            'checkout_order_id' => $order->id,
            'provider' => 'paypal',
            'idempotency_key' => hash('sha256', $order->uuid.'|paypal'),
            'status' => 'pending',
            'amount' => 1500,
            'currency' => 'DOP',
        ]);

        $previousEndsAt = $license->ends_at->copy();
        app(OrderActivationService::class)->activatePayPalCapture($order, 'CAP-123', 1500.00, 'DOP', $admin);

        $license->refresh();
        $this->assertTrue($license->ends_at->gt($previousEndsAt));
        $this->assertSame('activated', $order->fresh()->status);
    }

    public function test_second_paypal_capture_does_not_extend_license_again(): void
    {
        $plan = CommercialPlan::create([
            'code' => 'pro',
            'name' => 'Pro',
            'price' => 900,
            'currency' => 'DOP',
            'billing_period_days' => 30,
            'max_users' => 5,
            'max_stations' => 1,
            'active' => true,
        ]);
        $company = Company::create(['legal_name' => 'GLP Repeat']);
        $admin = User::factory()->create(['company_id' => $company->id, 'role' => 'admin', 'active' => true]);
        License::where('company_id', $company->id)->delete();
        $license = License::create([
            'company_id' => $company->id,
            'commercial_plan_id' => $plan->id,
            'name' => 'Plan',
            'starts_at' => now()->subDays(3),
            'ends_at' => now()->addDays(10),
            'max_users' => 5,
            'status' => 'active',
        ]);

        $order = CheckoutOrder::create([
            'uuid' => (string) Str::uuid(),
            'public_token' => Str::random(64),
            'request_ip_hash' => 'hash',
            'commercial_plan_id' => $plan->id,
            'company_id' => $company->id,
            'user_id' => $admin->id,
            'customer_name' => $admin->name,
            'customer_email' => $admin->email,
            'company_legal_name' => $company->legal_name,
            'station_name' => 'Main',
            'payment_method' => 'paypal',
            'order_type' => 'renewal',
            'status' => 'pending_payment',
            'currency' => 'DOP',
            'subtotal' => 900,
            'tax' => 0,
            'total' => 900,
            'days_to_add' => 30,
            'plan_snapshot' => $plan->toArray(),
            'expires_at' => now()->addDay(),
        ]);

        Payment::create([
            'checkout_order_id' => $order->id,
            'provider' => 'paypal',
            'idempotency_key' => hash('sha256', $order->uuid.'|paypal|dup'),
            'status' => 'pending',
            'amount' => 900,
            'currency' => 'DOP',
        ]);

        $service = app(OrderActivationService::class);
        $service->activatePayPalCapture($order, 'CAP-DUP-1', 900.00, 'DOP', $admin);
        $endsAfterFirst = $license->fresh()->ends_at;

        $result = $service->activatePayPalCapture($order->fresh(), 'CAP-DUP-1', 900.00, 'DOP', $admin);
        $this->assertTrue($result['already_activated']);
        $this->assertTrue($license->fresh()->ends_at->equalTo($endsAfterFirst));
    }

    public function test_paypal_capture_rejects_amount_mismatch(): void
    {
        $plan = CommercialPlan::create([
            'code' => 'basic',
            'name' => 'Basic',
            'price' => 2000,
            'currency' => 'DOP',
            'billing_period_days' => 30,
            'max_users' => 3,
            'max_stations' => 1,
            'active' => true,
        ]);
        $company = Company::create(['legal_name' => 'GLP Test']);
        $admin = User::factory()->create(['company_id' => $company->id, 'role' => 'admin', 'active' => true]);

        $order = CheckoutOrder::create([
            'uuid' => (string) Str::uuid(),
            'public_token' => Str::random(64),
            'request_ip_hash' => 'hash',
            'commercial_plan_id' => $plan->id,
            'company_id' => $company->id,
            'user_id' => $admin->id,
            'customer_name' => $admin->name,
            'customer_email' => $admin->email,
            'company_legal_name' => $company->legal_name,
            'station_name' => 'Main',
            'payment_method' => 'paypal',
            'status' => 'pending_payment',
            'currency' => 'DOP',
            'subtotal' => 2000,
            'tax' => 0,
            'total' => 2000,
            'plan_snapshot' => $plan->toArray(),
            'expires_at' => now()->addDay(),
        ]);

        Payment::create([
            'checkout_order_id' => $order->id,
            'provider' => 'paypal',
            'idempotency_key' => hash('sha256', $order->uuid.'|x'),
            'status' => 'pending',
            'amount' => 2000,
            'currency' => 'DOP',
        ]);

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        app(OrderActivationService::class)->activatePayPalCapture($order, 'CAP-999', 100.00, 'DOP', $admin);
    }
}
