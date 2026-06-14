<?php

declare(strict_types=1);

namespace App\Domains\Finance\Interface\Repositories;

use App\Domains\Finance\Enums\TransactionType;
use App\Domains\Finance\Models\TransactionCategory;
use Illuminate\Support\Collection;

interface ITransactionCategoryRepository
{
    public function listForTherapist(int $therapistId, TransactionType $type): Collection;

    public function nameExistsForTherapist(int $therapistId, TransactionType $type, string $name): bool;

    public function create(array $data): TransactionCategory;
}
