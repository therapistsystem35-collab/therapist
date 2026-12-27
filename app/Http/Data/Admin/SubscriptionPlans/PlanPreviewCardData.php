<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\SubscriptionPlans;

use App\Core\Support\EncryptedId;
use App\Http\Data\Physio\Subscription\PlanActiveDiscountData;
use App\Http\Data\Physio\Subscription\PlanPeriodData;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** A plan card of the preview (SubscriptionPlanPreviewService). */
#[MapOutputName(SnakeCaseMapper::class)]
final class PlanPreviewCardData extends Data
{
    /**
     * @param  array<string, PlanPeriodData>  $periods  by billing period in months ("1", "12")
     */
    public function __construct(
        public string $id,
        public string $name,
        public string $desc,
        public int|float $monthlyPrice,
        public string $monthlyPriceLabel,
        public int $maxPatients,
        public int $maxStorageMb,
        public string $maxStorageLabel,
        public bool $isActive,
        public ?PlanActiveDiscountData $activeDiscount,
        public array $periods,
    ) {}

    /** @param  array<string, mixed>  $plan */
    public static function forPlan(array $plan): self
    {
        $periods = [];

        foreach ($plan['periods'] as $months => $period) {
            $periods[(string) $months] = PlanPeriodData::from($period);
        }

        return new self(
            id: EncryptedId::encode((int) $plan['id']),
            name: (string) $plan['name'],
            desc: (string) $plan['desc'],
            monthlyPrice: $plan['monthly_price'],
            monthlyPriceLabel: (string) $plan['monthly_price_label'],
            maxPatients: (int) $plan['max_patients'],
            maxStorageMb: (int) $plan['max_storage_mb'],
            maxStorageLabel: (string) $plan['max_storage_label'],
            isActive: (bool) $plan['is_active'],
            activeDiscount: $plan['active_discount'] === null ? null : PlanActiveDiscountData::from($plan['active_discount']),
            periods: $periods,
        );
    }
}
