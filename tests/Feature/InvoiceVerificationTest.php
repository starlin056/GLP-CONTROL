<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\FiscalAuthorization;
use App\Models\Station;
use App\Models\User;
use App\Services\InvoiceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InvoiceVerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_issued_invoice_has_a_real_qr_and_public_verification(): void
    {
        $company = Company::create(['legal_name' => 'Negocio GLP Test', 'tax_id' => '1-01-12345-6']);
        $station = Station::create(['company_id' => $company->id, 'code' => 'TEST', 'name' => 'Estación Test']);
        $user = User::factory()->create(['company_id' => $company->id, 'station_id' => $station->id, 'role' => 'owner']);
        FiscalAuthorization::create([
            'company_id' => $company->id,
            'document_type' => 'E32',
            'series' => 'B02',
            'authorized_from' => 1,
            'authorized_to' => 100,
            'registered_at' => now()->toDateString(),
            'valid_until' => now()->addYear()->toDateString(),
            'active' => true,
        ]);

        $invoice = app(InvoiceService::class)->issue($user, [
            'document_type' => 'E32',
            'customer_name' => 'Consumidor final',
            'subtotal' => 100,
            'tax' => 18,
            'total' => 118,
        ]);

        $this->assertSame('B020000000001', $invoice->ncf);
        $this->assertSame(1, $invoice->fiscalAuthorization->fresh()->used_count);
        $this->assertTrue(app(InvoiceService::class)->isValid($invoice));
        $this->get(route('invoices.verify', $invoice->public_token))->assertOk()->assertSee('Factura validada')->assertSee($invoice->ncf);
        $this->get(route('invoices.qr', $invoice->public_token))->assertOk()->assertHeader('content-type', 'image/png');
    }
}
