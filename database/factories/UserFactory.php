<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use App\Domains\Users\Services\UserService;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected $model = User::class;

    protected static ?string $password;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'first_name' => fake()->firstName(),
            'middle_name' => fake()->boolean(40) ? fake()->firstName() : null,
            'last_name' => fake()->lastName(),
            'email' => fake()->unique()->safeEmail(),
            // Always 8-digit Lebanese mobile (70/71/…); avoid +9610… which
            // strips to a 7-digit local and fails PhoneNumberRules ~10% of the time.
            'phone' => fake()->unique()->numerify('+9617#######'),
            'date_of_birth' => fake()->date(),
            'gender' => fake()->randomElement(['male', 'female']),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'is_active' => true,
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (User $user): void {
            // Users without an explicit role are therapists; admin() and patient() set theirs up front.
            if ($user->role === null) {
                app(UserService::class)->assignRole($user, UserRole::Therapist);
            }
        });
    }

    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    public function withTwoFactor(): static
    {
        return $this->state(fn (array $attributes) => [
            'two_factor_secret' => encrypt('secret'),
            'two_factor_recovery_codes' => encrypt(json_encode(['recovery-code-1'])),
            'two_factor_confirmed_at' => now(),
        ]);
    }

    public function admin(): static
    {
        return $this->state(fn (array $attributes) => ['role' => UserRole::Admin]);
    }

    public function therapist(): static
    {
        // Same as the column default, set explicitly so model events see the role.
        return $this->state(fn (array $attributes) => ['role' => UserRole::Therapist]);
    }

    public function patient(): static
    {
        return $this->state(fn (array $attributes) => [
            'email' => null,
            'role' => UserRole::Patient,
        ]);
    }
}
