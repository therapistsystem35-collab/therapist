<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Settings;

use App\Core\Support\EncryptedId;
use App\Domains\Finance\Enums\TransactionType;
use Spatie\LaravelData\Data;

/** GET /api/physio/settings/categories/{type}: the income or expense categories. */
final class TransactionCategoriesData extends Data
{
    /**
     * @param  list<TransactionCategoryRowData>  $rows
     */
    public function __construct(
        /** income or expense (TransactionType) */
        public string $type,
        public array $rows,
    ) {}

    /**
     * @param  list<array{id: int, name: string, isSystem: bool, transactionCount: int}>  $rows  TransactionCategoryService::getCategoriesForManagement()
     */
    public static function forRows(TransactionType $type, array $rows): self
    {
        return new self($type->value, array_map(static fn (array $row): TransactionCategoryRowData => new TransactionCategoryRowData(
            id: EncryptedId::encode((int) $row['id']),
            name: (string) $row['name'],
            isSystem: (bool) $row['isSystem'],
            transactionCount: (int) $row['transactionCount'],
        ), $rows));
    }
}
