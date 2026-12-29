<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\Support\EncryptedId;
use App\Domains\Finance\Enums\TransactionType;
use App\Domains\Finance\Exceptions\CategoryHasTransactionsException;
use App\Domains\Finance\Models\TransactionCategory;
use App\Domains\Finance\Requests\TransactionCategoryRules;
use App\Domains\Finance\Services\TransactionCategoryService;
use App\Http\Controllers\Api\Physio\Support\PhysioRecords;
use App\Http\Data\Physio\Settings\TransactionCategoriesData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Categories tab of the physio settings: income or expense categories, the therapist's own ones
 * editable. Every write answers the refreshed rows of the category's type. A category with
 * transactions can't be deleted (422 on `category`).
 */
final class PhysioCategorySettingsController
{
    public function __construct(private readonly TransactionCategoryService $categories) {}

    public function index(Request $request): JsonResponse
    {
        $user = PhysioRecords::therapist(requireActive: true);
        $type = $request->query('type') === 'expense' ? TransactionType::Expense : TransactionType::Income;

        return $this->rows((int) $user->id, $type);
    }

    public function store(Request $request): JsonResponse
    {
        $user = PhysioRecords::therapist(requireActive: true);
        Gate::authorize('create', TransactionCategory::class);
        $data = $request->validate(TransactionCategoryRules::store(), TransactionCategoryRules::messages());
        $type = TransactionType::from((string) $data['type']);

        $this->categories->createCustomCategory((string) $data['name'], $type, (int) $user->id);

        return $this->rows((int) $user->id, $type)->setStatusCode(201);
    }

    public function update(Request $request, string $category): JsonResponse
    {
        $user = PhysioRecords::therapist(requireActive: true);
        $row = $this->category($category);
        Gate::authorize('update', $row);
        $data = $request->validate(TransactionCategoryRules::update(), TransactionCategoryRules::messages());

        $this->categories->updateCustomCategory((int) $row->id, (string) $data['name'], (int) $user->id);

        return $this->rows((int) $user->id, $row->type);
    }

    public function destroy(string $category): JsonResponse
    {
        $user = PhysioRecords::therapist(requireActive: true);
        $row = $this->category($category);
        Gate::authorize('delete', $row);

        try {
            $this->categories->deleteCustomCategory((int) $row->id, (int) $user->id);
        } catch (CategoryHasTransactionsException) {
            throw ValidationException::withMessages([
                'category' => 'Cannot be deleted — this category has transactions.',
            ]);
        }

        return $this->rows((int) $user->id, $row->type);
    }

    private function category(string $category): TransactionCategory
    {
        $row = $this->categories->findById(EncryptedId::decode($category));
        abort_if($row === null, 404);

        return $row;
    }

    private function rows(int $therapistId, TransactionType $type): JsonResponse
    {
        return new JsonResponse(['data' => TransactionCategoriesData::forRows($type, $this->categories->getCategoriesForManagement($therapistId, $type))]);
    }
}
