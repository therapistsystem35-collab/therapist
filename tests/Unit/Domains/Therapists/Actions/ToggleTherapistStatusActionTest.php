<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Enums\SubscriptionStatus;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Therapists\Actions\ToggleTherapistStatusAction;
use App\Domains\Therapists\Models\TherapistProfile;

it('deactivates therapist user and suspends active subscriptions', function () {
    $profile = TherapistProfile::factory()->create();
    $plan = SubscriptionPlan::factory()->create();

    $subscription = Subscription::query()->create([
        'therapist_id' => $profile->user_id,
        'plan_id' => $plan->id,
        'status' => SubscriptionStatus::Trial->value,
        'start_date' => now(),
        'end_date' => now()->addMonth(),
        'renewal_date' => now()->addMonth(),
        'auto_renew' => false,
    ]);

    app(ToggleTherapistStatusAction::class)->execute((int) $profile->id, false);

    expect($profile->user->fresh()->is_active)->toBeFalse()
        ->and($subscription->fresh()->status)->toBe(SubscriptionStatus::Suspended);
});

it('reactivates therapist user and sets subscription status to active', function () {
    $profile = TherapistProfile::factory()->create();
    $profile->user->update(['is_active' => false]);
    $plan = SubscriptionPlan::factory()->create();

    $subscription = Subscription::query()->create([
        'therapist_id' => $profile->user_id,
        'plan_id' => $plan->id,
        'status' => SubscriptionStatus::Suspended->value,
        'start_date' => now(),
        'end_date' => now()->addMonth(),
        'renewal_date' => now()->addMonth(),
        'auto_renew' => false,
    ]);

    app(ToggleTherapistStatusAction::class)->execute((int) $profile->id, true);

    expect($profile->user->fresh()->is_active)->toBeTrue()
        ->and($subscription->fresh()->status)->toBe(SubscriptionStatus::Active);
});
