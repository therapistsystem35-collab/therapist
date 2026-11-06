<?php

declare(strict_types=1);

namespace App\Domains\CompanyExpenses\Requests;

use App\Domains\CompanyExpenses\Support\ExpenseCategoryId;
use Closure;

/**
 * Admin company expenses: the expense form and the category form.
 */
final class CompanyExpenseRules
{
    /**
     * @param  list<int>  $categoryIds  categories the expense may use
     * @return array<string, list<mixed>>
     */
    public static function expense(array $categoryIds): array
    {
        return [
            'expense_category_id' => ['required', 'string', static function (string $attribute, mixed $value, Closure $fail) use ($categoryIds): void {
                $id = is_string($value) ? ExpenseCategoryId::tryDecode($value) : null;

                if ($id === null || ! in_array($id, $categoryIds, true)) {
                    $fail('Please select a valid category.');
                }
            }],
            'payee' => ['required', 'string', 'min:1', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:99999999.99'],
            'paid_at' => ['required', 'date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function expenseMessages(): array
    {
        return [
            'expense_category_id.required' => 'Category is required.',
            'payee.required' => 'Payee is required.',
            'amount.required' => 'Amount is required.',
            'paid_at.required' => 'Paid date is required.',
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function category(): array
    {
        return [
            'name' => ['required', 'string', 'min:1', 'max:255'],
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function categoryUpdate(): array
    {
        return [
            ...self::category(),
            'is_active' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function categoryMessages(): array
    {
        return [
            'name.required' => 'Category name is required.',
        ];
    }
}
