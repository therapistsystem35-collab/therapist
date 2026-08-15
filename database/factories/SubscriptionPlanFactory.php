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
        // Always enable at least one billing period — SubscriptionPlanFieldGuard
        // rejects plans with neither period nor duration_days (flaky factory otherwise).
        $has1Month = fake()->boolean(70);
        $has12Month = $has1Month ? fake()->boolean(50) : true;

        return [
            'name' => fake()->unique()->words(2, true),
            'price' => fake()->randomFloat(2, 9, 199),
            'max_patients' => 100,
            'max_storage_mb' => 1024,
            'desc' => fake()->boolean() ? fake()->sentence() : null,
            'is_active' => true,
            'has_1_month' => $has1Month,
            'has_12_month' => $has12Month,
            'is_free_trial' => false,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_active' => false,
        ]);
    }
}
