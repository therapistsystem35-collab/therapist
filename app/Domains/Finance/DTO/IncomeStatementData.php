<?php

declare(strict_types=1);

namespace App\Domains\Finance\DTO;

readonly class IncomeStatementData
{
    /**
     * @param  list<array{category: string, total: float}>                      $expenseBreakdown
     * @param  list<array{label: string, income: float, expense: float}>         $series
     */
    public function __construct(
        public float $totalRevenue,
        public float $totalExpenses,
        public float $netProfit,
        public float $marginPercent,
        public array $expenseBreakdown,
        public array $series,
    ) {}
}
