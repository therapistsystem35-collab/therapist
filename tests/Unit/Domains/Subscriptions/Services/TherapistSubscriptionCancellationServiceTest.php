<?php

declare(strict_types=1);

use App\Domains\Subscriptions\DTO\CancelTherapistSubscriptionData;
use App\Domains\Subscriptions\Enums\SubscriptionStatus;
use App\Domains\Subscriptions\Models\AddValidityDay;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Services\TherapistSubscriptionCancellationService;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Carbon;

it('marks the plan subscription cancelled and leaves the end date exactly unchanged', function (int $daysLeft): void {
    Carbon::setTestNow('2026-07-04 12:00:00');

    $user = User::factory()->therapist()->create();
    $profile = TherapistProfile::factory()->physicalTherapist()->for($user)->create([
        'subscription_ends_at' => now()->addDays($daysLeft),
    ]);

    $plan = SubscriptionPlan::factory()->create(['name' => 'Cancel Me Plan']);

    $subscription = Subscription::factory()->create([
        'therapist_id' => $user->id,
        'plan_id' => $plan->id,
        'duration' => 3,
        'total_price' => 120.00,
    ]);

    $endsAt = app(TherapistSubscriptionCancellationService::class)->cancelForTherapist(
        new CancelTherapistSubscriptionData((int) $user->id),
    );

    $subscription->refresh();
    $expected = now()->addDays($daysLeft)->toDateTimeString();

    expect($subscription->status)->toBe(SubscriptionStatus::Cancelled)
        ->and($subscription->cancelled_at?->toDateTimeString())->toBe('2026-07-04 12:00:00')
        ->and($endsAt?->toDateTimeString())->toBe($expected)
        ->and($profile->refresh()->subscription_ends_at?->toDateTimeString())->toBe($expected)
        ->and(AddValidityDay::query()->where('therapist_id', $user->id)->count())->toBe(0)
        ->and(Subscription::query()->where('therapist_id', $user->id)->count())->toBe(1);

    Carbon::setTestNow();
})->with([
    'long plan left' => [45],
    'last day' => [1],
    'already in post-expiry grace' => [-2],
]);

it('throws when no cancellable plan subscription exists', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create([
        'subscription_ends_at' => now()->addDays(10),
    ]);

    app(TherapistSubscriptionCancellationService::class)->cancelForTherapist(
        new CancelTherapistSubscriptionData((int) $user->id),
    );
})->throws(DomainException::class, 'No active plan subscription to cancel.');

it('throws when the latest plan subscription is already cancelled', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create([
        'subscription_ends_at' => now()->addDays(10),
    ]);

    $plan = SubscriptionPlan::factory()->create(['name' => 'Already Cancelled Plan']);

    Subscription::factory()->cancelled()->create([
        'therapist_id' => $user->id,
        'plan_id' => $plan->id,
    ]);

    app(TherapistSubscriptionCancellationService::class)->cancelForTherapist(
        new CancelTherapistSubscriptionData((int) $user->id),
    );
})->throws(DomainException::class, 'This subscription has already been cancelled.');

it('ignores manual extension rows when finding a cancellable plan subscription', function (): void {
    Carbon::setTestNow('2026-07-04 12:00:00');

    $user = User::factory()->therapist()->create();
    $profile = TherapistProfile::factory()->physicalTherapist()->for($user)->create([
        'subscription_ends_at' => now()->addDays(30),
    ]);

    $plan = SubscriptionPlan::factory()->create(['name' => 'Plan To Cancel']);

    $planSubscription = Subscription::factory()->create([
        'therapist_id' => $user->id,
        'plan_id' => $plan->id,
    ]);

    Subscription::factory()->create([
        'therapist_id' => $user->id,
        'plan_id' => null,
        'plan_json' => [
            'type' => 'manual_extension',
            'days_added' => 3,
        ],
    ]);

    app(TherapistSubscriptionCancellationService::class)->cancelForTherapist(
        new CancelTherapistSubscriptionData((int) $user->id),
    );

    $planSubscription->refresh();

    expect($planSubscription->cancelled_at)->not->toBeNull()
        ->and($planSubscription->status)->toBe(SubscriptionStatus::Cancelled)
        ->and($profile->refresh()->subscription_ends_at?->toDateTimeString())->toBe(now()->addDays(30)->toDateTimeString())
        ->and(AddValidityDay::query()->where('therapist_id', $user->id)->count())->toBe(0)
        ->and(Subscription::query()->where('therapist_id', $user->id)->count())->toBe(2);

    Carbon::setTestNow();
});
