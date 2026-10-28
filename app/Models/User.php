<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Notifications\ResetPasswordNotification;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $this->notify(new ResetPasswordNotification($token));
    }

    public function getRoleLabelAttribute(): string
    {
        if ($this->is_master) return 'Master';
        return $this->roleRelation?->name ?? ['owner' => 'Propietario', 'admin' => 'Administrador', 'supervisor' => 'Supervisor', 'cashier' => 'Cajero', 'dispatcher' => 'Despachador', 'inventory' => 'Encargado de inventario', 'accountant' => 'Contador', 'auditor' => 'Auditor'][$this->role] ?? ucfirst((string) $this->role);
    }

    public function roleSlug(): string { return (string) ($this->roleRelation?->slug ?? $this->role); }
    public function isCashier(): bool { return $this->roleSlug() === 'cashier'; }

    public function requiresMfa(): bool
    {
        if (! config('security.mfa.required', true)) return false;
        if ($this->is_master) return true;
        if (in_array($this->roleSlug(), config('security.mfa.required_roles', []), true)) return true;

        foreach (config('security.mfa.required_permissions', []) as $permission) {
            if ($this->hasPermission($permission)) return true;
        }

        return false;
    }

    public function hasConfirmedMfa(): bool
    {
        return filled($this->two_factor_secret) && $this->two_factor_confirmed_at !== null;
    }

    public function station(): BelongsTo { return $this->belongsTo(Station::class); }
    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
    public function roleRelation(): BelongsTo { return $this->belongsTo(Role::class, 'role_id'); }
    public function licenseAssignments(): HasMany { return $this->hasMany(LicenseAssignment::class); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function trustedDevices(): HasMany { return $this->hasMany(UserTrustedDevice::class); }

    public function hasPermission(string $permission): bool
    {
        if ($this->is_master) return true;
        if (! $this->active) return false;
        if ($this->role_id) {
            return $this->roleRelation?->active === true
                && $this->roleRelation->permissions()->where('key', $permission)->exists();
        }

        $legacy = config('access.roles.'.($this->role ?? ''));
        if (! $legacy) return false;
        if ($legacy['all'] ?? false) return true;
        return in_array($permission, $legacy['permissions'] ?? [], true);
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name', 'email', 'password', 'company_id', 'station_id', 'role', 'role_id', 'active',
        'must_change_password', 'password_changed_at', 'temporary_password_expires_at',
        'last_login_at', 'two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at',
        'two_factor_last_timestep',
        'created_by',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'active' => 'boolean',
            'is_master' => 'boolean',
            'must_change_password' => 'boolean',
            'password_changed_at' => 'datetime',
            'temporary_password_expires_at' => 'datetime',
            'last_login_at' => 'datetime',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
            'two_factor_last_timestep' => 'integer',
        ];
    }
}
