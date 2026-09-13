<?php

declare(strict_types=1);

namespace App\Domains\CompanyExpenses\Actions;

use App\Domains\CompanyExpenses\Repositories\Contracts\ICompanyExpenseRepository;
use App\Domains\CompanyExpenses\Services\CompanyExpenseService;
use InvalidArgumentException;

final class DeleteCompanyExpenseAction
{
    public function __construct(
        private readonly CompanyExpenseService $expenseService,
        private readonly ICompanyExpenseRepository $expenseRepository,
    ) {}

    public function execute(int $expenseId): void
    {
        $expense = $this->expenseRepository->find($expenseId);

        if ($expense === null) {
            throw new InvalidArgumentException('Expense not found.');
        }

        $this->expenseService->delete($expense);
    }
}
