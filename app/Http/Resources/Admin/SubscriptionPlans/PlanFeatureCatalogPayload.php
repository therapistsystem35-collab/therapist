<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\SubscriptionPlans;

use App\Domains\Subscriptions\Support\SubscriptionPlanFeatureCatalog;
use App\Domains\Subscriptions\Support\SubscriptionPlanFormMapper;

/**
 * What the plan form needs: the field limits, the "Plan feature access" metric list, the metric pairs that
 * only work together, and the features a new plan starts with.
 */
final class PlanFeatureCatalogPayload
{
    /**
     * @return array{metrics: list<array{key: string, label: string}>, dependency_pairs: list<array{0: string, 1: string}>, defaults: array<string, mixed>, constraints: array<string, int|float>}
     */
    public static function build(): array
    {
        return [
            'metrics' => SubscriptionPlanFeatureCatalog::analyticsMetricOptions(),
            'dependency_pairs' => SubscriptionPlanFeatureCatalog::METRIC_DEPENDENCY_PAIRS,
            'defaults' => SubscriptionPlanFeatureCatalog::defaultFeatures(),
            'constraints' => SubscriptionPlanFormMapper::planFieldConstraints(),
        ];
    }
}
