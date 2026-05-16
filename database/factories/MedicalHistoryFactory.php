<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domains\Patients\Models\MedicalHistory;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MedicalHistory>
 */
class MedicalHistoryFactory extends Factory
{
    protected $model = MedicalHistory::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->patient(),
            'chronic_disease' => fake()->optional()->sentence(),
            'allergies' => fake()->optional()->words(3, true),
            'family_history' => fake()->optional()->sentence(),
            'smoking_status' => fake()->optional()->randomElement(['Never', 'Former', 'Current']),
            'alchohol_use' => fake()->optional()->randomElement(['None', 'Occasional', 'Regular']),
            'blood_type' => fake()->optional()->randomElement(['A+', 'B+', 'O+', 'AB+']),
            'notes' => fake()->optional()->paragraph(),
        ];
    }
}
