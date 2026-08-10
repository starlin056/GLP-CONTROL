<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\Station;
use App\Models\User;
use App\Services\AuditService;
use App\Services\LicenseService;
use App\Services\UserProvisioningService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CompanyUserController extends Controller
{
    public function index(Request $request, LicenseService $licenses)
    {
        $company = $request->user()->company;
        $license = $licenses->activeLicenseForCompany($company->id);
        $users = User::with(['roleRelation', 'station', 'licenseAssignments.license'])
            ->where('company_id', $company->id)->where('is_master', false)->orderBy('name')->paginate(15);
        return view('users.index', [
            'users' => $users, 'roles' => Role::where('active', true)->orderBy('name')->get(),
            'stations' => $company->stations()->where('active', true)->orderBy('name')->get(),
            'license' => $license, 'occupied' => $license ? $licenses->occupiedSeats($license) : 0,
        ]);
    }

    public function store(Request $request, UserProvisioningService $provisioning, AuditService $audit)
    {
        $data = $this->validated($request);
        $company = $request->user()->company;
        $station = Station::where('company_id', $company->id)->whereKey($data['station_id'])->firstOrFail();
        $role = Role::whereKey($data['role_id'])->where('active', true)->firstOrFail();
        $this->assertRoleAssignable($request->user(), $role);
        [$user, $temporaryPassword] = $provisioning->create($data, $company, $station, $role, $request->user());
        $audit->record($request, 'created', 'users', $user, ['role' => $role->slug]);
        return view('users.credential', compact('user', 'temporaryPassword'));
    }

    public function update(Request $request, User $user, AuditService $audit)
    {
        $this->assertCompany($request, $user);
        $data = $this->validated($request, $user);
        $station = Station::where('company_id', $request->user()->company_id)->whereKey($data['station_id'])->firstOrFail();
        $role = Role::whereKey($data['role_id'])->where('active', true)->firstOrFail();
        abort_if($user->is($request->user()) && (int) $user->role_id !== (int) $role->id, 422, 'No puede cambiar su propio rol.');
        $this->assertRoleAssignable($request->user(), $role);
        $user->update(['name' => $data['name'], 'email' => strtolower($data['email']), 'station_id' => $station->id, 'role_id' => $role->id, 'role' => $role->slug]);
        $audit->record($request, 'updated', 'users', $user, ['role' => $role->slug]);
        return back()->with('status', 'Usuario actualizado correctamente.');
    }

    public function toggle(Request $request, User $user, UserProvisioningService $provisioning, AuditService $audit)
    {
        $this->assertCompany($request, $user);
        abort_if($user->is($request->user()), 422, 'No puede desactivar su propia cuenta.');
        $this->assertTargetManageable($request->user(), $user);
        if ($user->active) {
            if (in_array($user->roleRelation?->slug ?? $user->role, ['owner', 'admin'], true)) {
                $remaining = User::where('company_id', $user->company_id)->where('active', true)->where('id', '!=', $user->id)
                    ->whereHas('roleRelation', fn ($query) => $query->whereIn('slug', ['owner', 'admin']))->count();
                abort_if($remaining === 0, 422, 'La empresa debe conservar al menos un administrador activo.');
            }
            $provisioning->deactivate($user);
        } else {
            $provisioning->activate($user, $request->user());
        }
        $audit->record($request, $user->active ? 'activated' : 'deactivated', 'users', $user);
        return back()->with('status', $user->active ? 'Usuario activado.' : 'Usuario desactivado.');
    }

    public function resetPassword(Request $request, User $user, UserProvisioningService $provisioning, AuditService $audit)
    {
        $this->assertCompany($request, $user);
        abort_if($user->is($request->user()), 422, 'Use el cambio de contraseña de su propio perfil.');
        $this->assertTargetManageable($request->user(), $user);
        $temporaryPassword = $provisioning->resetTemporaryPassword($user);
        $audit->record($request, 'password_reset_by_admin', 'users', $user);
        return view('users.credential', compact('user', 'temporaryPassword'));
    }

    private function validated(Request $request, ?User $user = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user?->id)],
            'station_id' => ['required', 'integer'], 'role_id' => ['required', 'integer'],
        ]);
    }

    private function assertCompany(Request $request, User $user): void
    {
        abort_unless(! $user->is_master && $user->company_id === $request->user()->company_id, 404);
    }

    private function assertRoleAssignable(User $actor, Role $role): void
    {
        abort_unless($actor->can('users.assign_role'), 403);

        if ($role->slug === 'owner' && $actor->roleSlug() !== 'owner') {
            abort(403, 'Solo un propietario puede asignar el rol Propietario.');
        }
        if ($role->slug === 'admin' && ! in_array($actor->roleSlug(), ['owner', 'admin'], true)) {
            abort(403, 'No puede asignar un rol superior al propio.');
        }

        foreach ($role->permissions()->pluck('key') as $permission) {
            abort_unless($actor->hasPermission($permission), 403, 'El rol contiene permisos que usted no puede delegar.');
        }
    }

    private function assertTargetManageable(User $actor, User $target): void
    {
        $targetRole = $target->roleRelation ?: Role::where('slug', $target->role)->first();
        $targetSlug = $targetRole?->slug ?? $target->roleSlug();

        if ($targetSlug === 'owner' && $actor->roleSlug() !== 'owner') {
            abort(403, 'Solo un propietario puede administrar otra cuenta Propietario.');
        }
        if ($targetSlug === 'admin' && ! in_array($actor->roleSlug(), ['owner', 'admin'], true)) {
            abort(403, 'No puede administrar una cuenta de rango superior.');
        }

        foreach ($targetRole?->permissions()->pluck('key') ?? [] as $permission) {
            abort_unless($actor->hasPermission($permission), 403, 'No puede administrar una cuenta con permisos superiores a los propios.');
        }
    }
}
