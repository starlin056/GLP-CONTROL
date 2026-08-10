<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\InventoryMovement;
use App\Models\InventoryPurchase;
use App\Models\PurchaseDocument;
use App\Models\Station;
use App\Models\Supplier;
use App\Models\Tank;
use App\Models\User;
use App\Services\SecureUploadService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PurchaseWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_station_without_tank_is_sent_to_real_initial_setup_instead_of_404(): void
    {
        config()->set('security.mfa.required', false);
        $company = Company::create(['legal_name' => 'Empresa sin tanque']);
        $station = Station::create(['company_id' => $company->id, 'code' => 'EMPTY', 'name' => 'Estación principal']);
        $user = User::factory()->create(['company_id' => $company->id, 'station_id' => $station->id, 'role' => 'owner']);

        $this->actingAs($user)->get(route('purchases.index'))
            ->assertRedirect(route('inventory.index'))
            ->assertSessionHasErrors('tank');

        $this->actingAs($user)->get(route('inventory.index'))
            ->assertOk()
            ->assertSee('Registre el tanque real');
    }

    public function test_authorized_user_can_create_only_one_initial_tank_with_real_capacities(): void
    {
        config()->set('security.mfa.required', false);
        $company = Company::create(['legal_name' => 'Empresa en configuración']);
        $station = Station::create(['company_id' => $company->id, 'code' => 'SETUP', 'name' => 'Estación principal']);
        $user = User::factory()->create(['company_id' => $company->id, 'station_id' => $station->id, 'role' => 'owner']);
        $payload = [
            'code' => 'TK-01',
            'name' => 'Tanque principal',
            'serial_number' => 'SER-REAL-001',
            'manufacturer' => 'Fabricante prueba',
            'model' => 'Modelo prueba',
            'nominal_capacity_gallons' => 10000,
            'operational_capacity_gallons' => 8500,
            'minimum_reserve_gallons' => 750,
        ];

        $this->actingAs($user)->post(route('inventory.tank.store'), $payload)
            ->assertRedirect(route('inventory.index'));

        $this->assertDatabaseHas('tanks', [
            'station_id' => $station->id,
            'code' => 'TK-01',
            'nominal_capacity_gallons' => 10000,
            'operational_capacity_gallons' => 8500,
            'minimum_reserve_gallons' => 750,
        ]);

        $this->actingAs($user)->post(route('inventory.tank.store'), $payload)
            ->assertSessionHasErrors();
        $this->assertSame(1, Tank::where('station_id', $station->id)->count());
    }

    public function test_purchase_support_is_rendered_through_private_tenant_scoped_route(): void
    {
        Storage::fake('local');
        config()->set('security.mfa.required', false);
        config()->set('security.uploads.scan_required', false);
        config()->set('security.uploads.pdf_requires_scanner', true);
        config()->set('security.uploads.clamav_host', null);
        $company = Company::create(['legal_name' => 'Empresa soporte']);
        $station = Station::create(['company_id' => $company->id, 'code' => 'DOC', 'name' => 'Estación soporte']);
        $tank = Tank::create(['station_id' => $station->id, 'code' => 'TK-DOC', 'name' => 'Tanque', 'nominal_capacity_gallons' => 10000, 'operational_capacity_gallons' => 8500, 'minimum_reserve_gallons' => 500]);
        $user = User::factory()->create(['company_id' => $company->id, 'station_id' => $station->id, 'role' => 'owner']);
        $purchase = InventoryPurchase::create(['station_id' => $station->id, 'tank_id' => $tank->id, 'user_id' => $user->id, 'document_number' => 'FAC-DOC', 'supplier_name' => 'Proveedor', 'status' => 'draft', 'document_type' => 'invoice', 'invoice_number' => 'FAC-DOC', 'invoice_date' => now(), 'gallons_invoiced' => 100, 'gallons_received' => 100, 'unit_cost' => 10, 'total_cost' => 1000, 'received_at' => now(), 'observation' => 'Prueba']);
        $file = UploadedFile::fake()->image('factura.jpg');
        $stored = app(SecureUploadService::class)->store($file, 'purchase-documents', false);
        $document = PurchaseDocument::create(['inventory_purchase_id' => $purchase->id, 'uploaded_by' => $user->id, 'document_type' => 'invoice', 'original_name' => 'factura.jpg', 'path' => $stored['path'], 'mime_type' => $stored['mime'], 'size_bytes' => $stored['size'], 'sha256' => $stored['sha256']]);

        $this->actingAs($user)->get(route('inventory.purchases.documents.show', [$purchase, $document]))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Cache-Control', 'max-age=0, must-revalidate, no-store, private');

        $otherCompany = Company::create(['legal_name' => 'Empresa ajena']);
        $otherStation = Station::create(['company_id' => $otherCompany->id, 'code' => 'OTHER', 'name' => 'Otra estación']);
        $outsider = User::factory()->create(['company_id' => $otherCompany->id, 'station_id' => $otherStation->id, 'role' => 'owner']);
        $this->actingAs($outsider)->get(route('inventory.purchases.documents.show', [$purchase, $document]))
            ->assertForbidden();
    }

    public function test_purchase_is_draft_until_approved(): void
    {
        $company = Company::create(['legal_name' => 'Test Company']);
        $station = Station::create(['company_id' => $company->id, 'code' => 'TEST', 'name' => 'Test Station']);
        $tank = Tank::create(['station_id' => $station->id, 'code' => 'TK-T', 'name' => 'Test Tank', 'nominal_capacity_gallons' => 10000, 'operational_capacity_gallons' => 8500, 'minimum_reserve_gallons' => 1000]);
        $supplier = Supplier::create(['company_id' => $company->id, 'legal_name' => 'Supplier Test']);
        $user = User::factory()->create(['company_id' => $company->id, 'station_id' => $station->id, 'role' => 'owner']);

        $response = $this->actingAs($user)->post(route('inventory.purchases.store'), ['tank_id' => $tank->id, 'supplier_id' => $supplier->id, 'document_type' => 'invoice', 'invoice_number' => 'FAC-TEST-1', 'document_number' => 'pending', 'invoice_date' => '2026-01-01', 'gallons_invoiced' => 2500, 'gallons_received' => 2500, 'unit_cost' => 100, 'observation' => 'Recepción de prueba', 'submit_action' => 'draft']);
        $purchase = InventoryPurchase::first();
        $response->assertRedirect();
        $this->assertSame('draft', $purchase->status);
        $this->assertCount(0, InventoryMovement::all());
    }

    public function test_confirmed_purchase_with_invoice_updates_inventory_once(): void
    {
        Storage::fake('local');
        $company = Company::create(['legal_name' => 'Test Company']);
        $station = Station::create(['company_id' => $company->id, 'code' => 'TEST', 'name' => 'Test Station']);
        $tank = Tank::create(['station_id' => $station->id, 'code' => 'TK-T', 'name' => 'Test Tank', 'nominal_capacity_gallons' => 10000, 'operational_capacity_gallons' => 8500, 'minimum_reserve_gallons' => 1000]);
        $supplier = Supplier::create(['company_id' => $company->id, 'legal_name' => 'Supplier Test']);
        $user = User::factory()->create(['company_id' => $company->id, 'station_id' => $station->id, 'role' => 'supervisor']);
        $approver = User::factory()->create(['company_id' => $company->id, 'station_id' => $station->id, 'role' => 'owner']);

        $response = $this->actingAs($user)->post(route('inventory.purchases.store'), ['tank_id' => $tank->id, 'supplier_id' => $supplier->id, 'document_type' => 'invoice', 'invoice_number' => 'FAC-CONFIRMED', 'document_number' => 'pending', 'invoice_date' => '2026-01-01', 'gallons_invoiced' => 1500, 'gallons_received' => 1500, 'unit_cost' => 100, 'transport_cost' => 0, 'other_costs' => 0, 'observation' => 'Recepción confirmada', 'submit_action' => 'confirm', 'invoice_file' => UploadedFile::fake()->image('factura.jpg')]);

        $response->assertRedirect(route('purchases.index'));
        $purchase = InventoryPurchase::firstOrFail();
        $this->assertSame('pending_review', $purchase->status);
        $this->assertCount(0, InventoryMovement::all());

        $this->actingAs($user)->post(route('inventory.purchases.approve', $purchase))
            ->assertSessionHasErrors('purchase');
        $this->assertSame('pending_review', $purchase->fresh()->status);

        $this->actingAs($approver)->post(route('inventory.purchases.approve', $purchase))->assertRedirect();
        $this->assertSame('approved', InventoryPurchase::first()->status);
        $this->assertSame('1500.0000', InventoryMovement::first()->quantity_gallons);
        $this->assertCount(1, InventoryMovement::all());
    }

    public function test_administrator_can_self_approve_with_or_without_password_and_support(): void
    {
        config()->set('security.mfa.required', false);
        $company = Company::create(['legal_name' => 'Empresa administrador']);
        $station = Station::create(['company_id' => $company->id, 'code' => 'ADMIN', 'name' => 'Estación administrador']);
        $tank = Tank::create(['station_id' => $station->id, 'code' => 'TK-ADMIN', 'name' => 'Tanque administrador', 'nominal_capacity_gallons' => 10000, 'operational_capacity_gallons' => 8500, 'minimum_reserve_gallons' => 1000]);
        $supplier = Supplier::create(['company_id' => $company->id, 'legal_name' => 'Supplier Admin']);
        $admin = User::factory()->create(['company_id' => $company->id, 'station_id' => $station->id, 'role' => 'admin']);

        $this->actingAs($admin)->post(route('inventory.purchases.store'), [
            'tank_id' => $tank->id, 'supplier_id' => $supplier->id, 'document_type' => 'invoice',
            'invoice_number' => 'FAC-AUTO', 'document_number' => 'pending', 'invoice_date' => '2026-01-01',
            'gallons_invoiced' => 1000, 'gallons_received' => 1000, 'unit_cost' => 100,
            'observation' => 'Compra autoaprobada sin soporte', 'submit_action' => 'confirm',
        ])->assertRedirect(route('purchases.index'));

        $this->actingAs($admin)->post(route('inventory.purchases.store'), [
            'tank_id' => $tank->id, 'supplier_id' => $supplier->id, 'document_type' => 'invoice',
            'invoice_number' => 'FAC-PASSWORD', 'document_number' => 'pending', 'invoice_date' => '2026-01-01',
            'gallons_invoiced' => 500, 'gallons_received' => 500, 'unit_cost' => 100,
            'observation' => 'Compra autoaprobada con contraseña', 'submit_action' => 'confirm',
            'approval_password' => 'password',
        ])->assertRedirect(route('purchases.index'));

        $this->actingAs($admin)->post(route('inventory.purchases.store'), [
            'tank_id' => $tank->id, 'supplier_id' => $supplier->id, 'document_type' => 'invoice',
            'invoice_number' => 'FAC-DRAFT', 'document_number' => 'pending', 'invoice_date' => '2026-01-01',
            'gallons_invoiced' => 250, 'gallons_received' => 250, 'unit_cost' => 100,
            'observation' => 'Borrador administrativo', 'submit_action' => 'draft',
        ])->assertRedirect(route('purchases.index'));

        $draft = InventoryPurchase::where('invoice_number', 'FAC-DRAFT')->firstOrFail();
        $this->actingAs($admin)->post(route('inventory.purchases.approve', $draft))->assertRedirect();

        $this->assertSame(3, InventoryPurchase::where('status', 'approved')->count());
        $this->assertSame(3, InventoryMovement::where('type', 'purchase_receipt')->count());
    }

    public function test_authorized_approver_can_approve_purchase_without_support_document(): void
    {
        config()->set('security.mfa.required', false);
        $company = Company::create(['legal_name' => 'Empresa sin soporte']);
        $station = Station::create(['company_id' => $company->id, 'code' => 'NOSUP', 'name' => 'Estación sin soporte']);
        $tank = Tank::create(['station_id' => $station->id, 'code' => 'TK-NOSUP', 'name' => 'Tanque sin soporte', 'nominal_capacity_gallons' => 10000, 'operational_capacity_gallons' => 8500, 'minimum_reserve_gallons' => 1000]);
        $supplier = Supplier::create(['company_id' => $company->id, 'legal_name' => 'Supplier No Support']);
        $creator = User::factory()->create(['company_id' => $company->id, 'station_id' => $station->id, 'role' => 'supervisor']);
        $approver = User::factory()->create(['company_id' => $company->id, 'station_id' => $station->id, 'role' => 'admin']);

        $this->actingAs($creator)->post(route('inventory.purchases.store'), [
            'tank_id' => $tank->id, 'supplier_id' => $supplier->id, 'document_type' => 'invoice',
            'invoice_number' => 'FAC-NOSUPPORT', 'document_number' => 'pending', 'invoice_date' => '2026-01-01',
            'gallons_invoiced' => 750, 'gallons_received' => 750, 'unit_cost' => 100,
            'observation' => 'Compra pendiente sin foto', 'submit_action' => 'confirm',
        ])->assertRedirect(route('purchases.index'));

        $purchase = InventoryPurchase::firstOrFail();
        $this->assertSame('pending_review', $purchase->status);
        $this->actingAs($approver)->post(route('inventory.purchases.approve', $purchase))->assertRedirect();
        $this->assertSame('approved', $purchase->fresh()->status);
        $this->assertCount(1, InventoryMovement::where('type', 'purchase_receipt')->get());
    }
}
