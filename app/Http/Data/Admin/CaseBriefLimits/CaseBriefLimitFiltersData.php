<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\CaseBriefLimits;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The list filters applied. */
#[MapOutputName(SnakeCaseMapper::class)]
final class CaseBriefLimitFiltersData extends Data
{
    public function __construct(
        public string $search,
        public string $status,
        public bool $hasActiveFilters,
    ) {}
}
