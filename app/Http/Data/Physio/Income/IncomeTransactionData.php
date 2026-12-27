<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Income;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** One income or expense line of the statement. */
#[MapOutputName(SnakeCaseMapper::class)]
final class IncomeTransactionData extends Data
{
    public function __construct(
        public string $id,
        /** income or expense */
        public string $type,
        /** The description, or the category name when there is none. */
        public string $description,
        /** The category, when the description took its place. */
        public ?string $category,
        public string $categoryId,
        public string $date,
        /** Y-m-d, for the edit form. */
        public string $transactionDate,
        public string $amount,
        /** The amount as the edit form types it. */
        public string $amountInput,
    ) {}
}
