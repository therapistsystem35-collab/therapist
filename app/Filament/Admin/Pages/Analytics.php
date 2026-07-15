<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use App\Domains\AdminAnalytics\Actions\ExportAdminAnalyticsAction;
use App\Domains\AdminAnalytics\DTO\AdminAnalyticsExportData;
use App\Domains\AdminAnalytics\DTO\AdminAnalyticsFilterData;
use App\Domains\AdminAnalytics\Interface\Services\IAdminAnalyticsService;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

class Analytics extends Page
{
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
    public array $therapistGrowth = [];

    /** @var array<string, mixed> */
    public array $patientGrowth = [];

    /** @var array<string, mixed> */
    public array $subscriptionBreakdown = [];

    /** @var array<string, mixed> */
    public array $revenueAvailability = [];

    /** @var list<array<string, mixed>> */
    public array $therapistLimits = [];

    /** @var array<string, mixed> */
    public array $storageOverview = [];

    protected IAdminAnalyticsService $adminAnalyticsService;

    public function boot(IAdminAnalyticsService $adminAnalyticsService): void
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

    public function exportCsv(): StreamedResponse
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        $filter = $this->resolveFilter();

        return app(ExportAdminAnalyticsAction::class)->execute(
            new AdminAnalyticsExportData(
                adminUserId: (int) auth()->id(),
                filter: $filter,
                period: $this->period,
                dateFrom: $this->dateFrom,
                dateTo: $this->dateTo,
            ),
        );
    }

    /**
     * @return array{seconds: int, label: string}
     */
    public function getCacheMetaProperty(): array
    {
        $seconds = app(IAdminAnalyticsService::class)->cacheTtlSeconds();
        $minutes = (int) round($seconds / 60);

        return [
            'seconds' => $seconds,
            'label' => $minutes >= 1
                ? "Metrics cached for {$minutes} minute".($minutes === 1 ? '' : 's')
                : "Metrics cached for {$seconds} seconds",
        ];
    }

    public function loadAnalytics(): void
    {
        $filter = $this->resolveFilter();

        $this->summary = $this->adminAnalyticsService->getSummary($filter)->toArray();
        $this->therapistGrowth = $this->adminAnalyticsService->getTherapistGrowth($filter)->toChartArray();
        $this->patientGrowth = $this->adminAnalyticsService->getPatientGrowth($filter)->toChartArray();
        $this->subscriptionBreakdown = $this->adminAnalyticsService->getSubscriptionBreakdown()->toChartArray();
        $this->revenueAvailability = $this->adminAnalyticsService->getRevenueAvailability()->toArray();
        $this->therapistLimits = array_map(
            static fn ($row): array => $row->toArray(),
            $this->adminAnalyticsService->getTherapistLimits(),
        );
        $this->storageOverview = $this->adminAnalyticsService->getStorageOverview();

        $this->dispatchChartsReady();
    }

    /**
     * @return array<string, mixed>
     */
    public function getChartPayloadProperty(): array
    {
        return [
            'therapistGrowth' => $this->therapistGrowth,
            'patientGrowth' => $this->patientGrowth,
            'subscriptionBreakdown' => $this->subscriptionBreakdown,
        ];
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
