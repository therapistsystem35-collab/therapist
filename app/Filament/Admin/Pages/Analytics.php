<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use App\Core\Support\RequestMemo;
use App\Domains\Analytics\Admin\DTO\AdminAnalyticsFilterData;
use App\Domains\Analytics\Admin\Services\AdminAnalyticsService;
use App\Filament\Concerns\ValidatesCustomDateRangeApply;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use UnitEnum;

class Analytics extends Page
{
    use ValidatesCustomDateRangeApply;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-chart-bar-square';

    protected static string|UnitEnum|null $navigationGroup = 'Business';

    protected static ?string $navigationLabel = 'Analytics';

    protected static ?string $title = 'Analytics';

    protected static ?int $navigationSort = 5;

    protected static ?string $slug = 'analytics';

    protected string $view = 'filament.admin.pages.analytics';

    public string $period = 'monthly';

    public string $dateFrom = '';

    public string $dateTo = '';

    public bool $analyticsReady = false;

    public bool $chartsLoaded = false;

    public int $chartsRevision = 0;

    /**
     * Slim chart chrome only (has_data). Series stay off the Livewire snapshot.
     *
     * @var array{has_data: array<string, bool>}
     */
    public array $chartUi = [
        'has_data' => [],
    ];

    protected AdminAnalyticsService $adminAnalyticsService;

    public function boot(AdminAnalyticsService $adminAnalyticsService): void
    {
        $this->adminAnalyticsService = $adminAnalyticsService;
    }

    public function mount(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        $this->loadAnalytics();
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
     * @return array{seconds: int, label: string}
     */
    public function getCacheMetaProperty(): array
    {
        $seconds = app(AdminAnalyticsService::class)->cacheTtlSeconds();
        $minutes = (int) round($seconds / 60);

        return [
            'seconds' => $seconds,
            'label' => $minutes >= 1
                ? "Metrics cached for {$minutes} minute".($minutes === 1 ? '' : 's')
                : "Metrics cached for {$seconds} seconds",
        ];
    }

    /**
     * First paint: summary cards + tables only. Chart series load via {@see loadChartSeries()}.
     */
    public function loadAnalytics(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        $this->analyticsReady = true;
        $this->chartsLoaded = false;
        $this->chartUi = ['has_data' => []];
        $this->forgetRequestBags();
        $this->dashboardBag();

        // Feature / unit tests assert charts on the same request; browsers defer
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
        abort_unless(auth()->user()?->isAdmin(), 403);

        $payload = $this->buildChartPayload();
        $this->storeChartPayload($payload);
        $this->chartsLoaded = true;
        $this->chartsRevision++;
        $this->markEmbedChartSeries();
        $this->pushChartPayloadToClient($payload);
        $this->dispatchChartsReady();
    }

    /**
     * @return array<string, mixed>
     */
    public function resolvedSummary(): array
    {
        return $this->dashboardBag()['summary'] ?? [];
    }

    /**
     * @return array<string, mixed>
     */
    public function resolvedRevenueAvailability(): array
    {
        return $this->dashboardBag()['revenueAvailability'] ?? [];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function resolvedTherapistLimits(): array
    {
        return $this->dashboardBag()['therapistLimits'] ?? [];
    }

    /**
     * @return array<string, mixed>
     */
    public function resolvedStorageOverview(): array
    {
        return $this->dashboardBag()['storageOverview'] ?? [];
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
        abort_unless(auth()->user()?->isAdmin(), 403);

        $dashboard = $this->analyticsReady ? $this->dashboardBag() : [];
        $chartPayload = $this->chartsLoaded ? $this->chartPayloadBag() : null;

        return array_merge(parent::getViewData(), [
            'summary' => $dashboard['summary'] ?? [],
            'revenueAvailability' => $dashboard['revenueAvailability'] ?? [],
            'therapistLimits' => $dashboard['therapistLimits'] ?? [],
            'storageOverview' => $dashboard['storageOverview'] ?? [],
            'chartPayload' => $chartPayload,
            'embeddedChartPayload' => $this->shouldEmbedChartSeries() ? ($chartPayload ?? []) : null,
        ]);
    }

    private function shouldLoadChartsSynchronously(): bool
    {
        return app()->runningUnitTests() || app()->runningInConsole();
    }

    private function resolveFilter(): AdminAnalyticsFilterData
    {
        return $this->adminAnalyticsService->buildFilter(
            $this->period,
            $this->dateFrom,
            $this->dateTo,
        );
    }

    private function dispatchChartsReady(): void
    {
        $this->dispatch('admin-analytics-updated', period: $this->period);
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
                var el = document.getElementById('admin-analytics-chart-payload');
                if (el) {
                    el.textContent = JSON.stringify(payload);
                }
                window.__adminAnalyticsChartPayload = payload;
            })({$json})
        JS);
    }

    private function requestBagKey(string $suffix): string
    {
        return 'admin.analytics.'.$suffix.'.'.$this->period.'.'.$this->dateFrom.'.'.$this->dateTo;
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
                'therapistGrowth' => (bool) ($payload['therapistGrowth']['has_data'] ?? false),
                'patientGrowth' => (bool) ($payload['patientGrowth']['has_data'] ?? false),
                'subscriptionBreakdown' => (bool) ($payload['subscriptionBreakdown']['has_data'] ?? false),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildDashboardBag(): array
    {
        $filter = $this->resolveFilter();

        return [
            'summary' => $this->adminAnalyticsService->getSummary($filter)->toArray(),
            'revenueAvailability' => $this->adminAnalyticsService->getRevenueAvailability()->toArray(),
            'therapistLimits' => array_map(
                static fn ($row): array => $row->toArray(),
                $this->adminAnalyticsService->getTherapistLimits(),
            ),
            'storageOverview' => $this->adminAnalyticsService->getStorageOverview(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildChartPayload(): array
    {
        $filter = $this->resolveFilter();

        return [
            'period' => $this->period,
            'dateFrom' => $this->dateFrom,
            'dateTo' => $this->dateTo,
            'therapistGrowth' => $this->adminAnalyticsService->getTherapistGrowth($filter)->toChartArray(),
            'patientGrowth' => $this->adminAnalyticsService->getPatientGrowth($filter)->toChartArray(),
            'subscriptionBreakdown' => $this->adminAnalyticsService->getSubscriptionBreakdown()->toChartArray(),
        ];
    }
}
