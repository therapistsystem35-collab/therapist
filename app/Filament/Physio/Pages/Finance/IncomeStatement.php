<?php

declare(strict_types=1);

namespace App\Filament\Physio\Pages\Finance;

use App\Core\Support\PhysioUiPrefs;
use App\Domains\Finance\DTO\IncomeStatementPeriodCriteria;
use App\Domains\Finance\Enums\TransactionType;
use App\Domains\Finance\Exceptions\CategoryHasTransactionsException;
use App\Domains\Finance\Models\Transaction;
use App\Domains\Finance\Models\TransactionCategory;
use App\Domains\Finance\Services\IncomeStatementReportService;
use App\Domains\Finance\Services\TransactionCategoryService;
use App\Domains\Finance\Services\TransactionService;
use App\Domains\Finance\Support\CurrencyFormatter;
use App\Domains\Finance\Support\CurrencyHelper;
use App\Domains\Finance\Support\IncomeStatementPeriodResolver;
use App\Domains\Therapists\Actions\UpdateTherapistCurrencyAction;
use App\Domains\Therapists\DTO\UpdateTherapistCurrencyData;
use App\Filament\Concerns\ValidatesCustomDateRangeApply;
use App\Filament\Physio\Concerns\ManagesIncomeStatementTransactions;
use App\Filament\Physio\Concerns\RequiresActiveTherapistSubscription;
use BackedEnum;
use Carbon\Carbon;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Throwable;

class IncomeStatement extends Page
{
    use ManagesIncomeStatementTransactions;
    use RequiresActiveTherapistSubscription;
    use ValidatesCustomDateRangeApply;

    private const CATEGORY_NAME_DISPLAY_LIMIT = 40;

    /** How many locked/system categories to show before the "Show all" toggle. */
    private const LOCKED_CATEGORY_PREVIEW_COUNT = 4;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-chart-bar';

    protected static ?string $navigationLabel = 'My Income';

    protected static ?int $navigationSort = 70;

    protected static string|\UnitEnum|null $navigationGroup = 'Business';

    protected static ?string $slug = 'income-statement';

    protected string $view = 'filament.physio.pages.finance.income-statement';

    public string $period = 'monthly';

    public string $dateFrom = '';

    public string $dateTo = '';

    /** @var array{totalRevenue: float, totalExpenses: float, netProfit: float, marginPercent: float, expenseBreakdown: list<array{category: string, total: float}>, series: list<array{label: string, income: float, expense: float}>} */
    public array $statementData = [
        'totalRevenue' => 0.0,
        'totalExpenses' => 0.0,
        'netProfit' => 0.0,
        'marginPercent' => 0.0,
        'expenseBreakdown' => [],
        'series' => [],
    ];

    public string $categoryFilterType = 'income';

    /** @var array{id: ?int, name: string, type: string} */
    public array $categoryFormData = [
        'id' => null,
        'name' => '',
        'type' => 'income',
    ];

    #[Locked]
    public ?int $deletingCategoryId = null;

    #[Locked]
    public string $deletingCategoryName = '';

    /** @var list<array{id: int, name: string, isSystem: bool, transactionCount: int}> */
    public array $categoryRows = [];

    protected TransactionService $transactionService;

    protected TransactionCategoryService $categoryService;

    public function boot(
        TransactionService $transactionService,
        TransactionCategoryService $categoryService,
    ): void {
        $this->transactionService = $transactionService;
        $this->categoryService = $categoryService;
    }

    public function mount(): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        $this->period = PhysioUiPrefs::defaultPeriod('monthly');
        $this->mountIncomeStatementTransactions();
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

    public function setPeriod(string $period): void
    {
        if (! in_array($period, ['weekly', 'monthly', 'yearly'], true)) {
            return;
        }

        $this->period = $period;
        PhysioUiPrefs::rememberDefaultPeriod($period);
        $this->dateFrom = '';
        $this->dateTo = '';
        $this->resetCursor();
        $this->dispatch('finance-period-changed');
        $this->loadStatement();
    }

    public function applyFilters(): void
    {
        $this->applyCustomDateRangeOrNotify(function (): void {
            $this->resetCursor();
            $this->dispatch('finance-period-changed');
            $this->loadStatement();
        });
    }

    public function clearDateRange(): void
    {
        $this->dateFrom = '';
        $this->dateTo = '';
        $this->resetCursor();
        $this->dispatch('finance-period-changed');
        $this->loadStatement();
    }

    public function setDisplayCurrency(string $currency): void
    {
        if (! in_array($currency, ['USD', 'LBP'], true)) {
            return;
        }

        if ($this->displayCurrency === $currency) {
            return;
        }

        $this->displayCurrency = $currency;
        $this->currencySymbol = CurrencyHelper::symbol($currency);

        $this->dispatch(
            'finance-display-currency-changed',
            currency: $this->displayCurrency,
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

        $this->authorize('update', $profile);

        $previousCurrency = $profile->currency ?? 'USD';
        $lbpRate = (float) ($profile->lbp_rate ?? 90000.0);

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
        $this->currencySymbol = CurrencyHelper::symbol($currency);

        $this->dispatch(
            'display-currency-reverted',
            currency: $currency,
            transactionsById: $this->buildTransactionsByIdForClient(),
        );
    }

    public function updated(string $propertyName): void
    {
        if ($this->handleTransactionPropertyUpdated($propertyName)) {
            return;
        }

        foreach (['categoryFormData.'] as $prefix) {
            if (! str_starts_with($propertyName, $prefix)) {
                continue;
            }

            try {
                $this->validateOnly($propertyName, $this->categoryFormRules(false), $this->categoryFormMessages());
            } catch (ValidationException) {
                // Field-level errors only.
            }

            return;
        }
    }

    #[On('transaction-saved')]
    public function onTransactionSaved(): void
    {
        $this->loadStatement();
    }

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
            'id' => null,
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
            'id' => $categoryId,
            'name' => (string) ($row['name'] ?? ''),
            'type' => $this->categoryFilterType,
        ];
    }

    public function resetCategoryForm(): void
    {
        $this->resetValidation();
        $this->categoryFormData = [
            'id' => null,
            'name' => '',
            'type' => $this->categoryFilterType,
        ];
    }

    public function saveCategoryForm(): void
    {
        $therapistId = $this->resolveTherapistId();
        $name = trim($this->categoryFormData['name'] ?? '');
        $type = TransactionType::from($this->categoryFormData['type'] ?? $this->categoryFilterType);
        $categoryId = $this->categoryFormData['id'] ?? null;

        try {
            $this->validate($this->categoryFormRules($categoryId !== null), $this->categoryFormMessages());

            if ($categoryId === null) {
                $this->authorize('create', TransactionCategory::class);
                $this->categoryService->createCustomCategory($name, $type, $therapistId);
                Notification::make()->title('Category added')->success()->seconds(2)->send();
            } else {
                $category = $this->categoryService->findById((int) $categoryId);

                if ($category === null) {
                    throw new AuthorizationException;
                }

                $this->authorize('update', $category);
                $this->categoryService->updateCustomCategory((int) $categoryId, $name, $therapistId);
                Notification::make()->title('Category updated')->success()->seconds(2)->send();
            }

            $this->resetCategoryForm();
            $this->loadCategoryTable();
            $this->dispatchFinanceCategoriesChanged($type);
            $this->dispatch('close-category-form-modal');
        } catch (ValidationException $e) {
            throw $this->remapCategoryFormValidation($e);
        }
    }

    public function openDeleteCategoryModal(int $categoryId, string $name): void
    {
        $this->deletingCategoryId = $categoryId;
        $this->deletingCategoryName = $name;
    }

    public function resetDeleteCategoryModal(): void
    {
        $this->deletingCategoryId = null;
        $this->deletingCategoryName = '';
    }

    public function deleteCustomCategory(?int $categoryId = null): void
    {
        $targetId = $categoryId ?? $this->deletingCategoryId;
        $therapistId = $this->resolveTherapistId();

        if ($targetId === null || $targetId <= 0) {
            return;
        }

        $type = TransactionType::from($this->categoryFilterType);

        try {
            $category = $this->categoryService->findById($targetId);

            if ($category === null) {
                throw new AuthorizationException;
            }

            $this->authorize('delete', $category);

            $this->categoryService->deleteCustomCategory($targetId, $therapistId);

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
        } catch (ValidationException $e) {
            $this->notifyValidationFailed($e);
        }
    }

    public function loadStatement(): void
    {
        $therapistId = $this->resolveTherapistId();

        if ($therapistId === 0) {
            return;
        }

        $this->authorize('viewStatement', Transaction::class);

        $report = app(IncomeStatementReportService::class)->execute(
            $therapistId,
            $this->statementPeriodCriteria(),
        );

        $this->statementData = [
            'totalRevenue' => $report->totalRevenue,
            'totalExpenses' => $report->totalExpenses,
            'netProfit' => $report->netProfit,
            'marginPercent' => $report->marginPercent,
            'expenseBreakdown' => $report->expenseBreakdown,
            'series' => $report->series,
        ];

        $this->dispatch('finance-charts-updated');
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $lbpRate = $this->resolveLbpRate();
        $displayCurrency = $this->displayCurrency;

        $base = [
            'displayCurrency' => $displayCurrency,
            'lbpRate' => $lbpRate,
            'currencySymbol' => $this->currencySymbol,
            'formatter' => CurrencyFormatter::class,
            'periodRangeLabel' => $this->formatPeriodRangeLabel(
                ...app(IncomeStatementPeriodResolver::class)->resolveDateRange($this->statementPeriodCriteria()),
            ),
            'allCategoriesByType' => $this->buildAllCategoriesByType(),
            'createCategories' => $this->categoryService
                ->listForTherapist($this->resolveTherapistId(), TransactionType::from($this->createData['type'] ?? 'income'))
                ->map(fn ($c): array => ['id' => (int) $c->id, 'name' => $c->name])
                ->values()
                ->all(),
        ];

        if (app()->runningUnitTests()) {
            return array_merge(parent::getViewData(), $base, $this->getTransactionsViewData());
        }

        return array_merge(parent::getViewData(), $base, [
            // Production transactions island owns table payloads; parent still needs
            // empty defaults for any shared Alpine sync before the child mounts.
            'transactions' => collect(),
            'transactionsById' => [],
            'transactionsFilterRangeLabel' => '',
        ]);
    }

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

    private function statementPeriodCriteria(): IncomeStatementPeriodCriteria
    {
        return new IncomeStatementPeriodCriteria(
            period: $this->period,
            dateFrom: $this->dateFrom,
            dateTo: $this->dateTo,
        );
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

    private function notifyValidationFailed(ValidationException $e): void
    {
        $messages = collect($e->errors())->flatten()->take(3)->implode("\n");

        Notification::make()
            ->title('Please fix the invalid fields')
            ->body($messages !== '' ? $messages : null)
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
            type: $type->value,
            allCategoriesByType: $this->buildAllCategoriesByType(),
            deletedCategoryId: $deletedCategoryId,
        );
    }
}
