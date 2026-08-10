<?php

namespace Tests\Feature;

use App\Services\MSellerEcfService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MSellerIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_mseller_authenticates_on_the_server_and_validates_without_sending(): void
    {
        config([
            'services.mseller.enabled' => true,
            'services.mseller.environment' => 'TesteCF',
            'services.mseller.base_url' => 'https://ecf.api.mseller.app',
            'services.mseller.email' => 'test@example.com',
            'services.mseller.password' => 'secret',
            'services.mseller.api_key' => 'test-api-key',
        ]);
        Http::fake([
            '*customer/authentication' => Http::response(['idToken' => 'server-token'], 200),
            '*documentos-ecf?validate=true' => Http::response(['valid' => true], 200),
        ]);

        $result = app(MSellerEcfService::class)->validateDocument(['ECF' => ['Encabezado' => ['Version' => '1.0']]]);

        $this->assertTrue($result['valid']);
        Http::assertSent(fn ($request) => str_contains($request->url(), '/customer/authentication') && $request->data()['email'] === 'test@example.com');
        Http::assertSent(fn ($request) => str_contains($request->url(), 'documentos-ecf?validate=true') && $request->header('X-API-KEY')[0] === 'test-api-key' && $request->header('Authorization')[0] === 'Bearer server-token');
    }
}
