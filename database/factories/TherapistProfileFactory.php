<?php

declare(strict_types=1);

namespace Database\Factories;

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
            'user_id' => User::factory()->therapist(),
            'fullname' => fake()->name(),
            'type' => fake()->randomElement(TherapistProfile::allowedTypes()),
            'license_nb' => fake()->bothify('LIC-####'),
            'lisence_expiry' => now()->addYear(),
            'phone' => fake()->phoneNumber(),
            'dob' => now()->subYears(30),
            'highest_degree' => 'BSc',
            'university' => fake()->company(),
            'years_experience' => fake()->numberBetween(1, 20),
            'clinic_name' => fake()->company(),
            'clinic_address' => fake()->address(),
        ];
    }

    public function physicalTherapist(): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => 'Physical Therapist',
        ]);
    }
}
