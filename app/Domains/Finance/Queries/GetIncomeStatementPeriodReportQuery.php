<?php

declare(strict_types=1);

namespace App\Domains\Finance\Queries;

use App\Domains\Finance\DTO\IncomeStatementData;
use App\Domains\Finance\DTO\IncomeStatementPeriodCriteria;
use App\Domains\Finance\DTO\IncomeStatementPeriodRange;
use App\Domains\Finance\Interface\Services\ITransactionService;
use App\Domains\Finance\Support\IncomeStatementPeriodResolver;

/**
 * Assembles Physio Income Statement stats + chart series for a period.
 * Uses cached stat cards (same path as the Livewire page historically).
 */
final class GetIncomeStatementPeriodReportQuery
{
    public function __construct(
        private readonly ITransactionService $transactions,
        private readonly IncomeStatementPeriodResolver $periods,
    ) {}

    public function execute(
        int $therapistId,
        IncomeStatementPeriodCriteria $criteria,
    ): IncomeStatementData {
        $range = $this->periods->resolve($criteria);

        $statCards = $this->transactions->getCachedStatCardTotals(
            $therapistId,
            $range->from,
            $range->to,
        );
        $charts = $this->transactions->getChartDataForPeriod(
            $therapistId,
            $range->from,
            $range->to,
            $range->bucket,
        );

        return new IncomeStatementData(
            totalRevenue: (float) $statCards['totalRevenue'],
            totalExpenses: (float) $statCards['totalExpenses'],
            netProfit: (float) $statCards['netProfit'],
            marginPercent: (float) $statCards['marginPercent'],
            expenseBreakdown: $charts['expenseBreakdown'],
            series: $charts['series'],
        );
    }

    public function resolveRange(IncomeStatementPeriodCriteria $criteria): IncomeStatementPeriodRange
    {
        return $this->periods->resolve($criteria);
    }
}
