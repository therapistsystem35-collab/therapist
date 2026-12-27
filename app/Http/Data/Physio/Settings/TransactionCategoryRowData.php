<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Settings;

use Spatie\LaravelData\Data;

/** One income or expense category in the settings (keys in camelCase, as the page always read them). */
final class TransactionCategoryRowData extends Data
{
    public function __construct(
        public string $id,
        public string $name,
        public bool $isSystem,
        public int $transactionCount,
    ) {}
}
