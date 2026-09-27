<?php

declare(strict_types=1);

namespace App\Domains\Finance\DTO;

/**
 * Statement-scope period inputs (independent of the transactions table filter).
 */
final readonly class IncomeStatementPeriodCriteria
{
    public function __construct(
        public string $period,
        public string $dateFrom = '',
        public string $dateTo = '',
    ) {}

    public function hasCustomRange(): bool
    {
        return ! blank($this->dateFrom) && ! blank($this->dateTo);
    }
}
