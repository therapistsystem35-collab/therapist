<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Enums\AddValidityDaySource;
use App\Domains\Subscriptions\Models\AddValidityDay;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Services\SubscriptionExpiryService;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

afterEach(function (): void {
    Carbon::setTestNow();
});

/**
 * A therapist with a paid, active plan subscription (rows written by the retired auto grace job).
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
