<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\SubscriptionPlans;

use App\Http\Data\Shared\OptionData;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The plan page's discount form setup and the subscription list's page. */
#[MapOutputName(SnakeCaseMapper::class)]
final class PlanDetailsMetaData extends Data
{
    /**
     * @param  array<string, int|float>  $discountConstraints
     * @param  list<OptionData>  $discountTypes
     * @param  array{total: int, per_page: int, current_page: int, has_more: bool}  $subscriptions
     */
    public function __construct(
        public PlanFeatureCatalogData $featureCatalog,
        public array $discountConstraints,
        public int $discountTotal,
        public bool $hasActiveDiscount,
        public array $discountTypes,
        public array $subscriptions,
    ) {}
}
