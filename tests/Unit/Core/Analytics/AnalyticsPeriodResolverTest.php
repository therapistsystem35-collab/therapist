<?php

declare(strict_types=1);

use App\Core\Analytics\DTO\AnalyticsPeriod;
use App\Core\Analytics\Support\AnalyticsPeriodResolver;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

function resolvePeriod(string $preset, string $now, string $from = '', string $to = '', ?array $allowed = null): AnalyticsPeriod
{
    return app(AnalyticsPeriodResolver::class)->resolve(
        $preset,
        $from,
        $to,
        $allowed ?? AnalyticsPeriodResolver::TRAILING_PRESETS,
        now: CarbonImmutable::parse($now, 'Asia/Beirut'),
    );
}

function localStamp(CarbonImmutable $instant): string
{
    return $instant->setTimezone('Asia/Beirut')->format('Y-m-d H:i');
}

it('builds trailing half-open windows at Beirut midnight with an equal previous window', function (): void {
    $period = resolvePeriod('7_days', '2026-10-03 12:00:00');

    expect(localStamp($period->from))->toBe('2026-09-27 00:00')
        ->and(localStamp($period->to))->toBe('2026-10-04 00:00')
        ->and(localStamp($period->previousFrom))->toBe('2026-09-20 00:00')
        ->and(localStamp($period->previousTo))->toBe('2026-09-27 00:00')
        ->and($period->dateFrom())->toBe('2026-09-27')
        ->and($period->dateTo())->toBe('2026-10-04');
});

it('binds storage-zone wall-clock instants, not UTC (T1)', function (): void {
    $period = resolvePeriod('7_days', '2026-10-03 12:00:00');

    expect($period->storageFrom()->format('Y-m-d H:i:s'))->toBe('2026-09-27 00:00:00')
        ->and($period->storageTo()->format('Y-m-d H:i:s'))->toBe('2026-10-04 00:00:00')
        ->and($period->storagePreviousFrom()->format('Y-m-d H:i:s'))->toBe('2026-09-20 00:00:00')
        ->and($period->storagePreviousTo()->format('Y-m-d H:i:s'))->toBe('2026-09-27 00:00:00');
});

it('keeps the previous period on calendar midnights across the October DST change (T4)', function (): void {
    // Beirut clocks go back at 00:00 on 2026-10-25 (the hour 23:00-24:00 of 24 October repeats).
    // Previous window of 26 Oct - 1 Nov is 19-26 Oct and contains the change.
    $period = resolvePeriod('7_days', '2026-11-01 12:00:00');

    expect(localStamp($period->from))->toBe('2026-10-26 00:00')
        ->and(localStamp($period->previousFrom))->toBe('2026-10-19 00:00')
        ->and(localStamp($period->previousTo))->toBe('2026-10-26 00:00')
        ->and($period->previousFrom->diffInHours($period->previousTo))->toBe(169.0);

    $own = resolvePeriod('7_days', '2026-10-26 12:00:00');

    expect(localStamp($own->from))->toBe('2026-10-20 00:00')
        ->and(localStamp($own->to))->toBe('2026-10-27 00:00')
        ->and(localStamp($own->previousFrom))->toBe('2026-10-13 00:00');
});

it('keeps the previous period on calendar dates across the March DST change', function (): void {
    $period = resolvePeriod('7_days', '2026-04-05 12:00:00');

    expect($period->dateFrom())->toBe('2026-03-30')
        ->and($period->previousDateFrom())->toBe('2026-03-23')
        ->and($period->previousDateTo())->toBe('2026-03-30');

    $custom = resolvePeriod('custom', '2026-04-05 12:00:00', '2026-03-28', '2026-03-30');

    expect($custom->dateFrom())->toBe('2026-03-28')
        ->and($custom->dateTo())->toBe('2026-03-31')
        ->and($custom->previousDateFrom())->toBe('2026-03-25')
        ->and($custom->previousDateTo())->toBe('2026-03-28');
});

it('resolves twelve months by calendar months with a twelve-month previous window', function (): void {
    $period = resolvePeriod('12_months', '2026-10-12 12:00:00');

    expect($period->dateFrom())->toBe('2025-10-13')
        ->and($period->dateTo())->toBe('2026-10-13')
        ->and($period->previousDateFrom())->toBe('2024-10-13')
        ->and($period->previousDateTo())->toBe('2025-10-13')
        ->and($period->bucketUnit())->toBe('month');
});

it('clamps the effective end to now and never emits future buckets', function (): void {
    $trailing = resolvePeriod('7_days', '2026-10-03 12:00:00');
    $keys = $trailing->bucketKeys();

    expect($trailing->effectiveTo()->equalTo($trailing->now))->toBeTrue()
        ->and(array_column($keys, 'key'))->toBe([
            '2026-09-27', '2026-09-28', '2026-09-29', '2026-09-30', '2026-10-01', '2026-10-02', '2026-10-03',
        ])
        ->and($keys[6]['partial'])->toBeTrue()
        ->and($keys[5]['partial'])->toBeFalse();

    $month = resolvePeriod('monthly', '2026-10-03 12:00:00', allowed: AnalyticsPeriodResolver::CALENDAR_PRESETS);

    expect(array_column($month->bucketKeys(), 'key'))->toBe(['2026-10-01', '2026-10-02', '2026-10-03']);

    $future = resolvePeriod('custom', '2026-10-03 12:00:00', '2026-10-01', '2026-10-31');

    expect(array_column($future->bucketKeys(), 'key'))->toBe(['2026-10-01', '2026-10-02', '2026-10-03']);

    $allFuture = resolvePeriod('custom', '2026-10-03 12:00:00', '2026-11-01', '2026-11-30');

    expect($allFuture->bucketKeys())->toBe([]);
});

it('does not emit an extra bucket for a window that ended at midnight', function (): void {
    $past = resolvePeriod('custom', '2026-10-12 12:00:00', '2026-09-01', '2026-09-03');

    expect($past->effectiveTo()->equalTo($past->to))->toBeTrue()
        ->and(array_column($past->bucketKeys(), 'key'))->toBe(['2026-09-01', '2026-09-02', '2026-09-03'])
        ->and(array_column($past->bucketKeys(), 'partial'))->toBe([false, false, false]);
});

it('uses calendar-aware previous windows for calendar presets', function (): void {
    $month = resolvePeriod('monthly', '2026-10-12 12:00:00', allowed: AnalyticsPeriodResolver::CALENDAR_PRESETS);
    $week = resolvePeriod('weekly', '2026-10-12 12:00:00', allowed: AnalyticsPeriodResolver::CALENDAR_PRESETS);

    expect($month->dateFrom())->toBe('2026-10-01')
        ->and($month->dateTo())->toBe('2026-11-01')
        ->and($month->previousDateFrom())->toBe('2026-09-01')
        ->and($month->previousDateTo())->toBe('2026-10-01')
        ->and($week->dateFrom())->toBe('2026-10-12')
        ->and($week->previousDateFrom())->toBe('2026-10-05');
});

it('rejects unknown presets, presets outside the allowed set, bad custom dates and long ranges', function (): void {
    $resolver = app(AnalyticsPeriodResolver::class);

    expect(fn () => $resolver->resolve('nope'))->toThrow(ValidationException::class)
        ->and(fn () => $resolver->resolve('weekly'))->toThrow(ValidationException::class)
        ->and(fn () => $resolver->resolve('custom', '2026-01-01', ''))->toThrow(ValidationException::class)
        ->and(fn () => $resolver->resolve('custom', '2026-02-31', '2026-03-02'))->toThrow(ValidationException::class)
        ->and(fn () => $resolver->resolve('custom', '2026-03-05', '2026-03-01'))->toThrow(ValidationException::class)
        ->and(fn () => $resolver->resolve('custom', '2023-01-01', '2026-01-02'))->toThrow(ValidationException::class);
});

it('produces a stable fingerprint that changes with any filter', function (): void {
    $base = resolvePeriod('30_days', '2026-10-03 12:00:00');
    $same = resolvePeriod('30_days', '2026-10-03 15:00:00');
    $other = resolvePeriod('7_days', '2026-10-03 12:00:00');

    expect($same->fingerprint())->toBe($base->fingerprint())
        ->and($other->fingerprint())->not->toBe($base->fingerprint());
});

it('sizes buckets by length: day up to 31 days, week up to six months, month above', function (): void {
    expect(resolvePeriod('7_days', '2026-10-12 12:00:00')->bucketUnit())->toBe('day')
        ->and(resolvePeriod('30_days', '2026-10-12 12:00:00')->bucketUnit())->toBe('day')
        ->and(resolvePeriod('custom', '2026-10-12 12:00:00', '2026-09-01', '2026-10-01')->bucketUnit())->toBe('day') // 31 days
        ->and(resolvePeriod('custom', '2026-10-12 12:00:00', '2026-09-01', '2026-10-02')->bucketUnit())->toBe('week') // 32 days
        ->and(resolvePeriod('90_days', '2026-10-12 12:00:00')->bucketUnit())->toBe('week')
        ->and(resolvePeriod('custom', '2026-10-12 12:00:00', '2026-04-01', '2026-09-30')->bucketUnit())->toBe('week') // six months
        ->and(resolvePeriod('custom', '2026-10-12 12:00:00', '2026-03-01', '2026-09-30')->bucketUnit())->toBe('month')
        ->and(resolvePeriod('12_months', '2026-10-12 12:00:00')->bucketUnit())->toBe('month');
});

it('builds Monday-based week buckets that never pass today', function (): void {
    $keys = resolvePeriod('90_days', '2026-10-12 12:00:00')->bucketKeys();

    expect($keys[0]['key'])->toBe('2026-07-13') // the Monday on or before 14 July
        ->and(end($keys)['key'])->toBe('2026-10-12') // Monday of the current week
        ->and(end($keys)['partial'])->toBeTrue()
        ->and(count($keys))->toBe(14);

    foreach ($keys as $key) {
        expect(CarbonImmutable::parse($key['key'])->dayOfWeekIso)->toBe(1);
    }
});

it('maps a date to its bucket and ignores dates outside the skeleton', function (): void {
    $week = resolvePeriod('90_days', '2026-10-12 12:00:00');

    expect($week->bucketKeyForDate('2026-10-14'))->toBe('2026-10-12')
        ->and($week->bucketKeyForDate('2026-10-13'))->toBe('2026-10-12')
        ->and($week->bucketKeyForDate('2025-01-01'))->toBeNull();
});
