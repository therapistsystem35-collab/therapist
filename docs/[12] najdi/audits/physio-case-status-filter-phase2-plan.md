# Physio Patients — Case Status Filter Phase 2 Plan

**Gate 1 approved:** 2026-07-20  
**Status:** Draft implementation prompt — **no code until Najdi approves this document.**

---

## Product decisions (locked)

| # | Decision |
|---|----------|
| Open | `injuries.status IN ('active', 'on_hold')` — therapist-scoped via `Patient::injuries()` |
| Closed | `whereDoesntHave` open statuses — includes all-closed **and** zero-case patients |
| UI | Admin-style split: **Case status** select + **Account status** select (replace misleading Active/Inactive pills) |
| Account status | `users.is_active` (`active` / `disabled`) — same source as Admin + Deactivate/Reactivate |
| Bug D | Fixed by relabeling + new predicates |
| Bug A | Fixed by construction (`on_hold` ∈ Open) |
| Bug C | Reset cursor/page on any applied-filter mutation path |
| Bug B | **Out of scope** — keep deferred Apply |

---

## Intentional divergence from Admin (document, do not “fix” Admin in this task)

Admin `AdminPatientRepository::constrainHasOpenCase()` currently uses **`status = 'active'` only** — `on_hold` lands in Closed. Physio will implement the **correct** open predicate (`active + on_hold`). Admin alignment is a separate follow-up.

Physio stat cards and row badges should use the **Physio open definition**, not Admin’s stale predicate.

---

## 1. DTO

**Create** `app/Domains/Patients/DTO/Patient/PhysioPatientListFilterData.php` (mirror Admin shape, Physio-specific):

```php
final readonly class PhysioPatientListFilterData
{
    public function __construct(
        public ?string $search = null,
        public ?string $caseStatusFilter = null,    // null | 'open' | 'closed'
        public ?string $accountStatusFilter = null,   // null | 'active' | 'disabled'
    ) {}
}
```

**Page normalization** (applied state, not draft):

- UI/API sentinels `''`, `'*'`, `'all'` → `null` (unrestricted dimension)
- Unknown values → `null` (fail-safe, same as Admin)
- AND-combine dimensions in repository (never OR)

**Remove** legacy `$statusFilter` / URL `status` param. Optional mount shim: map old `?status=active` → `caseStatusFilter=open`, `?status=inactive` → `caseStatusFilter=closed` once, then drop — document in commit notes if implemented.

---

## 2. Repository

**Files:** `IPatientRepository.php`, `PatientRepository.php`

### 2a. Signature change

Replace the legacy `?string $status` parameter on list/count with the DTO:

```php
public function listForTherapist(
    int $therapistUserId,
    PhysioPatientListFilterData $filters = new PhysioPatientListFilterData(),
    int $perPage = 20,
    ?Cursor $cursor = null,
): CursorPaginator;

public function countForTherapist(
    int $therapistUserId,
    PhysioPatientListFilterData $filters = new PhysioPatientListFilterData(),
): int;
```

PHP 8.2+: use nullable default `?PhysioPatientListFilterData $filters = null` and coerce to empty DTO inside if needed for interface ergonomics.

**Callers to update:** `PatientsList`, `PatientListPaginationTest`, `PatientRepositoryTest`, usage guards (pass empty DTO — behavior unchanged for unfiltered count).

### 2b. Shared predicates (private methods)

Extract on `PatientRepository` (therapist-scoped `injuries` relationship only):

```php
private function constrainHasOpenCase(Builder $query): Builder
{
    return $query->whereHas(
        'injuries',
        static fn (Builder $q) => $q->whereIn('status', ['active', 'on_hold']),
    );
}

private function constrainHasNoOpenCase(Builder $query): Builder
{
    return $query->whereDoesntHave(
        'injuries',
        static fn (Builder $q) => $q->whereIn('status', ['active', 'on_hold']),
    );
}
```

### 2c. `buildFilteredPatientQuery()` rewrite

Replace the old `$status === 'active'|'inactive'` branch with:

```php
if ($filters->caseStatusFilter === 'open') {
    $this->constrainHasOpenCase($query);
} elseif ($filters->caseStatusFilter === 'closed') {
    $this->constrainHasNoOpenCase($query);
}

if ($filters->accountStatusFilter === 'active') {
    $query->where('users.is_active', true);
} elseif ($filters->accountStatusFilter === 'disabled') {
    $query->where('users.is_active', false);
}
```

Search branch unchanged (existing name/phone/email tier logic).

List query: add `->withExists(['injuries as has_open_case' => fn ($q) => $q->whereIn('status', ['active', 'on_hold'])])` for row badges (or eager-load user for account badge).

### 2d. Stat-card count methods

**Option A (recommended):** Rename + reimplement to match new semantics:

| Old | New | Predicate |
|-----|-----|-----------|
| `countActiveForTherapist` | `countOpenCasesForTherapist` | `constrainHasOpenCase` |
| `countInactiveForTherapist` | `countClosedCasesForTherapist` | `constrainHasNoOpenCase` |

- Keep Redis cache keys **or** rename keys (`physio:open-cases:{id}`) to avoid serving stale semantics — bust all invalidation call sites (`PatientService`, `InjuryService`, `UnlinkPatientFromTherapistAction`, `AdminCreatePatientAction`).
- Update `Dashboard.php` stat that calls `countActiveForTherapist` — relabel UI copy to “Open cases” or keep “Active patients” with updated predicate (flag for Najdi: dashboard copy decision).

**Do not** change `Patient::getIsActiveAttribute()` in this task — it remains `active`-only for backward compat elsewhere; **row badges must not use this accessor** for case status.

---

## 3. Service layer (DDD)

**Create** thin application service (mirror Admin pattern):

| File | Purpose |
|------|---------|
| `IPhysioPatientListService.php` | Interface |
| `PhysioPatientListService.php` | Delegates list/count/stats to `IPatientRepository` |
| Bind in `AppServiceProvider` | `IPhysioPatientListService` → `PhysioPatientListService` |

Methods:

```php
public function listForTherapist(int $therapistUserId, PhysioPatientListFilterData $filters, int $perPage, ?Cursor $cursor): CursorPaginator;
public function countForTherapist(int $therapistUserId, PhysioPatientListFilterData $filters): int;
public function countCaseloadForTherapist(int $therapistUserId): int; // empty filters
public function countOpenCasesForTherapist(int $therapistUserId): int;
public function countClosedCasesForTherapist(int $therapistUserId): int;
```

`PatientsList` injects `IPhysioPatientListService` — **no direct `app(IPatientRepository::class)`** for list/filter/count paths.

---

## 4. Filament page (`PatientsList.php`)

### 4a. State migration

**Remove:**

- `public ?string $statusFilter`
- `normalizedStatusFilter()`
- Alpine `draftStatus` pill wiring

**Add** (mirror Admin):

```php
#[Url(as: 'case', history: false, keep: false)]
public string $caseStatusFilter = 'all';

#[Url(as: 'account', history: false, keep: false)]
public string $accountStatusFilter = 'all';

public string $draftCaseStatusFilter = 'all';
public string $draftAccountStatusFilter = 'all';
```

Keep existing `#[Url] $search` / `$draftSearch`.

### 4b. `applyFilters()` signature

Align with Admin DOM-flush pattern:

```php
public function applyFilters(
    ?string $draftSearchOverride = null,
    ?string $draftCaseStatusOverride = null,
    ?string $draftAccountStatusOverride = null,
): void
```

1. Apply overrides (race-safe for debounced search + selects)
2. Dedupe via existing `DeduplicatesDeferredFilterApply` trait (update fingerprint keys)
3. Copy drafts → applied
4. `normalizeFilterDefaults()` + `syncDraftsFromApplied()`
5. `refreshFilteredList()` — **always** resets `$cursor` + `$currentPage = 1`
6. `beginFilterApplyDebug()` with new dimensions

### 4c. Bug C — cursor reset on all paths

Add Livewire `updatedCaseStatusFilter()` / `updatedAccountStatusFilter()` **only if** those props can change outside `applyFilters()` (URL hydration). Safer universal fix:

```php
public function updated($property): void
{
    if (in_array($property, ['caseStatusFilter', 'accountStatusFilter', 'search'], true)) {
        $this->refreshFilteredList();
    }
}
```

**Only** if URL hydration sets applied props directly on mount. If mount copies URL → applied and defers query until first render, ensure `getPatientsProperty()` never uses stale cursor — prefer explicit `refreshFilteredList()` in `mount()` after URL hydrate when any filter ≠ default.

Also fix test path that `->set('statusFilter', ...)` without apply — update tests to use new props + `applyFilters()`.

### 4d. `clearFilters()`

Reset: `search`, drafts, `caseStatusFilter`, `accountStatusFilter` → defaults; `refreshFilteredList()`.

### 4e. Filter DTO assembly (private)

```php
private function appliedFilters(): PhysioPatientListFilterData
{
    return new PhysioPatientListFilterData(
        search: $this->effectiveSearchTerm(),
        caseStatusFilter: in_array($this->caseStatusFilter, ['open', 'closed'], true)
            ? $this->caseStatusFilter : null,
        accountStatusFilter: in_array($this->accountStatusFilter, ['active', 'disabled'], true)
            ? $this->accountStatusFilter : null,
    );
}
```

Pass to service in `getPatientsProperty()`, `getTotalCountProperty()`.

### 4f. Debug logging

Extend `LogsFilterApplyDebug` context keys: `caseStatusFilter`, `accountStatusFilter` (replace `statusFilter`). No `AuditLogService`.

---

## 5. Blade UI (`resources/views/filament/physio/pages/patients.blade.php`)

### 5a. Filter toolbar

**Replace** All/Active/Inactive pill group with Admin-style filterbar:

- Search input (unchanged — live `draftSearch`, DOM flush on Apply)
- **Case status** `<select id="physio-patient-case-status-filter">` — All cases / Open / Closed
- **Account status** `<select id="physio-patient-account-status-filter">` — All accounts / Active / Disabled
- Apply + Clear buttons (deferred apply retained)

Apply handler (Admin pattern):

```javascript
$wire.applyFilters(
    $refs.filterInput.value,
    document.getElementById('physio-patient-case-status-filter')?.value ?? '',
    document.getElementById('physio-patient-account-status-filter')?.value ?? '',
)
```

Use `wire:model.live` on draft selects **and** DOM override on Apply (race-safe).

### 5b. Stat cards

Relabel:

| Old label | New label | Source |
|-----------|-----------|--------|
| Total Patients | Total Patients | unfiltered caseload (unchanged) |
| Active Patients | **Open Cases** | `countOpenCasesForTherapist` |
| Inactive Patients | **Closed Cases** | `countClosedCasesForTherapist` |

Optional fourth card “Disabled accounts” — **out of scope** unless Najdi asks (Admin removed disabled card from UI).

### 5c. Row status column

Replace single Active/Inactive pill (from `$patient->is_active`) with **dual badges** (mirror Admin):

- **Case:** Open / Closed from `has_open_case` exists flag
- **Account:** Active / Disabled from `$patient->user->is_active`

Use existing physio badge styling or extract minimal shared markup — **no raw SVG** (Heroicons if adding icons).

### 5d. Empty state / pagination wire:keys

Replace `$statusFilter` references with `$caseStatusFilter` + `$accountStatusFilter`.

### 5e. CSS

`public/css/filament/Physio/Pages/patients.css` — add filterbar select styles if needed. **No Tailwind `sm:`/`md:`/`lg:` in Filament panel views** — use existing `@media` in CSS file if responsive tweaks required.

---

## 6. Tests

### 6a. Baseline (before — record exact counts)

```bash
docker exec myproject-app-1 php artisan test \
  tests/Feature/Filament/Physio/PatientsListPageTest.php \
  tests/Unit/Domains/Patients/PatientInjuriesTherapistScopingTest.php \
  tests/Unit/Domains/Patients/Repositories/PatientListPaginationTest.php \
  tests/Unit/Domains/Patients/Repositories/PatientRepositoryTest.php
```

**Pre-change baseline:** 55 passed (PatientsList + TherapistScoping) — re-run full set above before editing.

### 6b. New file: `tests/Feature/Filament/Physio/PhysioPatientsSplitFilterTest.php`

Mirror `AdminPatientsSplitFilterTest.php` structure:

**Repository block**

1. Case status open/closed/all — buckets: active injury, on_hold injury, closed injury, zero cases
   - Open contains: active + on_hold
   - Open excludes: closed-only, zero-case
   - Closed contains: closed-only, zero-case, on_hold-only **wait** — on_hold is OPEN, so closed excludes on_hold
   - Closed contains: closed-only, zero-case
   - Closed excludes: active, on_hold

2. Account status active/disabled/all — independent of case status

3. **9-combo matrix** (case × account × search) — at least spot-check all 9 like Admin test

4. **Multi-therapist edge case** — shared `user_id`, different `therapist_id`, open case on therapist A must not appear in therapist B’s open filter

**Livewire block**

5. `applyFilters` with DOM overrides — case closed + account disabled sticks after Apply
6. Clear resets both dimensions + search + cursor
7. URL round-trip `?case=open&account=active&q=...`
8. Pagination resets to page 1 on filter apply (Bug C regression)
9. `on_hold`-only patient appears when `case=open`, not when `case=closed` (Bug A regression)

### 6c. Update existing tests

- `PatientsListPageTest.php` — replace all `statusFilter` / `applyFilters('active')` with new API
- `PatientListPaginationTest.php` — replace `status: 'active'|'inactive'` with DTO
- `PatientRepositoryTest.php` — if status filter assertions exist, update

### 6d. Acceptance criteria

- Two consecutive clean full test runs in Docker PHP 8.4 container
- Report exact pass/skip/fail counts before and after
- No commits, no pushes

---

## 7. Out of scope (explicit)

- Admin repository open-predicate alignment (`on_hold` in Admin open)
- Changing `Patient::getIsActiveAttribute()` global semantics
- Making pills instant-filter (Bug B)
- Dashboard stat relabel (unless same count method renamed — then update copy)
- Fly deploy / LogBull verify
- `FilterTestDataSeeder` update (nice-to-have for manual QA)

---

## 8. Implementation order (for Cursor agent)

1. DTO + repository predicates + interface signature
2. Service + provider binding
3. Update repository unit tests
4. `PatientsList` state/methods + Bug C
5. Blade UI + CSS
6. New split filter feature tests
7. Fix/update existing Physio + pagination tests
8. Two clean Docker test runs + update this doc with post-change counts

---

## 9. Review checklist (Najdi)

- [ ] Open = `active + on_hold`, Closed = no open statuses incl. zero cases
- [ ] Account filter uses `users.is_active`, not injury accessor
- [ ] Two selects + deferred Apply (not instant pills)
- [ ] Clear resets both dimensions
- [ ] Cursor reset on all filter commit paths
- [ ] Row badges show case + account separately
- [ ] Stat cards say Open Cases / Closed Cases
- [ ] No business logic in Filament beyond presentation
- [ ] Bug fix vs feature identifiable in diff summary

**Approve this plan to proceed with Phase 2 implementation.**
