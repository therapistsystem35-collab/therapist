<?php

declare(strict_types=1);

namespace App\Domains\CompanyExpenses\Services;

use App\Domains\CompanyExpenses\DTO\CompanyExpenseData;
use App\Domains\CompanyExpenses\Models\CompanyExpense;
use App\Domains\CompanyExpenses\Repositories\Contracts\ICompanyExpenseRepository;
use Carbon\CarbonImmutable;

final class CompanyExpenseService
{
    public function __construct(
        private readonly ICompanyExpenseRepository $expenseRepository,
    ) {}

    public function create(CompanyExpenseData $data, ?int $createdBy): CompanyExpense
    {
        $paidAt = CarbonImmutable::parse($data->paidAt);

        return $this->expenseRepository->create([
            'expense_category_id' => $data->expenseCategoryId,
            'payee' => $data->payee,
            'description' => $data->description,
            'amount' => $data->amount,
            'currency' => 'USD',
            'paid_at' => $paidAt->toDateString(),
            'created_by' => $createdBy,
        ])->load('category');
    }

    public function update(CompanyExpense $expense, CompanyExpenseData $data): CompanyExpense
    {
        $paidAt = CarbonImmutable::parse($data->paidAt);

        return $this->expenseRepository->update($expense, [
            'expense_category_id' => $data->expenseCategoryId,
            'payee' => $data->payee,
            'description' => $data->description,
            'amount' => $data->amount,
            'currency' => 'USD',
            'paid_at' => $paidAt->toDateString(),
        ]);
    }

    public function delete(CompanyExpense $expense): void
    {
        $this->expenseRepository->delete($expense);
    }
}
