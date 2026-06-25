<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domains\Therapists\Enums\QuotaLimitType;
use App\Domains\Therapists\Models\QuotaLimit;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<QuotaLimit>
 */
class QuotaLimitFactory extends Factory
{
    protected $model = QuotaLimit::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'therapist_id' => User::factory()->therapist(),
            'number' => fake()->numberBetween(1, 50),
            'type' => QuotaLimitType::Patients->value,
            'note' => fake()->optional()->sentence(),
        ];
    }
}
