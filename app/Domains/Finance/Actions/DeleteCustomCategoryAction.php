<?php

declare(strict_types=1);

namespace App\Domains\Finance\Actions;

use App\Domains\Finance\Services\TransactionCategoryService;

class DeleteCustomCategoryAction
{
    public function __construct(
        private readonly TransactionCategoryService $categoryService,
    ) {}

    /**
     * @param int $therapistId Therapist user id (`users.id`).
     */
    public function execute(int $categoryId, int $therapistId): void
    {
        $this->categoryService->deleteCustomCategory($categoryId, $therapistId);
    }
}
