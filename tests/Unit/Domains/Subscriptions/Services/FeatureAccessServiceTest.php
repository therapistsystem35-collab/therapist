<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Actions\UpdateSubscriptionPlanAction;
use App\Domains\Subscriptions\DTO\UpdateSubscriptionPlanDTO;
use App\Domains\Subscriptions\Interface\Repositories\ISubscriptionRepository;
use App\Domains\Subscriptions\Interface\Services\IFeatureAccessService;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Services\FeatureAccessService;
use App\Domains\Subscriptions\Support\SubscriptionPlanFeatureCatalog;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Cache;

const FEATURE_ACCESS_ALL_METRIC_KEYS = [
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

function therapistWithPlanSubscription(SubscriptionPlan $plan): User
{
    $therapist = User::factory()->therapist()->create();

    Subscription::factory()->create([
        'therapist_id' => $therapist->id,
        'plan_id' => $plan->id,
    ]);

    return $therapist;
}

it('binds IFeatureAccessService to FeatureAccessService', function (): void {
    expect(app(IFeatureAccessService::class))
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
    $service = app(IFeatureAccessService::class);

    expect($service->hasAutomation((int) $therapist->id))->toBeFalse()
        ->and($service->analyticsExportsEnabled((int) $therapist->id))->toBeFalse();

    foreach (FEATURE_ACCESS_ALL_METRIC_KEYS as $key) {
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

    $service = app(IFeatureAccessService::class);

    expect($service->hasAutomation((int) $therapist->id))->toBeFalse()
        ->and($service->analyticsExportsEnabled((int) $therapist->id))->toBeFalse()
        ->and($service->hasAnalyticsMetric((int) $therapist->id, 'stat_cards'))->toBeFalse();
});

it('reflects Starter catalog flags for a therapist on the Starter plan', function (): void {
    $plan = SubscriptionPlan::factory()->create([
        'features' => SubscriptionPlanFeatureCatalog::starterFeatures(),
    ]);
    $therapist = therapistWithPlanSubscription($plan);
    $service = app(IFeatureAccessService::class);
    $therapistUserId = (int) $therapist->id;

    expect($service->hasAutomation($therapistUserId))->toBeFalse()
        ->and($service->analyticsExportsEnabled($therapistUserId))->toBeFalse()
        ->and($service->hasAnalyticsMetric($therapistUserId, 'stat_cards'))->toBeTrue()
        ->and($service->hasAnalyticsMetric($therapistUserId, 'session_status_breakdown'))->toBeTrue()
        ->and($service->hasAnalyticsMetric($therapistUserId, 'case_body_areas'))->toBeTrue()
        ->and($service->hasAnalyticsMetric($therapistUserId, 'case_severity'))->toBeTrue()
        ->and($service->hasAnalyticsMetric($therapistUserId, 'case_completion_rate'))->toBeTrue()
        ->and($service->hasAnalyticsMetric($therapistUserId, 'session_peak_hours'))->toBeFalse()
        ->and($service->hasAnalyticsMetric($therapistUserId, 'session_busiest_days'))->toBeFalse()
        ->and($service->hasAnalyticsMetric($therapistUserId, 'case_opened_closed'))->toBeFalse()
        ->and($service->hasAnalyticsMetric($therapistUserId, 'inactive_patients_list'))->toBeFalse();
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

    $repository = Mockery::mock(ISubscriptionRepository::class);
    $repository->shouldReceive('findLatestPlanSubscriptionForTherapist')
        ->once()
        ->with($therapistUserId)
        ->andReturn($subscription);

    $service = new FeatureAccessService($repository);

    foreach (FEATURE_ACCESS_ALL_METRIC_KEYS as $key) {
        expect($service->hasAnalyticsMetric($therapistUserId, $key))->toBeTrue();
    }

    expect($service->hasAnalyticsMetric($therapistUserId, 'stat_cards'))->toBeTrue();
});

it('reflects Basic catalog flags and all nine analytics metrics', function (): void {
    $plan = SubscriptionPlan::factory()->create([
        'features' => SubscriptionPlanFeatureCatalog::basicFeatures(),
    ]);
    $therapist = therapistWithPlanSubscription($plan);
    $service = app(IFeatureAccessService::class);
    $therapistUserId = (int) $therapist->id;

    expect($service->hasAutomation($therapistUserId))->toBeTrue()
        ->and($service->analyticsExportsEnabled($therapistUserId))->toBeTrue();

    foreach (FEATURE_ACCESS_ALL_METRIC_KEYS as $key) {
        expect($service->hasAnalyticsMetric($therapistUserId, $key))->toBeTrue();
    }
});

it('busts plan_features cache immediately when a plan is updated through UpdateSubscriptionPlanAction', function (): void {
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
    $service = app(IFeatureAccessService::class);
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

    app(UpdateSubscriptionPlanAction::class)->execute(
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

    expect(Cache::has(FeatureAccessService::planFeaturesCacheKey((int) $plan->id)))->toBeFalse()
        ->and($service->hasAutomation($therapistUserId))->toBeTrue();
});
