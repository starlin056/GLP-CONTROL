<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Station;
use App\Models\User;
use App\Services\SecureUploadService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_privileged_user_must_enroll_and_verify_mfa_and_totp_cannot_be_replayed(): void
    {
        config()->set('security.mfa.required', true);
        [$user] = $this->tenantOwner();

        $this->actingAs($user)->get(route('dashboard'))
            ->assertRedirect(route('auth.mfa.setup'));

        $this->get(route('auth.mfa.setup'))->assertOk();
        $secret = $user->fresh()->two_factor_secret;
        $this->assertNotEmpty($secret);

        $google2fa = app(Google2FA::class);
        $this->post(route('auth.mfa.confirm'), ['code' => $google2fa->getCurrentOtp($secret)])
            ->assertOk()
            ->assertSeeText('Guarde sus códigos de recuperación');
        $this->assertNotNull($user->fresh()->two_factor_confirmed_at);
        $this->get(route('dashboard'))->assertOk();

        $this->travel(31)->seconds();
        $freshCode = $google2fa->getCurrentOtp($secret);
        $this->flushSession();
        $this->actingAs($user)->get(route('dashboard'))
            ->assertRedirect(route('auth.mfa.challenge'));
        $this->post(route('auth.mfa.verify'), ['code' => $freshCode])
            ->assertRedirect(route('dashboard'));

        $this->flushSession();
        $this->actingAs($user)->post(route('auth.mfa.verify'), ['code' => $freshCode])
            ->assertSessionHasErrors('code');
    }

    public function test_mfa_challenge_verify_returns_json_redirect_or_validation_error(): void
    {
        config()->set('security.mfa.required', true);
        [$user] = $this->tenantOwner();
        $google2fa = app(Google2FA::class);

        $this->actingAs($user)->get(route('auth.mfa.setup'))->assertOk();
        $secret = $user->fresh()->two_factor_secret;
        $this->post(route('auth.mfa.confirm'), ['code' => $google2fa->getCurrentOtp($secret)])
            ->assertOk();

        $this->travel(31)->seconds();
        $freshCode = $google2fa->getCurrentOtp($secret);
        $this->flushSession();
        $this->actingAs($user)->get(route('auth.mfa.challenge'))->assertOk();

        $this->postJson(route('auth.mfa.verify'), ['code' => '000000'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['code']);

        $this->postJson(route('auth.mfa.verify'), ['code' => $freshCode])
            ->assertOk()
            ->assertJsonStructure(['redirect'])
            ->assertJsonPath('redirect', route('dashboard'));
    }

    public function test_audit_chain_detects_database_tampering(): void
    {
        [$user] = $this->tenantOwner();
        config()->set('security.mfa.required', false);

        $this->actingAs($user)->post(route('logout'))->assertRedirect(route('login'));
        $this->assertDatabaseCount('audit_logs', 1);
        $this->artisan('security:audit-verify')->assertSuccessful();

        DB::table('audit_logs')->where('id', AuditLog::firstOrFail()->id)
            ->update(['metadata' => json_encode(['altered' => true])]);

        $this->artisan('security:audit-verify')->assertFailed();
    }

    public function test_csp_uses_nonce_without_unsafe_inline_or_event_attributes(): void
    {
        $response = $this->get(route('home'))->assertOk();
        $csp = (string) $response->headers->get('Content-Security-Policy');

        $this->assertMatchesRegularExpression("~script-src 'self' 'nonce-[A-Za-z0-9+/=]+'~", $csp);
        $this->assertMatchesRegularExpression("~style-src 'self' 'nonce-[A-Za-z0-9+/=]+'~", $csp);
        $this->assertStringContainsString("style-src-attr 'unsafe-inline'", $csp);
        $this->assertStringContainsString("script-src-attr 'none'", $csp);
        $this->assertStringContainsString("https://ecf.mseller.app", $csp);
        $this->assertStringContainsString("https://zarelafact.com", $csp);
        $this->assertMatchesRegularExpression("~'nonce-[A-Za-z0-9+/=]+'~", $csp);
        $this->assertDoesNotMatchRegularExpression('/\son(?:click|load|error|submit|change)=/i', $response->getContent());
    }

    public function test_active_pdf_content_is_rejected_before_storage(): void
    {
        Storage::fake('local');
        config()->set('security.uploads.scan_required', false);
        config()->set('security.uploads.pdf_requires_scanner', false);
        $file = UploadedFile::fake()->createWithContent(
            'malicioso.pdf',
            "%PDF-1.4\n1 0 obj <</OpenAction 2 0 R /JavaScript (alert(1))>>\n%%EOF"
        );

        try {
            app(SecureUploadService::class)->store($file, 'security-tests');
            $this->fail('El PDF activo debió ser rechazado.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('document', $exception->errors());
        }

        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_pdf_is_rejected_without_scanner_in_shared_hosting_mode(): void
    {
        Storage::fake('local');
        config()->set('security.uploads.scan_required', false);
        config()->set('security.uploads.pdf_requires_scanner', true);
        config()->set('security.uploads.clamav_host', null);
        $file = UploadedFile::fake()->createWithContent(
            'comprobante.pdf',
            "%PDF-1.4\n1 0 obj <</Type /Catalog>>\n%%EOF"
        );

        $this->expectException(ValidationException::class);
        app(SecureUploadService::class)->store($file, 'security-tests');
    }

    public function test_pdf_token_detection_does_not_reject_longer_innocent_names(): void
    {
        Storage::fake('local');
        config()->set('security.uploads.scan_required', false);
        config()->set('security.uploads.pdf_requires_scanner', false);
        $file = UploadedFile::fake()->createWithContent(
            'comprobante.pdf',
            "%PDF-1.4\n1 0 obj <</JSONMetadata (safe)>>\n%%EOF"
        );

        $stored = app(SecureUploadService::class)->store($file, 'security-tests');

        $this->assertSame('application/pdf', $stored['mime']);
        $this->assertSame('sanitized_local', $stored['scan_status']);
    }

    public function test_administrator_cannot_reset_or_disable_an_owner_account(): void
    {
        config()->set('security.mfa.required', false);
        [, $company, $station] = $this->tenantOwner();
        $administrator = User::factory()->create([
            'company_id' => $company->id,
            'station_id' => $station->id,
            'role' => 'admin',
        ]);
        $owner = User::factory()->create([
            'company_id' => $company->id,
            'station_id' => $station->id,
            'role' => 'owner',
        ]);

        $this->actingAs($administrator)->post(route('users.reset-password', $owner))->assertForbidden();
        $this->actingAs($administrator)->patch(route('users.toggle', $owner))->assertForbidden();
        $this->assertTrue($owner->fresh()->active);
    }

    private function tenantOwner(): array
    {
        $company = Company::create(['legal_name' => 'Empresa MFA']);
        $station = Station::create(['company_id' => $company->id, 'code' => 'MFA', 'name' => 'Estación MFA']);
        $user = User::factory()->create([
            'company_id' => $company->id,
            'station_id' => $station->id,
            'role' => 'owner',
            'must_change_password' => false,
        ]);

        return [$user, $company, $station];
    }
}
