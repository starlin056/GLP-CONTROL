<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\License;
use App\Models\LicenseAssignment;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Station;
use App\Models\User;
use App\Services\LicenseService;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AccessControlWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_open_audit_with_nested_metadata(): void
    {
        config()->set('security.mfa.required', false);
        $company = Company::create(['legal_name' => 'Empresa de auditoría']);
        $station = Station::create(['company_id' => $company->id, 'code' => 'AUD', 'name' => 'Estación de auditoría']);
        $admin = User::factory()->create([
            'company_id' => $company->id,
            'station_id' => $station->id,
            'role' => 'admin',
        ]);
        AuditLog::create([
            'company_id' => $company->id,
            'station_id' => $station->id,
            'user_id' => $admin->id,
            'action' => 'updated',
            'module' => 'company',
            'metadata' => ['before' => ['name' => 'Anterior'], 'after' => ['name' => 'Actual']],
            'created_at' => now(),
        ]);

        $this->actingAs($admin)->get(route('audit.index'))
            ->assertOk()
            ->assertSee('before')
            ->assertSee('Anterior');
    }

    public function test_tenant_user_can_load_only_own_company_logo_without_company_admin_permission(): void
    {
        Storage::fake('local');
        config()->set('security.mfa.required', false);
        Storage::disk('local')->put('company/own-logo.jpg', 'own-company-logo');
        Storage::disk('local')->put('company/other-logo.jpg', 'other-company-logo');
        $company = Company::create(['legal_name' => 'Empresa del cajero', 'logo_path' => 'company/own-logo.jpg']);
        Company::create(['legal_name' => 'Empresa ajena', 'logo_path' => 'company/other-logo.jpg']);
        $station = Station::create(['company_id' => $company->id, 'code' => 'LOGO', 'name' => 'Estación']);
        $cashier = User::factory()->create(['company_id' => $company->id, 'station_id' => $station->id, 'role' => 'cashier']);

        $response = $this->actingAs($cashier)->get(route('company.logo'));
        $response->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertSame(
            Storage::disk('local')->path('company/own-logo.jpg'),
            $response->baseResponse->getFile()->getPathname(),
        );
    }

    public function test_factory_user_receives_a_valid_test_license(): void
    {
        $company = Company::create(['legal_name' => 'Empresa de prueba']);
        $station = Station::create(['company_id' => $company->id, 'code' => 'EST', 'name' => 'Estación']);
        $user = User::factory()->create(['company_id' => $company->id, 'station_id' => $station->id, 'role' => 'owner']);

        $this->assertDatabaseHas('license_user', ['user_id' => $user->id, 'status' => 'active']);
        $this->assertTrue((bool) $user->company->active);
        $this->assertNotNull(app(LicenseService::class)->validAssignment($user));
        $this->assertTrue(app(LicenseService::class)->userHasAccess($user));
    }

    public function test_master_area_is_exclusive_and_permissions_protect_direct_urls(): void
    {
        $this->seed(AccessControlSeeder::class);
        $master = User::factory()->create(['is_master' => true, 'active' => true, 'must_change_password' => false]);
        $company = Company::create(['legal_name' => 'Empresa protegida']);
        $station = Station::create(['company_id' => $company->id, 'code' => 'EST', 'name' => 'Estación']);
        $cashierRole = Role::where('slug', 'cashier')->firstOrFail();
        $cashier = User::factory()->create(['company_id' => $company->id, 'station_id' => $station->id, 'role' => 'cashier', 'role_id' => $cashierRole->id]);

        $this->actingAs($master)->get(route('master.dashboard'))->assertOk();
        $this->actingAs($cashier)->get(route('master.dashboard'))
            ->assertForbidden()
            ->assertSee('Acceso exclusivo para Master');
        $this->actingAs($cashier)->get(route('users.index'))->assertForbidden();
    }

    public function test_unknown_pages_use_the_custom_error_design(): void
    {
        $this->get('/pagina-que-no-existe')
            ->assertNotFound()
            ->assertSee('Página no encontrada')
            ->assertSee('Protección del sistema');
    }

    public function test_public_presentation_displays_services_and_dominican_peso_plans(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Controle cada galón')
            ->assertSee('Planes en pesos dominicanos')
            ->assertSee('RD$')
            ->assertSee('7,900');
    }

    public function test_master_uses_the_dedicated_login_option(): void
    {
        $master = User::factory()->create([
            'is_master' => true,
            'active' => true,
            'must_change_password' => false,
        ]);

        $this->get(route('master.login'))
            ->assertOk()
            ->assertSee('Acceso Master')
            ->assertSee('name="access_type" value="master"', false);

        $this->post(route('login.store'), [
            'email' => $master->email,
            'password' => 'password',
            'access_type' => 'tenant',
        ])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->post(route('login.store'), [
            'email' => $master->email,
            'password' => 'password',
            'access_type' => 'master',
        ])->assertRedirect(route('master.dashboard'));
        $this->assertAuthenticatedAs($master);
    }

    public function test_master_can_open_every_global_administration_screen(): void
    {
        $this->seed(AccessControlSeeder::class);
        $master = User::factory()->create([
            'is_master' => true,
            'active' => true,
            'must_change_password' => false,
        ]);

        foreach ([
            'master.dashboard',
            'master.companies.index',
            'master.licenses.index',
            'master.users.index',
            'master.roles.index',
            'master.audit.index',
        ] as $route) {
            $this->actingAs($master)->get(route($route))->assertOk();
        }
    }

    public function test_expired_license_blocks_an_existing_session(): void
    {
        $company = Company::create(['legal_name' => 'Empresa vencida']);
        $station = Station::create(['company_id' => $company->id, 'code' => 'EST', 'name' => 'Estación']);
        $user = User::factory()->create(['company_id' => $company->id, 'station_id' => $station->id, 'role' => 'owner']);
        License::where('company_id', $company->id)->update(['ends_at' => now()->subMinute(), 'status' => 'expired']);
        LicenseAssignment::where('user_id', $user->id)->update(['expires_at' => now()->subMinute()]);

        $this->actingAs($user)->get(route('users.index'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_temporary_password_forces_change_before_entering_the_system(): void
    {
        $this->seed(AccessControlSeeder::class);
        $company = Company::create(['legal_name' => 'Empresa con clave temporal']);
        $station = Station::create(['company_id' => $company->id, 'code' => 'EST', 'name' => 'Estación']);
        $ownerRole = Role::where('slug', 'owner')->firstOrFail();
        $user = User::factory()->create([
            'company_id' => $company->id,
            'station_id' => $station->id,
            'role' => 'owner',
            'role_id' => $ownerRole->id,
            'must_change_password' => true,
        ]);

        $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('password.force.edit'));
        $this->actingAs($user)->put(route('password.force.update'), [
            'current_password' => 'password',
            'password' => 'NuevaClave2026!',
            'password_confirmation' => 'NuevaClave2026!',
        ])->assertRedirect(route('dashboard'));

        $this->assertFalse($user->fresh()->must_change_password);
        $this->assertTrue(Hash::check('NuevaClave2026!', $user->fresh()->password));
    }

    public function test_user_can_reset_a_forgotten_password_with_a_valid_token(): void
    {
        $user = User::factory()->create(['must_change_password' => true]);
        $token = Password::createToken($user);

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'ClaveRecuperada2026!',
            'password_confirmation' => 'ClaveRecuperada2026!',
        ])->assertRedirect(route('login'));

        $this->assertFalse($user->fresh()->must_change_password);
        $this->assertTrue(Hash::check('ClaveRecuperada2026!', $user->fresh()->password));
    }

    public function test_new_password_rejects_values_without_a_symbol(): void
    {
        $user = User::factory()->create();
        $token = Password::createToken($user);

        $this->from(route('password.reset', ['token' => $token, 'email' => $user->email]))
            ->post(route('password.update'), [
                'token' => $token,
                'email' => $user->email,
                'password' => 'ClaveSinSimbolo2026',
                'password_confirmation' => 'ClaveSinSimbolo2026',
            ])->assertSessionHasErrors('password');
    }

    public function test_master_can_create_deactivate_and_delete_an_unused_custom_role(): void
    {
        $this->seed(AccessControlSeeder::class);
        $master = User::factory()->create(['is_master' => true, 'active' => true, 'must_change_password' => false]);
        $permission = Permission::where('key', 'dashboard.view')->firstOrFail();

        $this->actingAs($master)->post(route('master.roles.store'), [
            'name' => 'Coordinador de prueba',
            'description' => 'Rol personalizado para validación.',
            'permissions' => [$permission->id],
        ])->assertSessionHasNoErrors();

        $role = Role::where('name', 'Coordinador de prueba')->firstOrFail();
        $this->assertFalse($role->is_system);
        $this->assertTrue($role->permissions()->whereKey($permission->id)->exists());

        $this->actingAs($master)->patch(route('master.roles.toggle', $role))->assertSessionHasNoErrors();
        $this->assertFalse($role->fresh()->active);

        $this->actingAs($master)->delete(route('master.roles.destroy', $role))->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('roles', ['id' => $role->id]);
    }
}
