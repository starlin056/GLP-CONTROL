<?php

namespace Tests\Feature;

use App\Models\CashShift;
use App\Models\CheckoutOrder;
use App\Models\CommercialPlan;
use App\Models\Company;
use App\Models\Dispenser;
use App\Models\FiscalAuthorization;
use App\Models\Invoice;
use App\Models\License;
use App\Models\LicenseAssignment;
use App\Models\Sale;
use App\Models\Station;
use App\Models\Tank;
use App\Models\User;
use App\Services\InvoiceService;
use App\Services\LicenseService;
use App\Services\Payments\OrderActivationService;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class FiscalInvoiceLimitationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlSeeder::class);
        config()->set('security.mfa.required', false);
    }

    private function createMasterUser(): User
    {
        return User::factory()->create([
            'role' => 'master',
            'is_master' => true,
            'active' => true,
        ]);
    }

    private function operationalSetup(int $maxFiscal = 50, float $extraPrice = 1.00, bool $allowOverage = true): array
    {
        $plan = CommercialPlan::create([
            'code' => 'plan-basico-glp-test',
            'name' => 'Plan Básico GLP Test',
            'price' => 1500.00,
            'currency' => 'DOP',
            'billing_period_days' => 30,
            'max_users' => 5,
            'max_stations' => 2,
            'max_fiscal_invoices' => $maxFiscal,
            'extra_fiscal_invoice_price' => $extraPrice,
            'allow_overage' => $allowOverage,
            'sort_order' => 1,
            'active' => true,
        ]);

        $company = Company::create([
            'legal_name' => 'Estación Central SRL',
            'trade_name' => 'Central Gas',
            'tax_id' => '130123456',
            'active' => true,
        ]);

        $station = Station::create([
            'company_id' => $company->id,
            'name' => 'Estación 1',
            'code' => 'EST-01',
            'address' => 'Av. Central 123',
            'sale_price_per_gallon' => 135.50,
            'active' => true,
        ]);

        $tank = Tank::create([
            'station_id' => $station->id,
            'code' => 'TK-01',
            'name' => 'Tanque Principal',
            'nominal_capacity_gallons' => 10000,
            'operational_capacity_gallons' => 8500,
            'minimum_reserve_gallons' => 200,
        ]);

        $dispenser = Dispenser::create([
            'station_id' => $station->id,
            'tank_id' => $tank->id,
            'code' => 'M1',
            'status' => 'available',
        ]);

        $user = User::factory()->create([
            'company_id' => $company->id,
            'station_id' => $station->id,
            'role' => 'admin',
            'active' => true,
            'must_change_password' => false,
        ]);

        $shift = CashShift::create([
            'station_id' => $station->id,
            'opened_by' => $user->id,
            'shift_number' => 'T-001',
            'opening_cash' => 500,
            'status' => 'open',
            'opened_at' => now(),
        ]);

        // Aseguramos que la licencia activa de la empresa sea la que configuramos con los parámetros del test
        $company->licenses()->delete();

        $license = License::create([
            'company_id' => $company->id,
            'commercial_plan_id' => $plan->id,
            'name' => 'Licencia Activa',
            'status' => 'active',
            'max_users' => 5,
            'max_stations' => 2,
            'max_fiscal_invoices' => $maxFiscal,
            'extra_fiscal_invoice_price' => $extraPrice,
            'allow_overage' => $allowOverage,
            'starts_at' => now()->subDays(10),
            'ends_at' => now()->addDays(20),
            'fiscal_cycle_starts_at' => now()->subDays(10),
        ]);

        LicenseAssignment::create([
            'license_id' => $license->id,
            'user_id' => $user->id,
            'status' => 'active',
            'activated_at' => now()->subDays(10),
            'expires_at' => $license->ends_at,
        ]);

        FiscalAuthorization::create([
            'company_id' => $company->id,
            'document_type' => 'E32',
            'series' => 'E32',
            'authorized_from' => 1,
            'authorized_to' => 1000,
            'used_count' => 0,
            'registered_at' => now()->subMonth(),
            'valid_until' => now()->addYear(),
            'active' => true,
        ]);

        return [$company, $license, $plan, $station, $tank, $dispenser, $user, $shift];
    }

    private function createTestInvoice(Company $company, string $ncf, ?\Carbon\Carbon $issuedAt = null): Invoice
    {
        return Invoice::create([
            'company_id' => $company->id,
            'public_token' => (string) \Illuminate\Support\Str::uuid(),
            'verification_signature' => hash('sha256', $ncf),
            'ncf' => $ncf,
            'sequence' => 1,
            'document_type' => 'E32',
            'currency' => 'DOP',
            'customer_name' => 'Consumidor Final',
            'issued_at' => $issuedAt ?? now(),
            'subtotal' => 100,
            'tax' => 0,
            'total' => 100,
            'status' => 'issued',
        ]);
    }

    public function test_master_can_create_and_update_commercial_plan_with_fiscal_limits(): void
    {
        $master = $this->createMasterUser();

        // 1. Crear plan
        $response = $this->actingAs($master)
            ->from(route('master.plans.index'))
            ->post(route('master.plans.store'), [
                'code' => 'plan-pro-50',
                'name' => 'Plan Pro 50',
                'price' => 2500.00,
                'currency' => 'DOP',
                'billing_period_days' => 30,
                'max_users' => 10,
                'max_stations' => 3,
                'max_fiscal_invoices' => 50,
                'extra_fiscal_invoice_price' => 1.25,
                'sort_order' => 1,
                'allow_overage' => 1,
                'active' => 1,
            ]);

        $response->assertRedirect(route('master.plans.index'));

        $this->assertDatabaseHas('commercial_plans', [
            'code' => 'plan-pro-50',
            'max_fiscal_invoices' => 50,
            'extra_fiscal_invoice_price' => 1.25,
            'allow_overage' => true,
        ]);

        $plan = CommercialPlan::where('code', 'plan-pro-50')->firstOrFail();

        // 2. Modificar plan
        $updateResponse = $this->actingAs($master)
            ->from(route('master.plans.index'))
            ->put(route('master.plans.update', $plan), [
                'code' => 'plan-pro-50',
                'name' => 'Plan Pro 100 Modificado',
                'price' => 3000.00,
                'currency' => 'DOP',
                'billing_period_days' => 30,
                'max_users' => 15,
                'max_stations' => 4,
                'max_fiscal_invoices' => 100,
                'extra_fiscal_invoice_price' => 2.00,
                'sort_order' => 1,
                'allow_overage' => 0,
                'active' => 1,
            ]);

        $updateResponse->assertRedirect(route('master.plans.index'));

        $this->assertDatabaseHas('commercial_plans', [
            'id' => $plan->id,
            'max_fiscal_invoices' => 100,
            'extra_fiscal_invoice_price' => 2.00,
            'allow_overage' => false,
        ]);
    }

    public function test_master_can_create_and_update_license_with_fiscal_limits(): void
    {
        $master = $this->createMasterUser();
        $company = Company::create(['legal_name' => 'Gas del Sur SRL', 'trade_name' => 'Gas Sur']);

        // 1. Crear licencia con límites personalizados
        $response = $this->actingAs($master)
            ->from(route('master.licenses.index'))
            ->post(route('master.licenses.store'), [
                'company_id' => $company->id,
                'name' => 'Licencia Especial Gas Sur',
                'max_users' => 8,
                'starts_at' => now()->format('Y-m-d'),
                'ends_at' => now()->addDays(30)->format('Y-m-d'),
                'status' => 'active',
                'max_fiscal_invoices' => 80,
                'extra_fiscal_invoice_price' => 1.50,
                'allow_overage' => 1,
            ]);

        $response->assertRedirect(route('master.licenses.index'));

        $this->assertDatabaseHas('licenses', [
            'company_id' => $company->id,
            'max_fiscal_invoices' => 80,
            'extra_fiscal_invoice_price' => 1.50,
            'allow_overage' => true,
        ]);

        $license = License::where('company_id', $company->id)->latest('id')->firstOrFail();

        // 2. Modificar licencia
        $updateResponse = $this->actingAs($master)
            ->from(route('master.licenses.index'))
            ->put(route('master.licenses.update', $license), [
                'company_id' => $company->id,
                'name' => 'Licencia Especial Modificada',
                'max_users' => 10,
                'starts_at' => now()->format('Y-m-d'),
                'ends_at' => now()->addDays(60)->format('Y-m-d'),
                'status' => 'active',
                'max_fiscal_invoices' => 150,
                'extra_fiscal_invoice_price' => 0.75,
                'allow_overage' => 0,
            ]);

        $updateResponse->assertRedirect(route('master.licenses.index'));

        $this->assertDatabaseHas('licenses', [
            'id' => $license->id,
            'max_fiscal_invoices' => 150,
            'extra_fiscal_invoice_price' => 0.75,
            'allow_overage' => false,
        ]);
    }

    public function test_fiscal_invoice_usage_calculation(): void
    {
        [$company, $license] = $this->operationalSetup(maxFiscal: 2, extraPrice: 1.50, allowOverage: true);
        $service = app(LicenseService::class);

        // Sin facturas emitidas
        $usage = $service->getFiscalInvoiceUsage($company);
        $this->assertSame(2, $usage['included']);
        $this->assertSame(0, $usage['used']);
        $this->assertSame(2, $usage['remaining']);
        $this->assertSame(0, $usage['extra']);
        $this->assertEquals(0.00, $usage['extra_amount']);
        $this->assertFalse($usage['is_limit_reached']);

        // Crear 1 factura fiscal
        $this->createTestInvoice($company, 'E320000000001');

        $usage = $service->getFiscalInvoiceUsage($company);
        $this->assertSame(1, $usage['used']);
        $this->assertSame(1, $usage['remaining']);
        $this->assertSame(0, $usage['extra']);
        $this->assertFalse($usage['is_limit_reached']);

        // Crear 2da factura fiscal (alcanza el límite de 2)
        $this->createTestInvoice($company, 'E320000000002');

        $usage = $service->getFiscalInvoiceUsage($company);
        $this->assertSame(2, $usage['used']);
        $this->assertSame(0, $usage['remaining']);
        $this->assertSame(0, $usage['extra']);
        $this->assertTrue($usage['is_limit_reached']);

        // Crear 3ra factura fiscal (1 excedente)
        $this->createTestInvoice($company, 'E320000000003');

        $usage = $service->getFiscalInvoiceUsage($company);
        $this->assertSame(3, $usage['used']);
        $this->assertSame(0, $usage['remaining']);
        $this->assertSame(1, $usage['extra']);
        $this->assertEquals(1.50, $usage['extra_amount']);
        $this->assertTrue($usage['is_limit_reached']);
    }

    public function test_issuing_invoice_is_blocked_when_limit_reached_and_overage_not_allowed(): void
    {
        [$company, $license, $plan, $station, $tank, $dispenser, $user, $shift] = $this->operationalSetup(
            maxFiscal: 1,
            extraPrice: 1.00,
            allowOverage: false
        );

        $invoiceService = app(InvoiceService::class);

        // 1. Emitir la 1ra factura fiscal (permitida)
        $inv1 = $invoiceService->issue($user, [
            'document_type' => 'E32',
            'subtotal' => 677.50,
            'total' => 677.50,
        ]);
        $this->assertNotNull($inv1->ncf);

        // 2. Intentar emitir la 2da factura fiscal (debe ser bloqueada con ValidationException)
        $this->expectException(ValidationException::class);
        $invoiceService->issue($user, [
            'document_type' => 'E32',
            'subtotal' => 677.50,
            'total' => 677.50,
        ]);
    }

    public function test_issuing_invoice_is_permitted_when_limit_reached_and_overage_is_allowed(): void
    {
        [$company, $license, $plan, $station, $tank, $dispenser, $user, $shift] = $this->operationalSetup(
            maxFiscal: 1,
            extraPrice: 2.00,
            allowOverage: true
        );

        $invoiceService = app(InvoiceService::class);

        // 1ra factura (incluida)
        $inv1 = $invoiceService->issue($user, [
            'document_type' => 'E32',
            'subtotal' => 677.50,
            'total' => 677.50,
        ]);
        $this->assertNotNull($inv1->ncf);

        // 2da factura (excedente permitida)
        $inv2 = $invoiceService->issue($user, [
            'document_type' => 'E32',
            'subtotal' => 677.50,
            'total' => 677.50,
        ]);
        $this->assertNotNull($inv2->ncf);

        // Verificar uso acumulado
        $usage = app(LicenseService::class)->getFiscalInvoiceUsage($company);
        $this->assertSame(2, $usage['used']);
        $this->assertSame(1, $usage['extra']);
        $this->assertEquals(2.00, $usage['extra_amount']);
    }

    public function test_renewal_pricing_and_order_includes_fiscal_overage_surcharge(): void
    {
        [$company, $license, $plan, $station, $tank, $dispenser, $user] = $this->operationalSetup(
            maxFiscal: 1,
            extraPrice: 1.50,
            allowOverage: true
        );

        Storage::fake('payment-receipts');

        // Emitir 3 facturas fiscales (1 gratis + 2 extras = RD$ 3.00)
        for ($i = 1; $i <= 3; $i++) {
            $this->createTestInvoice($company, "E32000000000{$i}");
        }

        // Acceder a la pantalla de pago
        $response = $this->actingAs($user)->get(route('license.pay'));
        $response->assertOk();
        $response->assertSee('Consumo de Comprobantes Fiscales');
        $response->assertSee('3 emitidos de 1 incluidos');
        $response->assertSee('+2 excedentes (RD$ 3.00)');

        // Plan base mensual: RD$ 1,500.00 + RD$ 3.00 = RD$ 1,503.00
        $expectedMonthlyTotal = 1503.00;

        // Registrar comprobante de pago por transferencia
        $receipt = UploadedFile::fake()->image('comprobante.jpg');
        $postResponse = $this->actingAs($user)
            ->from(route('license.pay'))
            ->post(route('license.pay.submit'), [
            'renewal_period' => '1_month',
            'bank_name' => 'Banco BHD León',
            'account_holder' => 'Estación Central SRL',
            'reference' => 'BHD-994422',
            'transferred_at' => now()->format('Y-m-d\TH:i'),
            'amount' => $expectedMonthlyTotal,
            'receipt' => $receipt,
        ]);

        $postResponse->assertRedirect(route('license.pay'));

        // Verificar que la orden de checkout guardó la auditoría de comprobantes
        $this->assertDatabaseHas('checkout_orders', [
            'company_id' => $company->id,
            'status' => 'pending_review',
            'fiscal_invoices_included' => 1,
            'fiscal_invoices_used' => 3,
            'fiscal_invoices_extra' => 2,
            'fiscal_extra_amount' => 3.00,
            'total' => $expectedMonthlyTotal,
        ]);
    }

    public function test_approving_renewal_resets_fiscal_cycle(): void
    {
        [$company, $license, $plan, $station, $tank, $dispenser, $user] = $this->operationalSetup(
            maxFiscal: 2,
            extraPrice: 1.00,
            allowOverage: true
        );

        $licenseService = app(LicenseService::class);

        // Crear 4 facturas en el ciclo
        for ($i = 1; $i <= 4; $i++) {
            $this->createTestInvoice($company, "E32000000000{$i}", now()->subMinutes(10));
        }

        $usageBefore = $licenseService->getFiscalInvoiceUsage($company);
        $this->assertSame(4, $usageBefore['used']);
        $this->assertSame(2, $usageBefore['extra']);
        $this->assertEquals(2.00, $usageBefore['extra_amount']);

        // Registrar una orden de transferencia completa a través del endpoint
        Storage::fake('payment-receipts');
        $receipt = UploadedFile::fake()->image('recibo_transfer.jpg');
        $monthlyExpectedTotal = 1500.00 + 2.00; // Plan base + 2 extras a 1.00 = 1502.00

        $this->actingAs($user)
            ->from(route('license.pay'))
            ->post(route('license.pay.submit'), [
                'renewal_period' => '1_month',
                'bank_name' => 'Banco BHD',
                'account_holder' => 'Estación Central SRL',
                'reference' => 'REF-RESET-123',
                'transferred_at' => now()->format('Y-m-d\TH:i'),
                'amount' => $monthlyExpectedTotal,
                'receipt' => $receipt,
            ])->assertRedirect(route('license.pay'));

        $order = CheckoutOrder::where('company_id', $company->id)->latest('id')->firstOrFail();
        $this->assertEquals(2.00, (float) $order->fiscal_extra_amount);

        // Master aprueba la transferencia
        $master = $this->createMasterUser();
        $activationService = app(OrderActivationService::class);
        $activationService->activateBankTransfer($order, $master);

        // La licencia debe tener fiscal_cycle_starts_at reseteado al momento de aprobación
        $license->refresh();
        $this->assertNotNull($license->fiscal_cycle_starts_at);

        // El conteo fiscal para el nuevo ciclo debe haber vuelto a 0
        $usageAfter = $licenseService->getFiscalInvoiceUsage($company);
        $this->assertSame(0, $usageAfter['used']);
        $this->assertSame(0, $usageAfter['extra']);
        $this->assertEquals(0.00, $usageAfter['extra_amount']);
        $this->assertSame(2, $usageAfter['remaining']);
        $this->assertFalse($usageAfter['is_limit_reached']);
    }

    public function test_two_tier_hard_ceiling_allows_overage_up_to_cap_then_blocks_strictly(): void
    {
        [$company, $license, $plan, $station, $tank, $dispenser, $user] = $this->operationalSetup(
            maxFiscal: 2,
            extraPrice: 3.50,
            allowOverage: true
        );

        // Simulamos el modelo comercial de 2 niveles:
        // Plan incluye 2 gratis, permite excedentes a RD$ 3.50 c/u, pero tiene tope duro en 3 (ej. plan MSeller contratado por proveedor)
        $license->update(['hard_max_fiscal_invoices' => 3]);

        $invoiceService = app(InvoiceService::class);
        $licenseService = app(LicenseService::class);

        // Factura 1: mitad del cupo incluido, pero un tercio del tope duro.
        $invoiceService->issue($user, ['document_type' => 'E32', 'subtotal' => 200, 'total' => 200]);
        $usageAfterOne = $licenseService->getFiscalInvoiceUsage($company);
        $this->assertSame(50.0, $usageAfterOne['included_percent']);
        $this->assertSame(33.3, $usageAfterOne['ceiling_percent']);

        // Factura 2: completa el cupo incluido sin alcanzar el tope duro.
        $invoiceService->issue($user, ['document_type' => 'E32', 'subtotal' => 200, 'total' => 200]);

        $usageAtSoftLimit = $licenseService->getFiscalInvoiceUsage($company);
        $this->assertSame(2, $usageAtSoftLimit['used']);
        $this->assertSame(0, $usageAtSoftLimit['extra']);
        $this->assertTrue($usageAtSoftLimit['is_limit_reached']);
        $this->assertFalse($usageAtSoftLimit['is_hard_limit_reached']);
        $this->assertSame(100.0, $usageAtSoftLimit['included_percent']);
        $this->assertSame(66.7, $usageAtSoftLimit['ceiling_percent']);

        // Factura 3: permitida como excedente facturable (+RD$ 3.50) y alcanza el tope duro de 3
        $invoiceService->issue($user, ['document_type' => 'E32', 'subtotal' => 200, 'total' => 200]);

        $usageAtHardLimit = $licenseService->getFiscalInvoiceUsage($company);
        $this->assertSame(3, $usageAtHardLimit['used']);
        $this->assertSame(1, $usageAtHardLimit['extra']);
        $this->assertEquals(3.50, $usageAtHardLimit['extra_amount']);
        $this->assertSame(3, $usageAtHardLimit['hard_max']);
        $this->assertTrue($usageAtHardLimit['is_hard_limit_reached']);

        // Factura 4: bloqueada estrictamente aunque allow_overage sea true
        $this->expectException(ValidationException::class);
        $invoiceService->issue($user, ['document_type' => 'E32', 'subtotal' => 200, 'total' => 200]);
    }
}
