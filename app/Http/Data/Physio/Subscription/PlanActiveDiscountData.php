<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Subscription;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The discount running on a plan, and the billing periods (months) it applies to. */
#[MapName(SnakeCaseMapper::class)]
final class PlanActiveDiscountData extends Data
{
    /**
     * @param  list<int>  $periods
     */
    public function __construct(
        public string $label,
        public ?string $expiryDate,
        public string $expiryLabel,
        public array $periods,
        public string $periodsLabel,
    ) {}
}
