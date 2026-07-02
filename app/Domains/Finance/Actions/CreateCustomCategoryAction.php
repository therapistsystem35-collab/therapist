<?php

declare(strict_types=1);

namespace App\Domains\Finance\Actions;

use App\Domains\Finance\Enums\TransactionType;
use App\Domains\Finance\Interface\Services\ITransactionCategoryService;
use App\Domains\Finance\Models\TransactionCategory;

class CreateCustomCategoryAction
{
    public function __construct(
        private readonly ITransactionCategoryService $categoryService,
    ) {}

    /**
     * @param int $therapistId Therapist user id (`users.id`).
     */
    public function execute(string $name, TransactionType $type, int $therapistId): TransactionCategory
    {
        return $this->categoryService->createCustomCategory($name, $type, $therapistId);
    }
}
