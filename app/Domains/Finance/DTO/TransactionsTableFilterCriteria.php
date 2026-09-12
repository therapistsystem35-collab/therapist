<?php

declare(strict_types=1);

namespace App\Domains\Finance\DTO;

/**
 * Transactions-table filter inputs (independent of statement $period).
 */
final readonly class TransactionsTableFilterCriteria
{
    public function __construct(
        public string $filter,
        public ?string $from = null,
        public ?string $to = null,
    ) {}
}
