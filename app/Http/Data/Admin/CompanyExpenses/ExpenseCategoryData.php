<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\CompanyExpenses;

use App\Core\Support\EncryptedId;
use App\Domains\CompanyExpenses\Models\ExpenseCategory;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** A company expense category. */
#[MapOutputName(SnakeCaseMapper::class)]
final class ExpenseCategoryData extends Data
{
    public function __construct(
        public string $id,
        public string $name,
        public bool $isActive,
    ) {}

    public static function forCategory(ExpenseCategory $category): self
    {
        return new self(EncryptedId::encode((int) $category->id), (string) $category->name, (bool) $category->is_active);
    }
}
