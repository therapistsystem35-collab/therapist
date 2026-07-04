<?php

declare(strict_types=1);

namespace App\Filament\Physio\Pages\Finance;

use App\Domains\Finance\Actions\CreateCustomCategoryAction;
use App\Domains\Finance\Actions\CreateTransactionAction;
use App\Domains\Finance\Support\CurrencyHelper;
use App\Domains\Finance\Actions\DeleteCustomCategoryAction;
use App\Domains\Finance\Actions\DeleteTransactionAction;
use App\Domains\Finance\Actions\ExportIncomeStatementAction;
use App\Domains\Finance\Actions\UpdateCustomCategoryAction;
use App\Domains\Finance\Actions\UpdateTransactionAction;
use App\Domains\Finance\DTO\CreateTransactionData;
use App\Domains\Finance\DTO\UpdateTransactionData;
use App\Domains\Finance\Enums\TransactionType;
use App\Domains\Finance\Exceptions\CategoryHasTransactionsException;
use App\Domains\Finance\Interface\Services\ITransactionCategoryService;
use App\Domains\Finance\Interface\Services\ITransactionService;
use App\Domains\Finance\Support\CurrencyFormatter;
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
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;
use UnitEnum;

class IncomeStatement extends Page
{
    private const PER_PAGE = 20;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-chart-bar';

    protected static ?string $navigationLabel = 'Income Statement';

    protected static string|UnitEnum|null $navigationGroup = 'Finance';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'income-statement';

    protected string $view = 'filament.physio.pages.finance.income-statement';

    // ─── Period selector ─────────────────────────────────────────────────────
    public string $period = 'monthly';

    public string $dateFrom = '';

    public string $dateTo = '';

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
    /** @var array{type: string, transactionCategoryId: string, description: string, amount: string, transactionDate: string, newCategoryName: string, showNewCategory: bool} */
    public array $createData = [
        'type'                    => 'income',
        'transactionCategoryId'   => '',
        'description'             => '',
        'amount'                  => '',
        'transactionDate'         => '',
        'newCategoryName'         => '',
        'showNewCategory'         => false,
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

    /** Encoded cursor for transaction table pagination (not URL-tracked). */
    public ?string $cursor = null;

    /** 1-based page tracker for the footer alongside cursor pagination. */
    public int $currentPage = 1;

    public string $currencySymbol = '$';

    /** Populated when the manage-categories modal opens. */
    /** @var list<array{id: int, name: string, isSystem: bool, transactionCount: int}> */
    public array $manageCategories = [];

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
        $this->createData['transactionDate'] = Carbon::today()->toDateString();
        $this->currencySymbol = CurrencyHelper::symbol(
            auth()->user()?->therapistProfile?->currency ?? 'USD'
        );
        $this->loadStatement();
    }

    public function getTitle(): string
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
        $this->period   = $period;
        $this->dateFrom = '';
        $this->dateTo   = '';
        $this->resetCursor();
        $this->loadStatement();
    }

    public function applyFilters(): void
    {
        $this->resetCursor();
        $this->loadStatement();
    }

    public function updatedDateFrom(): void
    {
        $this->applyDateRangeIfComplete();
    }

    public function updatedDateTo(): void
    {
        $this->applyDateRangeIfComplete();
    }

    private function applyDateRangeIfComplete(): void
    {
        if (! blank($this->dateFrom) && ! blank($this->dateTo)) {
            $this->resetCursor();
            $this->loadStatement();
        }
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

    // ─── Field-level validation ───────────────────────────────────────────────

    public function updated(string $propertyName): void
    {
        if ($propertyName === 'createData.type') {
            $this->createData['transactionCategoryId'] = '';
            $this->createData['showNewCategory']     = false;
            $this->createData['newCategoryName']     = '';
        }

        foreach (['createData.', 'editData.'] as $prefix) {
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
            'newCategoryName'       => '',
            'showNewCategory'       => false,
        ];

        $this->dispatch('finance-create-amount-reset');
    }

    public function addNewCategoryInCreate(CreateCustomCategoryAction $action): void
    {
        $therapistId = $this->resolveTherapistId();
        $name        = trim($this->createData['newCategoryName'] ?? '');
        $type        = TransactionType::from($this->createData['type'] ?? 'income');

        try {
            $category = $action->execute($name, $type, $therapistId);

            $this->createData['transactionCategoryId'] = (string) $category->id;
            $this->createData['newCategoryName']       = '';
            $this->createData['showNewCategory']       = false;

            Notification::make()->title('Category added')->success()->seconds(2)->send();

            $this->dispatch('finance-category-added', id: $category->id, name: $category->name, type: $type->value);
        } catch (ValidationException $e) {
            $this->notifyValidationFailed($e);
        }
    }

    // ─── Manage custom categories ─────────────────────────────────────────────

    public function loadManageCategories(): void
    {
        $therapistId = $this->resolveTherapistId();

        if ($therapistId === 0) {
            $this->manageCategories = [];

            return;
        }

        $this->manageCategories = $this->categoryService->getCategoriesForManagement(
            $therapistId,
            TransactionType::from($this->createData['type'] ?? 'income'),
        );
    }

    public function renameCustomCategory(UpdateCustomCategoryAction $action, int $categoryId, string $name): void
    {
        $therapistId = $this->resolveTherapistId();
        $type        = TransactionType::from($this->createData['type'] ?? 'income');

        try {
            $action->execute($categoryId, $name, $therapistId);

            $this->loadManageCategories();
            $this->dispatchFinanceCategoriesChanged($type);

            Notification::make()->title('Category renamed')->success()->seconds(2)->send();
            $this->dispatch('close-manage-categories-modal');
        } catch (AuthorizationException) {
            $this->notifyUnauthorized();
        } catch (ValidationException $e) {
            $this->notifyValidationFailed($e);
        }
    }

    public function deleteCustomCategory(DeleteCustomCategoryAction $action, int $categoryId): void
    {
        $therapistId = $this->resolveTherapistId();
        $type        = TransactionType::from($this->createData['type'] ?? 'income');

        try {
            $action->execute($categoryId, $therapistId);

            if ((string) $this->createData['transactionCategoryId'] === (string) $categoryId) {
                $this->createData['transactionCategoryId'] = '';
            }

            $this->loadManageCategories();
            $this->dispatchFinanceCategoriesChanged($type, $categoryId);

            Notification::make()->title('Category deleted')->success()->seconds(2)->send();
            $this->dispatch('close-manage-categories-modal');
        } catch (CategoryHasTransactionsException $e) {
            $this->dispatch(
                'finance-category-delete-blocked',
                message: 'Cannot be deleted — this category has transactions.',
            );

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

    public function resetManageCategories(): void
    {
        $this->manageCategories = [];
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

    public function addNewCategoryInEdit(CreateCustomCategoryAction $action): void
    {
        $therapistId = $this->resolveTherapistId();
        $name        = trim($this->editData['newCategoryName'] ?? '');
        $type        = TransactionType::from($this->editData['type'] ?? 'income');

        try {
            $category = $action->execute($name, $type, $therapistId);

            $this->editData['transactionCategoryId'] = (string) $category->id;
            $this->editData['newCategoryName']       = '';

            Notification::make()->title('Category added')->success()->seconds(2)->send();

            $this->dispatch('finance-category-added', id: $category->id, name: $category->name, type: $type->value);
        } catch (ValidationException $e) {
            $this->notifyValidationFailed($e);
        }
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

    // ─── PDF Export ───────────────────────────────────────────────────────────

    public function exportPdf(ExportIncomeStatementAction $action): StreamedResponse
    {
        [$from, $to] = $this->resolveDateRange();
        $therapistId = $this->resolveTherapistId();
        $user        = auth()->user();
        $profile     = $user?->therapistProfile;
        $currency    = $profile?->currency ?? 'USD';
        $lbpRate     = (float) ($profile?->lbp_rate ?? 90000.0);
        $bucket      = $this->resolveBucket($from, $to);

        $statement = $this->transactionService->getStatementForPeriod($therapistId, $from, $to, $bucket);

        $pdf = $action->execute(
            statement:      $statement,
            from:           $from,
            to:             $to,
            therapistName:  $user?->fullName() ?? '',
            currency:       $currency,
            lbpRate:        $lbpRate,
        );

        $filename = 'income-statement-'.$from->format('Y-m-d').'-to-'.$to->format('Y-m-d').'.pdf';

        return response()->streamDownload(
            static fn () => print ($pdf->output()),
            $filename,
            ['Content-Type' => 'application/pdf'],
        );
    }

    // ─── View data ────────────────────────────────────────────────────────────

    public function getTransactionsProperty(): CursorPaginator
    {
        $therapistId = $this->resolveTherapistId();

        if ($therapistId === 0) {
            return new CursorPaginator(collect(), self::PER_PAGE);
        }

        [$from, $to] = $this->resolveDateRange();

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

        [$from, $to] = $this->resolveDateRange();

        return $this->transactionService->countTransactions($therapistId, $from, $to);
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $therapistId     = $this->resolveTherapistId();
        $profile         = auth()->user()?->therapistProfile;
        $currency        = $profile?->currency ?? 'USD';
        $lbpRate         = (float) ($profile?->lbp_rate ?? 90000.0);
        [$from, $to]     = $this->resolveDateRange();
        $transactions    = $this->transactions;

        // Build a client-side payload for Alpine draft edit (string keys for JSON lookup)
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

        // All categories by type for edit modal Alpine filtering
        $allCategoriesByType = $this->buildAllCategoriesByType();

        // Categories for create form (reactive by type)
        $createCategories = $this->categoryService
            ->listForTherapist($therapistId, TransactionType::from($this->createData['type'] ?? 'income'))
            ->map(fn ($c): array => ['id' => (int) $c->id, 'name' => $c->name])
            ->values()
            ->all();

        return array_merge(parent::getViewData(), [
            'transactions'        => $transactions,
            'transactionsById'    => $transactionsById,
            'createCategories'    => $createCategories,
            'allCategoriesByType' => $allCategoriesByType,
            'currency'            => $currency,
            'lbpRate'             => $lbpRate,
            'currencySymbol'      => $this->currencySymbol,
            'formatter'           => CurrencyFormatter::class,
            'periodRangeLabel'    => $this->formatPeriodRangeLabel($from, $to),
        ]);
    }

    // ─── Validation ───────────────────────────────────────────────────────────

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
            'weekly' => [
                $now->copy()->startOfWeek(Carbon::MONDAY),
                $now->copy()->endOfWeek(Carbon::SUNDAY),
            ],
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
        return str_replace(',', '', trim($amount));
    }

    /**
     * @return array{0: string, 1: float}
     */
    private function resolveCurrencyContext(): array
    {
        $profile = auth()->user()?->therapistProfile;

        return [
            $profile?->currency ?? 'USD',
            (float) ($profile?->lbp_rate ?? 90000.0),
        ];
    }

    private function resolveStorageAmount(float $displayAmount, string $currency, float $lbpRate): float
    {
        if ($currency === 'LBP' && $lbpRate > 0) {
            return round($displayAmount / $lbpRate, 2);
        }

        return round($displayAmount, 2);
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
            'newCategoryName'       => '',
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
