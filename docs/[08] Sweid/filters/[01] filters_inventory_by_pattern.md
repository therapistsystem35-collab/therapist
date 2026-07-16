# Filters inventory by pattern

**Updated:** 2026-07-16 (post-migration inventory — all 21 surfaces **Done**)  
**Companions:** [02] filters_bug_analysis.md · [03] filters_migration_plan.md (target patterns + tasks)  
**Scope:** List / table / card / chart filters that narrow page data.  
**Out of scope:** Modal typeaheads (Add Patient, appointment form patient pick), panel chrome `panel-page-search` (nav page finder only), Patient panel.

---

## Migration status

All filter surfaces have reached their target pattern. See [03] filters_migration_plan.md for implementation checklists.

| # | Panel | Surface | Now (legacy P#) | Target | Status |
|---|-------|---------|-----------------|--------|--------|
| 1 | Admin | Therapists | P1 | **A** | Done |
| 2 | Admin | Patients | P1 | **A** | Done |
| 3 | Physio | Patients | P2 | **A** (+ `#[Url]`) | Done |
| 4 | Admin | Storage | P1 | **A** | Done |
| 5 | Admin | Subscription Plans | P1 | **A** | Done |
| 6 | Admin | Plan details discounts | P1 | **A** | Done |
| 7 | Admin | Billing payments table | P8 | **A** | Done |
| 8 | Physio | Billing payments table | P8 | **A** | Done |
| 9 | Admin | Therapist sub history | P8 | **A** | Done |
| 10 | Physio | Subscription history | P8 | **A** | Done |
| 11 | Admin | Exercises library | P3 | **B1** | Done |
| 12 | Physio | Exercises library | P4 | **B1** | Done |
| 13 | Admin | Exercise details session usage | P3 | **B1** | Done |
| 14 | Physio | Exercise details session usage | P3 | **B1** | Done |
| 15 | Physio | Appointments | P11 | **D** | Done |
| 16 | Admin | Analytics | P5 | **C** | Done |
| 17 | Physio | Analysis | P5 | **C** | Done |
| 18 | Physio | Income Statement | P6 + P10 | **C** + type pills | Done |
| 19 | Physio | Patient cases | P7 | **B2** | Done |
| 20 | Physio | Templates list | P12 | **B2** | Done |
| 21 | Both | Notifications | P9 | **E** | Done |

---

## Target patterns (current standard)

Use **A–E** when implementing or auditing filters. Full rules and checklists: [03] filters_migration_plan.md §1.

| Target | Name | Surfaces (this repo) |
|--------|------|----------------------|
| **A** | Server Livewire table | Therapists, Patients (both panels), Storage, plan lists, payments, subscription history |
| **B1** | Alpine → JSON API | Exercise libraries + session-usage grids (Admin + Physio) |
| **B2** | Alpine / Livewire in-memory | Patient cases, Templates list |
| **C** | Apply date range + period pills | Analytics, Analysis, Income Statement |
| **D** | Livewire + external JS consumer | Appointments calendar |
| **E** | Livewire chips + load-more | Notifications (shared) |

---

## Legacy pattern legend (historical)

Pre-migration inventory IDs. **P3, P6, and P12 have zero remaining surfaces** — migrate away if found in new code.

| ID | Label | Mechanism |
|----|-------|-----------|
| **P1** | Livewire live search/select + `updated*` | `wire:model.live` (± debounce) → `updated*` → server re-query; usually `resetPage()` / `resetCursor()` |
| **P2** | Livewire live + `#[Url]` | Same as P1, filter state mirrored in query string |
| **P3** | Alpine → Livewire RPC | Alpine `x-model` / `$watch` → `$wire.fetch*` / `$wire.load*` — **banned**; migrated to **B1** |
| **P4** | Alpine → JSON `fetch` | Alpine filters → HTTP JSON API; load-more; little/no Livewire on filter change → now **B1** |
| **P5** | Apply-button date range + period pills | Period applies immediately; custom dates need Apply → now **C** |
| **P6** | Livewire live auto date-range | Dates `wire:model.live`; reload only when both sides set — **banned**; migrated to **C** |
| **P7** | Livewire collection slice | Full collection in memory; PHP filter + offset page → now **B2** |
| **P8** | Nested Livewire table filters | Child `@livewire` component owns filters + (optional) pagination → now **A** |
| **P9** | Livewire tabs / chips + load-more | Tab + date chips; sliding `loadedCount` window → now **E** |
| **P10** | Livewire type pills | Pill buttons swap subset (e.g. income vs expense categories) — kept beside **C** on Income Statement |
| **P11** | Livewire live select + typeahead | Select + patient typeahead; external JS (calendar) refreshes on event → now **D** |
| **P12** | UI shell unwired | Filter control rendered, not bound — **banned**; migrated to **B2** |

**Global chrome (not a list filter):** `panel-page-search` in Admin + Physio panel providers — Alpine client filter of **nav pages** only (`wire:ignore`). Does not filter any list below.

---

## Summary counts

### By target pattern (current)

| Target | Admin surfaces | Physio surfaces | Total |
|--------|----------------|-----------------|-------|
| **A** | 7 | 3 | 10 |
| **B1** | 2 | 2 | 4 |
| **B2** | 0 | 2 | 2 |
| **C** | 1 | 2 | 3 |
| **D** | 0 | 1 | 1 |
| **E** | 1 | 1 | 2* |

\*Notifications counted once per panel in the matrix (row 21 = shared surface).

### Legacy patterns remaining

| Pattern | Count | Notes |
|---------|-------|-------|
| P3 | **0** | Admin Exercises + both session usages → **B1** |
| P6 | **0** | Income Statement → **C** (Apply dates) |
| P12 | **0** | Templates → **B2** (`x-model` search) |

**URL-tracked filters:** Physio Patients only (`q`, `status`).  
**Dedicated Clear filters button:** Admin Therapists, Patients, Storage, Payments, Exercises (Alpine); Physio Exercises, Exercise details session usage, payments, subscription history; others mostly “set back to All”.

---

## Admin panel — surfaces WITH filters

### 1. Therapists — **A** (was P1) · Done

| Field | Detail |
|-------|--------|
| **PHP** | `app/Filament/Admin/Pages/Therapist/Therapists.php` |
| **Blade** | `resources/views/filament/admin/TherapistPage/therapists.blade.php` |
| **Props** | `search`, `status`, `planId`, `endingWithin` (defaults `'all'`) — no `#[Url]` |
| **Apply** | `wire:model.live.debounce.300ms` (search); `wire:model.live` (selects); `updated*` → normalize + `resetPage()` + drop cached list |
| **Pagination** | Yes — filters reset page |
| **Clear** | `clearFilters()` |

---

### 2. Patients — **A** (was P1) · Done

| Field | Detail |
|-------|--------|
| **PHP** | `app/Filament/Admin/Pages/Patients.php` |
| **Blade** | `resources/views/filament/admin/pages/patients.blade.php` |
| **Props** | `search`, `therapistSearch`, `statusFilter` — no `#[Url]` |
| **Apply** | Live debounce / live select; `updated*` → `resetPage()`; DTO `AdminPatientFilterData` |
| **Pagination** | Yes — also clamps page if past last after clear |
| **Clear** | `clearFilters()` |

*Related (not list filter):* Add Patient modal search on same page.

---

### 3. Exercises (library cards) — **B1** (was P3) · Done

| Field | Detail |
|-------|--------|
| **PHP** | `app/Filament/Admin/Pages/Exercises.php` (create/edit/delete only) |
| **Blade** | `resources/views/filament/admin/pages/exercises.blade.php` |
| **JS** | `public/js/filament/admin/admin-exercises-list.js` |
| **API** | `admin.api.exercises` JSON endpoint |
| **Props** | Alpine-only: `search`, `bodyArea`, `difficulty`, `activeFilter`, `defaultFilter` |
| **Apply** | `x-model` → `$watch` → debounced `fetch(route('admin.api.exercises'))` with query params — **not** `$wire.fetchLibraryPage` |
| **Pagination** | Alpine load-more; filter refetch forces page 1 |
| **Clear** | Alpine `clearFilters()` |
| **Notes** | Filter bar + card grid in `wire:ignore` island; Livewire only for modals |

---

### 4. Exercise details — session usage — **B1** (was P3) · Done

| Field | Detail |
|-------|--------|
| **PHP** | `app/Filament/Admin/Pages/ExerciseDetails.php` (page shell only) |
| **Blade** | `.../partials/exercise-details-session-usage.blade.php` |
| **JS** | `public/js/filament/admin/admin-exercise-details.js` |
| **API** | `admin-api/exercises/{id}/session-usage` JSON endpoint |
| **Props** | Alpine `sessionUsage.filters`: `search`, `therapist_id` |
| **Apply** | `$watch` → `fetch(jsonUrl)` with filters + page — **not** `$wire.loadSessionUsage` |
| **Pagination** | Alpine client pages; filter → page 1 |
| **Clear** | `resetSessionUsageFilters()` / `clearSessionUsageFilters()` |
| **Notes** | Session-usage Alpine island is `wire:ignore` |

---

### 5. Subscription Plans — **A** (was P1) · Done

| Field | Detail |
|-------|--------|
| **PHP** | `app/Filament/Admin/Pages/SubscriptionPlans.php` |
| **Blade** | `resources/views/filament/admin/pages/subscription-plans.blade.php` |
| **Props** | `statusFilter`, `billingPeriodFilter` |
| **Apply** | `wire:model.live` → `updated*` → `listFiltered` |
| **Clear** | None (set selects to All) |

---

### 6. Plan details — discounts — **A** (was P1) · Done

| Field | Detail |
|-------|--------|
| **PHP** | `app/Filament/Admin/Pages/PlanDetails.php` |
| **Blade** | `resources/views/filament/admin/pages/plan-details.blade.php` |
| **Props** | `discountTypeFilter`, `discountStatusFilter` |
| **Apply** | `wire:model.live`; applied in `getViewData()` via `listForPlan` |
| **Pagination** | `WithPagination` + `resetPage()` present; discount UI not actually paginated |
| **Clear** | None |

---

### 7. Analytics — **C** (was P5) · Done

| Field | Detail |
|-------|--------|
| **PHP** | `app/Filament/Admin/Pages/Analytics.php` |
| **Blade** | `resources/views/filament/admin/pages/analytics.blade.php` |
| **Props** | `period`, `dateFrom`, `dateTo` |
| **Apply** | Period pills: `setPeriod` / `updatedPeriod` (clears dates). Dates: `wire:model` (not live) + Apply `applyFilters` — disabled until both dates set |
| **Clear** | `clearDateRange()` |
| **Charts** | `wire:ignore` on canvas only; refresh via `$wire.on('admin-analytics-updated')` |

---

### 8. Storage — **A** (was P1) · Done

| Field | Detail |
|-------|--------|
| **PHP** | `app/Filament/Admin/Pages/Storage/StoragePage.php` |
| **Blade** | `resources/views/filament/admin/pages/storage.blade.php` |
| **Props** | `search` |
| **Apply** | `wire:model.live.debounce.300ms` → `updatedSearch` |
| **Clear** | `clearFilters()` |

---

### 9. Billing → AdminPaymentsTable — **A** (was P8) · Done

| Field | Detail |
|-------|--------|
| **Host** | `Pages/Billing.php` (no filter props) |
| **PHP** | `app/Filament/Admin/Livewire/AdminPaymentsTable.php` |
| **Blade** | `resources/views/filament/admin/livewire/admin-payments-table.blade.php` |
| **Props** | `paymentSearch`, `paymentStatusFilter`, `paymentPlanFilter`, `paymentOrderFilter` |
| **Apply** | Live debounce / live selects; re-query in `render()` via `listAll` |
| **Pagination** | None (full filtered collection) |
| **Clear** | `clearFilters()` |

---

### 10. Therapist details → TherapistSubscriptionHistoryTable — **A** (was P8) · Done

| Field | Detail |
|-------|--------|
| **PHP** | `app/Filament/Admin/Livewire/TherapistSubscriptionHistoryTable.php` |
| **Blade** | `resources/views/filament/admin/livewire/therapist-subscription-history-table.blade.php` |
| **Props** | `subscriptionSearch`, `subscriptionStatusFilter` |
| **Apply** | Live debounce / live select; `updated*` → `resetPage()` |
| **Pagination** | Yes |
| **Clear** | None |

---

### 11. Notifications — **E** (was P9) · Done

| Field | Detail |
|-------|--------|
| **PHP** | `Admin/Pages/Notifications.php` → `Shared/Pages/BaseNotificationsPage.php` |
| **Blade** | `resources/views/filament/shared/pages/notifications.blade.php` |
| **Props** | `activeTab`, `activeDateRange`, `customFrom`, `customTo`, `loadedCount` |
| **Apply** | Tabs/presets: `wire:click`; custom dates: `wire:model.live` |
| **Pagination** | Load-more window; tab/date resets to 15 |
| **Clear** | `clearDateRange()` |

---

## Physio panel — surfaces WITH filters

### 1. Patients — **A** (was P2) · Done

| Field | Detail |
|-------|--------|
| **PHP** | `app/Filament/Physio/Pages/PatientsList.php` |
| **Blade** | `resources/views/filament/physio/pages/patients.blade.php` |
| **Props** | `search` `#[Url(as: 'q')]`; `statusFilter` `#[Url(as: 'status')]` (`null` / `active` / `inactive`) |
| **Apply** | Live debounce search; status pills `$set`; `updated*` → `resetCursor()` |
| **Pagination** | Cursor — filter clears cursor + page 1 |
| **Clear** | Status “All”; empty search |
| **Guard** | Search ignored until ≥ 2 characters |

---

### 2. Appointments — **D** (was P11) · Done

| Field | Detail |
|-------|--------|
| **PHP** | `app/Filament/Physio/Pages/Appointments.php` |
| **Blade** | `resources/views/filament/physio/pages/appointments.blade.php` |
| **Props** | `statusFilter`; `toolbarPatientSearch`, `toolbarSelectedPatientId`, `toolbarPatientResults` |
| **Apply** | Status live → `appointments-updated`. Patient typeahead live debounce; select/clear dispatch event (including on clear). Calendar `wire:ignore` + `$wire.on('appointments-updated')` |
| **Clear** | `clearToolbarPatient()` dispatches refresh; status → All |

---

### 3. Exercises — **B1** (was P4) · Done

| Field | Detail |
|-------|--------|
| **PHP** | `Pages/Exercises.php` (seed only) |
| **Blade** | `pages/exercises.blade.php` + `partials/exercises-stats-filters.blade.php` |
| **JS** | `public/js/filament/filament/exercises.js` |
| **API** | `physio.api.exercises` JSON endpoint |
| **Props** | Alpine: `search`, `librarySource`, `activeStatus`, `selectedBodyArea`, `selectedDifficulty`, `contentFilter` |
| **Apply** | `$watch` → `fetch(route('physio.api.exercises'))` with query params |
| **Pagination** | Server page 1 on filter; load-more append |
| **Clear** | Alpine `clearFilters()` |
| **Notes** | Filter bar + cards in `wire:ignore`; JSON refresh after modal save |

---

### 4. Exercise details — session usage — **B1** (was P3) · Done

| Field | Detail |
|-------|--------|
| **PHP** | `Pages/ExerciseDetails.php` (page shell only) |
| **Blade** | `partials/physio-exercise-details-session-usage.blade.php` |
| **JS** | `public/js/filament/filament/exercises.js` (`detailsMode`) |
| **API** | `physio-api/exercises/{id}/session-usage` JSON endpoint |
| **Props** | Alpine: `search`, `patient_user_id`, `injury_id`, `date_preset`, `date_from`, `date_to` |
| **Apply** | `$watch` → `fetch(jsonUrl)` with filters + page — **not** `$wire.loadSessionUsage` |
| **Clear** | `resetSessionUsageFilters()` |
| **Notes** | Session-usage Alpine island is `wire:ignore` |

---

### 5. Analytics (Analysis) — **C** (was P5) · Done

| Field | Detail |
|-------|--------|
| **PHP** | `app/Filament/Physio/Pages/Analysis.php` |
| **Blade** | `resources/views/filament/physio/pages/analysis.blade.php` |
| **Props** | `period`, `dateFrom`, `dateTo` |
| **Apply** | Period pills immediate. Custom dates: `wire:model` (not live) + Apply — disabled until both dates set |
| **Clear** | `clearDateRange()` |
| **Charts** | `wire:ignore` on canvas only |

---

### 6. Income Statement — **C** + type pills (was P6 + P10) · Done

| Field | Detail |
|-------|--------|
| **PHP** | `Pages/Finance/IncomeStatement.php` |
| **Blade** | `pages/finance/income-statement.blade.php` + `partials/categories-section.blade.php` |
| **Props** | Statement: `period`, `dateFrom`, `dateTo`, cursor/page. Categories: `categoryFilterType` |
| **Apply** | Period pills immediate. Custom dates: `wire:model` (not live) + Apply `applyFilters` — disabled until both dates set (matches Analytics). Category pills: `setCategoryFilterType` |
| **Clear** | `clearDateRange()` |
| **Charts** | `wire:ignore` on canvas only |

---

### 7. Patient cases — **B2** (was P7) · Done

| Field | Detail |
|-------|--------|
| **PHP** | `Patients/Pages/PatientCases.php` |
| **Blade** | `patients/cases/index.blade.php` |
| **Props** | `search`, `page`, `perPage` |
| **Apply** | Live debounce → in-memory `str_contains` on case title; `updatedSearch` → page 1 |
| **Clear** | Empty search |

---

### 8. Billing → TherapistPaymentsTable — **A** (was P8) · Done

| Field | Detail |
|-------|--------|
| **PHP** | `Livewire/TherapistPaymentsTable.php` |
| **Blade** | `livewire/therapist-payments-table.blade.php` |
| **Props** | `paymentStatusFilter`, `paymentOrderFilter`, `paymentPerPage` |
| **Apply** | Live selects → `resetPage()` |
| **Clear** | Implicit (All statuses) |

---

### 9. Subscription → SubscriptionHistoryTable — **A** (was P8) · Done

| Field | Detail |
|-------|--------|
| **PHP** | `Livewire/SubscriptionHistoryTable.php` |
| **Blade** | `livewire/subscription-history-table.blade.php` |
| **Props** | `subscriptionRecordTypeFilter`, `subscriptionOrderFilter`, `subscriptionDateFilter`, `subscriptionPerPage` |
| **Apply** | Live selects → `resetPage()` |
| **Clear** | Implicit (All records / All dates) |

---

### 10. Notifications — **E** (was P9) · Done

Same shared `BaseNotificationsPage` + `notifications.blade.php` as Admin.

---

### 11. Templates list — **B2** (was P12) · Done

| Field | Detail |
|-------|--------|
| **PHP** | `Pages/TemplatesList.php` |
| **Blade** | `pages/templates.blade.php` |
| **UI** | `<input type="search" x-model="search">` — Alpine filters catalog by name/description |
| **Data** | `getDummyTemplates()` static catalog seeded into Alpine `catalog` |

---

## Pages with NO list filters

### Admin

| Screen | Notes |
|--------|-------|
| Dashboard | Stats only |
| Templates | Full list, no search UI |
| Therapist details (page shell) | Filters only on nested subscription table |
| TherapistQuotaLimitsTable / TherapistValidityDaysTable | Paginated, no filter UI |
| Patient detail | Detail/edit |
| Subscription Plans View Mode | Preview |
| System settings | Forms |
| Billing page shell | Filters on nested table |
| Errors / Logs Filament pages | Removed (LogBull external) |

### Physio

| Screen | Notes |
|--------|-------|
| Dashboard | No filters |
| Settings | Forms |
| Patient profile / folder / histories / files / assessments / templates | No list filters |
| Case detail / session detail | Session detail has per-page only |
| Billing / Subscription shells | Filters on nested tables |
| Template details / edit / preview | No list filters |

---

## Cross-panel pattern map (current targets)

| Concern | Admin | Physio |
|---------|-------|--------|
| Patient list | **A** Livewire (no URL) | **A** Livewire + `#[Url]` + cursor |
| Exercise library | **B1** Alpine → `admin.api.exercises` | **B1** Alpine → `physio.api.exercises` |
| Exercise session usage | **B1** Alpine → JSON API | **B1** Alpine → JSON API |
| Analytics / dates | **C** Apply dates | **C** Apply dates (Analysis + Income) |
| Income category pills | — | **C** + type pills (P10 retained) |
| Payments / history tables | **A** nested Livewire | **A** nested Livewire |
| Appointments | — | **D** Livewire + calendar dispatch |
| Small catalogs | — | **B2** (cases, templates) |
| Notifications | **E** shared | **E** shared |

---

## Scan notes

1. **All 21 surfaces migrated** — targets **A–E** are the current standard; legacy P1–P12 retained for history only.  
2. **`panel-page-search` is never used as a list filter** — easy to confuse with page search inputs.  
3. **Only one URL-synced list** — Physio Patients; everything else loses filter state on hard reload.  
4. **No remaining P3 / P6 / P12** — exercise libraries and session usage use **B1** JSON; Income uses **C** Apply; Templates wired as **B2**.  
5. Counts are **filter surfaces** (one toolbar/section each), not Filament page count.
