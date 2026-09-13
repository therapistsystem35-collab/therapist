<?php

declare(strict_types=1);

use App\Domains\Analytics\Physio\Repositories\AnalyticsRepository;
use App\Domains\Analytics\Physio\Services\AnalyticsService;
use App\Providers\AnalyticsServiceProvider;

it('resolves analytics repository and service via auto-wiring', function () {
    expect(app(AnalyticsRepository::class))->toBeInstanceOf(AnalyticsRepository::class)
        ->and(app(AnalyticsService::class))->toBeInstanceOf(AnalyticsService::class);
});

it('is registered in bootstrap/providers.php', function () {
    $providers = require base_path('bootstrap/providers.php');

    expect($providers)->toContain(AnalyticsServiceProvider::class);
});
