<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\CompanyExpenses;

use App\Core\Support\DisplayDate;
use App\Core\Support\EncryptedId;
use App\Domains\CompanyExpenses\Models\CompanyExpense;
use App\Domains\Finance\Support\CurrencyFormatter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

/**
 * One row of the admin company expenses table. The expense must have its category loaded.
 *
 * @mixin CompanyExpense
 */
final class CompanyExpenseResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var CompanyExpense $expense */
        $expense = $this->resource;
        $description = $expense->description;

        return [
            'id' => EncryptedId::encode((int) $expense->id),
            'category_id' => EncryptedId::encode((int) $expense->expense_category_id),
            'category_name' => $expense->category?->name ?? '—',
            'payee' => (string) $expense->payee,
            'description' => $description,
            'description_short' => filled($description) ? Str::limit((string) $description, 60) : null,
            'amount' => number_format((float) $expense->amount, 2, '.', ''),
            'amount_label' => CurrencyFormatter::format((float) $expense->amount, 'USD'),
            'paid_at' => $expense->paid_at?->toDateString() ?? '',
            'paid_at_label' => $expense->paid_at?->format(DisplayDate::FORMAT) ?? '—',
        ];
    }
}
