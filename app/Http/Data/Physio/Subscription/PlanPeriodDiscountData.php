<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Subscription;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** A discount on a plan's billing period. */
#[MapName(SnakeCaseMapper::class)]
final class PlanPeriodDiscountData extends Data
{
    public function __construct(
        public string $label,
        /** Y-m-d */
        public ?string $expiryDate,
        public string $expiryLabel,
    ) {}
}
