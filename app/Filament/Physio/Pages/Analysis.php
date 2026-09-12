<?php

declare(strict_types=1);

namespace App\Filament\Physio\Pages;

use App\Domains\Analytics\DTO\AnalyticsFilterData;
use App\Domains\Analytics\Interface\Services\IAnalyticsService;
use App\Core\Support\PhysioUiPrefs;
use App\Domains\Exports\Actions\RequestPhysioExportAction;
use App\Domains\Exports\DTO\RequestPhysioExportData;
use App\Domains\Exports\Enums\PhysioExportType;
use App\Domains\Exports\Exceptions\PhysioExportAlreadyInProgressException;
use App\Domains\Exports\Models\PhysioExportRequest;
use App\Domains\Patients\Models\Patient;
use App\Domains\Subscriptions\Interface\Services\IFeatureAccessService;
use App\Domains\Subscriptions\Support\SubscriptionPlanFeatureCatalog;
use App\Filament\Concerns\ValidatesCustomDateRangeApply;
use App\Filament\Physio\Concerns\RequiresActiveTherapistSubscription;
use BackedEnum;
use Carbon\Carbon;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;

class Analysis extends Page
{
    use RequiresActiveTherapistSubscription;
    use ValidatesCustomDateRangeApply;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-chart-bar-square';

    protected static ?string $navigationLabel = 'Analytics';

    protected static ?int $navigationSort = 60;

    protected static string|\UnitEnum|null $navigationGroup = 'Business';

    protected static ?string $slug = 'analysis';

    protected string $view = 'filament.physio.pages.analysis';

    public string $period = 'monthly';

    public string $dateFrom = '';

    public string $dateTo = '';

    /** @var array<string, mixed> */
    public ?array $statCards = null;

    /** @var array<string, mixed> */
    public array $bookedVsCompleted = [];

    /** @var array<string, mixed> */
    public ?array $appointmentStatus = null;

    /** @var array<string, mixed> */
    public ?array $casesOpenedVsClosed = null;

    /** @var array<string, mixed> */
    public ?array $peakHours = null;

    /** @var array<string, mixed> */
    public ?array $bodyAreas = null;

    /** @var array<string, mixed> */
    public ?array $caseSeverity = null;

    /** @var array<string, mixed> */
    public ?array $caseCompletionRate = null;

    /** @var array<string, mixed> */
    public ?array $busiestDays = null;

    /** @var array<string, mixed> */
    public ?array $inactivePatients = null;

    /** @var array<string, mixed> */
    public array $keyInsight = [];

    private IAnalyticsService $analyticsService;

    private IFeatureAccessService $featureAccessService;

    public function boot(IAnalyticsService $analyticsService, IFeatureAccessService $featureAccessService): void
    {
        $this->analyticsService = $analyticsService;
        $this->featureAccessService = $featureAccessService;
    }

    public function analyticsExportsEnabled(): bool
    {
        return $this->featureAccessService->analyticsExportsEnabled($this->resolveTherapistId());
    }

    public function analyticsUpgradePlanLabel(): string
    {
        return SubscriptionPlanFeatureCatalog::BASIC_PLAN_NAME;
    }

    public function mount(): void
    {
        $this->period = PhysioUiPrefs::defaultPeriod('monthly');
        $this->loadAnalytics();
    }

    public function getTitle(): string
    {
        return 'Analytics';
    }

    public function getHeading(): string|Htmlable|null
    {
        return null;
    }

    public function getSubheading(): string|Htmlable|null
    {
        return null;
    }

    public function applyFilters(): void
    {
        $this->applyCustomDateRangeOrNotify(fn (): mixed => $this->loadAnalytics());
    }

    public function setPeriod(string $period): void
    {
        $this->period = $period;
        PhysioUiPrefs::rememberDefaultPeriod($period);
        $this->dateFrom = '';
        $this->dateTo = '';
        $this->loadAnalytics();
    }

    public function updatedPeriod(): void
    {
        $this->dateFrom = '';
        $this->dateTo = '';
        $this->loadAnalytics();
    }

    public function clearDateRange(): void
    {
        $this->dateFrom = '';
        $this->dateTo = '';
        $this->loadAnalytics();
    }

    public function exportInactivePatients(
        RequestPhysioExportAction $requestExportAction,
    ): void {
        $this->authorize('create', PhysioExportRequest::class);

        $therapistId = $this->resolveTherapistId();

        try {
            $requestExportAction->execute(new RequestPhysioExportData(
                exportType: PhysioExportType::InactivePatientsXlsx,
                therapistId: $therapistId,
                requestedBy: $therapistId,
                payload: [],
            ));

            Notification::make()
                ->title('Export queued')
                ->body('We will notify you when your file is ready.')
                ->info()
                ->send();
        } catch (PhysioExportAlreadyInProgressException $exception) {
            Notification::make()
                ->title('Export already in progress')
                ->body($exception->getMessage())
                ->warning()
                ->send();
        }
    }

    /**
     * @return array{
     *     from: Carbon,
     *     to: Carbon,
     *     statCards: array<string, mixed>,
     *     bookedVsCompleted: array<string, mixed>,
     *     appointmentStatus: array<string, mixed>,
     *     casesOpenedVsClosed: array<string, mixed>,
     *     bodyAreas: array<string, mixed>,
     *     caseSeverity: array<string, mixed>,
     *     caseCompletionRate: array<string, mixed>,
     *     busiestDays: array<string, mixed>,
     *     peakHours: array<string, mixed>,
     *     inactivePatients: array<string, mixed>,
     * }
     */
    private function buildExportData(): array
    {
        [$from, $to] = $this->resolveDateRange();
        $filter = new AnalyticsFilterData($this->resolveTherapistId(), $from, $to);

        return [
            'from' => $from,
            'to' => $to,
            'statCards' => $this->analyticsService->getStatCards($filter),
            'bookedVsCompleted' => $this->analyticsService->getBookedVsCompleted($filter),
            'appointmentStatus' => $this->analyticsService->getAppointmentStatusBreakdown($filter),
            'casesOpenedVsClosed' => $this->analyticsService->getCasesOpenedVsClosed($filter),
            'bodyAreas' => $this->analyticsService->getBodyAreas($filter),
            'caseSeverity' => $this->analyticsService->getCaseSeverity($filter),
            'caseCompletionRate' => $this->analyticsService->getCaseCompletionRate($filter),
            'busiestDays' => $this->analyticsService->getBusiestDays($filter),
            'peakHours' => $this->analyticsService->getPeakHours($filter),
            'inactivePatients' => $this->analyticsService->getInactivePatients($filter),
        ];
    }

    public function loadAnalytics(): void
    {
        $this->authorize('viewAny', Patient::class);

        $therapistId = $this->resolveTherapistId();

        if ($therapistId === 0) {
            $this->resetAnalyticsData();

            return;
        }

        [$from, $to] = $this->resolveDateRange();
        $filter = new AnalyticsFilterData($therapistId, $from, $to);

        $this->statCards = $this->featureAccessService->hasAnalyticsMetric($therapistId, 'stat_cards')
            ? $this->analyticsService->getStatCards($filter)
            : null;
        $this->bookedVsCompleted = $this->analyticsService->getBookedVsCompleted($filter);
        $this->appointmentStatus = $this->featureAccessService->hasAnalyticsMetric($therapistId, 'session_status_breakdown')
            ? $this->analyticsService->getAppointmentStatusBreakdown($filter)
            : null;
        $this->casesOpenedVsClosed = $this->featureAccessService->hasAnalyticsMetric($therapistId, 'case_opened_closed')
            ? $this->analyticsService->getCasesOpenedVsClosed($filter)
            : null;
        $this->peakHours = $this->featureAccessService->hasAnalyticsMetric($therapistId, 'session_peak_hours')
            ? $this->analyticsService->getPeakHours($filter)
            : null;
        $this->bodyAreas = $this->featureAccessService->hasAnalyticsMetric($therapistId, 'case_body_areas')
            ? $this->analyticsService->getBodyAreas($filter)
            : null;
        $this->caseSeverity = $this->featureAccessService->hasAnalyticsMetric($therapistId, 'case_severity')
            ? $this->analyticsService->getCaseSeverity($filter)
            : null;
        $this->caseCompletionRate = $this->featureAccessService->hasAnalyticsMetric($therapistId, 'case_completion_rate')
            ? $this->analyticsService->getCaseCompletionRate($filter)
            : null;
        $this->busiestDays = $this->featureAccessService->hasAnalyticsMetric($therapistId, 'session_busiest_days')
            ? $this->analyticsService->getBusiestDays($filter)
            : null;
        $this->inactivePatients = $this->featureAccessService->hasAnalyticsMetric($therapistId, 'inactive_patients_list')
            ? $this->analyticsService->getInactivePatients($filter)
            : null;
        $this->keyInsight = $this->featureAccessService->hasAnalyticsMetric($therapistId, 'session_busiest_days')
            && $this->featureAccessService->hasAnalyticsMetric($therapistId, 'inactive_patients_list')
            ? $this->analyticsService->getKeyInsight($filter)
            : [];

        $this->dispatchChartsReady();
    }

    private function dispatchChartsReady(): void
    {
        $this->dispatch('analytics-charts-updated', period: $this->period);
        $this->js('window.setTimeout(function () { window.dispatchEvent(new CustomEvent("theralink-analytics-ready")); }, 50)');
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

    private function exportFilename(string $extension): string
    {
        $dateStamp = Carbon::now()->format('Y-m-d');

        if (! blank($this->dateFrom) && ! blank($this->dateTo)) {
            return "theralink-analytics-{$this->dateFrom}-to-{$this->dateTo}.{$extension}";
        }

        return "theralink-analytics-{$this->period}-{$dateStamp}.{$extension}";
    }

    private function resolveTherapistId(): int
    {
        return (int) (auth()->id() ?? 0);
    }

    private function resetAnalyticsData(): void
    {
        $this->statCards = null;
        $this->bookedVsCompleted = ['has_data' => false, 'labels' => [], 'booked' => [], 'completed' => [], 'sparse' => true];
        $this->appointmentStatus = null;
        $this->casesOpenedVsClosed = null;
        $this->peakHours = null;
        $this->bodyAreas = null;
        $this->caseSeverity = null;
        $this->caseCompletionRate = null;
        $this->busiestDays = null;
        $this->inactivePatients = null;
        $this->keyInsight = ['message' => ''];
    }
}
