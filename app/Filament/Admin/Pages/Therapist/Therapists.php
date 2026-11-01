<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages\Therapist;

use App\Domains\Subscriptions\Models\SubscriptionPlan as SubscriptionPlanModel;
use App\Domains\Subscriptions\Repositories\SubscriptionPlanRepository;
use App\Domains\Therapists\DTO\FilterTherapistsDTO;
use App\Domains\Therapists\Repositories\TherapistRepository;
use App\Domains\Therapists\Services\TherapistService;
use App\Filament\Concerns\DeduplicatesDeferredFilterApply;
use App\Filament\Concerns\LogsFilterApplyDebug;
use App\Http\Controllers\Spa\SpaController;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\On;
use Livewire\WithPagination;
use UnitEnum;

class Therapists extends Page
{
    use DeduplicatesDeferredFilterApply;
    use LogsFilterApplyDebug;
    use WithPagination;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-user-group';

    protected static string|UnitEnum|null $navigationGroup = 'People';

    protected string $view = 'filament.admin.TherapistPage.therapists';

    protected static ?string $title = 'Therapists';

    protected static ?int $navigationSort = 10;

    public function mount(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        if (
            config('theralink.react_preview')
            && SpaController::previewAllowsUser(request())
            && request()->is('admin-dashboard', 'admin-dashboard/*')
        ) {
            $this->redirect('/next/admin-dashboard/therapists', navigate: false);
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

    /** Applied filters — used in the list query (set only on Apply / Clear). */
    public string $search = '';

    public string $status = 'all';

    public string $planId = 'all';

    public string $endingWithin = 'all';

    /** Draft filters — bound to the toolbar; copied into applied on Apply. */
    public string $draftSearch = '';

    public string $draftStatus = 'all';

    public string $draftPlanId = 'all';

    public string $draftEndingWithin = 'all';

    // ── Injected via constructor ──
    protected TherapistService $therapistService;

    protected TherapistRepository $therapistRepository;

    protected SubscriptionPlanRepository $planRepository;

    public function boot(
        TherapistService $therapistService,
        TherapistRepository $therapistRepository,
        SubscriptionPlanRepository $planRepository,
    ): void {
        $this->therapistService = $therapistService;
        $this->therapistRepository = $therapistRepository;
        $this->planRepository = $planRepository;
    }

    /**
     * Active plans for the list subscription filter (not create-modal state).
     *
     * @return Collection<int, SubscriptionPlanModel>
     */
    public function getSelectableSubscriptionPlansProperty(): Collection
    {
        return $this->planRepository->listAll(isActive: true);
    }

    #[On('admin-therapist-directory-changed')]
    public function handleAdminTherapistDirectoryChanged(): void
    {
        $this->resetPage();
    }

    public function applyFilters(
        ?string $draftSearchOverride = null,
        ?string $draftStatusOverride = null,
        ?string $draftPlanIdOverride = null,
        ?string $draftEndingWithinOverride = null,
    ): void {
        // Copy toolbar drafts → applied query filters.
        // Optional overrides flush toolbar inputs immediately so Enter/Apply
        // cannot race past wire:model.live (debounced text) or in-flight select sync.
        if ($draftSearchOverride !== null) {
            $this->draftSearch = $draftSearchOverride;
        }

        if ($draftStatusOverride !== null) {
            $this->draftStatus = $draftStatusOverride;
        }

        if ($draftPlanIdOverride !== null) {
            $this->draftPlanId = $draftPlanIdOverride;
        }

        if ($draftEndingWithinOverride !== null) {
            $this->draftEndingWithin = $draftEndingWithinOverride;
        }

        $nextStatus = $this->draftStatus;
        if ($nextStatus === '' || $nextStatus === '*') {
            $nextStatus = 'all';
        }

        $nextPlanId = $this->draftPlanId;
        if ($nextPlanId === '' || $nextPlanId === '*') {
            $nextPlanId = 'all';
        }

        $nextEndingWithin = $this->draftEndingWithin;
        if ($nextEndingWithin === '' || $nextEndingWithin === '*') {
            $nextEndingWithin = 'all';
        }

        if ($this->shouldSkipDuplicateFilterApply('apply', [
            'search' => $this->wildcardText($this->draftSearch) ?? '',
            'status' => $nextStatus,
            'planId' => $nextPlanId,
            'endingWithin' => $nextEndingWithin,
        ])) {
            return;
        }

        $this->search = $this->draftSearch;
        $this->status = $this->draftStatus;
        $this->planId = $this->draftPlanId;
        $this->endingWithin = $this->draftEndingWithin;

        $this->normalizeFilterDefaults();
        $this->syncDraftsFromApplied();
        $this->beginFilterApplyDebug();
        $this->refreshFilteredList();
    }

    public function clearFilters(): void
    {
        if ($this->shouldSkipDuplicateFilterApply('clear', [
            'search' => '',
            'status' => 'all',
            'planId' => 'all',
            'endingWithin' => 'all',
        ])) {
            return;
        }

        $this->search = '';
        $this->status = 'all';
        $this->planId = 'all';
        $this->endingWithin = 'all';
        $this->syncDraftsFromApplied();
        $this->beginFilterApplyDebug();
        $this->refreshFilteredList();
    }

    /**
     * Keep toolbar inputs in sync with the last applied filter set.
     */
    private function syncDraftsFromApplied(): void
    {
        $this->draftSearch = $this->search;
        $this->draftStatus = $this->status;
        $this->draftPlanId = $this->planId;
        $this->draftEndingWithin = $this->endingWithin;
    }

    /**
     * Empty text / "all" dropdowns / literal "*" mean unrestricted (*) for
     * that dimension. Active filters are always AND-combined in the DTO.
     */
    private function normalizeFilterDefaults(): void
    {
        $this->search = $this->wildcardText($this->search) ?? '';

        if ($this->status === '' || $this->status === '*') {
            $this->status = 'all';
        }

        if ($this->planId === '' || $this->planId === '*') {
            $this->planId = 'all';
        }

        if ($this->endingWithin === '' || $this->endingWithin === '*') {
            $this->endingWithin = 'all';
        }
    }

    /**
     * @return non-empty-string|null Null = match all (*) for this text field.
     */
    private function wildcardText(string $value): ?string
    {
        $trimmed = trim($value);

        if ($trimmed === '' || $trimmed === '*') {
            return null;
        }

        return $trimmed;
    }

    /**
     * Apply / clear must drop cached rows and rewind pagination so the
     * next render re-queries with the submitted AND filter combination.
     */
    private function refreshFilteredList(): void
    {
        unset($this->therapists);
        $this->resetPage();
    }

    public function updatedPaginators(mixed $page, string $pageName): void
    {
        if ($pageName === 'page') {
            $this->dispatch('page-changed');
        }
    }

    /** Active toggle in the therapists list table. */
    public function setTherapistActive(int $therapistId, bool $isActive): void
    {
        $profile = $this->therapistRepository->find($therapistId);

        if ($profile === null) {
            return;
        }

        $this->authorize('update', $profile);

        $this->therapistService->toggleTherapistStatus($therapistId, $isActive);

        Notification::make()
            ->title($isActive ? 'Therapist activated' : 'Therapist deactivated')
            ->status($isActive ? 'success' : 'warning')
            ->send();
    }

    public function confirmDeleteTherapist(int $therapistId): void
    {
        $profile = $this->therapistRepository->find($therapistId);

        if ($profile === null) {
            Notification::make()
                ->title('Cannot delete therapist')
                ->body('This therapist could not be found or has already been deleted.')
                ->danger()
                ->send();

            $this->dispatch('close-delete-therapist-modal');

            return;
        }

        $this->authorize('delete', $profile);

        try {
            $this->therapistService->deleteTherapist($therapistId);
        } catch (\DomainException $exception) {
            Notification::make()
                ->title('Cannot delete therapist')
                ->body($exception->getMessage())
                ->danger()
                ->send();

            $this->dispatch('close-delete-therapist-modal');

            return;
        }

        $this->resetPage();

        Notification::make()
            ->title('Therapist deleted')
            ->success()
            ->send();

        $this->dispatch('close-delete-therapist-modal');
    }

    /**
     * Map UI defaults to unrestricted (*) dimensions. Each non-null
     * field is ANDed in {@see TherapistRepository::filterTherapists()}.
     */
    private function buildFilterDto(): FilterTherapistsDTO
    {
        return new FilterTherapistsDTO(
            search: $this->wildcardText($this->search),
            status: in_array($this->status, ['active', 'suspended'], true) ? $this->status : null,
            planId: ($this->planId !== '' && $this->planId !== 'all' && $this->planId !== '*')
                ? (int) $this->planId
                : null,
            endingWithin: in_array($this->endingWithin, ['today', 'week', 'month'], true)
                ? $this->endingWithin
                : null,
        );
    }

    // ── Provides therapist list to the blade view ──
    public function getTherapistsProperty(): LengthAwarePaginator
    {
        return $this->therapistService->getFilteredTherapists($this->buildFilterDto(), $this->getPage());
    }

    protected function getViewData(): array
    {
        return $this->withFilterApplyDebugCompletion(
            'admin.therapists',
            function (): array {
                $dto = $this->buildFilterDto();
                $therapists = $this->therapistService->getFilteredTherapists($dto, $this->getPage());

                if ($therapists->isEmpty() && $therapists->total() > 0 && $this->getPage() > 1) {
                    $this->resetPage();
                    $therapists = $this->therapistService->getFilteredTherapists($dto, $this->getPage());
                }

                return [
                    'dto' => $dto,
                    'therapists' => $therapists,
                    'viewData' => [
                        'stats' => $this->therapistService->stats(),
                        'therapists' => $therapists,
                    ],
                ];
            },
            function (mixed $result): array {
                if (! is_array($result)) {
                    $dto = $this->buildFilterDto();

                    return [
                        'search' => $dto->search ?? '*',
                        'status' => $dto->status ?? '*',
                        'planId' => $dto->planId ?? '*',
                        'endingWithin' => $dto->endingWithin ?? '*',
                        'logic' => 'AND between dimensions',
                        'page' => $this->getPage(),
                    ];
                }

                /** @var \App\Domains\Therapists\DTO\FilterTherapistsDTO $dto */
                $dto = $result['dto'];

                return [
                    'search' => $dto->search ?? '*',
                    'status' => $dto->status ?? '*',
                    'planId' => $dto->planId ?? '*',
                    'endingWithin' => $dto->endingWithin ?? '*',
                    'logic' => 'AND between dimensions',
                    'page' => $this->getPage(),
                ];
            },
            function (mixed $result): array {
                /** @var array{therapists: \Illuminate\Contracts\Pagination\LengthAwarePaginator} $result */
                $therapists = $result['therapists'];

                return [
                    'total' => $therapists->total(),
                    'page' => $therapists->currentPage(),
                    'per_page' => $therapists->perPage(),
                    'ids' => $this->filterDebugIds($therapists->items()),
                ];
            },
        )['viewData'];
    }
}
