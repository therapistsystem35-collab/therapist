# Filters migration plan — now → target (task-based)

**Updated:** 2026-07-16  
**Depends on:** [01] filters_inventory_by_pattern.md · [02] filters_bug_analysis.md  
**Goal:** One standard per concern. Server-side where correctness matters (Patients / Therapists / tables). Client-side where speed is enough (card libraries / small lists). Kill Alpine→`$wire` remorph (old P3).

Use this file as the **implementation checklist**. Tick tasks in order within each batch; batches are ordered by risk.

---

## 1. Target patterns (use these names going forward)

| Target ID | Name | When to use | Mechanism (mandatory rules) |
|-----------|------|-------------|-----------------------------|
| **A** | Server Livewire table | Patients, Therapists, payments, history, storage, plan lists | Livewire props + `wire:model.live` (± debounce) → `updated*` → repository DTO → `resetPage()` / `resetCursor()`. **No Alpine filter state.** Optional `#[Url]`. |
| **B1** | Alpine → JSON API | Exercise card libraries, session-usage grids (any size) | Filters only in Alpine. `fetch(jsonUrl?…)` for pages. Filter bar + list Alpine root **`wire:ignore`**. Livewire only for create/edit/delete. **Never** `$wire.fetch*` on filter change. |
| **B2** | Alpine / Livewire in-memory | Small catalogs (templates, patient cases if list stays small) | Full (or page-seeded) list loaded once; filter client-side. Must actually bind (`x-model` or `wire:model`). |
| **C** | Apply date range + period pills | Analytics, Analysis, Income Statement | Period pills apply immediately. Custom dates: **Apply** enabled only when **both** dates set. Incomplete range must not silently fall back without UI feedback. Chart `wire:ignore` = **canvas only**. |
| **D** | Livewire + external JS consumer | Appointments calendar | Livewire owns filters; every filter change that affects events must `dispatch` refresh event; typeahead Alpine isolated from remorph. |
| **E** | Livewire chips + load-more | Notifications | Keep; polish only if needed. |

**Banned for new work / migrate away:**

| Old ID | Why banned |
|--------|------------|
| **P3** Alpine → `$wire` RPC without `skipRender` + ignore island | Causes “works 1–2 times then dies” |
| **P6** Live dates that only apply when both set | Looks broken vs Analytics Apply UX |
| **P12** Unwired search shell | Control does nothing |

**Mapping old inventory IDs → target:**

| Old | Typical target |
|-----|----------------|
| P1, P2, P8 | **A** |
| P4 | **B1** |
| P3 | **B1** (migrate) |
| P7 | **B2** (or A if list grows) |
| P5 | **C** |
| P6 | **C** (migrate) |
| P11 | **D** |
| P9 | **E** |
| P10 | Keep as mini-A (pills) next to **C** on Income Statement |
| P12 | **B2** or remove UI |

---

## 2. Master matrix — now → should be

| # | Panel | Surface | Now | Should be | Action |
|---|-------|---------|-----|-----------|--------|
| 1 | Admin | Therapists | P1 ≈ A | **A** | Polish only (reference implementation) |
| 2 | Admin | Patients | P1 ≈ A | **A** | Polish only |
| 3 | Physio | Patients | P2 ≈ A | **A** (+ keep `#[Url]`) | Polish UX (guard / totals) |
| 4 | Admin | Storage | P1 ≈ A | **A** | Done — no change |
| 5 | Admin | Subscription Plans | P1 ≈ A | **A** | Done — optional Clear button |
| 6 | Admin | Plan details discounts | P1 ≈ A | **A** | Done — remove dead pagination noise optional |
| 7 | Admin | Billing payments table | P8 ≈ A | **A** | Done — matching count + unfiltered label |
| 8 | Physio | Billing payments table | P8 ≈ A | **A** | Done — matching count + Clear + clamp |
| 9 | Admin | Therapist sub history | P8 ≈ A | **A** | Done — Clear filters |
| 10 | Physio | Subscription history | P8 ≈ A | **A** | Done — Clear filters + empty-page clamp |
| 11 | Admin | Exercises library | **P3** → B1 | **B1** | Done — `admin.api.exercises` |
| 12 | Physio | Exercises library | P4 ≈ B1 | **B1** | Done — hardened |
| 13 | Admin | Exercise details session usage | **P3** → B1 | **B1** | Done — JSON + wire:ignore |
| 14 | Physio | Exercise details session usage | **P3** → B1 | **B1** | Done — JSON + wire:ignore |
| 15 | Physio | Appointments | P11 ≈ D | **D** | Done — dispatch on clear + Alpine typeahead |
| 16 | Admin | Analytics | P5 ≈ C | **C** | Done — Apply harden + All time donut |
| 17 | Physio | Analysis | P5 ≈ C | **C** | Done — Apply harden + canvas ignore |
| 18 | Physio | Income Statement | **P6** + P10 | **C** + type pills | Done — Apply Pattern C |
| 19 | Physio | Patient cases | P7 ≈ B2 | **B2** | Done — keep; A if list grows |
| 20 | Physio | Templates list | **P12** | **B2** | Done — Alpine `x-model` search |
| 21 | Both | Notifications | P9 ≈ E | **E** | Done — store modal flags |

---

## 3. Pattern A checklist (copy for every server table)

When implementing or auditing Pattern **A**, every item must be true:

- [ ] Filter props are Livewire public properties (not Alpine)
- [ ] Text: `wire:model.live.debounce.300ms`
- [ ] Selects/pills: `wire:model.live` or `$set` / `wire:click`
- [ ] Each `updated*` normalizes empty → `'all'` / `null` and calls `resetPage()` or `resetCursor()`
- [ ] Query goes through repository + DTO (no raw filter SQL in Blade/Page beyond calling service)
- [ ] Multi-filters compose in one query (AND)
- [ ] Clear filters resets all props + page
- [ ] Stat/total labels match reality (filtered vs unfiltered — name them honestly)
- [ ] **No** Alpine `$watch` driving the table query
- [ ] **No** `$wire` library fetch that remorphs the filter bar

**Reference implementations (copy from):**

| Screen | PHP | Blade |
|--------|-----|-------|
| Admin Therapists | `app/Filament/Admin/Pages/Therapist/Therapists.php` | `resources/views/filament/admin/TherapistPage/therapists.blade.php` |
| Admin Patients | `app/Filament/Admin/Pages/Patients.php` | `resources/views/filament/admin/pages/patients.blade.php` |
| Physio Patients | `app/Filament/Physio/Pages/PatientsList.php` | `resources/views/filament/physio/pages/patients.blade.php` |

---

## 4. Pattern B1 checklist (card / session grids)

- [ ] Filter state only in Alpine (`search`, selects, etc.)
- [ ] Refetch via `fetch(jsonUrl)` with query params — **not** `$wire.*` for filters
- [ ] AbortController or monotonic `fetchSeq` for stale responses
- [ ] Alpine root for filters + list is `wire:ignore` (or whole page island)
- [ ] After create/edit Livewire success: call Alpine `refreshLibraryFromJson()` / equivalent — do not remorph filters
- [ ] Load-more appends; filter change resets to page 1
- [ ] Clear filters resets Alpine state + refetch page 1
- [ ] All UI filters that affect the list are sent to the API (no half client / half server)

**Reference:** Physio Exercises — `public/js/filament/filament/exercises.js` + `physio.api.exercises` route (harden, then clone for Admin).

---

## 5. Pattern C checklist (dates)

- [ ] Period pills: immediate reload, clear custom dates
- [ ] Custom `dateFrom` / `dateTo`: `wire:model` **not** `.live` (or live only for enabling Apply)
- [ ] Apply disabled until both dates filled
- [ ] Apply click → validate → reload
- [ ] Incomplete Apply attempt: toast or inline error — **do not** silently use period while dates remain in inputs
- [ ] Clear range → back to period
- [ ] `wire:ignore` only on `<canvas>` (or chart host), not empty-state branch
- [ ] Every chart/metric that claims to respect the filter actually receives the filter DTO

---

## 6. Implementation batches (do in order)

### Batch 0 — Decide & document (no code)

- [ ] **T0.1** Confirm target matrix in §2 with team (especially: Admin Exercises → B1, Income → C).
- [ ] **T0.2** After merge, update [01] inventory “Should be” notes to point here.

---

### Batch 1 — Lock Pattern A (Patients / Therapists) — highest product priority

Goal: server-side filters you can trust. Minimal code change; treat as gold standard.

#### T1.1 Admin Therapists — audit & polish → **A**

| | |
|--|--|
| **Now** | P1 (already ≈ A) |
| **Target** | A |
| **Files** | `Therapists.php`, `therapists.blade.php` |
| **Tasks** | |
| | [x] Verify all four filters compose in one repo query |
| | [x] Verify every `updated*` calls `resetPage()` + clears cache |
| | [x] Verify Clear filters resets all four + page |
| | [x] Add/adjust Pest feature test: search + status + plan together |
| **Done when** | Changing any filter always returns correct AND-combined rows; no blank page after clear |

#### T1.2 Admin Patients — audit & polish → **A**

| | |
|--|--|
| **Now** | P1 ≈ A |
| **Target** | A |
| **Files** | `Patients.php`, `patients.blade.php` |
| **Tasks** | |
| | [x] Keep empty-page clamp after filter clear |
| | [x] Document therapistSearch as free-text (not ID pick) in UI hint if needed |
| | [x] Pest: search + therapistSearch + statusFilter together |
| **Done when** | Same as T1.1 |

#### T1.3 Physio Patients — harden → **A**

| | |
|--|--|
| **Now** | P2 ≈ A |
| **Target** | A (keep `#[Url]`) |
| **Files** | `PatientsList.php`, `patients.blade.php` |
| **Tasks** | |
| | [x] Keep `resetCursor()` on search/status |
| | [x] UX: show helper when search length 1 (“Type at least 2 characters”) **or** lower guard to 1 if product wants |
| | [x] Fix “Total Patients” card: use **unfiltered** caseload count (or rename to “Matching”) |
| | [x] Normalize `statusFilter === ''` → `null` so All pill highlights |
| | [x] Pest: URL `?q=&status=` round-trip |
| **Done when** | Cursor never stuck; totals honest; URL status never desyncs pills |

---

### Batch 2 — Nested table Pattern A polish

#### T2.1 AdminPaymentsTable — count honesty → **A**

| | |
|--|--|
| **Files** | `AdminPaymentsTable.php`, `admin-payments-table.blade.php` |
| **Tasks** | |
| | [x] Change total to filtered count **or** label “All payments (unfiltered)” |
| | [x] Keep live search/status/plan/order composition |
| **Done when** | Header number matches visible filter semantics |

#### T2.2 TherapistPaymentsTable — same → **A**

| | |
|--|--|
| **Files** | `TherapistPaymentsTable.php`, blade |
| **Tasks** | |
| | [x] Matching count follows filters; unfiltered total labeled when narrowed |
| | [x] Clear filters + empty-page clamp |
| **Done when** | Header number matches visible filter semantics |

#### T2.3 Subscription history tables (Admin + Physio) — verify → **A**

| | |
|--|--|
| **Tasks** | |
| | [x] Confirm `resetPage()` on every filter (already mostly true) |
| | [x] Optional Clear filters button for parity |
| **Done when** | No empty page after filter tighten |

---

### Batch 3 — Kill P3: migrate libraries / session usage to **B1** (critical)

#### T3.1 Physio Exercises — harden existing B1

| | |
|--|--|
| **Now** | P4 ≈ B1 |
| **Target** | B1 |
| **Files** | `exercises.js`, `exercises.blade.php`, `exercises-stats-filters.blade.php`, API route |
| **Tasks** | |
| | [x] Put Alpine root (filters + cards) in `wire:ignore` |
| | [x] After create/edit success: JSON refresh only (no filter remorph) |
| | [x] Remove or API-wire `contentFilter` (no half client filter) |
| | [x] Keep Abort/`fetchSeq` |
| **Done when** | Filtering never resets after modal save; counts match list |

#### T3.2 Admin Exercises — migrate P3 → **B1**

| | |
|--|--|
| **Now** | P3 (`$wire.fetchLibraryPage` remorph) |
| **Target** | B1 |
| **Files** | `Exercises.php`, `admin-exercises-list.js`, `exercises.blade.php`, new/admin JSON route if needed |
| **Tasks** | |
| | [x] Add Admin JSON library endpoint (mirror Physio) **or** reuse shared API with admin policy |
| | [x] Change JS: filter `$watch` → `fetch(json)` not `$wire.fetchLibraryPage` |
| | [x] Stop mutating Livewire public rows on filter fetch (or delete that path) |
| | [x] Alpine root `wire:ignore` |
| | [x] Keep rate limit on HTTP API if needed |
| | [x] Update `AdminExercisesPageTest` / rate-limit tests for new path |
| **Done when** | Multi-filter + typing never clears inputs; no Livewire remorph on filter |

#### T3.3 Admin session usage — migrate P3 → **B1**

| | |
|--|--|
| **Now** | P3 `$wire.loadSessionUsage` |
| **Target** | B1 |
| **Files** | `ExerciseDetails.php`, `admin-exercise-details.js`, session-usage blade, new JSON endpoint |
| **Tasks** | |
| | [x] JSON endpoint: exercise id + filters + page |
| | [x] Alpine `$watch` → `fetch` only |
| | [x] `wire:ignore` on session-usage Alpine island |
| | [x] Keep Reset filters |
| **Done when** | Filters survive edit-modal Livewire cycles |

#### T3.4 Physio session usage — migrate P3 → **B1**

| | |
|--|--|
| **Same as T3.3** for Physio files (`ExerciseDetails.php`, `exercises.js` detailsMode, physio session-usage blade) |
| **Done when** | Same as T3.3 |

---

### Batch 4 — Appointments Pattern **D**

#### T4.1 Appointments toolbar + calendar

| | |
|--|--|
| **Now** | P11 |
| **Target** | D |
| **Files** | `Appointments.php`, `appointments.blade.php` |
| **Tasks** | |
| | [x] In `updatedToolbarPatientSearch`: when clearing `toolbarSelectedPatientId`, also `dispatch('appointments-updated')` |
| | [x] Isolate patient typeahead Alpine (`wire:ignore` on dropdown island **or** drive open state without remorph loss) |
| | [x] Confirm status filter still dispatches (already does) |
| | [x] Pest/manual: select patient → type again → calendar shows unfiltered (or new selection), not stale patient |
| **Done when** | Status + patient always agree with calendar; dropdown usable repeatedly |

---

### Batch 5 — Dates Pattern **C**

#### T5.1 Admin Analytics → harden **C**

| | |
|--|--|
| **Files** | `Analytics.php`, `analytics.blade.php`, date resolver, chart JS |
| **Tasks** | |
| | [x] Disable Apply until both dates set |
| | [x] Incomplete Apply: error UI, do not leave lying inputs |
| | [x] Pass filter into subscription breakdown **or** label donut “All time” |
| | [x] Move `wire:ignore` to canvas only |
| **Done when** | Period + custom range always match every chart that claims to |

#### T5.2 Physio Analysis → harden **C**

| | |
|--|--|
| **Files** | `Analysis.php`, `analysis.blade.php` |
| **Tasks** | |
| | [x] Disable Apply until both dates set |
| | [x] Incomplete Apply: error UI, do not leave lying inputs |
| | [x] Move `wire:ignore` to canvas only |

#### T5.3 Income Statement — migrate P6 → **C**

| | |
|--|--|
| **Now** | P6 live auto when both set |
| **Target** | C (match Analytics) |
| **Files** | `IncomeStatement.php`, `income-statement.blade.php` |
| **Tasks** | |
| | [x] Change dates from live-auto to Apply button (reuse Analytics UX) |
| | [x] Remove confusing half-applied live behavior (`applyDateRangeIfComplete` as sole path) |
| | [x] Keep period pills immediate |
| | [x] Keep category type pills (P10) as-is |
| | [x] Fix chart `wire:ignore` to canvas only |
| **Done when** | Date UX matches Analytics; no silent period fallback with filled inputs |

---

### Batch 6 — Client leftovers (**B2** / remove)

#### T6.1 Physio Templates — P12 → **B2** or remove

| | |
|--|--|
| **Files** | `TemplatesList.php`, `templates.blade.php` |
| **Tasks** | |
| | [x] **Option A:** `x-model="search"` + filter `getDummyTemplates()` / real list in Alpine |
| | [ ] **Option B:** Delete search input until real data exists |
| **Done when** | No decorative non-working search |

#### T6.2 Patient cases — keep **B2**

| | |
|--|--|
| **Files** | `PatientCases.php`, `cases/index.blade.php` |
| **Tasks** | |
| | [x] Keep in-memory search if case count stays small |
| | [x] If cases grow large later: migrate to **A** (server query) — park as follow-up |
| **Done when** | Search bound and resets page (already) |
| **Follow-up** | When a patient routinely exceeds ~100 cases, migrate search/pagination to Pattern **A** (server query) |

#### T6.3 Notifications — keep **E**

| | |
|--|--|
| **Tasks** | |
| | [x] Optional: isolate Alpine modal flags from filter remorph |
| | [x] No pattern change required for v1 |

---

### Batch 7 — Cleanup & docs

- [x] **T7.1** Delete unused `$wire.fetchLibraryPage` / dead Apply methods if fully replaced.
- [x] **T7.2** Update [01] inventory: mark each surface with **Target** column status (Done / Pending).
- [x] **T7.3** Add short rule to `.cursor/rules` or forms-style decision doc: “Filters: A for tables, B1 for card libraries, C for analytics dates, ban P3.”
- [x] **T7.4** Run relevant Pest suites: Patients, Therapists, Exercises, Appointments, Analytics, Billing, Subscription history.

---

## 7. Suggested implementation order (one week sketch)

| Day | Work |
|-----|------|
| 1 | Batch 1 (Therapists + both Patients) — lock server tables |
| 2 | Batch 2 (payment counts) + Batch 4 (Appointments) |
| 3–4 | Batch 3 (Physio harden → Admin Exercises → session usage ×2) |
| 5 | Batch 5 (Analytics ×2 + Income → C) |
| 6 | Batch 6 + Batch 7 docs/tests |

---

## 8. Quick “what do I implement on this screen?” card

```
Is it Patients / Therapists / payments / history / storage / plan selects?
  → Pattern A (Livewire live → repo → reset page)

Is it exercise cards or session-usage table?
  → Pattern B1 (Alpine + JSON only, wire:ignore)

Is it analytics / income dates?
  → Pattern C (Apply + both dates, canvas-only ignore)

Is it appointments calendar?
  → Pattern D (dispatch on every filter change)

Is it templates / tiny list?
  → Pattern B2 or remove the control

Is it Alpine $watch → $wire.fetch/load?
  → STOP. Migrate to B1.
```

---

## 9. Out of scope (do not mix into this plan)

- Modal typeaheads (Add Patient, appointment form patient pick)
- Panel chrome `panel-page-search`
- Patient panel filters
- Redesigning filter **visual** CSS (unless required for Apply disabled state)

---

## 10. Definition of done (whole initiative)

- [x] No remaining **P3** surfaces (Admin Exercises + both session usages migrated to **B1**)
- [x] No remaining **P6** (Income uses **C**)
- [x] No remaining **P12** (Templates wired or search removed)
- [x] Patients + Therapists verified Pattern **A** with multi-filter Pest coverage
- [x] Appointments patient + status stay in sync with calendar
- [x] [01] inventory updated to reflect targets as Done
