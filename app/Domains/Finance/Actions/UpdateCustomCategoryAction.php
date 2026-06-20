<?php

declare(strict_types=1);

namespace App\Domains\Finance\Actions;

use App\Domains\Finance\Interface\Services\ITransactionCategoryService;
use App\Domains\Finance\Models\TransactionCategory;

class UpdateCustomCategoryAction
{
    public function __construct(
        private readonly ITransactionCategoryService $categoryService,
    ) {}

    public function execute(int $categoryId, string $name, int $therapistId): TransactionCategory
    {
        return $this->categoryService->updateCustomCategory($categoryId, $name, $therapistId);
    }
}
