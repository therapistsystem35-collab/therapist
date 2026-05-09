<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domains\Subscriptions\Enums\BillingCycle;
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
            'currency' => 'USD',
            'billing_cycle' => fake()->randomElement(array_map(
                static fn (BillingCycle $c): string => $c->value,
                BillingCycle::cases(),
            )),
            'max_patients' => 100,
            'max_documents' => 1000,
            'max_templates' => 20,
            'max_storage_mb' => 1024,
            'max_workout_sessions_per_month' => 1000,
            'desc' => fake()->boolean() ? fake()->sentence() : null,
            'is_active' => true,
            'sort_order' => fake()->numberBetween(0, 50),
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_active' => false,
        ]);
    }

    public function monthly(): static
    {
        return $this->state(fn (array $attributes): array => [
            'billing_cycle' => BillingCycle::Monthly->value,
        ]);
    }

    public function yearly(): static
    {
        return $this->state(fn (array $attributes): array => [
            'billing_cycle' => BillingCycle::Yearly->value,
        ]);
    }
}
