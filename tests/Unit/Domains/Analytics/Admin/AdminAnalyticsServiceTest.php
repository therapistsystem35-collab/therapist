<?php

declare(strict_types=1);

use App\Domains\Analytics\Admin\Services\AdminAnalyticsSectionCache;
use App\Domains\Analytics\Admin\Services\AdminAnalyticsService;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

it('uses a v2 section cache key that includes every filter', function (): void {
    $service = app(AdminAnalyticsService::class);
    $cache = app(AdminAnalyticsSectionCache::class);
    $plan = SubscriptionPlan::factory()->create();
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($therapist)->create();

    $base = $service->buildFilter('30_days');
    $baseKey = $cache->key('overview', $base);
    $changed = [
        $service->buildFilter('7_days'),
        $service->buildFilter('30_days', compare: false),
        $service->buildFilter('30_days', planId: $plan->id),
        $service->buildFilter('30_days', therapistId: $therapist->id),
    ];

    expect($service)->toBeInstanceOf(AdminAnalyticsService::class)
        ->and($service->cacheTtlSeconds())->toBe(120)
        ->and($baseKey)->toStartWith('admin-analytics:v2:overview:');

    foreach ($changed as $filter) {
        expect($cache->key('overview', $filter))->not->toBe($baseKey);
    }
});
