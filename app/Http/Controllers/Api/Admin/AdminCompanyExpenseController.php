<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Core\Support\CustomDateRangeException;
use App\Core\Support\EncryptedId;
use App\Domains\CompanyExpenses\Actions\CreateCompanyExpenseAction;
use App\Domains\CompanyExpenses\Actions\CreateExpenseCategoryAction;
use App\Domains\CompanyExpenses\Actions\DeleteCompanyExpenseAction;
use App\Domains\CompanyExpenses\Actions\UpdateCompanyExpenseAction;
use App\Domains\CompanyExpenses\Actions\UpdateExpenseCategoryAction;
use App\Domains\CompanyExpenses\DTO\CompanyExpenseData;
use App\Domains\CompanyExpenses\DTO\CompanyExpenseFilterData;
use App\Domains\CompanyExpenses\DTO\ExpenseCategoryData;
use App\Domains\CompanyExpenses\Models\CompanyExpense;
use App\Domains\CompanyExpenses\Models\ExpenseCategory;
use App\Domains\CompanyExpenses\Repositories\CompanyExpenseRepository;
use App\Domains\CompanyExpenses\Repositories\ExpenseCategoryRepository;
use App\Domains\CompanyExpenses\Requests\CompanyExpenseRules;
use App\Domains\CompanyExpenses\Support\CompanyExpenseDateWindow;
use App\Domains\CompanyExpenses\Support\ExpenseCategoryId;
use App\Http\Resources\Admin\CompanyExpenses\CompanyExpenseListResource;
use App\Http\Resources\MutationResultResource;
use App\Http\Resources\NumberedPageMeta;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

final class AdminCompanyExpenseController extends Controller
{
    private const int PER_PAGE = 10;

    public function __construct(
        private readonly CompanyExpenseRepository $expenses,
        private readonly ExpenseCategoryRepository $categories,
        private readonly CreateCompanyExpenseAction $createExpense,
        private readonly UpdateCompanyExpenseAction $updateExpense,
        private readonly DeleteCompanyExpenseAction $deleteExpense,
        private readonly CreateExpenseCategoryAction $createCategory,
        private readonly UpdateExpenseCategoryAction $updateCategory,
    ) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', CompanyExpense::class);

        [$preset, $from, $to] = $this->resolvedRange($request);
        $categoryId = $this->categoryFilterId($request);

        $paginator = $this->expenses->paginate(
            new CompanyExpenseFilterData(
                categoryId: $categoryId,
                paidAtFrom: $from,
                paidAtTo: $to,
            ),
            self::PER_PAGE,
            max(1, (int) $request->query('page', 1)),
        );

        return (new CompanyExpenseListResource(
            collect($paginator->items()),
            $this->categories->listAllOrdered(),
            $categoryId,
            $preset,
            $from,
            $to,
        ))
            ->additional(['meta' => NumberedPageMeta::of($paginator)])
            ->response();
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', CompanyExpense::class);

        $data = $this->validatedExpense($request, $this->activeCategoryIds());

        try {
            $expense = $this->createExpense->execute($data, $request->user()?->id);
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages([
                'expense_category_id' => $exception->getMessage(),
            ]);
        }

        return MutationResultResource::created((int) $expense->id);
    }

    public function update(Request $request, string $expense): JsonResponse
    {
        $model = $this->findExpense($expense);
        Gate::authorize('update', $model);

        $allowed = $this->activeCategoryIds();

        if (! in_array($model->expense_category_id, $allowed, true)) {
            $allowed[] = $model->expense_category_id;
        }

        $data = $this->validatedExpense($request, $allowed);

        try {
            $this->updateExpense->execute($model->id, $data);
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages([
                'expense_category_id' => $exception->getMessage(),
            ]);
        }

        return MutationResultResource::updated();
    }

    public function destroy(string $expense): JsonResponse
    {
        $model = $this->findExpense($expense);
        Gate::authorize('delete', $model);
        $this->deleteExpense->execute($model->id);

        return MutationResultResource::deleted();
    }

    public function storeCategory(Request $request): JsonResponse
    {
        Gate::authorize('create', ExpenseCategory::class);

        $validated = $request->validate(CompanyExpenseRules::category(), CompanyExpenseRules::categoryMessages());

        try {
            $category = $this->createCategory->execute(ExpenseCategoryData::fromArray($validated));
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages([
                'name' => $exception->getMessage(),
            ]);
        }

        return MutationResultResource::created((int) $category->id);
    }

    public function updateCategory(Request $request, string $category): JsonResponse
    {
        $model = $this->findCategory($category);
        Gate::authorize('update', $model);

        $validated = $request->validate(CompanyExpenseRules::categoryUpdate(), CompanyExpenseRules::categoryMessages());

        try {
            $this->updateCategory->execute($model->id, ExpenseCategoryData::fromArray($validated));
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages([
                'name' => $exception->getMessage(),
            ]);
        }

        return MutationResultResource::updated();
    }

    public function deactivateCategory(string $category): JsonResponse
    {
        $model = $this->findCategory($category);
        Gate::authorize('update', $model);

        $this->updateCategory->execute(
            $model->id,
            new ExpenseCategoryData(name: $model->name, isActive: false),
        );

        return MutationResultResource::of(['is_active' => false]);
    }

    /**
     * @param  list<int>  $categoryIds
     */
    private function validatedExpense(Request $request, array $categoryIds): CompanyExpenseData
    {
        $validated = $request->validate(CompanyExpenseRules::expense($categoryIds), CompanyExpenseRules::expenseMessages());
        $description = trim((string) ($validated['description'] ?? ''));

        return new CompanyExpenseData(
            expenseCategoryId: (int) ExpenseCategoryId::tryDecode((string) $validated['expense_category_id']),
            payee: trim((string) $validated['payee']),
            description: $description === '' ? null : $description,
            amount: (float) $validated['amount'],
            paidAt: (string) $validated['paid_at'],
        );
    }

    /**
     * @return list<int>
     */
    private function activeCategoryIds(): array
    {
        return $this->categories->listActive()->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();
    }

    /**
     * @return array{0: string, 1: ?string, 2: ?string}
     */
    private function resolvedRange(Request $request): array
    {
        try {
            return CompanyExpenseDateWindow::resolve(
                (string) $request->query('preset', 'all'),
                (string) $request->query('date_from', ''),
                (string) $request->query('date_to', ''),
            );
        } catch (CustomDateRangeException $exception) {
            throw ValidationException::withMessages([
                'date_from' => $exception->getMessage(),
            ]);
        }
    }

    private function categoryFilterId(Request $request): ?int
    {
        $value = trim((string) $request->query('category', 'all'));

        if ($value === '' || $value === 'all') {
            return null;
        }

        return ExpenseCategoryId::tryDecode($value) ?? throw ValidationException::withMessages([
            'category' => 'Please select a valid category.',
        ]);
    }

    private function findExpense(string $encrypted): CompanyExpense
    {
        $expense = $this->expenses->find(EncryptedId::decode($encrypted));

        if ($expense === null) {
            abort(404, 'That expense is no longer available.');
        }

        return $expense;
    }

    private function findCategory(string $encrypted): ExpenseCategory
    {
        $category = $this->categories->find(EncryptedId::decode($encrypted));

        if ($category === null) {
            abort(404, 'Category not found.');
        }

        return $category;
    }
}
