<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GuardianPatient>
 */
class GuardianPatientFactory extends Factory
{
    protected $model = GuardianPatient::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'guardian_user_id' => User::factory()->patient(),
            'patient_id' => Patient::factory(),
            'relationship' => fake()->randomElement(['mother', 'father', 'legal guardian']),
        ];
    }
}
