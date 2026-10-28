<?php

namespace Tests\Feature;

use App\Models\BankTransferSubmission;
use App\Models\CheckoutOrder;
use App\Models\CommercialPlan;
use App\Models\Company;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class PaymentCancellationTest extends TestCase
{
    use RefreshDatabase;

    private User $master;
    private CommercialPlan $plan;

    protected function setUp(): void
    {
        parent::setUp();

        $this->master = User::factory()->create([
            'email' => 'master@glpcontrol.test',
            'password' => Hash::make('Master-Segura-2026!'),
            'is_master' => true,
            'active' => true,
        ]);

        $this->plan = CommercialPlan::where('code', 'profesional')->first() ?? CommercialPlan::create([
            'code' => 'profesional',
            'name' => 'Plan Profesional',
            'price' => 1300.00,
            'currency' => 'DOP',
            'billing_period_days' => 30,
            'max_users' => 5,
            'max_stations' => 2,
            'active' => true,
        ]);
    }

    public function test_master_can_cancel_pending_payment_order(): void
    {
        $order = CheckoutOrder::create([
            'uuid' => (string) Str::uuid(),
            'public_token' => Str::random(64),
            'commercial_plan_id' => $this->plan->id,
            'customer_name' => 'Juan Perez',
            'customer_email' => 'juan@example.com',
            'company_legal_name' => 'Gas Juan SRL',
            'station_name' => 'Estación Central',
            'payment_method' => 'bank_transfer',
            'status' => 'pending_payment',
            'currency' => 'DOP',
            'subtotal' => 1300.00,
            'tax' => 0,
            'total' => 1300.00,
            'plan_snapshot' => ['name' => 'Plan Profesional', 'billing_period_days' => 30, 'max_users' => 5, 'max_stations' => 2],
            'expires_at' => now()->addDays(3),
        ]);

        $response = $this->actingAs($this->master)
            ->from(route('master.payments.index'))
            ->post(route('master.payments.cancel', $order), [
                'admin_password' => 'Master-Segura-2026!',
                'cancellation_reason' => 'Cliente desistió de contratar el servicio.',
            ]);

        $response->assertRedirect(route('master.payments.index'));
        $response->assertSessionHas('status', 'Solicitud cancelada correctamente.');

        $order->refresh();
        $this->assertSame('cancelled', $order->status);
        $this->assertStringContainsString('Cliente desistió', $order->notes);

        $this->assertDatabaseHas('payment_events', [
            'checkout_order_id' => $order->id,
            'event_type' => 'order.cancelled',
            'status' => 'processed',
        ]);
    }

    public function test_master_can_cancel_pending_review_order_with_bank_transfer(): void
    {
        $order = CheckoutOrder::create([
            'uuid' => (string) Str::uuid(),
            'public_token' => Str::random(64),
            'commercial_plan_id' => $this->plan->id,
            'customer_name' => 'Maria Gonzalez',
            'customer_email' => 'maria@example.com',
            'company_legal_name' => 'Maria Gas SRL',
            'station_name' => 'Estación Este',
            'payment_method' => 'bank_transfer',
            'status' => 'pending_review',
            'currency' => 'DOP',
            'subtotal' => 1300.00,
            'tax' => 0,
            'total' => 1300.00,
            'plan_snapshot' => ['name' => 'Plan Profesional', 'billing_period_days' => 30, 'max_users' => 5, 'max_stations' => 2],
            'expires_at' => now()->addDays(3),
        ]);

        $payment = Payment::create([
            'checkout_order_id' => $order->id,
            'provider' => 'bank_transfer',
            'provider_payment_id' => 'BP-'.Str::random(10),
            'status' => 'pending',
            'currency' => 'DOP',
            'amount' => 1300.00,
            'idempotency_key' => Str::random(32),
        ]);

        $submission = BankTransferSubmission::create([
            'checkout_order_id' => $order->id,
            'payment_id' => $payment->id,
            'bank_name' => 'Banco Popular Dominicano',
            'account_holder' => 'GLP Control SRL',
            'reference' => 'REF-998877',
            'amount' => 1300.00,
            'receipt_path' => 'receipts/test.jpg',
            'receipt_mime_type' => 'image/jpeg',
            'receipt_size' => 1024,
            'receipt_sha256' => hash('sha256', 'dummy'),
            'transferred_at' => now(),
            'status' => 'pending',
        ]);

        $response = $this->actingAs($this->master)
            ->from(route('master.payments.show', $order))
            ->post(route('master.payments.cancel', $order), [
                'admin_password' => 'Master-Segura-2026!',
                'cancellation_reason' => 'Comprobante duplicado y solicitud cancelada.',
            ]);

        $response->assertRedirect(route('master.payments.show', $order));

        $order->refresh();
        $this->assertSame('cancelled', $order->status);

        $payment->refresh();
        $this->assertSame('cancelled', $payment->status);

        $submission->refresh();
        $this->assertSame('cancelled', $submission->status);
        $this->assertSame($this->master->id, $submission->reviewed_by);
        $this->assertStringContainsString('Comprobante duplicado', $submission->review_notes);
    }

    public function test_cancelling_requires_valid_master_password(): void
    {
        $order = CheckoutOrder::create([
            'uuid' => (string) Str::uuid(),
            'public_token' => Str::random(64),
            'commercial_plan_id' => $this->plan->id,
            'customer_name' => 'Pedro Test',
            'customer_email' => 'pedro@example.com',
            'company_legal_name' => 'Pedro Gas SRL',
            'station_name' => 'Estación Central',
            'payment_method' => 'bank_transfer',
            'status' => 'pending_payment',
            'currency' => 'DOP',
            'subtotal' => 1300.00,
            'tax' => 0,
            'total' => 1300.00,
            'plan_snapshot' => ['name' => 'Plan Profesional', 'billing_period_days' => 30, 'max_users' => 5, 'max_stations' => 2],
            'expires_at' => now()->addDays(3),
        ]);

        $response = $this->actingAs($this->master)
            ->post(route('master.payments.cancel', $order), [
                'admin_password' => 'Clave-Incorrecta-123',
                'cancellation_reason' => 'Motivo de prueba',
            ]);

        $response->assertSessionHasErrors('admin_password');

        $order->refresh();
        $this->assertSame('pending_payment', $order->status);
    }

    public function test_cannot_cancel_already_activated_order(): void
    {
        $order = CheckoutOrder::create([
            'uuid' => (string) Str::uuid(),
            'public_token' => Str::random(64),
            'commercial_plan_id' => $this->plan->id,
            'customer_name' => 'Activo Test',
            'customer_email' => 'activo@example.com',
            'company_legal_name' => 'Activo Gas SRL',
            'station_name' => 'Estación Activa',
            'payment_method' => 'bank_transfer',
            'status' => 'activated',
            'currency' => 'DOP',
            'subtotal' => 1300.00,
            'tax' => 0,
            'total' => 1300.00,
            'plan_snapshot' => ['name' => 'Plan Profesional', 'billing_period_days' => 30, 'max_users' => 5, 'max_stations' => 2],
            'expires_at' => now()->addDays(3),
        ]);

        $response = $this->actingAs($this->master)
            ->post(route('master.payments.cancel', $order), [
                'admin_password' => 'Master-Segura-2026!',
            ]);

        $response->assertStatus(422);

        $order->refresh();
        $this->assertSame('activated', $order->status);
    }

    public function test_non_master_user_cannot_cancel_order(): void
    {
        $this->seed(\Database\Seeders\AccessControlSeeder::class);

        $company = Company::create([
            'legal_name' => 'Empresa Regular, SRL',
            'trade_name' => 'Empresa Regular',
            'tax_id' => '130111222',
        ]);

        $station = \App\Models\Station::create([
            'company_id' => $company->id,
            'code' => 'EST-01',
            'name' => 'Estación Central',
        ]);

        $license = \App\Models\License::create([
            'company_id' => $company->id,
            'commercial_plan_id' => $this->plan->id,
            'name' => 'Licencia Operativa',
            'license_key' => 'TEST-LIC-KEY-999',
            'status' => 'active',
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDays(30),
            'max_users' => 5,
            'max_stations' => 2,
        ]);

        $role = \App\Models\Role::where('slug', 'cashier')->firstOrFail();

        $user = User::factory()->create([
            'email' => 'cajero@example.com',
            'company_id' => $company->id,
            'station_id' => $station->id,
            'role' => 'cashier',
            'role_id' => $role->id,
            'is_master' => false,
            'active' => true,
            'must_change_password' => false,
        ]);

        $order = CheckoutOrder::create([
            'uuid' => (string) Str::uuid(),
            'public_token' => Str::random(64),
            'commercial_plan_id' => $this->plan->id,
            'customer_name' => 'Prueba Test',
            'customer_email' => 'prueba@example.com',
            'company_legal_name' => 'Prueba Gas SRL',
            'station_name' => 'Estación 1',
            'payment_method' => 'bank_transfer',
            'status' => 'pending_payment',
            'currency' => 'DOP',
            'subtotal' => 1300.00,
            'tax' => 0,
            'total' => 1300.00,
            'plan_snapshot' => ['name' => 'Plan Profesional', 'billing_period_days' => 30, 'max_users' => 5, 'max_stations' => 2],
            'expires_at' => now()->addDays(3),
        ]);

        $response = $this->actingAs($user)
            ->post(route('master.payments.cancel', $order), [
                'admin_password' => 'cualquiera',
            ]);

        $response->assertForbidden();
    }
}
