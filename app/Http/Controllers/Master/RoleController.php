<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\SystemModule;
use App\Services\AuditService;
use App\Services\UserProvisioningService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RoleController extends Controller
{
    public function index()
    {
        return view('master.roles.index', [
            'roles' => Role::with('permissions')->withCount('users')->orderByDesc('active')->orderBy('name')->get(),
            'modules' => SystemModule::with('permissions')->where('active', true)->orderBy('sort_order')->get(),
        ]);
    }

    public function store(Request $request, AuditService $audit)
    {
        $data = $this->validated($request);
        $baseSlug = Str::slug($data['name']);
        $slug = $baseSlug ?: 'rol';
        $suffix = 2;

        while (Role::where('slug', $slug)->exists()) {
            $slug = $baseSlug.'-'.$suffix++;
        }

        $role = DB::transaction(function () use ($data, $slug): Role {
            $role = Role::create([
                'name' => $data['name'],
                'slug' => $slug,
                'description' => $data['description'] ?? null,
                'is_system' => false,
                'active' => true,
            ]);
            $role->permissions()->sync($data['permissions'] ?? []);

            return $role;
        });

        $audit->record($request, 'created', 'roles', $role, ['permission_count' => count($data['permissions'] ?? [])]);

        return back()->with('status', "Rol {$role->name} creado correctamente.");
    }

    public function update(Request $request, Role $role, AuditService $audit)
    {
        $data = $this->validated($request);
        DB::transaction(function () use ($role, $data): void {
            $role->update(['name' => $data['name'], 'description' => $data['description'] ?? null]);
            $role->permissions()->sync($data['permissions'] ?? []);
        });
        $audit->record($request, 'updated', 'roles', $role, ['permission_count' => count($data['permissions'] ?? [])]);
        return back()->with('status', "Rol {$role->name} actualizado.");
    }

    public function toggle(Request $request, Role $role, UserProvisioningService $provisioning, AuditService $audit)
    {
        $role->update(['active' => ! $role->active]);

        if (! $role->active) {
            $role->users()->each(fn ($user) => $provisioning->invalidateSessions($user));
        }

        $audit->record($request, $role->active ? 'activated' : 'deactivated', 'roles', $role, [
            'affected_users' => $role->users()->count(),
        ]);

        return back()->with('status', $role->active ? "Rol {$role->name} activado." : "Rol {$role->name} desactivado.");
    }

    public function destroy(Request $request, Role $role, AuditService $audit)
    {
        if ($role->is_system) {
            throw ValidationException::withMessages([
                'role' => 'Los roles base del sistema no se eliminan; puede desactivarlos.',
            ]);
        }

        if ($role->users()->exists()) {
            throw ValidationException::withMessages([
                'role' => 'No puede eliminar un rol asignado a usuarios. Reasigne los usuarios o desactive el rol.',
            ]);
        }

        $roleName = $role->name;
        $audit->record($request, 'deleted', 'roles', $role, ['name' => $roleName, 'slug' => $role->slug]);
        $role->delete();

        return back()->with('status', "Rol {$roleName} eliminado.");
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:1000'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['integer', 'exists:permissions,id'],
        ]);
    }
}
