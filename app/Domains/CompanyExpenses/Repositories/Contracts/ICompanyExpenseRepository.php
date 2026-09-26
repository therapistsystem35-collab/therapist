<?php

declare(strict_types=1);

namespace App\Domains\CompanyExpenses\Repositories\Contracts;

use App\Domains\CompanyExpenses\DTO\CompanyExpenseFilterData;
use App\Domains\CompanyExpenses\Models\CompanyExpense;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface ICompanyExpenseRepository
{
    /**
     * @return LengthAwarePaginator<int, CompanyExpense>
     */
    public function paginate(
        CompanyExpenseFilterData $filters,
        int $perPage,
        int $page = 1,
    ): LengthAwarePaginator;

    public function find(int $id): ?CompanyExpense;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): CompanyExpense;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(CompanyExpense $expense, array $attributes): CompanyExpense;

    public function delete(CompanyExpense $expense): bool;
}
