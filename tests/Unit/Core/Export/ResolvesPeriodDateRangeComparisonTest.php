<?php

declare(strict_types=1);

use App\Core\Export\ResolvesPeriodDateRange;
use Carbon\Carbon;

/*
 * Comparison windows for every "vs last …" delta on the Analytics page.
 * A whole week, calendar month or calendar year compares with the previous
 * whole one; anything else with the equal-length run of days before it.
 */

function comparisonRange(string $from, string $to): array
{
    return [Carbon::parse($from)->startOfDay(), Carbon::parse($to)->endOfDay()];
}

it('compares a calendar month with the whole previous month, not equal-length days', function (): void {
    [$prevFrom, $prevTo] = ResolvesPeriodDateRange::previous(...comparisonRange('2026-09-01', '2026-09-30'));

    // September (30 days) used to compare with 2–31 August. It is all of August now.
    expect($prevFrom->toDateString())->toBe('2026-08-01')
        ->and($prevTo->toDateString())->toBe('2026-08-31')
        ->and(ResolvesPeriodDateRange::comparisonLabel(...comparisonRange('2026-09-01', '2026-09-30')))->toBe('last month');
});

it('compares March with all of February', function (): void {
    [$prevFrom, $prevTo] = ResolvesPeriodDateRange::previous(...comparisonRange('2026-03-01', '2026-03-31'));

    expect($prevFrom->toDateString())->toBe('2026-02-01')
        ->and($prevTo->toDateString())->toBe('2026-02-28');
});

it('compares a Monday-to-Sunday week with the previous week', function (): void {
    [$prevFrom, $prevTo] = ResolvesPeriodDateRange::previous(...comparisonRange('2026-09-21', '2026-09-27'));

    expect($prevFrom->toDateString())->toBe('2026-09-14')
        ->and($prevTo->toDateString())->toBe('2026-09-20')
        ->and(ResolvesPeriodDateRange::comparisonLabel(...comparisonRange('2026-09-21', '2026-09-27')))->toBe('last week');
});

it('compares a calendar year with the previous year', function (): void {
    [$prevFrom, $prevTo] = ResolvesPeriodDateRange::previous(...comparisonRange('2026-01-01', '2026-12-31'));

    expect($prevFrom->toDateString())->toBe('2025-01-01')
        ->and($prevTo->toDateString())->toBe('2025-12-31')
        ->and(ResolvesPeriodDateRange::comparisonLabel(...comparisonRange('2026-01-01', '2026-12-31')))->toBe('last year');
});

it('labels any other range by its real length instead of calling it last month', function (string $from, string $to, string $label, string $prevFrom, string $prevTo): void {
    [$from, $to] = comparisonRange($from, $to);
    [$actualFrom, $actualTo] = ResolvesPeriodDateRange::previous($from, $to);

    expect(ResolvesPeriodDateRange::comparisonLabel($from, $to))->toBe($label)
        ->and($actualFrom->toDateString())->toBe($prevFrom)
        ->and($actualTo->toDateString())->toBe($prevTo);
})->with([
    // A 20-day custom range used to read "last month".
    '20 days' => ['2026-09-01', '2026-09-20', 'the previous 20 days', '2026-08-12', '2026-08-31'],
    // 7 days not starting on a Monday is not a week.
    '7 days from a Wednesday' => ['2026-09-23', '2026-09-29', 'the previous 7 days', '2026-09-16', '2026-09-22'],
    'single day' => ['2026-09-15', '2026-09-15', 'the previous day', '2026-09-14', '2026-09-14'],
    // Mid-month to mid-month is not a calendar month even if it is ~30 days.
    'mid-month span' => ['2026-08-15', '2026-09-14', 'the previous 31 days', '2026-07-15', '2026-08-14'],
]);

it('counts days correctly across a daylight-saving change', function (): void {
    // Beirut springs forward on the last Sunday of March; the midnights either
    // side are 23 hours apart. A truncated diff would call this 30 days.
    $from = Carbon::parse('2026-03-10', 'Asia/Beirut')->startOfDay();
    $to = Carbon::parse('2026-04-09', 'Asia/Beirut')->endOfDay();

    expect(ResolvesPeriodDateRange::comparisonLabel($from, $to))->toBe('the previous 31 days');
});

it('names the current window plainly and past windows by date', function (): void {
    $now = Carbon::parse('2026-09-16 10:00:00');

    expect(ResolvesPeriodDateRange::describe(...[...comparisonRange('2026-09-01', '2026-09-30'), $now]))->toBe('This month')
        ->and(ResolvesPeriodDateRange::describe(...[...comparisonRange('2026-09-14', '2026-09-20'), $now]))->toBe('This week')
        ->and(ResolvesPeriodDateRange::describe(...[...comparisonRange('2026-01-01', '2026-12-31'), $now]))->toBe('This year')
        ->and(ResolvesPeriodDateRange::describe(...[...comparisonRange('2026-08-01', '2026-08-31'), $now]))->toBe('August 2026')
        ->and(ResolvesPeriodDateRange::describe(...[...comparisonRange('2026-09-01', '2026-09-10'), $now]))->toBe('Sep 1 – Sep 10');
});
