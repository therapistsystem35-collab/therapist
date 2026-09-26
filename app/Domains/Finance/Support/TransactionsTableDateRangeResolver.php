<?php

declare(strict_types=1);

namespace App\Domains\Finance\Support;

use App\Domains\Finance\DTO\TransactionsTableFilterCriteria;
use Illuminate\Support\Carbon;

/**
 * Resolves the transactions-table date window from the statement period sync.
 * Null means unbounded ("all") — retained for resolver completeness; UI uses statement periods only.
 */
final class TransactionsTableDateRangeResolver
{
    /**
     * @return array{0: Carbon, 1: Carbon}|null
     */
    public function resolve(
        TransactionsTableFilterCriteria $criteria,
        ?Carbon $now = null,
    ): ?array {
        $now ??= Carbon::now();

        if (
            $criteria->filter === 'custom'
            && ! blank($criteria->from)
            && ! blank($criteria->to)
        ) {
            return [
                Carbon::parse((string) $criteria->from)->startOfDay(),
                Carbon::parse((string) $criteria->to)->endOfDay(),
            ];
        }

        return match ($criteria->filter) {
            'daily' => [
                $now->copy()->startOfDay(),
                $now->copy()->endOfDay(),
            ],
            'weekly' => IncomeStatementPeriodResolver::currentWeekRange($now),
            'yearly' => [
                $now->copy()->startOfYear(),
                $now->copy()->endOfYear(),
            ],
            'all' => null,
            default => [
                $now->copy()->startOfMonth(),
                $now->copy()->endOfMonth(),
            ],
        };
    }
}
