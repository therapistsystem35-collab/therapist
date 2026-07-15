<?php

declare(strict_types=1);

namespace App\Filament\Physio\Pages;

use App\Domains\Analytics\DTO\AnalyticsFilterData;
use App\Domains\Analytics\Interface\Services\IAnalyticsService;
use App\Domains\Exports\Enums\ExportKind;
use App\Domains\Patients\Models\Patient;
use App\Filament\Concerns\RequestsQueuedExport;
use BackedEnum;
use Carbon\Carbon;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;

class Analysis extends Page
{
    use RequestsQueuedExport;
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-chart-bar-square';

    protected static ?string $navigationLabel = 'Analytics';

    protected static ?int $navigationSort = 8;

    protected static ?string $slug = 'analysis';

    protected string $view = 'filament.physio.pages.analysis';

    public string $period = 'monthly';

    public string $dateFrom = '';

    public string $dateTo = '';

    /** @var array<string, mixed> */
    public array $statCards = [];

    /** @var array<string, mixed> */
    public array $bookedVsCompleted = [];

    /** @var array<string, mixed> */
    public array $appointmentStatus = [];

    /** @var array<string, mixed> */
    public array $casesOpenedVsClosed = [];

    /** @var array<string, mixed> */
    public array $peakHours = [];

    /** @var array<string, mixed> */
    public array $bodyAreas = [];

    /** @var array<string, mixed> */
    public array $caseSeverity = [];

    /** @var array<string, mixed> */
    public array $caseCompletionRate = [];

    /** @var array<string, mixed> */
    public array $busiestDays = [];

    /** @var array<string, mixed> */
    public array $inactivePatients = [];

    /** @var array<string, mixed> */
    public array $keyInsight = [];

    private IAnalyticsService $analyticsService;

    public function boot(IAnalyticsService $analyticsService): void
    {
        $this->analyticsService = $analyticsService;
    }

    public function mount(): void
    {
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
        $this->loadAnalytics();
    }

    public function setPeriod(string $period): void
    {
        $this->period = $period;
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

    public function exportPdf(): void
    {
        $this->authorize('viewAny', Patient::class);

        [$from, $to] = $this->resolveDateRange();

        $this->queueExport(ExportKind::PhysioAnalyticsPdf, [
            'therapistId' => $this->resolveTherapistId(),
            'therapistName' => auth()->user()?->fullName() ?? '',
            'period' => $this->period,
            'dateFrom' => $this->dateFrom,
            'dateTo' => $this->dateTo,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
        ]);
    }

    public function exportExcel(): void
    {
        $this->authorize('viewAny', Patient::class);

        [$from, $to] = $this->resolveDateRange();

        $this->queueExport(ExportKind::PhysioAnalyticsXlsx, [
            'therapistId' => $this->resolveTherapistId(),
            'period' => $this->period,
            'dateFrom' => $this->dateFrom,
            'dateTo' => $this->dateTo,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
        ]);
    }

    public function exportInactivePatients(): void
    {
        $this->authorize('viewAny', Patient::class);

        $this->queueExport(ExportKind::PhysioInactivePatientsXlsx, [
            'therapistId' => $this->resolveTherapistId(),
        ]);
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

        $this->statCards = $this->analyticsService->getStatCards($filter);
        $this->bookedVsCompleted = $this->analyticsService->getBookedVsCompleted($filter);
        $this->appointmentStatus = $this->analyticsService->getAppointmentStatusBreakdown($filter);
        $this->casesOpenedVsClosed = $this->analyticsService->getCasesOpenedVsClosed($filter);
        $this->peakHours = $this->analyticsService->getPeakHours($filter);
        $this->bodyAreas = $this->analyticsService->getBodyAreas($filter);
        $this->caseSeverity = $this->analyticsService->getCaseSeverity($filter);
        $this->caseCompletionRate = $this->analyticsService->getCaseCompletionRate($filter);
        $this->busiestDays = $this->analyticsService->getBusiestDays($filter);
        $this->inactivePatients = $this->analyticsService->getInactivePatients($filter);
        $this->keyInsight = $this->analyticsService->getKeyInsight($filter);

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
        $this->statCards = [];
        $this->bookedVsCompleted = ['has_data' => false, 'labels' => [], 'booked' => [], 'completed' => [], 'sparse' => true];
        $this->appointmentStatus = ['donut_data' => [], 'legend' => []];
        $this->casesOpenedVsClosed = ['has_data' => false, 'labels' => [], 'opened' => [], 'closed' => [], 'sparse' => true];
        $this->peakHours = ['labels' => [], 'counts' => [], 'peak_index' => -1, 'peak_value' => 0];
        $this->bodyAreas = ['has_data' => false, 'labels' => [], 'counts' => []];
        $this->caseSeverity = ['has_data' => false, 'donut_data' => [], 'legend' => []];
        $this->caseCompletionRate = [
            'closed_this_period' => 0,
            'total_active' => 0,
            'caseload_in_period' => 0,
            'rate' => 0.0,
            'rate_display' => '0.0% completion rate',
            'period_range' => '',
            'trend' => 0,
            'trend_label' => '0',
            'trend_positive' => false,
            'trend_negative' => false,
            'trend_neutral' => true,
        ];
        $this->busiestDays = ['labels' => [], 'counts' => [], 'peak_index' => -1, 'peak_value' => 0];
        $this->inactivePatients = ['patients' => [], 'flagged_count' => 0];
        $this->keyInsight = ['message' => ''];
    }
}
