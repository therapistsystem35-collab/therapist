<?php

declare(strict_types=1);

namespace App\Filament\Physio\Pages;

use App\Core\Support\EncryptedId;
use App\Domains\Patients\Actions\Patient\CreatePatientAction;
use App\Domains\Patients\DTO\Patient\CreatePatientData;
use App\Domains\Patients\Interface\Repositories\IPatientRepository;
use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Patients\Pages\PatientProfile;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Pagination\Cursor;
use Illuminate\Pagination\CursorPaginator;
use Livewire\Attributes\Url;

class PatientsList extends Page
{
    /**
     * Page size for the patient list. Centralised so the cursor query,
     * the count query, the NB offset calculation, and any future page
     * link generator all agree on the same value. If this changes you
     * also want to revisit the count query cost — at very high page
     * sizes the COUNT(*) becomes a wider scan.
     */
    private const PER_PAGE = 20;

    /**
     * URL-tracked so filter state survives a hard reload and can be
     * shared as a link. `as` keeps the query-string key short. The
     * cursor is intentionally NOT URL-tracked (see $cursor below).
     *
     * IMPORTANT: this `$search` drives the THIS-THERAPIST table filter
     * only. It NEVER triggers the Add Patient modal or any system-wide
     * user search — those live exclusively in the modal below.
     */
    #[Url(as: 'q', history: false, keep: false)]
    public string $search = '';

    /**
     * Tri-state status filter for the patient list, URL-tracked for
     * the same reason as $search.
     *
     *  - null       → show every patient (default)
     *  - 'active'   → only patients with `is_active = true`
     *  - 'inactive' → only patients with `is_active = false`
     */
    #[Url(as: 'status', history: false, keep: false)]
    public ?string $statusFilter = null;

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
    // ---------------------------------------------------------------

    public bool $showAddModal = false;

    public string $addForm_phone = '';

    public string $addForm_firstName = '';

    public string $addForm_lastName = '';

    public string $addForm_middleName = '';

    public string $addForm_dob = '';

    public string $addForm_gender = '';

    public string $addForm_email = '';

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

    /**
     * Reserved — used by the legacy single-result flow to carry the
     * encrypted matched user id between searchPatient() and
     * addExistingPatient(). The multi-result flow now passes that id
     * as a method argument from the blade button, so this property is
     * currently unset on every code path. Kept on the snapshot for
     * compatibility with anything that may still read it.
     */
    public ?string $foundUserId = null;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-users';

    protected static ?string $navigationLabel = 'Patients';

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'patients';

    protected string $view = 'filament.physio.pages.patients';

    public function mount(): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        $this->authorize('viewAny', Patient::class);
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
        $therapistProfileId = (int) (auth()->user()?->therapistProfile?->id ?? 0);

        if ($therapistProfileId === 0) {
            return new CursorPaginator(collect(), self::PER_PAGE);
        }

        $cursorObject = $this->cursor !== null && $this->cursor !== ''
            ? Cursor::fromEncoded($this->cursor)
            : null;

        return app(IPatientRepository::class)->listForTherapist(
            therapistProfileId: $therapistProfileId,
            search: $this->effectiveSearchTerm(),
            status: $this->statusFilter,
            perPage: self::PER_PAGE,
            cursor: $cursorObject,
        );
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
        $therapistProfileId = (int) (auth()->user()?->therapistProfile?->id ?? 0);

        if ($therapistProfileId === 0) {
            return 0;
        }

        return app(IPatientRepository::class)->countForTherapist(
            therapistProfileId: $therapistProfileId,
            search: $this->effectiveSearchTerm(),
            status: $this->statusFilter,
        );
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
     * Centralised 2-character search guard. Returns the raw term once
     * it is meaningful, null otherwise. Used by both the row query
     * and the count query so they apply identical filters.
     */
    private function effectiveSearchTerm(): ?string
    {
        $raw = trim($this->search);

        return strlen($raw) >= 2 ? $raw : null;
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

    /**
     * Jump back to page one. Used internally on every filter change
     * and exposed publicly for explicit "clear" affordances. Both the
     * keyset cursor and the 1-based page tracker must reset together
     * — leaving currentPage stale would print "Showing 41–60 of 7"
     * on a freshly filtered result.
     */
    public function resetCursor(): void
    {
        $this->cursor = null;
        $this->currentPage = 1;
    }

    /**
     * Filter changed → rewind to page one. Cursor pagination has no
     * concept of "page 2 of the new filter"; the previous cursor
     * keyset is invalid against the new WHERE clauses.
     */
    public function updatedSearch(): void
    {
        $this->cursor = null;
        $this->currentPage = 1;
    }

    /**
     * Same reasoning as updatedSearch — toggling the status pills
     * (All / Active / Inactive) must rewind cursor and page tracker.
     */
    public function updatedStatusFilter(): void
    {
        $this->cursor = null;
        $this->currentPage = 1;
    }

    // ---------------------------------------------------------------
    // Add Patient modal — open / close / reset
    //
    // Modal visibility is owned by Alpine on the blade
    // (`createModalOpen`); the Livewire flag `$showAddModal` is kept
    // for backwards compatibility with feature tests that assert on
    // it via `openAddModal` / `closeAddModal`. The shared
    // <x-form-modal> partial calls `resetAddModal()` from its close
    // handlers (X button, Cancel, Escape, backdrop) — that method
    // wipes form state but does NOT close the modal, since Alpine
    // already does that side of it on the same click. Server-driven
    // closes (after a successful add/create) go through
    // `closeAddModal()` which fires the
    // `close-add-patient-modal` browser event the page-level
    // `x-on:close-add-patient-modal.window` listener flips
    // `createModalOpen` back to false.
    // ---------------------------------------------------------------

    public function openAddModal(): void
    {
        $this->resetAddModal();
        $this->showAddModal = true;
    }

    public function closeAddModal(): void
    {
        $this->resetAddModal();
        $this->showAddModal = false;
        $this->dispatch('close-add-patient-modal');
    }

    /**
     * Public reset hook used by the shared form-modal component as
     * its `wire-reset-method`. Wipes every modal field, resets the
     * search state machine to 'idle', and drops any stale validation
     * errors so the next open shows a clean form.
     *
     * Public (not private) because the Alpine close handlers in
     * `<x-form-modal>` call it as `$wire.resetAddModal()`. Does NOT
     * touch `$showAddModal` — Alpine owns visibility on the blade,
     * and the legacy flag is only flipped by the open/close pair
     * above for test compatibility.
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
        $this->searchState = 'idle';
        $this->searchResults = [];
        $this->tooManyResults = false;
        $this->foundUserId = null;
        $this->resetErrorBag();
        $this->resetValidation();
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
    public function searchPatient(): void
    {
        // Phone is optional — the therapist may register a patient
        // with only name (+ optional DOB) at the first encounter. The
        // validate() call only fences format/length on whatever WAS
        // supplied; the "did the user enter ANYTHING usable" rule is
        // enforced by the explicit guard below, because Laravel's
        // required_without_all is awkward to spell across three keys
        // and would not understand the digit-count nuance.
        $this->validate([
            'addForm_phone' => ['nullable', 'string', 'min:4'],
            'addForm_firstName' => ['nullable', 'string', 'max:100'],
            'addForm_lastName' => ['nullable', 'string', 'max:100'],
        ], [
            'addForm_phone.min' => 'Enter at least 4 digits of phone number to search.',
            'addForm_firstName.max' => 'First name must not exceed 100 characters.',
            'addForm_lastName.max' => 'Last name must not exceed 100 characters.',
        ]);

        $therapistProfileId = (int) (auth()->user()?->therapistProfile?->id ?? 0);

        // Field-count guard.
        //
        // The therapist must provide at least TWO identifying values
        // before the search fires. A single field — even a perfectly
        // formed phone — is too thin a query to be worth fanning out
        // into a per-user PHP loop; the same threshold also stops
        // accidental "open modal, hit Enter" submissions returning
        // misleading match cards built from one weak signal.
        //
        // Eligible fields: phone (≥ 4 digits after normalisation),
        // first name, last name, date of birth, email. Middle name
        // and gender are intentionally excluded — neither is
        // identifying on its own and counting them would let the
        // therapist clear the guard without giving the search any
        // actual lookup material.
        $filledFields = collect([
            'phone' => ! blank($this->addForm_phone)
                && strlen((string) preg_replace('/\D+/', '', $this->addForm_phone)) >= 4,
            'firstName' => ! blank($this->addForm_firstName),
            'lastName' => ! blank($this->addForm_lastName),
            'dob' => ! blank($this->addForm_dob),
            'email' => ! blank($this->addForm_email),
        ])->filter()->count();

        if ($filledFields < 2) {
            $this->addError(
                'addForm_phone',
                'Fill in at least 2 fields (phone, name, date of birth, or email) to search.',
            );

            return;
        }

        $searchPhone = $this->normalizePhone($this->addForm_phone);
        $searchFirst = trim(mb_strtolower($this->addForm_firstName));
        $searchLast = trim(mb_strtolower($this->addForm_lastName));
        $searchDob = trim($this->addForm_dob);
        $searchEmail = trim(mb_strtolower($this->addForm_email));

        // Search-pass gates, distinct from the field-count guard
        // above. $hasPhone needs ≥ 4 digits to avoid matching every
        // stored number on a 3-digit fragment; $hasName needs BOTH
        // first and last set because the "name match" rule is
        // first-AND-last, while single-token name input falls through
        // to a separate first-OR-last partial branch.
        $hasPhone = strlen($searchPhone) >= 4;
        $hasName = $searchFirst !== '' && $searchLast !== '';

        // Delegated to the repository so this entire candidate set can
        // be Redis-cached (2 min TTL, busted on patient creation). The
        // modal needs the full system list because filtering happens
        // in-memory across fuzzy phone/name/DOB/email criteria that
        // SQL cannot express cleanly; pulling all candidates once per
        // 120 s beats the previous N + 1-ish per-search whereHas scan.
        $candidates = app(IPatientRepository::class)->allUsersWithPatients();

        // Filter pass — keep any candidate that matches at least one
        // criterion. The same loop is used both for filtering and as
        // the input to the scoring sort below; we deliberately do not
        // re-load the collection between the two so a 1,000-patient
        // clinic still completes in a single in-memory pass.
        $matches = $candidates->filter(function (User $user) use (
            $searchPhone,
            $searchFirst,
            $searchLast,
            $searchDob,
            $searchEmail,
            $hasPhone,
            $hasName
        ): bool {
            $matchCount = 0;

            if ($hasPhone) {
                $stored = $this->normalizePhone((string) ($user->phone ?? ''));

                if ($stored !== ''
                    && (str_contains($stored, $searchPhone) || str_contains($searchPhone, $stored))
                ) {
                    $matchCount++;
                }
            }

            if ($hasName) {
                $firstOk = str_contains(mb_strtolower((string) ($user->first_name ?? '')), $searchFirst);
                $lastOk = str_contains(mb_strtolower((string) ($user->last_name ?? '')), $searchLast);

                if ($firstOk && $lastOk) {
                    $matchCount++;
                }
            } elseif ($searchFirst !== '') {
                if (str_contains(mb_strtolower((string) ($user->first_name ?? '')), $searchFirst)) {
                    $matchCount++;
                }
            } elseif ($searchLast !== '') {
                if (str_contains(mb_strtolower((string) ($user->last_name ?? '')), $searchLast)) {
                    $matchCount++;
                }
            }

            if ($searchDob !== '' && $user->date_of_birth !== null) {
                if ($user->date_of_birth->format('Y-m-d') === $searchDob) {
                    $matchCount++;
                }
            }

            if ($searchEmail !== '' && $user->email !== null && $user->email !== '') {
                if (str_contains(mb_strtolower((string) $user->email), $searchEmail)) {
                    $matchCount++;
                }
            }

            return $matchCount >= 1;
        });

        // Score pass — exact phone beats partial, full name beats
        // single-token, exact email beats partial. Higher score
        // surfaces first so the most likely candidate is at the top
        // of the scrollable list.
        $matches = $matches->sortByDesc(function (User $user) use (
            $searchPhone,
            $searchFirst,
            $searchLast,
            $searchDob,
            $searchEmail,
            $hasPhone,
            $hasName
        ): int {
            $score = 0;

            if ($hasPhone) {
                $stored = $this->normalizePhone((string) ($user->phone ?? ''));

                if ($stored !== '' && $stored === $searchPhone) {
                    $score += 3;
                } elseif ($stored !== ''
                    && (str_contains($stored, $searchPhone) || str_contains($searchPhone, $stored))
                ) {
                    $score += 2;
                }
            }

            if ($hasName) {
                $firstOk = str_contains(mb_strtolower((string) ($user->first_name ?? '')), $searchFirst);
                $lastOk = str_contains(mb_strtolower((string) ($user->last_name ?? '')), $searchLast);

                if ($firstOk && $lastOk) {
                    $score += 2;
                } elseif ($firstOk || $lastOk) {
                    $score += 1;
                }
            }

            if ($searchDob !== '' && $user->date_of_birth !== null) {
                if ($user->date_of_birth->format('Y-m-d') === $searchDob) {
                    $score += 2;
                }
            }

            if ($searchEmail !== '' && $user->email !== null && $user->email !== '') {
                $email = mb_strtolower((string) $user->email);

                if ($email === $searchEmail) {
                    $score += 2;
                } elseif (str_contains($email, $searchEmail)) {
                    $score += 1;
                }
            }

            return $score;
        })->values();

        $totalFound = $matches->count();

        if ($totalFound > 20) {
            // Truncating silently would risk hiding the correct row
            // (the user the therapist is actually looking for might be
            // match #23). Clear the array and let the UI ask for a
            // narrower query instead.
            $this->searchState = 'toomany';
            $this->searchResults = [];
            $this->tooManyResults = true;

            return;
        }

        if ($totalFound === 0) {
            $this->searchState = 'notfound';
            $this->searchResults = [];
            $this->tooManyResults = false;

            return;
        }

        $this->tooManyResults = false;
        $this->searchState = 'results';

        // `already_mine` is computed once per candidate here, not in
        // the blade — keeping a per-row exists() query out of every
        // re-render keeps the modal cheap when the list is full. The
        // matching patients row (when one exists for this therapist)
        // is fetched in the same query so the result card can render
        // a direct link to that patient's profile without a second
        // round-trip on click.
        $this->searchResults = $matches
            ->take(20)
            ->map(function (User $user) use ($therapistProfileId): array {
                $patientRow = $therapistProfileId > 0
                    ? Patient::query()
                        ->where('user_id', $user->id)
                        ->where('therapist_id', $therapistProfileId)
                        ->first()
                    : null;

                return $this->buildResultPayload($user, $patientRow);
            })
            ->all();
    }

    /**
     * Reduce a phone string to digits only. Used on BOTH sides of the
     * search comparison so any formatting (spaces, dashes, leading 00,
     * country-code "+") never blocks a legitimate match.
     *
     *   "+961 30 521 489"  → "96130521489"
     *   "0096130521489"    → "0096130521489"  (still contains "96130521489")
     *   "30521"            → "30521"          (partial substring match)
     */
    private function normalizePhone(string $phone): string
    {
        return (string) preg_replace('/\D+/', '', $phone);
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
        $this->authorize('create', Patient::class);

        $userId = EncryptedId::decode($encryptedUserId);
        $therapistProfileId = (int) (auth()->user()?->therapistProfile?->id ?? 0);

        // Identity fields are ignored by the service on the linking
        // path (PatientService::createForTherapist looks them up from
        // the existing users row) — they are filled here only to
        // satisfy the DTO's non-null string types.
        $existingUser = User::query()->findOrFail($userId);

        $data = new CreatePatientData(
            therapistUserId: (int) auth()->id(),
            firstName: (string) ($existingUser->first_name ?? 'Existing'),
            middleName: $existingUser->middle_name !== null ? (string) $existingUser->middle_name : null,
            lastName: (string) ($existingUser->last_name ?? 'User'),
            dateOfBirth: $existingUser->date_of_birth?->format('Y-m-d') ?? '1990-01-01',
            gender: (string) ($existingUser->gender ?? 'male'),
            phone: (string) ($existingUser->phone ?? $this->addForm_phone),
            email: $existingUser->email !== null ? (string) $existingUser->email : null,
        );

        $patient = app(CreatePatientAction::class)->execute(
            $data,
            $therapistProfileId > 0 ? $therapistProfileId : null,
            $userId,
        );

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
     * Required fields are intentionally limited to first/last name —
     * the search-state guard already required two identifying fields
     * to even reach this branch, so re-imposing required:phone /
     * required:dob / required:gender here would reject legitimate
     * "name + email" or "name + dob" creation attempts. Phone, DOB
     * and gender are still validated for FORMAT when supplied; they
     * fall back to safe defaults at DTO construction time when blank
     * (mirrors the addExistingPatient fallback for the DTO's non-null
     * string fields).
     */
    public function createNewPatient(): void
    {
        if ($this->searchState !== 'notfound') {
            return;
        }

        $this->authorize('create', Patient::class);

        $this->validate([
            'addForm_phone' => ['nullable', 'string', 'regex:/^\+[1-9]\d{6,14}$/'],
            'addForm_firstName' => ['required', 'string', 'max:100'],
            'addForm_lastName' => ['required', 'string', 'max:100'],
            'addForm_middleName' => ['nullable', 'string', 'max:100'],
            'addForm_dob' => ['nullable', 'date', 'before:today', 'after:1900-01-01'],
            'addForm_gender' => ['nullable', 'string', 'in:male,female'],
            'addForm_email' => ['nullable', 'email', 'max:255'],
        ], [
            'addForm_phone.regex' => 'Phone must start with + followed by digits (e.g. +9613000001).',
            'addForm_firstName.required' => 'First name is required.',
            'addForm_lastName.required' => 'Last name is required.',
            'addForm_dob.before' => 'Date of birth must be in the past.',
            'addForm_gender.in' => 'Gender must be either male or female.',
            'addForm_email.email' => 'Please enter a valid email address.',
        ]);

        $therapistProfileId = (int) (auth()->user()?->therapistProfile?->id ?? 0);

        $email = trim($this->addForm_email);
        $middleName = trim($this->addForm_middleName);
        $phone = trim($this->addForm_phone);
        $dob = trim($this->addForm_dob);
        $gender = trim($this->addForm_gender);

        // Defaults mirror addExistingPatient's fallback for the DTO's
        // non-null string fields. These NEVER overwrite a real value —
        // they are only used when the therapist legitimately created
        // the patient without that information at first encounter.
        // The patient profile page exposes the same fields for later
        // amendment.
        $data = new CreatePatientData(
            therapistUserId: (int) auth()->id(),
            firstName: trim($this->addForm_firstName),
            middleName: $middleName !== '' ? $middleName : null,
            lastName: trim($this->addForm_lastName),
            dateOfBirth: $dob !== '' ? $dob : '1990-01-01',
            gender: $gender !== '' ? $gender : 'male',
            phone: $phone,
            email: $email !== '' ? $email : null,
        );

        $patient = app(CreatePatientAction::class)->execute(
            $data,
            $therapistProfileId > 0 ? $therapistProfileId : null,
            null,
        );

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

    public function getTitle(): string
    {
        return 'Patients';
    }

    public function getSubheading(): ?string
    {
        return 'Search, filter, and access patient records quickly.';
    }

    /**
     * Build the result-card payload from a matched users row.
     *
     *  - `encrypted_user_id`: signed id round-tripped through
     *                 EncryptedId. The blade renders it in
     *                 wire:click — never expose a raw int.
     *  - `full_name`: first + middle (if any) + last, single-spaced.
     *  - `initials`:  uppercase first letter of first and last names,
     *                 with sensible fallbacks so the avatar never
     *                 renders blank.
     *  - `email`:     stripped if it is the legacy
     *                 "@patients.internal" placeholder so that fake
     *                 address is never presented to the therapist as
     *                 a real one.
     *  - `dob`:       human-formatted ("Jun 15, 1990"); helps the
     *                 therapist confirm identity when two patients
     *                 share a name. Null when the users row has no DOB.
     *  - `already_mine`: precomputed in the caller so the blade does
     *                 not have to re-issue an exists() query per card
     *                 on every re-render. Derived from $patientRow:
     *                 a non-null row means the user is already linked
     *                 to the current therapist.
     *  - `profile_url`: deep link to the existing patient's profile
     *                 page, populated only when already_mine is true.
     *                 Lets the result card act as a direct anchor for
     *                 patients the therapist already owns, instead of
     *                 forcing a close-modal → table-scroll round-trip.
     *
     * @return array{
     *     encrypted_user_id: string,
     *     full_name: string,
     *     initials: string,
     *     phone: ?string,
     *     email: ?string,
     *     dob: ?string,
     *     already_mine: bool,
     *     profile_url: ?string,
     * }
     */
    private function buildResultPayload(User $user, ?Patient $patientRow): array
    {
        $firstName = (string) ($user->first_name ?? '');
        $middleName = (string) ($user->middle_name ?? '');
        $lastName = (string) ($user->last_name ?? '');

        $fullName = trim(implode(' ', array_filter([
            $firstName !== '' ? $firstName : null,
            $middleName !== '' ? $middleName : null,
            $lastName !== '' ? $lastName : null,
        ])));

        $firstInitial = $firstName !== '' ? mb_substr($firstName, 0, 1) : 'P';
        $lastInitial = $lastName !== '' ? mb_substr($lastName, 0, 1) : 'T';

        $rawEmail = $user->email !== null ? (string) $user->email : '';
        $email = ($rawEmail !== '' && ! str_ends_with($rawEmail, '@patients.internal'))
            ? $rawEmail
            : null;

        $alreadyMine = $patientRow !== null;

        $profileUrl = $alreadyMine
            ? '/physio-dashboard/patients/profile?patient_id='.EncryptedId::encode((int) $patientRow->id)
            : null;

        return [
            'encrypted_user_id' => EncryptedId::encode((int) $user->id),
            'full_name' => $fullName,
            'initials' => mb_strtoupper($firstInitial.$lastInitial),
            'phone' => $user->phone !== null && $user->phone !== '' ? (string) $user->phone : null,
            'email' => $email,
            'dob' => $user->date_of_birth?->format('M d, Y'),
            'already_mine' => $alreadyMine,
            'profile_url' => $profileUrl,
        ];
    }
}
