<?php

namespace App\Services;

use App\Models\Company;
use App\Models\License;
use App\Models\Role;
use App\Models\Station;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class UserProvisioningService
{
    public function __construct(private readonly LicenseService $licenses) {}

    /** @return array{0: User, 1: string} */
    public function create(array $data, Company $company, Station $station, Role $role, User $actor, ?License $license = null): array
    {
        return DB::transaction(function () use ($data, $company, $station, $role, $actor, $license): array {
            $temporaryPassword = Str::password(16);
            $user = User::create([
                'name' => $data['name'], 'email' => strtolower($data['email']),
                'password' => $temporaryPassword, 'company_id' => $company->id, 'station_id' => $station->id,
                'role' => $role->slug, 'role_id' => $role->id, 'active' => true,
                'must_change_password' => true, 'created_by' => $actor->id,
                'temporary_password_expires_at' => now()->addHours(config('security.passwords.temporary_lifetime_hours', 24)),
            ]);
            $this->licenses->assignSeat($user, $actor, $license);
            return [$user, $temporaryPassword];
        });
    }

    public function resetTemporaryPassword(User $user): string
    {
        $temporaryPassword = Str::password(16);
        $user->update([
            'password' => Hash::make($temporaryPassword), 'must_change_password' => true,
            'password_changed_at' => null,
            'temporary_password_expires_at' => now()->addHours(config('security.passwords.temporary_lifetime_hours', 24)),
            'remember_token' => Str::random(60),
        ]);
        $this->invalidateSessions($user);
        return $temporaryPassword;
    }

    public function deactivate(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $user->update(['active' => false, 'remember_token' => Str::random(60)]);
            $this->licenses->revokeSeats($user);
            $this->invalidateSessions($user);
        });
    }

    public function activate(User $user, User $actor): void
    {
        DB::transaction(function () use ($user, $actor): void {
            $this->licenses->assignSeat($user, $actor);
            $user->update(['active' => true]);
        });
    }

    public function invalidateSessions(User $user, ?string $exceptId = null): void
    {
        $sessionTable = config('session.table', 'sessions');
        if (\Illuminate\Support\Facades\Schema::hasTable($sessionTable)) {
            DB::table($sessionTable)->where('user_id', $user->id)
                ->when($exceptId, fn ($query) => $query->where('id', '!=', $exceptId))->delete();
        }

        $user->trustedDevices()->delete();
    }
}
