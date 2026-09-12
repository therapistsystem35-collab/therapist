<?php

declare(strict_types=1);

namespace App\Domains\Finance\Interface\Services;

use App\Domains\Finance\Enums\TransactionType;
use App\Domains\Finance\Models\TransactionCategory;
use Illuminate\Support\Collection;

interface ITransactionCategoryService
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

    /**
     * @return list<array{id: int, name: string, isSystem: bool, transactionCount: int}>
     */
    public function getCategoriesForManagement(int $therapistId, TransactionType $type): array;

    public function createCustomCategory(string $name, TransactionType $type, int $therapistId): TransactionCategory;

    public function updateCustomCategory(int $categoryId, string $name, int $therapistId): TransactionCategory;

    public function deleteCustomCategory(int $categoryId, int $therapistId): void;
}
