<?php

declare(strict_types=1);

namespace App\Domains\Finance\Interface\Repositories;

use App\Domains\Finance\Enums\TransactionType;
use App\Domains\Finance\Models\TransactionCategory;
use Illuminate\Support\Collection;

interface ITransactionCategoryRepository
{
    /**
     * `$therapistId` is the therapist's `users.id` (matches non-null `transaction_categories.therapist_id`).
     */
    public function listForTherapist(int $therapistId, TransactionType $type): Collection;

    public function findById(int $id): ?TransactionCategory;

    public function findSystemCategory(string $name, TransactionType $type): ?TransactionCategory;

    /**
     * Same lookup as {@see findSystemCategory()}, but provisions the system
     * row when the environment was never seeded.
     */
    public function firstOrCreateSystemCategory(string $name, TransactionType $type): TransactionCategory;

    public function nameExistsForTherapist(int $therapistId, TransactionType $type, string $name): bool;

    public function nameExistsForTherapistExcept(
        int $therapistId,
        TransactionType $type,
        string $name,
        int $exceptCategoryId,
    ): bool;

    /**
     * @param  list<int>  $categoryIds
     * @return array<int, int>
     */
    public function transactionCountsForCategories(array $categoryIds): array;

    public function create(array $data): TransactionCategory;

    public function update(TransactionCategory $category, array $data): TransactionCategory;

    public function delete(TransactionCategory $category): void;
}
