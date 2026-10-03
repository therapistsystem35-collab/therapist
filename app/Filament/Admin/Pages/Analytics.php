<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use App\Core\Support\RequestMemo;
use App\Domains\Analytics\Admin\DTO\AdminAnalyticsFilterData;
use App\Domains\Analytics\Admin\Services\AdminAnalyticsService;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Validation\ValidationException;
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

    public string $period = '30_days';

    public string $dateFrom = '';

    public string $dateTo = '';

    public bool $compare = true;

    public string $planId = '';

    public string $therapistId = '';

    public bool $overviewReady = false;

    /** @var list<array{id:int,name:string}> */
    public array $planOptions = [];

    /** @var list<array{id:int,name:string}> */
    public array $therapistOptions = [];

    protected AdminAnalyticsService $analytics;

    public function boot(AdminAnalyticsService $analytics): void
    {
        $this->analytics = $analytics;
    }

    public function mount(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        $options = $this->analytics->getFilterOptions();
        $this->planOptions = $options['plans'];
        $this->therapistOptions = $options['therapists'];

        if (app()->runningUnitTests()) {
            $this->loadOverview();
        } else {
            $this->js('queueMicrotask(function () { $wire.loadOverview(); })');
        }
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
        $this->period = $period;
        $this->dateFrom = '';
        $this->dateTo = '';
        $this->refreshSections();
    }

    public function applyFilters(): void
    {
        $this->refreshSections();
    }

    public function clearDateRange(): void
    {
        $this->period = '30_days';
        $this->dateFrom = '';
        $this->dateTo = '';
        $this->refreshSections();
    }

    public function loadOverview(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        try {
            $filter = $this->resolveFilter();
        } catch (ValidationException $exception) {
            $this->setErrorBag($exception->errors());
            $this->overviewReady = false;

            return;
        }

        RequestMemo::forget($this->overviewBagKey());
        request()->attributes->set($this->overviewBagKey(), $this->analytics->getOverview($filter));
        $this->overviewReady = true;
    }

    /** @return array<string, mixed> */
    public function resolvedOverview(): array
    {
        return $this->overviewBag();
    }

    /** @return array{seconds:int,label:string} */
    public function getCacheMetaProperty(): array
    {
        $seconds = $this->analytics->cacheTtlSeconds();

        return ['seconds' => $seconds, 'label' => 'Updated at most every 2 minutes'];
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        return array_merge(parent::getViewData(), [
            'overview' => $this->overviewReady ? $this->overviewBag() : [],
        ]);
    }

    private function refreshSections(): void
    {
        $this->resetErrorBag();
        $this->overviewReady = false;
        RequestMemo::forget($this->overviewBagKey());

        try {
            $this->resolveFilter();
        } catch (ValidationException $exception) {
            $this->setErrorBag($exception->errors());
            Notification::make()->title('Check the analytics filters')->body(collect($exception->errors())->flatten()->first())->warning()->send();

            return;
        }

        if (app()->runningUnitTests()) {
            $this->loadOverview();
        } else {
            $this->js('queueMicrotask(function () { $wire.loadOverview(); })');
        }
    }

    private function resolveFilter(): AdminAnalyticsFilterData
    {
        return $this->analytics->buildFilter(
            $this->period,
            $this->dateFrom,
            $this->dateTo,
            $this->compare,
            $this->nullableId($this->planId),
            $this->nullableId($this->therapistId),
        );
    }

    /** @return array<string, mixed> */
    private function overviewBag(): array
    {
        if (! $this->overviewReady) {
            return [];
        }

        return RequestMemo::remember($this->overviewBagKey(), fn (): array => $this->analytics->getOverview($this->resolveFilter()));
    }

    private function overviewBagKey(): string
    {
        return 'admin.analytics.v2.overview.'.hash('sha256', implode('|', [
            $this->period,
            $this->dateFrom,
            $this->dateTo,
            $this->compare ? '1' : '0',
            $this->planId,
            $this->therapistId,
        ]));
    }

    private function nullableId(string $value): ?int
    {
        return ctype_digit($value) && (int) $value > 0 ? (int) $value : null;
    }
}
