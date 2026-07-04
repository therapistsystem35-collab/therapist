<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Enums\SubscriptionStatus;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Repositories\SubscriptionRepository;
use App\Domains\Users\Models\User;

it('paginates therapist subscriptions oldest first when order filter is oldest', function (): void {
    $user = User::factory()->therapist()->create();
    $plan = SubscriptionPlan::factory()->create(['name' => 'Order Plan']);

    $first = Subscription::factory()->create([
        'therapist_id' => $user->id,
        'plan_id' => $plan->id,
    ]);

    $second = Subscription::factory()->create([
        'therapist_id' => $user->id,
        'plan_id' => $plan->id,
    ]);

    $repository = app(SubscriptionRepository::class);

    $paginator = $repository->paginateForTherapist(
        (int) $user->id,
        ['order' => 'oldest'],
        10,
    );

    expect($paginator->items()[0]->id)->toBe($first->id)
        ->and($paginator->items()[1]->id)->toBe($second->id);
});

it('filters therapist subscriptions by created date', function (): void {
    $user = User::factory()->therapist()->create();
    $plan = SubscriptionPlan::factory()->create(['name' => 'Date Filter Plan']);

    Subscription::factory()->create([
        'therapist_id' => $user->id,
        'plan_id' => $plan->id,
        'created_at' => now()->subDays(3),
    ]);

    Subscription::factory()->create([
        'therapist_id' => $user->id,
        'plan_id' => $plan->id,
        'created_at' => now()->subDay(),
    ]);

    $repository = app(SubscriptionRepository::class);
    $targetDate = now()->subDays(3)->format('Y-m-d');

    $paginator = $repository->paginateForTherapist(
        (int) $user->id,
        ['date' => $targetDate],
        10,
    );

    expect($paginator->total())->toBe(1)
        ->and($paginator->items()[0]->created_at?->format('Y-m-d'))->toBe($targetDate);
});

it('lists distinct created dates for a therapist newest first', function (): void {
    $user = User::factory()->therapist()->create();
    $otherUser = User::factory()->therapist()->create();
    $plan = SubscriptionPlan::factory()->create(['name' => 'Distinct Dates Plan']);

    Subscription::factory()->create([
        'therapist_id' => $user->id,
        'plan_id' => $plan->id,
        'created_at' => now()->subDays(5),
    ]);

    Subscription::factory()->create([
        'therapist_id' => $user->id,
        'plan_id' => $plan->id,
        'created_at' => now()->subDay(),
    ]);

    Subscription::factory()->create([
        'therapist_id' => $user->id,
        'plan_id' => $plan->id,
        'created_at' => now()->subDay(),
    ]);

    Subscription::factory()->create([
        'therapist_id' => $otherUser->id,
        'plan_id' => $plan->id,
        'created_at' => now(),
    ]);

    $repository = app(SubscriptionRepository::class);
    $dates = $repository->listCreatedDatesForTherapist((int) $user->id);

    expect($dates)->toHaveCount(2)
        ->and($dates[0]['value'])->toBe(now()->subDay()->format('Y-m-d'))
        ->and($dates[1]['value'])->toBe(now()->subDays(5)->format('Y-m-d'));
});

it('finds the latest cancellable plan subscription and ignores cancelled and manual rows', function (): void {
    $user = User::factory()->therapist()->create();
    $plan = SubscriptionPlan::factory()->create(['name' => 'Cancellable Plan']);

    Subscription::factory()->cancelled()->create([
        'therapist_id' => $user->id,
        'plan_id' => $plan->id,
    ]);

    $activePlanSubscription = Subscription::factory()->create([
        'therapist_id' => $user->id,
        'plan_id' => $plan->id,
    ]);

    Subscription::factory()->create([
        'therapist_id' => $user->id,
        'plan_id' => null,
        'plan_json' => [
            'type' => 'manual_extension',
            'days_added' => 2,
        ],
    ]);

    $repository = app(SubscriptionRepository::class);

    expect($repository->findLatestCancellablePlanSubscriptionForTherapist((int) $user->id)?->id)
        ->toBe($activePlanSubscription->id);
});

it('marks a subscription as cancelled', function (): void {
    $user = User::factory()->therapist()->create();
    $plan = SubscriptionPlan::factory()->create(['name' => 'Mark Cancelled Plan']);
    $subscription = Subscription::factory()->create([
        'therapist_id' => $user->id,
        'plan_id' => $plan->id,
    ]);

    $cancelledAt = now()->startOfSecond();

    app(SubscriptionRepository::class)->markCancelled($subscription, $cancelledAt);

    $subscription->refresh();

    expect($subscription->cancelled_at?->toDateTimeString())->toBe($cancelledAt->toDateTimeString())
        ->and($subscription->status)->toBe(SubscriptionStatus::Cancelled);
});

it('marks a subscription as expired idempotently', function (): void {
    $user = User::factory()->therapist()->create();
    $plan = SubscriptionPlan::factory()->create(['name' => 'Expire Plan']);
    $subscription = Subscription::factory()->create([
        'therapist_id' => $user->id,
        'plan_id' => $plan->id,
    ]);

    app(SubscriptionRepository::class)->markExpired($subscription);

    $subscription->refresh();

    expect($subscription->status)->toBe(SubscriptionStatus::Expired);

    app(SubscriptionRepository::class)->markExpired($subscription);

    expect($subscription->refresh()->status)->toBe(SubscriptionStatus::Expired);
});

it('cancels all active rows for a therapist', function (): void {
    $user = User::factory()->therapist()->create();
    $plan = SubscriptionPlan::factory()->create(['name' => 'Bulk Cancel Plan']);

    $first = Subscription::factory()->create([
        'therapist_id' => $user->id,
        'plan_id' => $plan->id,
    ]);

    $second = Subscription::factory()->create([
        'therapist_id' => $user->id,
        'plan_id' => $plan->id,
    ]);

    $alreadyCancelled = Subscription::factory()->cancelled()->create([
        'therapist_id' => $user->id,
        'plan_id' => $plan->id,
    ]);

    $updated = app(SubscriptionRepository::class)->cancelActiveRowsForTherapist((int) $user->id);

    expect($updated)->toBe(2)
        ->and($first->refresh()->status)->toBe(SubscriptionStatus::Cancelled)
        ->and($first->cancelled_at)->not->toBeNull()
        ->and($second->refresh()->status)->toBe(SubscriptionStatus::Cancelled)
        ->and($alreadyCancelled->refresh()->status)->toBe(SubscriptionStatus::Cancelled);
});

it('filters therapist subscriptions by status column', function (): void {
    $user = User::factory()->therapist()->create();
    $plan = SubscriptionPlan::factory()->create(['name' => 'Status Filter Plan']);

    Subscription::factory()->create([
        'therapist_id' => $user->id,
        'plan_id' => $plan->id,
    ]);

    Subscription::factory()->cancelled()->create([
        'therapist_id' => $user->id,
        'plan_id' => $plan->id,
    ]);

    $repository = app(SubscriptionRepository::class);

    expect($repository->paginateForTherapist((int) $user->id, ['status' => 'active'], 10)->total())->toBe(1)
        ->and($repository->paginateForTherapist((int) $user->id, ['status' => 'cancelled'], 10)->total())->toBe(1);
});
