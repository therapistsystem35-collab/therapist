<?php

declare(strict_types=1);

namespace App\Domains\Finance\Enums;

enum TransactionType: string
{
    case Income  = 'income';
    case Expense = 'expense';
}
