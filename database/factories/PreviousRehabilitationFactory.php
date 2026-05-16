<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domains\Patients\Models\PreviousRehabilation;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PreviousRehabilation>
 */
class PreviousRehabilitationFactory extends Factory
{
    protected $model = PreviousRehabilation::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->patient(),
            'condition' => fake()->sentence(3),
            'treatment_type' => fake()->randomElement(['Physiotherapy', 'Occupational therapy']),
            'duration' => fake()->randomElement(['4 weeks', '3 months']),
            'clinic' => fake()->company(),
            'notes' => fake()->optional()->sentence(),
        ];
    }
}
