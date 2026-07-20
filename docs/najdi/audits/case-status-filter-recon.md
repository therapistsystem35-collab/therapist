# Physio Patients — Case Status Filter Recon (Phase 1)

**Date:** 2026-07-20  
**Scope:** `/physio-dashboard/patients` — read-only recon for adding Case Status (Open/Closed) filter and identifying existing filter bugs.  
**Status:** STOP GATE — no implementation in this phase.

---

## 1. File map

| Layer | Path | Role |
|-------|------|------|
| Filament page | `app/Filament/Physio/Pages/PatientsList.php` | Livewire page: filter state, apply/clear, pagination, stats |
| Blade view | `resources/views/filament/physio/pages/patients.blade.php` | Filter toolbar (pills + search + Apply/Clear), table, modals |
| Repository | `app/Domains/Patients/Repositories/PatientRepository.php` | `buildFilteredPatientQuery()`, `listForTherapist()`, `countForTherapist()`, stat counts |
| Repository interface | `app/Domains/Patients/Interface/Repositories/IPatientRepository.php` | Contract for list/count/filter methods |
| Patient model | `app/Domains/Patients/Models/Patient.php` | `injuries()` relationship (therapist-scoped), `getIsActiveAttribute()` |
| Injury model | `app/Domains/Injuries/Models/Injury.php` | `status` enum: `active` / `on_hold` / `closed` |
| Filter debug trait | `app/Filament/Concerns/LogsFilterApplyDebug.php` | Optional `filter.apply.debug` logging when `FILTER_DEBUG_LOGGING` enabled |
| Tests | `tests/Feature/Filament/Physio/PatientsListPageTest.php` | Page render, search, status filter, pagination |
| Therapist scoping test | `tests/Unit/Domains/Patients/PatientInjuriesTherapistScopingTest.php` | Regression: cross-therapist injury leak |

**Not present (Physio list path):**

- No `PatientFilterData` (or equivalent) DTO — filters are raw `?string $search` and `?string $status` passed from the page to the repository.
- No dedicated Service for list filtering — `PatientsList` resolves `IPatientRepository` directly via `app()`.
- No `AuditLogService` usage on list/filter actions (debug logging only).

**Admin reference (already implemented split filter):**

- `app/Domains/Patients/DTOs/AdminPatientFilterData.php`
- `app/Filament/Admin/Pages/Patients.php`
- `docs/najdi/audits/admin-patients-split-filter-recon.md`

---

## 2. Critical finding: Active/Inactive is **not** person-level account status

The task brief assumes All / Active / Inactive operates on **PatientManagement person-level** `is_active` (account enabled/disabled). **The Physio implementation does not match that assumption.**

### What the code actually does

| UI label | `$statusFilter` value | Repository predicate |
|----------|----------------------|----------------------|
| All | `null` | No status constraint |
| Active | `'active'` | `whereHas('injuries', fn ($q) => $q->where('status', 'active'))` |
| Inactive | `'inactive'` | `whereDoesntHave('injuries', fn ($q) => $q->where('status', 'active'))` |

Source: `PatientRepository::buildFilteredPatientQuery()` (status branch).

### Row badge and stat cards use the same injury semantics

- `Patient::getIsActiveAttribute()` returns `true` only when the therapist-scoped `injuries()` relationship has **at least one** row with `status = 'active'`.
- Stat cards `active` / `inactive` counts use the same repository predicates (`countActiveForTherapist` / `countInactiveForTherapist`).
- **`on_hold` is treated as Inactive** everywhere — not counted as Active, not included in the Active filter.

### Implication for the new Case Status dimension

The proposed **Case Status (Open/Closed)** filter overlaps heavily with the existing **Active/Inactive** pills unless product redefines one dimension:

| Dimension (task intent) | Current Physio behavior |
|-------------------------|-------------------------|
| Case Open = `active` + `on_hold` | Partially covered by **Active** pill, but **Active = `active` only**; `on_hold`-only patients are **Inactive** |
| Case Closed = all cases closed | Partially covered by **Inactive** pill, but **Inactive** also includes zero-case patients and `on_hold`-only patients |

**Recommendation for Gate 1:** Decide whether to (a) add a second independent control while keeping injury-based Active/Inactive, (b) replace Active/Inactive with Account Status + Case Status (Admin pattern), or (c) rename/repurpose existing pills.

---

## 3. Injury join path and therapist scoping

### Schema

- `injuries` table: **`user_id`** (patient user) + **`therapist_id`** (therapist `users.id`). **No `patient_id` column.**
- `patients` table: `user_id` + `therapist_id` (points to therapist `users.id` per factory/tests).

### Relationship (resolved scoping)

```php
// Patient::injuries() — therapist-scoped
return $this->hasMany(Injury::class, 'user_id', 'user_id')
    ->where('injuries.therapist_id', $this->therapist_id);
```

Per `TheraLink-Project-Flows.md` §Patient Management — **RESOLVED**: `Patient::injuries()` is therapist-scoped. Regression test `PatientInjuriesTherapistScopingTest` confirms another therapist's open case does not mark this therapist's patient row active.

### Confirmed query paths for Case Status (proposed)

Using therapist-scoped `whereHas('injuries', ...)` on `Patient`:

| Case status | Proposed predicate |
|-------------|-------------------|
| **Open** | `whereHas('injuries', fn ($q) => $q->whereIn('status', ['active', 'on_hold']))` *(if product confirms active + on_hold)* |
| **Closed** | `whereDoesntHave('injuries', fn ($q) => $q->whereIn('status', ['active', 'on_hold']))` *(excludes open; includes all-closed AND zero-case if that matches product)* |

Alternative if Open = `active` only (matches current Active pill semantics for open cases):

| Case status | Predicate |
|-------------|-----------|
| Open | Same as current Active filter |
| Closed | `whereDoesntHave('injuries', status = 'active')` — **identical to current Inactive filter** |

**Do not** join injuries via raw `user_id` without `therapist_id` constraint — use `Patient::injuries()` or equivalent repository scoping.

---

## 4. Filter wiring (Apply / Clear / search / URL / pagination)

### State properties (`PatientsList.php`)

- `#[Url] public ?string $search = null`
- `#[Url] public ?string $statusFilter = null` — values: `null` (all), `'active'`, `'inactive'`
- `$cursor`, `$currentPage` — cursor pagination (not in URL)

### UI pattern (Alpine + deferred apply)

Blade uses Alpine `x-data` with:

- `draftStatus` — bound to All / Active / Inactive pills (`@click`, not `wire:click`)
- `draftSearch` — `wire:model.live.debounce.300ms` on search input
- **Apply** — `$wire.applyFilters(draftStatus, filterInput.value)` — passes DOM search value (same flush pattern as Admin fix)
- **Clear** — resets Alpine drafts + `$wire.clearFilters()`

### Server methods

| Method | Behavior |
|--------|----------|
| `applyFilters(?string $statusOverride, ?string $searchOverride)` | Updates `statusFilter` + `search`, calls `refreshFilteredList()` (resets cursor to page 1), optional dedupe skip |
| `clearFilters()` | Clears search + statusFilter, `refreshFilteredList()` |
| `getPatientsProperty()` | Reads repository with `$this->statusFilter`, `$this->effectiveSearchTerm()` |

### Search

- Minimum **2 characters** for effective search (`effectiveSearchTerm()` returns `null` for 0–1 chars).
- Searches patient user name, phone, email via repository `whereHas('user', ...)`.

### Pagination reset

- **Apply** and **Clear** → `refreshFilteredList()` → `$cursor = null`, `$currentPage = 1`. ✅
- **Direct mutation of `statusFilter`** (e.g. tests calling `->set('statusFilter', 'inactive')`) re-queries list but **does not reset cursor** — differs from `applyFilters()` path.

### Audit logging

- List views are **not** audited via `AuditLogService`.
- `LogsFilterApplyDebug` may emit `filter.apply.debug` when `config('theralink.filter_debug_logging')` is true — not production audit trail.

---

## 5. Existing bugs and UX issues (describe only — not fixed)

### Bug A — Semantic gap: `on_hold` classified as Inactive, not Open

**Severity:** Product/accuracy (becomes blocking when Case Status Open = active + on_hold).

**Steps:**

1. Seed/create a patient for therapist T with a single injury `status = 'on_hold'`.
2. Open `/physio-dashboard/patients`.
3. Click **Inactive** pill → Apply (or rely on default All).

**Expected (per PRD §4.6.1 / task):** Patient with open case (`on_hold`) should appear under Open / Active case filter.

**Actual:** Patient appears under **Inactive**; badge shows Inactive; excluded from Active filter and active stat count.

**Root cause:** All active/inactive logic keys off `status = 'active'` only; `on_hold` is neither active nor closed.

---

### Bug B — Status pills require Apply (deferred apply UX)

**Severity:** UX confusion (may be intentional deferred-apply pattern).

**Steps:**

1. Load patients list with mixed Active/Inactive patients.
2. Click **Inactive** pill (do not click Apply).

**Expected (tab-like UX):** Table filters immediately.

**Actual:** Table unchanged; only Alpine `draftStatus` updates. User must click **Apply filters**.

**Note:** Search uses `wire:model.live` on draft but still requires Apply for server-side filter commit (same as Admin patients pattern). Pills visually resemble instant tabs.

---

### Bug C — Cursor not reset when `statusFilter` changes outside `applyFilters()`

**Severity:** Low (edge case; normal UI always uses Apply/Clear).

**Steps:**

1. Paginate to page 2+ (set `$cursor` via Next).
2. Programmatically set `statusFilter` without calling `applyFilters()` / `refreshFilteredList()` (as in `PatientsListPageTest`).

**Actual:** List re-queries with new status but `$cursor` / `$currentPage` may remain stale — potential empty page or skipped rows.

**Normal UI path:** Apply/Clear always call `refreshFilteredList()`. Not triggered by pill clicks alone (draft only).

---

### Bug D — Task brief vs implementation mismatch (documentation)

**Severity:** Planning — not a runtime exception.

Active/Inactive labels imply account/person status; implementation filters on **injury case status (`active` only)**. Adding Case Status without resolving this creates duplicate or contradictory filters.

---

### Admin-style select race bug?

**Not applicable to Physio.** Physio uses pill buttons + Alpine `draftStatus`, not `wire:model.live` selects. Apply passes `draftStatus` explicitly to `applyFilters()` — same fix pattern as Admin already present for search DOM flush. No evidence of Apply ignoring pill selection on Physio.

---

## 6. DDD violations (pre-existing)

| Issue | Location | Notes |
|-------|----------|-------|
| Page calls repository directly | `PatientsList::getPatientsProperty()`, stat methods | No `PatientService` list method; bypasses application layer |
| No filter DTO | `PatientsList` → `PatientRepository` | Raw strings; Admin uses `AdminPatientFilterData` |
| Filter predicate logic in repository | `PatientRepository::buildFilteredPatientQuery()` | Acceptable for repository; business rules for "open case" should stay here (or service delegating to repo) |
| Business logic in Filament page | Minimal | Pagination cursor math, search length gate, dedupe in `applyFilters` — presentation concerns |

No new violations required for Case Status if implemented via extended DTO + repository (and ideally a thin service method mirroring Admin).

---

## 7. Test baseline (pre-change)

Run inside Docker PHP container:

```bash
docker exec myproject-app-1 php artisan test tests/Feature/Filament/Physio/PatientsListPageTest.php
docker exec myproject-app-1 php artisan test tests/Unit/Domains/Patients/PatientInjuriesTherapistScopingTest.php
```

Record exact pass/fail/skip counts in Phase 2 before/after (two consecutive clean runs required).

---

## 8. Phase 2 implementation sketch (pending approval)

1. Introduce or extend filter DTO (e.g. `PhysioPatientListFilterData` with `caseStatus: all|open|closed` and clarify/rename existing status field).
2. Update `IPatientRepository` + `PatientRepository::buildFilteredPatientQuery()` with therapist-scoped injury predicates.
3. Wire UI (tabs row vs dropdown per product answer).
4. Fix Bug B and/or C per approved scope; keep bug fix diff separable from feature diff.
5. Ensure `clearFilters()` resets all dimensions; `applyFilters()` resets pagination.
6. Add feature tests: open (active), open (on_hold), closed (all closed), closed (zero cases), cross-filter with account status if both dimensions kept.

---

## STOP GATE — Open questions

1. **Open definition:** `active` only, or **`active + on_hold`** combined?
2. **Closed definition:** Include patients with **zero cases**, or only patients whose cases are **all explicitly `closed`**?
3. **UI layout:** Second row of tabs (All / Open Cases / Closed Cases) vs dropdown alongside existing All/Active/Inactive pills?
4. **Existing dimension:** Keep injury-based Active/Inactive as-is, repurpose to **account status**, or replace with Admin-style split (Case Status × Account Status)?
5. **Bug confirmation:** Which of Bug A–D should Phase 2 fix? (Recommend at minimum: resolve on_hold semantics if Open = active + on_hold; pagination reset on all filter commit paths; clarify deferred-apply UX or make pills instant.)

**Do not proceed to Phase 2 until explicit approval on the above.**
