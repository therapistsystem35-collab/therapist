<?php

declare(strict_types=1);

namespace App\Filament\Physio\Pages;

use App\Core\Support\EncryptedId;
use App\Domains\PatientPortal\Enums\TherapistPortalStatus;
use App\Domains\PatientPortal\Support\TherapistPortalStatusResolver;
use App\Domains\Patients\Actions\Patient\PinPatientAction;
use App\Domains\Patients\Actions\Patient\ReorderPinnedPatientsAction;
use App\Domains\Patients\Actions\Patient\UnpinPatientAction;
use App\Domains\Patients\DTO\Patient\PhysioPatientListFilterData;
use App\Domains\Patients\DTO\Patient\PinPatientData;
use App\Domains\Patients\DTO\Patient\ReorderPinnedPatientsData;
use App\Domains\Patients\DTO\Patient\UnpinPatientData;
use App\Domains\Patients\Exceptions\InvalidPinnedPatientOrderException;
use App\Domains\Patients\Exceptions\PatientPinLimitExceededException;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Repositories\PatientRepository;
use App\Domains\Patients\Services\PhysioPatientListService;
use App\Domains\Patients\Support\PatientPinOrder;
use App\Filament\Concerns\DeduplicatesDeferredFilterApply;
use App\Filament\Concerns\LogsFilterApplyDebug;
use App\Filament\Physio\Concerns\RequiresActiveTherapistSubscription;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Pagination\Cursor;
use Illuminate\Pagination\CursorPaginator;
use Livewire\Attributes\Url;

class PatientsList extends Page
{
    use DeduplicatesDeferredFilterApply;
    use LogsFilterApplyDebug;
    use RequiresActiveTherapistSubscription;

    /**
     * Page size for the patient list. Centralised so the cursor query,
     * the count query, the NB offset calculation, and any future page
     * link generator all agree on the same value. If this changes you
     * also want to revisit the count query cost — at very high page
     * sizes the COUNT(*) becomes a wider scan.
     */
    private const PER_PAGE = 20;

    /**
     * URL-tracked applied search (updated on Apply only).
     *
     * IMPORTANT: this `$search` drives the THIS-THERAPIST table filter
     * only. It NEVER triggers the Add Patient modal or any system-wide
     * user search — those live exclusively in the modal below.
     * Toolbar typing binds to `$draftSearch` instead.
     */
    #[Url(as: 'q', history: false, keep: false)]
    public string $search = '';

    /**
     * Toolbar draft search — live-synced; copied into `$search` on Apply.
     */
    public string $draftSearch = '';

    /**
     * Applied case-status filter (updated on Apply).
     */
    #[Url(as: 'case', history: false, keep: false)]
    public string $caseStatusFilter = 'all';

    /**
     * Applied account-status filter (updated on Apply).
     */
    #[Url(as: 'account', history: false, keep: false)]
    public string $accountStatusFilter = 'all';

    /**
     * Applied practice-type filter (updated on Apply).
     */
    #[Url(as: 'practice', history: false, keep: false)]
    public string $practiceTypeFilter = 'all';

    public string $draftCaseStatusFilter = 'all';

    public string $draftAccountStatusFilter = 'all';

    public string $draftPracticeTypeFilter = 'all';

    protected PhysioPatientListService $physioPatientListService;

    protected TherapistPortalStatusResolver $therapistPortalStatusResolver;

    public function boot(
        PhysioPatientListService $physioPatientListService,
        TherapistPortalStatusResolver $therapistPortalStatusResolver,
    ): void {
        $this->physioPatientListService = $physioPatientListService;
        $this->therapistPortalStatusResolver = $therapistPortalStatusResolver;
    }

    /**
     * Encoded cursor for the patient list pagination, held as plain
     * component state. Driven by the Prev/Next wire:click handlers
     * (nextPage / previousPage / resetCursor) rather than a query
     * string or href, which avoids the path-duplication 404 that
     * happens when Laravel builds nextPageUrl() inside a Livewire
     * update — the request path already contains
     * `/physio-dashboard/...` and Url::current() would prepend it
     * again. Null means "first page".
     */
    public ?string $cursor = null;

    /**
     * 1-based page tracker maintained alongside `$cursor`.
     *
     * Cursor pagination has no native page-number concept (the cursor
     * is an opaque keyset), but the UI needs one to render
     * "Showing 21–40 of 1,006 patients" and the continuous NB column.
     * It is therefore stepped manually by nextPage / previousPage and
     * reset to 1 by every filter change (search, status) and by
     * resetCursor().
     *
     * Hard-clamped at 1 in previousPage; the user can never end up on
     * page 0, even if Prev is somehow clicked twice on page 1.
     */
    public int $currentPage = 1;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-users';

    protected static ?string $navigationLabel = 'Patients';

    protected static ?int $navigationSort = 15;

    protected static string|\UnitEnum|null $navigationGroup = 'Clinical';

    protected static ?string $slug = 'patients';

    protected string $view = 'filament.physio.pages.patients';

    /**
     * Keep "Patients" highlighted (and its Clinical group force-open) on nested
     * patient folder/case routes so SPA sidebar morph does not collapse/refresh.
     *
     * @return string|array<string>
     */
    public static function getNavigationItemActiveRoutePattern(): string|array
    {
        return 'filament.physio.pages.patients*';
    }

    public function mount(): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        $this->authorize('viewAny', Patient::class);

        $this->normalizeFilterDefaults();
        $this->syncDraftsFromApplied();
        $this->draftSearch = $this->search;
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['caseStatusFilter', 'accountStatusFilter', 'practiceTypeFilter', 'search'], true)) {
            $this->refreshFilteredList();
        }
    }

    /**
     * Cursor-paginated patient list scoped to the current therapist.
     *
     * Returns a CursorPaginator (NOT a Collection) — the page can grow
     * to thousands of patients and offset pagination would degrade
     * sharply at higher pages. Blade reads from this property via
     * $this->patients and renders Prev/Next links from its cursor
     * helpers.
     *
     * Search guard: the live input applies a 2-character minimum
     * before querying. 0 chars → show all (paginated). 1 char → still
     * show all (skip — too short to be meaningful and would waste a
     * full-text-style scan on every keystroke). 2+ chars → apply the
     * filter. The blade's wire:model.live.debounce.300ms covers the
     * client side; this guard is the server-side defense.
     */
    public function getPatientsProperty(): CursorPaginator
    {
        return $this->withFilterApplyDebugCompletion(
            'physio.patients',
            function (): array {
                $therapistUserId = (int) (auth()->id() ?? 0);

                if ($therapistUserId === 0) {
                    return [
                        'patients' => new CursorPaginator(collect(), self::PER_PAGE),
                        'search' => null,
                        'filters' => null,
                    ];
                }

                $cursorObject = $this->cursor !== null && $this->cursor !== ''
                    ? Cursor::fromEncoded($this->cursor)
                    : null;

                $search = $this->effectiveSearchTerm();
                $filters = $this->appliedFilters();

                $patients = $this->physioPatientListService->listForTherapist(
                    therapistUserId: $therapistUserId,
                    filters: $filters,
                    perPage: self::PER_PAGE,
                    cursor: $cursorObject,
                );

                return [
                    'patients' => $patients,
                    'search' => $search,
                    'filters' => $filters,
                ];
            },
            function (mixed $result): array {
                if (! is_array($result)) {
                    $filters = $this->appliedFilters();

                    return [
                        'search' => $this->effectiveSearchTerm() ?? '*',
                        'caseStatusFilter' => $filters->caseStatusFilter ?? '*',
                        'accountStatusFilter' => $filters->accountStatusFilter ?? '*',
                        'practiceTypeFilter' => $filters->practiceTypeFilter ?? '*',
                        'logic' => 'AND between dimensions',
                        'page' => $this->currentPage,
                        'cursor' => $this->cursor,
                    ];
                }

                /** @var PhysioPatientListFilterData|null $filters */
                $filters = $result['filters'];

                return [
                    'search' => $result['search'] ?? '*',
                    'caseStatusFilter' => $filters?->caseStatusFilter ?? '*',
                    'accountStatusFilter' => $filters?->accountStatusFilter ?? '*',
                    'practiceTypeFilter' => $filters?->practiceTypeFilter ?? '*',
                    'logic' => 'AND between dimensions',
                    'page' => $this->currentPage,
                    'cursor' => $this->cursor,
                ];
            },
            function (mixed $result): array {
                /** @var array{patients: CursorPaginator} $result */
                $patients = $result['patients'];

                return [
                    'count_on_page' => $patients->count(),
                    'has_more' => $patients->hasMorePages(),
                    'ids' => $this->filterDebugIds($patients->items()),
                    'totalCount' => $this->totalCount,
                ];
            },
        )['patients'];
    }

    /**
     * Total matching row count for the current filters.
     *
     * Computed property (memoised by Livewire for the render cycle)
     * so the count query runs at most once per request even though
     * both the footer and any future "X results" sub-text might read
     * `$this->totalCount`. Returns 0 when no therapist profile is
     * attached, mirroring the empty-paginator branch above.
     */
    public function getTotalCountProperty(): int
    {
        $therapistUserId = (int) (auth()->id() ?? 0);

        if ($therapistUserId === 0) {
            return 0;
        }

        return $this->physioPatientListService->countForTherapist(
            $therapistUserId,
            $this->appliedFilters(),
        );
    }

    /**
     * Unfiltered caseload size for this therapist (ignores table search
     * and status filters). Drives the "Total Patients" stat card so the
     * number stays stable while the therapist filters the table.
     */
    public function getCaseloadCountProperty(): int
    {
        $therapistUserId = (int) (auth()->id() ?? 0);

        if ($therapistUserId === 0) {
            return 0;
        }

        return $this->physioPatientListService->countCaseloadForTherapist($therapistUserId);
    }

    /**
     * Open-case count for this therapist, ignoring table filters.
     */
    public function getOpenCaseCountProperty(): int
    {
        $therapistUserId = (int) (auth()->id() ?? 0);

        if ($therapistUserId === 0) {
            return 0;
        }

        return $this->physioPatientListService->countOpenCasesForTherapist($therapistUserId);
    }

    /**
     * Closed-case count for this therapist, ignoring table filters.
     */
    public function getClosedCaseCountProperty(): int
    {
        $therapistUserId = (int) (auth()->id() ?? 0);

        if ($therapistUserId === 0) {
            return 0;
        }

        return $this->physioPatientListService->countClosedCasesForTherapist($therapistUserId);
    }

    /**
     * Index of the first row on the current page (0-based) for use as
     *   `$this->offset + $loop->iteration`
     * in the NB column. Lives here, not in the blade, so the per-page
     * constant has a single source of truth.
     */
    public function getOffsetProperty(): int
    {
        return (max(1, $this->currentPage) - 1) * self::PER_PAGE;
    }

    /**
     * Total page count for the "Page X of Y" footer indicator.
     *
     * Derived from `$this->totalCount` (memoised by Livewire — does not
     * re-run the COUNT(*) query) and the page-size constant. Always
     * returns 0 when there are no matching rows, mirroring the
     * footer's `$this->totalCount > 0` gate so the indicator never
     * prints "Page 1 of 0" in an empty state.
     */
    public function getTotalPagesProperty(): int
    {
        if ($this->totalCount <= 0) {
            return 0;
        }

        return (int) ceil($this->totalCount / self::PER_PAGE);
    }

    /**
     * Centralised search term for queries. Empty / "*" / shorter than 2
     * chars → null (unrestricted *). Used by list + count so they match.
     */
    private function effectiveSearchTerm(): ?string
    {
        $raw = trim($this->search);

        if ($raw === '' || $raw === '*') {
            return null;
        }

        return strlen($raw) >= 2 ? $raw : null;
    }

    private function appliedFilters(): PhysioPatientListFilterData
    {
        return new PhysioPatientListFilterData(
            search: $this->effectiveSearchTerm(),
            caseStatusFilter: in_array($this->caseStatusFilter, ['open', 'closed'], true)
                ? $this->caseStatusFilter
                : null,
            accountStatusFilter: in_array($this->accountStatusFilter, ['active', 'not_activated'], true)
                ? $this->accountStatusFilter
                : null,
            practiceTypeFilter: in_array($this->practiceTypeFilter, ['clinic', 'private', 'both'], true)
                ? $this->practiceTypeFilter
                : null,
        );
    }

    private function normalizeFilterDefaults(): void
    {
        if ($this->caseStatusFilter === '' || $this->caseStatusFilter === '*') {
            $this->caseStatusFilter = 'all';
        }

        if ($this->accountStatusFilter === '' || $this->accountStatusFilter === '*') {
            $this->accountStatusFilter = 'all';
        }

        if ($this->practiceTypeFilter === '' || $this->practiceTypeFilter === '*') {
            $this->practiceTypeFilter = 'all';
        }

        if (! in_array($this->caseStatusFilter, ['all', 'open', 'closed'], true)) {
            $this->caseStatusFilter = 'all';
        }

        if (! in_array($this->accountStatusFilter, ['all', 'active', 'not_activated'], true)) {
            $this->accountStatusFilter = 'all';
        }

        if (! in_array($this->practiceTypeFilter, ['all', 'clinic', 'private', 'both'], true)) {
            $this->practiceTypeFilter = 'all';
        }
    }

    private function syncDraftsFromApplied(): void
    {
        $this->draftCaseStatusFilter = $this->caseStatusFilter;
        $this->draftAccountStatusFilter = $this->accountStatusFilter;
        $this->draftPracticeTypeFilter = $this->practiceTypeFilter;
    }

    /**
     * Advance to the next page. The blade passes the already-encoded
     * cursor string from $patients->nextCursor()->encode() so the
     * component never has to know the keyset internals. The 1-based
     * page tracker is incremented in lockstep so the footer and NB
     * column stay correct.
     */
    public function nextPage(string $encodedCursor): void
    {
        $this->cursor = $encodedCursor;
        $this->currentPage++;
    }

    /**
     * Go back one page. Same shape as nextPage; the encoded cursor is
     * already a back-cursor (Laravel encodes a `_pointsToNextItems`
     * flag inside it), so we just store and re-render. currentPage is
     * floor-clamped at 1 so a stray double-click on page 1 cannot
     * produce a page 0 / negative offset.
     */
    public function previousPage(string $encodedCursor): void
    {
        $this->cursor = $encodedCursor;
        $this->currentPage = max(1, $this->currentPage - 1);
    }

    public function prevPage(string $encodedCursor): void
    {
        $this->previousPage($encodedCursor);
    }

    /**
     * Jump back to page one. Used internally on every filter change
     * and exposed publicly for explicit "clear" affordances. Both the
     * keyset cursor and the 1-based page tracker must reset together
     * — leaving currentPage stale would print "Showing 41–60 of 7"
     * on a freshly filtered result.
     */
    public function resetCursor(): void
    {
        $this->refreshFilteredList();
    }

    /**
     * @return array<int, TherapistPortalStatus>
     */
    public function getPortalStatusBadgesProperty(): array
    {
        $badges = [];

        foreach ($this->patients->items() as $patient) {
            $badges[(int) $patient->id] = $this->therapistPortalStatusResolver
                ->resolveForPatientUser($patient->user);
        }

        return $badges;
    }

    /**
     * Submit the deferred filter bar (search + case/account status). One request
     * rewinds the cursor and re-queries with AND-combined filters.
     *
     * @param  string|null  $draftSearchOverride  Pass the input value on Apply/Enter.
     * @param  string|null  $draftCaseStatusOverride  Pass select value on Apply.
     * @param  string|null  $draftAccountStatusOverride  Pass select value on Apply.
     * @param  string|null  $draftPracticeTypeOverride  Pass select value on Apply.
     */
    public function applyFilters(
        ?string $draftSearchOverride = null,
        ?string $draftCaseStatusOverride = null,
        ?string $draftAccountStatusOverride = null,
        ?string $draftPracticeTypeOverride = null,
    ): void {
        if ($draftSearchOverride !== null) {
            $this->draftSearch = $draftSearchOverride;
        }

        if ($draftCaseStatusOverride !== null) {
            $this->draftCaseStatusFilter = $draftCaseStatusOverride;
        }

        if ($draftAccountStatusOverride !== null) {
            $this->draftAccountStatusFilter = $draftAccountStatusOverride;
        }

        if ($draftPracticeTypeOverride !== null) {
            $this->draftPracticeTypeFilter = $draftPracticeTypeOverride;
        }

        $pendingSearch = trim($this->draftSearch);
        if ($pendingSearch === '*') {
            $pendingSearch = '';
        }

        $pendingCaseStatus = $this->draftCaseStatusFilter;
        if ($pendingCaseStatus === '' || $pendingCaseStatus === '*') {
            $pendingCaseStatus = 'all';
        }

        $pendingAccountStatus = $this->draftAccountStatusFilter;
        if ($pendingAccountStatus === '' || $pendingAccountStatus === '*') {
            $pendingAccountStatus = 'all';
        }

        $pendingPracticeType = $this->draftPracticeTypeFilter;
        if ($pendingPracticeType === '' || $pendingPracticeType === '*') {
            $pendingPracticeType = 'all';
        }

        if ($this->shouldSkipDuplicateFilterApply('apply', [
            'search' => $pendingSearch,
            'caseStatusFilter' => $pendingCaseStatus,
            'accountStatusFilter' => $pendingAccountStatus,
            'practiceTypeFilter' => $pendingPracticeType,
        ])) {
            return;
        }

        $this->search = $pendingSearch;
        $this->caseStatusFilter = $pendingCaseStatus;
        $this->accountStatusFilter = $pendingAccountStatus;
        $this->practiceTypeFilter = $pendingPracticeType;

        $this->normalizeFilterDefaults();
        $this->syncDraftsFromApplied();
        $this->draftSearch = $this->search;
        $this->beginFilterApplyDebug();
        $this->refreshFilteredList();
    }

    public function clearFilters(): void
    {
        if ($this->shouldSkipDuplicateFilterApply('clear', [
            'search' => '',
            'caseStatusFilter' => 'all',
            'accountStatusFilter' => 'all',
            'practiceTypeFilter' => 'all',
        ])) {
            return;
        }

        $this->search = '';
        $this->draftSearch = '';
        $this->caseStatusFilter = 'all';
        $this->accountStatusFilter = 'all';
        $this->practiceTypeFilter = 'all';
        $this->draftCaseStatusFilter = 'all';
        $this->draftAccountStatusFilter = 'all';
        $this->draftPracticeTypeFilter = 'all';
        $this->beginFilterApplyDebug();
        $this->refreshFilteredList();
    }

    /**
     * Apply / clear drops the cursor so the next render re-queries page 1.
     */
    private function refreshFilteredList(): void
    {
        $this->cursor = null;
        $this->currentPage = 1;
    }

    public function filtersAreDefault(): bool
    {
        return $this->appliedFilters()->isDefault();
    }

    public function getPinnedCountProperty(): int
    {
        $userId = auth()->id();

        if ($userId === null) {
            return 0;
        }

        return PatientPinOrder::countForTherapist((int) $userId);
    }

    public function togglePin(string $encryptedPatientId): void
    {
        $therapistUserId = (int) auth()->id();
        $patient = app(PatientRepository::class)->findForTherapist(
            EncryptedId::decode($encryptedPatientId),
            $therapistUserId,
        );

        if ($patient === null) {
            throw (new ModelNotFoundException)->setModel(Patient::class);
        }

        $this->authorize('update', $patient);

        try {
            if ((bool) $patient->is_pinned) {
                app(UnpinPatientAction::class)->execute(new UnpinPatientData(
                    patientId: (int) $patient->id,
                    therapistUserId: $therapistUserId,
                ));
            } else {
                app(PinPatientAction::class)->execute(new PinPatientData(
                    patientId: (int) $patient->id,
                    therapistUserId: $therapistUserId,
                ));
            }
        } catch (PatientPinLimitExceededException $exception) {
            Notification::make()
                ->title($exception->getMessage())
                ->danger()
                ->send();
        }
    }

    /**
     * @param  list<string>  $orderedEncryptedIds
     */
    public function reorderPinned(array $orderedEncryptedIds): void
    {
        $therapistUserId = (int) auth()->id();
        $patientRepository = app(PatientRepository::class);

        try {
            $orderedIds = [];
            foreach ($orderedEncryptedIds as $encryptedId) {
                $patientId = EncryptedId::decode((string) $encryptedId);
                $patient = $patientRepository->findForTherapist($patientId, $therapistUserId);

                if ($patient === null) {
                    throw (new ModelNotFoundException)->setModel(Patient::class, [$patientId]);
                }

                $this->authorize('update', $patient);
                $orderedIds[] = $patientId;
            }

            app(ReorderPinnedPatientsAction::class)->execute(new ReorderPinnedPatientsData(
                therapistUserId: $therapistUserId,
                orderedPatientIds: $orderedIds,
            ));

            $this->skipRender();
        } catch (InvalidPinnedPatientOrderException $exception) {
            Notification::make()
                ->title($exception->getMessage())
                ->danger()
                ->send();
        } catch (\Throwable $exception) {
            report($exception);
            Notification::make()
                ->title('Could not save pinned order. Refreshing the list.')
                ->danger()
                ->send();
        }
    }

    public function getTitle(): string
    {
        return 'Patients';
    }

    public function getHeading(): string|Htmlable|null
    {
        return null;
    }

    public function getSubheading(): string|Htmlable|null
    {
        return null;
    }
}
