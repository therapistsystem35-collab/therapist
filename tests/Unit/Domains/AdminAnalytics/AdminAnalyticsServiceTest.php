<?php

declare(strict_types=1);

use App\Domains\AdminAnalytics\Interface\Services\IAdminAnalyticsService;
use App\Domains\AdminAnalytics\Services\AdminAnalyticsService;
use App\Providers\AdminAnalyticsServiceProvider;
use Illuminate\Support\Facades\Cache;

it('registers admin analytics service provider bindings', function (): void {
    $providers = require base_path('bootstrap/providers.php');

    expect($providers)->toContain(AdminAnalyticsServiceProvider::class)
        ->and(app(IAdminAnalyticsService::class))->toBeInstanceOf(AdminAnalyticsService::class);
});

it('caches summary data under admin:analytics keys', function (): void {
    Cache::flush();

    $service = app(IAdminAnalyticsService::class);
    $filter = $service->buildFilter('monthly', '', '');

    $service->getSummary($filter);

    expect(Cache::has('admin:analytics:summary:'.$filter->from->toDateString().':'.$filter->to->toDateString()))
        ->toBeTrue()
        ->and($service->cacheTtlSeconds())->toBe(120);
});

it('reports insufficient revenue data when paid payments are below threshold', function (): void {
    Cache::flush();

    $availability = app(IAdminAnalyticsService::class)->getRevenueAvailability();

    expect($availability->hasSufficientData)->toBeFalse()
        ->and($availability->message)->toContain('Revenue analytics will populate');
});
