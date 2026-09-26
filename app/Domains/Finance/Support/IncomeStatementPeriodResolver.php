<?php

declare(strict_types=1);

namespace App\Domains\Finance\Support;

use App\Domains\Finance\DTO\IncomeStatementPeriodCriteria;
use App\Domains\Finance\DTO\IncomeStatementPeriodRange;
use Illuminate\Support\Carbon;

/**
 * Resolves Income Statement date window + chart bucket from period / custom range.
 */
final class IncomeStatementPeriodResolver
{
    public function resolve(
        IncomeStatementPeriodCriteria $criteria,
        ?Carbon $now = null,
    ): IncomeStatementPeriodRange {
        $now ??= Carbon::now();
        [$from, $to] = $this->resolveDateRange($criteria, $now);

        return new IncomeStatementPeriodRange(
            from: $from,
            to: $to,
            bucket: $this->resolveBucket($criteria),
        );
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    public function resolveDateRange(
        IncomeStatementPeriodCriteria $criteria,
        ?Carbon $now = null,
    ): array {
        $now ??= Carbon::now();

        if ($criteria->hasCustomRange()) {
            return [
                Carbon::parse($criteria->dateFrom)->startOfDay(),
                Carbon::parse($criteria->dateTo)->endOfDay(),
            ];
        }

        return match ($criteria->period) {
            'weekly' => self::currentWeekRange($now),
            'yearly' => [
                $now->copy()->startOfYear(),
                $now->copy()->endOfYear(),
            ],
            default => [
                $now->copy()->startOfMonth(),
                $now->copy()->endOfMonth(),
            ],
        };
    }

    public function resolveBucket(IncomeStatementPeriodCriteria $criteria): string
    {
        if ($criteria->hasCustomRange()) {
            return 'day';
        }

        return match ($criteria->period) {
            'weekly' => 'day',
            'yearly' => 'month',
            default => 'week',
        };
    }

    /**
     * Mon–Sun week aligned with the Physio Income Statement calendar.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public static function currentWeekRange(?Carbon $now = null): array
    {
        $now ??= Carbon::now();

        return [
            $now->copy()->startOfWeek(Carbon::MONDAY),
            $now->copy()->endOfWeek(Carbon::SUNDAY),
        ];
    }
}
