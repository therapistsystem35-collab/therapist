<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\SubscriptionPlans;

use App\Domains\Subscriptions\Support\SubscriptionPlanFeatureCatalog;
use App\Domains\Subscriptions\Support\SubscriptionPlanFormMapper;
use App\Http\Data\Shared\KeyLabelData;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** What the plan form needs: the analytics metrics, which depend on which, the defaults and the field limits. */
#[MapOutputName(SnakeCaseMapper::class)]
final class PlanFeatureCatalogData extends Data
{
    /**
     * @param  list<KeyLabelData>  $metrics
     * @param  list<list<string>>  $dependencyPairs  [metric, metric it needs]
     * @param  array<string, int|float>  $constraints  field limits by name
     */
    public function __construct(
        public array $metrics,
        public array $dependencyPairs,
        public PlanEditFeaturesData $defaults,
        public array $constraints,
    ) {}

    public static function build(): self
    {
        return new self(
            metrics: KeyLabelData::collect(SubscriptionPlanFeatureCatalog::analyticsMetricOptions()),
            dependencyPairs: SubscriptionPlanFeatureCatalog::METRIC_DEPENDENCY_PAIRS,
            defaults: PlanEditFeaturesData::from(SubscriptionPlanFeatureCatalog::defaultFeatures()),
            constraints: SubscriptionPlanFormMapper::planFieldConstraints(),
        );
    }
}
