<?php

namespace App\Services;

use App\Models\CommercialPlan;
use App\Models\CompanyModuleOverride;
use App\Models\License;
use App\Models\SystemModule;
use App\Models\User;

class EffectiveAccessService
{
    public function __construct(private readonly LicenseService $licenses) {}

    public function allowsModule(User $user, string $moduleKey): bool
    {
        if ($user->is_master) {
            return true;
        }

        $definition = config("access.modules.$moduleKey");
        if (! is_array($definition)) {
            return false;
        }
        if (($definition['kind'] ?? 'commercial') === 'technical' || ($definition['required'] ?? false)) {
            return true;
        }

        $license = $this->licenseFor($user);
        if (! $license || ! $user->company_id) {
            return false;
        }
        if ($this->overrideEffect((int) $user->company_id, $moduleKey) === 'deny') {
            return false;
        }
        if ($this->overrideEffect((int) $user->company_id, $moduleKey) === 'grant') {
            return $this->dependenciesMet($user, $moduleKey);
        }

        $enabled = $this->planIncludesModule($license, $moduleKey);

        return $enabled && $this->dependenciesMet($user, $moduleKey);
    }

    public function allowsPermission(User $user, string $permission): bool
    {
        if ($user->is_master) {
            return true;
        }
        $moduleKey = strstr($permission, '.', true) ?: $permission;
        if (! $this->allowsModule($user, $moduleKey)) {
            return false;
        }
        $definition = config("access.modules.$moduleKey");
        if (($definition['kind'] ?? '') === 'technical' || ($definition['required'] ?? false)) {
            return true;
        }
        if ($this->overrideEffect((int) $user->company_id, $moduleKey) === 'grant') {
            return true;
        }

        $license = $this->licenseFor($user);
        $plan = $license?->commercialPlan;
        if (! $plan || ! $plan->modules_configured || ! $plan->permissions()->exists()) {
            return true;
        }

        return $plan->permissions()->where('key', $permission)->exists();
    }

    public function enabledModuleKeys(User $user): array
    {
        return collect(array_keys(config('access.modules', [])))
            ->filter(fn (string $key) => $this->allowsModule($user, $key))
            ->values()
            ->all();
    }

    private function licenseFor(User $user): ?License
    {
        if (! $user->company_id) {
            return null;
        }

        return $this->licenses->activeLicenseForCompany((int) $user->company_id);
    }

    private function planIncludesModule(License $license, string $moduleKey): bool
    {
        $plan = $license->commercialPlan;
        if (! $plan || ! $plan->modules_configured) {
            return in_array($moduleKey, config('access.baseline_modules', []), true);
        }

        return $plan->modules()->where('system_modules.key', $moduleKey)->exists();
    }

    private function overrideEffect(int $companyId, string $moduleKey): ?string
    {
        $module = SystemModule::query()->where('key', $moduleKey)->first();
        if (! $module) {
            return null;
        }
        $override = CompanyModuleOverride::query()
            ->where('company_id', $companyId)
            ->where('system_module_id', $module->id)
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>=', now()))
            ->first();

        return $override?->effect;
    }

    private function dependenciesMet(User $user, string $moduleKey): bool
    {
        foreach (config("access.modules.$moduleKey.dependencies", []) as $dependency) {
            $definition = config("access.modules.$dependency");
            if (! is_array($definition)) {
                return false;
            }
            if (($definition['kind'] ?? '') === 'technical' || ($definition['required'] ?? false)) {
                continue;
            }
            $license = $this->licenseFor($user);
            if (! $license) {
                return false;
            }
            if ($this->overrideEffect((int) $user->company_id, $dependency) === 'deny') {
                return false;
            }
            $enabled = $this->overrideEffect((int) $user->company_id, $dependency) === 'grant'
                || $this->planIncludesModule($license, $dependency);
            if (! $enabled) {
                return false;
            }
        }

        return true;
    }

    public function syncPlanModules(CommercialPlan $plan, array $moduleIds, array $permissionIds): void
    {
        $requiredIds = SystemModule::query()->where('is_required', true)->pluck('id')->all();
        $modules = SystemModule::query()->whereIn('id', array_unique([...$moduleIds, ...$requiredIds]))->get();
        $keys = $modules->pluck('key')->all();
        foreach ($modules as $module) {
            foreach (config("access.modules.{$module->key}.dependencies", []) as $dependency) {
                if (! in_array($dependency, $keys, true) && ! (config("access.modules.$dependency.required") ?? false)) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'module_ids' => "El módulo {$module->name} requiere {$dependency}.",
                    ]);
                }
            }
        }
        $plan->modules()->sync($modules->pluck('id')->all());
        $allowedPermissionIds = \App\Models\Permission::query()
            ->whereIn('system_module_id', $modules->pluck('id'))
            ->whereIn('id', $permissionIds)
            ->pluck('id')
            ->all();
        if ($allowedPermissionIds === [] && $modules->isNotEmpty()) {
            $allowedPermissionIds = \App\Models\Permission::query()
                ->whereIn('system_module_id', $modules->pluck('id'))
                ->pluck('id')
                ->all();
        }
        $plan->permissions()->sync($allowedPermissionIds);
        $plan->update(['modules_configured' => true]);
    }
}
