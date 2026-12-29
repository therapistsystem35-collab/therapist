<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Subscription;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** A plan's price for one billing period: the total, and the per-month figure the card shows. */
#[MapName(SnakeCaseMapper::class)]
final class PlanPeriodData extends Data
{
    public function __construct(
        /** The plan sells this period. */
        public bool $available,
        public int $months,
        public string $periodLabel,
        public bool $hasDiscount,
        public ?PlanPeriodDiscountData $discount,
        public int|float $baseTotal,
        public string $baseTotalLabel,
        public int|float $discountedTotal,
        public string $discountedTotalLabel,
        public int|float $baseDisplayTotal,
        public string $baseDisplayLabel,
        public int|float $discountedDisplayTotal,
        public string $discountedDisplayLabel,
        public string $supportingPriceLabel,
    ) {}
}
