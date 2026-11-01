<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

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
use App\Domains\CompanyExpenses\Repositories\Contracts\ICompanyExpenseRepository;
use App\Domains\CompanyExpenses\Repositories\Contracts\IExpenseCategoryRepository;
use App\Domains\Finance\Support\CurrencyFormatter;
use Closure;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

final class AdminCompanyExpenseController extends Controller
{
    private const int PER_PAGE = 10;

    public function __construct(
        private readonly ICompanyExpenseRepository $expenses,
        private readonly IExpenseCategoryRepository $categories,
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

        $all = $this->categories->listAllOrdered();

        return response()->json([
            'data' => [
                'expenses' => collect($paginator->items())
                    ->map(fn (CompanyExpense $expense): array => $this->expensePayload($expense))
                    ->values()
                    ->all(),
                'categories' => $all
                    ->map(fn (ExpenseCategory $category): array => $this->categoryPayload($category))
                    ->values()
                    ->all(),
                'filters' => [
                    'category' => $categoryId === null ? 'all' : EncryptedId::encode($categoryId),
                    'preset' => $preset,
                    'date_from' => $preset === 'custom' ? (string) ($from ?? '') : '',
                    'date_to' => $preset === 'custom' ? (string) ($to ?? '') : '',
                    'has_active_filters' => $categoryId !== null || ($preset !== 'all' && $from !== null && $to !== null),
                ],
            ],
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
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

        return response()->json([
            'message' => 'Expense recorded',
            'data' => $this->expensePayload($expense),
        ]);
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
            $updated = $this->updateExpense->execute($model->id, $data);
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages([
                'expense_category_id' => $exception->getMessage(),
            ]);
        }

        return response()->json([
            'message' => 'Expense updated',
            'data' => $this->expensePayload($updated),
        ]);
    }

    public function destroy(string $expense): JsonResponse
    {
        $model = $this->findExpense($expense);
        Gate::authorize('delete', $model);
        $this->deleteExpense->execute($model->id);

        return response()->json([
            'message' => 'Expense deleted',
        ]);
    }

    public function storeCategory(Request $request): JsonResponse
    {
        Gate::authorize('create', ExpenseCategory::class);

        $validated = $request->validate([
            'name' => ['required', 'string', 'min:1', 'max:255'],
        ], [
            'name.required' => 'Category name is required.',
        ]);

        try {
            $category = $this->createCategory->execute(ExpenseCategoryData::fromArray($validated));
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages([
                'name' => $exception->getMessage(),
            ]);
        }

        return response()->json([
            'message' => 'Category created',
            'data' => $this->categoryPayload($category),
        ]);
    }

    public function updateCategory(Request $request, string $category): JsonResponse
    {
        $model = $this->findCategory($category);
        Gate::authorize('update', $model);

        $validated = $request->validate([
            'name' => ['required', 'string', 'min:1', 'max:255'],
            'is_active' => ['boolean'],
        ], [
            'name.required' => 'Category name is required.',
        ]);

        try {
            $updated = $this->updateCategory->execute(
                $model->id,
                ExpenseCategoryData::fromArray($validated),
            );
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages([
                'name' => $exception->getMessage(),
            ]);
        }

        return response()->json([
            'message' => 'Category updated',
            'data' => $this->categoryPayload($updated),
        ]);
    }

    public function deactivateCategory(string $category): JsonResponse
    {
        $model = $this->findCategory($category);
        Gate::authorize('update', $model);

        $updated = $this->updateCategory->execute(
            $model->id,
            new ExpenseCategoryData(name: $model->name, isActive: false),
        );

        return response()->json([
            'message' => 'Category deactivated',
            'data' => $this->categoryPayload($updated),
        ]);
    }

    /**
     * @param  list<int>  $categoryIds
     */
    private function validatedExpense(Request $request, array $categoryIds): CompanyExpenseData
    {
        $validated = $request->validate([
            'expense_category_id' => ['required', 'string', function (string $attribute, mixed $value, Closure $fail) use ($categoryIds): void {
                if (! is_string($value) || ! $this->categoryIsAllowed($value, $categoryIds)) {
                    $fail('Please select a valid category.');
                }
            }],
            'payee' => ['required', 'string', 'min:1', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:99999999.99'],
            'paid_at' => ['required', 'date'],
        ], [
            'expense_category_id.required' => 'Category is required.',
            'payee.required' => 'Payee is required.',
            'amount.required' => 'Amount is required.',
            'paid_at.required' => 'Paid date is required.',
        ]);

        $description = trim((string) ($validated['description'] ?? ''));

        return new CompanyExpenseData(
            expenseCategoryId: $this->decodeCategoryId((string) $validated['expense_category_id']),
            payee: trim((string) $validated['payee']),
            description: $description === '' ? null : $description,
            amount: (float) $validated['amount'],
            paidAt: (string) $validated['paid_at'],
        );
    }

    /**
     * @param  list<int>  $allowed
     */
    private function categoryIsAllowed(string $encrypted, array $allowed): bool
    {
        try {
            $id = $this->decodeCategoryId($encrypted);
        } catch (ValidationException) {
            return false;
        }

        return in_array($id, $allowed, true);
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
        $preset = (string) $request->query('preset', 'all');

        if (! in_array($preset, ['all', 'last_7', 'last_30', 'last_90', 'custom'], true)) {
            $preset = 'all';
        }

        if ($preset === 'last_7') {
            return [$preset, now()->subDays(6)->toDateString(), now()->toDateString()];
        }

        if ($preset === 'last_30') {
            return [$preset, now()->subDays(29)->toDateString(), now()->toDateString()];
        }

        if ($preset === 'last_90') {
            return [$preset, now()->subDays(89)->toDateString(), now()->toDateString()];
        }

        if ($preset !== 'custom') {
            return ['all', null, null];
        }

        $from = trim((string) $request->query('date_from', ''));
        $to = trim((string) $request->query('date_to', ''));

        if ($from === '' && $to === '') {
            return ['custom', null, null];
        }

        if ($from === '' || $to === '') {
            throw ValidationException::withMessages([
                'date_from' => 'Set both From and To dates, then click Apply — or use a period pill.',
            ]);
        }

        if ($from > $to) {
            throw ValidationException::withMessages([
                'date_from' => 'From date must be on or before To date.',
            ]);
        }

        return ['custom', $from, $to];
    }

    private function categoryFilterId(Request $request): ?int
    {
        $value = trim((string) $request->query('category', 'all'));

        if ($value === '' || $value === 'all') {
            return null;
        }

        try {
            return $this->decodeCategoryId($value);
        } catch (ValidationException) {
            throw ValidationException::withMessages([
                'category' => 'Please select a valid category.',
            ]);
        }
    }

    private function decodeCategoryId(string $encrypted): int
    {
        try {
            $value = Crypt::decryptString($encrypted);
        } catch (DecryptException) {
            throw ValidationException::withMessages([
                'expense_category_id' => 'Please select a valid category.',
            ]);
        }

        if (! ctype_digit($value) || (int) $value <= 0) {
            throw ValidationException::withMessages([
                'expense_category_id' => 'Please select a valid category.',
            ]);
        }

        return (int) $value;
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

    /**
     * @return array<string, mixed>
     */
    private function expensePayload(CompanyExpense $expense): array
    {
        $expense->loadMissing('category');
        $description = $expense->description;

        return [
            'id' => EncryptedId::encode((int) $expense->id),
            'category_id' => EncryptedId::encode((int) $expense->expense_category_id),
            'category_name' => $expense->category?->name ?? '—',
            'payee' => (string) $expense->payee,
            'description' => $description,
            'description_short' => filled($description) ? Str::limit((string) $description, 60) : null,
            'amount' => number_format((float) $expense->amount, 2, '.', ''),
            'amount_label' => CurrencyFormatter::format((float) $expense->amount, 'USD'),
            'paid_at' => $expense->paid_at?->toDateString() ?? '',
            'paid_at_label' => $expense->paid_at?->format('M j, Y') ?? '—',
        ];
    }

    /**
     * @return array{id: string, name: string, is_active: bool}
     */
    private function categoryPayload(ExpenseCategory $category): array
    {
        return [
            'id' => EncryptedId::encode((int) $category->id),
            'name' => (string) $category->name,
            'is_active' => (bool) $category->is_active,
        ];
    }
}
