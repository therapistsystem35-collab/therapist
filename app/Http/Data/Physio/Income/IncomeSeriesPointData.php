<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Income;

use Spatie\LaravelData\Data;

/** One bar of the income and expense chart. */
final class IncomeSeriesPointData extends Data
{
    public function __construct(
        public string $label,
        public float $income,
        public float $expense,
    ) {}
}
