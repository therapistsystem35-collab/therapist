<?php

declare(strict_types=1);

namespace App\Filament\Physio\Pages;

use App\Core\Export\ResolvesPeriodDateRange;
use App\Core\Support\PhysioUiPrefs;
use App\Domains\Analytics\Physio\DTO\AnalyticsFilterData;
use App\Domains\Analytics\Physio\Services\AnalyticsService;
use App\Domains\Analytics\Physio\Support\AnalyticsUpgradeHints;
use App\Domains\Analytics\Physio\Support\PhysioAnalyticsMetricGate;
use App\Domains\Appointments\Repositories\AppointmentRepository;
use App\Domains\Appointments\Support\AppointmentBookingComposer;
use App\Domains\Patients\Models\Patient;
use App\Domains\Subscriptions\Services\FeatureAccessService;
use App\Domains\Therapists\Services\TherapistLocationService;
use App\Filament\Concerns\ValidatesCustomDateRangeApply;
use App\Filament\Physio\Concerns\RequiresActiveTherapistSubscription;
use BackedEnum;
use Carbon\Carbon;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Attributes\On;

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

    /**
     * Clinical insights slot: pain relief within a session vs change across a
     * case. Null when the plan does not grant it.
     *
     * @var array<string, mixed>|null
     */
    public ?array $clinicalPainChange = null;

    /**
     * Mid-treatment patients with nothing booked; null when not granted.
     *
     * @var array<string, mixed>|null
     */
    public ?array $unbookedPatients = null;

    /**
     * "Reminders sent" stat card; null when the plan does not grant it.
     *
     * @var array{count: int, trend: string, trend_up: bool}|null
     */
    public ?array $remindersSent = null;

    /** @var array<string, mixed> */
    public array $keyInsight = [];

    /**
     * Single deferred Chart.js + legend bag. Null until {@see loadChartSeries()} runs.
     *
     * @var array<string, mixed>|null
     */
    public ?array $chartPayload = null;

    /**
     * Reference panels below the actionable ones; null when not granted.
     *
     * @var array<string, mixed>|null
     */
    public ?array $exerciseUsage = null;

    /** @var array<string, mixed>|null */
    public ?array $bodyAreas = null;

    /**
     * One-time note telling the therapist that completed sessions now need
     * confirming. Retired per therapist — once dismissed, or once they have
     * confirmed a completion themselves, it never comes back.
     */
    public bool $showConfirmationNote = false;

    public bool $chartsLoaded = false;

    public int $chartsRevision = 0;

    private AnalyticsService $analyticsService;

    private FeatureAccessService $featureAccessService;

    private PhysioAnalyticsMetricGate $metricGate;

    public function boot(
        AnalyticsService $analyticsService,
        FeatureAccessService $featureAccessService,
        PhysioAnalyticsMetricGate $metricGate,
    ): void {
        $this->analyticsService = $analyticsService;
        $this->featureAccessService = $featureAccessService;
        $this->metricGate = $metricGate;
    }

    public function analyticsExportsEnabled(): bool
    {
        return $this->featureAccessService->analyticsExportsEnabled($this->resolveTherapistId());
    }

    /**
     * The plan to name on a locked panel, read from the live catalogue; null
     * when no purchasable plan grants it.
     */
    public function upgradePlanFor(string $metricKey): ?string
    {
        return app(AnalyticsUpgradeHints::class)->planGrantingMetric($metricKey);
    }

    public function exportsUpgradePlan(): ?string
    {
        return app(AnalyticsUpgradeHints::class)->planGrantingAnalyticsExports();
    }

    public function mount(): void
    {
        $this->period = PhysioUiPrefs::defaultPeriod('monthly');

        $this->showConfirmationNote = $this->resolveShowConfirmationNote();

        $this->loadAnalytics();
    }

    public function dismissConfirmationNote(): void
    {
        $this->showConfirmationNote = false;

        auth()->user()?->therapistProfile?->forceFill([
            'analytics_confirmation_note_dismissed_at' => now(),
        ])->save();
    }

    private function resolveShowConfirmationNote(): bool
    {
        $therapistId = $this->resolveTherapistId();

        if ($therapistId === 0) {
            return false;
        }

        if (auth()->user()?->therapistProfile?->analytics_confirmation_note_dismissed_at !== null) {
            return false;
        }

        return ! app(AppointmentRepository::class)->hasTherapistConfirmedCompletion($therapistId);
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

    /**
     * A booking made from a patient row changes the "nothing booked" list.
     */
    #[On('appointment-saved')]
    public function refreshAfterBooking(): void
    {
        $this->loadAnalytics();
    }

    /**
     * Pre-selects the booking modal's default clinic location.
     */
    public function defaultBookingLocationId(): string
    {
        $user = auth()->user();

        return $user === null
            ? ''
            : AppointmentBookingComposer::defaultLocationId(
                app(TherapistLocationService::class)
                    ->locationsForTherapistUser($user)
                    ->sortByDesc('is_default')
                    ->values(),
            );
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

        $this->clinicalPainChange = ($this->metricAccess[PhysioAnalyticsMetricGate::CLINICAL_PAIN_CHANGE] ?? false)
            ? $this->analyticsService->getClinicalPainChange($filter)
            : null;

        $this->unbookedPatients = ($this->metricAccess[PhysioAnalyticsMetricGate::UNBOOKED_PATIENTS_LIST] ?? false)
            ? $this->analyticsService->getUnbookedPatients($filter)
            : null;

        $this->remindersSent = ($this->metricAccess[PhysioAnalyticsMetricGate::REMINDERS_SENT] ?? false)
            ? $this->analyticsService->getRemindersSentStat($filter)
            : null;

        $this->exerciseUsage = ($this->metricAccess[PhysioAnalyticsMetricGate::EXERCISE_USAGE] ?? false)
            ? $this->analyticsService->getExerciseUsage($filter)
            : null;

        $this->bodyAreas = ($this->metricAccess[PhysioAnalyticsMetricGate::CASE_BODY_AREAS] ?? false)
            ? $this->analyticsService->getBodyAreas($filter)
            : null;

        $this->keyInsight = $this->metricGate->allowsKeyInsight($therapistId, $this->metricAccess)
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

        // Appointments by status is always available (no plan gate).
        $appointmentsByStatus = $this->analyticsService->getAppointmentsByStatus($filter);

        $casesOpenedVsClosed = ($access['case_opened_closed'] ?? false)
            ? $this->analyticsService->getCasesOpenedVsClosed($filter)
            : null;
        $peakHours = ($access['session_peak_hours'] ?? false)
            ? $this->analyticsService->getPeakHours($filter)
            : null;
        $busiestDays = ($access['session_busiest_days'] ?? false)
            ? $this->analyticsService->getBusiestDays($filter)
            : null;
        $remindersSent = ($access[PhysioAnalyticsMetricGate::REMINDERS_SENT] ?? false)
            ? $this->analyticsService->getRemindersSentSeries($filter)
            : null;
        $noShowBySlot = ($access[PhysioAnalyticsMetricGate::NO_SHOW_BY_SLOT] ?? false)
            ? $this->analyticsService->getNoShowBySlot($filter)
            : null;
        $bookingLeadTime = ($access[PhysioAnalyticsMetricGate::BOOKING_LEAD_TIME] ?? false)
            ? $this->analyticsService->getBookingLeadTime($filter)
            : null;

        $this->chartPayload = [
            'period' => $this->period,
            'dateFrom' => $this->dateFrom,
            'dateTo' => $this->dateTo,
            'appointmentsByStatus' => $appointmentsByStatus,
            'casesOpenedVsClosed' => $casesOpenedVsClosed ?? ['has_data' => false],
            'peakHours' => $peakHours ?? ['has_data' => false],
            'busiestDays' => $busiestDays ?? ['has_data' => false],
            'remindersSent' => $remindersSent ?? ['has_data' => false],
            'noShowBySlot' => $noShowBySlot ?? ['has_data' => false],
            'bookingLeadTime' => $bookingLeadTime ?? ['has_data' => false],
            'locked' => [
                'casesOpenedVsClosed' => $casesOpenedVsClosed === null,
                'peakHours' => $peakHours === null,
                'busiestDays' => $busiestDays === null,
                'remindersSent' => $remindersSent === null,
                'noShowBySlot' => $noShowBySlot === null,
                'bookingLeadTime' => $bookingLeadTime === null,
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
        return $this->metricGate->access($therapistId);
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
        return ResolvesPeriodDateRange::resolve($this->period, $this->dateFrom, $this->dateTo);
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
            'appointmentsByStatus' => $empty,
            'casesOpenedVsClosed' => $empty,
            'peakHours' => $empty,
            'busiestDays' => $empty,
            'remindersSent' => $empty,
            'noShowBySlot' => $empty,
            'bookingLeadTime' => $empty,
            'locked' => [
                'casesOpenedVsClosed' => true,
                'peakHours' => true,
                'busiestDays' => true,
                'remindersSent' => true,
                'noShowBySlot' => true,
                'bookingLeadTime' => true,
            ],
        ];
    }

    private function resetAnalyticsData(): void
    {
        $this->metricAccess = [];
        $this->statCards = null;
        $this->caseCompletionRate = null;
        $this->clinicalPainChange = null;
        $this->remindersSent = null;
        $this->unbookedPatients = null;
        $this->exerciseUsage = null;
        $this->bodyAreas = null;
        $this->keyInsight = ['message' => ''];
        $this->chartPayload = $this->emptyChartPayload();
        $this->chartsLoaded = true;
        $this->chartsRevision++;
    }
}
