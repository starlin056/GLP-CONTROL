<?php

namespace Tests\Feature;

use App\Models\CashMovement;
use App\Models\CashShift;
use App\Models\Company;
use App\Models\Dispenser;
use App\Models\FiscalAuthorization;
use App\Models\InventoryMovement;
use App\Models\InvoiceTemplate;
use App\Models\Sale;
use App\Models\SaleVoidRequest;
use App\Models\Station;
use App\Models\Tank;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalesCashWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_menu_uses_an_accessible_rotating_chevron(): void
    {
        [$user] = $this->operationalSetup();

        $this->actingAs($user)->get(route('reports.index'))
            ->assertOk()
            ->assertSee('id="profile-menu-chevron"', false)
            ->assertSee('aria-controls="profile-menu"', false)
            ->assertDontSee('⌄');
    }

    public function test_open_shift_sale_and_close_are_fully_reconciled(): void
    {
        [$user, $station, $tank, $dispensers] = $this->operationalSetup();

        $this->actingAs($user)->post(route('cash.open'), [
            'opening_cash' => 500,
            'opening_notes' => 'Fondo inicial contado',
            'readings' => $dispensers->mapWithKeys(fn ($dispenser) => [$dispenser->id => 0])->all(),
        ])->assertRedirect();

        $shift = CashShift::firstOrFail();
        $this->assertSame('open', $shift->status);
        $this->assertLessThanOrEqual(40, strlen($shift->shift_number));
        $this->assertStringStartsWith('T-', $shift->shift_number);
        $this->assertCount(4, $shift->readings);
        $this->actingAs($user)->get(route('cash.index'))->assertOk();

        $this->actingAs($user)->post(route('sales.store'), [
            'cash_shift_id' => $shift->id,
            'dispenser_id' => $dispensers->first()->id,
            'operator_id' => $user->id,
            'quantity_mode' => 'gallons',
            'gallons' => 10,
            'payment_method' => 'cash',
            'amount_received' => 1100,
            'document_type' => 'E32',
            'customer_name' => 'Consumidor final',
        ])->assertRedirect();

        $sale = Sale::firstOrFail();
        $this->assertSame('completed', $sale->status);
        $this->assertSame('10.0000', $sale->gallons);
        $this->assertSame('1000.00', $sale->total);
        $this->assertNotNull($sale->invoice_id);
        $this->assertSame('LASER_80MM', $sale->invoice->template_snapshot['paper_size']);
        $this->assertSame('Gracias por preferir GLP Test', $sale->invoice->template_snapshot['footer_text']);
        $this->get(route('sales.show', $sale))->assertOk()->assertSee('Recibo láser 80 mm')->assertSee('Gracias por preferir GLP Test');
        $this->assertDatabaseHas('inventory_movements', ['type' => 'sale', 'quantity_gallons' => -10]);
        $this->assertDatabaseHas('cash_movements', ['type' => 'sale', 'direction' => 'in', 'amount' => 1000]);

        $this->actingAs($user)->get(route('cash.index'))
            ->assertOk()
            ->assertSeeText('Montos calculados por el sistema')
            ->assertSee('name="counted_payments[cash]"', false);

        $closingReadings = $dispensers->mapWithKeys(fn ($dispenser) => [$dispenser->id => $dispenser->id === $dispensers->first()->id ? 10 : 0])->all();
        $this->actingAs($user)->post(route('cash.submit-close', $shift), [
            'counted_payments' => ['cash' => 1500],
            'closing_notes' => 'Caja y totalizadores verificados',
            'readings' => $closingReadings,
        ])->assertRedirect();

        $shift->refresh();
        $this->assertSame('pending_approval', $shift->status);
        $this->assertSame('1500.00', $shift->expected_cash);
        $this->assertSame('1500.00', $shift->counted_cash);
        $this->assertSame('0.00', $shift->cash_difference);
        $this->assertSame('0.0000', $shift->readings()->where('dispenser_id', $dispensers->first()->id)->firstOrFail()->difference_gallons);
        $this->actingAs($user)->get(route('cash.index'))->assertOk();

        $this->actingAs($user)->post(route('cash.approve', $shift))->assertSessionHasErrors('admin_password');
        $this->assertSame('pending_approval', $shift->fresh()->status);

        $this->actingAs($user)->post(route('cash.approve', $shift), ['admin_password' => 'incorrecta'])
            ->assertSessionHasErrors('admin_password');
        $this->actingAs($user)->post(route('cash.approve', $shift), ['admin_password' => 'password'])->assertRedirect();
        $this->assertSame('closed', $shift->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'close_self_approved', 'module' => 'cash']);
        $this->actingAs($user)->get(route('cash.show', $shift))
            ->assertOk()
            ->assertSeeText($shift->shift_number)
            ->assertSeeText('Recibo 80 mm')
            ->assertSee('cash-close-document-80mm', false)
            ->assertSeeText('Firma del cajero(a)')
            ->assertDontSeeText('Observaciones')
            ->assertDontSeeText('Caja y totalizadores verificados');
        $this->actingAs($user)->get(route('cash.print', $shift))
            ->assertOk()
            ->assertSeeText($shift->shift_number)
            ->assertSee("window.addEventListener('load', () => window.print()", false)
            ->assertDontSee('id="sidebar"', false);
        $pdfResponse = $this->actingAs($user)->get(route('cash.pdf', $shift));
        $pdfResponse->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $pdfResponse->getContent());
    }

    public function test_close_reconciles_bonogas_transfer_and_cheque_as_sales(): void
    {
        [$user, $station, $tank, $dispensers] = $this->operationalSetup();
        $this->actingAs($user)->post(route('cash.open'), [
            'opening_cash' => 100,
            'readings' => $dispensers->mapWithKeys(fn ($item) => [$item->id => 0])->all(),
        ]);
        $shift = CashShift::firstOrFail();

        foreach ([
            ['method' => 'bonogas', 'amount' => 1000, 'reference' => null],
            ['method' => 'card', 'amount' => 200, 'reference' => null],
            ['method' => 'transfer', 'amount' => 500, 'reference' => 'TRX-500'],
            ['method' => 'cheque', 'amount' => 300, 'reference' => 'CH-300'],
        ] as $payment) {
            $this->actingAs($user)->post(route('sales.store'), [
                'cash_shift_id' => $shift->id,
                'dispenser_id' => $dispensers->first()->id,
                'operator_id' => $user->id,
                'quantity_mode' => 'amount',
                'sale_amount' => $payment['amount'],
                'payment_method' => $payment['method'],
                'payment_reference' => $payment['reference'],
                'document_type' => 'E32',
                'customer_name' => 'Cliente '.$payment['method'],
            ])->assertRedirect();
        }

        $closingReadings = $dispensers->mapWithKeys(fn ($dispenser) => [
            $dispenser->id => $dispenser->id === $dispensers->first()->id ? 20 : 0,
        ])->all();
        $this->actingAs($user)->post(route('cash.submit-close', $shift), [
            'counted_payments' => [
                'cash' => 100,
                'card' => 200,
                'bonogas' => 1000,
                'transfer' => 500,
                'cheque' => 300,
            ],
            'readings' => $closingReadings,
        ])->assertRedirect();

        $shift->refresh();
        $this->assertSame('200', (string) $shift->expected_payment_totals['card']);
        $this->assertSame('1000', (string) $shift->expected_payment_totals['bonogas']);
        $this->assertArrayNotHasKey('verifone', $shift->expected_payment_totals);
        $this->assertSame('100', (string) $shift->counted_payment_totals['cash']);
        $this->assertSame('200', (string) $shift->counted_payment_totals['card']);
        $this->assertSame('1000', (string) $shift->counted_payment_totals['bonogas']);
        $this->assertSame('500', (string) $shift->counted_payment_totals['transfer']);
        $this->assertSame('300', (string) $shift->counted_payment_totals['cheque']);
        $this->assertSame('0', (string) $shift->payment_differences['cheque']);
        $this->assertSame('0', (string) $shift->payment_differences['cash']);
        $this->assertSame('2100.00', $shift->expected_reconciliation_total);
        $this->assertSame('2100.00', $shift->counted_reconciliation_total);
        $this->assertSame('0.00', $shift->reconciliation_difference);

        $this->actingAs($user)->get(route('cash.show', $shift))
            ->assertOk()
            ->assertSeeText('TARJETA')
            ->assertSeeText('BONOGAS')
            ->assertDontSeeText('VERIFONE (TARJETA + BONOGAS)')
            ->assertSeeText('RD$ 200.00')
            ->assertSeeText('RD$ 1,000.00')
            ->assertSeeText('TRANSFERENCIA')
            ->assertSeeText('CHEQUE')
            ->assertSeeText('RD$ 2,000.00');
    }

    public function test_authorized_void_reverses_inventory_and_cash_without_deleting_sale(): void
    {
        [$user, $station, $tank, $dispensers] = $this->operationalSetup();
        $approver = User::factory()->create(['company_id' => $user->company_id, 'station_id' => $station->id, 'role' => 'owner']);
        $this->actingAs($user)->post(route('cash.open'), ['opening_cash' => 0, 'readings' => $dispensers->mapWithKeys(fn ($item) => [$item->id => 0])->all()]);
        $shift = CashShift::firstOrFail();
        $this->actingAs($user)->post(route('sales.store'), [
            'cash_shift_id' => $shift->id, 'dispenser_id' => $dispensers->first()->id, 'operator_id' => $user->id,
            'quantity_mode' => 'amount', 'sale_amount' => 500, 'payment_method' => 'card',
            'document_type' => 'E32', 'customer_name' => 'Cliente prueba',
        ]);
        $sale = Sale::firstOrFail();

        $this->actingAs($user)->post(route('sales.void', $sale), ['void_reason' => 'Venta duplicada confirmada por supervisor', 'admin_password' => 'password'])
            ->assertSessionHasErrors('admin_email');
        $this->assertSame('completed', $sale->fresh()->status);

        $this->actingAs($user)->post(route('sales.void', $sale), [
            'void_reason' => 'Venta duplicada confirmada por supervisor',
            'admin_email' => $approver->email,
            'admin_password' => 'password',
        ])->assertRedirect();

        $this->assertSame('voided', $sale->fresh()->status);
        $this->assertSame('voided', $sale->invoice->fresh()->status);
        $this->assertSame(2, InventoryMovement::where('reference_type', Sale::class)->where('reference_id', $sale->id)->count());
        $this->assertSame(2, CashMovement::where('reference_type', Sale::class)->where('reference_id', $sale->id)->count());
        $this->assertDatabaseHas('sales', ['id' => $sale->id, 'status' => 'voided']);
        $this->assertDatabaseHas('sale_void_requests', ['sale_id' => $sale->id, 'status' => 'approved', 'reviewed_by' => $approver->id, 'authorization_method' => 'credentials']);
    }

    public function test_sale_preserves_distinct_authorized_operator_and_cashier(): void
    {
        [$cashier, $station, $tank, $dispensers] = $this->operationalSetup();
        $operator = User::factory()->create([
            'company_id' => $cashier->company_id,
            'station_id' => $station->id,
            'role' => 'dispatcher',
        ]);
        $this->actingAs($cashier)->post(route('cash.open'), [
            'opening_cash' => 0,
            'readings' => $dispensers->mapWithKeys(fn ($item) => [$item->id => 0])->all(),
        ]);

        $this->actingAs($cashier)->post(route('sales.store'), [
            'cash_shift_id' => CashShift::firstOrFail()->id,
            'dispenser_id' => $dispensers->first()->id,
            'operator_id' => $operator->id,
            'quantity_mode' => 'amount',
            'sale_amount' => 500,
            'payment_method' => 'cash',
            'amount_received' => 500,
            'document_type' => 'E32',
            'customer_name' => 'Cliente atribución',
        ])->assertRedirect();

        $sale = Sale::firstOrFail();
        $this->assertSame($operator->id, $sale->operator_id);
        $this->assertSame($cashier->id, $sale->cashier_id);
    }

    public function test_cashier_request_requires_invoice_control_approval_from_administrator(): void
    {
        [$admin, $station, $tank, $dispensers] = $this->operationalSetup();
        $cashier = User::factory()->create(['company_id' => $admin->company_id, 'station_id' => $station->id, 'role' => 'cashier']);
        $this->actingAs($cashier)->post(route('cash.open'), ['opening_cash' => 0, 'readings' => $dispensers->mapWithKeys(fn ($item) => [$item->id => 0])->all()]);
        $shift = CashShift::firstOrFail();
        $this->actingAs($cashier)->post(route('sales.store'), [
            'cash_shift_id' => $shift->id, 'dispenser_id' => $dispensers->first()->id, 'operator_id' => $cashier->id,
            'quantity_mode' => 'amount', 'sale_amount' => 500, 'payment_method' => 'cash', 'amount_received' => 500,
            'document_type' => 'E32', 'customer_name' => 'Cliente prueba',
        ]);
        $sale = Sale::firstOrFail();

        $this->actingAs($cashier)->post(route('sales.void', $sale), [
            'void_reason' => 'Cobro duplicado detectado por el cajero',
            'admin_email' => $admin->email,
            'admin_password' => 'incorrecta',
        ])->assertSessionHasErrors('admin_password');
        $this->assertSame('completed', $sale->fresh()->status);

        $this->actingAs($cashier)->post(route('sales.void-request', $sale), [
            'void_reason' => 'Cobro duplicado detectado por el cajero',
        ])->assertRedirect();
        $authorization = SaleVoidRequest::firstOrFail();
        $this->assertSame('pending', $authorization->status);
        $this->assertSame('completed', $sale->fresh()->status);
        $this->assertTrue($admin->fresh()->active);
        $this->assertSame('owner', $admin->fresh()->role);

        $this->actingAs($admin)->get(route('invoice-control.index'))
            ->assertOk()
            ->assertSeeText('Control de facturas')
            ->assertSeeText($sale->sale_number);
        $this->actingAs($admin)->get(route('profile'))
            ->assertOk()
            ->assertDontSeeText('Solicitudes de anulación por revisar');

        $this->actingAs($admin)->post(route('invoice-control.void-authorizations.approve', $authorization), [
            'admin_password' => 'password',
            'review_notes' => 'Duplicidad comprobada contra el turno',
        ])->assertRedirect();

        $this->assertSame('approved', $authorization->fresh()->status);
        $this->assertSame($admin->id, $authorization->fresh()->reviewed_by);
        $this->assertSame('voided', $sale->fresh()->status);
    }

    public function test_transfer_and_cheque_require_and_preserve_payment_reference(): void
    {
        [$user, $station, $tank, $dispensers] = $this->operationalSetup();
        $this->actingAs($user)->post(route('cash.open'), [
            'opening_cash' => 0,
            'readings' => $dispensers->mapWithKeys(fn ($item) => [$item->id => 0])->all(),
        ]);
        $shift = CashShift::firstOrFail();
        $payload = [
            'cash_shift_id' => $shift->id,
            'dispenser_id' => $dispensers->first()->id,
            'operator_id' => $user->id,
            'quantity_mode' => 'amount',
            'sale_amount' => 250,
            'payment_method' => 'transfer',
            'document_type' => 'E32',
            'customer_name' => 'Cliente transferencia',
        ];

        $this->actingAs($user)->post(route('sales.store'), $payload)->assertSessionHasErrors('payment_reference');

        $this->actingAs($user)->post(route('sales.store'), array_merge($payload, ['payment_reference' => 'TRX-20260808-001']))->assertRedirect();
        $sale = Sale::firstOrFail();
        $this->assertSame('TRX-20260808-001', $sale->payment_reference);
        $this->assertDatabaseHas('cash_movements', ['reference_id' => $sale->id, 'payment_reference' => 'TRX-20260808-001']);

        $this->actingAs($user)->post(route('sales.store'), array_merge($payload, [
            'sale_amount' => 300,
            'payment_method' => 'cheque',
            'payment_reference' => 'CH-00091',
        ]))->assertRedirect();
        $this->assertDatabaseHas('sales', ['payment_method' => 'cheque', 'payment_reference' => 'CH-00091']);
    }

    public function test_governmental_invoice_requires_b15_and_normalizes_the_rnc(): void
    {
        [$user, $station, $tank, $dispensers] = $this->operationalSetup();
        FiscalAuthorization::create([
            'company_id' => $user->company_id,
            'document_type' => 'B15',
            'series' => 'B15',
            'authorized_from' => 1,
            'authorized_to' => 100,
            'valid_until' => now()->addYear(),
            'active' => true,
        ]);
        $this->actingAs($user)->post(route('cash.open'), [
            'opening_cash' => 0,
            'readings' => $dispensers->mapWithKeys(fn ($item) => [$item->id => 0])->all(),
        ]);
        $shift = CashShift::firstOrFail();

        $this->actingAs($user)->post(route('sales.store'), [
            'cash_shift_id' => $shift->id,
            'dispenser_id' => $dispensers->first()->id,
            'operator_id' => $user->id,
            'quantity_mode' => 'amount',
            'sale_amount' => 500,
            'payment_method' => 'cheque',
            'payment_reference' => 'CH-GOB-1001',
            'document_type' => 'B15',
            'customer_type' => 'government',
            'customer_name' => 'Ministerio ABC',
            'customer_tax_id' => '401-01006-2',
        ])->assertRedirect();

        $sale = Sale::firstOrFail();
        $this->assertSame('government', $sale->customer_type);
        $this->assertSame('401010062', $sale->customer_tax_id);
        $this->assertSame('B15', $sale->invoice->document_type);
        $this->get(route('sales.show', $sale))->assertOk()->assertSeeText('Factura gubernamental')->assertSeeText('CH-GOB-1001');
    }

    public function test_owner_can_configure_the_minimum_reserve_and_invalid_capacity_is_rejected(): void
    {
        [$owner, $station, $tank] = $this->operationalSetup();

        $this->actingAs($owner)->put(route('inventory.reserve.update'), [
            'tank_id' => $tank->id,
            'minimum_reserve_gallons' => 350,
        ])->assertRedirect();
        $this->assertSame('350.0000', $tank->fresh()->minimum_reserve_gallons);
        $this->assertDatabaseHas('audit_logs', ['action' => 'reserve_updated', 'module' => 'inventory', 'auditable_id' => $tank->id]);

        $this->actingAs($owner)->put(route('inventory.reserve.update'), [
            'tank_id' => $tank->id,
            'minimum_reserve_gallons' => 1800,
        ])->assertSessionHasErrors('minimum_reserve_gallons');
        $this->assertSame('350.0000', $tank->fresh()->minimum_reserve_gallons);
    }

    public function test_owner_can_update_tank_capacities_with_inventory_safety_limits(): void
    {
        [$owner, $station, $tank] = $this->operationalSetup();

        $this->actingAs($owner)->put(route('inventory.tank.settings.update'), [
            'tank_id' => $tank->id,
            'nominal_capacity_gallons' => 2500,
            'operational_capacity_gallons' => 2000,
            'minimum_reserve_gallons' => 250,
        ])->assertRedirect();

        $tank->refresh();
        $this->assertSame('2500.0000', $tank->nominal_capacity_gallons);
        $this->assertSame('2000.0000', $tank->operational_capacity_gallons);
        $this->assertSame('250.0000', $tank->minimum_reserve_gallons);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'tank_settings_updated',
            'module' => 'inventory',
            'auditable_id' => $tank->id,
        ]);

        $this->actingAs($owner)->put(route('inventory.tank.settings.update'), [
            'tank_id' => $tank->id,
            'nominal_capacity_gallons' => 2500,
            'operational_capacity_gallons' => 1400,
            'minimum_reserve_gallons' => 250,
        ])->assertSessionHasErrors('operational_capacity_gallons');

        $this->assertSame('2000.0000', $tank->fresh()->operational_capacity_gallons);
    }

    public function test_submitted_cash_count_changes_the_difference(): void
    {
        [$user, , , $dispensers] = $this->operationalSetup();
        $this->actingAs($user)->post(route('cash.open'), [
            'opening_cash' => 500,
            'readings' => $dispensers->mapWithKeys(fn ($dispenser) => [$dispenser->id => 0])->all(),
        ])->assertRedirect();
        $shift = CashShift::firstOrFail();
        $this->actingAs($user)->post(route('sales.store'), [
            'cash_shift_id' => $shift->id,
            'dispenser_id' => $dispensers->first()->id,
            'operator_id' => $user->id,
            'quantity_mode' => 'gallons',
            'gallons' => 10,
            'payment_method' => 'cash',
            'amount_received' => 1100,
            'document_type' => 'E32',
            'customer_name' => 'Consumidor final',
        ])->assertRedirect();

        $this->actingAs($user)->post(route('cash.submit-close', $shift), [
            'counted_payments' => ['cash' => 1400],
            'readings' => $dispensers->mapWithKeys(fn ($dispenser) => [$dispenser->id => $dispenser->id === $dispensers->first()->id ? 10 : 0])->all(),
        ])->assertRedirect();

        $shift->refresh();
        $this->assertSame('1500.00', $shift->expected_cash);
        $this->assertSame('1400.00', $shift->counted_cash);
        $this->assertSame('-100.00', $shift->cash_difference);
    }

    public function test_sales_history_table_is_limited_and_searchable(): void
    {
        [$user] = $this->operationalSetup();

        $this->actingAs($user)->get(route('sales.index'))
            ->assertOk()
            ->assertSee('Ventas recientes')
            ->assertSee('8 por página')
            ->assertSee('name="search"', false)
            ->assertSee('No hay ventas con ese criterio.');

        $this->actingAs($user)->get(route('sales.index', ['search' => 'NO-EXISTE']))
            ->assertOk()
            ->assertSee('Sin resultados.');
    }

    private function operationalSetup(): array
    {
        $company = Company::create(['legal_name' => 'GLP Test, SRL', 'tax_id' => '1-01-12345-6']);
        $template = InvoiceTemplate::create(['company_id' => $company->id, 'code' => 'thermal', 'name' => 'Térmica 80 mm', 'description' => 'Recibo autorizado para caja', 'paper_size' => 'LASER_80MM', 'show_qr' => true, 'show_tax_breakdown' => true, 'footer_text' => 'Gracias por preferir GLP Test', 'primary_color' => '#111827', 'accent_color' => '#004EF5', 'active' => true]);
        $company->update(['selected_invoice_template_id' => $template->id]);
        $station = Station::create(['company_id' => $company->id, 'code' => 'TEST', 'name' => 'Estación Test', 'sale_price_per_gallon' => 100, 'sale_tax_rate' => 0]);
        $tank = Tank::create(['station_id' => $station->id, 'code' => 'TK-1', 'name' => 'Tanque', 'nominal_capacity_gallons' => 2000, 'operational_capacity_gallons' => 1800, 'minimum_reserve_gallons' => 100, 'average_cost_per_gallon' => 60]);
        $dispensers = collect(range(1, 4))->map(fn ($number) => Dispenser::create(['station_id' => $station->id, 'tank_id' => $tank->id, 'code' => 'D-0'.$number, 'status' => 'available']));
        $user = User::factory()->create(['company_id' => $company->id, 'station_id' => $station->id, 'role' => 'owner']);
        FiscalAuthorization::create(['company_id' => $company->id, 'document_type' => 'E32', 'series' => 'E32', 'authorized_from' => 1, 'authorized_to' => 100, 'valid_until' => now()->addYear(), 'active' => true]);
        InventoryMovement::create(['station_id' => $station->id, 'tank_id' => $tank->id, 'user_id' => $user->id, 'type' => 'purchase_receipt', 'quantity_gallons' => 1500, 'unit_cost' => 60, 'idempotency_key' => 'test-opening-stock']);

        return [$user, $station, $tank, $dispensers];
    }
}
