<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Support\SubscriptionPlanFeatureCatalog;
use Database\Seeders\SubscriptionPlanSeeder;

/**
 * Read from the catalogue rather than restated here, so a metric added or cut
 * in code cannot leave this fixture asserting a key that no longer exists.
 *
 * @return list<string>
 */
function allAnalyticsMetricKeys(): array
{
    return SubscriptionPlanFeatureCatalog::analyticsMetricKeys();
}

it('default-denies all feature helpers when features is null', function (): void {
    $plan = SubscriptionPlan::factory()->make(['features' => null]);

    expect($plan->hasAutomation())->toBeFalse()
        ->and($plan->analyticsExportsEnabled())->toBeFalse();

    foreach (allAnalyticsMetricKeys() as $key) {
        expect($plan->hasAnalyticsMetric($key))->toBeFalse();
    }
});

/*
 * A features JSON where analytics_metrics is not a list used to raise a
 * TypeError out of in_array(), 500ing the Analysis page, every analytics
 * export and the daily briefing. The admin form cannot save that shape, but a
 * direct write, a bad seeder or a bad migration can — so the model
 * default-denies instead of throwing.
 */
it('default-denies instead of crashing when analytics_metrics is malformed', function (mixed $metrics): void {
    $plan = new SubscriptionPlan;
    $plan->features = [
        'automation_enabled' => true,
        'analytics_exports_enabled' => true,
        'analytics_metrics' => $metrics,
    ];

    expect($plan->hasAnalyticsMetric('stat_cards'))->toBeFalse()
        // The sibling boolean flags are unaffected by the malformed list.
        ->and($plan->hasAutomation())->toBeTrue()
        ->and($plan->analyticsExportsEnabled())->toBeTrue();
})->with([
    'scalar string' => 'stat_cards',
    'integer' => 7,
    'boolean' => true,
    'null' => null,
]);

it('reads Starter catalog feature flags and metrics', function (): void {
    $plan = SubscriptionPlan::factory()->make([
        'features' => SubscriptionPlanFeatureCatalog::starterFeatures(),
    ]);

    expect($plan->hasAutomation())->toBeFalse()
        ->and($plan->analyticsExportsEnabled())->toBeFalse()
        ->and($plan->hasAnalyticsMetric('stat_cards'))->toBeTrue()
        ->and($plan->hasAnalyticsMetric('case_completion_rate'))->toBeTrue()
        ->and($plan->documentExportsEnabled())->toBeTrue()
        // Starter grants the key-insight pair: busiest days + mid-treatment.
        ->and($plan->hasAnalyticsMetric('session_busiest_days'))->toBeTrue()
        ->and($plan->hasAnalyticsMetric('unbooked_patients_list'))->toBeTrue()
        ->and($plan->hasAnalyticsMetric('session_peak_hours'))->toBeFalse()
        ->and($plan->hasAnalyticsMetric('case_opened_closed'))->toBeFalse()
        ->and($plan->hasAnalyticsMetric('exercise_library_usage'))->toBeFalse()
        ->and($plan->hasAnalyticsMetric('case_body_areas'))->toBeFalse()
        ->and($plan->hasAnalyticsMetric('clinical_pain_change'))->toBeFalse();
});

it('reads Basic catalog feature flags and every catalogued analytics metric', function (): void {
    $plan = SubscriptionPlan::factory()->make([
        'features' => SubscriptionPlanFeatureCatalog::basicFeatures(),
    ]);

    expect($plan->hasAutomation())->toBeTrue()
        ->and($plan->analyticsExportsEnabled())->toBeTrue();

    foreach (allAnalyticsMetricKeys() as $key) {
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
