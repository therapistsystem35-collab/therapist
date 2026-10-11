<?php

declare(strict_types=1);

use App\Console\Commands\GrantSubscriptionExpiryGraceCommand;
use App\Domains\Notifications\Enums\System\SystemNotificationType;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Subscriptions\DTO\AssignManualDaysSubscriptionData;
use App\Domains\Subscriptions\Enums\AddValidityDaySource;
use App\Domains\Subscriptions\Models\AddValidityDay;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Services\SubscriptionExpiryService;
use App\Domains\Subscriptions\Services\TherapistSubscriptionAssignmentService;
use App\Domains\Subscriptions\Support\SubscriptionDurationCalculator;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

afterEach(function (): void {
    Carbon::setTestNow();
});

/**
 * A therapist whose latest plan subscription is a paid, active plan.
 *
 * @param  array<string, mixed>  $planState
 * @param  array<string, mixed>  $subscriptionState
 * @return array{0: User, 1: TherapistProfile, 2: Subscription}
 */
function graceTherapist(string|Carbon $endsAt, array $planState = [], array $subscriptionState = []): array
{
    $user = User::factory()->therapist()->create();
    $profile = TherapistProfile::factory()->physicalTherapist()->for($user)->create([
        'subscription_ends_at' => $endsAt,
    ]);
    $plan = SubscriptionPlan::factory()->create($planState);
    $subscription = Subscription::factory()->create(array_merge([
        'therapist_id' => $user->id,
        'plan_id' => $plan->id,
    ], $subscriptionState));

    return [$user, $profile, $subscription];
}

function runGraceCommand(): void
{
    test()->artisan(GrantSubscriptionExpiryGraceCommand::class)->assertSuccessful();
}

function autoGraceRows(User $user): Illuminate\Database\Eloquent\Collection
{
    return AddValidityDay::query()
        ->where('therapist_id', $user->id)
        ->where('source', AddValidityDaySource::AutoGrace->value)
        ->get();
}

function graceNotificationCount(User $user): int
{
    return Notification::query()
        ->where('to_user_id', $user->id)
        ->where('type', SystemNotificationType::SUB_RENEWAL_GRACE->value)
        ->count();
}

it('grants 3 grace days once when the plan subscription expires tomorrow', function (): void {
    Carbon::setTestNow('2026-07-04 12:00:00');

    $admin = User::factory()->admin()->create();
    [$user, $profile, $subscription] = graceTherapist(now()->addDay());

    $expectedEndsAt = SubscriptionDurationCalculator::extensionBase($profile->subscription_ends_at)
        ->addDays(SubscriptionExpiryService::GRACE_DAYS);

    runGraceCommand();

    $profile->refresh();
    $row = AddValidityDay::query()->where('therapist_id', $user->id)->sole();
    $notification = Notification::query()
        ->where('to_user_id', $user->id)
        ->where('type', SystemNotificationType::SUB_RENEWAL_GRACE->value)
        ->first();
    $adminNotification = Notification::query()
        ->where('to_user_id', $admin->id)
        ->where('type', SystemNotificationType::SUB_RENEWAL_GRACE->value)
        ->first();

    expect($profile->subscription_ends_at?->toDateTimeString())->toBe($expectedEndsAt->toDateTimeString())
        ->and($row->days)->toBe(SubscriptionExpiryService::GRACE_DAYS)
        ->and($row->source)->toBe(AddValidityDaySource::AutoGrace)
        ->and((int) $row->subscription_id)->toBe((int) $subscription->id)
        ->and($notification)->not->toBeNull()
        ->and((int) $notification->from_user_id)->toBe((int) $admin->id)
        ->and($notification->title)->toBe('Subscription Expiring Tomorrow')
        ->and($adminNotification)->not->toBeNull()
        ->and($adminNotification->title)->toBe('Therapist Should Renew Plan');
});

it('grants 3 grace days and notifies when the plan subscription expires today', function (): void {
    Carbon::setTestNow('2026-07-04 12:00:00');

    $admin = User::factory()->admin()->create();
    [$user, $profile] = graceTherapist(now());

    $expectedEndsAt = SubscriptionDurationCalculator::extensionBase($profile->subscription_ends_at)
        ->addDays(SubscriptionExpiryService::GRACE_DAYS);

    runGraceCommand();

    $profile->refresh();

    expect($profile->subscription_ends_at?->toDateTimeString())->toBe($expectedEndsAt->toDateTimeString())
        ->and(autoGraceRows($user))->toHaveCount(1)
        ->and(Notification::query()
            ->where('to_user_id', $user->id)
            ->where('type', SystemNotificationType::SUB_RENEWAL_GRACE->value)
            ->value('title'))->toBe('Subscription Expiring Today')
        ->and(Notification::query()
            ->where('to_user_id', $admin->id)
            ->where('type', SystemNotificationType::SUB_RENEWAL_GRACE->value)
            ->exists())->toBeTrue();
});

it('skips therapists whose subscription is not expiring today or tomorrow', function (): void {
    Carbon::setTestNow('2026-07-04 12:00:00');

    User::factory()->admin()->create();
    [$user] = graceTherapist(now()->addDays(5));

    runGraceCommand();

    expect(AddValidityDay::query()->where('therapist_id', $user->id)->count())->toBe(0)
        ->and(Notification::query()->where('to_user_id', $user->id)->count())->toBe(0);
});

it('does not grant grace twice when the command runs again the same day', function (): void {
    Carbon::setTestNow('2026-07-04 12:00:00');

    User::factory()->admin()->create();
    [$user] = graceTherapist(now()->addDay());

    runGraceCommand();
    runGraceCommand();

    expect(autoGraceRows($user))->toHaveCount(1)
        ->and(graceNotificationCount($user))->toBe(1);
});

it('does not grant again when the extended end date comes back into the window 3 days later', function (): void {
    Carbon::setTestNow('2026-07-04 12:00:00');

    User::factory()->admin()->create();
    [$user, $profile] = graceTherapist(now()->addDay());

    runGraceCommand();

    $profile->refresh();
    $endsAfterGrace = $profile->subscription_ends_at->toDateTimeString();

    // The extended end date (Jul 8) is "tomorrow" on Jul 7: the production loop trigger.
    Carbon::setTestNow('2026-07-07 12:00:00');
    runGraceCommand();

    $profile->refresh();

    expect(autoGraceRows($user))->toHaveCount(1)
        ->and($profile->subscription_ends_at->toDateTimeString())->toBe($endsAfterGrace)
        ->and(graceNotificationCount($user))->toBe(1);
});

it('grants exactly once when the command runs daily for 15 days', function (): void {
    $start = Carbon::parse('2026-07-04 12:00:00');
    Carbon::setTestNow($start);

    User::factory()->admin()->create();
    [$user] = graceTherapist($start->copy()->addDay());

    foreach (range(0, 14) as $offset) {
        Carbon::setTestNow($start->copy()->addDays($offset));
        runGraceCommand();
    }

    expect(autoGraceRows($user))->toHaveCount(1)
        ->and(AddValidityDay::query()->where('therapist_id', $user->id)->count())->toBe(1)
        ->and(graceNotificationCount($user))->toBe(1);
});

it('is not blocked by a manual validity row, even one with identical note text', function (): void {
    Carbon::setTestNow('2026-07-04 12:00:00');

    User::factory()->admin()->create();
    [$user, , $subscription] = graceTherapist(now()->addDay());

    AddValidityDay::factory()->source(AddValidityDaySource::Manual)->create([
        'therapist_id' => $user->id,
        'subscription_id' => $subscription->id,
        'notes' => SubscriptionExpiryService::GRACE_NOTES,
    ]);

    runGraceCommand();

    expect(autoGraceRows($user))->toHaveCount(1)
        ->and(AddValidityDay::query()->where('therapist_id', $user->id)->count())->toBe(2);
});

it('does not count a manual add days after the grace as a grace and does not trigger another', function (): void {
    Carbon::setTestNow('2026-07-04 12:00:00');

    User::factory()->admin()->create();
    [$user, $profile] = graceTherapist(now()->addDay());

    runGraceCommand();

    app(TherapistSubscriptionAssignmentService::class)->assignManualDays(new AssignManualDaysSubscriptionData(
        therapistProfileId: (int) $profile->id,
        therapistUserId: (int) $user->id,
        days: 3,
        notes: 'Admin courtesy',
        source: AddValidityDaySource::Manual,
    ));

    $profile->refresh();
    $endsAfterManual = $profile->subscription_ends_at->toDateTimeString();

    // Manual days moved the end to Jul 11; Jul 10 is when it is "tomorrow".
    Carbon::setTestNow('2026-07-10 12:00:00');
    runGraceCommand();

    $profile->refresh();

    expect(autoGraceRows($user))->toHaveCount(1)
        ->and(AddValidityDay::query()->where('therapist_id', $user->id)->where('source', 'manual')->count())->toBe(1)
        ->and($profile->subscription_ends_at->toDateTimeString())->toBe($endsAfterManual);
});

it('is not blocked by a referral gift row on the same subscription', function (): void {
    Carbon::setTestNow('2026-07-04 12:00:00');

    User::factory()->admin()->create();
    [$user, , $subscription] = graceTherapist(now()->addDay());

    AddValidityDay::factory()->source(AddValidityDaySource::ReferralGift)->create([
        'therapist_id' => $user->id,
        'subscription_id' => $subscription->id,
        'notes' => 'Referral gift: friend subscribed',
    ]);

    runGraceCommand();

    expect(autoGraceRows($user))->toHaveCount(1);
});

it('allows exactly one new grace after a new plan subscription', function (): void {
    Carbon::setTestNow('2026-07-04 12:00:00');

    User::factory()->admin()->create();
    [$user, $profile, $firstSubscription] = graceTherapist(now()->addDay());

    runGraceCommand();

    // Renewal: a new plan subscription replaces the old one and resets the end date.
    Carbon::setTestNow('2026-07-06 12:00:00');
    $secondPlan = SubscriptionPlan::factory()->create();
    Subscription::query()->where('therapist_id', $user->id)->update(['status' => 'cancelled']);
    $secondSubscription = Subscription::factory()->create([
        'therapist_id' => $user->id,
        'plan_id' => $secondPlan->id,
    ]);
    $profile->update(['subscription_ends_at' => Carbon::parse('2026-07-20 12:00:00')]);

    Carbon::setTestNow('2026-07-19 12:00:00');
    runGraceCommand();

    expect(autoGraceRows($user))->toHaveCount(2);

    // The second grace moved the end to Jul 23, back in the window on Jul 22.
    Carbon::setTestNow('2026-07-22 12:00:00');
    runGraceCommand();

    $subscriptionIds = autoGraceRows($user)->pluck('subscription_id')->map(fn ($id): int => (int) $id)->sort()->values()->all();

    expect($subscriptionIds)->toBe([(int) $firstSubscription->id, (int) $secondSubscription->id]);
});

it('grants nothing to ineligible therapists', function (string $case): void {
    Carbon::setTestNow('2026-07-04 12:00:00');

    User::factory()->admin()->create();

    switch ($case) {
        case 'free trial plan':
            [$user, $profile] = graceTherapist(now()->addDay(), ['is_free_trial' => true]);
            break;
        case 'cancelled plan subscription':
            [$user, $profile] = graceTherapist(now()->addDay(), [], ['status' => 'cancelled', 'cancelled_at' => now()]);
            break;
        case 'no plan subscription':
            $user = User::factory()->therapist()->create();
            $profile = TherapistProfile::factory()->physicalTherapist()->for($user)->create([
                'subscription_ends_at' => now()->addDay(),
            ]);
            // Manual-days-only history: a subscription row with no plan.
            Subscription::factory()->create(['therapist_id' => $user->id, 'plan_id' => null]);
            break;
        case 'blocked user':
            [$user, $profile] = graceTherapist(now()->addDay());
            $user->forceFill(['blocked_at' => now()])->save();
            break;
    }

    $endsAt = $profile->subscription_ends_at->toDateTimeString();

    runGraceCommand();

    $profile->refresh();

    expect(AddValidityDay::query()->where('therapist_id', $user->id)->count())->toBe(0)
        ->and($profile->subscription_ends_at->toDateTimeString())->toBe($endsAt)
        ->and(graceNotificationCount($user))->toBe(0);
})->with([
    'free trial plan',
    'cancelled plan subscription',
    'no plan subscription',
    'blocked user',
]);

it('skips cleanly when a concurrent run wins the unique index between check and write', function (): void {
    Carbon::setTestNow('2026-07-04 12:00:00');

    User::factory()->admin()->create();
    [$user, $profile, $subscription] = graceTherapist(now()->addDay());
    $endsAt = $profile->subscription_ends_at->toDateTimeString();
    $beforeSubscriptions = Subscription::query()->where('therapist_id', $user->id)->count();

    // Simulates another scheduler host inserting the grace row after our "already granted?" check.
    AddValidityDay::creating(function (AddValidityDay $row) use ($subscription): void {
        if ($row->source === AddValidityDaySource::AutoGrace) {
            DB::table('add_validity_days')->insert([
                'therapist_id' => $row->therapist_id,
                'therapist_profile_id' => $row->therapist_profile_id,
                'subscription_id' => $subscription->id,
                'days' => 3,
                'source' => 'auto_grace',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    });

    $this->artisan(GrantSubscriptionExpiryGraceCommand::class)
        ->expectsOutputToContain('skipped 1')
        ->assertSuccessful();

    $profile->refresh();

    expect($profile->subscription_ends_at->toDateTimeString())->toBe($endsAt)
        ->and(Subscription::query()->where('therapist_id', $user->id)->count())->toBe($beforeSubscriptions)
        ->and(graceNotificationCount($user))->toBe(0);
});

it('enforces auto grace uniqueness per therapist and subscription in the database only', function (): void {
    [$user, , $subscription] = graceTherapist(now()->addDays(30));

    $make = fn (AddValidityDaySource $source, ?int $subscriptionId) => AddValidityDay::factory()->source($source)->create([
        'therapist_id' => $user->id,
        'subscription_id' => $subscriptionId,
    ]);

    $make(AddValidityDaySource::AutoGrace, (int) $subscription->id);

    // Other sources, repeated manual rows and un-keyed auto grace rows are all allowed.
    $make(AddValidityDaySource::Manual, (int) $subscription->id);
    $make(AddValidityDaySource::Manual, (int) $subscription->id);
    $make(AddValidityDaySource::AutoGrace, null);
    $make(AddValidityDaySource::AutoGrace, null);

    expect(fn () => $make(AddValidityDaySource::AutoGrace, (int) $subscription->id))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('backfills source and keys only the earliest looped grace row without changing existing data', function (): void {
    Carbon::setTestNow('2026-10-12 06:00:00');

    $graceNote = SubscriptionExpiryService::GRACE_NOTES;
    $at = static fn (string $date): Carbon => Carbon::parse($date);

    $insertRow = function (User $user, TherapistProfile $profile, string $createdAt, ?string $notes) use ($at): int {
        return (int) DB::table('add_validity_days')->insertGetId([
            'therapist_id' => $user->id,
            'therapist_profile_id' => $profile->id,
            'days' => 3,
            'from_date' => $at($createdAt),
            'to_date' => $at($createdAt)->addDays(3),
            'notes' => $notes,
            'created_at' => $at($createdAt),
            'updated_at' => $at($createdAt),
        ]);
    };

    User::factory()->admin()->create();

    // A: looped therapist. One plan subscription, four auto grace rows (Oct 1, 4, 7, 10).
    [$a, $profileA, $planSubA] = graceTherapist($at('2026-10-13 06:00:00'), [], ['created_at' => $at('2026-06-01 09:00:00')]);
    $rowsA = array_map(
        fn (string $day): int => $insertRow($a, $profileA, "2026-10-{$day} 06:00:00", $graceNote),
        ['01', '04', '07', '10'],
    );

    // B: renewed between two graces, so the second grace belongs to the newer subscription.
    [$b, $profileB, $oldPlanSubB] = graceTherapist($at('2026-11-20 06:00:00'), [], ['created_at' => $at('2026-01-10 09:00:00')]);
    $newPlanSubB = Subscription::factory()->create([
        'therapist_id' => $b->id,
        'plan_id' => SubscriptionPlan::factory()->create()->id,
        'created_at' => $at('2026-09-01 09:00:00'),
    ]);
    $rowB1 = $insertRow($b, $profileB, '2026-08-15 06:00:00', $graceNote);
    $rowB2 = $insertRow($b, $profileB, '2026-10-05 06:00:00', $graceNote);

    // C: every other source, matched by exact note text only.
    [$c, $profileC] = graceTherapist($at('2026-12-01 06:00:00'));
    $rowManual = $insertRow($c, $profileC, '2026-09-01 06:00:00', 'Admin courtesy');
    $rowGift = $insertRow($c, $profileC, '2026-09-02 06:00:00', 'Referral gift: friend subscribed');
    $rowGiftBare = $insertRow($c, $profileC, '2026-09-03 06:00:00', 'Referral gift: ');
    $rowCancel = $insertRow($c, $profileC, '2026-09-04 06:00:00', 'Cancellation grace period — 7 days to renew or subscribe');
    $rowNoNote = $insertRow($c, $profileC, '2026-09-05 06:00:00', null);
    $rowNearMiss = $insertRow($c, $profileC, '2026-09-06 06:00:00', $graceNote.' (edited)');

    // D: grace row but no plan subscription at all, so there is nothing to key it to.
    $dUser = User::factory()->therapist()->create();
    $profileD = TherapistProfile::factory()->physicalTherapist()->for($dUser)->create([
        'subscription_ends_at' => $at('2026-10-30 06:00:00'),
    ]);
    $rowD = $insertRow($dUser, $profileD, '2026-10-02 06:00:00', $graceNote);

    $endDatesBefore = TherapistProfile::query()->orderBy('id')->pluck('subscription_ends_at', 'id')->map->toDateTimeString()->all();
    $counts = fn (): array => [
        'validity' => DB::table('add_validity_days')->count(),
        'subscriptions' => DB::table('subscriptions')->count(),
        'notifications' => DB::table('notifications')->count(),
    ];
    $tablesBefore = $counts();

    $migration = require base_path('database/migrations/2026_10_11_000001_add_source_and_subscription_id_to_add_validity_days_table.php');
    $result = $migration->backfill();

    $sourceOf = fn (int $id): string => (string) DB::table('add_validity_days')->where('id', $id)->value('source');
    $keyOf = fn (int $id): ?int => DB::table('add_validity_days')->where('id', $id)->value('subscription_id');

    expect($result)->toBe([
        'auto_grace' => 7,
        'referral_gift' => 2,
        'cancellation_grace' => 1,
        'keyed' => 3,
        'duplicates_left_unkeyed' => 3,
        'no_plan_subscription' => 1,
    ])
        ->and(array_map($sourceOf, $rowsA))->each->toBe('auto_grace')
        ->and($sourceOf($rowB1))->toBe('auto_grace')
        ->and($sourceOf($rowD))->toBe('auto_grace')
        ->and($sourceOf($rowGift))->toBe('referral_gift')
        ->and($sourceOf($rowGiftBare))->toBe('referral_gift')
        ->and($sourceOf($rowCancel))->toBe('cancellation_grace')
        ->and($sourceOf($rowManual))->toBe('manual')
        ->and($sourceOf($rowNoNote))->toBe('manual')
        ->and($sourceOf($rowNearMiss))->toBe('manual')
        // Only the earliest looped row keeps the key; the rest are un-keyed but not deleted.
        ->and($keyOf($rowsA[0]))->toBe((int) $planSubA->id)
        ->and(array_map($keyOf, array_slice($rowsA, 1)))->each->toBeNull()
        ->and($keyOf($rowB1))->toBe((int) $oldPlanSubB->id)
        ->and($keyOf($rowB2))->toBe((int) $newPlanSubB->id)
        ->and($keyOf($rowD))->toBeNull()
        ->and($keyOf($rowManual))->toBeNull()
        ->and($counts())->toBe($tablesBefore)
        ->and(TherapistProfile::query()->orderBy('id')->pluck('subscription_ends_at', 'id')->map->toDateTimeString()->all())->toBe($endDatesBefore);

    // Re-running (even with the unique index in place) changes nothing.
    $second = $migration->backfill();
    expect($second['auto_grace'])->toBe(0)
        ->and($second['keyed'])->toBe(0)
        ->and($second['referral_gift'])->toBe(0)
        ->and($second['cancellation_grace'])->toBe(0)
        ->and($keyOf($rowsA[0]))->toBe((int) $planSubA->id)
        ->and(array_map($keyOf, array_slice($rowsA, 1)))->each->toBeNull();

    // The looped therapist (end date Oct 13 = tomorrow) is now recognised as already graced.
    runGraceCommand();

    expect(autoGraceRows($a))->toHaveCount(4)
        ->and(TherapistProfile::query()->whereKey($profileA->id)->first()->subscription_ends_at->toDateTimeString())
        ->toBe($endDatesBefore[$profileA->id])
        ->and(graceNotificationCount($a))->toBe(0);
});

it('backfills edge-case grace rows predictably: null created_at, timestamp ties, rows older than any plan, cancelled plans', function (): void {
    $graceNote = SubscriptionExpiryService::GRACE_NOTES;
    $at = static fn (string $date): Carbon => Carbon::parse($date);

    $insertRow = function (User $user, TherapistProfile $profile, ?string $createdAt) use ($graceNote, $at): int {
        $stamp = $createdAt === null ? null : $at($createdAt);

        return (int) DB::table('add_validity_days')->insertGetId([
            'therapist_id' => $user->id,
            'therapist_profile_id' => $profile->id,
            'days' => 3,
            'notes' => $graceNote,
            'created_at' => $stamp,
            'updated_at' => $stamp,
        ]);
    };

    // Null created_at cannot be matched to any plan subscription: stays un-keyed.
    [$nullUser, $nullProfile] = graceTherapist($at('2026-10-20 12:00:00'), [], ['created_at' => $at('2026-06-01 09:00:00')]);
    $rowNull = $insertRow($nullUser, $nullProfile, null);

    // Row written the same second a plan subscription was created: that subscription counts ("at or before").
    [$tieUser, $tieProfile, $tieSubscription] = graceTherapist($at('2026-10-20 12:00:00'), [], ['created_at' => $at('2026-09-01 09:00:00')]);
    $rowTie = $insertRow($tieUser, $tieProfile, '2026-09-01 09:00:00');

    // Two plan subscriptions with identical created_at: the higher id wins deterministically.
    [$twinUser, $twinProfile, $twinFirst] = graceTherapist($at('2026-10-20 12:00:00'), [], ['created_at' => $at('2026-08-01 09:00:00')]);
    $twinSecond = Subscription::factory()->create([
        'therapist_id' => $twinUser->id,
        'plan_id' => SubscriptionPlan::factory()->create()->id,
        'created_at' => $at('2026-08-01 09:00:00'),
    ]);
    $rowTwin = $insertRow($twinUser, $twinProfile, '2026-08-15 09:00:00');

    // Grace row older than the therapist's first plan subscription: nothing to key it to.
    [$oldUser, $oldProfile] = graceTherapist($at('2026-10-20 12:00:00'), [], ['created_at' => $at('2026-09-10 09:00:00')]);
    $rowOld = $insertRow($oldUser, $oldProfile, '2026-09-01 09:00:00');

    // Plan subscription later cancelled: the historic grace is still keyed to it (backfill never judges status).
    [$cancelUser, $cancelProfile, $cancelSubscription] = graceTherapist(
        $at('2026-10-20 12:00:00'),
        [],
        ['created_at' => $at('2026-07-01 09:00:00'), 'status' => 'cancelled', 'cancelled_at' => $at('2026-10-01 09:00:00')],
    );
    $rowCancel = $insertRow($cancelUser, $cancelProfile, '2026-09-20 09:00:00');

    $migration = require base_path('database/migrations/2026_10_11_000001_add_source_and_subscription_id_to_add_validity_days_table.php');
    $result = $migration->backfill();

    $keyOf = fn (int $id): ?int => DB::table('add_validity_days')->where('id', $id)->value('subscription_id');

    expect($result['auto_grace'])->toBe(5)
        ->and($result['keyed'])->toBe(3)
        ->and($result['no_plan_subscription'])->toBe(2)
        ->and($keyOf($rowNull))->toBeNull()
        ->and($keyOf($rowTie))->toBe((int) $tieSubscription->id)
        ->and($keyOf($rowTwin))->toBe((int) $twinSecond->id)
        ->and($keyOf($rowOld))->toBeNull()
        ->and($keyOf($rowCancel))->toBe((int) $cancelSubscription->id);
});
