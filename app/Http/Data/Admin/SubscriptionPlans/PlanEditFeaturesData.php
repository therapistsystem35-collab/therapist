<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\SubscriptionPlans;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** What a plan unlocks. */
#[MapName(SnakeCaseMapper::class)]
final class PlanEditFeaturesData extends Data
{
    /**
     * @param  list<string>  $analyticsMetrics
     */
    public function __construct(
        public bool $automationEnabled,
        public bool $analyticsExportsEnabled,
        public bool $documentExportsEnabled,
        public bool $onlineBookingEnabled,
        public array $analyticsMetrics,
    ) {}
}
