<?php

namespace App\Services;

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
        return $user->company?->active === true && (bool) $this->validAssignment($user);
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
}
