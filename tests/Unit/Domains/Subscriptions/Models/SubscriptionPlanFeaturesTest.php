<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Support\SubscriptionPlanFeatureCatalog;
use Database\Seeders\SubscriptionPlanSeeder;

const ALL_ANALYTICS_METRIC_KEYS = [
    'stat_cards',
    'session_status_breakdown',
    'session_peak_hours',
    'session_busiest_days',
    'case_opened_closed',
    'case_body_areas',
    'case_severity',
    'case_completion_rate',
    'inactive_patients_list',
];

it('default-denies all feature helpers when features is null', function (): void {
    $plan = SubscriptionPlan::factory()->make(['features' => null]);

    expect($plan->hasAutomation())->toBeFalse()
        ->and($plan->analyticsExportsEnabled())->toBeFalse();

    foreach (ALL_ANALYTICS_METRIC_KEYS as $key) {
        expect($plan->hasAnalyticsMetric($key))->toBeFalse();
    }
});

it('reads Starter catalog feature flags and metrics', function (): void {
    $plan = SubscriptionPlan::factory()->make([
        'features' => SubscriptionPlanFeatureCatalog::starterFeatures(),
    ]);

    expect($plan->hasAutomation())->toBeFalse()
        ->and($plan->analyticsExportsEnabled())->toBeFalse()
        ->and($plan->hasAnalyticsMetric('stat_cards'))->toBeTrue()
        ->and($plan->hasAnalyticsMetric('session_status_breakdown'))->toBeTrue()
        ->and($plan->hasAnalyticsMetric('case_body_areas'))->toBeTrue()
        ->and($plan->hasAnalyticsMetric('case_severity'))->toBeTrue()
        ->and($plan->hasAnalyticsMetric('case_completion_rate'))->toBeTrue()
        ->and($plan->hasAnalyticsMetric('session_peak_hours'))->toBeFalse()
        ->and($plan->hasAnalyticsMetric('session_busiest_days'))->toBeFalse()
        ->and($plan->hasAnalyticsMetric('case_opened_closed'))->toBeFalse()
        ->and($plan->hasAnalyticsMetric('inactive_patients_list'))->toBeFalse();
});

it('reads Basic catalog feature flags and all nine analytics metrics', function (): void {
    $plan = SubscriptionPlan::factory()->make([
        'features' => SubscriptionPlanFeatureCatalog::basicFeatures(),
    ]);

    expect($plan->hasAutomation())->toBeTrue()
        ->and($plan->analyticsExportsEnabled())->toBeTrue();

    foreach (ALL_ANALYTICS_METRIC_KEYS as $key) {
        expect($plan->hasAnalyticsMetric($key))->toBeTrue();
    }
});

it('seeds Starter and Basic rows with the catalog feature JSON', function (): void {
    $this->seed(SubscriptionPlanSeeder::class);

    $starter = SubscriptionPlan::query()->where('name', SubscriptionPlanFeatureCatalog::STARTER_PLAN_NAME)->firstOrFail();
    $basic = SubscriptionPlan::query()->where('name', SubscriptionPlanFeatureCatalog::BASIC_PLAN_NAME)->firstOrFail();

    expect($starter->features)->toEqual(SubscriptionPlanFeatureCatalog::starterFeatures())
        ->and($basic->features)->toEqual(SubscriptionPlanFeatureCatalog::basicFeatures());
});

it('backfills Starter and Basic features via migration on existing rows', function (): void {
    SubscriptionPlan::query()->updateOrCreate(
        ['name' => SubscriptionPlanFeatureCatalog::STARTER_PLAN_NAME],
        [
            'price' => 15.00,
            'max_patients' => 50,
            'max_storage_mb' => 1024,
            'is_active' => true,
            'has_1_month' => true,
            'has_3_month' => true,
            'has_6_month' => true,
            'has_12_month' => true,
            'features' => null,
        ],
    );

    SubscriptionPlan::query()->updateOrCreate(
        ['name' => SubscriptionPlanFeatureCatalog::BASIC_PLAN_NAME],
        [
            'price' => 30.00,
            'max_patients' => 150,
            'max_storage_mb' => 3072,
            'is_active' => true,
            'has_1_month' => true,
            'has_3_month' => true,
            'has_6_month' => true,
            'has_12_month' => true,
            'features' => null,
        ],
    );

    foreach (SubscriptionPlanFeatureCatalog::seededPlanFeaturesByName() as $name => $features) {
        SubscriptionPlan::query()
            ->where('name', $name)
            ->update(['features' => $features]);
    }

    $starter = SubscriptionPlan::query()->where('name', SubscriptionPlanFeatureCatalog::STARTER_PLAN_NAME)->firstOrFail();
    $basic = SubscriptionPlan::query()->where('name', SubscriptionPlanFeatureCatalog::BASIC_PLAN_NAME)->firstOrFail();

    expect($starter->features)->toEqual(SubscriptionPlanFeatureCatalog::starterFeatures())
        ->and($basic->features)->toEqual(SubscriptionPlanFeatureCatalog::basicFeatures());
});
