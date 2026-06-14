<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domains\Subscriptions\Enums\SubscriptionStatus;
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
            'status' => SubscriptionStatus::Trial->value,
            'start_date' => $start,
            'end_date' => $start->copy()->addMonth(),
            'renewal_date' => $start->copy()->addMonth(),
            'auto_renew' => false,
        ];
    }
}
