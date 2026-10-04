<?php

declare(strict_types=1);

use App\Domains\Analytics\Admin\Services\AdminAnalyticsService;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

it('builds trailing half-open ranges in Beirut and matching previous periods', function (): void {
    Carbon::setTestNow('2026-10-03 12:00:00 Asia/Beirut');
    $filter = app(AdminAnalyticsService::class)->buildFilter('7_days');

    expect($filter->from->toIso8601String())->toBe('2026-09-26T21:00:00+00:00')
        ->and($filter->to->toIso8601String())->toBe('2026-10-03T21:00:00+00:00')
        ->and($filter->previousFrom->toIso8601String())->toBe('2026-09-19T21:00:00+00:00')
        ->and($filter->previousTo->equalTo($filter->from))->toBeTrue();
    Carbon::setTestNow();
});

it('uses explicit timezone conversion across Beirut daylight saving boundaries', function (): void {
    $filter = app(AdminAnalyticsService::class)->buildFilter('custom', '2026-03-28', '2026-03-29');

    expect($filter->from->setTimezone('Asia/Beirut')->format('Y-m-d H:i'))->toBe('2026-03-28 00:00')
        ->and($filter->to->setTimezone('Asia/Beirut')->format('Y-m-d H:i'))->toBe('2026-03-30 00:00')
        ->and($filter->from->diffInHours($filter->to))->toBe(47.0);
});

it('rejects unknown presets incomplete custom dates and ranges over 24 months', function (): void {
    $service = app(AdminAnalyticsService::class);

    expect(fn () => $service->buildFilter('not-a-period'))->toThrow(ValidationException::class)
        ->and(fn () => $service->buildFilter('custom', '2026-01-01', ''))->toThrow(ValidationException::class)
        ->and(fn () => $service->buildFilter('custom', '2023-01-01', '2026-01-02'))->toThrow(ValidationException::class);
});
