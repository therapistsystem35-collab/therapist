<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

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

    /** @var array<string, mixed> */
    public array $summary = [];

    /** @var array<string, mixed> */
    public array $revenueAvailability = [];

    /** @var list<array<string, mixed>> */
    public array $therapistLimits = [];

    /** @var array<string, mixed> */
    public array $storageOverview = [];

    /**
     * Single deferred Chart.js bag. Null until {@see loadChartSeries()} runs.
     *
     * @var array<string, mixed>|null
     */
    public ?array $chartPayload = null;

    public bool $chartsLoaded = false;

    public int $chartsRevision = 0;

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

        $filter = $this->resolveFilter();

        $this->summary = $this->adminAnalyticsService->getSummary($filter)->toArray();
        $this->revenueAvailability = $this->adminAnalyticsService->getRevenueAvailability()->toArray();
        $this->therapistLimits = array_map(
            static fn ($row): array => $row->toArray(),
            $this->adminAnalyticsService->getTherapistLimits(),
        );
        $this->storageOverview = $this->adminAnalyticsService->getStorageOverview();

        $this->chartPayload = null;
        $this->chartsLoaded = false;

        // Feature / unit tests assert charts on the same request; browsers defer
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
        abort_unless(auth()->user()?->isAdmin(), 403);

        $filter = $this->resolveFilter();

        $this->chartPayload = [
            'period' => $this->period,
            'dateFrom' => $this->dateFrom,
            'dateTo' => $this->dateTo,
            'therapistGrowth' => $this->adminAnalyticsService->getTherapistGrowth($filter)->toChartArray(),
            'patientGrowth' => $this->adminAnalyticsService->getPatientGrowth($filter)->toChartArray(),
            'subscriptionBreakdown' => $this->adminAnalyticsService->getSubscriptionBreakdown()->toChartArray(),
        ];

        $this->chartsLoaded = true;
        $this->chartsRevision++;
        $this->dispatchChartsReady();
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
}
