<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Income;

use Spatie\LaravelData\Data;

/** Expenses of one category over the period. */
final class ExpenseShareData extends Data
{
    public function __construct(
        public string $category,
        public float $total,
    ) {}
}
