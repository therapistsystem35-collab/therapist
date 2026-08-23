<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domains\Therapists\Enums\TherapistType;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TherapistProfile>
 */
class TherapistProfileFactory extends Factory
{
    protected $model = TherapistProfile::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->therapist()->state(fn (): array => [
                'phone' => fake()->unique()->numerify('+961########'),
                'date_of_birth' => now()->subYears(30)->toDateString(),
            ]),
            'type' => fake()->randomElement(array_map(
                static fn (TherapistType $type): string => $type->value,
                TherapistType::cases(),
            )),
            'license_nb' => fake()->bothify('LIC-####'),
            'clinic_address' => fake()->address(),
            'panel_theme' => 'colored',
        ];
    }

    public function physicalTherapist(): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => 'Physical Therapist',
        ]);
    }

    public function active(): static
    {
        return $this->afterCreating(function (TherapistProfile $profile): void {
            $profile->user->update(['is_active' => true]);
        });
    }

    public function suspended(): static
    {
        return $this->state(fn (array $attributes): array => [
            'user_id' => User::factory()->therapist()->state(fn (): array => [
                'is_active' => false,
                'phone' => fake()->unique()->numerify('+961########'),
                'date_of_birth' => now()->subYears(30)->toDateString(),
            ]),
        ]);
    }
}
