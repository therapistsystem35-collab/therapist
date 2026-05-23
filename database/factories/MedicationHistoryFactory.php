<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domains\Patients\Models\MedicationHistory;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MedicationHistory>
 */
class MedicationHistoryFactory extends Factory
{
    protected $model = MedicationHistory::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->patient(),
            'medicationm_name' => fake()->words(2, true),
            'dosage' => fake()->randomElement(['500mg', '10ml', '1 tablet']),
            'frequency' => fake()->randomElement(['Once daily', 'Twice daily', 'As needed']),
            'start_date' => fake()->date(),
            'end_date' => fake()->optional(0.4)->dateTimeBetween('+1 month', '+2 years')?->format('Y-m-d'),
        ];
    }
}
