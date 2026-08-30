<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domains\Injuries\Models\Injury;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WorkoutSession>
 */
class WorkoutSessionFactory extends Factory
{
    protected $model = WorkoutSession::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'injury_id' => Injury::factory(),
            'therapist_id' => User::factory()->therapist(),
            'session_date' => fake()->date(),
            'pain_level_before' => fake()->numberBetween(0, 10),
            'pain_level_after' => fake()->numberBetween(0, 10),
            'progression_evaluation' => fake()->optional()->sentence(),
            'duration_minutes' => fake()->numberBetween(15, 90),
            'notes' => fake()->optional()->sentence(),
            'feedback' => fake()->optional()->sentence(),
            'treatment' => fake()->optional()->sentence(),
        ];
    }
}
