<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use App\Core\Audit\Services\SystemActivityAdminService;
use App\Filament\Concerns\ValidatesCustomDateRangeApply;
use App\Http\Controllers\Spa\SpaController;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Pagination\Cursor;
use Livewire\Attributes\Url;
use UnitEnum;

final class SystemActivity extends Page
{
    use ValidatesCustomDateRangeApply;

    /** @var list<int> */
    public const array PER_PAGE_OPTIONS = [100, 200, 500];

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static string|UnitEnum|null $navigationGroup = 'System';

    protected static ?string $navigationLabel = 'System Activity';

    protected static ?string $title = 'System Activity';

    protected static ?int $navigationSort = 33;

    protected string $view = 'filament.admin.pages.system-activity';

    public string $search = '';

    public string $panelCategory = 'all';

    public string $action = 'all';

    public string $actionSearch = '';

    public string $actorId = 'all';

    public string $entityType = 'all';

    public string $entityTypeSearch = '';

    public string $datePreset = 'all';

    public string $dateFrom = '';

    public string $dateTo = '';

    public string $appliedDateFrom = '';

    public string $appliedDateTo = '';

    #[Url(as: 'perPage', except: 100)]
    public $perPage = 100;

    /** Encoded keyset cursor for (created_at, id) seek pagination. */
    public ?string $activityCursor = null;

    /** Continuous row index base for the current cursor page (0 on first page). */
    public int $activityRowOffset = 0;

    private SystemActivityAdminService $systemActivityService;

    public function boot(SystemActivityAdminService $systemActivityService): void
    {
        $this->systemActivityService = $systemActivityService;
    }

    public function mount(): void
    {
        if (
            (bool) config('theralink.react_preview')
            && SpaController::previewAllowsUser(request())
            && request()->is('admin-dashboard', 'admin-dashboard/*')
        ) {
            $this->redirect('/next/admin-dashboard/system-activity', navigate: false);

            return;
        }

        $this->perPage = $this->normalizePerPage($this->perPage);
    }

    public function updatedPerPage(mixed $value): void
    {
        $normalized = $this->normalizePerPage($value);
        if ($this->perPage !== $normalized) {
            $this->perPage = $normalized;
        }

        $this->resetActivityCursor();
        $this->dispatch('system-activity-scroll-top');
    }

    public function goToNextActivityPage(string $cursor): void
    {
        $decoded = Cursor::fromEncoded($cursor);

        if ($decoded === null) {
            return;
        }

        $this->activityCursor = $cursor;
        $this->activityRowOffset += $this->normalizePerPage($this->perPage);
        $this->dispatch('system-activity-scroll-top');
    }

    public function goToPreviousActivityPage(?string $cursor = null): void
    {
        if ($cursor === null || $cursor === '') {
            $this->resetActivityCursor();
            $this->dispatch('system-activity-scroll-top');

            return;
        }

        $decoded = Cursor::fromEncoded($cursor);

        if ($decoded === null) {
            $this->resetActivityCursor();
            $this->dispatch('system-activity-scroll-top');

            return;
        }

        $this->activityCursor = $cursor;
        $this->activityRowOffset = max(0, $this->activityRowOffset - $this->normalizePerPage($this->perPage));
        $this->dispatch('system-activity-scroll-top');
    }

    private function resetActivityCursor(): void
    {
        $this->activityCursor = null;
        $this->activityRowOffset = 0;
    }

    public function getHeading(): string|Htmlable|null
    {
        return null;
    }

    public function getSubheading(): string|Htmlable|null
    {
        return null;
    }

    public function updatedSearch(string $value): void
    {
        $this->search = trim($value);
        $this->resetActivityCursor();
    }

    public function updatedPanelCategory(string $value): void
    {
        if (! array_key_exists($value, $this->systemActivityService->panelCategoryOptions())) {
            $this->panelCategory = 'all';
        }

        if ($this->action !== 'all' && ! array_key_exists($this->action, $this->actionOptions)) {
            $this->action = 'all';
        }

        $this->resetActivityCursor();
    }

    public function updatedAction(string $value): void
    {
        $this->action = array_key_exists($value, $this->actionOptions) ? $value : 'all';
        $this->resetActivityCursor();
    }

    public function updatedActionSearch(string $value): void
    {
        $this->actionSearch = trim($value);
    }

    public function updatedActorId(string $value): void
    {
        $this->actorId = in_array($value, ['system', 'patient'], true) || array_key_exists($value, $this->actorOptions) ? $value : 'all';
        $this->resetActivityCursor();
    }

    public function updatedEntityType(string $value): void
    {
        $this->entityType = array_key_exists($value, $this->entityTypeOptions) ? $value : 'all';
        $this->resetActivityCursor();
    }

    public function updatedEntityTypeSearch(string $value): void
    {
        $this->entityTypeSearch = trim($value);
    }

    public function updatedDatePreset(string $value): void
    {
        if ($value === 'custom') {
            return;
        }

        $this->setDatePreset($value);
    }

    public function setDatePreset(string $preset): void
    {
        if (! in_array($preset, ['all', '24h', '7d', '30d'], true)) {
            return;
        }

        $this->datePreset = $preset;
        $this->dateFrom = '';
        $this->dateTo = '';
        $this->appliedDateFrom = '';
        $this->appliedDateTo = '';
        $this->resetActivityCursor();
    }

    public function selectPanelCategory(string $value): void
    {
        $this->panelCategory = array_key_exists($value, $this->panelCategoryOptions) ? $value : 'all';

        if ($this->action !== 'all' && ! array_key_exists($this->action, $this->actionOptions)) {
            $this->action = 'all';
        }

        $this->resetActivityCursor();
    }

    public function selectAction(string $value): void
    {
        $this->action = $value === 'all' || array_key_exists($value, $this->actionOptions) ? $value : 'all';
        $this->actionSearch = '';
        $this->resetActivityCursor();
    }

    public function selectActorId(string $value): void
    {
        $this->actorId = in_array($value, ['system', 'patient'], true) || array_key_exists($value, $this->actorOptions) ? $value : 'all';
        $this->resetActivityCursor();
    }

    public function selectEntityType(string $value): void
    {
        $this->entityType = $value === 'all' || array_key_exists($value, $this->entityTypeOptions) ? $value : 'all';
        $this->entityTypeSearch = '';
        $this->resetActivityCursor();
    }

    public function applyFilters(): void
    {
        $this->applyCustomDateRangeOrNotify(function (): void {
            $this->datePreset = 'custom';
            $this->appliedDateFrom = $this->dateFrom;
            $this->appliedDateTo = $this->dateTo;
            $this->resetActivityCursor();
        });
    }

    public function clearDateRange(): void
    {
        $this->setDatePreset('all');
    }

    public function clearFilters(): void
    {
        $this->search = '';
        $this->panelCategory = 'all';
        $this->action = 'all';
        $this->actionSearch = '';
        $this->actorId = 'all';
        $this->entityType = 'all';
        $this->entityTypeSearch = '';
        $this->datePreset = 'all';
        $this->dateFrom = '';
        $this->dateTo = '';
        $this->appliedDateFrom = '';
        $this->appliedDateTo = '';
        $this->resetActivityCursor();
    }

    public function hasActiveFilters(): bool
    {
        return $this->search !== ''
            || $this->panelCategory !== 'all'
            || $this->action !== 'all'
            || $this->actorId !== 'all'
            || $this->entityType !== 'all'
            || $this->hasActiveDateFilter();
    }

    public function hasActiveDateFilter(): bool
    {
        if ($this->datePreset === 'all') {
            return false;
        }

        if ($this->datePreset === 'custom') {
            return $this->appliedDateFrom !== '' && $this->appliedDateTo !== '';
        }

        return true;
    }

    /**
     * @return array<string, string>
     */
    public function getPanelCategoryOptionsProperty(): array
    {
        return $this->systemActivityService->panelCategoryOptions();
    }

    /**
     * @return array<string, string>
     */
    public function getActionOptionsProperty(): array
    {
        return $this->systemActivityService->actionOptions($this->panelCategory);
    }

    /**
     * @return array<string, string>
     */
    public function getFilteredActionOptionsProperty(): array
    {
        return $this->filterOptions($this->actionOptions, $this->actionSearch, 12);
    }

    public function getSelectedActionLabelProperty(): string
    {
        return $this->action === 'all' ? 'All action types' : ($this->actionOptions[$this->action] ?? 'All action types');
    }

    /**
     * @return array<string, string>
     */
    public function getActorOptionsProperty(): array
    {
        return $this->systemActivityService->actorOptions();
    }

    /**
     * @return array<string, string>
     */
    public function getVisibleActorOptionsProperty(): array
    {
        if (! in_array($this->actorId, ['all', 'system', 'patient'], true) && array_key_exists($this->actorId, $this->actorOptions)) {
            return [$this->actorId => $this->actorOptions[$this->actorId]] + array_slice($this->actorOptions, 0, 7, true);
        }

        return array_slice($this->actorOptions, 0, 8, true);
    }

    public function getHiddenActorCountProperty(): int
    {
        return max(0, count($this->actorOptions) - count($this->visibleActorOptions));
    }

    /**
     * @return array<string, string>
     */
    public function getEntityTypeOptionsProperty(): array
    {
        return $this->systemActivityService->entityTypeOptions();
    }

    /**
     * @return array<string, string>
     */
    public function getFilteredEntityTypeOptionsProperty(): array
    {
        return $this->filterOptions($this->entityTypeOptions, $this->entityTypeSearch, 12);
    }

    public function getSelectedEntityTypeLabelProperty(): string
    {
        return $this->entityType === 'all' ? 'All entities' : ($this->entityTypeOptions[$this->entityType] ?? 'All entities');
    }

    /**
     * @param  array<string, string>  $options
     * @return array<string, string>
     */
    private function filterOptions(array $options, string $search, int $limit): array
    {
        if ($search === '') {
            return array_slice($options, 0, $limit, true);
        }

        $term = mb_strtolower($search);

        return collect($options)
            ->filter(fn (string $label, string $value): bool => str_contains(mb_strtolower($label), $term)
                || str_contains(mb_strtolower($value), $term))
            ->take($limit)
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $cursor = null;

        if (is_string($this->activityCursor) && $this->activityCursor !== '') {
            $cursor = Cursor::fromEncoded($this->activityCursor);

            if ($cursor === null) {
                $this->resetActivityCursor();
            }
        }

        $activity = $this->systemActivityService->paginate(
            perPage: $this->normalizePerPage($this->perPage),
            cursor: $cursor,
            search: $this->search,
            panelCategory: $this->panelCategory,
            action: $this->action,
            actorId: $this->actorId,
            entityType: $this->entityType,
            datePreset: $this->datePreset,
            dateFrom: $this->appliedDateFrom,
            dateTo: $this->appliedDateTo,
        );

        // Stale cursor (filters changed underfoot) → fall back to the first page.
        if ($activity->isEmpty() && $cursor !== null) {
            $this->resetActivityCursor();

            $activity = $this->systemActivityService->paginate(
                perPage: $this->normalizePerPage($this->perPage),
                cursor: null,
                search: $this->search,
                panelCategory: $this->panelCategory,
                action: $this->action,
                actorId: $this->actorId,
                entityType: $this->entityType,
                datePreset: $this->datePreset,
                dateFrom: $this->appliedDateFrom,
                dateTo: $this->appliedDateTo,
            );
        }

        return [
            'activity' => $activity,
            'activityRowOffset' => $this->activityRowOffset,
        ];
    }

    private function normalizePerPage(mixed $value): int
    {
        $candidate = filter_var($value, FILTER_VALIDATE_INT);

        return is_int($candidate) && in_array($candidate, self::PER_PAGE_OPTIONS, true) ? $candidate : 100;
    }
}
