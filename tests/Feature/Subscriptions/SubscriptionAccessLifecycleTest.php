<?php

declare(strict_types=1);

use App\Domains\Subscriptions\DTO\AssignManualDaysSubscriptionData;
use App\Domains\Subscriptions\DTO\AssignPlanSubscriptionData;
use App\Domains\Subscriptions\Enums\SubscriptionStatus;
use App\Domains\Subscriptions\Models\AddValidityDay;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Services\TherapistSubscriptionAssignmentService;
use App\Domains\Subscriptions\Support\TherapistSubscriptionGuard;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;

afterEach(function (): void {
    Carbon::setTestNow();
});

/**
 * @param  array<string, mixed>  $planState
 * @return array{0: User, 1: TherapistProfile, 2: Subscription}
 */
function lifecycleTherapist(string $endsAt, array $planState = [], string $planSubscriptionCreatedAt = '2026-07-01 09:00:00'): array
{
    $user = User::factory()->therapist()->create(['is_active' => true]);
    $profile = TherapistProfile::factory()->physicalTherapist()->for($user)->create([
        'subscription_ends_at' => Carbon::parse($endsAt),
    ]);
    $subscription = Subscription::factory()->create([
        'therapist_id' => $user->id,
        'plan_id' => SubscriptionPlan::factory()->create($planState)->id,
        'created_at' => Carbon::parse($planSubscriptionCreatedAt),
    ]);

    return [$user, $profile, $subscription];
}

/** Fresh instance every call: the guard caches the therapist profile on the user model. */
function lifecycleActAs(User $user): void
{
    test()->actingAs(User::query()->findOrFail($user->id));
}

/** Every subscription job the scheduler runs, read from the schedule so a new one is covered too. */
function lifecycleScheduledSubscriptionCommands(): array
{
    return collect(app(Schedule::class)->events())
        ->map(fn ($event): string => (string) preg_replace('/^.*artisan\S*\s+/', '', (string) $event->command))
        ->filter(fn (string $command): bool => str_contains($command, 'subscription') || str_contains($command, 'addon'))
        ->values()
        ->all();
}

/** Runs those jobs as if on the given day. */
function lifecycleRunScheduledJobs(string $date): void
{
    Queue::fake();
    Carbon::setTestNow("{$date} 08:00:00");

    foreach (lifecycleScheduledSubscriptionCommands() as $command) {
        test()->artisan($command)->assertSuccessful();
    }
}

it('schedules no job that extends a subscription', function (): void {
    expect(lifecycleScheduledSubscriptionCommands())->toEqualCanonicalizing([
        'theralink:check-subscription-expiry',
        'theralink:process-addon-expiry',
        'theralink:send-subscription-expiry-whatsapp',
    ]);
});

it('leaves the end date alone on D-1 and ends access at D+3', function (): void {
    User::factory()->admin()->create();
    [$user, $profile] = lifecycleTherapist('2026-07-05 12:00:00');

    foreach (['2026-07-04', '2026-07-05', '2026-07-06', '2026-07-08'] as $date) {
        lifecycleRunScheduledJobs($date);

        expect($profile->refresh()->subscription_ends_at->toDateTimeString())->toBe('2026-07-05 12:00:00', "moved on {$date}");
    }

    Carbon::setTestNow('2026-07-08 12:00:00');
    expect(TherapistSubscriptionGuard::isLockedOut(User::query()->findOrFail($user->id)))->toBeFalse();
    lifecycleActAs($user);
    $this->get('/physio-dashboard')->assertOk();

    Carbon::setTestNow('2026-07-08 12:00:01');
    expect(TherapistSubscriptionGuard::isLockedOut(User::query()->findOrFail($user->id)))->toBeTrue();
    lifecycleActAs($user);
    config(['theralink.react_preview' => false]);
    $this->get('/physio-dashboard')->assertOk();
    $this->postJson('/api/physio/exercises', [])->assertForbidden();
    $this->get('/physio-dashboard/settings')->assertOk();
    $this->get('/physio-dashboard/subscription')->assertOk();

    expect(AddValidityDay::query()->where('therapist_id', $user->id)->count())->toBe(0)
        ->and(Subscription::query()->where('therapist_id', $user->id)->whereNotNull('plan_id')->value('status'))
        ->toBe(SubscriptionStatus::Expired);
});

it('reads but does not write json api data once the grace is over', function (): void {
    Carbon::setTestNow('2026-07-20 12:00:00');

    [$user] = lifecycleTherapist('2026-07-05 12:00:00');
    lifecycleActAs($user);

    $this->getJson(route('api.physio.exercises.index'))->assertOk();
    $this->postJson('/api/physio/exercises', [])->assertForbidden();
});

it('restores access after a locked therapist subscribes', function (): void {
    Carbon::setTestNow('2026-07-20 12:00:00');

    [$user, $profile] = lifecycleTherapist('2026-07-05 12:00:00');
    lifecycleActAs($user);
    $this->get('/physio-dashboard')->assertOk();
    $this->postJson('/api/physio/exercises', [])->assertForbidden();

    $plan = SubscriptionPlan::factory()->create(['has_1_month' => true, 'is_active' => true]);
    app(TherapistSubscriptionAssignmentService::class)->assignPlan(new AssignPlanSubscriptionData(
        therapistProfileId: (int) $profile->id,
        therapistUserId: (int) $user->id,
        planId: (int) $plan->id,
        durationMonths: 1,
    ));

    lifecycleActAs($user);
    $this->get('/physio-dashboard')->assertOk();
});

it('restores access when an admin adds manual days to a locked therapist', function (): void {
    Carbon::setTestNow('2026-07-20 12:00:00');

    [$user, $profile] = lifecycleTherapist('2026-07-05 12:00:00');

    lifecycleActAs($user);
    $this->get('/physio-dashboard')->assertOk();
    $this->postJson('/api/physio/exercises', [])->assertForbidden();

    app(TherapistSubscriptionAssignmentService::class)->assignManualDays(new AssignManualDaysSubscriptionData(
        therapistProfileId: (int) $profile->id,
        therapistUserId: (int) $user->id,
        days: 10,
        notes: 'Admin courtesy',
    ));

    lifecycleActAs($user);
    $this->get('/physio-dashboard')->assertOk();
});
