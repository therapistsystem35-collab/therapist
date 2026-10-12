<?php

declare(strict_types=1);

use App\Domains\Analytics\Admin\Services\AdminAnalyticsService;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

it('builds the page filter in Beirut with a matching previous period', function (): void {
    Carbon::setTestNow('2026-10-03 12:00:00 Asia/Beirut');
    $filter = app(AdminAnalyticsService::class)->buildFilter('7_days');

    expect($filter->dateFrom())->toBe('2026-09-27')
        ->and($filter->dateTo())->toBe('2026-10-04')
        ->and($filter->previousDateFrom())->toBe('2026-09-20')
        ->and($filter->previousTo->equalTo($filter->from))->toBeTrue();
    Carbon::setTestNow();
});

it('rejects unknown presets, legacy calendar presets, incomplete custom dates and ranges over 24 months', function (): void {
    $service = app(AdminAnalyticsService::class);

    expect(fn () => $service->buildFilter('not-a-period'))->toThrow(ValidationException::class)
        ->and(fn () => $service->buildFilter('weekly'))->toThrow(ValidationException::class)
        ->and(fn () => $service->buildFilter('custom', '2026-01-01', ''))->toThrow(ValidationException::class)
        ->and(fn () => $service->buildFilter('custom', '2023-01-01', '2026-01-02'))->toThrow(ValidationException::class);
});

it('validates plan and therapist filters through the repository', function (): void {
    $service = app(AdminAnalyticsService::class);

    expect(fn () => $service->buildFilter('30_days', planId: 999999))->toThrow(ValidationException::class)
        ->and(fn () => $service->buildFilter('30_days', therapistId: 999999))->toThrow(ValidationException::class);
});
