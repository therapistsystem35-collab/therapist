<?php

declare(strict_types=1);

use App\Domains\Analytics\Interface\Repositories\IAnalyticsRepository;
use App\Domains\Analytics\Interface\Services\IAnalyticsService;
use App\Domains\Analytics\Repositories\AnalyticsRepository;
use App\Domains\Analytics\Services\AnalyticsService;
use App\Providers\AnalyticsServiceProvider;

it('binds analytics repository and service', function () {
    expect(app(IAnalyticsRepository::class))->toBeInstanceOf(AnalyticsRepository::class)
        ->and(app(IAnalyticsService::class))->toBeInstanceOf(AnalyticsService::class);
});

it('is registered in bootstrap/providers.php', function () {
    $providers = require base_path('bootstrap/providers.php');

    expect($providers)->toContain(AnalyticsServiceProvider::class);
});
