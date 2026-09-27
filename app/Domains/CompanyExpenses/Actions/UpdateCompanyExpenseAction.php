<?php

declare(strict_types=1);

namespace App\Domains\CompanyExpenses\Actions;

use App\Domains\CompanyExpenses\DTO\CompanyExpenseData;
use App\Domains\CompanyExpenses\Models\CompanyExpense;
use App\Domains\CompanyExpenses\Repositories\Contracts\ICompanyExpenseRepository;
use App\Domains\CompanyExpenses\Repositories\Contracts\IExpenseCategoryRepository;
use App\Domains\CompanyExpenses\Services\CompanyExpenseService;
use InvalidArgumentException;

final class UpdateCompanyExpenseAction
{
    public function __construct(
        private readonly CompanyExpenseService $expenseService,
        private readonly ICompanyExpenseRepository $expenseRepository,
        private readonly IExpenseCategoryRepository $categoryRepository,
    ) {}

    public function execute(int $expenseId, CompanyExpenseData $data): CompanyExpense
    {
        $expense = $this->expenseRepository->find($expenseId);

        if ($expense === null) {
            throw new InvalidArgumentException('Expense not found.');
        }

        $category = $this->categoryRepository->find($data->expenseCategoryId);

        if ($category === null) {
            throw new InvalidArgumentException('Please select a valid expense category.');
        }

        if (! $category->is_active && $expense->expense_category_id !== $category->id) {
            throw new InvalidArgumentException('Please select an active expense category.');
        }

        return $this->expenseService->update($expense, $data);
    }
}
