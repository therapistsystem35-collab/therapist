<?php

declare(strict_types=1);

namespace App\Filament\Physio\Pages\Finance;

use App\Domains\Finance\Actions\CreateCustomCategoryAction;
use App\Domains\Finance\Actions\CreateTransactionAction;
use App\Domains\Finance\Support\CurrencyHelper;
use App\Core\Support\PhysioUiPrefs;
use App\Domains\Therapists\Actions\UpdateTherapistCurrencyAction;
use App\Domains\Therapists\DTO\UpdateTherapistCurrencyData;
use App\Domains\Finance\Actions\DeleteCustomCategoryAction;
use App\Domains\Finance\Actions\DeleteTransactionAction;
use App\Domains\Finance\Actions\UpdateCustomCategoryAction;
use App\Domains\Finance\Actions\UpdateTransactionAction;
use App\Domains\Finance\DTO\CreateTransactionData;
use App\Domains\Finance\DTO\UpdateTransactionData;
use App\Domains\Finance\Enums\TransactionType;
use App\Domains\Finance\Exceptions\CategoryHasTransactionsException;
use App\Domains\Finance\Interface\Services\ITransactionCategoryService;
use App\Domains\Finance\Interface\Services\ITransactionService;
use App\Domains\Finance\Models\Transaction;
use App\Domains\Finance\Models\TransactionCategory;
use App\Domains\Finance\Support\CurrencyFormatter;
use App\Filament\Concerns\ValidatesCustomDateRangeApply;
use App\Filament\Physio\Concerns\RequiresActiveTherapistSubscription;
use BackedEnum;
use Carbon\Carbon;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Pagination\Cursor;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Throwable;

class IncomeStatement extends Page
{
    use RequiresActiveTherapistSubscription;
    use ValidatesCustomDateRangeApply;

    private const PER_PAGE = 20;

    private const CATEGORY_NAME_DISPLAY_LIMIT = 40;

    /** How many locked/system categories to show before the "Show all" toggle. */
    private const LOCKED_CATEGORY_PREVIEW_COUNT = 4;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-chart-bar';

    protected static ?string $navigationLabel = 'My Income';

    protected static ?int $navigationSort = 70;

    protected static string|\UnitEnum|null $navigationGroup = 'Business';

    protected static ?string $slug = 'income-statement';

    protected string $view = 'filament.physio.pages.finance.income-statement';

    // ─── Period selector ─────────────────────────────────────────────────────
    public string $period = 'monthly';

    public string $dateFrom = '';

    public string $dateTo = '';

    /**
     * Transactions-table-only filter (independent of page-level $period).
     * Values: daily | weekly | monthly | all | custom
     */
    public string $transactionsFilter = 'monthly';

    public ?string $transactionsFilterFrom = null;

    public ?string $transactionsFilterTo = null;

    // ─── Statement summary ────────────────────────────────────────────────────
    /** @var array{totalRevenue: float, totalExpenses: float, netProfit: float, marginPercent: float, expenseBreakdown: list<array{category: string, total: float}>, series: list<array{label: string, income: float, expense: float}>} */
    public array $statementData = [
        'totalRevenue'     => 0.0,
        'totalExpenses'    => 0.0,
        'netProfit'        => 0.0,
        'marginPercent'    => 0.0,
        'expenseBreakdown' => [],
        'series'           => [],
    ];

    // ─── Create form ──────────────────────────────────────────────────────────
    /** @var array{type: string, transactionCategoryId: string, description: string, amount: string, transactionDate: string} */
    public array $createData = [
        'type'                  => 'income',
        'transactionCategoryId' => '',
        'description'           => '',
        'amount'                => '',
        'transactionDate'       => '',
    ];

    // ─── Edit form (Alpine draft — only used server-side on submit) ───────────
    /** @var array{type: string, transactionCategoryId: string, description: string, amount: string, transactionDate: string} */
    public array $editData = [
        'type'                  => 'income',
        'transactionCategoryId' => '',
        'description'           => '',
        'amount'                => '',
        'transactionDate'       => '',
    ];

    #[Locked]
    public ?int $editingTransactionId = null;

    // ─── Delete state ─────────────────────────────────────────────────────────
    #[Locked]
    public ?int $deletingTransactionId = null;

    // ─── Category management ──────────────────────────────────────────────────
    public string $categoryFilterType = 'income';

    /** @var array{id: ?int, name: string, type: string} */
    public array $categoryFormData = [
        'id'   => null,
        'name' => '',
        'type' => 'income',
    ];

    #[Locked]
    public ?int $deletingCategoryId = null;

    #[Locked]
    public string $deletingCategoryName = '';

    /** @var list<array{id: int, name: string, isSystem: bool, transactionCount: int}> */
    public array $categoryRows = [];

    /** Encoded cursor for transaction table pagination (not URL-tracked). */
    public ?string $cursor = null;

    /** 1-based page tracker for the footer alongside cursor pagination. */
    public int $currentPage = 1;

    public string $displayCurrency = 'USD';

    public string $currencySymbol = '$';

    // ─── Injected services ────────────────────────────────────────────────────
    private ITransactionService $transactionService;

    private ITransactionCategoryService $categoryService;

    public function boot(
        ITransactionService $transactionService,
        ITransactionCategoryService $categoryService,
    ): void {
        $this->transactionService = $transactionService;
        $this->categoryService    = $categoryService;
    }

    public function mount(): void
    {
        $this->period = PhysioUiPrefs::defaultPeriod('monthly');
        $this->createData['transactionDate'] = Carbon::today()->toDateString();
        $this->displayCurrency = auth()->user()?->therapistProfile?->currency ?? 'USD';
        $this->currencySymbol  = CurrencyHelper::symbol($this->displayCurrency);
        $this->loadStatement();
        $this->loadCategoryTable();
    }

    public function getTitle(): string|Htmlable
    {
        return 'Income Statement';
    }

    public function getHeading(): string|Htmlable|null
    {
        return null;
    }

    public function getSubheading(): string|Htmlable|null
    {
        return null;
    }

    // ─── Period controls ──────────────────────────────────────────────────────

    public function setPeriod(string $period): void
    {
        if (! in_array($period, ['weekly', 'monthly', 'yearly'], true)) {
            return;
        }

        $this->period   = $period;
        PhysioUiPrefs::rememberDefaultPeriod($period);
        $this->dateFrom = '';
        $this->dateTo   = '';
        $this->resetCursor();
        $this->loadStatement();
    }

    public function applyFilters(): void
    {
        $this->applyCustomDateRangeOrNotify(function (): void {
            $this->resetCursor();
            $this->loadStatement();
        });
    }

    public function clearDateRange(): void
    {
        $this->dateFrom = '';
        $this->dateTo   = '';
        $this->resetCursor();
        $this->loadStatement();
    }

    public function nextPage(string $encodedCursor): void
    {
        $this->cursor = $encodedCursor;
        $this->currentPage++;
    }

    public function previousPage(string $encodedCursor): void
    {
        $this->cursor = $encodedCursor;
        $this->currentPage = max(1, $this->currentPage - 1);
    }

    public function prevPage(string $encodedCursor): void
    {
        $this->previousPage($encodedCursor);
    }

    public function resetCursor(): void
    {
        $this->cursor = null;
        $this->currentPage = 1;
    }

    // ─── Transactions table filter (independent of page-level period) ─────────

    public function setTransactionsFilter(string $filter): void
    {
        if (! in_array($filter, ['daily', 'weekly', 'monthly', 'all'], true)) {
            return;
        }

        $this->transactionsFilter = $filter;
        $this->transactionsFilterFrom = null;
        $this->transactionsFilterTo = null;
        $this->resetCursor();
    }

    public function applyTransactionsCustomRange(): void
    {
        $fromBlank = blank($this->transactionsFilterFrom);
        $toBlank = blank($this->transactionsFilterTo);

        if ($fromBlank && $toBlank) {
            return;
        }

        if ($fromBlank || $toBlank) {
            $this->transactionsFilterFrom = null;
            $this->transactionsFilterTo = null;
            Notification::make()
                ->title('Incomplete date range')
                ->body('Set both From and To dates, then click Apply — or use a period pill.')
                ->danger()
                ->send();

            return;
        }

        if ((string) $this->transactionsFilterFrom > (string) $this->transactionsFilterTo) {
            $this->transactionsFilterFrom = null;
            $this->transactionsFilterTo = null;
            Notification::make()
                ->title('Invalid date range')
                ->body('From date must be on or before To date.')
                ->danger()
                ->send();

            return;
        }

        $this->transactionsFilter = 'custom';
        $this->resetCursor();
    }

    public function clearTransactionsCustomRange(): void
    {
        $this->transactionsFilterFrom = null;
        $this->transactionsFilterTo = null;
        $this->transactionsFilter = 'monthly';
        $this->resetCursor();
    }

    public function canApplyTransactionsCustomRange(): bool
    {
        return ! blank($this->transactionsFilterFrom) && ! blank($this->transactionsFilterTo);
    }

    // ─── Display currency toggle ──────────────────────────────────────────────

    public function setDisplayCurrency(string $currency): void
    {
        if (! in_array($currency, ['USD', 'LBP'], true)) {
            return;
        }

        if ($this->displayCurrency === $currency) {
            return;
        }

        $this->displayCurrency = $currency;
        $this->currencySymbol  = CurrencyHelper::symbol($currency);

        $this->dispatch(
            'finance-display-currency-changed',
            transactionsById: $this->buildTransactionsByIdForClient(),
        );
    }

    public function persistDisplayCurrency(UpdateTherapistCurrencyAction $action): void
    {
        $therapistId = $this->resolveTherapistId();

        if ($therapistId === 0) {
            return;
        }

        $profile = auth()->user()?->therapistProfile;

        if ($profile === null) {
            return;
        }

        $previousCurrency = $profile->currency ?? 'USD';
        $lbpRate          = (float) ($profile->lbp_rate ?? 90000.0);

        if ($previousCurrency === $this->displayCurrency) {
            return;
        }

        try {
            $action->execute(new UpdateTherapistCurrencyData(
                therapistUserId: $therapistId,
                currency: $this->displayCurrency,
                lbpRate: $lbpRate,
            ));

            Notification::make()
                ->title('Display currency updated')
                ->body($this->displayCurrency === 'LBP'
                    ? 'Amounts are now shown in LBP (L.L.).'
                    : 'Amounts are now shown in USD ($).')
                ->success()
                ->seconds(2)
                ->send();
        } catch (Throwable $e) {
            Log::error('Income statement display currency persist failed', ['exception' => $e]);

            $this->revertDisplayCurrency($previousCurrency);

            Notification::make()
                ->title('Could not save currency preference')
                ->body('Display reverted. Please try again or update in Settings.')
                ->danger()
                ->seconds(4)
                ->send();
        }
    }

    public function revertDisplayCurrency(string $currency): void
    {
        if (! in_array($currency, ['USD', 'LBP'], true)) {
            $currency = 'USD';
        }

        $this->displayCurrency = $currency;
        $this->currencySymbol  = CurrencyHelper::symbol($currency);

        $this->dispatch(
            'display-currency-reverted',
            currency: $currency,
            transactionsById: $this->buildTransactionsByIdForClient(),
        );
    }

    // ─── Field-level validation ───────────────────────────────────────────────

    public function updated(string $propertyName): void
    {
        if ($propertyName === 'createData.type') {
            $this->createData['transactionCategoryId'] = '';
        }

        foreach (['createData.', 'editData.', 'categoryFormData.'] as $prefix) {
            if (! str_starts_with($propertyName, $prefix)) {
                continue;
            }

            try {
                $this->validateOnly($propertyName, $this->rules(), $this->messages());
            } catch (ValidationException) {
                // Field-level errors only.
            }

            return;
        }
    }

    // ─── Create transaction ───────────────────────────────────────────────────

    public function saveTransaction(
        CreateTransactionAction $action,
    ): void {
        [$currency, $lbpRate] = $this->resolveCurrencyContext();
        $displayAmount         = (float) $this->normalizeAmountInput($this->createData['amount']);
        $this->createData['amount'] = (string) $displayAmount;

        try {
            $this->validate($this->createRules(), $this->messages());
        } catch (ValidationException $e) {
            $this->notifyValidationFailed($e);
            throw $e;
        }

        $storageAmount = $this->resolveStorageAmount($displayAmount, $currency, $lbpRate);

        if ($storageAmount < 0.01) {
            throw ValidationException::withMessages([
                'createData.amount' => 'Amount must be greater than zero.',
            ]);
        }

        try {
            $this->authorize('create', Transaction::class);

            $action->execute(
                new CreateTransactionData(
                    transactionCategoryId: (int) $this->createData['transactionCategoryId'],
                    type:                 TransactionType::from($this->createData['type']),
                    description:          blank($this->createData['description']) ? null : $this->createData['description'],
                    amount:               $storageAmount,
                    transactionDate:      $this->createData['transactionDate'],
                ),
                $this->resolveTherapistId(),
            );

            $this->resetCreateForm();
            $this->resetCursor();
            $this->loadStatement();

            Notification::make()
                ->title('Transaction added')
                ->success()
                ->seconds(3)
                ->send();

            $this->dispatch('close-transaction-modal');
        } catch (ValidationException $e) {
            $this->notifyValidationFailed($e);
            throw $e;
        } catch (Throwable $e) {
            Log::error('Income statement create transaction failed', ['exception' => $e]);
            $this->notifySaveFailed();
        }
    }

    public function resetCreateForm(): void
    {
        $this->resetValidation();
        $this->createData = [
            'type'                  => 'income',
            'transactionCategoryId' => '',
            'description'           => '',
            'amount'                => '',
            'transactionDate'       => Carbon::today()->toDateString(),
        ];

        $this->dispatch('finance-create-amount-reset');
    }

    // ─── Category table + modals ──────────────────────────────────────────────

    public function setCategoryFilterType(string $type): void
    {
        if (! in_array($type, ['income', 'expense'], true)) {
            return;
        }

        $this->categoryFilterType = $type;
        $this->loadCategoryTable();
    }

    public function loadCategoryTable(): void
    {
        $therapistId = $this->resolveTherapistId();

        if ($therapistId === 0) {
            $this->categoryRows = [];

            return;
        }

        $this->categoryRows = $this->categoryService->getCategoriesForManagement(
            $therapistId,
            TransactionType::from($this->categoryFilterType),
        );
    }

    public static function categoryNameDisplayLimit(): int
    {
        return self::CATEGORY_NAME_DISPLAY_LIMIT;
    }

    public static function lockedCategoryPreviewCount(): int
    {
        return self::LOCKED_CATEGORY_PREVIEW_COUNT;
    }

    public function resetCategoryFormForAdd(): void
    {
        $this->resetValidation();
        $this->categoryFormData = [
            'id'   => null,
            'name' => '',
            'type' => $this->categoryFilterType,
        ];
    }

    public function loadCategoryFormForEdit(int $categoryId): void
    {
        $this->resetValidation();

        $row = collect($this->categoryRows)->firstWhere('id', $categoryId);

        if ($row === null || ($row['isSystem'] ?? false)) {
            return;
        }

        $this->categoryFormData = [
            'id'   => $categoryId,
            'name' => (string) ($row['name'] ?? ''),
            'type' => $this->categoryFilterType,
        ];
    }

    public function resetCategoryForm(): void
    {
        $this->resetValidation();
        $this->categoryFormData = [
            'id'   => null,
            'name' => '',
            'type' => $this->categoryFilterType,
        ];
    }

    public function saveCategoryForm(
        CreateCustomCategoryAction $createAction,
        UpdateCustomCategoryAction $updateAction,
    ): void {
        $therapistId = $this->resolveTherapistId();
        $name        = trim($this->categoryFormData['name'] ?? '');
        $type        = TransactionType::from($this->categoryFormData['type'] ?? $this->categoryFilterType);
        $categoryId  = $this->categoryFormData['id'] ?? null;

        try {
            $this->validate($this->categoryFormRules($categoryId !== null), $this->categoryFormMessages());

            if ($categoryId === null) {
                $this->authorize('create', TransactionCategory::class);
                $createAction->execute($name, $type, $therapistId);
                Notification::make()->title('Category added')->success()->seconds(2)->send();
            } else {
                $category = TransactionCategory::query()->find((int) $categoryId);

                if ($category === null) {
                    throw new AuthorizationException;
                }

                $this->authorize('update', $category);
                $updateAction->execute((int) $categoryId, $name, $therapistId);
                Notification::make()->title('Category updated')->success()->seconds(2)->send();
            }

            $this->resetCategoryForm();
            $this->loadCategoryTable();
            $this->dispatchFinanceCategoriesChanged($type);
            $this->dispatch('close-category-form-modal');
        } catch (AuthorizationException) {
            $this->notifyUnauthorized();
        } catch (ValidationException $e) {
            throw $this->remapCategoryFormValidation($e);
        }
    }

    public function openDeleteCategoryModal(int $categoryId, string $name): void
    {
        $this->deletingCategoryId   = $categoryId;
        $this->deletingCategoryName = $name;
    }

    public function resetDeleteCategoryModal(): void
    {
        $this->deletingCategoryId   = null;
        $this->deletingCategoryName = '';
    }

    public function deleteCustomCategory(DeleteCustomCategoryAction $action, ?int $categoryId = null): void
    {
        $targetId    = $categoryId ?? $this->deletingCategoryId;
        $therapistId = $this->resolveTherapistId();

        if ($targetId === null || $targetId <= 0) {
            return;
        }

        $row  = collect($this->categoryRows)->firstWhere('id', $targetId);
        $type = TransactionType::from($this->categoryFilterType);

        try {
            $category = TransactionCategory::query()->find($targetId);

            if ($category === null) {
                throw new AuthorizationException;
            }

            $this->authorize('delete', $category);

            $action->execute($targetId, $therapistId);

            if ((string) $this->createData['transactionCategoryId'] === (string) $targetId) {
                $this->createData['transactionCategoryId'] = '';
            }

            $this->resetDeleteCategoryModal();
            $this->loadCategoryTable();
            $this->dispatchFinanceCategoriesChanged($type, $targetId);

            Notification::make()->title('Category deleted')->success()->seconds(2)->send();
            $this->dispatch('close-category-delete-modal');
        } catch (CategoryHasTransactionsException) {
            Notification::make()
                ->title('Cannot be deleted — this category has transactions.')
                ->danger()
                ->seconds(4)
                ->send();
        } catch (AuthorizationException) {
            $this->notifyUnauthorized();
        } catch (ValidationException $e) {
            $this->notifyValidationFailed($e);
        }
    }

    // ─── Edit transaction (Alpine draft) ──────────────────────────────────────

    public function submitEditTransactionFromClient(int $id, array $clientEditData): void
    {
        if ($id <= 0) {
            return;
        }

        $this->editingTransactionId = $id;
        [$currency, $lbpRate]       = $this->resolveCurrencyContext();
        $displayAmount              = (float) $this->normalizeAmountInput((string) ($clientEditData['amount'] ?? ''));
        $clientEditData['amount']    = (string) $displayAmount;
        $this->editData              = array_merge($this->defaultEditData(), $clientEditData);

        try {
            $this->validate($this->editRules(), $this->messages());
        } catch (ValidationException $e) {
            $this->notifyValidationFailed($e);
            throw $e;
        }

        $storageAmount = $this->resolveStorageAmount($displayAmount, $currency, $lbpRate);

        if ($storageAmount < 0.01) {
            throw ValidationException::withMessages([
                'editData.amount' => 'Amount must be greater than zero.',
            ]);
        }

        try {
            $transaction = Transaction::query()->find($id);

            if ($transaction === null) {
                throw new AuthorizationException;
            }

            $this->authorize('update', $transaction);

            app(UpdateTransactionAction::class)->execute(
                $id,
                new UpdateTransactionData(
                    transactionCategoryId: (int) $this->editData['transactionCategoryId'],
                    type:                 TransactionType::from($this->editData['type']),
                    description:          blank($this->editData['description']) ? null : $this->editData['description'],
                    amount:               $storageAmount,
                    transactionDate:      $this->editData['transactionDate'],
                ),
                $this->resolveTherapistId(),
            );

            $this->resetEditForm();
            $this->loadStatement();

            Notification::make()
                ->title('Transaction updated')
                ->success()
                ->seconds(3)
                ->send();

            $this->dispatch('close-edit-transaction-modal');
        } catch (AuthorizationException) {
            $this->notifyUnauthorized();
        } catch (ValidationException $e) {
            $this->notifyValidationFailed($e);
            throw $e;
        } catch (Throwable $e) {
            Log::error('Income statement update transaction failed', ['exception' => $e]);
            $this->notifySaveFailed();
        }
    }

    public function resetEditForm(): void
    {
        $this->resetValidation();
        $this->editData             = $this->defaultEditData();
        $this->editingTransactionId = null;
    }

    // ─── Delete transaction ───────────────────────────────────────────────────

    public function openDeleteModal(int $id): void
    {
        $this->deletingTransactionId = $id;
    }

    public function deleteTransaction(DeleteTransactionAction $action): void
    {
        if ($this->deletingTransactionId === null) {
            return;
        }

        try {
            $transaction = Transaction::query()->find($this->deletingTransactionId);

            if ($transaction === null) {
                throw new AuthorizationException;
            }

            $this->authorize('delete', $transaction);

            $action->execute($this->deletingTransactionId, $this->resolveTherapistId());

            $this->deletingTransactionId = null;
            $this->resetCursor();
            $this->loadStatement();

            Notification::make()
                ->title('Transaction deleted')
                ->success()
                ->seconds(3)
                ->send();

            $this->dispatch('close-delete-transaction-modal');
        } catch (AuthorizationException) {
            $this->notifyUnauthorized();
        } catch (Throwable $e) {
            Log::error('Income statement delete transaction failed', ['exception' => $e]);
            $this->notifySaveFailed();
        }
    }

    // ─── View data ────────────────────────────────────────────────────────────

    public function getTransactionsProperty(): CursorPaginator
    {
        $therapistId = $this->resolveTherapistId();

        if ($therapistId === 0) {
            return new CursorPaginator(collect(), self::PER_PAGE);
        }

        $range = $this->resolveTransactionsDateRange();
        $from = $range[0] ?? null;
        $to = $range[1] ?? null;

        $cursorObject = $this->cursor !== null && $this->cursor !== ''
            ? Cursor::fromEncoded($this->cursor)
            : null;

        return $this->transactionService->listTransactions(
            $therapistId,
            $from,
            $to,
            self::PER_PAGE,
            $cursorObject,
        );
    }

    public function getTransactionCountProperty(): int
    {
        $therapistId = $this->resolveTherapistId();

        if ($therapistId === 0) {
            return 0;
        }

        $range = $this->resolveTransactionsDateRange();

        return $this->transactionService->countTransactions(
            $therapistId,
            $range[0] ?? null,
            $range[1] ?? null,
        );
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $therapistId     = $this->resolveTherapistId();
        $lbpRate         = $this->resolveLbpRate();
        $transactions    = $this->transactions;
        $displayCurrency = $this->displayCurrency;

        // Build a client-side payload for Alpine draft edit (string keys for JSON lookup)
        $transactionsById = $this->buildTransactionsByIdForClient($transactions, $displayCurrency, $lbpRate);

        // All categories by type for edit modal Alpine filtering
        $allCategoriesByType = $this->buildAllCategoriesByType();

        // Categories for create form (reactive by type)
        $createCategories = $this->categoryService
            ->listForTherapist($therapistId, TransactionType::from($this->createData['type'] ?? 'income'))
            ->map(fn ($c): array => ['id' => (int) $c->id, 'name' => $c->name])
            ->values()
            ->all();

        return array_merge(parent::getViewData(), [
            'transactions'               => $transactions,
            'transactionsById'           => $transactionsById,
            'createCategories'           => $createCategories,
            'allCategoriesByType'        => $allCategoriesByType,
            'displayCurrency'            => $displayCurrency,
            'lbpRate'                    => $lbpRate,
            'currencySymbol'             => $this->currencySymbol,
            'formatter'                  => CurrencyFormatter::class,
            'periodRangeLabel'           => $this->formatPeriodRangeLabel(...$this->resolveDateRange()),
            'transactionsFilterRangeLabel' => $this->formatTransactionsFilterRangeLabel(),
        ]);
    }

    // ─── Validation ───────────────────────────────────────────────────────────

    /**
     * @return array<string, mixed>
     */
    protected function categoryFormRules(bool $isEdit): array
    {
        $rules = [
            'categoryFormData.name' => ['required', 'string', 'max:100'],
        ];

        if (! $isEdit) {
            $rules['categoryFormData.type'] = ['required', 'string', 'in:income,expense'];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    protected function categoryFormMessages(): array
    {
        return [
            'categoryFormData.name.required' => 'Category name is required.',
            'categoryFormData.type.required' => 'Please select a category type.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return array_merge($this->createRules(), $this->editRules());
    }

    /**
     * @return array<string, mixed>
     */
    protected function createRules(): array
    {
        return [
            'createData.type'                  => ['required', 'string', 'in:income,expense'],
            'createData.transactionCategoryId' => ['required', 'integer', 'min:1'],
            'createData.description'           => ['nullable', 'string', 'max:255'],
            'createData.amount'                => ['required', 'numeric', 'min:0.01'],
            'createData.transactionDate'       => ['required', 'date'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function editRules(): array
    {
        return [
            'editData.type'                  => ['required', 'string', 'in:income,expense'],
            'editData.transactionCategoryId' => ['required', 'integer', 'min:1'],
            'editData.description'           => ['nullable', 'string', 'max:255'],
            'editData.amount'                => ['required', 'numeric', 'min:0.01'],
            'editData.transactionDate'       => ['required', 'date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'createData.transactionCategoryId.required' => 'Please select a category.',
            'createData.transactionCategoryId.min'      => 'Please select a category.',
            'createData.amount.min'                     => 'Amount must be greater than zero.',
            'editData.transactionCategoryId.required'   => 'Please select a category.',
            'editData.transactionCategoryId.min'        => 'Please select a category.',
            'editData.amount.min'                       => 'Amount must be greater than zero.',
        ];
    }

    // ─── Helpers ──────────────────────────────────────────────────────────────

    public function loadStatement(): void
    {
        $therapistId = $this->resolveTherapistId();

        if ($therapistId === 0) {
            return;
        }

        [$from, $to] = $this->resolveDateRange();
        $bucket      = $this->resolveBucket($from, $to);
        $statCards   = $this->transactionService->getCachedStatCardTotals($therapistId, $from, $to);
        $charts      = $this->transactionService->getChartDataForPeriod($therapistId, $from, $to, $bucket);

        $this->statementData = [
            'totalRevenue'     => $statCards['totalRevenue'],
            'totalExpenses'    => $statCards['totalExpenses'],
            'netProfit'        => $statCards['netProfit'],
            'marginPercent'    => $statCards['marginPercent'],
            'expenseBreakdown' => $charts['expenseBreakdown'],
            'series'           => $charts['series'],
        ];

        $this->dispatch('finance-charts-updated');
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function currentWeekRange(): array
    {
        $now = Carbon::now();

        return [
            $now->copy()->startOfWeek(Carbon::MONDAY),
            $now->copy()->endOfWeek(Carbon::SUNDAY),
        ];
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function resolveDateRange(): array
    {
        if (! blank($this->dateFrom) && ! blank($this->dateTo)) {
            return [
                Carbon::parse($this->dateFrom)->startOfDay(),
                Carbon::parse($this->dateTo)->endOfDay(),
            ];
        }

        $now = Carbon::now();

        return match ($this->period) {
            'weekly' => $this->currentWeekRange(),
            'yearly' => [
                $now->copy()->startOfYear(),
                $now->copy()->endOfYear(),
            ],
            default => [
                $now->copy()->startOfMonth(),
                $now->copy()->endOfMonth(),
            ],
        };
    }

    /**
     * Table-only date range. Null means unbounded ("all").
     *
     * @return array{0: Carbon, 1: Carbon}|null
     */
    private function resolveTransactionsDateRange(): ?array
    {
        if (
            $this->transactionsFilter === 'custom'
            && ! blank($this->transactionsFilterFrom)
            && ! blank($this->transactionsFilterTo)
        ) {
            return [
                Carbon::parse((string) $this->transactionsFilterFrom)->startOfDay(),
                Carbon::parse((string) $this->transactionsFilterTo)->endOfDay(),
            ];
        }

        $now = Carbon::now();

        return match ($this->transactionsFilter) {
            'daily' => [
                $now->copy()->startOfDay(),
                $now->copy()->endOfDay(),
            ],
            'weekly' => $this->currentWeekRange(),
            'all' => null,
            default => [
                $now->copy()->startOfMonth(),
                $now->copy()->endOfMonth(),
            ],
        };
    }

    private function formatTransactionsFilterRangeLabel(): string
    {
        if ($this->transactionsFilter === 'all') {
            return 'All time';
        }

        $range = $this->resolveTransactionsDateRange();

        if ($range === null) {
            return 'All time';
        }

        return $this->formatPeriodRangeLabel($range[0], $range[1]);
    }

    private function resolveBucket(Carbon $from, Carbon $to): string
    {
        if (! blank($this->dateFrom) && ! blank($this->dateTo)) {
            return 'day'; // custom range always daily
        }

        return match ($this->period) {
            'weekly' => 'day',
            'yearly' => 'month',
            default  => 'week', // monthly
        };
    }

    private function normalizeAmountInput(string $amount): string
    {
        return CurrencyHelper::normalizeAmountInput($amount);
    }

    /**
     * @return array{0: string, 1: float}
     */
    private function resolveCurrencyContext(): array
    {
        return [
            $this->displayCurrency,
            $this->resolveLbpRate(),
        ];
    }

    private function resolveLbpRate(): float
    {
        return (float) (auth()->user()?->therapistProfile?->lbp_rate ?? 90000.0);
    }

    /**
     * @return array<string, array{id: int, type: string, transactionCategoryId: string, description: string, amount: string, transactionDate: string}>
     */
    private function buildTransactionsByIdForClient(
        ?CursorPaginator $transactions = null,
        ?string $currency = null,
        ?float $lbpRate = null,
    ): array {
        $transactions ??= $this->transactions;
        $currency     ??= $this->displayCurrency;
        $lbpRate      ??= $this->resolveLbpRate();

        $transactionsById = [];

        foreach ($transactions->items() as $t) {
            $transactionsById[(string) $t->id] = [
                'id'                    => (int) $t->id,
                'type'                  => $t->type instanceof TransactionType ? $t->type->value : (string) $t->type,
                'transactionCategoryId' => (string) $t->transaction_category_id,
                'description'           => (string) ($t->description ?? ''),
                'amount'                => $this->formatAmountForEntry((float) $t->amount, $currency, $lbpRate),
                'transactionDate'       => $t->transaction_date instanceof \Carbon\Carbon
                    ? $t->transaction_date->toDateString()
                    : (string) $t->transaction_date,
            ];
        }

        return $transactionsById;
    }

    private function resolveStorageAmount(float $displayAmount, string $currency, float $lbpRate): float
    {
        return CurrencyHelper::resolveStorageAmount($displayAmount, $currency, $lbpRate);
    }

    private function formatAmountForEntry(float $storageAmount, string $currency, float $lbpRate): string
    {
        if ($currency === 'LBP' && $lbpRate > 0) {
            return (string) (int) round($storageAmount * $lbpRate, 0);
        }

        return number_format($storageAmount, 2, '.', '');
    }

    private function resolveTherapistId(): int
    {
        return (int) auth()->id();
    }

    private function formatPeriodRangeLabel(Carbon $from, Carbon $to): string
    {
        if ($from->isSameDay($to)) {
            return $from->format('M j, Y');
        }

        if ($from->year === $to->year) {
            return $from->format('M j').' – '.$to->format('M j, Y');
        }

        return $from->format('M j, Y').' – '.$to->format('M j, Y');
    }

    /** @return array<string, mixed> */
    private function defaultEditData(): array
    {
        return [
            'type'                  => 'income',
            'transactionCategoryId' => '',
            'description'           => '',
            'amount'                => '',
            'transactionDate'       => '',
        ];
    }

    private function notifyValidationFailed(ValidationException $e): void
    {
        $messages = collect($e->errors())->flatten()->take(3)->implode("\n");

        Notification::make()
            ->title('Please fix the invalid fields')
            ->body($messages !== '' ? $messages : null)
            ->danger()
            ->send();
    }

    private function notifySaveFailed(): void
    {
        Notification::make()
            ->title('Something went wrong')
            ->body('Please try again.')
            ->danger()
            ->send();
    }

    private function notifyUnauthorized(): void
    {
        Notification::make()
            ->title('Unauthorized')
            ->body('You do not have permission to perform this action.')
            ->danger()
            ->send();
    }

    private function remapCategoryFormValidation(ValidationException $exception): ValidationException
    {
        $errors = $exception->errors();
        $mapped = [];

        foreach ($errors as $key => $messages) {
            $target = match ($key) {
                'newCategoryName', 'categoryName' => 'categoryFormData.name',
                default => $key,
            };
            $mapped[$target] = $messages;
        }

        $remapped = ValidationException::withMessages($mapped);
        $this->notifyValidationFailed($remapped);

        return $remapped;
    }

    private function dispatchFinanceCategoriesChanged(TransactionType $type, ?int $deletedCategoryId = null): void
    {
        $this->dispatch(
            'finance-categories-changed',
            type:                $type->value,
            allCategoriesByType: $this->buildAllCategoriesByType(),
            deletedCategoryId:   $deletedCategoryId,
        );
    }

    /**
     * @return array{income: list<array{id: int, name: string}>, expense: list<array{id: int, name: string}>}
     */
    private function buildAllCategoriesByType(): array
    {
        $therapistId = $this->resolveTherapistId();

        return [
            'income'  => $this->categoryService->listForTherapist($therapistId, TransactionType::Income)
                ->map(fn ($c): array => ['id' => (int) $c->id, 'name' => $c->name])
                ->values()
                ->all(),
            'expense' => $this->categoryService->listForTherapist($therapistId, TransactionType::Expense)
                ->map(fn ($c): array => ['id' => (int) $c->id, 'name' => $c->name])
                ->values()
                ->all(),
        ];
    }
}
