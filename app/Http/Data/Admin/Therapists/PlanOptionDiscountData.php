<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Therapists;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The discount running on a plan the admin can assign. */
#[MapOutputName(SnakeCaseMapper::class)]
final class PlanOptionDiscountData extends Data
{
    /**
     * @param  list<int>  $durations  the billing periods (months) it applies to
     */
    public function __construct(
        /** percentage or fixed */
        public string $type,
        public float $value,
        public string $label,
        public string $desc,
        public array $durations,
        public string $durationsLabel,
    ) {}
}
