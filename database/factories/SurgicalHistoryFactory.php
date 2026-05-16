<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domains\Patients\Models\SurgicalHistory;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SurgicalHistory>
 */
class SurgicalHistoryFactory extends Factory
{
    protected $model = SurgicalHistory::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->patient(),
            'surgery_name' => fake()->words(3, true),
            'surgery_date' => fake()->date(),
            'hospital' => fake()->company(),
            'surgeon' => fake()->name(),
            'notes' => fake()->optional()->sentence(),
        ];
    }
}
