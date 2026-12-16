<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Enums\SubscriptionStatus;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Services\SubscriptionRenewalGate;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Carbon;

afterEach(function (): void {
    Carbon::setTestNow();
});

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

it('opens renewal exactly 7 days before the end date and locks it one minute earlier', function (string $endsAt, bool $locked): void {
    Carbon::setTestNow('2026-07-04 12:00:00');
    $user = renewalGateTherapist($endsAt);
    renewalGatePlanSubscription($user, SubscriptionStatus::Active);

    expect(app(SubscriptionRenewalGate::class)->isLocked($user))->toBe($locked);
})->with([
    'ends in 7 days and 1 minute' => ['2026-07-11 12:01:00', true],
    'ends in exactly 7 days' => ['2026-07-11 12:00:00', false],
    'ends tomorrow' => ['2026-07-05 12:00:00', false],
    'in post-expiry grace' => ['2026-07-03 12:00:00', false],
    'locked out' => ['2026-06-20 12:00:00', false],
]);

it('keeps renewal open for a free trial at any time', function (): void {
    Carbon::setTestNow('2026-07-04 12:00:00');
    $user = renewalGateTherapist('2026-09-01 12:00:00');
    renewalGatePlanSubscription($user, SubscriptionStatus::Active)->plan->update(['is_free_trial' => true]);

    expect(app(SubscriptionRenewalGate::class)->isLocked($user))->toBeFalse()
        ->and(app(SubscriptionRenewalGate::class)->renewalOpensAt($user))->toBeNull();
});

it('reports the date renewal opens only while it is locked, with a translated message', function (): void {
    Carbon::setTestNow('2026-07-04 12:00:00');
    $gate = app(SubscriptionRenewalGate::class);
    $user = renewalGateTherapist('2026-07-24 12:00:00');
    renewalGatePlanSubscription($user, SubscriptionStatus::Active);

    expect($gate->renewalOpensAt($user)?->toDateTimeString())->toBe('2026-07-17 12:00:00')
        ->and($gate->lockedMessage($user))->toBe('Renewal opens on Jul 17, 2026 at 12:00 PM, 7 days before your current plan ends.');

    app()->setLocale('ar');

    expect($gate->lockedMessage($user))->toContain('17 يوليو 2026')
        ->and($gate->lockedMessage($user))->toContain('تجديد');

    Carbon::setTestNow('2026-07-17 12:00:00');

    expect($gate->renewalOpensAt($user))->toBeNull();
});
