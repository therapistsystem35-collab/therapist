<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use App\Core\Support\EncryptedId;
use App\Domains\Patients\DTO\Patient\AdminPatientFilterData;
use App\Domains\Patients\Repositories\AdminPatientRepository;
use App\Domains\Patients\Services\AdminPatientService;
use App\Domains\Patients\Support\AdminPatientSearchRateLimiter;
use App\Domains\Therapists\Repositories\TherapistUserSelectRepository;
use App\Filament\Concerns\DeduplicatesDeferredFilterApply;
use App\Filament\Concerns\LogsFilterApplyDebug;
use App\Http\Controllers\Spa\SpaController;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Attributes\On;
use Livewire\WithPagination;
use UnitEnum;

class Patients extends Page
{
    use DeduplicatesDeferredFilterApply;
    use LogsFilterApplyDebug;
    use WithPagination;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-heart';

    protected static string|UnitEnum|null $navigationGroup = 'People';

    protected string $view = 'filament.admin.pages.patients';

    protected static ?string $title = 'Patients';

    protected static ?int $navigationSort = 11;

    public function mount(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        if (
            config('theralink.react_preview')
            && SpaController::previewAllowsUser(request())
            && request()->is('admin-dashboard', 'admin-dashboard/*')
        ) {
            $this->redirect('/next/admin-dashboard/patients', navigate: false);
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

    public string $therapistSearch = '';

    public string $caseStatusFilter = 'all';

    public string $accountStatusFilter = 'all';

    /** Draft filters — bound to the toolbar; copied into applied on Apply. */
    public string $draftSearch = '';

    public string $draftTherapistSearch = '';

    public string $draftCaseStatusFilter = 'all';

    public string $draftAccountStatusFilter = 'all';

    private const int PER_PAGE = 25;

    /** B1: mount AdminPatientModal only after first add / unlink / hard-delete open. */
    public bool $adminPatientModalMounted = false;

    /** @var list<array{encrypted_id: string, name: string, type: ?string}> */
    public array $therapistSuggestions = [];

    protected AdminPatientService $service;

    protected AdminPatientRepository $repository;

    protected TherapistUserSelectRepository $therapistUserSelectRepository;

    public function boot(
        AdminPatientService $service,
        AdminPatientRepository $repository,
        TherapistUserSelectRepository $therapistUserSelectRepository,
    ): void {
        $this->service = $service;
        $this->repository = $repository;
        $this->therapistUserSelectRepository = $therapistUserSelectRepository;
    }

    #[On('admin-patient-directory-changed')]
    public function handleAdminPatientDirectoryChanged(): void
    {
        $this->resetPage();
    }

    public function ensureAdminPatientModalMounted(): void
    {
        $this->adminPatientModalMounted = true;
    }

    public function applyFilters(
        ?string $draftSearchOverride = null,
        ?string $draftTherapistSearchOverride = null,
        ?string $draftCaseStatusOverride = null,
        ?string $draftAccountStatusOverride = null,
    ): void {
        if (! $this->guardPatientSearchRateLimit()) {
            return;
        }

        // Optional overrides flush toolbar inputs immediately so Enter/Apply cannot
        // race past wire:model.live (debounced text) or in-flight select sync.
        if ($draftSearchOverride !== null) {
            $this->draftSearch = $draftSearchOverride;
        }

        if ($draftTherapistSearchOverride !== null) {
            $this->draftTherapistSearch = $draftTherapistSearchOverride;
        }

        if ($draftCaseStatusOverride !== null) {
            $this->draftCaseStatusFilter = $draftCaseStatusOverride;
        }

        if ($draftAccountStatusOverride !== null) {
            $this->draftAccountStatusFilter = $draftAccountStatusOverride;
        }

        $nextCaseStatus = $this->draftCaseStatusFilter;
        if ($nextCaseStatus === '' || $nextCaseStatus === '*') {
            $nextCaseStatus = 'all';
        }

        $nextAccountStatus = $this->draftAccountStatusFilter;
        if ($nextAccountStatus === '' || $nextAccountStatus === '*') {
            $nextAccountStatus = 'all';
        }

        if ($this->shouldSkipDuplicateFilterApply('apply', [
            'search' => $this->wildcardText($this->draftSearch) ?? '',
            'therapistSearch' => $this->wildcardText($this->draftTherapistSearch) ?? '',
            'caseStatusFilter' => $nextCaseStatus,
            'accountStatusFilter' => $nextAccountStatus,
        ])) {
            return;
        }

        $this->search = $this->draftSearch;
        $this->therapistSearch = $this->draftTherapistSearch;
        $this->caseStatusFilter = $this->draftCaseStatusFilter;
        $this->accountStatusFilter = $this->draftAccountStatusFilter;

        $this->normalizeFilterDefaults();
        $this->syncDraftsFromApplied();
        $this->refreshTherapistSuggestions();
        $this->beginFilterApplyDebug();
        $this->refreshFilteredList();
    }

    public function clearFilters(): void
    {
        if ($this->shouldSkipDuplicateFilterApply('clear', [
            'search' => '',
            'therapistSearch' => '',
            'caseStatusFilter' => 'all',
            'accountStatusFilter' => 'all',
        ])) {
            return;
        }

        $this->search = '';
        $this->therapistSearch = '';
        $this->caseStatusFilter = 'all';
        $this->accountStatusFilter = 'all';
        $this->therapistSuggestions = [];
        $this->syncDraftsFromApplied();
        $this->beginFilterApplyDebug();
        $this->refreshFilteredList();
    }

    private function syncDraftsFromApplied(): void
    {
        $this->draftSearch = $this->search;
        $this->draftTherapistSearch = $this->therapistSearch;
        $this->draftCaseStatusFilter = $this->caseStatusFilter;
        $this->draftAccountStatusFilter = $this->accountStatusFilter;
    }

    /**
     * Empty text / "all" / "*" mean unrestricted (*) for that dimension.
     * Active filters are always AND-combined in {@see AdminPatientFilterData}.
     */
    private function normalizeFilterDefaults(): void
    {
        $this->search = $this->wildcardText($this->search) ?? '';
        $this->therapistSearch = $this->wildcardText($this->therapistSearch) ?? '';

        if ($this->caseStatusFilter === '' || $this->caseStatusFilter === '*') {
            $this->caseStatusFilter = 'all';
        }

        if ($this->accountStatusFilter === '' || $this->accountStatusFilter === '*') {
            $this->accountStatusFilter = 'all';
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
     * Apply / clear rewinds pagination so the next render re-queries
     * with the submitted AND combination of filters.
     */
    private function refreshFilteredList(): void
    {
        $this->resetPage();
    }

    public function updatedPaginators(mixed $page, string $pageName): void
    {
        if ($pageName === 'page') {
            $this->dispatch('page-changed');
        }
    }

    public function disableAccountComingSoon(string $encryptedId): void
    {
        $this->setAccountActive($encryptedId, false);
    }

    public function enableAccountComingSoon(string $encryptedId): void
    {
        $this->setAccountActive($encryptedId, true);
    }

    protected function getViewData(): array
    {
        return $this->withFilterApplyDebugCompletion(
            'admin.patients',
            function (): array {
                // Defaults (empty / all / *) → null (= unrestricted). Non-null
                // dimensions are AND-combined in AdminPatientRepository.
                $filters = new AdminPatientFilterData(
                    search: $this->wildcardText($this->search),
                    therapistSearch: $this->wildcardText($this->therapistSearch),
                    caseStatusFilter: in_array($this->caseStatusFilter, ['open', 'closed'], true) ? $this->caseStatusFilter : null,
                    accountStatusFilter: in_array($this->accountStatusFilter, ['active', 'disabled'], true) ? $this->accountStatusFilter : null,
                );

                $patients = $this->service->list($filters, self::PER_PAGE, $this->getPage());

                // After clearing a tight filter, page can still be past the last page → blank table.
                if ($patients->isEmpty() && $patients->total() > 0 && $this->getPage() > 1) {
                    $this->resetPage();
                    $patients = $this->service->list($filters, self::PER_PAGE, $this->getPage());
                }

                return [
                    'filters' => $filters,
                    'patients' => $patients,
                    'viewData' => [
                        'patients' => $patients,
                        'totalCount' => $patients->total(),
                        'stats' => $this->service->stats(),
                    ],
                ];
            },
            function (mixed $result): array {
                if (! is_array($result)) {
                    return [
                        'search' => $this->wildcardText($this->search) ?? '*',
                        'therapistSearch' => $this->wildcardText($this->therapistSearch) ?? '*',
                        'caseStatusFilter' => in_array($this->caseStatusFilter, ['open', 'closed'], true) ? $this->caseStatusFilter : '*',
                        'accountStatusFilter' => in_array($this->accountStatusFilter, ['active', 'disabled'], true) ? $this->accountStatusFilter : '*',
                        'logic' => 'AND between dimensions',
                        'page' => $this->getPage(),
                    ];
                }

                /** @var AdminPatientFilterData $filters */
                $filters = $result['filters'];

                return [
                    'search' => $filters->search ?? '*',
                    'therapistSearch' => $filters->therapistSearch ?? '*',
                    'caseStatusFilter' => $filters->caseStatusFilter ?? '*',
                    'accountStatusFilter' => $filters->accountStatusFilter ?? '*',
                    'logic' => 'AND between dimensions',
                    'page' => $this->getPage(),
                ];
            },
            function (mixed $result): array {
                /** @var array{patients: \Illuminate\Contracts\Pagination\LengthAwarePaginator} $result */
                $patients = $result['patients'];

                return [
                    'total' => $patients->total(),
                    'page' => $patients->currentPage(),
                    'per_page' => $patients->perPage(),
                    'ids' => $this->filterDebugIds($patients->items()),
                ];
            },
        )['viewData'];
    }

    private function setAccountActive(string $encryptedId, bool $active): void
    {
        $patientId = EncryptedId::decode($encryptedId);

        $this->service->setActiveStatus($patientId, $active);

        Notification::make()
            ->title($active ? 'Patient account enabled' : 'Patient account disabled')
            ->success()
            ->duration(3000)
            ->send();
    }

    private function refreshTherapistSuggestions(): void
    {
        $this->therapistSuggestions = $this->buildTherapistSuggestions(trim($this->therapistSearch));
    }

    /**
     * @return list<array{encrypted_id: string, name: string, type: ?string, profile_id: int}>
     */
    private function buildTherapistSuggestions(string $term): array
    {
        return $this->therapistUserSelectRepository->suggestTherapistsForAdminFilter($term);
    }

    /**
     * List-filter Apply shares the same per-minute bucket as add-modal search
     * ({@see \App\Filament\Admin\Livewire\AdminPatientModal} via {@see AdminPatientSearchRateLimiter}).
     */
    private function guardPatientSearchRateLimit(): bool
    {
        if (AdminPatientSearchRateLimiter::attempt()) {
            return true;
        }

        Notification::make()
            ->title('Too many searches')
            ->body('Please wait a moment before searching again.')
            ->warning()
            ->duration(5000)
            ->send();

        return false;
    }
}
