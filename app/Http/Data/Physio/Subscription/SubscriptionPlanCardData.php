<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Subscription;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** A plan the therapist can buy (SubscriptionPlanPreviewService card + TherapistPlanChoicesPresenter). */
#[MapOutputName(SnakeCaseMapper::class)]
final class SubscriptionPlanCardData extends Data
{
    /**
     * @param  array<string, PlanPeriodData>  $periods  by billing period in months ("1", "12")
     * @param  array<string, string>  $newEndsAt  ISO 8601: the end date a payment confirmed now would give, by period in months
     * @param  list<PlanFeatureData>  $features
     */
    public function __construct(
        public string $id,
        public string $name,
        public string $desc,
        /** starter, basic or other */
        public string $tier,
        public int|float $monthlyPrice,
        public string $monthlyPriceLabel,
        public int $maxPatients,
        public int $maxStorageMb,
        public string $maxStorageLabel,
        public bool $isActive,
        /** The therapist's own plan. Ids are encrypted afresh on every read, so they cannot be compared. */
        public bool $isCurrent,
        public array $newEndsAt,
        /** The period is added to the old end date (before it, or in the grace). */
        public bool $addsToCurrentEnd,
        public array $periods,
        public ?PlanActiveDiscountData $activeDiscount,
        public array $features,
    ) {}

    /** @param  array<string, mixed>  $plan  a plan of TherapistPlanChoicesPresenter::plans() */
    public static function forPlan(array $plan): self
    {
        $periods = [];

        foreach ($plan['periods'] as $months => $period) {
            $periods[(string) $months] = PlanPeriodData::from($period);
        }

        return new self(
            id: (string) $plan['id'],
            name: (string) $plan['name'],
            desc: (string) $plan['desc'],
            tier: (string) $plan['tier'],
            monthlyPrice: $plan['monthly_price'],
            monthlyPriceLabel: (string) $plan['monthly_price_label'],
            maxPatients: (int) $plan['max_patients'],
            maxStorageMb: (int) $plan['max_storage_mb'],
            maxStorageLabel: (string) $plan['max_storage_label'],
            isActive: (bool) $plan['is_active'],
            isCurrent: (bool) $plan['is_current'],
            newEndsAt: (array) $plan['new_ends_at'],
            addsToCurrentEnd: (bool) $plan['adds_to_current_end'],
            periods: $periods,
            activeDiscount: $plan['active_discount'] === null ? null : PlanActiveDiscountData::from($plan['active_discount']),
            features: array_map(static fn (array $feature): PlanFeatureData => new PlanFeatureData((string) $feature['text'], (string) $feature['tone']), $plan['features']),
        );
    }
}
