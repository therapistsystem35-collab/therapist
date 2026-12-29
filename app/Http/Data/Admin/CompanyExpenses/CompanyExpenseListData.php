<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\CompanyExpenses;

use App\Core\Support\EncryptedId;
use App\Domains\CompanyExpenses\Models\CompanyExpense;
use App\Domains\CompanyExpenses\Models\ExpenseCategory;
use Illuminate\Support\Collection;
use Spatie\LaravelData\Data;

/** GET /api/admin/company-expenses: one page of expenses, the categories and the filters. */
final class CompanyExpenseListData extends Data
{
    /**
     * @param  list<CompanyExpenseData>  $expenses
     * @param  list<ExpenseCategoryData>  $categories
     */
    public function __construct(
        public array $expenses,
        public array $categories,
        public CompanyExpenseFiltersData $filters,
    ) {}

    /**
     * @param  list<CompanyExpense>  $expenses
     * @param  Collection<int, ExpenseCategory>  $categories
     */
    public static function forPage(array $expenses, Collection $categories, ?int $categoryId, string $preset, ?string $from, ?string $to): self
    {
        return new self(
            expenses: array_map(CompanyExpenseData::forExpense(...), $expenses),
            categories: $categories->map(static fn (ExpenseCategory $category): ExpenseCategoryData => ExpenseCategoryData::forCategory($category))->values()->all(),
            filters: new CompanyExpenseFiltersData(
                category: $categoryId === null ? 'all' : EncryptedId::encode($categoryId),
                preset: $preset,
                dateFrom: $preset === 'custom' ? (string) ($from ?? '') : '',
                dateTo: $preset === 'custom' ? (string) ($to ?? '') : '',
                hasActiveFilters: $categoryId !== null || ($preset !== 'all' && $from !== null && $to !== null),
            ),
        );
    }
}
