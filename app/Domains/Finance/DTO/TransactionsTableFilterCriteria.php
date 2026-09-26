<?php

declare(strict_types=1);

namespace App\Domains\Finance\DTO;

/**
 * Transactions-table filter inputs (mirrors statement period sync).
 */
final readonly class TransactionsTableFilterCriteria
{
    public function __construct(
        public string $filter,
        public ?string $from = null,
        public ?string $to = null,
    ) {}
}
