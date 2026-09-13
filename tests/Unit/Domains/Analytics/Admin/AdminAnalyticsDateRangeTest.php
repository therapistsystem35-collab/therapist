<?php

declare(strict_types=1);

use App\Domains\Analytics\Admin\Support\AdminAnalyticsDateRangeResolver;
use Carbon\Carbon;

it('resolves daily period to today start through end of day', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-06-04 15:30:00'));

    $resolver = new AdminAnalyticsDateRangeResolver();
    [$from, $to] = $resolver->resolve('daily', '', '');

    expect($from->toDateTimeString())->toBe('2026-06-04 00:00:00')
        ->and($to->toDateTimeString())->toBe('2026-06-04 23:59:59');

    Carbon::setTestNow();
});

it('resolves weekly period to current week Monday through Sunday', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-06-04 12:00:00'));

    $resolver = new AdminAnalyticsDateRangeResolver();
    [$from, $to] = $resolver->resolve('weekly', '', '');

    expect($from->toDateString())->toBe('2026-06-01')
        ->and($to->toDateString())->toBe('2026-06-07');

    Carbon::setTestNow();
});

it('resolves monthly period to current calendar month', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-06-15 10:00:00'));

    $resolver = new AdminAnalyticsDateRangeResolver();
    [$from, $to] = $resolver->resolve('monthly', '', '');

    expect($from->toDateString())->toBe('2026-06-01')
        ->and($to->toDateString())->toBe('2026-06-30');

    Carbon::setTestNow();
});

it('resolves yearly period to current calendar year', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-06-15 10:00:00'));

    $resolver = new AdminAnalyticsDateRangeResolver();
    [$from, $to] = $resolver->resolve('yearly', '', '');

    expect($from->toDateString())->toBe('2026-01-01')
        ->and($to->toDateString())->toBe('2026-12-31');

    Carbon::setTestNow();
});

it('gives priority to custom date range over period pill', function (): void {
    $resolver = new AdminAnalyticsDateRangeResolver();
    [$from, $to] = $resolver->resolve('yearly', '2026-03-01', '2026-03-31');

    expect($from->toDateString())->toBe('2026-03-01')
        ->and($to->toDateString())->toBe('2026-03-31');
});
