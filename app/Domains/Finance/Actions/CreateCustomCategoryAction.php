<?php

declare(strict_types=1);

namespace App\Domains\Finance\Actions;

use App\Domains\Finance\Enums\TransactionType;
use App\Domains\Finance\Services\TransactionCategoryService;
use App\Domains\Finance\Models\TransactionCategory;

class CreateCustomCategoryAction
{
    public function __construct(
        private readonly TransactionCategoryService $categoryService,
    ) {}

    /**
     * @param int $therapistId Therapist user id (`users.id`).
     */
    public function execute(string $name, TransactionType $type, int $therapistId): TransactionCategory
    {
        return $this->categoryService->createCustomCategory($name, $type, $therapistId);
    }
}
