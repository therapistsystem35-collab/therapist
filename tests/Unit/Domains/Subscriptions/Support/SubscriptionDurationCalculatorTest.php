<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Support\SubscriptionDurationCalculator;
use Illuminate\Support\Carbon;

it('converts months to days using 30-day months', function (): void {
    expect(SubscriptionDurationCalculator::daysFromMonths(1))->toBe(30)
        ->and(SubscriptionDurationCalculator::daysFromMonths(3))->toBe(90);
});

it('extends from a future subscription end date', function (): void {
    Carbon::setTestNow('2026-06-22 10:00:00');

    $current = now()->addDays(20);
    $extended = SubscriptionDurationCalculator::extendFromCurrent($current, 30);

    expect($extended->toDateTimeString())->toBe($current->copy()->addDays(30)->toDateTimeString());

    Carbon::setTestNow();
});

it('extends from now when the current end date is in the past', function (): void {
    Carbon::setTestNow('2026-06-22 10:00:00');

    $extended = SubscriptionDurationCalculator::extendFromCurrent(now()->subDays(10), 7);

    expect($extended->toDateTimeString())->toBe(now()->addDays(7)->toDateTimeString());

    Carbon::setTestNow();
});

it('resolves extension base from a future end date or now when lapsed', function (): void {
    Carbon::setTestNow('2026-06-22 10:00:00');

    $future = now()->addDays(12);

    expect(SubscriptionDurationCalculator::extensionBase($future)->toDateTimeString())
        ->toBe($future->toDateTimeString())
        ->and(SubscriptionDurationCalculator::extensionBase(now()->subDay())->toDateTimeString())
        ->toBe(now()->toDateTimeString());

    Carbon::setTestNow();
});
