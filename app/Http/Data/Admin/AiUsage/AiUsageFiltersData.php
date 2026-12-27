<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\AiUsage;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The filters applied, normalised. */
#[MapOutputName(SnakeCaseMapper::class)]
final class AiUsageFiltersData extends Data
{
    public function __construct(
        /** weekly, monthly or yearly */
        public string $period,
        public string $dateFrom,
        public string $dateTo,
        /** all, request_1 or request_2 */
        public string $label,
        /** all, success or failed */
        public string $status,
        public bool $hasActiveFilters,
    ) {}
}
