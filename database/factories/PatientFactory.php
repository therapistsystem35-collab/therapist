<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Patient>
 */
class PatientFactory extends Factory
{
    protected $model = Patient::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->patient()->state(fn (): array => [
                'phone' => fake()->unique()->numerify('+9617#######'),
                'nationality' => null,
                'blood_type' => fake()->randomElement(['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-', null, null]),
                'address' => fake()->boolean(50) ? fake()->address() : null,
            ]),
            'therapist_id' => static fn (): int => TherapistProfile::factory()->create()->user_id,
            'file_no' => 'P-'.fake()->unique()->numerify('########'),
            'mother_name' => null,
            'father_name' => null,
            'family_tel' => null,
            'profession' => null,
            'educational_level' => null,
            'marital_status' => null,
            'nb_children' => null,
            'reffered_by' => null,
            'referred_date' => null,
            'diagnosis' => null,
            'first_visit_date' => null,
            'note' => null,
            'is_clinic_patient' => true,
            'is_private_patient' => false,
            'is_active' => true,
            'is_pinned' => false,
            'pinned_position' => null,
        ];
    }

    public function pinned(int $position = 1): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_pinned' => true,
            'pinned_position' => $position,
        ]);
    }

    public function clinicPatient(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_clinic_patient' => true,
            'is_private_patient' => false,
        ]);
    }

    public function privatePatient(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_clinic_patient' => false,
            'is_private_patient' => true,
        ]);
    }

    public function bothPracticeSettings(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_clinic_patient' => true,
            'is_private_patient' => true,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_active' => false,
        ]);
    }
}
