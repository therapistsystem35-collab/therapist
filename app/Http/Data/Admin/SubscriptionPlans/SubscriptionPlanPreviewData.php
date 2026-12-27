<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\SubscriptionPlans;

use Spatie\LaravelData\Data;

/**
 * GET /api/admin/subscription-plans/preview: the plans as therapists see them. `periods` of each plan is keyed by
 * months ("1", "12"), as the preview reads it (JsonResource used to renumber it into a list).
 */
final class SubscriptionPlanPreviewData extends Data
{
    /**
     * @param  list<int>  $periods
     * @param  list<PlanPreviewCardData>  $plans
     */
    public function __construct(
        public array $periods,
        public array $plans,
    ) {}

    /** @param  array{periods: list<int>, plans: list<array<string, mixed>>}  $payload  SubscriptionPlanPreviewService::buildPreviewPayload() */
    public static function forPayload(array $payload): self
    {
        return new self(
            periods: $payload['periods'],
            plans: array_map(PlanPreviewCardData::forPlan(...), $payload['plans']),
        );
    }
}
