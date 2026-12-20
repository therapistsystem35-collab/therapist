<?php

declare(strict_types=1);

namespace App\Http\Resources\Physio\Settings;

use App\Core\Support\EncryptedId;
use App\Domains\Finance\Enums\TransactionType;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The Categories tab for one type: `{type, rows}`, the therapist's own categories first, then the
 * system ones. Also the answer of every category write.
 */
final class TransactionCategoriesResource extends JsonResource
{
    /**
     * @param  list<array{id: int, name: string, isSystem: bool, transactionCount: int}>  $rows  TransactionCategoryService::getCategoriesForManagement()
     */
    public function __construct(private readonly TransactionType $type, array $rows)
    {
        parent::__construct($rows);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var list<array{id: int, name: string, isSystem: bool, transactionCount: int}> $rows */
        $rows = $this->resource;

        return [
            'type' => $this->type->value,
            'rows' => array_map(static fn (array $row): array => [...$row, 'id' => EncryptedId::encode((int) $row['id'])], $rows),
        ];
    }
}
