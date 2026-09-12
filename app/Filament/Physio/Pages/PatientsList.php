<?php

declare(strict_types=1);

namespace App\Filament\Physio\Pages;

use App\Core\Support\EncryptedId;
use App\Domains\Patients\Actions\Patient\CheckPatientPhoneDuplicateAction;
use App\Domains\Patients\Actions\Patient\CreatePatientAction;
use App\Domains\Patients\Actions\Patient\PinPatientAction;
use App\Domains\Patients\Actions\Patient\ReorderPinnedPatientsAction;
use App\Domains\Patients\Actions\Patient\UnpinPatientAction;
use App\Domains\Patients\DTO\Patient\CheckPatientPhoneDuplicateData;
use App\Domains\Patients\DTO\Patient\CreatePatientData;
use App\Domains\Patients\DTO\Patient\PinPatientData;
use App\Domains\Patients\DTO\Patient\ReorderPinnedPatientsData;
use App\Domains\Patients\DTO\Patient\UnpinPatientData;
use App\Domains\Patients\Enums\PatientPhoneDuplicateAudience;
use App\Domains\Patients\Exceptions\PatientContactRequiredException;
use App\Domains\Patients\Exceptions\InvalidPinnedPatientOrderException;
use App\Domains\Patients\Exceptions\PatientLimitExceededException;
use App\Domains\Patients\Exceptions\PatientPinLimitExceededException;
use App\Domains\Patients\Exceptions\PatientPracticeSettingRequiredException;
use App\Domains\Patients\DTO\Patient\PhysioPatientListFilterData;
use App\Domains\Patients\Interface\Repositories\IPatientRepository;
use App\Domains\Patients\Interface\Services\IPhysioPatientListService;
use App\Domains\Patients\Interface\Services\IPatientSearchService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Repositories\PatientRepository;
use App\Domains\Patients\Support\PatientPinOrder;
use App\Domains\Patients\Support\PatientPracticeSettingGuard;
use App\Domains\Patients\Support\PhoneE164Normalizer;
use App\Domains\Patients\Support\PhoneNumberRules;
use App\Domains\PatientPortal\Enums\TherapistPortalStatus;
use App\Domains\PatientPortal\Support\TherapistPortalStatusResolver;
use App\Domains\Users\Support\PersonNameRules;
use App\Domains\Users\Support\UserCredentialGuard;
use App\Filament\Concerns\DeduplicatesDeferredFilterApply;
use App\Filament\Concerns\LogsFilterApplyDebug;
use App\Filament\Physio\Concerns\RequiresActiveTherapistSubscription;
use App\Filament\Physio\Patients\Pages\PatientProfile;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Pagination\Cursor;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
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
     * Allowed guardian relationship values for the Add Patient modal.
     *
     * @var list<string>
     */
    private const GUARDIAN_RELATIONSHIPS = [
        'mother',
        'father',
        'legal guardian',
        'grandparent',
        'sibling',
        'other',
    ];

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

    protected IPhysioPatientListService $physioPatientListService;

    protected TherapistPortalStatusResolver $therapistPortalStatusResolver;

    public function boot(
        IPhysioPatientListService $physioPatientListService,
        TherapistPortalStatusResolver $therapistPortalStatusResolver,
    ): void
    {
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

    // ---------------------------------------------------------------
    // Add Patient modal — completely independent from the table filter
    // above. The modal owns its own state, its own search action, and
    // its own three terminal states (results / toomany / notfound). It
    // must never read or write $search.
    //
    // Visibility is owned ENTIRELY by Alpine on the blade
    // (`createModalOpen`). There is no Livewire boolean mirror — the
    // previous `$showAddModal` flag was a dual source of truth that
    // could desync with Alpine, and Livewire round-trips just to flip
    // a UI boolean were a wasted request on every modal open/close.
    // Server-side success paths fire the `close-add-patient-modal`
    // browser event; the page-level `x-on:close-add-patient-modal.window`
    // listener flips `createModalOpen` back to false.
    // ---------------------------------------------------------------

    public string $addForm_phone = '';

    public string $addForm_firstName = '';

    public string $addForm_lastName = '';

    public string $addForm_middleName = '';

    public string $addForm_dob = '';

    public string $addForm_gender = '';

    public string $addForm_email = '';

    public bool $addForm_hasGuardian = false;

    public bool $addForm_isClinicPatient = false;

    public bool $addForm_isPrivatePatient = false;

    public string $addForm_guardianFirstName = '';

    public string $addForm_guardianLastName = '';

    public string $addForm_guardianPhone = '';

    public string $addForm_guardianRelationship = '';

    /**
     * Terminal state of the modal's search attempt.
     *
     *  - 'idle'     → form open, search not yet executed (or reset)
     *  - 'results'  → 1–20 candidate matches; therapist picks the
     *                 correct row from the scrollable list (each card
     *                 carries its own 'already_mine' flag, so the old
     *                 single-result 'found'/'mine' split is gone)
     *  - 'toomany'  → > 20 candidate matches; UI asks the therapist
     *                 to narrow the search rather than truncate
     *                 silently and risk hiding the correct row
     *  - 'notfound' → 0 matches; "Create new patient" branch enabled
     */
    public string $searchState = 'idle';

    /**
     * Display payload for the result list — array of plain arrays so
     * Livewire can safely serialize it into the JS snapshot. NEVER
     * store Eloquent collections or model instances here; they leak
     * relations and casts into the wire payload.
     *
     * Capped at 20 entries by searchPatient(); anything over that
     * trips the 'toomany' branch and resets this to an empty array.
     *
     * @var list<array{
     *     encrypted_user_id: string,
     *     full_name: string,
     *     initials: string,
     *     phone: ?string,
     *     email: ?string,
     *     dob: ?string,
     *     already_mine: bool,
     *     profile_url: ?string,
     * }>
     */
    public array $searchResults = [];

    /**
     * Flips true when the candidate set exceeded 20 rows. Drives the
     * 'toomany' warning card in the modal. Reset by every search and
     * by resetAddModal().
     */
    public bool $tooManyResults = false;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-users';

    protected static ?string $navigationLabel = 'Patients';

    protected static ?int $navigationSort = 15;

    protected static string|\UnitEnum|null $navigationGroup = 'Clinical';

    protected static ?string $slug = 'patients';

    protected string $view = 'filament.physio.pages.patients';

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

        if ($property === 'addForm_phone') {
            $this->clearContactDetailsRequiredErrorWhenPhoneValid();
        }

        if (in_array($property, ['addForm_isClinicPatient', 'addForm_isPrivatePatient'], true)
            && PatientPracticeSettingGuard::hasAny(
                $this->addForm_isClinicPatient,
                $this->addForm_isPrivatePatient,
            )) {
            $this->resetErrorBag(['addForm_isClinicPatient', 'addForm_isPrivatePatient']);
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
        $patient = app(IPatientRepository::class)->findForTherapist(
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
        $patientRepository = app(IPatientRepository::class);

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

    // ---------------------------------------------------------------
    // Add Patient modal — open / close / reset
    //
    // Modal visibility is owned ENTIRELY by Alpine on the blade
    // (`createModalOpen`). The Livewire methods below own only the
    // server-side concerns:
    //
    //  - `openAddModal()` resets every modal field so the next open
    //    paints a clean form. Tests call it as a setup hook; the
    //    blade does not need to call it because the Alpine
    //    `createModalOpen = true` toggle is instant and the form is
    //    already in the DOM with its default values.
    //
    //  - `closeAddModal()` resets state and dispatches the
    //    `close-add-patient-modal` browser event so any open instance
    //    of the Alpine-controlled modal flips back to closed. Used
    //    by every server-side success path (addExistingPatient,
    //    createNewPatient) and by tests.
    //
    //  - `resetAddModal()` is the shared `wire-reset-method` for the
    //    <x-form-modal> close handlers (X button, Cancel, Escape,
    //    backdrop). Wipes form state without touching visibility —
    //    Alpine already handled the close side on the same click.
    // ---------------------------------------------------------------

    public function openAddModal(): void
    {
        $this->resetAddModal();
    }

    public function closeAddModal(): void
    {
        $this->resetAddModal();
        $this->dispatch('close-add-patient-modal');
    }

    /**
     * Public reset hook used by the shared form-modal component as
     * its `wire-reset-method`. Wipes every modal field, resets the
     * search state machine to 'idle', and drops any stale validation
     * errors so the next open shows a clean form.
     *
     * Public (not private) because the Alpine close handlers in
     * `<x-form-modal>` call it as `$wire.resetAddModal()`.
     */
    public function resetAddModal(): void
    {
        $this->addForm_phone = '';
        $this->addForm_firstName = '';
        $this->addForm_lastName = '';
        $this->addForm_middleName = '';
        $this->addForm_dob = '';
        $this->addForm_gender = '';
        $this->addForm_email = '';
        $this->addForm_hasGuardian = false;
        $this->addForm_isClinicPatient = false;
        $this->addForm_isPrivatePatient = false;
        $this->addForm_guardianFirstName = '';
        $this->addForm_guardianLastName = '';
        $this->addForm_guardianPhone = '';
        $this->addForm_guardianRelationship = '';
        $this->searchState = 'idle';
        $this->searchResults = [];
        $this->tooManyResults = false;
        $this->resetErrorBag();
        $this->resetValidation();
    }

    public function updatedAddFormHasGuardian(bool $value): void
    {
        if ($value) {
            return;
        }

        $this->addForm_guardianFirstName = '';
        $this->addForm_guardianLastName = '';
        $this->addForm_guardianPhone = '';
        $this->addForm_guardianRelationship = '';
    }

    /**
     * Escape hatch from the 'results' branch into the 'notfound'
     * branch — i.e. the therapist scanned the result list, did not
     * recognise any of the matched users as their patient, and wants
     * to create a brand-new record using the same form values they
     * already typed.
     *
     * Without this, a legitimate near-miss (same first name as some
     * unrelated existing user) would force the therapist to clear
     * the form, re-enter the same data, and pray the second search
     * returns zero rows. The form values stay untouched on purpose;
     * createNewPatient() reads them straight off the component.
     */
    public function forceCreateState(): void
    {
        $this->searchState = 'notfound';
        $this->searchResults = [];
    }

    /**
     * Modal search action.
     *
     * Inputs are individually optional, but the form must yield at
     * least TWO eligible identifying values before the search fires.
     * Eligible: phone (≥ 4 digits), first name, last name, DOB,
     * email. Middle name and gender are NOT eligible — neither is
     * unique enough on its own. The guard blocks single-field
     * submissions so the therapist never fans out a per-user PHP
     * loop on a one-token query.
     *
     * Multi-match flow (returns up to 20 cards):
     *
     *  Candidate set: every users row that has at least one patients
     *  row anywhere in the system, regardless of therapist. The User
     *  model exposes `patient` (HasOne) — singular, because the legacy
     *  HasOne predates the per-therapist split. whereHas only needs
     *  to know "at least one patients row exists for this user_id",
     *  so a HasOne or a HasMany on the same FK produces the same
     *  EXISTS subquery. If that relationship ever returns zero (e.g.
     *  a future schema tweak unhooks the FK), the fallback below
     *  loads the candidate user_ids directly from the patients table
     *  so the search keeps working while a developer investigates.
     *
     *  Filter: each candidate is scored against the supplied fields
     *  with case-insensitive substring matching (phone normalised to
     *  digits-only, both directions, to absorb formatting variants).
     *  A candidate appears in the result list when it matches at
     *  least one criterion. Each card carries a precomputed
     *  `already_mine` flag so the blade does not have to re-query.
     *
     *  Outcomes:
     *  - 0 matches  → searchState = 'notfound' (create-new branch)
     *  - 1–20 cards → searchState = 'results' (scored, best first)
     *  - 21+ cards  → searchState = 'toomany' (asks for narrower
     *                 input; results array is cleared because no
     *                 truncated subset would be honest here — the
     *                 correct row might be the one we cut off)
     */
    public function searchPatient(?array $formPayload = null): void
    {
        $this->hydrateAddPatientFormFromPayload($formPayload);
        $this->normalizeAddFormPhonesForValidation();

        // Phone is optional — the therapist may register a patient
        // with only name (+ optional DOB) at the first encounter. The
        // validate() call only fences format/length on whatever WAS
        // supplied; the "did the user enter ANYTHING usable" rule is
        // enforced by the explicit guard below.
        $this->validate([
            'addForm_phone' => ['nullable', 'string', 'min:4'],
            'addForm_firstName' => ['nullable', 'string', 'max:100'],
            'addForm_lastName' => ['nullable', 'string', 'max:100'],
            'addForm_isClinicPatient' => ['boolean'],
            'addForm_isPrivatePatient' => ['boolean'],
        ], [
            'addForm_phone.min' => 'Enter at least 4 digits of phone number to search.',
            'addForm_firstName.max' => 'First name must not exceed 100 characters.',
            'addForm_lastName.max' => 'Last name must not exceed 100 characters.',
        ]);

        // Field-count guard. Phone alone is sufficient (it is unique
        // system-wide), so a ≥ 4-digit phone bypasses the two-field
        // minimum. All other single-field searches are still rejected —
        // a name, DOB, or email alone fans out too broadly and could
        // hide the correct row behind the 20-card cap. Middle name and
        // gender are intentionally excluded from the eligible set.
        $phoneDigits = strlen((string) preg_replace('/\D+/', '', $this->addForm_phone));
        $phoneAlone  = ! blank($this->addForm_phone) && $phoneDigits >= 4;

        if (! $phoneAlone) {
            $filledFields = collect([
                'firstName' => ! blank($this->addForm_firstName),
                'lastName'  => ! blank($this->addForm_lastName),
                'dob'       => ! blank($this->addForm_dob),
                'email'     => ! blank($this->addForm_email),
            ])->filter()->count();

            // Allow phone + one other field, or two non-phone fields.
            $totalFields = ($phoneDigits >= 4 ? 1 : 0) + $filledFields;

            if ($totalFields < 2) {
                $this->addError(
                    'addForm_phone',
                    'Enter a phone number, or fill in at least 2 other fields (name, date of birth, or email) to search.',
                );

                return;
            }
        }

        if (! $this->assertAddFormPracticeSettingSelected()) {
            return;
        }

        // All search rules (candidate set, score, 20-row cap,
        // result-payload construction) live in PatientSearchService.
        // This page stays a thin coordinator — read the docblock on
        // the service for the full business contract.
        $result = app(IPatientSearchService::class)->search(
            criteria: [
                'phone' => $this->addForm_phone,
                'firstName' => $this->addForm_firstName,
                'lastName' => $this->addForm_lastName,
                'dob' => $this->addForm_dob,
                'email' => $this->addForm_email,
            ],
            therapistUserId: (int) (auth()->id() ?? 0),
        );

        $this->searchState = $result['state'];
        $this->searchResults = $result['results'];
        $this->tooManyResults = $result['too_many'];
    }

    /**
     * Result card → link an already-in-system user to this therapist.
     *
     * Called from the blade as `wire:click="addExistingPatient('…')"`
     * with the per-card encrypted user id. The id is the only state
     * exchanged across the wire, which means a stale click after
     * "Search again" cannot fire against the wrong row — the click
     * carries its own target.
     *
     * Tamper safety comes from EncryptedId: the encoded value is
     * signed with APP_KEY, so the therapist can replay an id they
     * legitimately saw in their own search results, but cannot
     * fabricate one for an unrelated user without forging a valid
     * ciphertext. Decoding a tampered value aborts at the helper
     * level. Defence-in-depth via the create policy is still
     * applied below.
     */
    public function addExistingPatient(string $encryptedUserId): void
    {
        $this->authorize('link', Patient::class);

        $userId = EncryptedId::decode($encryptedUserId);
        $therapistUserId = (int) (auth()->id() ?? 0);

        // Identity fields are ignored by the service on the linking
        // path (PatientService::createForTherapist looks them up from
        // the existing users row) — they are filled here only to
        // satisfy the DTO's non-null string types.
        $existingUser = app(IPatientSearchService::class)->findUserById($userId);

        if ($existingUser === null) {
            throw (new ModelNotFoundException)->setModel(\App\Domains\Users\Models\User::class, [$userId]);
        }

        if (! $this->assertAddFormPracticeSettingSelected()) {
            return;
        }

        $data = new CreatePatientData(
            therapistUserId: (int) auth()->id(),
            firstName: (string) ($existingUser->first_name ?? 'Existing'),
            middleName: $existingUser->middle_name !== null ? (string) $existingUser->middle_name : null,
            lastName: (string) ($existingUser->last_name ?? 'User'),
            dateOfBirth: $existingUser->date_of_birth?->format('Y-m-d') ?? '1990-01-01',
            gender: (string) ($existingUser->gender ?? 'male'),
            phone: (string) ($existingUser->phone ?? $this->addForm_phone),
            email: $existingUser->email !== null ? (string) $existingUser->email : null,
            isClinicPatient: $this->addForm_isClinicPatient,
            isPrivatePatient: $this->addForm_isPrivatePatient,
        );

        try {
            $patient = app(CreatePatientAction::class)->execute(
                $data,
                $therapistUserId > 0 ? $therapistUserId : null,
                $userId,
            );
        } catch (PatientPracticeSettingRequiredException $exception) {
            $this->addError('addForm_isClinicPatient', $exception->getMessage());

            return;
        } catch (PatientLimitExceededException $exception) {
            Notification::make()
                ->title('Patient limit reached')
                ->body($exception->getMessage())
                ->danger()
                ->send();

            return;
        }

        $this->closeAddModal();

        Notification::make()
            ->title('Patient added to your list')
            ->success()
            ->send();

        $this->redirect(
            PatientProfile::getUrl(
                ['patient_id' => EncryptedId::encode((int) $patient->id)],
                panel: 'physio',
            ),
        );
    }

    /**
     * "Create new patient" branch — runs only after a search returned
     * 'notfound' (or after the therapist explicitly forced that state
     * from the results list via forceCreateState()). The form values
     * entered for the search are reused directly as the new patient's
     * identity. Uniqueness checks are intentionally NOT re-run: the
     * preceding searchPatient() already confirmed no user exists with
     * this phone, and the (user_id, therapist_id) unique constraint
     * in the service layer is the authoritative duplicate-link guard.
     *
     * Required fields: first/last name, phone (unless a complete guardian set).
     * Date of birth, gender, email, middle name, and practice setting are optional;
     * practice setting defaults to clinic when neither checkbox is selected.
     */
    public function createNewPatient(?array $formPayload = null): void
    {
        if ($this->searchState !== 'notfound') {
            return;
        }

        $this->authorize('create', Patient::class);

        $this->hydrateAddPatientFormFromPayload($formPayload);
        $this->syncGuardianFieldsWithCheckbox();
        $this->normalizeAddFormPhonesForValidation();

        if (! blank($this->addForm_phone)) {
            if ($this->checkPhoneDuplicate(forDirectCreate: false)) {
                return;
            }
        }

        $this->validateAddPatientCreation();

        $therapistUserId = (int) (auth()->id() ?? 0);

        try {
            $patient = app(CreatePatientAction::class)->execute(
                $this->buildCreatePatientData((int) auth()->id()),
                $therapistUserId > 0 ? $therapistUserId : null,
                null,
            );
        } catch (PatientPracticeSettingRequiredException $exception) {
            $this->addError('addForm_isClinicPatient', $exception->getMessage());

            return;
        } catch (PatientContactRequiredException) {
            $this->addError(
                'addForm_phone',
                'Add the patient\'s phone number, or check Guardian and fill in their contact details.',
            );

            Notification::make()
                ->title('Contact details required')
                ->body('Add the patient\'s phone number, or check Guardian and fill in their contact details.')
                ->danger()
                ->send();

            return;
        } catch (PatientLimitExceededException $exception) {
            Notification::make()
                ->title('Patient limit reached')
                ->body($exception->getMessage())
                ->danger()
                ->send();

            return;
        } catch (\RuntimeException $exception) {
            if ($this->mapCreatePatientRuntimeException($exception)) {
                return;
            }

            throw $exception;
        }

        // Belt-and-braces invalidation of the system-wide patient-user
        // list cache. The authoritative invalidation lives at the
        // service layer (PatientService::createForTherapist forgets the
        // same key after the transaction commits), but explicitly
        // forgetting it here too costs one Redis DEL and guarantees
        // that even if a future refactor inadvertently removes the
        // service-level forget, the very next Add Patient search by
        // ANY therapist on this page still observes the new row
        // instead of waiting out the 2 min TTL.
        Cache::forget(PatientRepository::PATIENT_USER_LIST_KEY);

        $this->closeAddModal();

        Notification::make()
            ->title('Patient created')
            ->success()
            ->send();

        $this->redirect(
            PatientProfile::getUrl(
                ['patient_id' => EncryptedId::encode((int) $patient->id)],
                panel: 'physio',
            ),
        );
    }

    public function createPatientDirectly(?array $formPayload = null): void
    {
        $this->authorize('create', Patient::class);

        $this->hydrateAddPatientFormFromPayload($formPayload);
        $this->syncGuardianFieldsWithCheckbox();
        $this->normalizeAddFormPhonesForValidation();

        if (! blank($this->addForm_phone)) {
            if ($this->checkPhoneDuplicate(forDirectCreate: true)) {
                return;
            }
        }

        $this->validateAddPatientCreation();

        $therapistUserId = (int) (auth()->id() ?? 0);

        try {
            $patient = app(CreatePatientAction::class)->execute(
                $this->buildCreatePatientData((int) auth()->id()),
                $therapistUserId > 0 ? $therapistUserId : null,
                null,
            );
        } catch (PatientPracticeSettingRequiredException $exception) {
            $this->addError('addForm_isClinicPatient', $exception->getMessage());

            return;
        } catch (PatientContactRequiredException) {
            $this->addError(
                'addForm_phone',
                'Add the patient\'s phone number, or check Guardian and fill in their contact details.',
            );

            Notification::make()
                ->title('Contact details required')
                ->body('Add the patient\'s phone number, or check Guardian and fill in their contact details.')
                ->danger()
                ->send();

            return;
        } catch (PatientLimitExceededException $exception) {
            Notification::make()
                ->title('Patient limit reached')
                ->body($exception->getMessage())
                ->danger()
                ->send();

            return;
        } catch (\RuntimeException $exception) {
            if ($this->mapCreatePatientRuntimeException($exception)) {
                return;
            }

            throw $exception;
        }

        Cache::forget(PatientRepository::PATIENT_USER_LIST_KEY);

        $this->closeAddModal();

        Notification::make()
            ->title('Patient created')
            ->success()
            ->send();

        $this->redirect(
            PatientProfile::getUrl(
                ['patient_id' => EncryptedId::encode((int) $patient->id)],
                panel: 'physio',
            ),
        );
    }

    private function checkPhoneDuplicate(bool $forDirectCreate): bool
    {
        $result = app(CheckPatientPhoneDuplicateAction::class)->execute(
            new CheckPatientPhoneDuplicateData(
                phone: (string) $this->addForm_phone,
                forDirectCreate: $forDirectCreate,
                audience: PatientPhoneDuplicateAudience::Physio,
                therapistUserId: (int) (auth()->id() ?? 0),
            ),
        );

        if (! $result->blocked) {
            return false;
        }

        if ($result->shouldForgetPatientUserListCache) {
            Cache::forget(PatientRepository::PATIENT_USER_LIST_KEY);
        }

        $this->addError($result->errorField, $result->message);

        if ($result->shouldResetSearchState) {
            $this->searchState = 'idle';
            $this->searchResults = [];
        }

        return true;
    }

    private function validateAddPatientCreation(): void
    {
        try {
            $this->validate(
                $this->addPatientCreationValidationRules(),
                $this->addPatientCreationValidationMessages(),
            );
        } catch (ValidationException $exception) {
            $message = collect($exception->errors())->flatten()->first();

            if (is_string($message) && $message !== '') {
                Notification::make()
                    ->title('Could not create patient')
                    ->body($message)
                    ->danger()
                    ->send();
            }

            throw $exception;
        }
    }

    /**
     * @return array<string, list<\Illuminate\Contracts\Validation\ValidationRule|string>>
     */
    private function addPatientCreationValidationRules(): array
    {
        $rules = [
            'addForm_phone' => $this->addForm_hasGuardian
                ? PhoneNumberRules::optional()
                : PhoneNumberRules::required(),
            'addForm_firstName' => PersonNameRules::required(),
            'addForm_lastName' => PersonNameRules::required(),
            'addForm_middleName' => PersonNameRules::optional(),
            'addForm_dob' => [
                'nullable',
                Rule::when(filled($this->addForm_dob), ['date', 'before:today', 'after:1900-01-01']),
            ],
            'addForm_gender' => [
                'nullable',
                Rule::when(filled($this->addForm_gender), ['string', 'in:male,female']),
            ],
            'addForm_email' => ['nullable', 'email', 'max:255', UserCredentialGuard::uniqueEmailRule()],
            'addForm_isClinicPatient' => ['boolean'],
            'addForm_isPrivatePatient' => ['boolean'],
        ];

        if ($this->addForm_hasGuardian) {
            $rules['addForm_guardianFirstName'] = PersonNameRules::required();
            $rules['addForm_guardianLastName'] = PersonNameRules::required();
            $rules['addForm_guardianPhone'] = PhoneNumberRules::required();
            $rules['addForm_guardianRelationship'] = ['required', 'string', Rule::in(self::GUARDIAN_RELATIONSHIPS)];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    private function addPatientCreationValidationMessages(): array
    {
        return [
            'addForm_phone.required' => 'Phone number is required.',
            'addForm_phone.regex' => PhoneNumberRules::invalidMessage(),
            'addForm_firstName.required' => 'First name is required.',
            'addForm_firstName.regex' => 'First name must start with a letter and may only contain letters, digits, spaces, apostrophes, hyphens, and periods.',
            'addForm_lastName.required' => 'Last name is required.',
            'addForm_lastName.regex' => 'Last name must start with a letter and may only contain letters, digits, spaces, apostrophes, hyphens, and periods.',
            'addForm_middleName.regex' => 'Middle name must start with a letter and may only contain letters, digits, spaces, apostrophes, hyphens, and periods.',
            'addForm_dob.before' => 'Date of birth must be in the past.',
            'addForm_dob.after' => 'Date of birth must be after 1900-01-01.',
            'addForm_gender.in' => 'Gender must be either male or female.',
            'addForm_email.email' => 'Please enter a valid email address.',
            'addForm_email.unique' => 'This email address is already registered.',
            'addForm_guardianFirstName.required' => 'Guardian first name is required.',
            'addForm_guardianFirstName.regex' => 'Guardian first name must start with a letter and may only contain letters, digits, spaces, apostrophes, hyphens, and periods.',
            'addForm_guardianLastName.required' => 'Guardian last name is required.',
            'addForm_guardianLastName.regex' => 'Guardian last name must start with a letter and may only contain letters, digits, spaces, apostrophes, hyphens, and periods.',
            'addForm_guardianPhone.required' => 'Guardian phone is required.',
            'addForm_guardianPhone.regex' => PhoneNumberRules::invalidMessage(),
            'addForm_guardianRelationship.required' => 'Guardian relationship is required.',
            'addForm_guardianRelationship.in' => 'Please select a valid guardian relationship.',
        ];
    }

    private function buildCreatePatientData(int $therapistUserId): CreatePatientData
    {
        $email = trim($this->addForm_email);
        $middleName = trim($this->addForm_middleName);
        $phone = trim($this->addForm_phone);
        $dob = trim($this->addForm_dob);
        $gender = trim($this->addForm_gender);

        $isClinicPatient = $this->addForm_isClinicPatient;
        $isPrivatePatient = $this->addForm_isPrivatePatient;

        if (! $isClinicPatient && ! $isPrivatePatient) {
            $isClinicPatient = true;
        }

        $guardianFirstName = null;
        $guardianLastName = null;
        $guardianPhone = null;
        $guardianRelationship = null;

        if ($this->addForm_hasGuardian) {
            $guardianFirstName = trim($this->addForm_guardianFirstName);
            $guardianLastName = trim($this->addForm_guardianLastName);
            $guardianPhone = trim($this->addForm_guardianPhone);
            $guardianRelationship = trim($this->addForm_guardianRelationship);
        }

        return new CreatePatientData(
            therapistUserId: $therapistUserId,
            firstName: trim($this->addForm_firstName),
            middleName: $middleName !== '' ? $middleName : null,
            lastName: trim($this->addForm_lastName),
            dateOfBirth: $dob,
            gender: $gender,
            phone: $phone !== '' ? $phone : null,
            email: $email !== '' ? $email : null,
            guardianFirstName: $guardianFirstName,
            guardianLastName: $guardianLastName,
            guardianPhone: $guardianPhone,
            guardianRelationship: $guardianRelationship,
            isClinicPatient: $isClinicPatient,
            isPrivatePatient: $isPrivatePatient,
        );
    }

    private function assertAddFormPracticeSettingSelected(): bool
    {
        if (PatientPracticeSettingGuard::hasAny(
            $this->addForm_isClinicPatient,
            $this->addForm_isPrivatePatient,
        )) {
            return true;
        }

        $this->addError(
            'addForm_isClinicPatient',
            PatientPracticeSettingGuard::requiredMessage(),
        );

        return false;
    }

    /**
     * @param  array<string, mixed>|null  $formPayload
     */
    private function hydrateAddPatientFormFromPayload(?array $formPayload): void
    {
        if ($formPayload === null) {
            return;
        }

        // Prefer a usable payload phone. When the payload phone is empty
        // (common after Livewire morph wipes the hidden E.164 input) but
        // Alpine already synced a complete number into Livewire via
        // wire.set, keep the existing Livewire value instead of wiping it.
        $payloadPhone = trim((string) ($formPayload['phone'] ?? ''));

        if ($payloadPhone !== '') {
            $this->addForm_phone = $payloadPhone;
        } elseif (trim($this->addForm_phone) === '') {
            $this->addForm_phone = '';
        }

        $this->addForm_firstName = (string) ($formPayload['firstName'] ?? '');
        $this->addForm_lastName = (string) ($formPayload['lastName'] ?? '');
        $this->addForm_middleName = (string) ($formPayload['middleName'] ?? '');
        $this->addForm_dob = (string) ($formPayload['dob'] ?? '');
        $this->addForm_gender = (string) ($formPayload['gender'] ?? '');
        $this->addForm_email = (string) ($formPayload['email'] ?? '');
        $this->addForm_hasGuardian = (bool) ($formPayload['hasGuardian'] ?? false);

        if (array_key_exists('isClinicPatient', $formPayload)) {
            $this->addForm_isClinicPatient = (bool) $formPayload['isClinicPatient'];
        }

        if (array_key_exists('isPrivatePatient', $formPayload)) {
            $this->addForm_isPrivatePatient = (bool) $formPayload['isPrivatePatient'];
        }

        $payloadGuardianPhone = trim((string) ($formPayload['guardianPhone'] ?? ''));

        if ($payloadGuardianPhone !== '') {
            $this->addForm_guardianPhone = $payloadGuardianPhone;
        } elseif (trim($this->addForm_guardianPhone) === '') {
            $this->addForm_guardianPhone = '';
        }

        $this->addForm_guardianFirstName = (string) ($formPayload['guardianFirstName'] ?? '');
        $this->addForm_guardianLastName = (string) ($formPayload['guardianLastName'] ?? '');
        $this->addForm_guardianRelationship = (string) ($formPayload['guardianRelationship'] ?? '');
    }

    private function clearContactDetailsRequiredErrorWhenPhoneValid(): void
    {
        $normalized = app(PhoneE164Normalizer::class)->formatOrBlank($this->addForm_phone) ?? '';

        if ($normalized === '' || ! PhoneNumberRules::isValid($normalized)) {
            return;
        }

        $this->addForm_phone = $normalized;
        $this->resetValidation('addForm_phone');
    }
    private function syncGuardianFieldsWithCheckbox(): void
    {
        if ($this->addForm_hasGuardian) {
            return;
        }

        $this->addForm_guardianFirstName = '';
        $this->addForm_guardianLastName = '';
        $this->addForm_guardianPhone = '';
        $this->addForm_guardianRelationship = '';
    }

    private function normalizeAddFormPhonesForValidation(): void
    {
        $normalizer = app(PhoneE164Normalizer::class);

        $this->addForm_phone = $normalizer->formatOrBlank($this->addForm_phone) ?? '';

        if ($this->addForm_hasGuardian) {
            $this->addForm_guardianPhone = $normalizer->format($this->addForm_guardianPhone) ?? '';
        }
    }

    private function mapCreatePatientRuntimeException(\RuntimeException $exception): bool
    {
        $message = $exception->getMessage();

        if ($message === 'This email address is already registered.') {
            $this->addError('addForm_email', 'This email address is already registered.');

            Notification::make()
                ->title('Email already registered')
                ->body('This email address is already registered.')
                ->danger()
                ->send();

            return true;
        }

        if ($message === 'This phone number is already registered.') {
            $this->addError('addForm_phone', 'This phone number is already registered.');
            $this->searchState = 'idle';
            $this->searchResults = [];

            Notification::make()
                ->title('Phone already registered')
                ->body('A patient with this phone number already exists in the system. Please search again and select them from the results.')
                ->danger()
                ->send();

            return true;
        }

        return false;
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
