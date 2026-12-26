<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domains\Exercises\Models\Exercise;
use App\Domains\Sessions\Models\SessionExercise;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SessionExercise>
 */
class SessionExerciseFactory extends Factory
{
    protected $model = SessionExercise::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'session_id' => WorkoutSession::factory(),
            'exercise_id' => fn (): int => (int) Exercise::query()->create([
                'user_id' => User::factory()->therapist()->create()->id,
                'name' => fake()->unique()->words(3, true),
                'desc' => null,
                'instructions' => null,
                'target_munscle' => 'glutes',
                'body_area' => 'lower_back',
                'difficulety_klevel' => 'beginner',
                'equipment_needed' => null,
                'is_active' => true,
                'is_default' => false,
            ])->id,
            'sets' => fake()->numberBetween(2, 5),
            'reps' => fake()->numberBetween(8, 20),
            'weight' => fake()->optional(0.3)->randomFloat(1, 1, 20),
            'duration_seconds' => fake()->optional(0.4)->numberBetween(30, 120),
            'eequipment' => fake()->optional(0.3)->randomElement([
                'Resistance band',
                'Foam roller',
                'Dumbbell',
                'None',
            ]),
            'notes' => fake()->optional(0.2)->sentence(4),
            'is_homework' => true,
        ];
    }

    /** Done in clinic only: the patient portal does not show it. */
    public function inClinic(): static
    {
        return $this->state(['is_homework' => false]);
    }
}
