<?php

namespace Tests\Unit;

use App\Services\ZarelaFactEcfService;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ZarelaFactEcfServiceTest extends TestCase
{
    public function test_it_wraps_documents_for_validation_and_submission_using_environment(): void
    {
        config()->set([
            'services.zarelafact.enabled' => true,
            'services.zarelafact.environment' => 'certecf',
            'services.zarelafact.partner_key' => 'test-partner-key',
            'services.zarelafact.fiscal_account_id' => 'account-1',
            'services.zarelafact.base_url' => 'https://api.zarelafact.test/partner/v1',
        ]);

        Http::fake([
            'https://api.zarelafact.test/partner/v1/*' => Http::response([
                'valid' => true,
                'documentId' => 'document-1',
            ], 201),
        ]);

        $service = app(ZarelaFactEcfService::class);
        $payload = ['ECF' => ['Encabezado' => ['IdDoc' => ['TipoeCF' => '32']]]];

        $this->assertSame('certecf', $service->environment());

        $validation = $service->validateDocument($payload);
        $submission = $service->sendDocument($payload);

        $this->assertTrue($validation['valid']);
        $this->assertSame('document-1', $submission['documentId']);
        Http::assertSentCount(2);
        Http::assertSent(fn ($request) => $request->url() ===
            'https://api.zarelafact.test/partner/v1/fiscal-accounts/account-1/certecf/documents?validate=true'
            && $request->data()['document'] === $payload);
    }
}
