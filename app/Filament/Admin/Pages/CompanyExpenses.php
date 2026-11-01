<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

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
use App\Domains\Users\Models\User;
use App\Filament\Concerns\ValidatesCustomDateRangeApply;
use App\Http\Controllers\Spa\SpaController;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\WithPagination;
use Throwable;
use UnitEnum;

final class CompanyExpenses extends Page
{
    use ValidatesCustomDateRangeApply;
    use WithPagination;

    private const int PER_PAGE = 10;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-receipt-percent';

    protected static string|UnitEnum|null $navigationGroup = 'Business';

    protected static ?string $navigationLabel = 'Company Expenses';

    protected static ?string $slug = 'company-expenses';

    protected string $view = 'filament.admin.pages.company-expenses';

    protected static ?string $title = 'Company Expenses';

    protected static ?int $navigationSort = 23;

    public string $categoryFilter = 'all';

    public string $datePreset = 'all';

    public string $dateFrom = '';

    public string $dateTo = '';

    public string $appliedDateFrom = '';

    public string $appliedDateTo = '';

    public string $draftCategoryFilter = 'all';

    public string $draftDatePreset = 'all';

    public string $draftDateFrom = '';

    public string $draftDateTo = '';

    /**
     * @var array<string, mixed>
     */
    public array $createData = [
        'expense_category_id' => '',
        'payee' => '',
        'description' => '',
        'amount' => '',
        'paid_at' => '',
    ];

    public ?int $editingExpenseId = null;

    /**
     * @var array<string, mixed>
     */
    public array $editData = [
        'expense_category_id' => '',
        'payee' => '',
        'description' => '',
        'amount' => '',
        'paid_at' => '',
    ];

    /**
     * @var array{name: string}
     */
    public array $categoryCreateData = [
        'name' => '',
    ];

    public ?int $editingCategoryId = null;

    /**
     * @var array{name: string, is_active: bool}
     */
    public array $categoryEditData = [
        'name' => '',
        'is_active' => true,
    ];

    protected CreateCompanyExpenseAction $createCompanyExpenseAction;

    protected UpdateCompanyExpenseAction $updateCompanyExpenseAction;

    protected DeleteCompanyExpenseAction $deleteCompanyExpenseAction;

    protected CreateExpenseCategoryAction $createExpenseCategoryAction;

    protected UpdateExpenseCategoryAction $updateExpenseCategoryAction;

    protected ICompanyExpenseRepository $expenseRepository;

    protected IExpenseCategoryRepository $categoryRepository;

    public function boot(
        CreateCompanyExpenseAction $createCompanyExpenseAction,
        UpdateCompanyExpenseAction $updateCompanyExpenseAction,
        DeleteCompanyExpenseAction $deleteCompanyExpenseAction,
        CreateExpenseCategoryAction $createExpenseCategoryAction,
        UpdateExpenseCategoryAction $updateExpenseCategoryAction,
        ICompanyExpenseRepository $expenseRepository,
        IExpenseCategoryRepository $categoryRepository,
    ): void {
        $this->createCompanyExpenseAction = $createCompanyExpenseAction;
        $this->updateCompanyExpenseAction = $updateCompanyExpenseAction;
        $this->deleteCompanyExpenseAction = $deleteCompanyExpenseAction;
        $this->createExpenseCategoryAction = $createExpenseCategoryAction;
        $this->updateExpenseCategoryAction = $updateExpenseCategoryAction;
        $this->expenseRepository = $expenseRepository;
        $this->categoryRepository = $categoryRepository;
    }

    public static function canAccess(): bool
    {
        $user = Auth::user();

        return $user instanceof User && $user->can('viewAny', CompanyExpense::class);
    }

    public function mount(): void
    {
        $this->authorize('viewAny', CompanyExpense::class);

        if (
            config('theralink.react_preview')
            && SpaController::previewAllowsUser(request())
            && request()->is('admin-dashboard', 'admin-dashboard/*')
        ) {
            $this->redirect('/next/admin-dashboard/company-expenses', navigate: false);
        }
    }

    public function getHeading(): string|Htmlable|null
    {
        return null;
    }

    public function getSubheading(): string|Htmlable|null
    {
        return null;
    }

    /**
     * @return LengthAwarePaginator<int, CompanyExpense>
     */
    public function getExpensesProperty(): LengthAwarePaginator
    {
        return $this->expenseRepository->paginate(
            $this->buildFilterDto(),
            self::PER_PAGE,
            $this->getPage('companyExpensesPage'),
        );
    }

    /**
     * @return Collection<int, ExpenseCategory>
     */
    public function getActiveCategoriesProperty(): Collection
    {
        return $this->categoryRepository->listActive();
    }

    /**
     * @return Collection<int, ExpenseCategory>
     */
    public function getAllCategoriesProperty(): Collection
    {
        return $this->categoryRepository->listAllOrdered();
    }

    public function applyFilters(): void
    {
        $this->categoryFilter = $this->normalizeCategoryFilter($this->draftCategoryFilter);

        if ($this->draftDatePreset !== 'custom') {
            $this->applyDatePreset($this->draftDatePreset);
            $this->resetPage('companyExpensesPage');

            return;
        }

        $this->dateFrom = $this->draftDateFrom;
        $this->dateTo = $this->draftDateTo;

        $this->applyCustomDateRangeOrNotify(function (): void {
            $this->datePreset = 'custom';
            $this->appliedDateFrom = $this->dateFrom;
            $this->appliedDateTo = $this->dateTo;
            $this->resetPage('companyExpensesPage');
        });
    }

    public function clearFilters(): void
    {
        $this->categoryFilter = 'all';
        $this->datePreset = 'all';
        $this->dateFrom = '';
        $this->dateTo = '';
        $this->appliedDateFrom = '';
        $this->appliedDateTo = '';
        $this->draftCategoryFilter = 'all';
        $this->draftDatePreset = 'all';
        $this->draftDateFrom = '';
        $this->draftDateTo = '';
        $this->resetPage('companyExpensesPage');
    }

    public function hasActiveFilters(): bool
    {
        return $this->categoryFilter !== 'all'
            || $this->hasActiveDateFilter();
    }

    public function hasActiveDateFilter(): bool
    {
        if ($this->datePreset === 'all') {
            return false;
        }

        if ($this->datePreset === 'custom') {
            return $this->appliedDateFrom !== '' && $this->appliedDateTo !== '';
        }

        return true;
    }

    public function resetCreateForm(): void
    {
        $this->resetValidation();
        $this->createData = $this->defaultExpenseFormData();
    }

    public function resetEditForm(): void
    {
        $this->resetValidation();
        $this->editingExpenseId = null;
        $this->editData = $this->defaultExpenseFormData();
    }

    public function resetCategoryCreateForm(): void
    {
        $this->resetValidation(['categoryCreateData.name']);
        $this->categoryCreateData = ['name' => ''];
    }

    public function resetCategoryEditForm(): void
    {
        $this->resetValidation(['categoryEditData.name', 'categoryEditData.is_active']);
        $this->editingCategoryId = null;
        $this->categoryEditData = ['name' => '', 'is_active' => true];
    }

    public function updated(string $propertyName, mixed $value = null): void
    {
        if (str_starts_with($propertyName, 'createData.')) {
            $this->validateOnly($propertyName, $this->createRules(), $this->messages());
        }

        if (str_starts_with($propertyName, 'editData.')) {
            $this->validateOnly($propertyName, $this->editRules(), $this->messages());
        }
    }

    public function createExpense(): void
    {
        $this->authorize('create', CompanyExpense::class);

        try {
            $this->validate($this->createRules(), $this->messages());
        } catch (ValidationException $exception) {
            $this->notifyValidationFailure($exception);

            throw $exception;
        }

        try {
            $this->createCompanyExpenseAction->execute(
                $this->expenseDataFromForm($this->createData),
                Auth::id(),
            );
        } catch (Throwable $throwable) {
            $this->notifyCreateFailed($throwable->getMessage());

            throw $throwable;
        }

        $this->resetCreateForm();
        $this->resetPage('companyExpensesPage');

        Notification::make()
            ->title('Expense recorded')
            ->success()
            ->send();

        $this->dispatch('close-create-expense-modal');
    }

    public function updateExpense(): void
    {
        if ($this->editingExpenseId === null || $this->editingExpenseId <= 0) {
            return;
        }

        $expense = $this->expenseRepository->find($this->editingExpenseId);

        if ($expense === null) {
            $this->notifyExpenseNotFound();
            $this->resetEditForm();
            $this->dispatch('close-edit-expense-modal');

            return;
        }

        $this->authorize('update', $expense);

        try {
            $this->validate($this->editRules(), $this->messages());
        } catch (ValidationException $exception) {
            $this->notifyValidationFailure($exception);

            throw $exception;
        }

        try {
            $this->updateCompanyExpenseAction->execute(
                $this->editingExpenseId,
                $this->expenseDataFromForm($this->editData),
            );
        } catch (Throwable $throwable) {
            $this->notifyUpdateFailed($throwable->getMessage());

            throw $throwable;
        }

        $this->resetEditForm();

        Notification::make()
            ->title('Expense updated')
            ->success()
            ->send();

        $this->dispatch('close-edit-expense-modal');
    }

    /**
     * @param  array<string, mixed>  $clientEditData
     */
    public function submitEditExpenseFromClient(int $id, array $clientEditData): void
    {
        if ($id <= 0) {
            return;
        }

        $this->editingExpenseId = $id;
        $this->editData = array_merge($this->defaultExpenseFormData(), $clientEditData);

        $this->updateExpense();
    }

    public function confirmDeleteExpense(int $expenseId): void
    {
        if ($expenseId <= 0) {
            return;
        }

        $expense = $this->expenseRepository->find($expenseId);

        if ($expense === null) {
            $this->notifyExpenseNotFound();

            return;
        }

        $this->authorize('delete', $expense);

        try {
            $this->deleteCompanyExpenseAction->execute($expenseId);
        } catch (Throwable $throwable) {
            Notification::make()
                ->title('Could not delete expense')
                ->body('An unexpected error occurred. Please try again.')
                ->danger()
                ->send();

            throw $throwable;
        }

        $this->resetPage('companyExpensesPage');

        Notification::make()
            ->title('Expense deleted')
            ->success()
            ->send();

        $this->dispatch('close-delete-expense-modal');
    }

    public function createCategory(): void
    {
        $this->authorize('create', ExpenseCategory::class);

        try {
            $this->validate([
                'categoryCreateData.name' => ['required', 'string', 'min:1', 'max:255'],
            ], [
                'categoryCreateData.name.required' => 'Category name is required.',
            ]);
        } catch (ValidationException $exception) {
            $this->notifyValidationFailure($exception);

            throw $exception;
        }

        try {
            $this->createExpenseCategoryAction->execute(
                ExpenseCategoryData::fromArray($this->categoryCreateData),
            );
        } catch (Throwable $throwable) {
            Notification::make()
                ->title('Could not create category')
                ->body($throwable->getMessage())
                ->danger()
                ->send();

            throw $throwable;
        }

        $this->resetCategoryCreateForm();

        Notification::make()
            ->title('Category created')
            ->success()
            ->send();
    }

    public function updateCategory(): void
    {
        if ($this->editingCategoryId === null || $this->editingCategoryId <= 0) {
            return;
        }

        $category = $this->categoryRepository->find($this->editingCategoryId);

        if ($category === null) {
            Notification::make()
                ->title('Category not found')
                ->danger()
                ->send();

            return;
        }

        $this->authorize('update', $category);

        try {
            $this->validate([
                'categoryEditData.name' => ['required', 'string', 'min:1', 'max:255'],
                'categoryEditData.is_active' => ['boolean'],
            ], [
                'categoryEditData.name.required' => 'Category name is required.',
            ]);
        } catch (ValidationException $exception) {
            $this->notifyValidationFailure($exception);

            throw $exception;
        }

        try {
            $this->updateExpenseCategoryAction->execute(
                $this->editingCategoryId,
                ExpenseCategoryData::fromArray($this->categoryEditData),
            );
        } catch (Throwable $throwable) {
            Notification::make()
                ->title('Could not update category')
                ->body($throwable->getMessage())
                ->danger()
                ->send();

            throw $throwable;
        }

        $this->resetCategoryEditForm();

        Notification::make()
            ->title('Category updated')
            ->success()
            ->send();

        $this->dispatch('close-edit-category-inline');
    }

    /**
     * @param  array<string, mixed>  $clientData
     */
    public function submitEditCategoryFromClient(int $id, array $clientData): void
    {
        if ($id <= 0) {
            return;
        }

        $this->editingCategoryId = $id;
        $this->categoryEditData = [
            'name' => (string) ($clientData['name'] ?? ''),
            'is_active' => filter_var($clientData['is_active'] ?? true, FILTER_VALIDATE_BOOLEAN),
        ];

        $this->updateCategory();
    }

    public function deactivateCategory(int $categoryId): void
    {
        $category = $this->categoryRepository->find($categoryId);

        if ($category === null) {
            Notification::make()
                ->title('Category not found')
                ->danger()
                ->send();

            return;
        }

        $this->authorize('update', $category);

        $this->updateExpenseCategoryAction->execute(
            $categoryId,
            new ExpenseCategoryData(name: $category->name, isActive: false),
        );

        Notification::make()
            ->title('Category deactivated')
            ->success()
            ->send();
    }

    private function buildFilterDto(): CompanyExpenseFilterData
    {
        [$from, $to] = $this->resolvedDateRange();

        return new CompanyExpenseFilterData(
            categoryId: $this->categoryFilter !== 'all' ? (int) $this->categoryFilter : null,
            paidAtFrom: $from,
            paidAtTo: $to,
        );
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    private function resolvedDateRange(): array
    {
        return match ($this->datePreset) {
            'last_7' => [now()->subDays(6)->toDateString(), now()->toDateString()],
            'last_30' => [now()->subDays(29)->toDateString(), now()->toDateString()],
            'last_90' => [now()->subDays(89)->toDateString(), now()->toDateString()],
            'custom' => $this->appliedDateFrom !== '' && $this->appliedDateTo !== ''
                ? [$this->appliedDateFrom, $this->appliedDateTo]
                : [null, null],
            default => [null, null],
        };
    }

    private function applyDatePreset(string $preset): void
    {
        if (! in_array($preset, ['all', 'last_7', 'last_30', 'last_90'], true)) {
            return;
        }

        $this->datePreset = $preset;
        $this->dateFrom = '';
        $this->dateTo = '';
        $this->appliedDateFrom = '';
        $this->appliedDateTo = '';
    }

    private function normalizeCategoryFilter(string $value): string
    {
        if ($value === 'all') {
            return 'all';
        }

        return ctype_digit($value) ? $value : 'all';
    }

    /**
     * @return array<string, mixed>
     */
    private function defaultExpenseFormData(): array
    {
        return [
            'expense_category_id' => '',
            'payee' => '',
            'description' => '',
            'amount' => '',
            'paid_at' => '',
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function expenseDataFromForm(array $data): CompanyExpenseData
    {
        $description = trim((string) ($data['description'] ?? ''));

        return new CompanyExpenseData(
            expenseCategoryId: (int) ($data['expense_category_id'] ?? 0),
            payee: trim((string) ($data['payee'] ?? '')),
            description: $description === '' ? null : $description,
            amount: (float) ($data['amount'] ?? 0),
            paidAt: trim((string) ($data['paid_at'] ?? '')),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function createRules(): array
    {
        return $this->expenseRules('createData');
    }

    /**
     * @return array<string, mixed>
     */
    private function editRules(): array
    {
        $rules = $this->expenseRules('editData');
        $rules['editData.expense_category_id'] = [
            'required',
            'integer',
            Rule::in($this->editableCategoryIds()),
        ];

        return $rules;
    }

    /**
     * @return list<int>
     */
    private function editableCategoryIds(): array
    {
        $ids = $this->activeCategories->pluck('id')->all();

        if ($this->editingExpenseId !== null && $this->editingExpenseId > 0) {
            $expense = $this->expenseRepository->find($this->editingExpenseId);

            if ($expense !== null && ! in_array($expense->expense_category_id, $ids, true)) {
                $ids[] = $expense->expense_category_id;
            }
        }

        return $ids;
    }

    /**
     * @return array<string, mixed>
     */
    private function expenseRules(string $prefix): array
    {
        $activeCategoryIds = $this->activeCategories->pluck('id')->all();

        return [
            $prefix.'.expense_category_id' => ['required', 'integer', Rule::in($activeCategoryIds)],
            $prefix.'.payee' => ['required', 'string', 'min:1', 'max:255'],
            $prefix.'.description' => ['nullable', 'string', 'max:5000'],
            $prefix.'.amount' => ['required', 'numeric', 'min:0.01', 'max:99999999.99'],
            $prefix.'.paid_at' => ['required', 'date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function messages(): array
    {
        return [
            'createData.expense_category_id.required' => 'Category is required.',
            'createData.expense_category_id.in' => 'Please select a valid category.',
            'createData.payee.required' => 'Payee is required.',
            'createData.amount.required' => 'Amount is required.',
            'createData.paid_at.required' => 'Paid date is required.',
            'editData.expense_category_id.required' => 'Category is required.',
            'editData.expense_category_id.in' => 'Please select a valid category.',
            'editData.payee.required' => 'Payee is required.',
            'editData.amount.required' => 'Amount is required.',
            'editData.paid_at.required' => 'Paid date is required.',
        ];
    }

    private function notifyValidationFailure(ValidationException $exception): void
    {
        Notification::make()
            ->title('Please fix the highlighted fields')
            ->body($exception->validator->errors()->first() ?: 'Check the form and try again.')
            ->danger()
            ->send();
    }

    private function notifyCreateFailed(string $body): void
    {
        Notification::make()
            ->title('Could not record expense')
            ->body($body)
            ->danger()
            ->send();
    }

    private function notifyUpdateFailed(string $body): void
    {
        Notification::make()
            ->title('Could not update expense')
            ->body($body)
            ->danger()
            ->send();
    }

    private function notifyExpenseNotFound(): void
    {
        Notification::make()
            ->title('Expense not found')
            ->body('That expense is no longer available.')
            ->danger()
            ->send();
    }
}
