<?php

declare(strict_types=1);

use App\Domains\Subscriptions\DTO\CancelTherapistSubscriptionData;
use App\Domains\Subscriptions\Enums\AddValidityDaySource;
use App\Domains\Subscriptions\Enums\SubscriptionStatus;
use App\Domains\Subscriptions\Models\AddValidityDay;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Services\TherapistSubscriptionCancellationService;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Carbon;

it('cancels the latest plan subscription and resets subscription ends at to seven days from now', function (): void {
    Carbon::setTestNow('2026-07-04 12:00:00');

    $user = User::factory()->therapist()->create();
    $profile = TherapistProfile::factory()->physicalTherapist()->for($user)->create([
        'subscription_ends_at' => now()->addDays(45),
    ]);

    $plan = SubscriptionPlan::factory()->create(['name' => 'Cancel Me Plan']);

    $subscription = Subscription::factory()->create([
        'therapist_id' => $user->id,
        'plan_id' => $plan->id,
        'duration' => 3,
        'total_price' => 120.00,
    ]);

    $newEndsAt = app(TherapistSubscriptionCancellationService::class)->cancelForTherapist(
        new CancelTherapistSubscriptionData((int) $user->id),
    );

    $subscription->refresh();
    $profile->refresh();

    $validityDay = AddValidityDay::query()->where('therapist_id', $user->id)->first();
    $subscriptionCount = Subscription::query()->where('therapist_id', $user->id)->count();

    expect($subscription->cancelled_at)->not->toBeNull()
        ->and($validityDay->source)->toBe(AddValidityDaySource::CancellationGrace)
        ->and($subscription->status)->toBe(SubscriptionStatus::Cancelled)
        ->and($newEndsAt->toDateTimeString())->toBe(now()->addDays(7)->toDateTimeString())
        ->and($profile->subscription_ends_at?->toDateTimeString())->toBe(now()->addDays(7)->toDateTimeString())
        ->and($validityDay)->not->toBeNull()
        ->and($validityDay?->days)->toBe(TherapistSubscriptionCancellationService::CANCELLATION_GRACE_DAYS)
        ->and((int) $validityDay?->therapist_profile_id)->toBe((int) $profile->id)
        ->and($validityDay?->notes)->toContain('Cancellation grace period')
        ->and($validityDay?->from_date?->toDateTimeString())->toBe(now()->toDateTimeString())
        ->and($validityDay?->to_date?->toDateTimeString())->toBe(now()->addDays(7)->toDateTimeString())
        ->and($subscriptionCount)->toBe(1);

    Carbon::setTestNow();
});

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

    $validityDay = AddValidityDay::query()->where('therapist_id', $user->id)->first();

    expect($planSubscription->cancelled_at)->not->toBeNull()
        ->and($planSubscription->status)->toBe(SubscriptionStatus::Cancelled)
        ->and($profile->refresh()->subscription_ends_at?->toDateTimeString())->toBe(now()->addDays(7)->toDateTimeString())
        ->and($validityDay)->not->toBeNull()
        ->and($validityDay?->days)->toBe(7)
        ->and(Subscription::query()->where('therapist_id', $user->id)->count())->toBe(2);

    Carbon::setTestNow();
});
