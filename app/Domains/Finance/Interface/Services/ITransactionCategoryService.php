<?php

declare(strict_types=1);

namespace App\Domains\Finance\Interface\Services;

use App\Domains\Finance\Enums\TransactionType;
use App\Domains\Finance\Models\TransactionCategory;
use Illuminate\Support\Collection;

interface ITransactionCategoryService
{
    public function listForTherapist(int $therapistId, TransactionType $type): Collection;

    public function createCustomCategory(string $name, TransactionType $type, int $therapistId): TransactionCategory;
}
