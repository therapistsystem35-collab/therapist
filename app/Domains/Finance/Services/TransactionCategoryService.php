<?php

declare(strict_types=1);

namespace App\Domains\Finance\Services;

use App\Domains\Finance\Enums\TransactionType;
use App\Domains\Finance\Interface\Repositories\ITransactionCategoryRepository;
use App\Domains\Finance\Interface\Services\ITransactionCategoryService;
use App\Domains\Finance\Models\TransactionCategory;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class TransactionCategoryService implements ITransactionCategoryService
{
    public function __construct(
        private readonly ITransactionCategoryRepository $categoryRepository,
    ) {}

    public function listForTherapist(int $therapistId, TransactionType $type): Collection
    {
        return $this->categoryRepository->listForTherapist($therapistId, $type);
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

        return $this->categoryRepository->create([
            'therapist_id' => $therapistId,
            'type'         => $type->value,
            'name'         => $name,
        ]);
    }
}
