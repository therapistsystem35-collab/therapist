<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\Support\EncryptedId;
use App\Domains\Finance\Enums\TransactionType;
use App\Domains\Finance\Exceptions\CategoryHasTransactionsException;
use App\Domains\Finance\Models\TransactionCategory;
use App\Domains\Finance\Services\TransactionCategoryService;
use App\Domains\Users\Models\User;
use App\Http\Support\Spa\SpaEncryptedId;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class PhysioTransactionCategoriesController extends Controller
{
    public function index(Request $request, TransactionCategoryService $service): JsonResponse
    {
        Gate::authorize('viewAny', TransactionCategory::class);

        /** @var User $user */
        $user = $request->user();
        $type = TransactionType::tryFrom((string) $request->query('type', TransactionType::Income->value))
            ?? TransactionType::Income;

        return response()->json([
            'data' => collect($service->getCategoriesForManagement((int) $user->id, $type))
                ->map(static fn (array $row): array => [
                    'id' => EncryptedId::encode((int) $row['id']),
                    'name' => (string) $row['name'],
                    'is_system' => (bool) $row['isSystem'],
                    'transaction_count' => (int) $row['transactionCount'],
                ])
                ->all(),
        ]);
    }

    public function store(Request $request, TransactionCategoryService $service): JsonResponse
    {
        Gate::authorize('create', TransactionCategory::class);

        /** @var User $user */
        $user = $request->user();
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'type' => ['required', 'string', Rule::enum(TransactionType::class)],
        ]);

        $category = $service->createCustomCategory(
            (string) $validated['name'],
            TransactionType::from((string) $validated['type']),
            (int) $user->id,
        );

        return response()->json([
            'data' => [
                'id' => EncryptedId::encode((int) $category->id),
                'name' => (string) $category->name,
                'is_system' => false,
                'transaction_count' => 0,
            ],
        ], 201);
    }

    public function update(
        Request $request,
        string $category,
        TransactionCategoryService $service,
    ): JsonResponse {
        $model = TransactionCategory::query()->findOrFail(SpaEncryptedId::decodeOrAbort($category));
        Gate::authorize('update', $model);

        /** @var User $user */
        $user = $request->user();
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
        ]);

        $updated = $service->updateCustomCategory(
            (int) $model->id,
            (string) $validated['name'],
            (int) $user->id,
        );

        return response()->json([
            'data' => [
                'id' => EncryptedId::encode((int) $updated->id),
                'name' => (string) $updated->name,
                'is_system' => false,
                'transaction_count' => 0,
            ],
        ]);
    }

    public function destroy(
        string $category,
        Request $request,
        TransactionCategoryService $service,
    ): JsonResponse {
        $model = TransactionCategory::query()->findOrFail(SpaEncryptedId::decodeOrAbort($category));
        Gate::authorize('delete', $model);

        /** @var User $user */
        $user = $request->user();

        try {
            $service->deleteCustomCategory((int) $model->id, (int) $user->id);
        } catch (CategoryHasTransactionsException $exception) {
            throw ValidationException::withMessages([
                'category' => [$exception->getMessage()],
            ]);
        }

        return response()->json(null, 204);
    }
}
