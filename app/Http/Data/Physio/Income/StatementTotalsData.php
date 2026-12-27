<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Income;

use Spatie\LaravelData\Data;

/** The statement's totals (camelCase, as the page always read them), and the three totals formatted. */
final class StatementTotalsData extends Data
{
    /**
     * @param  list<ExpenseShareData>  $expenseBreakdown
     * @param  list<IncomeSeriesPointData>  $series
     */
    public function __construct(
        public float $totalRevenue,
        public float $totalExpenses,
        public float $netProfit,
        public float $marginPercent,
        public array $expenseBreakdown,
        public array $series,
        public string $revenue,
        public string $expenses,
        public string $profit,
    ) {}
}
