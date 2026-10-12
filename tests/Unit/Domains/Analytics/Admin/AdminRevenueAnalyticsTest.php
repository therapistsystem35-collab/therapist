<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Models\Payment;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Users\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

require_once __DIR__.'/../../../../Support/admin-analytics-fixtures.php';

beforeEach(function (): void {
    Cache::flush();
    aaFreezeNow('2026-10-12 12:00:00');
});

afterEach(fn () => Carbon::setTestNow());

/** A subscription with an explicit start, term and price; 'real' or 'demo' payment, or none. */
function rvSubscription(User $therapist, SubscriptionPlan $plan, string $createdAt, ?int $months, float $price, array $extra = [], ?string $payment = 'real'): Subscription
{
    $subscription = Subscription::factory()->create(array_merge([
        'therapist_id' => $therapist->id,
        'plan_id' => $plan->id,
        'duration' => $months,
        'total_price' => $price,
        'status' => 'active',
        'created_at' => Carbon::parse($createdAt, 'Asia/Beirut'),
    ], $extra));

    if ($payment !== null) {
        Payment::factory()->paid()->create([
            'subscription_id' => $subscription->id,
            'payment_provider' => $payment === 'demo' ? 'demo' : 'whish',
            'currency' => 'USD',
            'amount' => $price,
            'paid_at' => Carbon::parse($createdAt, 'Asia/Beirut'),
        ]);
    }

    return $subscription;
}

function rvTherapist(string $endsAt): User
{
    [$user] = aaTherapist(['subscribed' => false, 'ends' => Carbon::parse($endsAt, 'Asia/Beirut')]);

    return $user;
}

/** Retained, new, churned and upgraded therapists, plus one demo payer. */
function rvScenario(): array
{
    $basic = aaPlan(name: 'Basic');
    $starter = aaPlan(name: 'Starter');

    $retained = rvTherapist('2026-11-30 10:00:00');
    rvSubscription($retained, $basic, '2026-08-01 10:00:00', 1, 30);

    $new = rvTherapist('2027-10-01 10:00:00');
    rvSubscription($new, $basic, '2026-10-01 10:00:00', 12, 360);

    $churned = rvTherapist('2027-01-01 10:00:00');
    rvSubscription($churned, $starter, '2026-07-01 10:00:00', 1, 15, ['status' => 'cancelled', 'cancelled_at' => Carbon::parse('2026-09-20 10:00:00', 'Asia/Beirut')]);

    $upgraded = rvTherapist('2026-11-03 10:00:00');
    rvSubscription($upgraded, $starter, '2026-09-05 10:00:00', 1, 15, ['status' => 'cancelled', 'cancelled_at' => Carbon::parse('2026-10-03 10:00:00', 'Asia/Beirut')]);
    rvSubscription($upgraded, $basic, '2026-10-03 10:00:00', 1, 30);

    $demo = rvTherapist('2026-12-01 10:00:00');
    rvSubscription($demo, $basic, '2026-09-01 10:00:00', 1, 30, payment: 'demo');

    return compact('basic', 'starter', 'retained', 'new', 'churned', 'upgraded', 'demo');
}

it('derives MRR, ARR and net new MRR from subscription history', function (): void {
    rvScenario();

    $revenue = aaSection('revenue');
    $cards = collect($revenue['cards'])->keyBy('key');

    // Now: retained 30 + new 360/12 + upgraded 30. Start: retained 30 + churned 15 + upgraded 15.
    expect($revenue['empty'])->toBeFalse()
        ->and($revenue['currency'])->toBe('USD')
        ->and($cards['mrr']['value'])->toBe(90.0)
        ->and($cards['mrr']['previous'])->toBe(60.0)
        ->and($cards['arr']['value'])->toBe(1080.0)
        ->and($cards['net_new_mrr']['value'])->toBe(30.0)
        ->and($cards['paying']['value'])->toBe(3.0)
        ->and($cards['arpu']['value'])->toBe(30.0);
});

it('splits the MRR change into new, expansion and churn that add up', function (): void {
    rvScenario();

    $movements = aaSection('revenue')['movements'];

    expect($movements['totals'])->toBe(['new' => 30.0, 'expansion' => 15.0, 'reactivation' => 0.0, 'contraction' => 0.0, 'churn' => 15.0])
        ->and($movements['counts'])->toBe(['new' => 1, 'reactivation' => 0, 'churn' => 1])
        ->and(end($movements['mrr']))->toBe(90.0)
        ->and(array_sum($movements['new']) + array_sum($movements['expansion']) + array_sum($movements['churn']))->toBe(30.0);
});

it('measures retention on the therapists who were paying at the start', function (): void {
    rvScenario();

    $retention = aaSection('revenue')['retention'];

    // Opening 60: retained 30 -> 30, churned 15 -> 0, upgraded 15 -> 30.
    expect($retention['opening_mrr'])->toBe(60.0)
        ->and($retention['nrr'])->toBe(100.0)
        ->and($retention['grr'])->toBe(75.0)
        ->and($retention['churned'])->toBe(1)
        ->and($retention['logo_churn'])->toBe(33.3);
});

it('groups current MRR by plan and billing period', function (): void {
    rvScenario();

    $mix = aaSection('revenue')['plan_mix'];
    $rows = collect($mix['rows'])->map(fn (array $row): array => [str($row['plan'])->before(' ')->toString(), $row['billing'], $row['therapists'], $row['mrr']])->all();

    expect($mix['total'])->toBe(90.0)
        ->and($rows)->toEqualCanonicalizing([['Basic', 'Monthly', 2, 60.0], ['Basic', 'Annual', 1, 30.0]]);
});

it('ignores demo payments and reports an empty section without real revenue', function (): void {
    $plan = aaPlan(name: 'Basic');
    rvSubscription(rvTherapist('2026-12-01 10:00:00'), $plan, '2026-09-01 10:00:00', 1, 30, payment: 'demo');

    $revenue = aaSection('revenue');

    expect($revenue['empty'])->toBeTrue()
        ->and(collect($revenue['cards'])->firstWhere('key', 'mrr')['value'])->toBe(0.0);
});

it('counts trials started in the period that later paid', function (): void {
    $trial = aaPlan(trial: true, name: 'Trial');
    $trial->update(['duration_days' => 14]);
    $basic = aaPlan(name: 'Basic');

    $converted = rvTherapist('2026-11-01 10:00:00');
    rvSubscription($converted, $trial, '2026-09-20 10:00:00', null, 0, payment: null);
    rvSubscription($converted, $basic, '2026-09-30 10:00:00', 1, 30);

    $stillTrial = rvTherapist('2026-10-15 10:00:00');
    rvSubscription($stillTrial, $trial, '2026-10-01 10:00:00', null, 0, payment: null);

    $trialStats = aaSection('revenue')['trial'];

    expect($trialStats)->toBe(['started' => 2, 'converted' => 1, 'rate' => 50.0, 'median_days' => 10]);
});

it('builds monthly paid cohorts from the first payment', function (): void {
    rvScenario();

    $cohorts = collect(aaSection('revenue')['cohorts']['rows'])->keyBy('key');

    // July: churned therapist, still paying at the end of July and August, gone by end of September.
    expect($cohorts['2026-07']['size'])->toBe(1)
        ->and(array_column($cohorts['2026-07']['cells'], 'count'))->toBe([1, 1, 0, 0])
        ->and($cohorts['2026-08']['size'])->toBe(1)
        ->and(array_column($cohorts['2026-08']['cells'], 'percent'))->toBe([100.0, 100.0, 100.0])
        ->and(array_column($cohorts['2026-09']['cells'], 'count'))->toBe([1, 1])
        ->and($cohorts['2026-10']['cells'])->toBe([['count' => 1, 'percent' => 100.0]]);
});

it('follows the therapist filter', function (): void {
    ['upgraded' => $upgraded] = rvScenario();

    $cards = collect(aaSection('revenue', filters: ['therapist' => $upgraded->id])['cards'])->keyBy('key');

    expect($cards['mrr']['value'])->toBe(30.0)
        ->and($cards['mrr']['previous'])->toBe(15.0)
        ->and($cards['nrr']['value'])->toBe(200.0);
});

it('treats a therapist who has been seen as having claimed the account', function (): void {
    [$user] = aaTherapist(['plan' => aaPlan(trial: true), 'created_at' => now()->subDays(20)]);
    $user->forceFill(['account_claimed_at' => null, 'last_seen_at' => now()->subDays(2), 'created_at' => now()->subDays(20)])->save();

    $reasons = collect(aaSection('attention')['rows'])->firstWhere('name', trim($user->first_name.' '.$user->last_name))['reasons'] ?? [];

    expect($reasons)->not->toContain('account_not_claimed');
});
