# Filters inventory by pattern

**Updated:** 2026-07-16 (full repo scan — Admin + Physio Filament panels)  
**Companions:** [02] filters_bug_analysis.md · [03] filters_migration_plan.md (now → target + tasks)  
**Scope:** List / table / card / chart filters that narrow page data.  
**Out of scope:** Modal typeaheads (Add Patient, appointment form patient pick), panel chrome `panel-page-search` (nav page finder only), Patient panel.

---

## Pattern legend

| ID | Label | Mechanism |
|----|-------|-----------|
| **P1** | Livewire live search/select + `updated*` | `wire:model.live` (± debounce) → `updated*` → server re-query; usually `resetPage()` / `resetCursor()` |
| **P2** | Livewire live + `#[Url]` | Same as P1, filter state mirrored in query string |
| **P3** | Alpine → Livewire RPC | Alpine `x-model` / `$watch` → `$wire.fetch*` / `$wire.load*` (server filter); Alpine owns UI state |
| **P4** | Alpine → JSON `fetch` | Alpine filters → HTTP JSON API; load-more; little/no Livewire on filter change |
| **P5** | Apply-button date range + period pills | Period applies immediately; custom dates need Apply (or equivalent) |
| **P6** | Livewire live auto date-range | Dates `wire:model.live`; reload only when both sides set |
| **P7** | Livewire collection slice | Full collection in memory; PHP filter + offset page |
| **P8** | Nested Livewire table filters | Child `@livewire` component owns filters + (optional) pagination |
| **P9** | Livewire tabs / chips + load-more | Tab + date chips; sliding `loadedCount` window |
| **P10** | Livewire type pills | Pill buttons swap subset (e.g. income vs expense categories) |
| **P11** | Livewire live select + typeahead | Select + patient typeahead; external JS (calendar) refreshes on event |
| **P12** | UI shell unwired | Filter control rendered, not bound to Livewire/Alpine |

**Global chrome (not a list filter):** `panel-page-search` in Admin + Physio panel providers — Alpine client filter of **nav pages** only (`wire:ignore`). Does not filter any list below.

---

## Summary counts

| Pattern | Admin surfaces | Physio surfaces | Total |
|---------|----------------|-----------------|-------|
| P1 | 5 | 0 | 5 |
| P2 | 0 | 1 | 1 |
| P3 | 2 | 1 | 3 |
| P4 | 0 | 1 | 1 |
| P5 | 1 | 1 | 2 |
| P6 | 0 | 1 | 1 |
| P7 | 0 | 1 | 1 |
| P8 | 2 | 2 | 4 |
| P9 | 1 | 1 | 2 |
| P10 | 0 | 1* | 1* |
| P11 | 0 | 1 | 1 |
| P12 | 0 | 1 | 1 |

\*Income Statement categories section shares the page with P6.

**URL-tracked filters:** Physio Patients only (`q`, `status`).  
**Dedicated Clear filters button:** Admin Therapists, Patients, Storage, Payments, Exercises (Alpine); Physio Exercises, Exercise details session usage; others mostly “set back to All”.

---

## Admin panel — surfaces WITH filters

### 1. Therapists — **P1**

| Field | Detail |
|-------|--------|
| **PHP** | `app/Filament/Admin/Pages/Therapist/Therapists.php` |
| **Blade** | `resources/views/filament/admin/TherapistPage/therapists.blade.php` |
| **Props** | `search`, `status`, `planId`, `endingWithin` (defaults `'all'`) — no `#[Url]` |
| **Apply** | `wire:model.live.debounce.300ms` (search); `wire:model.live` (selects); `updated*` → normalize + `resetPage()` + drop cached list |
| **Pagination** | Yes — filters reset page |
| **Clear** | `clearFilters()` |

---

### 2. Patients — **P1**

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

### 3. Exercises (library cards) — **P3**

| Field | Detail |
|-------|--------|
| **PHP** | `app/Filament/Admin/Pages/Exercises.php` → `fetchLibraryPage()` |
| **Blade** | `resources/views/filament/admin/pages/exercises.blade.php` |
| **JS** | `public/js/filament/admin/admin-exercises-list.js` |
| **Props** | Alpine-only: `search`, `bodyArea`, `difficulty`, `activeFilter`, `defaultFilter` |
| **Apply** | `x-model` → `$watch` → debounced `$wire.fetchLibraryPage({...})` |
| **Pagination** | Alpine load-more; filter refetch forces page 1 |
| **Clear** | Alpine `clearFilters()` |
| **Notes** | Card grid + edit modal use `wire:ignore`; **Alpine filter root does not** |

---

### 4. Exercise details — session usage — **P3**

| Field | Detail |
|-------|--------|
| **PHP** | `app/Filament/Admin/Pages/ExerciseDetails.php` → `loadSessionUsage()` |
| **Blade** | `.../partials/exercise-details-session-usage.blade.php` |
| **JS** | `public/js/filament/admin/admin-exercise-details.js` |
| **Props** | Alpine `sessionUsage.filters`: `search`, `therapist_id` |
| **Apply** | `$watch` → `$wire.loadSessionUsage(id, page, filters)` |
| **Pagination** | Alpine client pages; filter → page 1 |
| **Clear** | `resetSessionUsageFilters()` / `clearSessionUsageFilters()` |

---

### 5. Subscription Plans — **P1** (no pagination)

| Field | Detail |
|-------|--------|
| **PHP** | `app/Filament/Admin/Pages/SubscriptionPlans.php` |
| **Blade** | `resources/views/filament/admin/pages/subscription-plans.blade.php` |
| **Props** | `statusFilter`, `billingPeriodFilter` |
| **Apply** | `wire:model.live` → `updated*` → `listFiltered` |
| **Clear** | None (set selects to All) |

---

### 6. Plan details — discounts — **P1**

| Field | Detail |
|-------|--------|
| **PHP** | `app/Filament/Admin/Pages/PlanDetails.php` |
| **Blade** | `resources/views/filament/admin/pages/plan-details.blade.php` |
| **Props** | `discountTypeFilter`, `discountStatusFilter` |
| **Apply** | `wire:model.live`; applied in `getViewData()` via `listForPlan` |
| **Pagination** | `WithPagination` + `resetPage()` present; discount UI not actually paginated |
| **Clear** | None |

---

### 7. Analytics — **P5**

| Field | Detail |
|-------|--------|
| **PHP** | `app/Filament/Admin/Pages/Analytics.php` |
| **Blade** | `resources/views/filament/admin/pages/analytics.blade.php` |
| **Props** | `period`, `dateFrom`, `dateTo` |
| **Apply** | Period pills: `setPeriod` / `updatedPeriod` (clears dates). Dates: `wire:model` (not live) + Apply `applyFilters` |
| **Clear** | `clearDateRange()` |
| **Charts** | Canvas wraps use `wire:ignore`; refresh via `$wire.on('admin-analytics-updated')` |

---

### 8. Storage — **P1** (search only)

| Field | Detail |
|-------|--------|
| **PHP** | `app/Filament/Admin/Pages/Storage/StoragePage.php` |
| **Blade** | `resources/views/filament/admin/pages/storage.blade.php` |
| **Props** | `search` |
| **Apply** | `wire:model.live.debounce.300ms` → `updatedSearch` |
| **Clear** | `clearFilters()` |

---

### 9. Billing → AdminPaymentsTable — **P8**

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

### 10. Therapist details → TherapistSubscriptionHistoryTable — **P8**

| Field | Detail |
|-------|--------|
| **PHP** | `app/Filament/Admin/Livewire/TherapistSubscriptionHistoryTable.php` |
| **Blade** | `resources/views/filament/admin/livewire/therapist-subscription-history-table.blade.php` |
| **Props** | `subscriptionSearch`, `subscriptionStatusFilter` |
| **Apply** | Live debounce / live select; `updated*` → `resetPage()` |
| **Pagination** | Yes |
| **Clear** | None |

---

### 11. Notifications — **P9**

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

### 1. Patients — **P2**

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

### 2. Appointments — **P11**

| Field | Detail |
|-------|--------|
| **PHP** | `app/Filament/Physio/Pages/Appointments.php` |
| **Blade** | `resources/views/filament/physio/pages/appointments.blade.php` |
| **Props** | `statusFilter`; `toolbarPatientSearch`, `toolbarSelectedPatientId`, `toolbarPatientResults` |
| **Apply** | Status live → `appointments-updated`. Patient typeahead live debounce; select/clear dispatch event. Calendar `wire:ignore` + `$wire.on('appointments-updated')` |
| **Clear** | `clearToolbarPatient()`; status → All |

---

### 3. Exercises — **P4**

| Field | Detail |
|-------|--------|
| **PHP** | `Pages/Exercises.php` (seed only) |
| **Blade** | `pages/exercises.blade.php` + `partials/exercises-stats-filters.blade.php` |
| **JS** | `public/js/filament/filament/exercises.js` |
| **Props** | Alpine: `search`, `librarySource`, `activeStatus`, `selectedBodyArea`, `selectedDifficulty`, `contentFilter` |
| **Apply** | `$watch` → `fetch(route('physio.api.exercises'))` with query params |
| **Pagination** | Server page 1 on filter; load-more append |
| **Clear** | Alpine `clearFilters()` |
| **Notes** | Primary filters hit JSON API (avoids Livewire remorph). `contentFilter` is client-only if used |

---

### 4. Exercise details — session usage — **P3**

| Field | Detail |
|-------|--------|
| **PHP** | `Pages/ExerciseDetails.php` → `loadSessionUsage()` |
| **Blade** | `partials/physio-exercise-details-session-usage.blade.php` |
| **JS** | `public/js/filament/filament/exercises.js` (`detailsMode`) |
| **Props** | Alpine: `search`, `patient_user_id`, `injury_id`, `date_preset`, `date_from`, `date_to` |
| **Apply** | `$watch` → `$wire.loadSessionUsage(..., page=1, filters)` |
| **Clear** | `resetSessionUsageFilters()` |

---

### 5. Analytics (Analysis) — **P5**

| Field | Detail |
|-------|--------|
| **PHP** | `app/Filament/Physio/Pages/Analysis.php` |
| **Blade** | `resources/views/filament/physio/pages/analysis.blade.php` |
| **Props** | `period`, `dateFrom`, `dateTo` |
| **Apply** | Same Apply + period pattern as Admin Analytics |
| **Clear** | `clearDateRange()` |

---

### 6. Income Statement — **P6** + **P10**

| Field | Detail |
|-------|--------|
| **PHP** | `Pages/Finance/IncomeStatement.php` |
| **Blade** | `pages/finance/income-statement.blade.php` + `partials/categories-section.blade.php` |
| **Props** | Statement: `period`, `dateFrom`, `dateTo`, cursor/page. Categories: `categoryFilterType` |
| **Apply** | Period pills immediate. Dates `wire:model.live` → `applyDateRangeIfComplete()` when **both** filled. `applyFilters()` exists in PHP but **unused in Blade**. Category pills: `setCategoryFilterType` |
| **Clear** | `clearDateRange()` |

---

### 7. Patient cases — **P7**

| Field | Detail |
|-------|--------|
| **PHP** | `Patients/Pages/PatientCases.php` |
| **Blade** | `patients/cases/index.blade.php` |
| **Props** | `search`, `page`, `perPage` |
| **Apply** | Live debounce → in-memory `str_contains` on case title; `updatedSearch` → page 1 |
| **Clear** | Empty search |

---

### 8. Billing → TherapistPaymentsTable — **P8**

| Field | Detail |
|-------|--------|
| **PHP** | `Livewire/TherapistPaymentsTable.php` |
| **Blade** | `livewire/therapist-payments-table.blade.php` |
| **Props** | `paymentStatusFilter`, `paymentOrderFilter`, `paymentPerPage` |
| **Apply** | Live selects → `resetPage()` |
| **Clear** | Implicit (All statuses) |

---

### 9. Subscription → SubscriptionHistoryTable — **P8**

| Field | Detail |
|-------|--------|
| **PHP** | `Livewire/SubscriptionHistoryTable.php` |
| **Blade** | `livewire/subscription-history-table.blade.php` |
| **Props** | `subscriptionRecordTypeFilter`, `subscriptionOrderFilter`, `subscriptionDateFilter`, `subscriptionPerPage` |
| **Apply** | Live selects → `resetPage()` |
| **Clear** | Implicit (All records / All dates) |

---

### 10. Notifications — **P9**

Same shared `BaseNotificationsPage` + `notifications.blade.php` as Admin.

---

### 11. Templates list — **P12** (broken shell)

| Field | Detail |
|-------|--------|
| **PHP** | `Pages/TemplatesList.php` |
| **Blade** | `pages/templates.blade.php` |
| **UI** | `<input type="search" name="templates_search" …>` — **no** `wire:model` / `x-model` / JS |
| **Data** | `getDummyTemplates()` static catalog |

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

## Cross-panel pattern map (quick)

| Concern | Admin approach | Physio approach |
|---------|----------------|-----------------|
| Patient list | P1 Livewire (no URL) | P2 Livewire + `#[Url]` + cursor |
| Exercise library | P3 Alpine → `$wire` | P4 Alpine → JSON API |
| Exercise session usage | P3 Alpine → `$wire` | P3 Alpine → `$wire` |
| Analytics | P5 Apply dates | P5 Apply dates |
| Finance dates | — | P6 Live auto (both required) |
| Payments | P8 nested | P8 nested |
| Notifications | P9 shared | P9 shared |

---

## Scan notes

1. **Many patterns, no single standard** — same product concern (narrow a list) is implemented 8+ ways.  
2. **`panel-page-search` is never used as a list filter** — easy to confuse with page search inputs.  
3. **Only one URL-synced list** — Physio Patients; everything else loses filter state on hard reload.  
4. **Alpine-owned libraries (P3/P4)** are the outlier vs pure Livewire lists (P1/P2/P8) — highest morph/race risk (see bug report).  
5. Counts are **filter surfaces** (one toolbar/section each), not Filament page count.
