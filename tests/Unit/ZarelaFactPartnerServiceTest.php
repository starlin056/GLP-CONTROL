<?php

namespace Tests\Unit;

use App\Models\Company;
use App\Services\ZarelaFactEcfService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ZarelaFactPartnerServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.zarelafact.enabled' => true,
            'services.zarelafact.partner_key' => 'test-partner-key',
            'services.zarelafact.base_url' => 'https://api.zarelafact.test/partner/v1',
            'services.zarelafact.browser_origin' => 'https://erp.test.com',
            'services.zarelafact.environment' => 'testecf',
        ]);
    }

    public function test_provision_account_by_external_tenant_id(): void
    {
        $company = Company::create([
            'legal_name' => 'Combustibles del Caribe, SRL',
            'trade_name' => 'Caribe Gas',
            'tax_id' => '1-33-81616-4',
            'email' => 'fiscal@caribegas.test',
            'phone' => '809-555-0101',
            'address' => 'Av. 27 de Febrero #100, Santo Domingo',
        ]);

        Http::fake([
            'https://api.zarelafact.test/partner/v1/fiscal-accounts/by-external-id/*' => Http::response([
                'fiscalAccountId' => 'b8c8d6e2-1234-4567-89ab-cdef01234567',
                'externalTenantId' => $company->ensureExternalTenantId(),
                'status' => 'active',
                'environments' => ['testecf', 'certecf'],
                'certification' => ['status' => 'not_started'],
            ], 200),
        ]);

        $service = app(ZarelaFactEcfService::class);
        $result = $service->provisionAccount($company);

        $this->assertSame('b8c8d6e2-1234-4567-89ab-cdef01234567', $result['fiscalAccountId']);
        $company->refresh();
        $this->assertSame('b8c8d6e2-1234-4567-89ab-cdef01234567', $company->zarelafact_fiscal_account_id);

        Http::assertSent(function ($request) use ($company) {
            return $request->method() === 'PUT'
                && str_contains($request->url(), '/fiscal-accounts/by-external-id/')
                && $request->header('X-PARTNER-KEY')[0] === 'test-partner-key'
                && $request->data()['rnc'] === '133816164'
                && $request->data()['legalName'] === 'Combustibles del Caribe, SRL';
        });
    }

    public function test_create_certificate_upload_session(): void
    {
        $company = Company::create([
            'legal_name' => 'Empresa Test, SRL',
            'tax_id' => '101123456',
            'zarelafact_fiscal_account_id' => 'acc-uuid-999',
        ]);

        Http::fake([
            'https://api.zarelafact.test/partner/v1/fiscal-accounts/acc-uuid-999/certificate-upload-sessions' => Http::response([
                'uploadId' => 'up-123',
                'uploadUrl' => 'https://api.zarelafact.test/uploads/up-123',
                'uploadToken' => 'upload-jwt-token',
                'expiresAt' => now()->addMinutes(30)->toIso8601String(),
                'maxBytes' => 5242880,
                'browserOrigin' => 'https://erp.test.com',
                'allowedExtensions' => ['.p12', '.pfx'],
            ], 201),
        ]);

        $service = app(ZarelaFactEcfService::class);
        $session = $service->createCertificateUploadSession($company);

        $this->assertSame('https://api.zarelafact.test/uploads/up-123', $session['uploadUrl']);
        $this->assertSame('upload-jwt-token', $session['uploadToken']);

        Http::assertSent(function ($request) {
            return $request->url() === 'https://api.zarelafact.test/partner/v1/fiscal-accounts/acc-uuid-999/certificate-upload-sessions'
                && $request->data()['browserOrigin'] === 'https://erp.test.com';
        });
    }

    public function test_create_certification_session(): void
    {
        $company = Company::create([
            'legal_name' => 'Empresa Test, SRL',
            'tax_id' => '101123456',
            'zarelafact_fiscal_account_id' => 'acc-uuid-999',
        ]);

        Http::fake([
            'https://api.zarelafact.test/partner/v1/fiscal-accounts/acc-uuid-999/certification-sessions' => Http::response([
                'fiscalAccountId' => 'acc-uuid-999',
                'url' => 'https://app.zarelafact.test/embedded/certification?token=sign123',
                'browserOrigin' => 'https://erp.test.com',
                'expiresAt' => now()->addMinutes(120)->toIso8601String(),
            ], 201),
        ]);

        $service = app(ZarelaFactEcfService::class);
        $session = $service->createCertificationSession($company);

        $this->assertSame('https://app.zarelafact.test/embedded/certification?token=sign123', $session['url']);
    }

    public function test_blocks_production_emission_when_production_is_not_active(): void
    {
        config(['services.zarelafact.environment' => 'production']);

        $company = Company::create([
            'legal_name' => 'Empresa Test, SRL',
            'tax_id' => '101123456',
            'zarelafact_fiscal_account_id' => 'acc-uuid-999',
            'zarelafact_production_state' => 'inactive',
        ]);

        $service = app(ZarelaFactEcfService::class);

        $this->expectException(ValidationException::class);
        $service->sendDocument(['ECF' => []], $company);
    }
}

