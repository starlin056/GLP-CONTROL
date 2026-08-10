<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use App\Models\License;
use App\Models\LicenseAssignment;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    public function configure(): static
    {
        return $this->afterCreating(function (User $user): void {
            if (! $user->company_id || $user->is_master) return;
            $license = License::firstOrCreate(
                ['company_id' => $user->company_id, 'name' => 'Licencia automática de pruebas'],
                ['starts_at' => now()->subDay(), 'ends_at' => now()->addYear(), 'max_users' => 1000, 'status' => 'active']
            );
            LicenseAssignment::firstOrCreate(
                ['license_id' => $license->id, 'user_id' => $user->id],
                ['status' => 'active', 'activated_at' => now(), 'expires_at' => $license->ends_at]
            );
        });
    }

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'active' => true,
            'is_master' => false,
            'must_change_password' => false,
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
