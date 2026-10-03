<?php

declare(strict_types=1);

namespace App\Filament\Physio\Pages;

use App\Core\Export\ResolvesPeriodDateRange;
use App\Core\Support\PhysioUiPrefs;
use App\Core\Support\RequestMemo;
use App\Domains\Analytics\Physio\DTO\AnalyticsFilterData;
use App\Domains\Analytics\Physio\Services\AnalyticsService;
use App\Domains\Analytics\Physio\Support\AnalyticsUpgradeHints;
use App\Domains\Analytics\Physio\Support\PhysioAnalyticsMetricGate;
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

    public bool $analyticsReady = false;

    public bool $chartsLoaded = false;

    public int $chartsRevision = 0;

    /**
     * Slim chart chrome only (has_data / locked). Series stay off the Livewire snapshot.
     *
     * @var array{has_data: array<string, bool>, locked: array<string, bool>}
     */
    public array $chartUi = [
        'has_data' => [],
        'locked' => [],
    ];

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

        $this->metricAccess = $this->resolveMetricAccess($therapistId);
        $this->analyticsReady = true;
        $this->chartsLoaded = false;
        $this->chartUi = ['has_data' => [], 'locked' => []];
        $this->forgetRequestBags();

        // Warm the request memo so the first render does not rebuild twice.
        $this->dashboardBag();

        // Feature / unit tests assert the pack on the same request; browsers defer
        // so first paint HTML skips the chart-series fan-out.
        if ($this->shouldLoadChartsSynchronously()) {
            $this->loadChartSeries();
        } else {
            $this->js('queueMicrotask(function () { $wire.loadChartSeries(); })');
        }
    }

    /**
     * Deferred Chart.js pack. Series are request-memo + one-shot JSON — not public Livewire state.
     */
    public function loadChartSeries(): void
    {
        $this->authorize('viewAny', Patient::class);

        $therapistId = $this->resolveTherapistId();

        if ($therapistId === 0) {
            $payload = $this->emptyChartPayload();
            $this->storeChartPayload($payload);
            $this->chartsLoaded = true;
            $this->chartsRevision++;
            $this->markEmbedChartSeries();
            $this->pushChartPayloadToClient($payload);
            $this->dispatchChartsReady();

            return;
        }

        if ($this->metricAccess === []) {
            $this->metricAccess = $this->resolveMetricAccess($therapistId);
        }

        $payload = $this->buildChartPayload();
        $this->storeChartPayload($payload);
        $this->chartsLoaded = true;
        $this->chartsRevision++;
        $this->markEmbedChartSeries();
        $this->pushChartPayloadToClient($payload);
        $this->dispatchChartsReady();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function resolvedStatCards(): ?array
    {
        return $this->dashboardBag()['statCards'] ?? null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function resolvedCaseCompletionRate(): ?array
    {
        return $this->dashboardBag()['caseCompletionRate'] ?? null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function resolvedClinicalPainChange(): ?array
    {
        return $this->dashboardBag()['clinicalPainChange'] ?? null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function resolvedUnbookedPatients(): ?array
    {
        return $this->dashboardBag()['unbookedPatients'] ?? null;
    }

    /**
     * @return array{count: int, trend: string, trend_up: bool}|null
     */
    public function resolvedRemindersSent(): ?array
    {
        return $this->dashboardBag()['remindersSent'] ?? null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function resolvedExerciseUsage(): ?array
    {
        return $this->dashboardBag()['exerciseUsage'] ?? null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function resolvedBodyAreas(): ?array
    {
        return $this->dashboardBag()['bodyAreas'] ?? null;
    }

    /**
     * @return array<string, mixed>
     */
    public function resolvedKeyInsight(): array
    {
        return $this->dashboardBag()['keyInsight'] ?? [];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function resolvedChartPayload(): ?array
    {
        if (! $this->chartsLoaded) {
            return null;
        }

        return $this->chartPayloadBag();
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $dashboard = $this->analyticsReady ? $this->dashboardBag() : [];
        $chartPayload = $this->chartsLoaded ? $this->chartPayloadBag() : null;

        return array_merge(parent::getViewData(), [
            'statCards' => $dashboard['statCards'] ?? null,
            'caseCompletionRate' => $dashboard['caseCompletionRate'] ?? null,
            'clinicalPainChange' => $dashboard['clinicalPainChange'] ?? null,
            'unbookedPatients' => $dashboard['unbookedPatients'] ?? null,
            'remindersSent' => $dashboard['remindersSent'] ?? null,
            'exerciseUsage' => $dashboard['exerciseUsage'] ?? null,
            'bodyAreas' => $dashboard['bodyAreas'] ?? null,
            'keyInsight' => $dashboard['keyInsight'] ?? [],
            'chartPayload' => $chartPayload,
            'embeddedChartPayload' => $this->shouldEmbedChartSeries() ? ($chartPayload ?? []) : null,
        ]);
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
     * @param  array<string, mixed>  $payload
     */
    private function pushChartPayloadToClient(array $payload): void
    {
        if ($this->shouldLoadChartsSynchronously()) {
            return;
        }

        $json = json_encode(
            $payload,
            JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT,
        );

        $this->js(<<<JS
            (function (payload) {
                var el = document.getElementById('analytics-chart-payload');
                if (el) {
                    el.textContent = JSON.stringify(payload);
                }
                window.__theralinkAnalyticsChartPayload = payload;
            })({$json})
        JS);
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

    private function requestBagKey(string $suffix): string
    {
        return 'physio.analysis.'.$suffix.'.'.$this->resolveTherapistId()
            .'.'.$this->period.'.'.$this->dateFrom.'.'.$this->dateTo;
    }

    private function forgetRequestBags(): void
    {
        RequestMemo::forget($this->requestBagKey('dashboard'));
        RequestMemo::forget($this->requestBagKey('charts'));
        RequestMemo::forget($this->requestBagKey('embed-charts'));
    }

    private function markEmbedChartSeries(): void
    {
        request()->attributes->set($this->requestBagKey('embed-charts'), true);
    }

    private function shouldEmbedChartSeries(): bool
    {
        return (bool) request()->attributes->get($this->requestBagKey('embed-charts'), false);
    }

    /**
     * @return array<string, mixed>
     */
    private function dashboardBag(): array
    {
        return RequestMemo::remember(
            $this->requestBagKey('dashboard'),
            fn (): array => $this->buildDashboardBag(),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function chartPayloadBag(): array
    {
        return RequestMemo::remember(
            $this->requestBagKey('charts'),
            fn (): array => $this->buildChartPayload(),
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function storeChartPayload(array $payload): void
    {
        RequestMemo::forget($this->requestBagKey('charts'));
        request()->attributes->set($this->requestBagKey('charts'), $payload);
        $this->chartUi = [
            'has_data' => [
                'appointmentsByStatus' => (bool) ($payload['appointmentsByStatus']['has_data'] ?? false),
                'casesOpenedVsClosed' => (bool) ($payload['casesOpenedVsClosed']['has_data'] ?? false),
                'peakHours' => (bool) ($payload['peakHours']['has_data'] ?? false),
                'busiestDays' => (bool) ($payload['busiestDays']['has_data'] ?? false),
                'remindersSent' => (bool) ($payload['remindersSent']['has_data'] ?? false),
                'noShowBySlot' => (bool) ($payload['noShowBySlot']['has_data'] ?? false),
                'bookingLeadTime' => (bool) ($payload['bookingLeadTime']['has_data'] ?? false),
            ],
            'locked' => $payload['locked'] ?? [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildDashboardBag(): array
    {
        $therapistId = $this->resolveTherapistId();

        if ($therapistId === 0) {
            return [
                'statCards' => null,
                'caseCompletionRate' => null,
                'clinicalPainChange' => null,
                'unbookedPatients' => null,
                'remindersSent' => null,
                'exerciseUsage' => null,
                'bodyAreas' => null,
                'keyInsight' => ['message' => ''],
            ];
        }

        if ($this->metricAccess === []) {
            $this->metricAccess = $this->resolveMetricAccess($therapistId);
        }

        [$from, $to] = $this->resolveDateRange();
        $filter = new AnalyticsFilterData($therapistId, $from, $to);
        $access = $this->metricAccess;

        return [
            'statCards' => ($access['stat_cards'] ?? false)
                ? $this->analyticsService->getStatCards($filter)
                : null,
            'caseCompletionRate' => ($access['case_completion_rate'] ?? false)
                ? $this->analyticsService->getCaseCompletionRate($filter)
                : null,
            'clinicalPainChange' => ($access[PhysioAnalyticsMetricGate::CLINICAL_PAIN_CHANGE] ?? false)
                ? $this->analyticsService->getClinicalPainChange($filter)
                : null,
            'unbookedPatients' => ($access[PhysioAnalyticsMetricGate::UNBOOKED_PATIENTS_LIST] ?? false)
                ? $this->analyticsService->getUnbookedPatients($filter)
                : null,
            'remindersSent' => ($access[PhysioAnalyticsMetricGate::REMINDERS_SENT] ?? false)
                ? $this->analyticsService->getRemindersSentStat($filter)
                : null,
            'exerciseUsage' => ($access[PhysioAnalyticsMetricGate::EXERCISE_USAGE] ?? false)
                ? $this->analyticsService->getExerciseUsage($filter)
                : null,
            'bodyAreas' => ($access[PhysioAnalyticsMetricGate::CASE_BODY_AREAS] ?? false)
                ? $this->analyticsService->getBodyAreas($filter)
                : null,
            'keyInsight' => $this->metricGate->allowsKeyInsight($therapistId, $access)
                ? $this->analyticsService->getKeyInsight($filter)
                : [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildChartPayload(): array
    {
        $therapistId = $this->resolveTherapistId();

        if ($therapistId === 0) {
            return $this->emptyChartPayload();
        }

        if ($this->metricAccess === []) {
            $this->metricAccess = $this->resolveMetricAccess($therapistId);
        }

        [$from, $to] = $this->resolveDateRange();
        $filter = new AnalyticsFilterData($therapistId, $from, $to);
        $access = $this->metricAccess;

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

        return [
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
        $this->analyticsReady = false;
        $this->forgetRequestBags();
        $payload = $this->emptyChartPayload();
        $this->storeChartPayload($payload);
        $this->chartsLoaded = true;
        $this->chartsRevision++;
        $this->markEmbedChartSeries();
    }
}
