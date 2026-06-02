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
            'since' => fake()->optional()->date(),
            'notes' => fake()->optional()->paragraph(),
        ];
    }

    public function chronic(): static
    {
        return $this->state(fn (): array => [
            'chronic_disease' => fake()->words(2, true),
            'allergies' => null,
        ]);
    }

    public function allergy(): static
    {
        return $this->state(fn (): array => [
            'chronic_disease' => null,
            'allergies' => fake()->words(2, true),
        ]);
    }
}
