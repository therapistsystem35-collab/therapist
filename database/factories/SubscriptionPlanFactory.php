<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domains\Subscriptions\Models\SubscriptionPlan;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SubscriptionPlan>
 */
class SubscriptionPlanFactory extends Factory
{
    protected $model = SubscriptionPlan::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(2, true),
            'price' => fake()->randomFloat(2, 9, 199),
            'max_patients' => 100,
            'max_storage_mb' => 1024,
            'desc' => fake()->boolean() ? fake()->sentence() : null,
            'is_active' => true,
            'has_1_month' => fake()->boolean(),
            'has_3_month' => fake()->boolean(),
            'has_6_month' => fake()->boolean(),
            'has_12_month' => fake()->boolean(),
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_active' => false,
        ]);
    }
}
