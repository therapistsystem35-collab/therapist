<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domains\Exercises\Models\Exercise;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Exercise>
 */
class ExerciseFactory extends Factory
{
    protected $model = Exercise::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => fn (): int => (int) User::factory()->therapist()->create()->id,
            'name' => fake()->unique()->words(3, true),
            'desc' => null,
            'instructions' => null,
            'target_munscle' => 'glutes',
            'body_area' => 'lower_back',
            'difficulety_klevel' => 'beginner',
            'equipment_needed' => null,
            'is_active' => true,
            'is_default' => false,
        ];
    }
}
