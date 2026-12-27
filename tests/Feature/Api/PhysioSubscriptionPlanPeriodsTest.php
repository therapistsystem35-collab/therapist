<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

/**
 * Regression: a plan's `periods` is keyed by months, and the page reads `periods["1"]` and `periods["12"]`.
 * The old JSON resource renumbered the keys into a list, so "1" read the 12-month price and "12" read nothing.
 */
it('keys each plan period by its months', function (): void {
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);
    SubscriptionPlan::factory()->create(['name' => 'Basic', 'price' => 20, 'has_1_month' => true, 'has_12_month' => true]);

    $this->actingAs($therapist)
        ->getJson('/api/physio/subscription')
        ->assertOk()
        ->assertJsonPath('data.plans.0.periods.1.months', 1)
        ->assertJsonPath('data.plans.0.periods.1.base_total', 20)
        ->assertJsonPath('data.plans.0.periods.12.months', 12)
        ->assertJsonPath('data.plans.0.periods.12.base_total', 240);
});
