<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\CompanyExpenses;

use App\Core\Support\EncryptedId;
use App\Domains\CompanyExpenses\Models\ExpenseCategory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ExpenseCategory
 */
final class ExpenseCategoryResource extends JsonResource
{
    /**
     * @return array{id: string, name: string, is_active: bool}
     */
    public function toArray(Request $request): array
    {
        /** @var ExpenseCategory $category */
        $category = $this->resource;

        return [
            'id' => EncryptedId::encode((int) $category->id),
            'name' => (string) $category->name,
            'is_active' => (bool) $category->is_active,
        ];
    }
}
