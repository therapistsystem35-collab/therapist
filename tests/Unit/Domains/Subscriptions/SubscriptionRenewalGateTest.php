<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Enums\SubscriptionStatus;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Services\SubscriptionRenewalGate;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

function renewalGateTherapist(?string $endsAt): User
{
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create([
        'subscription_ends_at' => $endsAt,
    ]);

    return $user->refresh();
}

function renewalGatePlanSubscription(User $user, SubscriptionStatus $status): Subscription
{
    $plan = SubscriptionPlan::factory()->create([
        'price' => 40.0,
        'is_active' => true,
        'has_1_month' => true,
    ]);

    return Subscription::factory()->create([
        'therapist_id' => $user->id,
        'plan_id' => $plan->id,
        'duration' => 1,
        'status' => $status,
        'cancelled_at' => $status === SubscriptionStatus::Cancelled ? now()->subDay() : null,
    ]);
}

it('locks renewal while an active plan subscription still covers the window', function (): void {
    $user = renewalGateTherapist(now()->addDays(20)->toDateTimeString());
    renewalGatePlanSubscription($user, SubscriptionStatus::Active);

    expect(app(SubscriptionRenewalGate::class)->isLocked($user))->toBeTrue();
});

it('opens renewal when the window comes from validity days instead of a plan', function (): void {
    $user = renewalGateTherapist(now()->addDays(20)->toDateTimeString());

    expect(app(SubscriptionRenewalGate::class)->isLocked($user))->toBeFalse();
});

it('opens renewal when the only plan subscription is cancelled', function (): void {
    $user = renewalGateTherapist(now()->addDays(5)->toDateTimeString());
    renewalGatePlanSubscription($user, SubscriptionStatus::Cancelled);

    expect(app(SubscriptionRenewalGate::class)->isLocked($user))->toBeFalse();
});

it('opens renewal once the subscription window has expired', function (): void {
    $user = renewalGateTherapist(now()->subDay()->toDateTimeString());
    renewalGatePlanSubscription($user, SubscriptionStatus::Active);

    expect(app(SubscriptionRenewalGate::class)->isLocked($user))->toBeFalse();
});

it('opens renewal when no subscription window was ever granted', function (): void {
    $user = renewalGateTherapist(null);

    expect(app(SubscriptionRenewalGate::class)->isLocked($user))->toBeFalse();
});
