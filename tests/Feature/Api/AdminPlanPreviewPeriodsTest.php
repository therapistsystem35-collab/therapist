<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Users\Models\User;

/**
 * Regression: the plan preview reads `plan.periods["1"]` and `["12"]`; JsonResource renumbered the keys into a
 * list, so the monthly price showed the 12-month figures and the yearly one showed nothing.
 */
it('keys each previewed plan period by its months', function (): void {
    SubscriptionPlan::factory()->create(['name' => 'Basic', 'price' => 20, 'has_1_month' => true, 'has_12_month' => true]);

    $this->actingAs(User::factory()->admin()->create())
        ->getJson('/api/admin/subscription-plans/preview')
        ->assertOk()
        ->assertJsonPath('data.plans.0.periods.1.months', 1)
        ->assertJsonPath('data.plans.0.periods.1.base_total', 20)
        ->assertJsonPath('data.plans.0.periods.12.months', 12);
});
