<?php

declare(strict_types=1);

namespace App\Domains\Finance\Exceptions;

use RuntimeException;

class CategoryHasTransactionsException extends RuntimeException
{
    public function __construct(public readonly int $transactionCount)
    {
        parent::__construct("Category has {$transactionCount} transactions.");
    }
}
