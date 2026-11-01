<?php

declare(strict_types=1);

namespace App\Filament\Physio\Pages\Finance;

use App\Core\Support\PhysioUiPrefs;
use App\Domains\Finance\DTO\IncomeStatementPeriodCriteria;
use App\Domains\Finance\Models\Transaction;
use App\Domains\Finance\Services\IncomeStatementReportService;
use App\Domains\Finance\Support\CurrencyFormatter;
use App\Domains\Finance\Support\CurrencyHelper;
use App\Domains\Finance\Support\IncomeStatementPeriodResolver;
use App\Domains\Therapists\Actions\UpdateTherapistCurrencyAction;
use App\Domains\Therapists\DTO\UpdateTherapistCurrencyData;
use App\Filament\Concerns\ValidatesCustomDateRangeApply;
use App\Filament\Physio\Concerns\RequiresActiveTherapistSubscription;
use BackedEnum;
use Carbon\Carbon;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\On;
use Throwable;

class IncomeStatement extends Page
{
    use RequiresActiveTherapistSubscription;
    use ValidatesCustomDateRangeApply;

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

    public string $displayCurrency = 'USD';

    public string $currencySymbol = '$';

    public function mount(): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        $this->period = PhysioUiPrefs::defaultPeriod('monthly');
        $this->displayCurrency = auth()->user()?->therapistProfile?->currency ?? 'USD';
        $this->currencySymbol = CurrencyHelper::symbol($this->displayCurrency);
        $this->loadStatement();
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
        $this->dispatchFinancePeriodChanged();
        $this->loadStatement();
    }

    public function applyFilters(): void
    {
        $this->applyCustomDateRangeOrNotify(function (): void {
            $this->dispatchFinancePeriodChanged();
            $this->loadStatement();
        });
    }

    public function clearDateRange(): void
    {
        $this->dateFrom = '';
        $this->dateTo = '';
        $this->dispatchFinancePeriodChanged();
        $this->loadStatement();
    }

    private function dispatchFinancePeriodChanged(): void
    {
        $this->dispatch(
            'finance-period-changed',
            period: $this->period,
            dateFrom: $this->dateFrom !== '' ? $this->dateFrom : null,
            dateTo: $this->dateTo !== '' ? $this->dateTo : null,
        );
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
            report($e);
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
        );
    }

    #[On('transaction-saved')]
    public function onTransactionSaved(): void
    {
        $this->loadStatement();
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

        return array_merge(parent::getViewData(), [
            'displayCurrency' => $displayCurrency,
            'lbpRate' => $lbpRate,
            'currencySymbol' => $this->currencySymbol,
            'formatter' => CurrencyFormatter::class,
            'periodRangeLabel' => $this->formatPeriodRangeLabel(
                ...app(IncomeStatementPeriodResolver::class)->resolveDateRange($this->statementPeriodCriteria()),
            ),
        ]);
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

    protected function resolveTherapistId(): int
    {
        return (int) auth()->id();
    }

    protected function resolveLbpRate(): float
    {
        return (float) (auth()->user()?->therapistProfile?->lbp_rate ?? 90000.0);
    }
}
