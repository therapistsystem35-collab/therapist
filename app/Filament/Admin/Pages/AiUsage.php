<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use App\Core\AgenticAi\DTO\AiUsageFilterData;
use App\Core\AgenticAi\Models\CaseAgentBriefRequest;
use App\Core\AgenticAi\Services\AiUsageAdminService;
use App\Filament\Concerns\ValidatesCustomDateRangeApply;
use App\Http\Controllers\Spa\SpaController;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\WithPagination;
use UnitEnum;

final class AiUsage extends Page
{
    use ValidatesCustomDateRangeApply;
    use WithPagination;

    private const int PER_PAGE = 20;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-cpu-chip';

    protected static string|UnitEnum|null $navigationGroup = 'Business';

    protected static ?string $navigationLabel = 'AI Usage';

    protected static ?string $title = 'AI Usage';

    protected static ?int $navigationSort = 6;

    protected static ?string $slug = 'ai-usage';

    protected string $view = 'filament.admin.pages.ai-usage';

    public string $period = 'monthly';

    public string $dateFrom = '';

    public string $dateTo = '';

    public string $labelFilter = 'all';

    public string $statusFilter = 'all';

    /** @var array<string, int|string|bool> */
    public array $summary = [];

    /**
     * @var array<string, mixed>|null
     */
    public ?array $chartPayload = null;

    public bool $chartsLoaded = false;

    public int $chartsRevision = 0;

    private AiUsageAdminService $aiUsageAdminService;

    public function boot(AiUsageAdminService $aiUsageAdminService): void
    {
        $this->aiUsageAdminService = $aiUsageAdminService;
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->isAdmin() ?? false;
    }

    public function mount(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);
        $this->authorize('viewAny', CaseAgentBriefRequest::class);

        if (
            config('theralink.react_preview')
            && SpaController::previewAllowsUser(request())
            && request()->is('admin-dashboard', 'admin-dashboard/*')
        ) {
            $this->redirect('/next/admin-dashboard/ai-usage', navigate: false);

            return;
        }

        $this->loadDashboard();
    }

    public function getHeading(): string|Htmlable|null
    {
        return null;
    }

    public function getSubheading(): string|Htmlable|null
    {
        return null;
    }

    /**
     * @return array{seconds: int, label: string}
     */
    public function getCacheMetaProperty(): array
    {
        $seconds = $this->aiUsageAdminService->cacheTtlSeconds();
        $minutes = (int) round($seconds / 60);

        return [
            'seconds' => $seconds,
            'label' => $minutes >= 1
                ? 'Metrics cached for '.$minutes.' minute'.($minutes === 1 ? '' : 's')
                : 'Metrics cached for '.$seconds.' seconds',
        ];
    }

    public function applyFilters(): void
    {
        $this->applyCustomDateRangeOrNotify(function (): void {
            $this->resetPage('aiUsagePage');
            $this->loadDashboard();
        });
    }

    public function setPeriod(string $period): void
    {
        $this->period = $period;
        $this->dateFrom = '';
        $this->dateTo = '';
        $this->resetPage('aiUsagePage');
        $this->loadDashboard();
    }

    public function updatedPeriod(): void
    {
        $this->dateFrom = '';
        $this->dateTo = '';
        $this->resetPage('aiUsagePage');
        $this->loadDashboard();
    }

    public function clearDateRange(): void
    {
        $this->dateFrom = '';
        $this->dateTo = '';
        $this->resetPage('aiUsagePage');
        $this->loadDashboard();
    }

    public function updatedLabelFilter(string $value): void
    {
        $this->labelFilter = in_array($value, ['all', 'request_1', 'request_2'], true) ? $value : 'all';
        $this->resetPage('aiUsagePage');
        $this->loadDashboard();
    }

    public function updatedStatusFilter(string $value): void
    {
        $this->statusFilter = in_array($value, ['all', 'success', 'failed'], true) ? $value : 'all';
        $this->resetPage('aiUsagePage');
        $this->loadDashboard();
    }

    public function loadDashboard(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        $filter = $this->resolveFilter();
        $this->summary = $this->aiUsageAdminService->getSummary($filter);
        $this->chartPayload = null;
        $this->chartsLoaded = false;

        if ($this->shouldLoadChartsSynchronously()) {
            $this->loadChartSeries();
        } else {
            $this->js('queueMicrotask(function () { $wire.loadChartSeries(); })');
        }
    }

    public function loadChartSeries(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        $filter = $this->resolveFilter();

        $this->chartPayload = [
            'period' => $this->period,
            'dateFrom' => $this->dateFrom,
            'dateTo' => $this->dateTo,
            'dailyTokens' => $this->aiUsageAdminService->getDailyChart($filter),
            'labelSplit' => $this->aiUsageAdminService->getLabelChart($filter),
        ];

        $this->chartsLoaded = true;
        $this->chartsRevision++;
        $this->dispatch('admin-ai-usage-updated', period: $this->period);
    }

    public function hasActiveFilters(): bool
    {
        return ! blank($this->dateFrom)
            || ! blank($this->dateTo)
            || $this->labelFilter !== 'all'
            || $this->statusFilter !== 'all'
            || $this->period !== 'monthly';
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        $filter = $this->resolveFilter();
        $requests = $this->aiUsageAdminService->paginate(
            $filter,
            $this->getPage('aiUsagePage'),
            self::PER_PAGE,
        );

        if ($requests->isEmpty() && $requests->total() > 0 && $this->getPage('aiUsagePage') > 1) {
            $this->resetPage('aiUsagePage');
            $requests = $this->aiUsageAdminService->paginate(
                $filter,
                $this->getPage('aiUsagePage'),
                self::PER_PAGE,
            );
        }

        return [
            'requests' => $requests,
            'hasAnyRequests' => $this->aiUsageAdminService->hasAnyRequests(),
        ];
    }

    private function shouldLoadChartsSynchronously(): bool
    {
        return app()->runningUnitTests() || app()->runningInConsole();
    }

    private function resolveFilter(): AiUsageFilterData
    {
        return $this->aiUsageAdminService->buildFilter(
            $this->period,
            $this->dateFrom,
            $this->dateTo,
            $this->labelFilter,
            $this->statusFilter,
        );
    }
}
