<?php

namespace Tests\Feature;

use App\Models\CashShift;
use App\Models\CatalogItem;
use App\Models\CommercialPlan;
use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomerTaxProfile;
use App\Models\Dispenser;
use App\Models\FiscalAuthorization;
use App\Models\InventoryMovement;
use App\Models\Invoice;
use App\Models\InvoiceTemplate;
use App\Models\License;
use App\Models\Quote;
use App\Models\Receivable;
use App\Models\Sale;
use App\Models\Station;
use App\Models\SystemModule;
use App\Models\Tank;
use App\Models\User;
use App\Services\ReceivableService;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class CommercialDocumentsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlSeeder::class);
    }

    public function test_customer_is_deduplicated_and_linked_to_the_fiscal_profile(): void
    {
        [$user, $company] = $this->commercialTenant();
        CustomerTaxProfile::create([
            'company_id' => $company->id, 'tax_id' => '101010101', 'identification_type' => 'rnc',
            'legal_name' => 'Cliente Fiscal', 'tax_status' => 'ACTIVO', 'last_verified_at' => now(), 'source' => 'rnc_lookup_api',
        ]);

        $this->actingAs($user)->post(route('customers.store'), [
            'type' => 'business', 'legal_name' => 'Cliente Fiscal', 'tax_id' => '1-01-01010-1', 'credit_limit' => 5000, 'credit_days' => 15,
        ])->assertRedirect();
        $this->actingAs($user)->post(route('customers.store'), [
            'type' => 'business', 'legal_name' => 'Otro nombre', 'tax_id' => '101010101', 'credit_limit' => 5000, 'credit_days' => 15,
        ])->assertSessionHasErrors('legal_name');
        $this->actingAs($user)->post(route('customers.store'), [
            'type' => 'business', 'legal_name' => 'Cliente Fiscal', 'tax_id' => '101010101', 'credit_limit' => 5000, 'credit_days' => 15,
        ])->assertRedirect();

        $this->assertSame(1, Customer::where('company_id', $company->id)->count());
        $customer = Customer::first();
        $this->assertSame('101010101', $customer->tax_id);
        $this->assertNotNull($customer->customer_tax_profile_id);
        $this->assertSame('5000.00', (string) $customer->creditTerms->credit_limit);
    }

    public function test_quote_does_not_move_inventory_and_conversion_is_idempotent(): void
    {
        [$user, $company, $station, $dispensers] = $this->commercialTenant(true);
        $customer = Customer::create([
            'company_id' => $company->id, 'type' => 'business', 'legal_name' => 'Crédito SRL', 'active' => true,
        ]);
        $customer->creditTerms()->create(['credit_limit' => 100000, 'credit_days' => 30]);
        $this->actingAs($user)->post(route('cash.open'), [
            'opening_cash' => 100,
            'readings' => $dispensers->mapWithKeys(fn ($dispenser) => [$dispenser->id => 0])->all(),
        ])->assertRedirect();
        $shift = CashShift::firstOrFail();

        $this->actingAs($user)->post(route('quotes.store'), [
            'customer_id' => $customer->id,
            'valid_until' => now()->addDays(10)->toDateString(),
            'payment_terms' => 'credit',
            'credit_days' => 30,
            'items' => [[
                'item_type' => 'fuel', 'description' => 'GLP', 'quantity' => 5, 'unit_price' => 100, 'tax_rate' => 0, 'discount_amount' => 0,
            ]],
        ])->assertRedirect();
        $quote = Quote::firstOrFail();
        $this->assertSame(0, InventoryMovement::where('type', 'sale')->count());

        foreach (['issued', 'sent', 'approved'] as $status) {
            $this->actingAs($user)->post(route('quotes.transition', $quote), ['to' => $status])->assertRedirect();
            $quote->refresh();
        }

        $payload = [
            'document_type' => 'E32',
            'cash_shift_id' => $shift->id,
            'dispenser_id' => $dispensers->first()->id,
            'operator_id' => $user->id,
        ];
        $this->actingAs($user)->post(route('quotes.convert', $quote), $payload)->assertRedirect();
        $this->actingAs($user)->post(route('quotes.convert', $quote), $payload)->assertRedirect();

        $this->assertSame(1, Invoice::count());
        $this->assertSame(1, Receivable::count());
        $this->assertSame(1, InventoryMovement::where('type', 'sale')->count());
        $this->assertSame('converted', $quote->fresh()->status);
        $this->assertSame('500.00', (string) Receivable::first()->original_amount);
    }

    public function test_service_quote_credit_invoice_accepts_partial_payment_and_reversal(): void
    {
        [$user, $company] = $this->commercialTenant();
        FiscalAuthorization::create(['company_id' => $company->id, 'document_type' => 'E32', 'series' => 'E32', 'authorized_from' => 1, 'authorized_to' => 20, 'valid_until' => now()->addYear(), 'active' => true]);
        $customer = Customer::create(['company_id' => $company->id, 'type' => 'business', 'legal_name' => 'Servicios RD', 'active' => true]);
        $customer->creditTerms()->create(['credit_limit' => 1000, 'credit_days' => 10]);
        CatalogItem::create(['company_id' => $company->id, 'sku' => 'SRV-1', 'name' => 'Mantenimiento', 'item_type' => 'service', 'unit' => 'servicio', 'price' => 100, 'tax_rate' => 18, 'active' => true]);

        $this->actingAs($user)->post(route('quotes.store'), [
            'customer_id' => $customer->id,
            'valid_until' => now()->addDays(5)->toDateString(),
            'payment_terms' => 'credit',
            'credit_days' => 10,
            'items' => [[
                'item_type' => 'service', 'description' => 'Mantenimiento', 'quantity' => 2, 'unit_price' => 100, 'tax_rate' => 18, 'discount_amount' => 0,
            ]],
        ])->assertRedirect();
        $quote = Quote::firstOrFail();
        $this->assertSame('236.00', (string) $quote->total);
        foreach (['issued', 'sent', 'approved'] as $status) {
            $this->actingAs($user)->post(route('quotes.transition', $quote), ['to' => $status])->assertRedirect();
        }
        $this->actingAs($user)->post(route('quotes.convert', $quote), ['document_type' => 'E32'])->assertRedirect();
        $receivable = Receivable::firstOrFail();
        $service = app(ReceivableService::class);
        $this->assertSame('236.00', $service->balance($receivable));

        $this->actingAs($user)->post(route('receivables.collect'), [
            'customer_id' => $customer->id,
            'amount' => 100,
            'payment_method' => 'transfer',
            'idempotency_key' => 'cobro-parcial-1',
            'allocations' => [['receivable_id' => $receivable->id, 'amount' => 100]],
        ])->assertRedirect();
        $this->actingAs($user)->post(route('receivables.collect'), [
            'customer_id' => $customer->id,
            'amount' => 100,
            'payment_method' => 'transfer',
            'idempotency_key' => 'cobro-parcial-1',
            'allocations' => [['receivable_id' => $receivable->id, 'amount' => 100]],
        ])->assertRedirect();
        $this->assertSame('136.00', $service->balance($receivable->fresh()));
        $this->assertSame(1, \App\Models\CustomerReceipt::count());

        $receipt = \App\Models\CustomerReceipt::first();
        $this->actingAs($user)->post(route('receivables.reverse', $receipt), ['reason' => 'Cobro aplicado a otra factura'])->assertRedirect();
        $this->assertSame('236.00', $service->balance($receivable->fresh()));
        $this->assertSame('reversed', $receipt->fresh()->status);
    }

    public function test_commercial_screens_show_the_organized_layout(): void
    {
        [$user] = $this->commercialTenant();

        $this->actingAs($user)->get(route('customers.index'))
            ->assertOk()
            ->assertSee('data-rnc-lookup', false)
            ->assertSee('Registrar cliente');
        $this->actingAs($user)->get(route('quotes.index'))
            ->assertOk()
            ->assertSee('Borrador')
            ->assertSee('Todos los estados');
        $this->actingAs($user)->get(route('quotes.create'))
            ->assertOk()
            ->assertSee('Nueva cotización')
            ->assertSee('Gas propano')
            ->assertSee('Descuento %');
        $this->actingAs($user)->get(route('receivables.index'))
            ->assertOk()
            ->assertSee('Cartera abierta')
            ->assertSee('Más de 90 días');

        $this->actingAs($user)->post(route('customers.store'), [
            'type' => 'individual', 'legal_name' => 'Consumidor de prueba',
        ])->assertRedirect();
        $customer = Customer::firstOrFail();
        $this->actingAs($user)->get(route('customers.show', $customer))
            ->assertOk()
            ->assertSee('Estado de cuenta')
            ->assertSee('data-rnc-lookup', false);

        $this->actingAs($user)->post(route('quotes.store'), [
            'customer_id' => $customer->id,
            'valid_until' => now()->addDays(5)->toDateString(),
            'payment_terms' => 'cash',
            'items' => [[
                'item_type' => 'service', 'description' => 'Inspección', 'quantity' => 1, 'unit_price' => 100, 'tax_rate' => 0, 'discount_amount' => 0,
            ]],
        ])->assertRedirect();
        $this->actingAs($user)->get(route('quotes.show', Quote::firstOrFail()))
            ->assertOk()
            ->assertSee('Borrador')
            ->assertSee('Inspección')
            ->assertSee('Plantilla aplicada')
            ->assertSee('Imprimir')
            ->assertSee('Descargar PDF');
    }

    public function test_propane_quote_uses_the_station_price_tax_and_percent_discount(): void
    {
        [$user, , $station] = $this->commercialTenant();
        $station->update(['sale_price_per_gallon' => 118, 'sale_tax_rate' => 18]);

        $this->actingAs($user)->post(route('quotes.store'), [
            'valid_until' => now()->addDays(5)->toDateString(),
            'payment_terms' => 'cash',
            'items' => [[
                'item_type' => 'fuel',
                'description' => 'Otro texto',
                'quantity' => 10,
                'unit_price' => 1,
                'tax_rate' => 0,
                'discount_percent' => 10,
            ]],
        ])->assertRedirect();

        $quote = Quote::with('items')->firstOrFail();
        $item = $quote->items->first();
        $this->assertSame('Gas propano', $item->description);
        $this->assertSame('118.0000', (string) $item->unit_price);
        $this->assertSame('18.0000', (string) $item->tax_rate);
        $this->assertSame('118.00', (string) $item->discount_amount);
        $this->assertSame('900.00', (string) $quote->subtotal);
        $this->assertSame('162.00', (string) $quote->tax_total);
        $this->assertSame('1062.00', (string) $quote->total);

        $this->actingAs($user)->get(route('quotes.show', $quote))
            ->assertOk()
            ->assertSee('Gas propano')
            ->assertSee('Térmica');
        $this->actingAs($user)->get(route('quotes.pdf', $quote))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_point_of_sale_invoices_an_approved_quote_once_and_keeps_a_direct_sale_unchanged(): void
    {
        [$user, , , $dispensers] = $this->commercialTenant(true);
        $this->actingAs($user)->post(route('cash.open'), [
            'opening_cash' => 100,
            'readings' => $dispensers->mapWithKeys(fn ($dispenser) => [$dispenser->id => 0])->all(),
        ])->assertRedirect();
        $shift = CashShift::firstOrFail();
        $this->actingAs($user)->post(route('quotes.store'), [
            'valid_until' => now()->addDays(5)->toDateString(),
            'payment_terms' => 'cash',
            'items' => [[
                'item_type' => 'fuel', 'description' => 'Gas', 'quantity' => 5, 'unit_price' => 1, 'tax_rate' => 0,
            ]],
        ])->assertRedirect();
        $quote = Quote::firstOrFail();
        $this->actingAs($user)->post(route('quotes.transition', $quote), ['to' => 'issued'])->assertRedirect();

        $this->actingAs($user)->get(route('sales.index'))
            ->assertOk()
            ->assertSee($quote->fresh()->number)
            ->assertSee('Emitida');

        $payload = [
            'cash_shift_id' => $shift->id,
            'dispenser_id' => $dispensers->first()->id,
            'operator_id' => $user->id,
            'quantity_mode' => 'gallons',
            'gallons' => 1,
            'payment_method' => 'cash',
            'amount_received' => 500,
            'document_type' => 'E32',
            'customer_name' => 'Consumidor final',
            'quote_id' => $quote->id,
        ];
        $this->actingAs($user)->post(route('sales.store'), $payload)->assertRedirect();
        $this->actingAs($user)->post(route('sales.store'), $payload)->assertRedirect();

        $this->assertSame('converted', $quote->fresh()->status);
        $this->assertSame(1, Sale::count());
        $this->assertSame(1, InventoryMovement::where('type', 'sale')->count());
        $this->assertSame('5.0000', (string) Sale::first()->gallons);
        $this->assertSame(0, Customer::count());

        $this->actingAs($user)->post(route('sales.store'), [
            'cash_shift_id' => $shift->id,
            'dispenser_id' => $dispensers->first()->id,
            'operator_id' => $user->id,
            'quantity_mode' => 'gallons',
            'gallons' => 2,
            'payment_method' => 'cash',
            'amount_received' => 200,
            'document_type' => 'E32',
            'customer_name' => 'Consumidor final',
        ])->assertRedirect();
        $this->assertSame(2, Sale::count());
        $this->assertSame('2.0000', (string) Sale::query()->latest('id')->first()->gallons);
    }

    public function test_a_verified_rnc_sale_is_stored_as_a_customer_without_duplicates(): void
    {
        [$user, $company, , $dispensers] = $this->commercialTenant(true);
        FiscalAuthorization::create(['company_id' => $company->id, 'document_type' => 'E31', 'series' => 'E31', 'authorized_from' => 1, 'authorized_to' => 20, 'valid_until' => now()->addYear(), 'active' => true]);
        $profile = CustomerTaxProfile::create([
            'company_id' => $company->id, 'tax_id' => '131111111', 'identification_type' => 'rnc',
            'legal_name' => 'Cliente de Pista SRL', 'tax_status' => 'ACTIVO', 'last_verified_at' => now(), 'source' => 'rnc_lookup_api',
        ]);
        $this->actingAs($user)->post(route('cash.open'), [
            'opening_cash' => 100,
            'readings' => $dispensers->mapWithKeys(fn ($dispenser) => [$dispenser->id => 0])->all(),
        ])->assertRedirect();
        $shift = CashShift::firstOrFail();
        $payload = [
            'cash_shift_id' => $shift->id,
            'dispenser_id' => $dispensers->first()->id,
            'operator_id' => $user->id,
            'quantity_mode' => 'gallons',
            'gallons' => 1,
            'payment_method' => 'cash',
            'amount_received' => 100,
            'document_type' => 'E31',
            'customer_name' => 'Cliente de Pista SRL',
            'customer_tax_id' => '131111111',
            'customer_tax_profile_id' => $profile->id,
        ];

        $this->actingAs($user)->post(route('sales.store'), $payload)->assertRedirect();
        $this->actingAs($user)->post(route('sales.store'), $payload)->assertRedirect();

        $this->assertSame(1, Customer::where('tax_id', '131111111')->count());
        $customer = Customer::first();
        $this->assertSame('Cliente de Pista SRL', $customer->legal_name);
        $this->assertSame($customer->id, Sale::first()->customer_id);
        $this->assertSame($customer->id, Sale::query()->latest('id')->first()->customer_id);
    }

    public function test_collecting_a_credit_invoice_keeps_its_reference_on_the_receipt_and_the_shift(): void
    {
        [$user, , , $dispensers] = $this->commercialTenant(true);
        $customer = Customer::create(['company_id' => $user->company_id, 'type' => 'business', 'legal_name' => 'Cliente a Crédito', 'active' => true]);
        $customer->creditTerms()->create(['credit_limit' => 100000, 'credit_days' => 30]);
        $this->actingAs($user)->post(route('cash.open'), [
            'opening_cash' => 100,
            'readings' => $dispensers->mapWithKeys(fn ($dispenser) => [$dispenser->id => 0])->all(),
        ])->assertRedirect();
        $shift = CashShift::firstOrFail();

        $this->actingAs($user)->post(route('quotes.store'), [
            'customer_id' => $customer->id,
            'valid_until' => now()->addDays(10)->toDateString(),
            'payment_terms' => 'credit',
            'credit_days' => 30,
            'items' => [[
                'item_type' => 'fuel', 'description' => 'GLP', 'quantity' => 5, 'unit_price' => 100, 'tax_rate' => 0, 'discount_amount' => 0,
            ]],
        ])->assertRedirect();
        $quote = Quote::firstOrFail();
        foreach (['issued', 'sent', 'approved'] as $status) {
            $this->actingAs($user)->post(route('quotes.transition', $quote), ['to' => $status])->assertRedirect();
        }
        $this->actingAs($user)->post(route('quotes.convert', $quote), [
            'document_type' => 'E32',
            'cash_shift_id' => $shift->id,
            'dispenser_id' => $dispensers->first()->id,
            'operator_id' => $user->id,
        ])->assertRedirect();

        $sale = Sale::with('invoice')->firstOrFail();
        $receivable = Receivable::firstOrFail();
        $this->actingAs($user)->post(route('receivables.collect'), [
            'customer_id' => $customer->id,
            'amount' => 500,
            'payment_method' => 'transfer',
            'reference' => 'TRX-CREDITO-1',
            'idempotency_key' => 'cobro-factura-credito',
            'allocations' => [['receivable_id' => $receivable->id, 'amount' => 500]],
        ])->assertRedirect();

        $receipt = \App\Models\CustomerReceipt::firstOrFail();
        $movement = \App\Models\CashMovement::query()->where('type', 'customer_receipt')->firstOrFail();
        $this->assertSame('transfer', $movement->payment_method);
        $this->assertStringContainsString($sale->invoice->ncf, $movement->description);
        $this->assertStringContainsString($sale->sale_number, $movement->description);

        $this->actingAs($user)->get(route('receivables.index'))
            ->assertOk()
            ->assertSee('Cobros del período')
            ->assertSee($receipt->number)
            ->assertSee($sale->invoice->ncf)
            ->assertSee($sale->sale_number);
        $this->actingAs($user)->get(route('receivables.show', $receivable))
            ->assertOk()
            ->assertSee('Cobrada')
            ->assertSee($sale->invoice->ncf)
            ->assertSee($receipt->number);
        $this->actingAs($user)->get(route('sales.show', $sale))
            ->assertOk()
            ->assertSee('Cuenta por cobrar de esta factura')
            ->assertSee($receipt->number)
            ->assertSee($sale->invoice->ncf);
        $this->actingAs($user)->get(route('cash.index'))
            ->assertOk()
            ->assertSee($sale->invoice->ncf)
            ->assertSee($sale->sale_number);
    }

    public function test_revoking_the_module_keeps_customer_history_inaccessible(): void
    {
        [$user, $company] = $this->commercialTenant();
        CustomerTaxProfile::create([
            'company_id' => $company->id, 'tax_id' => '109998887', 'identification_type' => 'rnc',
            'legal_name' => 'Historia Viva', 'tax_status' => 'ACTIVO', 'last_verified_at' => now(), 'source' => 'rnc_lookup_api',
        ]);
        $this->actingAs($user)->post(route('customers.store'), [
            'type' => 'business', 'legal_name' => 'Historia Viva', 'tax_id' => '109998887',
        ])->assertRedirect();
        $customer = Customer::firstOrFail();
        License::where('company_id', $company->id)->firstOrFail()->commercialPlan
            ->modules()->detach(SystemModule::where('key', 'customers')->firstOrFail());

        $this->actingAs($user->fresh())->get(route('customers.show', $customer))->assertForbidden();
        $this->assertDatabaseHas('customers', ['id' => $customer->id, 'legal_name' => 'Historia Viva']);
    }

    private function commercialTenant(bool $withFuel = false): array
    {
        $company = Company::create(['legal_name' => 'Comercial SRL', 'tax_id' => '10111222'.random_int(1, 9)]);
        $template = InvoiceTemplate::create(['company_id' => $company->id, 'code' => 'thermal', 'name' => 'Térmica', 'description' => 'Recibo', 'paper_size' => 'A4', 'active' => true]);
        $company->update(['selected_invoice_template_id' => $template->id]);
        $station = Station::create(['company_id' => $company->id, 'code' => 'COM-'.Str::upper(Str::random(3)), 'name' => 'Central', 'sale_price_per_gallon' => 100, 'sale_tax_rate' => 0]);
        $user = User::factory()->create(['company_id' => $company->id, 'station_id' => $station->id, 'role' => 'owner', 'must_change_password' => false]);
        $plan = CommercialPlan::create([
            'code' => 'comercial-'.Str::lower(Str::random(5)), 'name' => 'Comercial', 'price' => 1000, 'currency' => 'DOP',
            'billing_period_days' => 30, 'max_users' => 10, 'max_stations' => 3, 'modules_configured' => true, 'active' => true, 'sort_order' => 70,
        ]);
        $plan->modules()->sync(SystemModule::whereIn('key', ['customers', 'quotes', 'receivables', 'sales', 'cash'])->pluck('id'));
        License::where('company_id', $company->id)->update(['commercial_plan_id' => $plan->id, 'max_users' => 10, 'max_stations' => 3]);
        $dispensers = collect();
        if ($withFuel) {
            $tank = Tank::create(['station_id' => $station->id, 'code' => 'TK', 'name' => 'Tanque', 'nominal_capacity_gallons' => 2000, 'operational_capacity_gallons' => 1800, 'minimum_reserve_gallons' => 10, 'average_cost_per_gallon' => 50]);
            $dispensers = collect([Dispenser::create(['station_id' => $station->id, 'tank_id' => $tank->id, 'code' => 'D-1', 'status' => 'available'])]);
            InventoryMovement::create(['station_id' => $station->id, 'tank_id' => $tank->id, 'user_id' => $user->id, 'type' => 'purchase_receipt', 'quantity_gallons' => 500, 'unit_cost' => 50, 'idempotency_key' => 'stock-'.Str::random(6)]);
            FiscalAuthorization::create(['company_id' => $company->id, 'document_type' => 'E32', 'series' => 'E32', 'authorized_from' => 1, 'authorized_to' => 50, 'valid_until' => now()->addYear(), 'active' => true]);
        }

        return [$user, $company, $station, $dispensers];
    }
}
