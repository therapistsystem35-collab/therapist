<?php

declare(strict_types=1);

namespace App\Domains\Finance\Services;

use App\Domains\Finance\Enums\TransactionType;
use App\Domains\Finance\Exceptions\CategoryHasTransactionsException;
use App\Domains\Finance\Models\TransactionCategory;
use App\Domains\Finance\Repositories\TransactionCategoryRepository;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TransactionCategoryService
{
    public function __construct(
        private readonly TransactionCategoryRepository $categoryRepository,
    ) {}

    public function listForTherapist(int $therapistId, TransactionType $type): Collection
    {
        return $this->categoryRepository->listForTherapist($therapistId, $type);
    }

    public function findById(int $id): ?TransactionCategory
    {
        return $this->categoryRepository->findById($id);
    }

    public function findSystemCategory(string $name, TransactionType $type): ?TransactionCategory
    {
        return $this->categoryRepository->findSystemCategory($name, $type);
    }

    public function firstOrCreateSystemCategory(string $name, TransactionType $type): TransactionCategory
    {
        return $this->categoryRepository->firstOrCreateSystemCategory($name, $type);
    }

    public function getCategoriesForManagement(int $therapistId, TransactionType $type): array
    {
        $categories = $this->categoryRepository->listForTherapist($therapistId, $type);
        $customIds = $categories
            ->filter(fn (TransactionCategory $c): bool => $c->therapist_id !== null)
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $counts = $this->categoryRepository->transactionCountsForCategories($customIds);

        return $categories
            ->sortBy([
                fn (TransactionCategory $c): int => $c->therapist_id === null ? 1 : 0,
                fn (TransactionCategory $c): string => mb_strtolower($c->name),
            ])
            ->values()
            ->map(fn (TransactionCategory $c): array => [
                'id' => (int) $c->id,
                'name' => $c->name,
                'isSystem' => $c->therapist_id === null,
                'transactionCount' => $counts[$c->id] ?? 0,
            ])
            ->all();
    }

    public function createCustomCategory(string $name, TransactionType $type, int $therapistId): TransactionCategory
    {
        $name = trim($name);

        if ($name === '') {
            throw ValidationException::withMessages([
                'newCategoryName' => 'Category name cannot be empty.',
            ]);
        }

        if ($this->categoryRepository->nameExistsForTherapist($therapistId, $type, $name)) {
            throw ValidationException::withMessages([
                'newCategoryName' => 'Category already exists.',
            ]);
        }

        try {
            // Inside its own (nested) transaction, so a violation only rolls back this insert.
            return DB::transaction(fn (): TransactionCategory => $this->categoryRepository->create([
                'therapist_id' => $therapistId,
                'type' => $type->value,
                'name' => $name,
            ]));
        } catch (UniqueConstraintViolationException) {
            // A concurrent request created the same name after the check above (unique index).
            throw ValidationException::withMessages([
                'newCategoryName' => 'Category already exists.',
            ]);
        }
    }

    public function updateCustomCategory(int $categoryId, string $name, int $therapistId): TransactionCategory
    {
        $category = $this->resolveOwnedCustomCategory($categoryId, $therapistId);
        $name = trim($name);

        if ($name === '') {
            throw ValidationException::withMessages([
                'categoryName' => 'Category name cannot be empty.',
            ]);
        }

        if ($this->categoryRepository->nameExistsForTherapistExcept(
            $therapistId,
            $category->type,
            $name,
            $categoryId,
        )) {
            throw ValidationException::withMessages([
                'categoryName' => 'Category already exists.',
            ]);
        }

        try {
            return DB::transaction(fn (): TransactionCategory => $this->categoryRepository->update($category, ['name' => $name]));
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'categoryName' => 'Category already exists.',
            ]);
        }
    }

    public function deleteCustomCategory(int $categoryId, int $therapistId): void
    {
        $category = $this->resolveOwnedCustomCategory($categoryId, $therapistId);

        $count = $this->categoryRepository->transactionCountsForCategories([$categoryId])[$categoryId] ?? 0;

        if ($count > 0) {
            throw new CategoryHasTransactionsException($count);
        }

        $this->categoryRepository->delete($category);
    }

    private function resolveOwnedCustomCategory(int $categoryId, int $therapistId): TransactionCategory
    {
        $category = $this->categoryRepository->findById($categoryId);

        if ($category === null) {
            throw ValidationException::withMessages([
                'categoryId' => 'Category not found.',
            ]);
        }

        if ($category->therapist_id !== $therapistId) {
            throw new AuthorizationException('You do not own this category.');
        }

        return $category;
    }
}
