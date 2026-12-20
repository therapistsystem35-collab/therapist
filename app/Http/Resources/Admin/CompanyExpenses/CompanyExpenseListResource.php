<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\CompanyExpenses;

use App\Core\Support\EncryptedId;
use App\Domains\CompanyExpenses\Models\CompanyExpense;
use App\Domains\CompanyExpenses\Models\ExpenseCategory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * The admin company expenses page: one page of expenses, every category and the applied filters.
 */
final class CompanyExpenseListResource extends JsonResource
{
    /**
     * @param  Collection<int, CompanyExpense>  $expenses
     * @param  Collection<int, ExpenseCategory>  $categories
     */
    public function __construct(
        private readonly Collection $expenses,
        private readonly Collection $categories,
        private readonly ?int $categoryId,
        private readonly string $preset,
        private readonly ?string $from,
        private readonly ?string $to,
    ) {
        parent::__construct($expenses);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'expenses' => CompanyExpenseResource::collection($this->expenses)->resolve($request),
            'categories' => ExpenseCategoryResource::collection($this->categories)->resolve($request),
            'filters' => [
                'category' => $this->categoryId === null ? 'all' : EncryptedId::encode($this->categoryId),
                'preset' => $this->preset,
                'date_from' => $this->preset === 'custom' ? (string) ($this->from ?? '') : '',
                'date_to' => $this->preset === 'custom' ? (string) ($this->to ?? '') : '',
                'has_active_filters' => $this->categoryId !== null || ($this->preset !== 'all' && $this->from !== null && $this->to !== null),
            ],
        ];
    }
}
