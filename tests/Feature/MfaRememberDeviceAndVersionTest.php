<?php

namespace Tests\Feature;

use App\Models\CommercialPlan;
use App\Models\Company;
use App\Models\License;
use App\Models\LicenseAssignment;
use App\Models\Station;
use App\Models\User;
use App\Models\UserTrustedDevice;
use App\Services\Security\MfaDeviceService;
use App\Services\UserProvisioningService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class MfaRememberDeviceAndVersionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private string $secret;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'security.mfa.required' => true,
            'security.mfa.device_remember_enabled' => true,
        ]);

        $company = Company::create(['legal_name' => 'GLP Soluciones, SRL']);
        $station = Station::create(['company_id' => $company->id, 'code' => 'SOL-01', 'name' => 'Estación Central']);

        $google2fa = new Google2FA();
        $this->secret = $google2fa->generateSecretKey();

        $this->admin = User::factory()->create([
            'email' => 'admin@glpsoluciones.do',
            'password' => Hash::make('ClaveSegura-2026!'),
            'company_id' => $company->id,
            'station_id' => $station->id,
            'role' => 'admin',
            'active' => true,
            'must_change_password' => false,
            'two_factor_secret' => $this->secret,
            'two_factor_confirmed_at' => now()->subDay(),
        ]);

        $plan = CommercialPlan::where('code', 'esencial')->first() ?? CommercialPlan::first();

        License::where('company_id', $company->id)->update([
            'commercial_plan_id' => $plan->id,
            'status' => 'active',
            'starts_at' => now()->subDays(5),
            'ends_at' => now()->addDays(25),
        ]);

        LicenseAssignment::where('user_id', $this->admin->id)->update([
            'expires_at' => now()->addDays(25),
        ]);
    }

    public function test_user_requiring_mfa_is_redirected_to_challenge_when_device_not_remembered(): void
    {
        // Usuario logueado pero sin sesión MFA ni cookie de dispositivo
        $response = $this->actingAs($this->admin)->get(route('dashboard'));

        $response->assertRedirect(route('auth.mfa.challenge'));
    }

    public function test_challenge_screen_shows_remember_device_checkbox_and_version(): void
    {
        $response = $this->actingAs($this->admin)->get(route('auth.mfa.challenge'));

        $response->assertOk();
        $response->assertSee('Recordar este dispositivo');
        $response->assertSee('remember_device');
        $response->assertSee('v'.config('app.version'));
    }

    public function test_verifying_mfa_with_remember_device_creates_record_and_cookie(): void
    {
        $google2fa = new Google2FA();
        $validCode = $google2fa->getCurrentOtp($this->secret);

        $response = $this->actingAs($this->admin)->post(route('auth.mfa.verify'), [
            'code' => $validCode,
            'remember_device' => '1',
        ]);

        $response->assertRedirect(route('dashboard'));
        $response->assertCookie(MfaDeviceService::COOKIE_NAME);

        $this->assertDatabaseHas('user_trusted_devices', [
            'user_id' => $this->admin->id,
        ]);

        $trusted = UserTrustedDevice::where('user_id', $this->admin->id)->first();
        $this->assertNotNull($trusted);
        $this->assertTrue($trusted->expires_at->isFuture());
    }

    public function test_subsequent_login_from_remembered_device_skips_mfa_challenge(): void
    {
        // 1. Simular un dispositivo ya registrado previamente
        $plainToken = 'test-token-device-remember-1234567890abcdef1234567890abcdef1234567890';
        UserTrustedDevice::create([
            'user_id' => $this->admin->id,
            'device_token_hash' => hash('sha256', $plainToken),
            'device_name' => 'Chrome Windows Test',
            'ip_address' => '127.0.0.1',
            'last_used_at' => now()->subDay(),
            'expires_at' => now()->addDays(29),
        ]);

        // 2. Nuevo inicio de sesión con usuario y contraseña (simulando nuevo día)
        $loginResponse = $this->withCookie(MfaDeviceService::COOKIE_NAME, $plainToken)
            ->post(route('login.store'), [
                'email' => 'admin@glpsoluciones.do',
                'password' => 'ClaveSegura-2026!',
                'access_type' => 'tenant',
            ]);

        $loginResponse->assertRedirect(route('dashboard'));

        // 3. Al solicitar el Dashboard desde este dispositivo recordado, pasa directo sin desafío 2FA
        $dashboardResponse = $this->withCookie(MfaDeviceService::COOKIE_NAME, $plainToken)
            ->get(route('dashboard'));

        $dashboardResponse->assertOk();
        $dashboardResponse->assertSee('Panel principal');
    }

    public function test_expired_trusted_device_forces_mfa_challenge(): void
    {
        $plainToken = 'expired-token-1234567890';
        UserTrustedDevice::create([
            'user_id' => $this->admin->id,
            'device_token_hash' => hash('sha256', $plainToken),
            'device_name' => 'Expired Device',
            'ip_address' => '127.0.0.1',
            'last_used_at' => now()->subMonths(2),
            'expires_at' => now()->subDay(), // Vencido
        ]);

        // Con cookie pero token vencido en BD
        $response = $this->actingAs($this->admin)
            ->withCookie(MfaDeviceService::COOKIE_NAME, $plainToken)
            ->get(route('dashboard'));

        $response->assertRedirect(route('auth.mfa.challenge'));
    }

    public function test_invalidating_sessions_revokes_trusted_devices(): void
    {
        UserTrustedDevice::create([
            'user_id' => $this->admin->id,
            'device_token_hash' => hash('sha256', 'some-device-token'),
            'device_name' => 'Device To Revoke',
            'ip_address' => '127.0.0.1',
            'last_used_at' => now(),
            'expires_at' => now()->addDays(30),
        ]);

        $this->assertSame(1, $this->admin->trustedDevices()->count());

        $provisioning = app(UserProvisioningService::class);
        $provisioning->invalidateSessions($this->admin);

        $this->assertSame(0, $this->admin->trustedDevices()->count());
    }

    public function test_system_version_is_visible_in_views(): void
    {
        $version = config('app.version');
        $this->assertNotEmpty($version);

        // Pantalla de login
        $loginResponse = $this->get(route('login'));
        $loginResponse->assertOk();
        $loginResponse->assertSee('v'.$version);

        // Sidebar autenticado (marcando MFA verificado en sesión)
        $dashboardResponse = $this->actingAs($this->admin)
            ->withSession([
                'auth.mfa_user_id' => $this->admin->id,
                'auth.mfa_verified_at' => now()->timestamp,
            ])
            ->get(route('dashboard'));

        $dashboardResponse->assertOk();
        $dashboardResponse->assertSee('v'.$version);
    }
}
