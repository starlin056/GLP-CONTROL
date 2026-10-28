<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\License;
use App\Models\LicenseAssignment;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SystemModule;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class AccessControlSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            foreach (config('access.modules') as $key => $definition) {
                $module = SystemModule::updateOrCreate(['key' => $key], [
                    'name' => $definition['name'], 'group_name' => $definition['group'],
                    'route_name' => $definition['route'], 'icon' => $definition['icon'],
                    'sort_order' => $definition['sort'], 'active' => true,
                    'kind' => $definition['kind'] ?? 'commercial',
                    'is_required' => (bool) ($definition['required'] ?? false),
                ]);

                foreach (config("access.permissions.$key", []) as $action => $name) {
                    Permission::updateOrCreate(['key' => "$key.$action"], [
                        'system_module_id' => $module->id, 'name' => $name,
                    ]);
                }
            }

            $allPermissionIds = Permission::pluck('id')->all();
            foreach (config('access.roles') as $slug => $definition) {
                $role = Role::updateOrCreate(['slug' => $slug], [
                    'name' => $definition['name'], 'description' => $definition['description'],
                    'is_system' => true, 'active' => true,
                ]);
                $ids = ($definition['all'] ?? false)
                    ? $allPermissionIds
                    : Permission::whereIn('key', $definition['permissions'] ?? [])->pluck('id')->all();
                $role->permissions()->sync($ids);
            }

            foreach (config('access.modules') as $key => $definition) {
                $module = SystemModule::where('key', $key)->first();
                if (! $module) {
                    continue;
                }
                \Illuminate\Support\Facades\DB::table('system_module_dependencies')->where('system_module_id', $module->id)->delete();
                foreach ($definition['dependencies'] ?? [] as $dependencyKey) {
                    $dependency = SystemModule::where('key', $dependencyKey)->first();
                    if ($dependency) {
                        \Illuminate\Support\Facades\DB::table('system_module_dependencies')->insert([
                            'system_module_id' => $module->id,
                            'depends_on_system_module_id' => $dependency->id,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                }
            }

            User::whereNull('role_id')->where('is_master', false)->each(function (User $user): void {
                $role = Role::where('slug', $user->role)->first();
                if ($role) $user->update(['role_id' => $role->id]);
            });

            Company::query()->each(function (Company $company): void {
                $users = User::where('company_id', $company->id)->where('active', true)->where('is_master', false)->get();
                $license = License::where('company_id', $company->id)->where('status', 'active')->first();
                if (! $license) {
                    $license = License::create([
                        'company_id' => $company->id, 'name' => 'Licencia inicial migrada',
                        'starts_at' => now()->startOfDay(), 'ends_at' => now()->addYear()->endOfDay(),
                        'max_users' => max(5, $users->count()), 'status' => 'active',
                        'notes' => 'Creada automáticamente durante la migración inicial de licencias.',
                    ]);
                }
                foreach ($users as $user) {
                    LicenseAssignment::firstOrCreate(['license_id' => $license->id, 'user_id' => $user->id], [
                        'status' => 'active', 'activated_at' => now(), 'expires_at' => $license->ends_at,
                    ]);
                }
            });
        });
    }
}
