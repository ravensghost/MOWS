<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

/**
 * Factory for generating MOWS Engine user accounts across Feature and Unit tests.
 *
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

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
            'twitter_handle' => fake()->userName(),
            'facebook_handle' => fake()->userName(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'selected_skin' => null,
            'is_on_loa' => false,
            'loa_return_date' => null,
            'app_status' => 'pending',
            'role' => 'user',
            'content_shield_bypass' => false,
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

    /**
     * Configure the user as a standard member with the Spatie 'user' role when seeded.
     */
    public function member(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => 'user',
        ])->afterCreating(function (User $user): void {
            if (Role::where('name', 'user')->where('guard_name', 'web')->exists()) {
                $user->assignRole('user');
            }
        });
    }

    /**
     * Configure the user as a senior user with the Spatie 'senior user' role when seeded.
     */
    public function seniorUser(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => 'senior user',
            'app_status' => 'approved',
        ])->afterCreating(function (User $user): void {
            if (Role::where('name', 'senior user')->where('guard_name', 'web')->exists()) {
                $user->assignRole('senior user');
            }
        });
    }

    /**
     * Configure the user as a Webmaster with full Spatie 'webmaster' clearance when seeded.
     */
    public function webmaster(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => 'webmaster',
            'app_status' => 'approved',
        ])->afterCreating(function (User $user): void {
            if (Role::where('name', 'webmaster')->where('guard_name', 'web')->exists()) {
                $user->assignRole('webmaster');
            }
        });
    }

    /**
     * Attach recorded age-gate and terms consent timestamps to user_attributes.
     */
    public function withConsent(int $ageThreshold = 13): static
    {
        return $this->afterCreating(function (User $user) use ($ageThreshold): void {
            $timestamp = now()->toIso8601String();
            $user->setAttr('age_confirmed_at', $timestamp);
            $user->setAttr('terms_accepted_at', $timestamp);
            $user->setAttr('minimum_joining_age_accepted', (string) $ageThreshold);
        });
    }

    /**
     * Mark the user as currently on Leave of Absence (LOA).
     */
    public function onLoa(?string $returnDate = null): static
    {
        return $this->state(fn (array $attributes) => [
            'is_on_loa' => true,
            'loa_return_date' => $returnDate ?? now()->addDays(14)->toDateString(),
        ]);
    }
}
