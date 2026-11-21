<?php

declare(strict_types=1);

use App\Domains\Subscriptions\DTO\UpdateSubscriptionPlanDTO;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Repositories\SubscriptionRepository;
use App\Domains\Subscriptions\Services\FeatureAccessService;
use App\Domains\Subscriptions\Services\SubscriptionPlanService;
use App\Domains\Subscriptions\Support\SubscriptionPlanFeatureCatalog;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Cache;

/**
 * Read from the catalogue, not restated — see SubscriptionPlanFeaturesTest.
 *
 * @return list<string>
 */
function featureAccessAllMetricKeys(): array
{
    return SubscriptionPlanFeatureCatalog::analyticsMetricKeys();
}

function therapistWithPlanSubscription(SubscriptionPlan $plan): User
{
    $therapist = User::factory()->therapist()->create();

    Subscription::factory()->create([
        'therapist_id' => $therapist->id,
        'plan_id' => $plan->id,
    ]);

    return $therapist;
}

it('binds FeatureAccessService to FeatureAccessService', function (): void {
    expect(app(FeatureAccessService::class))
        ->toBeInstanceOf(FeatureAccessService::class);
});

it('uses a plan-scoped cache key that does not collide with existing therapist or analytics keys', function (): void {
    $planId = 42;

    expect(FeatureAccessService::planFeaturesCacheKey($planId))->toBe('plan_features:42')
        ->and(FeatureAccessService::planFeaturesCacheKey($planId))->not->toBe("therapist:{$planId}:inactive_patients")
        ->and(FeatureAccessService::planFeaturesCacheKey($planId))->not->toBe('admin:therapists:stats')
        ->and(FeatureAccessService::planFeaturesCacheKey($planId))->not->toStartWith('analytics:');
});

it('denies all feature checks when the therapist has no resolvable catalog plan', function (): void {
    $therapist = User::factory()->therapist()->create();
    $service = app(FeatureAccessService::class);

    expect($service->hasAutomation((int) $therapist->id))->toBeFalse()
        ->and($service->analyticsExportsEnabled((int) $therapist->id))->toBeFalse();

    foreach (featureAccessAllMetricKeys() as $key) {
        expect($service->hasAnalyticsMetric((int) $therapist->id, $key))->toBeFalse();
    }
});

it('denies all feature checks for manual plan_json-only subscriptions without plan_id', function (): void {
    $therapist = User::factory()->therapist()->create();

    Subscription::factory()->create([
        'therapist_id' => $therapist->id,
        'plan_id' => null,
        'plan_json' => ['type' => 'manual_extension', 'days_added' => 7],
    ]);

    $service = app(FeatureAccessService::class);

    expect($service->hasAutomation((int) $therapist->id))->toBeFalse()
        ->and($service->analyticsExportsEnabled((int) $therapist->id))->toBeFalse()
        ->and($service->hasAnalyticsMetric((int) $therapist->id, 'stat_cards'))->toBeFalse();
});

it('reflects Starter catalog flags for a therapist on the Starter plan', function (): void {
    $plan = SubscriptionPlan::factory()->create([
        'features' => SubscriptionPlanFeatureCatalog::starterFeatures(),
    ]);
    $therapist = therapistWithPlanSubscription($plan);
    $service = app(FeatureAccessService::class);
    $therapistUserId = (int) $therapist->id;

    expect($service->hasAutomation($therapistUserId))->toBeFalse()
        ->and($service->analyticsExportsEnabled($therapistUserId))->toBeFalse()
        ->and($service->hasAnalyticsMetric($therapistUserId, 'stat_cards'))->toBeTrue()
        ->and($service->hasAnalyticsMetric($therapistUserId, 'case_completion_rate'))->toBeTrue()
        ->and($service->documentExportsEnabled($therapistUserId))->toBeTrue()
        ->and($service->hasAnalyticsMetric($therapistUserId, 'session_busiest_days'))->toBeTrue()
        ->and($service->hasAnalyticsMetric($therapistUserId, 'unbooked_patients_list'))->toBeTrue()
        ->and($service->hasAnalyticsMetric($therapistUserId, 'session_peak_hours'))->toBeFalse()
        ->and($service->hasAnalyticsMetric($therapistUserId, 'case_opened_closed'))->toBeFalse()
        ->and($service->hasAnalyticsMetric($therapistUserId, 'exercise_library_usage'))->toBeFalse()
        ->and($service->hasAnalyticsMetric($therapistUserId, 'case_body_areas'))->toBeFalse();
});

it('resolves the catalog plan once per therapist per service instance', function (): void {
    $therapistUserId = 99;
    $plan = SubscriptionPlan::factory()->make([
        'id' => 1,
        'features' => SubscriptionPlanFeatureCatalog::basicFeatures(),
    ]);
    $subscription = Subscription::factory()->make([
        'therapist_id' => $therapistUserId,
        'plan_id' => (int) $plan->id,
    ]);
    $subscription->setRelation('plan', $plan);

    Cache::put(
        FeatureAccessService::planFeaturesCacheKey((int) $plan->id),
        SubscriptionPlanFeatureCatalog::basicFeatures(),
        FeatureAccessService::PLAN_FEATURES_TTL_SECONDS,
    );

    $repository = Mockery::mock(SubscriptionRepository::class);
    $repository->shouldReceive('findLatestPlanSubscriptionForTherapist')
        ->once()
        ->with($therapistUserId)
        ->andReturn($subscription);

    $service = new FeatureAccessService($repository);

    foreach (featureAccessAllMetricKeys() as $key) {
        expect($service->hasAnalyticsMetric($therapistUserId, $key))->toBeTrue();
    }

    expect($service->hasAnalyticsMetric($therapistUserId, 'stat_cards'))->toBeTrue();
});

it('reflects Basic catalog flags and all nine analytics metrics', function (): void {
    $plan = SubscriptionPlan::factory()->create([
        'features' => SubscriptionPlanFeatureCatalog::basicFeatures(),
    ]);
    $therapist = therapistWithPlanSubscription($plan);
    $service = app(FeatureAccessService::class);
    $therapistUserId = (int) $therapist->id;

    expect($service->hasAutomation($therapistUserId))->toBeTrue()
        ->and($service->analyticsExportsEnabled($therapistUserId))->toBeTrue();

    foreach (featureAccessAllMetricKeys() as $key) {
        expect($service->hasAnalyticsMetric($therapistUserId, $key))->toBeTrue();
    }
});

it('busts plan_features cache immediately when a plan is updated through SubscriptionPlanService', function (): void {
    $plan = SubscriptionPlan::factory()->create([
        'name' => 'Cache Bust Plan',
        'price' => 25.0,
        'max_patients' => 50,
        'max_storage_mb' => 1024,
        'has_1_month' => true,
        'has_12_month' => false,
        'features' => SubscriptionPlanFeatureCatalog::starterFeatures(),
    ]);
    $therapist = therapistWithPlanSubscription($plan);
    $service = app(FeatureAccessService::class);
    $therapistUserId = (int) $therapist->id;

    expect($service->hasAutomation($therapistUserId))->toBeFalse();

    Cache::put(
        FeatureAccessService::planFeaturesCacheKey((int) $plan->id),
        SubscriptionPlanFeatureCatalog::starterFeatures(),
        FeatureAccessService::PLAN_FEATURES_TTL_SECONDS,
    );

    $updatedFeatures = array_merge(
        SubscriptionPlanFeatureCatalog::starterFeatures(),
        ['automation_enabled' => true],
    );

    app(SubscriptionPlanService::class)->updatePlan(
        (int) $plan->id,
        new UpdateSubscriptionPlanDTO(
            name: (string) $plan->name,
            price: (float) $plan->price,
            maxPatients: (int) $plan->max_patients,
            maxStorageMb: (int) $plan->max_storage_mb,
            desc: $plan->desc,
            isActive: (bool) $plan->is_active,
            has1Month: (bool) $plan->has_1_month,
            has12Month: (bool) $plan->has_12_month,
            durationDays: $plan->duration_days,
            features: $updatedFeatures,
            featuresProvided: true,
        ),
    );

    // The automation edit's reminder reconcile may have read the plan again; the stale grant must be gone.
    expect(Cache::get(FeatureAccessService::planFeaturesCacheKey((int) $plan->id))['automation_enabled'] ?? null)->not->toBeFalse()
        ->and($service->hasAutomation($therapistUserId))->toBeTrue();
});
