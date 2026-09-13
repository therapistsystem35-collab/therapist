<?php

declare(strict_types=1);

namespace App\Domains\Finance\Actions;

use App\Domains\Finance\Services\TransactionCategoryService;
use App\Domains\Finance\Models\TransactionCategory;

class UpdateCustomCategoryAction
{
    public function __construct(
        private readonly TransactionCategoryService $categoryService,
    ) {}

    /**
     * @param int $therapistId Therapist user id (`users.id`).
     */
    public function execute(int $categoryId, string $name, int $therapistId): TransactionCategory
    {
        return $this->categoryService->updateCustomCategory($categoryId, $name, $therapistId);
    }
}
