<?php

declare(strict_types=1);

use App\Domains\Analytics\Admin\Services\AdminAnalyticsService;
use Illuminate\Support\Facades\Cache;

it('resolves AdminAnalyticsService via container auto-wiring', function (): void {
    expect(app(AdminAnalyticsService::class))->toBeInstanceOf(AdminAnalyticsService::class);
});
it('caches summary data under admin:analytics keys', function (): void {
    Cache::flush();

    $service = app(AdminAnalyticsService::class);
    $filter = $service->buildFilter('monthly', '', '');

    $service->getSummary($filter);

    expect(Cache::has('admin:analytics:summary:'.$filter->from->toDateString().':'.$filter->to->toDateString()))
        ->toBeTrue()
        ->and($service->cacheTtlSeconds())->toBe(120);
});

it('reports insufficient revenue data when paid payments are below threshold', function (): void {
    Cache::flush();

    $availability = app(AdminAnalyticsService::class)->getRevenueAvailability();

    expect($availability->hasSufficientData)->toBeFalse()
        ->and($availability->message)->toContain('Revenue analytics will populate');
});
