<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Subscription>
 */
class SubscriptionFactory extends Factory
{
    protected $model = Subscription::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $start = now();

        return [
            'therapist_id' => User::factory()->therapist(),
            'plan_id' => SubscriptionPlan::factory(),
            'plan_json' => null,
            'discount_json' => null,
            'discount_id' => null,
            'total_price' => fake()->randomFloat(2, 10, 200),
            'start_date' => $start,
            'end_date' => $start->copy()->addMonth(),
        ];
    }
}
