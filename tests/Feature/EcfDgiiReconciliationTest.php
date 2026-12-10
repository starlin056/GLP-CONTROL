<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\EcfDocument;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class EcfDgiiReconciliationTest extends TestCase
{
    use RefreshDatabase;

    public function test_master_batch_reconciliation_updates_statuses_preserves_security_code_and_separates_not_found(): void
    {
        config([
            'services.mseller.enabled' => true,
            'services.zarelafact.enabled' => false,
            'services.zarelafact.provider' => 'mseller',
        ]);

        $company = Company::create([
            'legal_name' => 'PEGUERO GAS SRL',
            'trade_name' => 'PEGUERO GAS',
            'tax_id' => '131090257',
            'ecf_engine_mode' => 'sellernet',
            'ecf_custom_base_url' => 'https://ecf.peguerogas.com',
            'mseller_enabled' => true,
            'mseller_environment' => 'eCF',
            'mseller_api_key_ecf' => 'prod-key-123',
            'mseller_email' => 'starlin056@gmail.com',
            'mseller_password' => 'secret-pass',
        ]);

        $owner = User::factory()->create([
            'company_id' => $company->id,
            'role' => 'owner',
            'active' => true,
            'must_change_password' => false,
        ]);
        $master = User::factory()->create([
            'role' => 'master',
            'is_master' => true,
            'active' => true,
            'must_change_password' => false,
        ]);

        $seed = [
            ['encf' => 'E320000000490', 'code' => 'AAA111', 'total' => 723.00],
            ['encf' => 'E320000000491', 'code' => 'BBB222', 'total' => 760.00],
            ['encf' => 'E320000000492', 'code' => 'CCC333', 'total' => 5480.00],
            ['encf' => 'E320000000493', 'code' => 'DDD444', 'total' => 5640.00],
        ];

        $docs = [];
        foreach ($seed as $row) {
            $invoice = Invoice::create([
                'company_id' => $company->id,
                'public_token' => (string) \Illuminate\Support\Str::uuid(),
                'verification_signature' => hash('sha256', $row['encf']),
                'document_type' => 'E32',
                'ncf' => $row['encf'],
                'issued_at' => now()->subDays(3),
                'customer_name' => 'Consumidor final',
                'customer_type' => 'consumer',
                'subtotal' => round($row['total'] / 1.18, 2),
                'tax' => round($row['total'] - ($row['total'] / 1.18), 2),
                'total' => $row['total'],
                'currency' => 'DOP',
                'status' => 'issued',
                'issued_by' => $owner->id,
            ]);

            $docs[$row['encf']] = EcfDocument::create([
                'company_id' => $company->id,
                'invoice_id' => $invoice->id,
                'environment' => 'eCF',
                'document_type' => 'E32',
                'encf' => $row['encf'],
                'status' => 'received',
                'mseller_status' => 'En Cola',
                'security_code' => $row['code'],
                'dgii_track_id' => 'mseller-track-'.$row['encf'],
            ]);
        }

        Http::fake([
            'https://ecf.peguerogas.com/eCF/customer/authentication' => Http::response([
                'idToken' => 'jwt-reconcile-test',
                'expiresIn' => 3600,
            ], 200),
            'https://ecf.peguerogas.com/eCF/documentos-ecf/summary' => Http::response([
                'ok' => true,
                'kpis' => [
                    'total' => 4,
                    'produccionCount' => 4,
                    'certificacionCount' => 0,
                    'pruebasCount' => 0,
                    'filteredTotal' => 4,
                ],
                'documents' => [],
            ], 200),
            'https://ecf.peguerogas.com/eCF/documentos-ecf/status/batch' => Http::response([
                'results' => [
                    ['encf' => 'E320000000490', 'codigo' => 1, 'estado' => 'Aceptado'],
                    ['encf' => 'E320000000491', 'codigo' => 4, 'estado' => 'Aceptado Condicional', 'mensajes' => [['codigo' => 10, 'valor' => 'Observación de formato']]],
                    ['encf' => 'E320000000492', 'codigo' => 2, 'estado' => 'Rechazado', 'mensajes' => [['codigo' => 99, 'valor' => 'Secuencia rechazada en DGII']]],
                    ['encf' => 'E320000000493', 'codigo' => 0, 'estado' => 'No encontrado'],
                ],
            ], 200),
        ]);

        $response = $this->actingAs($master)->postJson(route('master.companies.ecf.reconcile', $company), [
            'environment' => 'eCF',
            'batch_size' => 25,
        ]);

        $response->assertOk()->assertJson([
            'ok' => true,
            'processed' => 4,
            'remaining' => 0,
            'accepted' => 1,
            'accepted_conditional' => 1,
            'rejected' => 1,
            'not_found' => 1,
            'still_pending' => 0,
        ]);

        foreach ($docs as $encf => $doc) {
            $doc->refresh();
            $expectedOriginalCode = collect($seed)->firstWhere('encf', $encf)['code'];
            $this->assertSame($expectedOriginalCode, $doc->security_code);
        }

        $this->assertSame('accepted', $docs['E320000000490']->status);
        $this->assertSame('accepted_conditional', $docs['E320000000491']->status);
        $this->assertSame('rejected', $docs['E320000000492']->status);
        $this->assertSame('not_found', $docs['E320000000493']->status);

        $this->assertDatabaseHas('ecf_status_logs', [
            'ecf_document_id' => $docs['E320000000493']->id,
            'event_type' => 'dgii.reconciliation',
            'from_status' => 'received',
            'to_status' => 'not_found',
        ]);

        // Verifica que Master UI muestra 'No encontrado en DGII' separado de Rechazados
        $view = $this->actingAs($master)->get(route('master.companies.show', ['company' => $company, 'tab' => 'mseller', 'ecf_env' => 'eCF']));
        $view->assertOk();
        $view->assertSee('No encontrado en DGII');
        $view->assertSee('1 comprobante(s) con estado DGII código 0 (No encontrado)');
    }

    public function test_reconcile_command_paginates_cursor_batches_cleanly(): void
    {
        config([
            'services.mseller.enabled' => true,
            'services.zarelafact.enabled' => false,
            'services.zarelafact.provider' => 'mseller',
        ]);

        $company = Company::create([
            'legal_name' => 'EMPRESA CURSOR SRL',
            'tax_id' => '131090257',
            'ecf_engine_mode' => 'sellernet',
            'ecf_custom_base_url' => 'https://ecf.peguerogas.com',
            'mseller_enabled' => true,
            'mseller_environment' => 'eCF',
            'mseller_api_key_ecf' => 'prod-key-123',
            'mseller_email' => 'starlin056@gmail.com',
            'mseller_password' => 'secret-pass',
        ]);

        $owner = User::factory()->create(['company_id' => $company->id, 'role' => 'owner', 'active' => true]);

        foreach (['E320000000001', 'E320000000002', 'E320000000003'] as $encf) {
            $invoice = Invoice::create([
                'company_id' => $company->id,
                'public_token' => (string) \Illuminate\Support\Str::uuid(),
                'verification_signature' => hash('sha256', $encf),
                'document_type' => 'E32',
                'ncf' => $encf,
                'issued_at' => now(),
                'customer_name' => 'Consumidor final',
                'customer_type' => 'consumer',
                'subtotal' => 100,
                'tax' => 18,
                'total' => 118,
                'currency' => 'DOP',
                'status' => 'issued',
                'issued_by' => $owner->id,
            ]);
            EcfDocument::create([
                'company_id' => $company->id,
                'invoice_id' => $invoice->id,
                'environment' => 'eCF',
                'document_type' => 'E32',
                'encf' => $encf,
                'status' => 'received',
                'security_code' => substr(md5($encf), 0, 6),
            ]);
        }

        Http::fake([
            'https://ecf.peguerogas.com/eCF/customer/authentication' => Http::response(['idToken' => 'jwt-cli'], 200),
            'https://ecf.peguerogas.com/eCF/documentos-ecf/status/batch' => function ($request) {
                $results = collect($request['items'] ?? [])->map(fn ($item) => [
                    'encf' => $item['encf'],
                    'codigo' => $item['encf'] === 'E320000000002' ? 3 : 1,
                    'estado' => $item['encf'] === 'E320000000002' ? 'En Proceso' : 'Aceptado',
                ])->all();

                return Http::response(['results' => $results], 200);
            },
        ]);

        $this->artisan('ecf:reconcile-dgii', [
            '--company' => $company->id,
            '--ecf-env' => 'eCF',
            '--batch' => 2,
        ])->assertExitCode(0);

        $this->assertSame('accepted', EcfDocument::where('encf', 'E320000000001')->value('status'));
        $this->assertSame('received', EcfDocument::where('encf', 'E320000000002')->value('status'));
        $this->assertSame('accepted', EcfDocument::where('encf', 'E320000000003')->value('status'));
    }
}
