<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\CompanyExpenses;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The filters applied. */
#[MapOutputName(SnakeCaseMapper::class)]
final class CompanyExpenseFiltersData extends Data
{
    public function __construct(
        /** all, or an encrypted category id */
        public string $category,
        public string $preset,
        public string $dateFrom,
        public string $dateTo,
        public bool $hasActiveFilters,
    ) {}
}
