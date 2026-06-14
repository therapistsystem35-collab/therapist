<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use InvalidArgumentException;

/**
 * @extends Factory<Injury>
 */
class InjuryFactory extends Factory
{
    protected $model = Injury::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->patient(),
            'therapist_id' => User::factory()->therapist(),
            'template_id' => null,
            'title' => fake()->sentence(3),
            'diagnose' => fake()->sentence(),
            'injury_type' => fake()->randomElement(['Acute', 'Chronic']),
            'body_area' => fake()->randomElement(['Knee', 'Shoulder', 'Back']),
            'severity' => fake()->randomElement(['Mild', 'Moderate', 'Severe']),
            'cause' => fake()->sentence(),
            'injury_date' => fake()->date(),
            'end_date' => null,
            'status' => 'active',
            'notes' => fake()->optional()->paragraph(),
        ];
    }

    public function closed(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => 'closed',
            'end_date' => now(),
        ]);
    }

    public function forPatient(Patient $patient): static
    {
        return $this->state(function () use ($patient): array {
            $therapistUserId = (int) TherapistProfile::query()
                ->where('id', $patient->therapist_id)
                ->value('user_id');

            if ($therapistUserId === 0) {
                throw new InvalidArgumentException('Patient must have a therapist_id for forPatient().');
            }

            return [
                'user_id' => $patient->user_id,
                'therapist_id' => $therapistUserId,
            ];
        });
    }
}
