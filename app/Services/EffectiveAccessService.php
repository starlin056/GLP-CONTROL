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
        $override = $this->overrideEffect((int) $user->company_id, $moduleKey);
        if ($override === 'deny') {
            return false;
        }
        if ($override === 'grant') {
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
        if (! $plan || ! $plan->modules_configured) {
            return true;
        }

        $planPermissions = $this->planPermissionKeys($plan);
        if ($planPermissions === []) {
            return true;
        }

        return in_array($permission, $planPermissions, true);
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

        $companyId = (int) $user->company_id;

        return $this->rememberInHttpRequest("effective_access.license.$companyId", function () use ($companyId) {
            $license = $this->licenses->activeLicenseForCompany($companyId);
            $license?->loadMissing('commercialPlan');

            return $license;
        });
    }

    private function planIncludesModule(License $license, string $moduleKey): bool
    {
        $plan = $license->commercialPlan;
        if (! $plan || ! $plan->modules_configured) {
            return in_array($moduleKey, config('access.baseline_modules', []), true);
        }

        $moduleKeys = $this->rememberInHttpRequest("effective_access.plan_modules.{$plan->id}", fn () => $plan->modules()
            ->pluck('system_modules.key')
            ->all());

        return in_array($moduleKey, $moduleKeys, true);
    }

    /** @return list<string> */
    private function planPermissionKeys(CommercialPlan $plan): array
    {
        return $this->rememberInHttpRequest("effective_access.plan_permissions.{$plan->id}", fn () => $plan->permissions()
            ->pluck('permissions.key')
            ->all());
    }

    private function overrideEffect(int $companyId, string $moduleKey): ?string
    {
        $overrides = $this->rememberInHttpRequest("effective_access.overrides.$companyId", function () use ($companyId) {
            return CompanyModuleOverride::query()
                ->join('system_modules', 'system_modules.id', '=', 'company_module_overrides.system_module_id')
                ->where('company_module_overrides.company_id', $companyId)
                ->where(fn ($query) => $query->whereNull('company_module_overrides.expires_at')->orWhere('company_module_overrides.expires_at', '>=', now()))
                ->pluck('company_module_overrides.effect', 'system_modules.key')
                ->all();
        });

        return $overrides[$moduleKey] ?? null;
    }

    private function rememberInHttpRequest(string $key, callable $resolver): mixed
    {
        if (! app()->bound('request')) {
            return $resolver();
        }
        $request = request();
        if (! $request->route()) {
            return $resolver();
        }
        $bag = $request->attributes->get('_effective_access_cache', []);
        if (array_key_exists($key, $bag)) {
            return $bag[$key];
        }
        $bag[$key] = $resolver();
        $request->attributes->set('_effective_access_cache', $bag);

        return $bag[$key];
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
            $override = $this->overrideEffect((int) $user->company_id, $dependency);
            if ($override === 'deny') {
                return false;
            }
            $enabled = $override === 'grant'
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
