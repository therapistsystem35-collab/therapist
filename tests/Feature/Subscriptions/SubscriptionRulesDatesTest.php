<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Support\SubscriptionDurationCalculator;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Carbon;

// Scenarios A01-A09: end date 20 Dec 2026 18:00, grace ends 23 Dec 2026 18:00.
$end = '2026-12-20 18:00:00';

afterEach(fn () => Carbon::setTestNow());

it('adds a renewal of the same plan to the right base date', function (string $now, int $months, string $expected) use ($end): void {
    Carbon::setTestNow($now);

    expect(SubscriptionDurationCalculator::renewal(Carbon::parse($end), SubscriptionDurationCalculator::daysFromMonths($months))->format('Y-m-d H:i:s'))
        ->toBe($expected);
})->with([
    'A01 one month early' => ['2026-12-13 18:00:00', 1, '2027-01-19 18:00:00'],
    'A02 twelve months early' => ['2026-12-13 18:00:00', 12, '2027-12-15 18:00:00'],
    'A04 on the end date' => ['2026-12-20 18:00:00', 1, '2027-01-19 18:00:00'],
    'A05 grace day 1' => ['2026-12-21 09:00:00', 1, '2027-01-19 18:00:00'],
    'A05 grace day 2' => ['2026-12-22 09:00:00', 1, '2027-01-19 18:00:00'],
    'A05 grace day 3' => ['2026-12-23 09:00:00', 1, '2027-01-19 18:00:00'],
    'A08 last second of grace' => ['2026-12-23 18:00:00', 1, '2027-01-19 18:00:00'],
    'A08 one minute after grace' => ['2026-12-23 18:01:00', 1, '2027-01-22 18:01:00'],
    'A06 first day after grace' => ['2026-12-24 09:00:00', 1, '2027-01-23 09:00:00'],
    'A07 sixty days after expiry' => ['2027-02-18 09:00:00', 1, '2027-03-20 09:00:00'],
]);

it('counts 30 days a month across month ends, leap years and daylight saving (A09)', function (string $from, int $months, string $expected): void {
    Carbon::setTestNow(Carbon::parse($from, 'Asia/Beirut'));

    $newEnd = SubscriptionDurationCalculator::renewal(null, SubscriptionDurationCalculator::daysFromMonths($months));

    expect($newEnd->format('Y-m-d H:i'))->toBe($expected);
})->with([
    'month end' => ['2027-01-31 12:00', 1, '2027-03-02 12:00'],
    'year end' => ['2026-12-15 12:00', 1, '2027-01-14 12:00'],
    'leap year February' => ['2028-02-01 12:00', 1, '2028-03-02 12:00'],
    'plain February' => ['2027-02-01 12:00', 1, '2027-03-03 12:00'],
    'Beirut spring forward' => ['2027-03-20 12:00', 1, '2027-04-19 12:00'],
    'Beirut fall back' => ['2027-10-20 12:00', 1, '2027-11-19 12:00'],
    'twelve months are 360 days' => ['2027-01-01 12:00', 12, '2027-12-27 12:00'],
]);

it('sends the exact new end date of each period, and keeps them keyed by months', function (): void {
    Carbon::setTestNow('2026-12-13 18:00:00');
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create(['subscription_ends_at' => '2026-12-12 18:00:00']);
    $plan = SubscriptionPlan::factory()->create(['price' => 20, 'is_active' => true, 'has_1_month' => true, 'has_12_month' => true]);
    Subscription::factory()->create(['therapist_id' => $user->id, 'plan_id' => $plan->id]);

    $sent = $this->actingAs($user)->getJson('/api/physio/subscription')->assertOk()->json('data.plans.0');

    expect(substr($sent['new_ends_at']['1'], 0, 10))->toBe('2027-01-11')
        ->and(substr($sent['new_ends_at']['12'], 0, 10))->toBe('2027-12-07')
        ->and($sent['adds_to_current_end'])->toBeTrue();
});
