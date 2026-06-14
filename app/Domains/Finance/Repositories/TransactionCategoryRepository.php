<?php

declare(strict_types=1);

namespace App\Domains\Finance\Repositories;

use App\Domains\Finance\Enums\TransactionType;
use App\Domains\Finance\Interface\Repositories\ITransactionCategoryRepository;
use App\Domains\Finance\Models\TransactionCategory;
use Illuminate\Support\Collection;

class TransactionCategoryRepository implements ITransactionCategoryRepository
{
    public function listForTherapist(int $therapistId, TransactionType $type): Collection
    {
        return TransactionCategory::query()
            ->where(fn ($q) => $q->whereNull('therapist_id')->orWhere('therapist_id', $therapistId))
            ->where('type', $type->value)
            ->orderBy('name')
            ->get();
    }

    public function nameExistsForTherapist(int $therapistId, TransactionType $type, string $name): bool
    {
        return TransactionCategory::query()
            ->where('therapist_id', $therapistId)
            ->where('type', $type->value)
            ->whereRaw('LOWER(name) = LOWER(?)', [$name])
            ->exists();
    }

    public function create(array $data): TransactionCategory
    {
        return TransactionCategory::create($data);
    }
}
