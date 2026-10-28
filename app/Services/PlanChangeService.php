<?php

namespace App\Services;

use App\Models\CommercialPlan;
use App\Models\Company;
use App\Models\CompanySubscription;
use App\Models\EntitlementEvent;
use App\Models\License;
use App\Models\LicenseAssignment;
use App\Models\LicenseStation;
use App\Models\Station;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PlanChangeService
{
    public function __construct(
        private readonly LicenseService $licenses,
        private readonly UserProvisioningService $provisioning,
        private readonly AuditService $audit,
    ) {}

    public function preview(Company $company, CommercialPlan $plan, array $keepUserIds = [], array $keepStationIds = []): array
    {
        $license = $this->licenses->activeLicenseForCompany((int) $company->id);
        if (! $license) {
            throw ValidationException::withMessages(['commercial_plan_id' => 'La empresa no tiene una licencia activa para cambiar de plan.']);
        }

        $users = $this->occupiedUsers($license);
        $stations = $this->activeStations($company);
        $currentPlan = $license->commercialPlan;

        return [
            'company_id' => $company->id,
            'license_id' => $license->id,
            'from_plan' => $currentPlan?->only(['id', 'code', 'name', 'max_users', 'max_stations']),
            'to_plan' => $plan->only(['id', 'code', 'name', 'price', 'max_users', 'max_stations', 'max_fiscal_invoices', 'modules_configured', 'active']),
            'billing_policy' => 'manual_no_charge',
            'billing_effect' => 'El cambio no genera cobro, reembolso ni prorrateo.',
            'users' => $users->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'role' => $user->roleSlug(),
                'privileged' => $this->isPrivileged($user),
            ])->values()->all(),
            'stations' => $stations->map(fn (Station $station) => [
                'id' => $station->id,
                'name' => $station->name,
                'code' => $station->code,
            ])->values()->all(),
            'requires_user_selection' => $users->count() > (int) $plan->max_users,
            'requires_station_selection' => $stations->count() > (int) $plan->max_stations,
            'keep_user_ids' => array_map('intval', $keepUserIds),
            'keep_station_ids' => array_map('intval', $keepStationIds),
            'modules' => $plan->modules_configured
                ? $plan->modules()->orderBy('sort_order')->pluck('name', 'key')->all()
                : array_combine(config('access.baseline_modules', []), config('access.baseline_modules', [])),
        ];
    }

    public function apply(User $actor, Company $company, CommercialPlan $plan, string $reason, array $keepUserIds = [], array $keepStationIds = [], ?string $idempotencyKey = null): EntitlementEvent
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 8) {
            throw ValidationException::withMessages(['reason' => 'Indique el motivo del cambio de plan.']);
        }

        return DB::transaction(function () use ($actor, $company, $plan, $reason, $keepUserIds, $keepStationIds, $idempotencyKey): EntitlementEvent {
            if ($idempotencyKey) {
                $existing = EntitlementEvent::query()->where('idempotency_key', $idempotencyKey)->first();
                if ($existing) {
                    return $existing;
                }
            }

            $license = License::query()->where('company_id', $company->id)->where('status', 'active')
                ->where('starts_at', '<=', now())->where('ends_at', '>=', now())
                ->lockForUpdate()->orderByDesc('ends_at')->first();
            if (! $license) {
                throw ValidationException::withMessages(['commercial_plan_id' => 'La empresa no tiene una licencia activa.']);
            }

            $users = $this->occupiedUsers($license);
            $stations = $this->activeStations($company);
            $keepUsers = collect($keepUserIds)->map(fn ($id) => (int) $id)->unique()->values();
            $keepStations = collect($keepStationIds)->map(fn ($id) => (int) $id)->unique()->values();

            if ($users->count() > (int) $plan->max_users) {
                if ($keepUsers->count() !== (int) $plan->max_users || $keepUsers->diff($users->pluck('id'))->isNotEmpty()) {
                    throw ValidationException::withMessages(['keep_user_ids' => "Seleccione exactamente {$plan->max_users} usuarios que conservarán el acceso."]);
                }
                $privileged = $users->filter(fn (User $user) => $this->isPrivileged($user));
                if ($privileged->isNotEmpty() && $keepUsers->intersect($privileged->pluck('id'))->isEmpty()) {
                    throw ValidationException::withMessages(['keep_user_ids' => 'Debe conservar al menos un propietario o administrador.']);
                }
            }

            if ($stations->count() > (int) $plan->max_stations) {
                if ($keepStations->count() !== (int) $plan->max_stations || $keepStations->diff($stations->pluck('id'))->isNotEmpty()) {
                    throw ValidationException::withMessages(['keep_station_ids' => "Seleccione exactamente {$plan->max_stations} sucursales que conservarán el acceso."]);
                }
            }

            $before = $this->snapshot($license, $users, $stations);
            if ($users->count() > (int) $plan->max_users) {
                $revoke = $users->pluck('id')->diff($keepUsers);
                foreach ($revoke as $userId) {
                    LicenseAssignment::query()->where('license_id', $license->id)->where('user_id', $userId)->where('status', 'active')->update([
                        'status' => 'revoked', 'revoked_at' => now(), 'updated_at' => now(),
                    ]);
                    $revokedUser = $users->firstWhere('id', $userId);
                    if ($revokedUser) {
                        $this->provisioning->invalidateSessions($revokedUser);
                    }
                }
            }

            LicenseStation::query()->where('license_id', $license->id)->delete();
            if ($stations->count() > (int) $plan->max_stations) {
                foreach ($keepStations as $stationId) {
                    LicenseStation::create(['license_id' => $license->id, 'station_id' => $stationId, 'status' => 'active']);
                }
            }

            $license->update([
                'commercial_plan_id' => $plan->id,
                'max_users' => $plan->max_users,
                'max_stations' => $plan->max_stations,
                'max_fiscal_invoices' => $plan->max_fiscal_invoices,
                'hard_max_fiscal_invoices' => $plan->hard_max_fiscal_invoices,
                'extra_fiscal_invoice_price' => $plan->extra_fiscal_invoice_price,
                'allow_overage' => $plan->allow_overage,
            ]);

            CompanySubscription::updateOrCreate(['company_id' => $company->id], [
                'commercial_plan_id' => $plan->id,
                'license_id' => $license->id,
                'status' => 'active',
                'source' => 'master_manual',
                'billing_policy' => 'manual_no_charge',
                'starts_at' => now(),
                'ends_at' => $license->ends_at,
            ]);

            $after = $this->snapshot($license->fresh(), $this->occupiedUsers($license), $this->activeStations($company));
            $event = EntitlementEvent::create([
                'company_id' => $company->id,
                'actor_id' => $actor->id,
                'event_type' => 'plan_changed',
                'from_plan_id' => $before['commercial_plan_id'],
                'to_plan_id' => $plan->id,
                'reason' => $reason,
                'before' => $before,
                'after' => $after,
                'idempotency_key' => $idempotencyKey,
                'created_at' => now(),
            ]);

            $this->audit->record(request(), 'plan_changed', 'licensing', $company, [
                'target_company_id' => $company->id,
                'reason' => $reason,
                'before' => $before,
                'after' => $after,
                'billing_policy' => 'manual_no_charge',
            ]);

            return $event;
        });
    }

    private function occupiedUsers(License $license)
    {
        return User::query()
            ->whereIn('id', LicenseAssignment::query()
                ->where('license_id', $license->id)
                ->where('status', 'active')
                ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>=', now()))
                ->pluck('user_id'))
            ->where('is_master', false)
            ->with('roleRelation')
            ->orderBy('id')
            ->get();
    }

    private function activeStations(Company $company)
    {
        return Station::query()->where('company_id', $company->id)->where('active', true)->orderBy('id')->get();
    }

    private function isPrivileged(User $user): bool
    {
        return in_array($user->roleSlug(), ['owner', 'admin'], true);
    }

    private function snapshot(License $license, $users, $stations): array
    {
        return [
            'commercial_plan_id' => $license->commercial_plan_id,
            'max_users' => (int) $license->max_users,
            'max_stations' => (int) $license->max_stations,
            'max_fiscal_invoices' => $license->max_fiscal_invoices,
            'user_ids' => $users->pluck('id')->all(),
            'station_ids' => $stations->pluck('id')->all(),
            'ends_at' => $license->ends_at?->toDateTimeString(),
        ];
    }
}
