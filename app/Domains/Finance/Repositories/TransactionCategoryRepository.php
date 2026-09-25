<?php

declare(strict_types=1);

namespace App\Domains\Finance\Repositories;

use App\Domains\Finance\Enums\TransactionType;
use App\Domains\Finance\Interface\Repositories\ITransactionCategoryRepository;
use App\Domains\Finance\Models\Transaction;
use App\Domains\Finance\Models\TransactionCategory;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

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

    public function findById(int $id): ?TransactionCategory
    {
        return TransactionCategory::query()->find($id);
    }

    public function findSystemCategory(string $name, TransactionType $type): ?TransactionCategory
    {
        return TransactionCategory::query()
            ->whereNull('therapist_id')
            ->where('type', $type->value)
            ->where('name', $name)
            ->first();
    }

    public function firstOrCreateSystemCategory(string $name, TransactionType $type): TransactionCategory
    {
        return TransactionCategory::firstOrCreate([
            'therapist_id' => null,
            'type' => $type->value,
            'name' => $name,
        ]);
    }

    public function nameExistsForTherapist(int $therapistId, TransactionType $type, string $name): bool
    {
        return TransactionCategory::query()
            ->where('therapist_id', $therapistId)
            ->where('type', $type->value)
            ->whereRaw('LOWER(name) = LOWER(?)', [$name])
            ->exists();
    }

    public function nameExistsForTherapistExcept(
        int $therapistId,
        TransactionType $type,
        string $name,
        int $exceptCategoryId,
    ): bool {
        return TransactionCategory::query()
            ->where('therapist_id', $therapistId)
            ->where('type', $type->value)
            ->where('id', '!=', $exceptCategoryId)
            ->whereRaw('LOWER(name) = LOWER(?)', [$name])
            ->exists();
    }

    public function transactionCountsForCategories(array $categoryIds): array
    {
        if ($categoryIds === []) {
            return [];
        }

        return Transaction::query()
            ->select('transaction_category_id', DB::raw('COUNT(*) as aggregate'))
            ->whereIn('transaction_category_id', $categoryIds)
            ->groupBy('transaction_category_id')
            ->pluck('aggregate', 'transaction_category_id')
            ->map(fn ($count): int => (int) $count)
            ->all();
    }

    public function create(array $data): TransactionCategory
    {
        return TransactionCategory::create($data);
    }

    public function update(TransactionCategory $category, array $data): TransactionCategory
    {
        $category->update($data);

        return $category->fresh() ?? $category;
    }

    public function delete(TransactionCategory $category): void
    {
        $category->delete();
    }
}
