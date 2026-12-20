<?php

declare(strict_types=1);

use App\Domains\Analytics\Admin\Repositories\AdminTherapistAnalyticsRepository;
use App\Domains\Analytics\Admin\Services\AdminAnalyticsService;
use App\Domains\Subscriptions\Models\Subscription;
use Carbon\Carbon;

require_once __DIR__.'/../../../../Support/admin-analytics-fixtures.php';

afterEach(fn () => Carbon::setTestNow());

function aaRoster(): array
{
    $period = app(AdminAnalyticsService::class)->buildFilter('30_days');

    return collect(app(AdminTherapistAnalyticsRepository::class)->roster($period))->keyBy('user_id')->all();
}

it('subscribed means an enabled account with paid-up time left, cancelled or not', function (): void {
    [$ok] = aaTherapist();
    [$expired] = aaTherapist(['ends' => now()->subMinute()]);
    [$disabled] = aaTherapist(['user' => ['is_active' => false]]);
    [$cancelled] = aaTherapist(['status' => 'cancelled']);
    [$none] = aaTherapist(['subscribed' => false]);
    [$deleted] = aaTherapist();
    $deleted->delete();

    $roster = aaRoster();

    expect($roster[$ok->id]['subscribed'])->toBeTrue()
        ->and($roster[$expired->id]['subscribed'])->toBeFalse()
        ->and($roster[$disabled->id]['subscribed'])->toBeFalse()
        // A cancelled plan keeps access until its end date, so it still counts.
        ->and($roster[$cancelled->id]['subscribed'])->toBeTrue()
        ->and($roster[$none->id]['subscribed'])->toBeFalse()
        ->and($roster)->not->toHaveKey($deleted->id);
});

it('splits paying, complimentary and trial', function (): void {
    [$paying] = aaTherapist(['payment' => 'real']);
    [$demo] = aaTherapist(['payment' => 'demo']);
    [$unpaid] = aaTherapist();
    [$manual] = aaTherapist(['plan' => null]);
    [$trial] = aaTherapist(['plan' => aaPlan(trial: true)]);

    $roster = aaRoster();

    expect($roster[$paying->id])->toMatchArray(['paying' => true, 'complimentary' => false, 'trial' => false])
        ->and($roster[$demo->id])->toMatchArray(['paying' => false, 'complimentary' => true])
        ->and($roster[$unpaid->id])->toMatchArray(['paying' => false, 'complimentary' => true])
        ->and($roster[$manual->id])->toMatchArray(['paying' => false, 'complimentary' => true])
        ->and($roster[$trial->id])->toMatchArray(['paying' => false, 'complimentary' => false, 'trial' => true]);
});

it('keeps the paid plan when a newer manual-days subscription exists', function (): void {
    [$user, , $paid] = aaTherapist(['payment' => 'real', 'subscription_created_at' => now()->subMonths(2)]);
    Subscription::factory()->create(['therapist_id' => $user->id, 'plan_id' => null, 'status' => 'active']);

    expect(aaRoster()[$user->id])->toMatchArray(['paying' => true, 'plan_id' => $paid->plan_id]);
});

it('never counts grace as paying', function (): void {
    [$expiredRecently] = aaTherapist(['payment' => 'real', 'ends' => now()->subDays(2)]);
    [$expiredLongAgo] = aaTherapist(['payment' => 'real', 'ends' => now()->subDays(4)]);
    [$autoGrace] = aaTherapist(['payment' => 'real', 'grace' => true, 'ends' => now()->addDays(2)]);

    $roster = aaRoster();

    expect($roster[$expiredRecently->id])->toMatchArray(['in_grace' => true, 'paying' => false, 'subscribed' => false])
        ->and($roster[$expiredLongAgo->id]['in_grace'])->toBeFalse()
        ->and($roster[$autoGrace->id])->toMatchArray(['in_grace' => true, 'paying' => false, 'complimentary' => false]);
});

it('uses exclusive 0 to 7 and 8 to 30 day expiring buckets', function (): void {
    [$soon] = aaTherapist(['ends' => now()->addDays(5)]);
    [$month] = aaTherapist(['ends' => now()->addDays(20)]);
    [$later] = aaTherapist(['ends' => now()->addDays(40)]);

    $roster = aaRoster();

    expect($roster[$soon->id])->toMatchArray(['expiring_7' => true, 'expiring_8_30' => false, 'expiring_30' => true])
        ->and($roster[$month->id])->toMatchArray(['expiring_7' => false, 'expiring_8_30' => true, 'expiring_30' => true])
        ->and($roster[$later->id])->toMatchArray(['expiring_7' => false, 'expiring_8_30' => false, 'expiring_30' => false]);
});

it('applies the plan and therapist filters to the roster', function (): void {
    $planA = aaPlan();
    [$a] = aaTherapist(['plan' => $planA]);
    aaTherapist();
    $service = app(AdminAnalyticsService::class);

    $byPlan = app(AdminTherapistAnalyticsRepository::class)->roster($service->buildFilter('30_days', planId: $planA->id));
    $byTherapist = app(AdminTherapistAnalyticsRepository::class)->roster($service->buildFilter('30_days', therapistId: $a->id));

    expect(array_column($byPlan, 'user_id'))->toBe([$a->id])
        ->and(array_column($byTherapist, 'user_id'))->toBe([$a->id]);
});
