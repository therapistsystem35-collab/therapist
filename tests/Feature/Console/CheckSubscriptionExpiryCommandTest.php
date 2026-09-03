<?php

declare(strict_types=1);

use App\Console\Commands\CheckSubscriptionExpiryCommand;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Subscriptions\Enums\SubscriptionStatus;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\System_Loggings\Models\AuditLog;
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

    $audit = AuditLog::query()
        ->where('action', 'subscription.expired_by_scheduler')
        ->where('entity_type', $subscription->getMorphClass())
        ->where('entity_id', $subscription->id)
        ->first();

    expect($audit)->not->toBeNull()
        ->and($audit->user_id)->toBeNull()
        ->and($audit->new_values)->toMatchArray([
            'therapist_user_id' => (int) $user->id,
            'plan_id' => (int) $plan->id,
            'subscription_id' => (int) $subscription->id,
        ]);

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

it('notifies admin to renew plan when subscription expires in 7 days', function (): void {
    Carbon::setTestNow('2026-07-04 12:00:00');

    $admin = User::factory()->admin()->create();
    $user = User::factory()->therapist()->create([
        'first_name' => 'Sam',
        'last_name' => 'Therapist',
    ]);
    TherapistProfile::factory()->physicalTherapist()->for($user)->create([
        'subscription_ends_at' => now()->addDays(7),
    ]);

    $this->artisan(CheckSubscriptionExpiryCommand::class)->assertSuccessful();

    $adminNotification = Notification::query()
        ->where('to_user_id', $admin->id)
        ->where('type', 'subscription_expiry_7d')
        ->first();

    expect($adminNotification)->not->toBeNull()
        ->and($adminNotification->title)->toBe('Therapist Should Renew Plan')
        ->and($adminNotification->message)->toContain('Sam Therapist should renew their subscription plan');

    Carbon::setTestNow();
});

it('uses the actual remaining day count in 7-day window notifications', function (): void {
    Carbon::setTestNow('2026-07-04 12:00:00');

    $admin = User::factory()->admin()->create();
    $user = User::factory()->therapist()->create([
        'first_name' => 'Sam',
        'last_name' => 'Therapist',
    ]);
    TherapistProfile::factory()->physicalTherapist()->for($user)->create([
        'subscription_ends_at' => now()->addDays(5),
    ]);

    $this->artisan(CheckSubscriptionExpiryCommand::class)->assertSuccessful();

    $therapistNotification = Notification::query()
        ->where('to_user_id', $user->id)
        ->where('type', 'subscription_expiry_7d')
        ->first();

    $adminNotification = Notification::query()
        ->where('to_user_id', $admin->id)
        ->where('type', 'subscription_expiry_7d')
        ->first();

    expect($therapistNotification)->not->toBeNull()
        ->and($therapistNotification->title)->toBe('Subscription Expiring in 5 Days')
        ->and($therapistNotification->message)->toBe('Your subscription expires in 5 days on 2026-07-09.')
        ->and($adminNotification)->not->toBeNull()
        ->and($adminNotification->message)->toContain('expires in 5 days on 2026-07-09')
        ->and($adminNotification->message)->not->toContain('7 days');

    Carbon::setTestNow();
});

it('sends separate admin renewal reminders for each expiring therapist', function (): void {
    Carbon::setTestNow('2026-07-04 12:00:00');

    $admin = User::factory()->admin()->create();

    $firstUser = User::factory()->therapist()->create(['first_name' => 'Alice', 'last_name' => 'One']);
    TherapistProfile::factory()->physicalTherapist()->for($firstUser)->create([
        'subscription_ends_at' => now()->addDays(7),
    ]);

    $secondUser = User::factory()->therapist()->create(['first_name' => 'Bob', 'last_name' => 'Two']);
    TherapistProfile::factory()->physicalTherapist()->for($secondUser)->create([
        'subscription_ends_at' => now()->addDays(6),
    ]);

    $this->artisan(CheckSubscriptionExpiryCommand::class)->assertSuccessful();

    expect(Notification::query()
        ->where('to_user_id', $admin->id)
        ->where('type', 'subscription_expiry_7d')
        ->count())->toBe(2);

    Carbon::setTestNow();
});
