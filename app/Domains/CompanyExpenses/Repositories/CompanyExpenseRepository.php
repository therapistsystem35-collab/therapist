<?php

declare(strict_types=1);

namespace App\Domains\CompanyExpenses\Repositories;

use App\Domains\CompanyExpenses\DTO\CompanyExpenseFilterData;
use App\Domains\CompanyExpenses\Models\CompanyExpense;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

final class CompanyExpenseRepository
{
    /**
     * @return LengthAwarePaginator<int, CompanyExpense>
     */
    public function paginate(
        CompanyExpenseFilterData $filters,
        int $perPage,
        int $page = 1,
    ): LengthAwarePaginator {
        return $this->filteredQuery($filters)
            ->paginate(
                perPage: $perPage,
                pageName: 'companyExpensesPage',
                page: $page,
            );
    }

    public function find(int $id): ?CompanyExpense
    {
        return CompanyExpense::query()
            ->with('category')
            ->find($id);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): CompanyExpense
    {
        return CompanyExpense::query()->create($attributes);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(CompanyExpense $expense, array $attributes): CompanyExpense
    {
        $expense->fill($attributes);
        $expense->save();

        return $expense->refresh()->load('category');
    }

    public function delete(CompanyExpense $expense): bool
    {
        return (bool) $expense->delete();
    }

    private function filteredQuery(CompanyExpenseFilterData $filters): Builder
    {
        $query = CompanyExpense::query()->with('category');

        if ($filters->categoryId !== null && $filters->categoryId > 0) {
            $query->where('expense_category_id', $filters->categoryId);
        }

        if ($filters->paidAtFrom !== null && $filters->paidAtFrom !== '') {
            $query->whereDate('paid_at', '>=', $filters->paidAtFrom);
        }

        if ($filters->paidAtTo !== null && $filters->paidAtTo !== '') {
            $query->whereDate('paid_at', '<=', $filters->paidAtTo);
        }

        return $query->orderByDesc('paid_at')->orderByDesc('id');
    }
}
