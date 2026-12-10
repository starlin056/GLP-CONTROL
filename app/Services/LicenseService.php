<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Invoice;
use App\Models\License;
use App\Models\LicenseAssignment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LicenseService
{
    public function activeLicenseForCompany(int $companyId, bool $lock = false): ?License
    {
        $query = License::where('company_id', $companyId)
            ->where('status', 'active')
            ->where('starts_at', '<=', now())
            ->where('ends_at', '>=', now())
            ->orderByDesc('ends_at');
        if ($lock) $query->lockForUpdate();
        return $query->first();
    }

    public function validAssignment(User $user): ?LicenseAssignment
    {
        if ($user->is_master) return null;
        return LicenseAssignment::query()
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>=', now()))
            ->whereHas('license', fn ($query) => $query
                ->where('company_id', $user->company_id)
                ->where('status', 'active')
                ->where('starts_at', '<=', now())
                ->where('ends_at', '>=', now()))
            ->with('license')
            ->first();
    }

    public function userHasAccess(User $user): bool
    {
        if (! $user->active) return false;
        if ($user->is_master) return true;
        if ($user->company?->active !== true) return false;
        $assignment = $this->validAssignment($user);
        if (! $assignment?->license) return false;

        return $this->withinUserLimit($user, $assignment->license)
            && $this->withinStationLimit($user, $assignment->license);
    }

    public function assignSeat(User $user, ?User $actor = null, ?License $selectedLicense = null): LicenseAssignment
    {
        return DB::transaction(function () use ($user, $actor, $selectedLicense): LicenseAssignment {
            $license = $selectedLicense
                ? License::whereKey($selectedLicense->id)->lockForUpdate()->firstOrFail()
                : $this->activeLicenseForCompany((int) $user->company_id, true);

            if (! $license || ! $license->isCurrentlyActive() || $license->company_id !== $user->company_id) {
                throw ValidationException::withMessages(['license' => 'La empresa no tiene una licencia activa y vigente.']);
            }

            $existing = LicenseAssignment::where('license_id', $license->id)->where('user_id', $user->id)->first();
            if ($existing?->status === 'active' && (! $existing->expires_at || $existing->expires_at->gte(now()))) return $existing;

            $occupied = LicenseAssignment::where('license_id', $license->id)
                ->where('status', 'active')
                ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>=', now()))
                ->count();
            if ($occupied >= $license->max_users) {
                throw ValidationException::withMessages(['license' => "La licencia alcanzó su límite de {$license->max_users} usuarios."]);
            }

            return LicenseAssignment::updateOrCreate(
                ['license_id' => $license->id, 'user_id' => $user->id],
                ['status' => 'active', 'activated_at' => now(), 'expires_at' => $license->ends_at,
                    'revoked_at' => null, 'assigned_by' => $actor?->id]
            );
        });
    }

    public function revokeSeats(User $user): void
    {
        LicenseAssignment::where('user_id', $user->id)->where('status', 'active')->update([
            'status' => 'revoked', 'revoked_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function occupiedSeats(License $license): int
    {
        return $license->assignments()->where('status', 'active')
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>=', now()))->count();
    }

    public function withinUserLimit(User $user, License $license): bool
    {
        $assignments = $license->assignments()->with('user.roleRelation')->where('status', 'active')
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>=', now()))
            ->get()
            ->filter(fn ($assignment) => $assignment->user && ! $assignment->user->is_master);
        if ($assignments->count() <= (int) $license->max_users) {
            return $assignments->contains(fn ($assignment) => (int) $assignment->user_id === (int) $user->id)
                || $assignments->isEmpty();
        }

        return $this->priorityAssignmentIds($assignments, (int) $license->max_users)->contains($user->id);
    }

    public function withinStationLimit(User $user, License $license): bool
    {
        if (! $user->station_id) return false;
        $user->loadMissing('station');
        if (! $user->station || (int) $user->station->company_id !== (int) $license->company_id) return false;

        $selected = \App\Models\LicenseStation::query()
            ->where('license_id', $license->id)
            ->where('status', 'active')
            ->pluck('station_id');
        if ($selected->isNotEmpty()) {
            return $selected->contains($user->station_id);
        }

        $allowed = \App\Models\Station::query()
            ->where('company_id', $license->company_id)
            ->where('active', true)
            ->orderBy('id')
            ->limit(max(1, (int) $license->max_stations))
            ->pluck('id');

        return $allowed->contains($user->station_id);
    }

    public function priorityAssignmentIds($assignments, int $limit): \Illuminate\Support\Collection
    {
        return $assignments->sortBy(function ($assignment): string {
            $role = $assignment->user?->roleSlug();
            $priority = in_array($role, ['owner', 'admin'], true) ? 0 : 1;
            $login = $assignment->user?->last_login_at
                ? (PHP_INT_MAX - $assignment->user->last_login_at->getTimestamp())
                : PHP_INT_MAX;

            return sprintf('%d-%010d-%010d', $priority, $login, (int) $assignment->user_id);
        })->take($limit)->pluck('user_id')->values();
    }

    public function getFiscalInvoiceUsage(int|Company $company): array
    {
        $companyId = $company instanceof Company ? $company->id : (int) $company;
        $activeLicense = $this->activeLicenseForCompany($companyId);
        $license = $activeLicense ?? License::with('commercialPlan')->where('company_id', $companyId)->latest('ends_at')->first();
        $plan = $license?->commercialPlan;

        $included = (int) ($license?->max_fiscal_invoices ?? $plan?->max_fiscal_invoices ?? 50);
        $extraPrice = (float) ($license?->extra_fiscal_invoice_price ?? $plan?->extra_fiscal_invoice_price ?? 1.00);
        $allowOverage = (bool) ($license?->allow_overage ?? $plan?->allow_overage ?? true);
        $rawHardMax = $license?->hard_max_fiscal_invoices ?? $plan?->hard_max_fiscal_invoices;
        $hardMax = ($rawHardMax !== null && (int) $rawHardMax > 0) ? (int) $rawHardMax : null;

        $cycleStartsAt = $license?->fiscal_cycle_starts_at ?? $license?->starts_at ?? now()->startOfMonth();

        $used = Invoice::where('company_id', $companyId)
            ->whereNotNull('ncf')
            ->where(function ($query) {
                $query->where(function ($q) {
                    $q->where('status', '!=', 'voided')
                        ->whereDoesntHave('ecfDocument', function ($eq) {
                            $eq->whereIn('status', ['rejected', 'error']);
                        });
                })->orWhereHas('ecfDocument', function ($eq) {
                    $eq->whereNotNull('security_code')
                        ->orWhereIn('status', ['accepted', 'accepted_conditional']);
                });
            })
            ->where('issued_at', '>=', $cycleStartsAt)
            ->count();

        $remaining = max(0, $included - $used);
        $extra = max(0, $used - $included);
        $extraAmount = round($extra * $extraPrice, 2);
        $isLimitReached = $used >= $included;
        $isHardLimitReached = $hardMax !== null && $used >= $hardMax;
        $effectiveCeiling = $hardMax ?? ($allowOverage ? null : $included);
        $includedPercent = $included > 0
            ? round(min(100.0, ($used / $included) * 100), 1)
            : 0.0;
        $ceilingPercent = ($effectiveCeiling && $effectiveCeiling > 0)
            ? round(min(100.0, ($used / $effectiveCeiling) * 100), 1)
            : ($included > 0 ? round(min(100.0, ($used / $included) * 100), 1) : 0.0);

        $warningMessage = null;
        if ($isHardLimitReached) {
            $warningMessage = "Ha alcanzado el tope máximo operativo de {$hardMax} comprobantes fiscales de su ciclo actual. Contacte a soporte para ampliar su capacidad.";
        } elseif ($isLimitReached && $allowOverage) {
            $capNote = $hardMax ? " (tope máximo operativo: {$hardMax})" : '';
            $warningMessage = "Ha superado las {$included} facturas con comprobante incluidas en su plan{$capNote}. Las facturas adicionales ({$extra}) tienen un costo de RD$ ".number_format($extraPrice, 2).' c/u que se reflejará en su próxima renovación.';
        } elseif ($isLimitReached && ! $allowOverage) {
            $warningMessage = "Ha alcanzado el límite de {$included} comprobantes fiscales incluidos en su plan.";
        } elseif ($ceilingPercent >= 80.0 && $effectiveCeiling) {
            $warningMessage = "Atención: ha consumido {$used} de {$effectiveCeiling} comprobantes disponibles ({$ceilingPercent}%).";
        }

        return [
            'included' => $included,
            'used' => $used,
            'remaining' => $remaining,
            'extra' => $extra,
            'extra_price' => $extraPrice,
            'extra_amount' => $extraAmount,
            'allow_overage' => $allowOverage,
            'hard_max' => $hardMax,
            'is_limit_reached' => $isLimitReached,
            'is_hard_limit_reached' => $isHardLimitReached,
            'included_percent' => $includedPercent,
            'ceiling_percent' => $ceilingPercent,
            'cycle_starts_at' => $cycleStartsAt,
            'warning_message' => $warningMessage,
        ];
    }

    public function getCompanyLicenseHealth(int|Company $company): array
    {
        $companyId = $company instanceof Company ? $company->id : (int) $company;

        $activeLicense = $this->activeLicenseForCompany($companyId);
        $license = $activeLicense ?? License::where('company_id', $companyId)->latest('ends_at')->first();

        if (! $license) {
            return [
                'has_license' => false,
                'license' => null,
                'days_remaining' => 0,
                'remaining_days_count' => 0,
                'remaining_hours_count' => 0,
                'countdown_text' => 'Sin licencia',
                'progress_percent' => 0.0,
                'dash_offset' => 56.55,
                'track_class' => 'text-slate-200',
                'progress_class' => 'text-slate-400',
                'status' => 'none',
                'color' => 'slate',
                'dot_class' => 'bg-slate-400',
                'pulse_class' => 'bg-slate-300',
                'ring_class' => 'border-slate-300',
                'pill_container_class' => 'border-slate-300 bg-slate-50 text-slate-600',
                'text_class' => 'text-slate-600',
                'badge_class' => 'border-slate-200 bg-slate-50 text-slate-700',
                'label' => 'Sin licencia',
                'plan_name' => 'Sin plan asignado',
                'starts_at_formatted' => null,
                'ends_at_formatted' => null,
                'ends_at_human' => 'Sin vigencia',
                'ends_at_timestamp' => null,
                'starts_at_timestamp' => null,
                'occupied_seats' => 0,
                'max_users' => 0,
                'is_expired' => true,
                'is_active' => false,
                'should_notify_renewal' => false,
                'renewal_warning_message' => null,
                'fiscal_usage' => $this->getFiscalInvoiceUsage($companyId),
            ];
        }

        $now = now();
        $isExpired = $license->status !== 'active' || ($license->ends_at !== null && $license->ends_at->isPast());
        $daysRemaining = $isExpired ? 0 : (int) max(0, ceil($now->floatDiffInDays($license->ends_at, false)));

        $remainingDays = 0;
        $remainingHours = 0;
        $countdownText = '';

        if (! $isExpired && $license->ends_at !== null) {
            $totalHours = (int) max(0, $now->diffInHours($license->ends_at, false));
            $remainingDays = (int) floor($totalHours / 24);
            $remainingHours = $totalHours % 24;

            if ($remainingDays > 0) {
                $countdownText = "Renueva en {$remainingDays}d {$remainingHours}h";
            } else {
                $countdownText = "Renueva en {$remainingHours}h";
            }
        } else {
            $countdownText = 'Licencia vencida';
        }

        // Cálculo dinámico del progreso del círculo (se vacía según transcurren los días)
        $startsAt = $license->starts_at ?? $license->created_at ?? $now->copy()->subYear();
        $endsAt = $license->ends_at;

        if ($endsAt && $startsAt && $startsAt->lt($endsAt)) {
            $totalSeconds = max(1, $startsAt->diffInSeconds($endsAt));
        } else {
            $totalSeconds = 365 * 86400;
        }

        $remainingSeconds = (! $isExpired && $endsAt && $endsAt->gt($now))
            ? max(0, $now->diffInSeconds($endsAt))
            : 0;

        $progressPercent = $isExpired ? 0.0 : round(min(100.0, max(0.0, ($remainingSeconds / $totalSeconds) * 100)), 1);

        // Circunferencia para radio r=9 en viewBox 0 0 24 24: 2 * pi * 9 = 56.5487
        $circumference = 56.55;
        $dashOffset = $isExpired
            ? $circumference // Círculo totalmente vacío al vencer la licencia
            : round($circumference * (1 - ($progressPercent / 100)), 2);
        $dashOffset = (float) max(0.0, min($circumference, $dashOffset));

        if ($isExpired) {
            $status = 'expired';
            $color = 'rose';
            $dotClass = 'bg-rose-600';
            $pulseClass = 'bg-rose-500 animate-ping';
            $ringClass = 'border-rose-500 animate-ping';
            $trackClass = 'text-rose-200';
            $progressClass = 'text-rose-600';
            $pillContainerClass = 'border-rose-300 bg-rose-50 text-rose-800 hover:bg-rose-100';
            $textClass = 'text-rose-800 font-bold';
            $badgeClass = 'border-rose-200 bg-rose-50 text-rose-800';
            $label = 'Licencia vencida';
        } elseif ($daysRemaining <= 5) {
            $status = 'critical';
            $color = 'rose';
            $dotClass = 'bg-rose-500';
            $pulseClass = 'bg-rose-400 animate-ping';
            $ringClass = 'border-rose-400 animate-pulse';
            $trackClass = 'text-rose-200';
            $progressClass = 'text-rose-500';
            $pillContainerClass = 'border-rose-200 bg-rose-50 text-rose-800 hover:bg-rose-100';
            $textClass = 'text-rose-800 font-bold';
            $badgeClass = 'border-rose-200 bg-rose-50 text-rose-700';
            $label = "{$daysRemaining} " . ($daysRemaining === 1 ? 'día restante' : 'días restantes');
        } elseif ($daysRemaining <= 15) {
            $status = 'warning';
            $color = 'amber';
            $dotClass = 'bg-amber-500';
            $pulseClass = 'bg-amber-400';
            $ringClass = 'border-amber-400';
            $trackClass = 'text-amber-200';
            $progressClass = 'text-amber-500';
            $pillContainerClass = 'border-amber-200 bg-amber-50 text-amber-800 hover:bg-amber-100';
            $textClass = 'text-amber-800 font-bold';
            $badgeClass = 'border-amber-200 bg-amber-50 text-amber-800';
            $label = "{$daysRemaining} días restantes";
        } else {
            $status = 'optimal';
            $color = 'emerald';
            $dotClass = 'bg-emerald-500';
            $pulseClass = 'bg-emerald-400';
            $ringClass = 'border-emerald-400';
            $trackClass = 'text-emerald-200';
            $progressClass = 'text-emerald-500';
            $pillContainerClass = 'border-emerald-200 bg-emerald-50 text-emerald-800 hover:bg-emerald-100';
            $textClass = 'text-emerald-800 font-bold';
            $badgeClass = 'border-emerald-200 bg-emerald-50 text-emerald-800';
            $label = "{$daysRemaining} días restantes";
        }

        return [
            'has_license' => true,
            'license' => $license,
            'days_remaining' => $daysRemaining,
            'remaining_days_count' => $remainingDays,
            'remaining_hours_count' => $remainingHours,
            'countdown_text' => $countdownText,
            'progress_percent' => $progressPercent,
            'dash_offset' => $dashOffset,
            'track_class' => $trackClass,
            'progress_class' => $progressClass,
            'ring_class' => $ringClass,
            'pill_container_class' => $pillContainerClass,
            'status' => $status,
            'color' => $color,
            'dot_class' => $dotClass,
            'pulse_class' => $pulseClass,
            'text_class' => $textClass,
            'badge_class' => $badgeClass,
            'label' => $label,
            'plan_name' => $license->commercialPlan?->name ?? $license->name ?? 'Licencia de Estación',
            'starts_at_formatted' => $license->starts_at?->format('d/m/Y') ?? 'N/A',
            'ends_at_formatted' => $license->ends_at?->format('d/m/Y') ?? 'N/A',
            'ends_at_human' => $license->ends_at?->diffForHumans() ?? 'N/A',
            'ends_at_timestamp' => $license->ends_at?->timestamp,
            'starts_at_timestamp' => $startsAt?->timestamp,
            'occupied_seats' => $this->occupiedSeats($license),
            'max_users' => $license->max_users,
            'is_expired' => $isExpired,
            'is_active' => $license->isCurrentlyActive(),
            'should_notify_renewal' => (! $isExpired && $license->ends_at !== null && $daysRemaining <= 3),
            'renewal_warning_message' => $isExpired
                ? 'La licencia de operación de su empresa ha vencido. Por favor renueve para reactivar el acceso.'
                : "La licencia de operación vence en {$daysRemaining} " . ($daysRemaining === 1 ? 'día' : 'días') . " (" . ($license->ends_at?->format('d/m/Y') ?? '') . "). Renueve ahora para evitar la suspensión del servicio.",
            'fiscal_usage' => $this->getFiscalInvoiceUsage($companyId),
        ];
    }
}
