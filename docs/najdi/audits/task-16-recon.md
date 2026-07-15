# Task 16 Recon — Multi-Filter State Combination Audit

**Branch:** `dev`  
**Date:** 2026-07-15  
**Mode:** Phase 1 recon only (no code changes, no commit).

---

## Verdict (read this first)

| Question | Answer |
|---|---|
| Is the bug systemic across all pages? | **No** — most Livewire-native filter bars combine correctly. Failures cluster on **Alpine → `$wire` / fetch** surfaces. |
| Primary confirmed mechanism | **Missing in-flight request sequencing** on session-usage loaders (`loadSessionUsagePage`) — slower responses overwrite newer filter state. |
| Secondary mechanism | **Debounced search + immediate sibling controls** — select/date changes can fire a fetch before `x-model.debounce` commits search text to Alpine state. |
| Task 15 regressions? | **Subscription Plans** and **Physio session usage** were migrated to server-side filters in Task 15; Livewire/plumbing is correct, but **session-usage JS still lacks race guards**. |
| Livewire pages (Patients, Therapists, Billing tables, etc.) | **Pass** — `render()` / `getViewData()` / computed getters read all filter props fresh; pagination resets present where needed. |
| Patient panel | **N/A** — no multi-filter list pages. |

**Phase 2 should fix:** session-usage race guards (Admin + Physio), optionally unify debounce scheduling on Alpine filter pages. Do **not** blanket-patch Livewire pages that already pass.

---

## Methodology

### 1a — Inventory
Scanned `app/Filament/{Admin,Physio,Patient}/`, related Blade views, and JS under `public/js/filament/`. Identified every surface with **two or more combinable live filter controls**.

### 1b — Reproduce
**PHPUnit could not be run in this environment** (platform requires PHP ≥ 8.4.1; shell has 8.3.6). Pass/fail below combines:

- Existing feature tests that chain multiple `->set()` calls (when present)
- Static code review of query builders and JS fetch payloads
- Comparison with known-good patterns (`libraryFetchSeq` on exercise libraries)

Manual browser QA is recommended for Alpine race scenarios before Phase 2 merge.

### 1c — Mechanism classification
Tracked: stale query/memoization, pagination/cursor drift, JS vs Livewire conflict, `wire:key`, debounce races, async response ordering.

---

## Inventory — Admin panel (10 surfaces)

| # | Page / component | Controls | Livewire / Alpine props | Binding |
|---|---|---|---|---|
| A1 | `Patients` | Search, therapist search, status | `$search`, `$therapistSearch`, `$statusFilter` | `wire:model.live.debounce.300ms` (search fields), `wire:model.live` (status) |
| A2 | `Therapist/Therapists` | Search, status, plan, ending | `$search`, `$status`, `$planId`, `$endingWithin` | debounce (search), `wire:model.live` (selects) |
| A3 | `SubscriptionPlans` | Status, billing period | `$statusFilter`, `$billingPeriodFilter` | `wire:model.live` (both) |
| A4 | `PlanDetails` (discounts) | Type, status | `$discountTypeFilter`, `$discountStatusFilter` | `wire:model.live` |
| A5 | `Exercises` (library) | Search, body area, difficulty, status, library type | Alpine: `search`, `bodyArea`, `difficulty`, `activeFilter`, `defaultFilter` | `x-model.debounce.300ms` (search), `x-model` (selects) → `$wire.fetchLibraryPage()` |
| A6 | `ExerciseDetails` (session usage) | Search, therapist | Alpine: `sessionUsage.filters.search`, `.therapist_id` | debounce 300ms + `x-model` → `$wire.loadSessionUsage()` |
| A7 | `Analytics` | Period pills, custom from/to | `$period`, `$dateFrom`, `$dateTo` | `wire:click` (period), `wire:model` + **Apply** (dates) |
| A8 | `Livewire/AdminPaymentsTable` | Search, status, plan, order | `$paymentSearch`, `$paymentStatusFilter`, `$paymentPlanFilter`, `$paymentOrderFilter` | debounce (search), `wire:model.live` (selects) |
| A9 | `Livewire/TherapistSubscriptionHistoryTable` | Plan search, status | `$subscriptionSearch`, `$subscriptionStatusFilter` | debounce + `wire:model.live` |
| A10 | `Shared/BaseNotificationsPage` (Admin) | Tab, date presets, custom from/to | `$activeTab`, `$activeDateRange`, `$customFrom`, `$customTo` | `wire:click` (tab/presets), `wire:model.live` (custom dates) |

**Query methods:** A1 `getViewData()` → `AdminPatientFilterData`; A2 `getTherapistsProperty()` → `FilterTherapistsDTO`; A3 `getPlansProperty()` → `listFiltered()`; A4 `getViewData()` → `listForPlan()`; A5 `fetchLibraryPage()` → `ExerciseLibraryQueryData`; A6 `loadSessionUsage()` → `ListExerciseSessionUsageData`; A7 `resolveFilter()` → `AdminAnalyticsFilterData`; A8–A9 `render()` → billing/subscription repos; A10 computed `getNotificationsProperty()` → `NotificationFilterData`.

---

## Inventory — Physio panel (8 surfaces)

| # | Page / component | Controls | Props | Binding |
|---|---|---|---|---|
| P1 | `PatientsList` | Search, status pills | `$search`, `$statusFilter` | debounce + `wire:click` pills |
| P2 | `Exercises` (library) | Search, source, status, body area, difficulty | Alpine: `search`, `librarySource`, `activeStatus`, `selectedBodyArea`, `selectedDifficulty` | debounce 200ms + `x-model` → JSON fetch |
| P3 | `ExerciseDetails` (session usage) | Search, patient, case, date presets, custom dates | Alpine: `sessionUsage.filters.*` | debounce 200ms + `x-model` / chip clicks → `$wire.loadSessionUsage()` |
| P4 | `Appointments` | Patient typeahead, status | `$toolbarPatientSearch`, `$toolbarSelectedPatientId`, `$statusFilter` | debounce + `wire:model.live` + click commit |
| P5 | `Analysis` | Period, custom dates | `$period`, `$dateFrom`, `$dateTo` | `wire:click` + deferred dates + **Apply** |
| P6 | `Finance/IncomeStatement` | Period, custom dates | `$period`, `$dateFrom`, `$dateTo` | `wire:click` + `wire:model.live` (auto-apply when both dates set) |
| P7 | `Livewire/TherapistPaymentsTable` | Status, order, per page | `$paymentStatusFilter`, `$paymentOrderFilter`, `$paymentPerPage` | `wire:model.live` |
| P8 | `Livewire/SubscriptionHistoryTable` | Record type, order, date, per page | `$subscriptionRecordTypeFilter`, `$subscriptionOrderFilter`, `$subscriptionDateFilter`, `$subscriptionPerPage` | `wire:model.live` |

**Patient panel:** 0 qualifying pages.

---

## Test matrix — pass/fail per sequence

Legend: **PASS** = code + existing tests support correct AND combination. **FAIL** = mechanism identified. **PASS\*** = code correct, combo not explicitly tested. **N/A** = control group not applicable.

### Admin

| ID | select → search | search → select | select → select | clear → re-filter | Mechanism if fail |
|---|---|---|---|---|---|
| A1 Patients | PASS | PASS | PASS (therapist→status) | PASS | — (`FuzzyNameSearchTest`, `resetPage()`) |
| A2 Therapists | PASS | PASS | PASS\* | PASS\* | — (`FuzzyNameSearchTest` search+status; 4-way AND in DTO) |
| A3 Subscription Plans | PASS\* | PASS\* | PASS\* (status→billing) | PASS\* | — (Task 15 removed JS filter; `planListQueryData()` ANDs both; individual filter tests exist, **no combined status+billing test**) |
| A4 Plan discounts | PASS\* | PASS\* | PASS\* | PASS\* | — (both props in `getViewData()` every render) |
| A5 Exercises library | PASS\* | **WARN** | PASS\* | PASS\* | **Debounce race**: select change schedules fetch before debounced search commits. Mitigated by `libraryFetchSeq` for response ordering. |
| A6 Exercise session usage | **FAIL** | **FAIL** | **FAIL** (therapist→search) | PASS\* | **No `sessionUsageFetchSeq`**; debounce race on search+therapist |
| A7 Analytics | N/A | N/A | PASS\* (period→custom+Apply) | PASS | Custom dates override period when both set (`AdminAnalyticsDateRangeResolver`) |
| A8 Admin payments | PASS\* | PASS\* | PASS (status→plan) | PASS\* | — (`BillingPageTest` status+plan; search read in `render()`) |
| A9 Therapist sub history | PASS\* | PASS\* | PASS\* | PASS\* | — (both props in `render()`; individual tests only) |
| A10 Notifications | PASS\* | PASS\* | PASS\* (tab→date preset) | PASS\* | Minor: `customFrom`/`customTo` `wire:model.live` lacks `loadedCount` reset (tab/preset clicks do reset) |

### Physio

| ID | select → search | search → select | select → select | clear → re-filter | Mechanism if fail |
|---|---|---|---|---|---|
| P1 Patients | PASS | PASS | N/A | PASS | — (`FuzzyNameSearchTest`, `resetCursor()`) |
| P2 Exercises library | PASS\* | **WARN** | PASS\* | PASS\* | Same debounce race as A5; `libraryFetchSeq` present |
| P3 Exercise session usage | **FAIL** | **FAIL** | **FAIL** (patient→date, etc.) | PASS\* | Same as A6; more filter dimensions |
| P4 Appointments | PASS | PASS | N/A | PASS\* | — (`AppointmentsPageTest` patient+status) |
| P5 Analysis | N/A | N/A | PASS\* | PASS | Same period/custom override as A7 |
| P6 Income statement | N/A | N/A | PASS\* | PASS\* | `setPeriod()` clears dates; `resetCursor()` on filter changes |
| P7 Therapist payments | PASS\* | N/A | PASS\* | PASS\* | — (`resetPage()` on each `updated*`) |
| P8 Subscription history | PASS\* | N/A | PASS\* | PASS\* | — (individual filter tests; all props in `render()`) |

---

## Mechanisms — detailed findings

### M1 — Async response race (confirmed, A6 + P3)

**Symptom:** First filter appears to “stop working” after a second filter change because the UI shows results from an **older** request.

**Evidence:**
- Admin exercise library uses `libraryFetchSeq` and discards stale responses (`admin-exercises-list.js:552–561`, `exercises.js:394–416`).
- Session usage loaders **do not** use an equivalent counter:

```269:289:public/js/filament/admin/admin-exercise-details.js
        async loadSessionUsagePage(page) {
            // ...
            var result = await wire.loadSessionUsage(/* ... */);
            if (result && result.ok) {
                this.applySessionUsageResult(result);
            }
        },
```

Same pattern in `public/js/filament/filament/exercises.js` (`loadSessionUsagePage`, ~626–647).

**Repro sequence:** Apply therapist/patient filter → confirm → change search → confirm. If the first RPC completes after the second, rows reflect the **first** filter set while inputs show the **second**.

**Fix direction (Phase 2):** Add `sessionUsageFetchSeq` (mirror `libraryFetchSeq`); ignore responses where `seq !== sessionUsageFetchSeq`.

---

### M2 — Debounced search vs immediate sibling controls (likely, A5/A6/P2/P3)

**Symptom:** Typing in search then immediately changing a select (within debounce window) fires a fetch **without** the in-progress search string.

**Evidence:**
- Search inputs use `x-model.debounce.{200|300}ms`; selects use immediate `x-model`.
- Watchers call `scheduleLibraryRefetch()` / `loadSessionUsagePage(1)` on select change regardless of pending search debounce.

**Severity:** Often self-corrects when debounce fires a second fetch. Can **persist** when combined with M1 (wrong response wins).

**Fix direction:** Single debounced `scheduleFilterRefetch()` for all filter keys (already partially done on libraries via 50ms batch); or read search from input element at fetch time; or drop search debounce in favor of refetch debounce only.

---

### M3 — Pagination / cursor drift (not primary for reported bug)

| Page | Reset on filter change? | Notes |
|---|---|---|
| Admin/Physio Patients | `resetPage()` / `resetCursor()` | Tested (`PatientsListPageTest`) |
| Admin Therapists | `resetPage()` on all four filters | OK |
| Livewire payment/subscription tables | `resetPage()` | OK |
| Notifications | `loadedCount = 15` on tab/preset | **Gap:** editing `customFrom`/`customTo` live does not reset `loadedCount` |
| Subscription Plans | N/A (no pagination) | OK |
| Session usage | Resets to page 1 on filter change | OK |

Cursor drift was historically fixed on Physio Patients (Task 13 commentary in tests). Not implicated on failing pages.

---

### M4 — JS filter fighting Livewire (resolved for Task 15 targets)

| Page | Status |
|---|---|
| Subscription Plans | **Fixed** — `PlanStatusFilterJS.js` removed; `wire:model.live` on `$statusFilter` / `$billingPeriodFilter`; `listFiltered()` applies SQL AND |
| Physio session usage | **Partially fixed** — server-side `loadSessionUsage()` added (Task 15), but JS race guards still missing |
| Admin session usage | Was already server-side | Race guard still missing |

---

### M5 — Stale Livewire memoization (not found on filter pages)

Filter list pages use `get*Property()` / `render()` that construct DTOs from `$this->{filter}` on each request. No `#[Computed]` on filter-backed list queries in Admin/Physio filter pages. Redis caching on **unfiltered** counts (Admin Patients stats, Physio active/inactive counts) does not affect filtered row queries.

---

### M6 — Analytics / Income period + custom dates (by design, PASS)

`AdminAnalyticsDateRangeResolver`: when **both** `dateFrom` and `dateTo` are non-blank, custom range wins over `$period`. `setPeriod()` clears custom dates before reload. Physio Analysis mirrors Admin. Income Statement auto-applies when both dates complete.

---

## Pages explicitly OK (no Phase 2 change expected)

- Admin + Physio **Patients** lists  
- Admin **Therapists**  
- Admin **Subscription Plans** (post–Task 15)  
- Admin **Plan Details** discounts  
- Admin + Physio **Billing** payment tables  
- Admin **Therapist subscription history** table  
- Physio **Appointments** toolbar  
- Physio **Subscription history** table  
- Admin + Physio **Analytics / Income** period + date controls  
- **Notifications** tab + date preset (minor custom-date `loadedCount` gap only)  

---

## Phase 2 preview (await approval)

| Priority | Target | Fix |
|---|---|---|
| **P0** | A6 Admin exercise session usage JS | Add `sessionUsageFetchSeq`; optionally coalesce filter watchers |
| **P0** | P3 Physio exercise session usage JS | Same as P0 |
| **P1** | A5 + P2 Exercise libraries | Consider unified refetch debounce so select+search always ship together (optional if P0 fixes user-reported symptom) |
| **P2** | A10 Notifications | `updatedCustomFrom()` / `updatedCustomTo()` → reset `loadedCount` when both dates valid |
| **Tests** | All FAIL rows | Feature/Livewire tests chaining filter A then B; JS race test optional |

**Do not:** add blanket `resetPage()` to pages that already pass; revert Task 15 server-side filtering.

---

## Phase 3 preview (after implementation)

1. Re-run every sequence in the test matrix (manual + automated).  
2. Add multi-filter combination tests per failing page (not isolation-only).  
3. Full suite vs baseline (1882+ tests post–Task 14/15).

---

## Output checklist

- [x] Inventory all panels (18 surfaces, 0 Patient)  
- [x] Pass/fail matrix with sequences  
- [x] Mechanisms identified per failing page  
- [x] Unclear items flagged (debounce WARN vs FAIL, notifications custom-date edge)  
- [x] **Stop — await review before Phase 2**

**No commit.**

---

## Phase 2 Verification

**Date:** 2026-07-15  
**Branch:** `dev` @ `50802e3` (baseline) vs full working tree (WIP)  
**Mode:** Verification only — no Task 16 fix code changes.

### Verdict (read this first)

| Item | Result | Commit impact |
|---|---|---|
| **1. Full-suite stash-and-compare** | **FAIL — lists not identical** | **Stop — do not commit** until WIP is split or full-suite regressions are explained/fixed |
| **2. Physio browser QA** | **PASS** (see account caveat below) | Task 16 client-side fix behaves correctly on Physio |
| **3. JS test capability** | **Confirmed absent** | Accepted gap — manual QA + PHP chain tests only |

---

### 1. Full-suite stash-and-compare

#### Methodology

1. `git stash push -u -m "task-16-verification-wip"` — stashed entire working tree (Task 16 **plus** Tasks 17–18 export work, analytics, appointments, CSS, etc.).
2. Ran full suite on clean `HEAD` (`50802e3`).
3. `git stash pop` — restored WIP.
4. Ran full suite again on WIP.
5. Extracted failing test names from both logs (`sed` strip ANSI → `grep '⨯ '`) and diffed lists.

**Environment (both runs):**

| Setting | Value |
|---|---|
| Container | `docker compose exec -T app php artisan test` |
| PHP | 8.4+ (app container) |
| Parallelism | **None** — no `--parallel` flag; `phpunit.xml` has no parallel config |
| Duration | Baseline ~668 s; WIP ~694 s |

#### Results

| Run | Passed | Failed | Skipped | Log |
|---|---|---|---|---|
| **Baseline** (`HEAD` `50802e3`, pre-stash) | 1835 | **53** | 3 | `/tmp/task16-baseline-full-suite.log` |
| **WIP** (full stashed changes) | 1830 | **79** | 3 | `/tmp/task16-wip-full-suite.log` |
| Phase 2 initial WIP run (prior session) | 1797 | **106** | 3 | not retained — run-to-run variance |

**Are the failing tests identical?** **No.**

| Diff metric | Count |
|---|---|
| Failures only in baseline | 53 |
| Failures only in WIP | 70 |
| Failures in **both** runs | **0** |

The failure sets are **completely disjoint** — not the same tests failing twice.

#### Root cause (both runs — not Task 16-specific)

Sample failure from **both** runs:

```
QueryException: column "name_metaphone" of relation "users" does not exist
(Connection: pgsql, Database: therapist_testing)
```

`UserObserver` sets `name_metaphone` on save; migration `2026_07_15_000001_add_name_search_trigram_and_metaphone_to_users.php` exists on `HEAD`, but the **`therapist_testing` schema is out of sync** during full-suite runs. Which tests fail depends on run order / DB state — explaining the disjoint 53 vs 70 (and the earlier 106) failure profiles.

**WIP-only additional failures** include export queue tests (`QueuedExportTest` — needs `generated_exports` migration from Task 17/18) and broad activation/auth feature blocks. These come from **broader WIP changes**, not Task 16 files alone.

#### Task 16–scoped tests (isolated)

| Run | Files | Result |
|---|---|---|
| Baseline `HEAD` | `AdminExerciseDetailsPageTest`, `ExercisesPageTest`, `NotificationsPageTest` | **56 passed** (chain tests do not exist on `HEAD`) |
| WIP | Same three files | **59 passed** (includes new chain + `loadedCount` tests) |

Task 16 targeted tests **pass on WIP**; no regression in that subset.

#### Conclusions for item 1

- The earlier **1797 / 106 / 3** result is **not** a stable, verified baseline — this compare got **79** WIP failures on a second full run.
- This is **not** proof of ~106 parallel DB deadlock failures as an accepted pattern — **zero overlap** between baseline and WIP failure names, and the dominant error is **`name_metaphone` schema drift**, not deadlocks.
- **Do not commit** the full WIP on full-suite grounds alone. Recommend: split Task 16 into its own commit/branch, or fix test DB migration sync before treating full-suite green as a gate.

**Failure list artifacts:** `/tmp/task16-baseline-failures.txt`, `/tmp/task16-wip-failures.txt`, `/tmp/task16-new-failures.txt`, `/tmp/task16-fixed-failures.txt`

---

### 2. Physio session-usage browser QA

#### Account caveat (`ali@example.com`)

Task brief requested `ali@example.com`. **Current Docker demo DB after reseed:**

| Account | `patients` | `session_exercise` rows |
|---|---|---|
| `ali@example.com` (id 16) | **0** | **0** |
| `physio@example.com` (id 2) | **13** | **86** |

`ali@example.com` is an extra therapist seeded by `DemoAdminSeeder` (storage quota demo) but has **no patients or session usage**. The prior note that `physio@example.com` has zero patients is **incorrect for this database** — `physio@example.com` is the demo account with clinical data.

**QA was run on `physio@example.com`** — the only viable account for session-usage repro. Demo DB was reseeded (`php artisan db:seed --force`) before QA because a prior full-suite run had wiped the main `therapist` database.

#### Repro sequence

**URL:** `http://localhost:8080/physio-dashboard/exercises/details?exercise=2` (Bird Dog)  
**Account:** `physio@example.com` / `password`  
**Panel:** Physio Exercise Details → Session usage

| Step | Action | Matching records | Pagination | Notes |
|---|---|---|---|---|
| 0 | Page load, no filters | **43** | Showing 1–25 of 43 | Baseline for this seed |
| 1 | Patient → **Layla Haddad** | **5** | Showing 1–5 of 5 | Filter A applied |
| 2 | Patient → **Maya Berri** | **4** | Showing 1–4 of 4 | Filter B replaces A (not stale 5) |
| 3 | Patient → **Layla Haddad** + search **"Maya Berri"** | **0** | Showing 0–0 of 0 | Conflicting combo → empty (not stale 4 or 5) |
| 4 | Patient **Layla Haddad** + search **`zzzznonexistentpatient`** | **0** | Showing 0–0 of 0 | Admin-parity nonsense search |
| 5 | Patient → **All patients** (search still `zzzznonexistentpatient`) | **0** | Showing 0–0 of 0 | **No stale overwrite** to 43/5/4 after 2 s wait |

**Result:** Physio session-usage filters combine correctly; final UI state matches last input. Behavior matches Admin QA (therapist filter parity from Phase 2).

---

### 3. JS-level test capability

**Confirmed by repository inspection (not assumed):**

| Check | Finding |
|---|---|
| `package.json` scripts | Only `"build"` and `"dev"` (Vite) — **no test script** |
| Config files | **No** `jest.config.*`, `vitest.config.*`, `playwright.config.*`, or `cypress.config.*` |
| `tests/**/*.{js,ts}` | **None** — entire test suite is PHP/Pest |
| Laravel Dusk | **Not present** in `composer.json` dev dependencies |

**Conclusion:** This project has **no JS unit/integration test runner** and no browser automation test suite for Alpine/JS logic. The `sessionUsageFetchSeq` guard is covered only by:

1. **Manual browser QA** (Admin + Physio, this verification)
2. **PHP Livewire chain tests** — server-side AND filter logic only; they do **not** exercise client-side in-flight sequencing

This is an **accepted gap** unless/until JS test infrastructure is added.

---

### Phase 2 verification checklist

- [x] Stash-and-compare full suite with exact failure lists recorded
- [x] Failure lists compared — **not identical** → commit blocked on full WIP
- [x] Task 16 scoped tests pass on WIP (59/59)
- [x] Physio browser QA completed (with `physio@example.com`; `ali@example.com` documented as unusable)
- [x] JS test capability confirmed absent
- [ ] **Commit** — **not ready** until full-suite regression scope is resolved or Task 16 is isolated from Tasks 17–18 WIP

**No commit.**
