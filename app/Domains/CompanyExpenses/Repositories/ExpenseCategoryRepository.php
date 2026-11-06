<?php

declare(strict_types=1);

namespace App\Domains\CompanyExpenses\Repositories;

use App\Domains\CompanyExpenses\Models\ExpenseCategory;
use Illuminate\Support\Collection;

final class ExpenseCategoryRepository
{
    /** @return Collection<int, ExpenseCategory> */
    public function listActive(): Collection
    {
        return ExpenseCategory::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
    }

    /** @return Collection<int, ExpenseCategory> */
    public function listAllOrdered(): Collection
    {
        return ExpenseCategory::query()
            ->orderBy('name')
            ->get();
    }

    public function find(int $id): ?ExpenseCategory
    {
        return ExpenseCategory::query()->find($id);
    }

    public function findBySlug(string $slug): ?ExpenseCategory
    {
        return ExpenseCategory::query()->where('slug', $slug)->first();
    }

    public function slugExists(string $slug, ?int $exceptId = null): bool
    {
        $query = ExpenseCategory::query()->where('slug', $slug);

        if ($exceptId !== null && $exceptId > 0) {
            $query->where('id', '!=', $exceptId);
        }

        return $query->exists();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): ExpenseCategory
    {
        return ExpenseCategory::query()->create($attributes);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(ExpenseCategory $category, array $attributes): ExpenseCategory
    {
        $category->fill($attributes);
        $category->save();

        return $category->refresh();
    }
}
