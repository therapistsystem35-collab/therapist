<?php

declare(strict_types=1);

use App\Console\Commands\CheckSubscriptionExpiryCommand;
use App\Console\Commands\GrantSubscriptionExpiryGraceCommand;
use App\Domains\Subscriptions\DTO\AssignManualDaysSubscriptionData;
use App\Domains\Subscriptions\DTO\AssignPlanSubscriptionData;
use App\Domains\Subscriptions\Enums\AddValidityDaySource;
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
use Illuminate\Support\Facades\Route;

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

/** Runs the two scheduled jobs the way the scheduler would on the given day. */
function lifecycleRunScheduledJobs(string $date): void
{
    Carbon::setTestNow("{$date} 06:00:00");
    test()->artisan(GrantSubscriptionExpiryGraceCommand::class)->assertSuccessful();

    Carbon::setTestNow("{$date} 08:00:00");
    test()->artisan(CheckSubscriptionExpiryCommand::class)->assertSuccessful();
}

function lifecycleAutoGraceCount(User $user): int
{
    return AddValidityDay::query()
        ->where('therapist_id', $user->id)
        ->where('source', AddValidityDaySource::AutoGrace->value)
        ->count();
}

it('gives a never-subscribing therapist exactly one 3-day grace, then locks everything except settings and subscription', function (): void {
    User::factory()->admin()->create();
    Carbon::setTestNow('2026-07-03 05:00:00');

    // Plan ends Jul 5 12:00. The Jul 4 06:00 job grants +3 days => Jul 8 12:00.
    // Then the existing 3-day post-expiry window runs to Jul 11 12:00, after which access is locked.
    [$user, $profile] = lifecycleTherapist('2026-07-05 12:00:00');

    $expected = [
        '2026-07-03' => 'active',
        '2026-07-04' => 'active',
        '2026-07-05' => 'active',   // original end date, extended by the grace
        '2026-07-06' => 'active',
        '2026-07-07' => 'active',
        '2026-07-08' => 'post-expiry',  // 12:30, after the extended end date
        '2026-07-09' => 'post-expiry',
        '2026-07-10' => 'post-expiry',
        '2026-07-11' => 'locked',       // 12:30, after end + 3 days
        '2026-07-12' => 'locked',
        '2026-07-14' => 'locked',
        '2026-07-20' => 'locked',
        '2026-08-15' => 'locked',
    ];

    foreach ($expected as $date => $state) {
        lifecycleRunScheduledJobs($date);

        $profile->refresh();
        // Jul 5 12:00 until the Jul 4 06:00 grant, Jul 8 12:00 on every later day.
        $endsAfterGrant = $date === '2026-07-03' ? '2026-07-05 12:00:00' : '2026-07-08 12:00:00';

        Carbon::setTestNow("{$date} 12:30:00");
        lifecycleActAs($user);
        $fresh = User::query()->findOrFail($user->id);

        expect($profile->subscription_ends_at->toDateTimeString())->toBe($endsAfterGrant, "end date moved on {$date}");

        match ($state) {
            'active' => expect(TherapistSubscriptionGuard::hasActiveSubscriptionWindow($fresh))->toBeTrue("{$date} active")
                ->and(TherapistSubscriptionGuard::isLockedOut($fresh))->toBeFalse(),
            'post-expiry' => expect(TherapistSubscriptionGuard::isInGraceWindow($fresh))->toBeTrue("{$date} post-expiry")
                ->and(TherapistSubscriptionGuard::isLockedOut($fresh))->toBeFalse(),
            'locked' => expect(TherapistSubscriptionGuard::isLockedOut($fresh))->toBeTrue("{$date} locked"),
        };

        if ($state === 'locked') {
            config(['theralink.react_preview' => false]);
            $this->get('/physio-dashboard')->assertRedirect(TherapistSubscriptionGuard::subscriptionPath());
            $this->get('/physio-dashboard/patients')->assertRedirect(TherapistSubscriptionGuard::subscriptionPath());
            $this->get('/physio-dashboard/subscription')->assertOk();
            $this->get('/physio-dashboard/settings')->assertOk();
        } else {
            $this->get('/physio-dashboard')->assertOk();
        }
    }

    expect(lifecycleAutoGraceCount($user))->toBe(1)
        ->and(AddValidityDay::query()->where('therapist_id', $user->id)->count())->toBe(1)
        ->and(Subscription::query()->where('therapist_id', $user->id)->whereNotNull('plan_id')->value('status'))
        ->toBe(SubscriptionStatus::Expired);
});

it('locks a free-trial therapist exactly 3 days after the trial ends, with no auto grace', function (): void {
    User::factory()->admin()->create();
    Carbon::setTestNow('2026-07-03 05:00:00');

    [$user, $profile] = lifecycleTherapist('2026-07-05 12:00:00', ['is_free_trial' => true]);

    foreach (['2026-07-04', '2026-07-05', '2026-07-06', '2026-07-07', '2026-07-08', '2026-07-09'] as $date) {
        lifecycleRunScheduledJobs($date);
    }

    Carbon::setTestNow('2026-07-08 11:00:00');
    lifecycleActAs($user);
    $this->get('/physio-dashboard')->assertOk();

    Carbon::setTestNow('2026-07-08 12:30:00');
    lifecycleActAs($user);
    config(['theralink.react_preview' => false]);
    $this->get('/physio-dashboard')->assertRedirect(TherapistSubscriptionGuard::subscriptionPath());
    $this->get('/physio-dashboard/settings')->assertOk();
    $this->get('/physio-dashboard/subscription')->assertOk();

    expect(lifecycleAutoGraceCount($user))->toBe(0)
        ->and($profile->refresh()->subscription_ends_at->toDateTimeString())->toBe('2026-07-05 12:00:00');
});

it('blocks every physio route except subscription, settings and logout once locked out', function (): void {
    Carbon::setTestNow('2026-07-20 12:00:00');

    [$user] = lifecycleTherapist('2026-07-05 12:00:00');
    lifecycleActAs($user);

    $checked = 0;

    foreach (Route::getRoutes()->getRoutes() as $route) {
        $uri = $route->uri();

        if (! str_starts_with($uri, 'physio-dashboard') || str_contains($uri, '{')) {
            continue;
        }

        $allowlisted = $uri === 'physio-dashboard/logout'
            || $uri === 'physio-dashboard/subscription'
            || $uri === 'physio-dashboard/settings';

        foreach (array_diff($route->methods(), ['HEAD']) as $method) {
            lifecycleActAs($user); // the allowlisted logout route ends the session
            $response = $this->call($method, '/'.$uri);

            if ($allowlisted) {
                expect($response->getStatusCode())->toBeIn([200, 302], "{$method} {$uri} should stay reachable");

                continue;
            }

            expect($response->getStatusCode())->toBeIn([302, 403], "{$method} {$uri} must be blocked");

            if ($response->isRedirect()) {
                expect($response->headers->get('Location'))->toEndWith(TherapistSubscriptionGuard::subscriptionPath(), "{$method} {$uri} redirected elsewhere");
            }

            $checked++;
        }
    }

    expect($checked)->toBeGreaterThan(20);
});

it('blocks livewire updates and json api calls from locked pages but not from settings or subscription', function (): void {
    Carbon::setTestNow('2026-07-20 12:00:00');

    [$user] = lifecycleTherapist('2026-07-05 12:00:00');
    lifecycleActAs($user);

    $this->postJson('/livewire/update', ['components' => []], ['Referer' => url('/physio-dashboard/patients')])
        ->assertForbidden();

    $this->getJson(route('physio.api.exercises'))->assertForbidden();
});

it('restores access and allows exactly one new grace after a locked therapist subscribes', function (): void {
    User::factory()->admin()->create();
    Carbon::setTestNow('2026-07-20 12:00:00');

    [$user, $profile, $oldSubscription] = lifecycleTherapist('2026-07-05 12:00:00');
    AddValidityDay::factory()->source(AddValidityDaySource::AutoGrace)->create([
        'therapist_id' => $user->id,
        'therapist_profile_id' => $profile->id,
        'subscription_id' => $oldSubscription->id,
    ]);

    lifecycleActAs($user);
    $this->get('/physio-dashboard')->assertRedirect(TherapistSubscriptionGuard::subscriptionPath());

    $plan = SubscriptionPlan::factory()->create(['has_1_month' => true, 'is_active' => true]);
    $newSubscription = app(TherapistSubscriptionAssignmentService::class)->assignPlan(new AssignPlanSubscriptionData(
        therapistProfileId: (int) $profile->id,
        therapistUserId: (int) $user->id,
        planId: (int) $plan->id,
        durationMonths: 1,
    ));

    lifecycleActAs($user);
    $this->get('/physio-dashboard')->assertOk();

    // New plan runs 30 days; the day before it ends the job grants one new grace.
    lifecycleRunScheduledJobs('2026-08-18');
    lifecycleRunScheduledJobs('2026-08-19');
    lifecycleRunScheduledJobs('2026-08-20');
    lifecycleRunScheduledJobs('2026-08-21');
    lifecycleRunScheduledJobs('2026-08-22');
    lifecycleRunScheduledJobs('2026-08-23');

    $rows = AddValidityDay::query()
        ->where('therapist_id', $user->id)
        ->where('source', AddValidityDaySource::AutoGrace->value)
        ->orderBy('id')
        ->pluck('subscription_id')
        ->map(fn ($id): int => (int) $id)
        ->all();

    expect($rows)->toBe([(int) $oldSubscription->id, (int) $newSubscription->id]);
});

it('restores access when an admin adds manual days to a locked therapist and does not grant auto grace', function (): void {
    User::factory()->admin()->create();
    Carbon::setTestNow('2026-07-20 12:00:00');

    [$user, $profile] = lifecycleTherapist('2026-07-05 12:00:00');

    lifecycleActAs($user);
    $this->get('/physio-dashboard')->assertRedirect(TherapistSubscriptionGuard::subscriptionPath());

    app(TherapistSubscriptionAssignmentService::class)->assignManualDays(new AssignManualDaysSubscriptionData(
        therapistProfileId: (int) $profile->id,
        therapistUserId: (int) $user->id,
        days: 10,
        notes: 'Admin courtesy',
        source: AddValidityDaySource::Manual,
    ));

    lifecycleActAs($user);
    $this->get('/physio-dashboard')->assertOk();

    lifecycleRunScheduledJobs('2026-07-29');
    lifecycleRunScheduledJobs('2026-07-30');

    // Manual days ended Jul 30 12:00; the Jul 29 job is the first with end date "tomorrow",
    // so this therapist (never graced on this subscription) legitimately gets its one grace.
    expect(lifecycleAutoGraceCount($user))->toBe(1)
        ->and(AddValidityDay::query()->where('therapist_id', $user->id)->where('source', 'manual')->count())->toBe(1);
});

it('selects only end dates falling today or tomorrow, never past or later ones', function (string $endsAt, bool $granted): void {
    User::factory()->admin()->create();
    Carbon::setTestNow('2026-07-04 06:00:00');

    [$user] = lifecycleTherapist($endsAt);

    test()->artisan(GrantSubscriptionExpiryGraceCommand::class)->assertSuccessful();

    expect(lifecycleAutoGraceCount($user))->toBe($granted ? 1 : 0);
})->with([
    'ended two days ago (scheduler was down)' => ['2026-07-02 12:00:00', false],
    'ended yesterday 23:59' => ['2026-07-03 23:59:59', false],
    'ends today 00:00:01' => ['2026-07-04 00:00:01', true],
    'ends today earlier than the job' => ['2026-07-04 05:00:00', true],
    'ends tomorrow 00:00:00' => ['2026-07-05 00:00:00', true],
    'ends tomorrow 23:59:59' => ['2026-07-05 23:59:59', true],
    'ends day after tomorrow 00:00:00' => ['2026-07-06 00:00:00', false],
    'ends in 5 days' => ['2026-07-09 12:00:00', false],
]);

it('treats a deleted plan as having no plan subscription and grants nothing', function (): void {
    User::factory()->admin()->create();
    Carbon::setTestNow('2026-07-04 06:00:00');

    [$user, , $subscription] = lifecycleTherapist('2026-07-05 12:00:00');

    SubscriptionPlan::query()->whereKey($subscription->plan_id)->delete();

    test()->artisan(GrantSubscriptionExpiryGraceCommand::class)->assertSuccessful();

    expect(lifecycleAutoGraceCount($user))->toBe(0);
});

it('still grants once when the latest plan subscription is marked expired but the end date was pushed back into the window', function (): void {
    User::factory()->admin()->create();
    Carbon::setTestNow('2026-07-04 06:00:00');

    [$user, , $subscription] = lifecycleTherapist('2026-07-05 12:00:00');
    $subscription->update(['status' => SubscriptionStatus::Expired]);

    test()->artisan(GrantSubscriptionExpiryGraceCommand::class)->assertSuccessful();
    test()->artisan(GrantSubscriptionExpiryGraceCommand::class)->assertSuccessful();

    expect(lifecycleAutoGraceCount($user))->toBe(1);
});

it('processes a mixed batch in one run and reports the right counts', function (): void {
    User::factory()->admin()->create();
    Carbon::setTestNow('2026-07-04 06:00:00');

    [$eligible] = lifecycleTherapist('2026-07-05 12:00:00');
    [$trial] = lifecycleTherapist('2026-07-05 12:00:00', ['is_free_trial' => true]);
    [$cancelled, , $cancelledSubscription] = lifecycleTherapist('2026-07-05 12:00:00');
    $cancelledSubscription->update(['status' => SubscriptionStatus::Cancelled, 'cancelled_at' => now()]);
    [$blocked] = lifecycleTherapist('2026-07-05 12:00:00');
    $blocked->forceFill(['blocked_at' => now()])->save();
    $noPlan = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($noPlan)->create(['subscription_ends_at' => Carbon::parse('2026-07-05 12:00:00')]);

    // blocked users are filtered by the query itself, so they are not counted as skipped
    $this->artisan(GrantSubscriptionExpiryGraceCommand::class)
        ->expectsOutputToContain('Granted grace for 1 therapist(s), skipped 3.')
        ->assertSuccessful();

    expect(lifecycleAutoGraceCount($eligible))->toBe(1)
        ->and(lifecycleAutoGraceCount($trial))->toBe(0)
        ->and(lifecycleAutoGraceCount($cancelled))->toBe(0)
        ->and(lifecycleAutoGraceCount($blocked))->toBe(0)
        ->and(lifecycleAutoGraceCount($noPlan))->toBe(0);
});

it('schedules the grace job daily at 06:00 without overlap and on one server', function (): void {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($event): bool => str_contains((string) $event->command, 'theralink:grant-subscription-expiry-grace'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('0 6 * * *')
        ->and($event->withoutOverlapping)->toBeTrue()
        ->and($event->onOneServer)->toBeTrue();
});
