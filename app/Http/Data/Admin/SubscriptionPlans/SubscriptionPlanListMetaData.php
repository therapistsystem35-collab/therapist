<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\SubscriptionPlans;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** Beside the plan list: whether any plan exists at all (filters aside), and the plan form catalog. */
#[MapOutputName(SnakeCaseMapper::class)]
final class SubscriptionPlanListMetaData extends Data
{
    public function __construct(
        public bool $hasAny,
        public PlanFeatureCatalogData $featureCatalog,
    ) {}
}
