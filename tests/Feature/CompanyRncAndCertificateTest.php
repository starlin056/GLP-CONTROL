<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\InvoiceTemplate;
use App\Models\Role;
use App\Models\Station;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CompanyRncAndCertificateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlSeeder::class);
        config([
            'security.mfa.required' => false,
            'services.mseller.enabled' => true,
            'services.mseller.base_url' => 'https://ecf.api.mseller.app',
            'services.rnc_lookup.enabled' => true,
            'services.rnc_lookup.base_url' => 'https://rnc.megaplus.com.do/api/consulta',
            'services.rnc_lookup.enforce_verification' => true,
        ]);
    }

    public function test_rnc_lookup_endpoint_returns_dgii_legal_data(): void
    {
        $user = $this->createOwnerUser();

        Http::fake([
            'rnc.megaplus.com.do/*' => Http::response([
                'error' => false,
                'codigo_http' => 200,
                'mensaje' => 'Consulta Exitosa',
                'nombre_razon_social' => 'SOLUCIONES ENERGETICAS DOMINICANAS SRL',
                'nombre_comercial' => 'SOLENERGIA',
                'estado' => 'ACTIVO',
                'actividad_economica' => 'COMERCIALIZACION DE COMBUSTIBLES Y GLP',
                'regimen_de_pagos' => 'NORMAL',
                'rnc_consultado' => '131090257',
            ], 200),
        ]);

        $response = $this->actingAs($user)
            ->getJson(route('company.rnc-lookup', ['rnc' => '131-09025-7']))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('rnc', '131090257')
            ->assertJsonPath('legal_name', 'SOLUCIONES ENERGETICAS DOMINICANAS SRL')
            ->assertJsonPath('trade_name', 'SOLENERGIA')
            ->assertJsonPath('status', 'ACTIVO')
            ->assertJsonPath('economic_activity', 'COMERCIALIZACION DE COMBUSTIBLES Y GLP');

        $this->assertSame('NORMAL', $response->json('payment_regime'));
    }

    public function test_rnc_lookup_rejects_invalid_rnc_length(): void
    {
        $user = $this->createOwnerUser();

        $this->actingAs($user)
            ->getJson(route('company.rnc-lookup', ['rnc' => '12345']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('rnc');
    }

    public function test_company_update_enforces_legal_name_from_dgii_padrone(): void
    {
        $user = $this->createOwnerUser();
        $company = $user->company;

        Http::fake([
            'rnc.megaplus.com.do/*' => Http::response([
                'error' => false,
                'codigo_http' => 200,
                'mensaje' => 'Consulta Exitosa',
                'nombre_razon_social' => 'ESTACION DE SERVICIOS EL SOL SRL',
                'nombre_comercial' => 'EL SOL GLP',
                'estado' => 'ACTIVO',
                'actividad_economica' => 'VENTA DE GLP',
                'regimen_de_pagos' => 'NORMAL',
                'rnc_consultado' => '131090257',
            ], 200),
        ]);

        // El usuario intenta enviar un nombre legal ficticio 'Nombre Falso SRL'
        $response = $this->actingAs($user)
            ->from(route('company.index'))
            ->put(route('company.update'), [
                'legal_name' => 'Nombre Falso SRL',
                'tax_id' => '131-09025-7',
                'trade_name' => 'Mi Nombre Comercial',
                'phone' => '809-555-1234',
                'email' => 'admin@elsol.com.do',
                'address' => 'Av. 27 de Febrero #50',
            ]);

        $response->assertRedirect(route('company.index'));

        $company->refresh();
        // Debe ignorar 'Nombre Falso SRL' y guardar el de la DGII
        $this->assertSame('ESTACION DE SERVICIOS EL SOL SRL', $company->legal_name);
        $this->assertSame('131090257', $company->tax_id);
        $this->assertSame('Mi Nombre Comercial', $company->trade_name);
        $this->assertNotNull($company->tax_verified_at);
        $this->assertSame('ACTIVO', $company->tax_status);
        $this->assertSame('VENTA DE GLP', $company->economic_activity);
    }

    public function test_company_in_production_cannot_change_rnc(): void
    {
        $user = $this->createOwnerUser();
        $company = $user->company;
        $company->update([
            'tax_id' => '131090257',
            'legal_name' => 'ESTACION PRODUCTIVA SRL',
            'electronic_issuer_since' => now()->subMonths(2)->toDateString(),
            'mseller_environment' => 'eCF',
            'ecf_certification_status' => 'certified',
        ]);

        $response = $this->actingAs($user)
            ->put(route('company.update'), [
                'legal_name' => 'ESTACION PRODUCTIVA SRL',
                'tax_id' => '101010101', // Intento de cambiar RNC
                'trade_name' => 'Comercial',
            ]);

        $response->assertSessionHasErrors('tax_id');

        $company->refresh();
        $this->assertSame('131090257', $company->tax_id);
    }

    public function test_upload_certificate_rejects_wrong_password(): void
    {
        $user = $this->createOwnerUser();

        // Generar un p12 válido con contraseña 'password-correcta'
        $p12Content = $this->generateSelfSignedPkcs12('password-correcta');
        $uploadedFile = UploadedFile::fake()->createWithContent('cert.p12', $p12Content);

        // Subir con contraseña incorrecta
        $response = $this->actingAs($user)
            ->post(route('company.ecf.certificate.upload'), [
                'certificate_file' => $uploadedFile,
                'certificate_password' => 'password-incorrecta',
            ]);

        $response->assertSessionHasErrors('certificate_password');
        $user->company->refresh();
        $this->assertFalse($user->company->hasActiveCertificate());
    }

    public function test_upload_certificate_extracts_metadata_and_forwards_to_mseller(): void
    {
        $user = $this->createOwnerUser();
        $company = $user->company;
        $company->update([
            'ecf_engine_mode' => 'mseller',
            'mseller_email' => 'mseller-test@example.com',
            'mseller_password' => 'secret-pass',
            'mseller_api_key_testecf' => 'test-api-key-xyz',
            'mseller_environment' => 'TesteCF',
        ]);

        $p12Content = $this->generateSelfSignedPkcs12('secret123', 'CN=ESTACION DE SERVICIOS EL SOL SRL');
        $uploadedFile = UploadedFile::fake()->createWithContent('certificado_fiscal.p12', $p12Content);

        Http::fake([
            'ecf.api.mseller.app/TesteCF/customer/authentication' => Http::response([
                'idToken' => 'fake-mseller-token',
            ], 200),
            'ecf.api.mseller.app/TesteCF/customer/certificate' => Http::response([
                'success' => true,
                'message' => 'Certificate installed successfully',
            ], 200),
        ]);

        $response = $this->actingAs($user)
            ->from(route('company.index', ['tab' => 'ecf']))
            ->post(route('company.ecf.certificate.upload'), [
                'certificate_file' => $uploadedFile,
                'certificate_password' => 'secret123',
            ]);

        $response->assertRedirect(route('company.index', ['tab' => 'ecf']));
        $response->assertSessionHas('status');

        Http::assertSent(fn ($request) => $request->url() === 'https://ecf.api.mseller.app/TesteCF/customer/certificate');

        $company->refresh();
        $this->assertTrue($company->hasActiveCertificate());
        $this->assertNotNull($company->ecf_certificate_uploaded_at);
        $this->assertNotNull($company->ecf_certificate_expires_at);
        $this->assertNotNull($company->ecf_certificate_fingerprint);
        $this->assertStringContainsString('ESTACION DE SERVICIOS EL SOL SRL', (string) $company->ecf_certificate_subject);
    }

    public function test_master_can_upload_certificate_for_client_subaccount(): void
    {
        $clientUser = $this->createOwnerUser();
        $company = $clientUser->company;
        $company->update([
            'ecf_engine_mode' => 'mseller',
            'mseller_email' => 'mseller-subaccount@example.com',
            'mseller_password' => 'secret-pass',
            'mseller_api_key_certecf' => 'certecf-key-123',
            'mseller_environment' => 'CerteCF',
        ]);

        $masterUser = User::factory()->create([
            'role' => 'master',
            'is_master' => true,
            'active' => true,
            'must_change_password' => false,
        ]);

        $p12Content = $this->generateSelfSignedPkcs12('passMaster123', 'CN=SUBACCOUNT FISCAL SRL');
        $uploadedFile = UploadedFile::fake()->createWithContent('master_cert.p12', $p12Content);

        Http::fake([
            'ecf.api.mseller.app/CerteCF/customer/authentication' => Http::response([
                'idToken' => 'fake-mseller-certecf-token',
            ], 200),
            'ecf.api.mseller.app/CerteCF/customer/certificate' => Http::response([
                'success' => true,
                'message' => 'Installed by partner master',
            ], 200),
        ]);

        $response = $this->actingAs($masterUser)
            ->post(route('master.companies.mseller.certificate.upload', $company), [
                'certificate_file' => $uploadedFile,
                'certificate_password' => 'passMaster123',
            ]);

        $response->assertRedirect(route('master.companies.show', [$company, 'tab' => 'mseller']));
        $response->assertSessionHas('status');

        Http::assertSent(fn ($request) => $request->url() === 'https://ecf.api.mseller.app/CerteCF/customer/certificate');

        $company->refresh();
        $this->assertTrue($company->hasActiveCertificate());
        $this->assertStringContainsString('SUBACCOUNT FISCAL SRL', (string) $company->ecf_certificate_subject);
    }

    public function test_master_can_sync_certificate_from_ecf_engine(): void
    {
        $masterUser = User::factory()->create([
            'role' => 'master',
            'is_master' => true,
            'active' => true,
            'must_change_password' => false,
        ]);
        $company = Company::create([
            'legal_name' => 'EMPRESA SYNC TEST SRL',
            'tax_id' => '131090257',
            'active' => true,
            'ecf_engine_mode' => 'sellernet',
            'ecf_custom_base_url' => 'https://mock-engine.local',
        ]);

        Http::fake([
            'https://mock-engine.local/*' => Http::response([
                'ok' => true,
                'certificateConfigured' => true,
                'certificate' => [
                    'subject' => 'CN=AFRO ALFREDO PEGUERO MOTA, O=PEGUERO GAS SRL',
                    'expiresAt' => '2028-10-30',
                    'thumbprint' => 'abc123thumbprint',
                ],
            ], 200),
        ]);

        $response = $this->actingAs($masterUser)
            ->post(route('master.companies.mseller.certificate.sync', $company));

        $response->assertRedirect(route('master.companies.show', [$company, 'tab' => 'mseller']));
        $response->assertSessionHas('status');

        $company->refresh();
        $this->assertTrue($company->hasActiveCertificate());
        $this->assertEquals('CN=AFRO ALFREDO PEGUERO MOTA, O=PEGUERO GAS SRL', $company->ecf_certificate_subject);
        $this->assertEquals('2028-10-30 00:00:00', $company->ecf_certificate_expires_at?->toDateTimeString());
    }

    public function test_company_index_view_renders_clean_onboarding_and_no_raw_urls(): void
    {
        $user = $this->createOwnerUser();

        $response = $this->actingAs($user)->get(route('company.index', ['tab' => 'ecf']));
        $response->assertOk();

        // Debe contener los pasos limpios
        $response->assertSee('Emisión Electrónica');
        $response->assertSee('Paso 1 · Identidad Fiscal');
        $response->assertSee('Paso 2 · Certificado Digital (.p12)');
        $response->assertSee('Garantía de Seguridad y Privacidad');

        // NO debe contener los datos confusos del proveedor ni referencias a .env en la vista del cliente
        $response->assertDontSee('IT SOLUCLICK');
        $response->assertDontSee('130862346');
        $response->assertDontSee('Validación previa: Desactivada');
        $response->assertDontSee('.env');
    }

    private function createOwnerUser(): User
    {
        $company = Company::create([
            'legal_name' => 'Empresa Inicial SRL',
            'tax_id' => '101010101',
            'active' => true,
        ]);

        $template = InvoiceTemplate::create([
            'company_id' => $company->id,
            'code' => 'thermal-' . uniqid(),
            'name' => 'Térmica',
            'description' => 'Plantilla para recibos de 80 mm',
            'paper_size' => 'LASER_80MM',
            'primary_color' => '#111827',
            'accent_color' => '#2563eb',
            'footer_text' => 'Gracias por su preferencia',
            'active' => true,
        ]);
        $company->update(['selected_invoice_template_id' => $template->id]);

        $station = Station::create([
            'company_id' => $company->id,
            'code' => 'ST-' . uniqid(),
            'name' => 'Estación Central',
            'sale_price_per_gallon' => 145.50,
        ]);

        $ownerRole = Role::firstOrCreate(['slug' => 'owner'], ['name' => 'Propietario', 'company_id' => $company->id]);

        return User::factory()->create([
            'company_id' => $company->id,
            'station_id' => $station->id,
            'role' => 'owner',
            'role_id' => $ownerRole->id,
        ]);
    }

    private function generateSelfSignedPkcs12(string $password, string $commonName = 'CN=Test Certificate'): string
    {
        $opensslCnf = null;
        if (file_exists('C:/xampp/php/extras/ssl/openssl.cnf')) {
            $opensslCnf = 'C:/xampp/php/extras/ssl/openssl.cnf';
        } elseif (file_exists('C:/xampp/apache/bin/openssl.cnf')) {
            $opensslCnf = 'C:/xampp/apache/bin/openssl.cnf';
        }
        $configArgs = $opensslCnf ? ['config' => $opensslCnf] : [];

        $dn = [
            'countryName' => 'DO',
            'stateOrProvinceName' => 'Distrito Nacional',
            'localityName' => 'Santo Domingo',
            'organizationName' => 'GLP Test SRL',
            'commonName' => str_replace('CN=', '', $commonName),
        ];

        $privKey = openssl_pkey_new(array_merge([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ], $configArgs));

        $csr = openssl_csr_new($dn, $privKey, array_merge(['digest_alg' => 'sha256'], $configArgs));
        $x509 = openssl_csr_sign($csr, null, $privKey, 365, array_merge(['digest_alg' => 'sha256'], $configArgs));

        $p12Out = '';
        openssl_pkcs12_export($x509, $p12Out, $privKey, $password, $configArgs);

        return $p12Out;
    }
}

