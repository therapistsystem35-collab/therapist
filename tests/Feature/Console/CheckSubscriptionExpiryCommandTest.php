<?php

declare(strict_types=1);

use App\Console\Commands\CheckSubscriptionExpiryCommand;
use App\Domains\Subscriptions\Enums\SubscriptionStatus;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Carbon;

it('marks the latest plan subscription expired when the profile end date has passed', function (): void {
    Carbon::setTestNow('2026-07-04 12:00:00');

    User::factory()->admin()->create();
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create([
        'subscription_ends_at' => now()->subDay(),
    ]);

    $plan = SubscriptionPlan::factory()->create(['name' => 'Expired Plan']);

    $subscription = Subscription::factory()->create([
        'therapist_id' => $user->id,
        'plan_id' => $plan->id,
    ]);

    $this->artisan(CheckSubscriptionExpiryCommand::class)->assertSuccessful();

    expect($subscription->refresh()->status)->toBe(SubscriptionStatus::Expired);

    Carbon::setTestNow();
});

it('does not mark active subscriptions that are still within the profile end date', function (): void {
    Carbon::setTestNow('2026-07-04 12:00:00');

    User::factory()->admin()->create();
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create([
        'subscription_ends_at' => now()->addDays(20),
    ]);

    $plan = SubscriptionPlan::factory()->create(['name' => 'Still Active Plan']);

    $subscription = Subscription::factory()->create([
        'therapist_id' => $user->id,
        'plan_id' => $plan->id,
    ]);

    $this->artisan(CheckSubscriptionExpiryCommand::class)->assertSuccessful();

    expect($subscription->refresh()->status)->toBe(SubscriptionStatus::Active);

    Carbon::setTestNow();
});
