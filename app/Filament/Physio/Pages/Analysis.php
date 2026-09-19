<?php

declare(strict_types=1);

namespace App\Filament\Physio\Pages;

use App\Core\Support\PhysioUiPrefs;
use App\Domains\Analytics\Physio\DTO\AnalyticsFilterData;
use App\Domains\Analytics\Physio\Services\AnalyticsService;
use App\Domains\Exports\Actions\RequestPhysioExportAction;
use App\Domains\Exports\DTO\RequestPhysioExportData;
use App\Domains\Exports\Enums\PhysioExportType;
use App\Domains\Exports\Exceptions\PhysioExportAlreadyInProgressException;
use App\Domains\Exports\Models\PhysioExportRequest;
use App\Domains\Patients\Models\Patient;
use App\Domains\Subscriptions\Services\FeatureAccessService;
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

    /**
     * Feature-gate flags for Analysis widgets (no series payloads).
     *
     * @var array<string, bool>
     */
    public array $metricAccess = [];

    /** @var array<string, mixed>|null */
    public ?array $statCards = null;

    /** @var array<string, mixed>|null */
    public ?array $caseCompletionRate = null;

    /** @var array<string, mixed>|null */
    public ?array $inactivePatients = null;

    /** @var array<string, mixed> */
    public array $keyInsight = [];

    /**
     * Single deferred Chart.js + legend bag. Null until {@see loadChartSeries()} runs.
     *
     * @var array<string, mixed>|null
     */
    public ?array $chartPayload = null;

    public bool $chartsLoaded = false;

    public int $chartsRevision = 0;

    private AnalyticsService $analyticsService;

    private FeatureAccessService $featureAccessService;

    public function boot(AnalyticsService $analyticsService, FeatureAccessService $featureAccessService): void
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
     * First paint: summaries + feature flags only. Chart series load via {@see loadChartSeries()}.
     */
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

        $this->metricAccess = $this->resolveMetricAccess($therapistId);

        $this->statCards = ($this->metricAccess['stat_cards'] ?? false)
            ? $this->analyticsService->getStatCards($filter)
            : null;

        $this->caseCompletionRate = ($this->metricAccess['case_completion_rate'] ?? false)
            ? $this->analyticsService->getCaseCompletionRate($filter)
            : null;

        $this->inactivePatients = ($this->metricAccess['inactive_patients_list'] ?? false)
            ? $this->analyticsService->getInactivePatients($filter)
            : null;

        $this->keyInsight = ($this->metricAccess['session_busiest_days'] ?? false)
            && ($this->metricAccess['inactive_patients_list'] ?? false)
            ? $this->analyticsService->getKeyInsight($filter)
            : [];

        $this->chartPayload = null;
        $this->chartsLoaded = false;

        // Feature / unit tests assert the pack on the same request; browsers defer
        // so first paint HTML skips the chart-series fan-out.
        if ($this->shouldLoadChartsSynchronously()) {
            $this->loadChartSeries();
        } else {
            $this->js('queueMicrotask(function () { $wire.loadChartSeries(); })');
        }
    }

    /**
     * Deferred Chart.js pack: one public bag instead of per-chart Livewire props.
     */
    public function loadChartSeries(): void
    {
        $this->authorize('viewAny', Patient::class);

        $therapistId = $this->resolveTherapistId();

        if ($therapistId === 0) {
            $this->chartPayload = $this->emptyChartPayload();
            $this->chartsLoaded = true;
            $this->chartsRevision++;
            $this->dispatchChartsReady();

            return;
        }

        if ($this->metricAccess === []) {
            $this->metricAccess = $this->resolveMetricAccess($therapistId);
        }

        [$from, $to] = $this->resolveDateRange();
        $filter = new AnalyticsFilterData($therapistId, $from, $to);
        $access = $this->metricAccess;

        // Booked vs completed is always available (no plan gate).
        $bookedVsCompleted = $this->analyticsService->getBookedVsCompleted($filter);

        $appointmentStatus = ($access['session_status_breakdown'] ?? false)
            ? $this->analyticsService->getAppointmentStatusBreakdown($filter)
            : null;
        $casesOpenedVsClosed = ($access['case_opened_closed'] ?? false)
            ? $this->analyticsService->getCasesOpenedVsClosed($filter)
            : null;
        $peakHours = ($access['session_peak_hours'] ?? false)
            ? $this->analyticsService->getPeakHours($filter)
            : null;
        $bodyAreas = ($access['case_body_areas'] ?? false)
            ? $this->analyticsService->getBodyAreas($filter)
            : null;
        $caseSeverity = ($access['case_severity'] ?? false)
            ? $this->analyticsService->getCaseSeverity($filter)
            : null;
        $busiestDays = ($access['session_busiest_days'] ?? false)
            ? $this->analyticsService->getBusiestDays($filter)
            : null;

        $this->chartPayload = [
            'period' => $this->period,
            'dateFrom' => $this->dateFrom,
            'dateTo' => $this->dateTo,
            'bookedVsCompleted' => $bookedVsCompleted,
            'appointmentStatus' => $appointmentStatus ?? ['has_data' => false],
            'casesOpenedVsClosed' => $casesOpenedVsClosed ?? ['has_data' => false],
            'peakHours' => $peakHours ?? ['has_data' => false],
            'bodyAreas' => $bodyAreas ?? ['has_data' => false],
            'caseSeverity' => $caseSeverity ?? ['has_data' => false],
            'busiestDays' => $busiestDays ?? ['has_data' => false],
            'locked' => [
                'appointmentStatus' => $appointmentStatus === null,
                'casesOpenedVsClosed' => $casesOpenedVsClosed === null,
                'peakHours' => $peakHours === null,
                'bodyAreas' => $bodyAreas === null,
                'caseSeverity' => $caseSeverity === null,
                'busiestDays' => $busiestDays === null,
            ],
        ];

        $this->chartsLoaded = true;
        $this->chartsRevision++;
        $this->dispatchChartsReady();
    }

    private function shouldLoadChartsSynchronously(): bool
    {
        return app()->runningUnitTests() || app()->runningInConsole();
    }

    /**
     * @return array<string, bool>
     */
    private function resolveMetricAccess(int $therapistId): array
    {
        $keys = [
            'stat_cards',
            'session_status_breakdown',
            'session_peak_hours',
            'session_busiest_days',
            'case_opened_closed',
            'case_body_areas',
            'case_severity',
            'case_completion_rate',
            'inactive_patients_list',
        ];

        $access = [];
        foreach ($keys as $key) {
            $access[$key] = $this->featureAccessService->hasAnalyticsMetric($therapistId, $key);
        }

        return $access;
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

    private function resolveTherapistId(): int
    {
        return (int) (auth()->id() ?? 0);
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyChartPayload(): array
    {
        $empty = ['has_data' => false];

        return [
            'period' => $this->period,
            'dateFrom' => $this->dateFrom,
            'dateTo' => $this->dateTo,
            'bookedVsCompleted' => ['has_data' => false, 'labels' => [], 'booked' => [], 'completed' => [], 'sparse' => true],
            'appointmentStatus' => $empty,
            'casesOpenedVsClosed' => $empty,
            'peakHours' => $empty,
            'bodyAreas' => $empty,
            'caseSeverity' => $empty,
            'busiestDays' => $empty,
            'locked' => [
                'appointmentStatus' => true,
                'casesOpenedVsClosed' => true,
                'peakHours' => true,
                'bodyAreas' => true,
                'caseSeverity' => true,
                'busiestDays' => true,
            ],
        ];
    }

    private function resetAnalyticsData(): void
    {
        $this->metricAccess = [];
        $this->statCards = null;
        $this->caseCompletionRate = null;
        $this->inactivePatients = null;
        $this->keyInsight = ['message' => ''];
        $this->chartPayload = $this->emptyChartPayload();
        $this->chartsLoaded = true;
        $this->chartsRevision++;
    }
}
