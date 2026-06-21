<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Therapists\Actions\ToggleTherapistStatusAction;
use App\Domains\Therapists\Models\TherapistProfile;

it('deactivates the therapist user', function () {
    $profile = TherapistProfile::factory()->create();
    $plan = SubscriptionPlan::factory()->create();

    Subscription::query()->create([
        'therapist_id' => $profile->user_id,
        'plan_id' => $plan->id,
        'start_date' => now(),
        'end_date' => now()->addMonth(),
    ]);

    app(ToggleTherapistStatusAction::class)->execute((int) $profile->id, false);

    expect($profile->user->fresh()->is_active)->toBeFalse();
});

it('reactivates the therapist user', function () {
    $profile = TherapistProfile::factory()->create();
    $profile->user->update(['is_active' => false]);
    $plan = SubscriptionPlan::factory()->create();

    Subscription::query()->create([
        'therapist_id' => $profile->user_id,
        'plan_id' => $plan->id,
        'start_date' => now(),
        'end_date' => now()->addMonth(),
    ]);

    app(ToggleTherapistStatusAction::class)->execute((int) $profile->id, true);

    expect($profile->user->fresh()->is_active)->toBeTrue();
});
