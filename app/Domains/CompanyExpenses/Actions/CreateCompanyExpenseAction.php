<?php

declare(strict_types=1);

namespace App\Domains\CompanyExpenses\Actions;

use App\Domains\CompanyExpenses\DTO\CompanyExpenseData;
use App\Domains\CompanyExpenses\Models\CompanyExpense;
use App\Domains\CompanyExpenses\Repositories\Contracts\IExpenseCategoryRepository;
use App\Domains\CompanyExpenses\Services\CompanyExpenseService;
use InvalidArgumentException;

final class CreateCompanyExpenseAction
{
    public function __construct(
        private readonly CompanyExpenseService $expenseService,
        private readonly IExpenseCategoryRepository $categoryRepository,
    ) {}

    public function execute(CompanyExpenseData $data, ?int $createdBy): CompanyExpense
    {
        $category = $this->categoryRepository->find($data->expenseCategoryId);

        if ($category === null || ! $category->is_active) {
            throw new InvalidArgumentException('Please select a valid expense category.');
        }

        return $this->expenseService->create($data, $createdBy);
    }
}
