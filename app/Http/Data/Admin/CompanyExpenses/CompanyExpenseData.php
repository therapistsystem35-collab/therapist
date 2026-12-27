<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\CompanyExpenses;

use App\Core\Support\DisplayDate;
use App\Core\Support\EncryptedId;
use App\Domains\CompanyExpenses\Models\CompanyExpense;
use App\Domains\Finance\Support\CurrencyFormatter;
use Illuminate\Support\Str;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** One company expense (USD). */
#[MapOutputName(SnakeCaseMapper::class)]
final class CompanyExpenseData extends Data
{
    public function __construct(
        public string $id,
        public string $categoryId,
        public string $categoryName,
        public string $payee,
        public ?string $description,
        public ?string $descriptionShort,
        /** "125.50", for the edit form */
        public string $amount,
        public string $amountLabel,
        /** Y-m-d */
        public string $paidAt,
        public string $paidAtLabel,
    ) {}

    public static function forExpense(CompanyExpense $expense): self
    {
        $description = $expense->description;

        return new self(
            id: EncryptedId::encode((int) $expense->id),
            categoryId: EncryptedId::encode((int) $expense->expense_category_id),
            categoryName: $expense->category->name ?? '—',
            payee: (string) $expense->payee,
            description: $description,
            descriptionShort: filled($description) ? Str::limit((string) $description, 60) : null,
            amount: number_format((float) $expense->amount, 2, '.', ''),
            amountLabel: CurrencyFormatter::format((float) $expense->amount, 'USD'),
            paidAt: $expense->paid_at->toDateString(),
            paidAtLabel: $expense->paid_at->format(DisplayDate::FORMAT),
        );
    }
}
