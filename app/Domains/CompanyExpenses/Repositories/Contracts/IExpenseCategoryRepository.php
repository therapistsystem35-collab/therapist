<?php

declare(strict_types=1);

namespace App\Domains\CompanyExpenses\Repositories\Contracts;

use App\Domains\CompanyExpenses\Models\ExpenseCategory;
use Illuminate\Support\Collection;

interface IExpenseCategoryRepository
{
    /** @return Collection<int, ExpenseCategory> */
    public function listActive(): Collection;

    /** @return Collection<int, ExpenseCategory> */
    public function listAllOrdered(): Collection;

    public function find(int $id): ?ExpenseCategory;

    public function findBySlug(string $slug): ?ExpenseCategory;

    public function slugExists(string $slug, ?int $exceptId = null): bool;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): ExpenseCategory;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(ExpenseCategory $category, array $attributes): ExpenseCategory;
}
