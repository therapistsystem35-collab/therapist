<?php

declare(strict_types=1);

namespace App\Filament\Physio\Concerns;

use App\Domains\Finance\DTO\CreateTransactionData;
use App\Domains\Finance\DTO\TransactionsTableFilterCriteria;
use App\Domains\Finance\DTO\UpdateTransactionData;
use App\Domains\Finance\Enums\TransactionType;
use App\Domains\Finance\Models\Transaction;
use App\Domains\Finance\Support\CurrencyFormatter;
use App\Domains\Finance\Support\CurrencyHelper;
use App\Domains\Finance\Support\TransactionsTableDateRangeResolver;
use Carbon\Carbon;
use Filament\Notifications\Notification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Pagination\Cursor;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Throwable;

/**
 * Income Statement transactions table: filter, cursor pagination, create/edit/delete.
 *
 * Shared by {@see \App\Filament\Physio\Pages\Finance\IncomeStatement} and the
 * future {@see IncomeStatementTransactionsTable} island (Phase 17).
 *
 * Host `boot()` must inject:
 * - {@see $transactionService}
 * - {@see $categoryService}
 *
 * Host `mount()` should call {@see mountIncomeStatementTransactions()}.
 * Host `updated()` should call {@see handleTransactionPropertyUpdated()} first;
 * return true means the property was handled (skip category validation).
 *
 * Naming notes (conflict-free when composed with parent categories/statement):
 * - {@see resolveTherapistId()} lives only here (parent categories reuse it).
 * - Filter range label uses {@see formatTransactionsFilterRangeLabel()} →
 *   private {@see formatTxDateRangeLabel()} (parent keeps {@see formatPeriodRangeLabel()}).
 * - Validation messages: {@see transactionValidationMessages()} (not `messages()`).
 * - Notify helpers: {@see notifyTransactionValidationFailed()} /
 *   {@see notifyTransactionSaveFailed()} (parent categories keep `notifyValidationFailed`).
 */
trait ManagesIncomeStatementTransactions
{
    private const PER_PAGE = 20;

    /**
     * Transactions-table-only filter (independent of page-level $period).
     * Values: daily | weekly | monthly | all | custom
     */
    public string $transactionsFilter = 'monthly';

    public ?string $transactionsFilterFrom = null;

    public ?string $transactionsFilterTo = null;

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

    /** Encoded cursor for transaction table pagination (not URL-tracked). */
    public ?string $cursor = null;

    /** 1-based page tracker for the footer alongside cursor pagination. */
    public int $currentPage = 1;

    public string $displayCurrency = 'USD';

    public string $currencySymbol = '$';

    protected function mountIncomeStatementTransactions(): void
    {
        $this->createData['transactionDate'] = Carbon::today()->toDateString();
        $this->displayCurrency = auth()->user()?->therapistProfile?->currency ?? 'USD';
        $this->currencySymbol = CurrencyHelper::symbol($this->displayCurrency);
    }

    // ─── Cross-island events ──────────────────────────────────────────────────

    #[On('finance-period-changed')]
    public function onFinancePeriodChanged(): void
    {
        $this->resetCursor();
    }

    #[On('finance-display-currency-changed')]
    public function onFinanceDisplayCurrencyChanged(?string $currency = null): void
    {
        if ($currency !== null && in_array($currency, ['USD', 'LBP'], true)) {
            $this->displayCurrency = $currency;
            $this->currencySymbol = CurrencyHelper::symbol($currency);
        }
    }

    #[On('display-currency-reverted')]
    public function onDisplayCurrencyReverted(?string $currency = null): void
    {
        if ($currency !== null && in_array($currency, ['USD', 'LBP'], true)) {
            $this->displayCurrency = $currency;
            $this->currencySymbol = CurrencyHelper::symbol($currency);
        }
    }

    #[On('finance-categories-changed')]
    public function onFinanceCategoriesChanged(): void
    {
        // Remorph refreshes createCategories via getTransactionsViewData.
    }

    /**
     * After create/update/delete: notify parent KPIs/charts; reload statement when host has it.
     */
    protected function afterTransactionMutation(): void
    {
        $this->dispatch('transaction-saved');

        if (method_exists($this, 'loadStatement')) {
            $this->loadStatement();
        }
    }

    // ─── Pagination ───────────────────────────────────────────────────────────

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

    // ─── Field-level validation (host updated() delegates here) ───────────────

    /**
     * Live validation / sync for transaction form properties.
     * Host `updated()` should call this and stop when it returns true.
     */
    protected function handleTransactionPropertyUpdated(string $propertyName): bool
    {
        if ($propertyName === 'createData.type') {
            $this->createData['transactionCategoryId'] = '';
        }

        foreach (['createData.', 'editData.'] as $prefix) {
            if (! str_starts_with($propertyName, $prefix)) {
                continue;
            }

            try {
                $this->validateOnly(
                    $propertyName,
                    array_merge($this->createRules(), $this->editRules()),
                    $this->transactionValidationMessages(),
                );
            } catch (ValidationException) {
                // Field-level errors only.
            }

            return true;
        }

        return false;
    }

    // ─── Create transaction ───────────────────────────────────────────────────

    public function saveTransaction(): void
    {
        [$currency, $lbpRate] = $this->resolveCurrencyContext();
        $displayAmount = (float) $this->normalizeAmountInput($this->createData['amount']);
        $this->createData['amount'] = (string) $displayAmount;

        try {
            $this->validate($this->createRules(), $this->transactionValidationMessages());
        } catch (ValidationException $e) {
            $this->notifyTransactionValidationFailed($e);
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

            $this->transactionService->createTransaction(
                new CreateTransactionData(
                    transactionCategoryId: (int) $this->createData['transactionCategoryId'],
                    type: TransactionType::from($this->createData['type']),
                    description: blank($this->createData['description']) ? null : $this->createData['description'],
                    amount: $storageAmount,
                    transactionDate: $this->createData['transactionDate'],
                ),
                $this->resolveTherapistId(),
            );

            $this->resetCreateForm();
            $this->resetCursor();
            $this->afterTransactionMutation();

            Notification::make()
                ->title('Transaction added')
                ->success()
                ->seconds(3)
                ->send();

            $this->dispatch('close-transaction-modal');
        } catch (ValidationException $e) {
            $this->notifyTransactionValidationFailed($e);
            throw $e;
        } catch (Throwable $e) {
            Log::error('Income statement create transaction failed', ['exception' => $e]);
            $this->notifyTransactionSaveFailed();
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

    // ─── Edit transaction (Alpine draft) ──────────────────────────────────────

    public function submitEditTransactionFromClient(int $id, array $clientEditData): void
    {
        if ($id <= 0) {
            return;
        }

        $this->editingTransactionId = $id;
        [$currency, $lbpRate] = $this->resolveCurrencyContext();
        $displayAmount = (float) $this->normalizeAmountInput((string) ($clientEditData['amount'] ?? ''));
        $clientEditData['amount'] = (string) $displayAmount;
        $this->editData = array_merge($this->defaultEditData(), $clientEditData);

        try {
            $this->validate($this->editRules(), $this->transactionValidationMessages());
        } catch (ValidationException $e) {
            $this->notifyTransactionValidationFailed($e);
            throw $e;
        }

        $storageAmount = $this->resolveStorageAmount($displayAmount, $currency, $lbpRate);

        if ($storageAmount < 0.01) {
            throw ValidationException::withMessages([
                'editData.amount' => 'Amount must be greater than zero.',
            ]);
        }

        try {
            $transaction = $this->transactionService->findTransactionById($id);

            if ($transaction === null) {
                throw new AuthorizationException;
            }

            $this->authorize('update', $transaction);

            $this->transactionService->updateTransaction(
                $id,
                new UpdateTransactionData(
                    transactionCategoryId: (int) $this->editData['transactionCategoryId'],
                    type: TransactionType::from($this->editData['type']),
                    description: blank($this->editData['description']) ? null : $this->editData['description'],
                    amount: $storageAmount,
                    transactionDate: $this->editData['transactionDate'],
                ),
                $this->resolveTherapistId(),
            );

            $this->resetEditForm();
            $this->afterTransactionMutation();

            Notification::make()
                ->title('Transaction updated')
                ->success()
                ->seconds(3)
                ->send();

            $this->dispatch('close-edit-transaction-modal');
        } catch (ValidationException $e) {
            $this->notifyTransactionValidationFailed($e);
            throw $e;
        } catch (AuthorizationException $e) {
            throw $e;
        } catch (Throwable $e) {
            Log::error('Income statement update transaction failed', ['exception' => $e]);
            $this->notifyTransactionSaveFailed();
        }
    }

    public function resetEditForm(): void
    {
        $this->resetValidation();
        $this->editData = $this->defaultEditData();
        $this->editingTransactionId = null;
    }

    // ─── Delete transaction ───────────────────────────────────────────────────

    public function openDeleteModal(int $id): void
    {
        $this->deletingTransactionId = $id;
    }

    public function deleteTransaction(): void
    {
        if ($this->deletingTransactionId === null) {
            return;
        }

        try {
            $transaction = $this->transactionService->findTransactionById($this->deletingTransactionId);

            if ($transaction === null) {
                throw new AuthorizationException;
            }

            $this->authorize('delete', $transaction);

            $this->transactionService->deleteTransaction($this->deletingTransactionId, $this->resolveTherapistId());

            $this->deletingTransactionId = null;
            $this->resetCursor();
            $this->afterTransactionMutation();

            Notification::make()
                ->title('Transaction deleted')
                ->success()
                ->seconds(3)
                ->send();

            $this->dispatch('close-delete-transaction-modal');
        } catch (AuthorizationException $e) {
            throw $e;
        } catch (Throwable $e) {
            Log::error('Income statement delete transaction failed', ['exception' => $e]);
            $this->notifyTransactionSaveFailed();
        }
    }

    // ─── Computed / view data ─────────────────────────────────────────────────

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
     * Blade payload for the transactions island (or parent merge via getViewData).
     *
     * @return array{
     *     transactions: CursorPaginator,
     *     transactionsById: array<string, array{id: int, type: string, transactionCategoryId: string, description: string, amount: string, transactionDate: string}>,
     *     createCategories: list<array{id: int, name: string}>,
     *     allCategoriesByType: array{income: list<array{id: int, name: string}>, expense: list<array{id: int, name: string>}>,
     *     displayCurrency: string,
     *     lbpRate: float,
     *     currencySymbol: string,
     *     formatter: class-string,
     *     transactionsFilterRangeLabel: string
     * }
     */
    protected function getTransactionsViewData(): array
    {
        $therapistId = $this->resolveTherapistId();
        $lbpRate = $this->resolveLbpRate();
        $transactions = $this->transactions;
        $displayCurrency = $this->displayCurrency;

        $createCategories = $this->categoryService
            ->listForTherapist($therapistId, TransactionType::from($this->createData['type'] ?? 'income'))
            ->map(fn ($c): array => ['id' => (int) $c->id, 'name' => $c->name])
            ->values()
            ->all();

        return [
            'transactions'                 => $transactions,
            'transactionsById'             => $this->buildTransactionsByIdForClient($transactions, $displayCurrency, $lbpRate),
            'createCategories'             => $createCategories,
            'allCategoriesByType'          => $this->buildAllCategoriesByType(),
            'displayCurrency'              => $displayCurrency,
            'lbpRate'                      => $lbpRate,
            'currencySymbol'               => $this->currencySymbol,
            'formatter'                    => CurrencyFormatter::class,
            'transactionsFilterRangeLabel' => $this->formatTransactionsFilterRangeLabel(),
        ];
    }

    // ─── Validation ───────────────────────────────────────────────────────────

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
    protected function transactionValidationMessages(): array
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

    protected function resolveTherapistId(): int
    {
        return (int) auth()->id();
    }

    /**
     * Table-only date range. Null means unbounded ("all").
     *
     * @return array{0: Carbon, 1: Carbon}|null
     */
    protected function resolveTransactionsDateRange(): ?array
    {
        return app(TransactionsTableDateRangeResolver::class)->resolve(
            new TransactionsTableFilterCriteria(
                filter: $this->transactionsFilter,
                from: $this->transactionsFilterFrom,
                to: $this->transactionsFilterTo,
            ),
        );
    }

    protected function formatTransactionsFilterRangeLabel(): string
    {
        if ($this->transactionsFilter === 'all') {
            return 'All time';
        }

        $range = $this->resolveTransactionsDateRange();

        if ($range === null) {
            return 'All time';
        }

        return $this->formatTxDateRangeLabel($range[0], $range[1]);
    }

    /**
     * Private date-range formatter for the transactions filter label.
     * Parent statement KPIs keep their own {@see formatPeriodRangeLabel()}.
     */
    private function formatTxDateRangeLabel(Carbon $from, Carbon $to): string
    {
        if ($from->isSameDay($to)) {
            return $from->format('M j, Y');
        }

        if ($from->year === $to->year) {
            return $from->format('M j').' – '.$to->format('M j, Y');
        }

        return $from->format('M j, Y').' – '.$to->format('M j, Y');
    }

    protected function normalizeAmountInput(string $amount): string
    {
        return CurrencyHelper::normalizeAmountInput($amount);
    }

    /**
     * @return array{0: string, 1: float}
     */
    protected function resolveCurrencyContext(): array
    {
        return [
            $this->displayCurrency,
            $this->resolveLbpRate(),
        ];
    }

    protected function resolveLbpRate(): float
    {
        return (float) (auth()->user()?->therapistProfile?->lbp_rate ?? 90000.0);
    }

    /**
     * @return array<string, array{id: int, type: string, transactionCategoryId: string, description: string, amount: string, transactionDate: string}>
     */
    protected function buildTransactionsByIdForClient(
        ?CursorPaginator $transactions = null,
        ?string $currency = null,
        ?float $lbpRate = null,
    ): array {
        $transactions ??= $this->transactions;
        $currency ??= $this->displayCurrency;
        $lbpRate ??= $this->resolveLbpRate();

        $transactionsById = [];

        foreach ($transactions->items() as $t) {
            $transactionsById[(string) $t->id] = [
                'id'                    => (int) $t->id,
                'type'                  => $t->type instanceof TransactionType ? $t->type->value : (string) $t->type,
                'transactionCategoryId' => (string) $t->transaction_category_id,
                'description'           => (string) ($t->description ?? ''),
                'amount'                => $this->formatAmountForEntry((float) $t->amount, $currency, $lbpRate),
                'transactionDate'       => $t->transaction_date instanceof Carbon
                    ? $t->transaction_date->toDateString()
                    : (string) $t->transaction_date,
            ];
        }

        return $transactionsById;
    }

    protected function resolveStorageAmount(float $displayAmount, string $currency, float $lbpRate): float
    {
        return CurrencyHelper::resolveStorageAmount($displayAmount, $currency, $lbpRate);
    }

    protected function formatAmountForEntry(float $storageAmount, string $currency, float $lbpRate): string
    {
        if ($currency === 'LBP' && $lbpRate > 0) {
            return (string) (int) round($storageAmount * $lbpRate, 0);
        }

        return number_format($storageAmount, 2, '.', '');
    }

    /** @return array<string, mixed> */
    protected function defaultEditData(): array
    {
        return [
            'type'                  => 'income',
            'transactionCategoryId' => '',
            'description'           => '',
            'amount'                => '',
            'transactionDate'       => '',
        ];
    }

    /**
     * @return array{income: list<array{id: int, name: string}>, expense: list<array{id: int, name: string}>}
     */
    protected function buildAllCategoriesByType(): array
    {
        $therapistId = $this->resolveTherapistId();

        return [
            'income' => $this->categoryService->listForTherapist($therapistId, TransactionType::Income)
                ->map(fn ($c): array => ['id' => (int) $c->id, 'name' => $c->name])
                ->values()
                ->all(),
            'expense' => $this->categoryService->listForTherapist($therapistId, TransactionType::Expense)
                ->map(fn ($c): array => ['id' => (int) $c->id, 'name' => $c->name])
                ->values()
                ->all(),
        ];
    }

    protected function notifyTransactionValidationFailed(ValidationException $e): void
    {
        $messages = collect($e->errors())->flatten()->take(3)->implode("\n");

        Notification::make()
            ->title('Please fix the invalid fields')
            ->body($messages !== '' ? $messages : null)
            ->danger()
            ->send();
    }

    protected function notifyTransactionSaveFailed(): void
    {
        Notification::make()
            ->title('Something went wrong')
            ->body('Please try again.')
            ->danger()
            ->send();
    }
}
