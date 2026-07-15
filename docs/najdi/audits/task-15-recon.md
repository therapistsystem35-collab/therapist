# Task 15 Recon — Client-Side Filtering / Business Logic Audit

**Scope:** Admin, Physio, Patient panels — JS files under `public/js/filament/`, Vite panel scripts, and inline `<script>` / `@script` blocks in Filament views.  
**Branch:** `dev`  
**Date:** 2026-07-15  
**Mode:** Phase 1 recon only (no code changes).

---

## Verdict (read this first)

| Question | Answer |
|---|---|
| Confirmed filter violations in **active** code? | **Yes — 2 primary, 1 secondary** |
| Worst offender (known)? | **`PlanStatusFilterJS.js`** — pure DOM hide/show; repo loads everything |
| Second primary violation? | **Physio exercise details session-usage** — full row set loaded once; Alpine filters/paginates client-side |
| Are Admin/Physio exercise **library** filters server-side? | **Yes** — Admin via `$wire.fetchLibraryPage`, Physio via `ExerciseLibraryJsonController` |
| Patient panel violations? | **None active** — no custom page JS; notifications use Livewire tabs |
| Orphaned JS in `_orphaned/`? | **Historical violations, not wired** — safe to ignore until re-linked |

**Primary violations to fix in Phase 2:** Subscription Plans status/billing filters; Physio exercise-details session usage filters/pagination.

**Secondary / cleanup:** redundant client-side sort after server `orderBy('name')`; dead `contentFilter` path in `exercises.js`; therapist subscription `estimatedTotal()` preview math; template builder prototype state in `edit-template.js` (data ownership, not filtering).

---

## Classification key

| Label | Meaning |
|---|---|
| **OK** | Presentation/interaction only, or filter/search correctly round-trips to repo/service |
| **Violation** | Filter, search, sort, paginate, or business-rule decisions on server-origin data stay in JS |
| **Borderline** | UX typeahead on a small preloaded option set (not table rows) — acceptable today, watch if lists grow |
| **Quarantined** | File under `_orphaned/` — not referenced by views |
| **Dead UI** | Markup suggests filtering but no JS/Livewire binding |

---

## Admin panel

| File / script | Page(s) | What it does | Class | Repo / service today |
|---|---|---|---|---|
| `SubscriptionPlans/PlanStatusFilterJS.js` | Subscription Plans | Reads `#plan-status-filter` / `#plan-billing-filter`; toggles `display` on cards + comparison columns via `data-subscription-plan-*` | **Violation** | `ISubscriptionPlanRepository::listAll(null)` — no status/billing filter applied; billing-period query **does not exist** |
| `subscription-plans.blade.php` (inline Alpine) | Subscription Plans | Modal edit/create draft mapping; syncs `plansById` JSON payload | OK | CRUD via Actions + repo |
| `admin/admin-exercises-list.js` | Exercises | Alpine filter UI → debounced `$wire.fetchLibraryPage(...)`; modals; label formatting | OK | `ExerciseRepository::paginateForAdminCardList(ExerciseLibraryQueryData)` applies search/body/difficulty/active/default in SQL |
| `admin/admin-exercises-list.js` (`sortExercisesByName`) | Exercises | Re-sorts fetched rows by name in browser | **Minor violation** | Repo already `orderBy('name')` — redundant client sort |
| `admin/admin-exercise-details.js` | Exercise details | Session-usage filters → `$wire.loadSessionUsage(...)` | OK | `SessionExerciseRepository::paginateForExerciseWithSessionContext` + `statsForExerciseWithSessionContext` |
| `Therapist/therapist-create-form.js` | Therapist create modal (shared) | Client validation mirroring PHP rules | OK | Server validates on submit |
| `Therapist/therapist-plan-subscription-form.js` | Therapist details | Validation + `estimatedTotal()` discount math for modal preview | **Secondary violation** (business rule) | Server computes price on assign; JS preview can drift |
| `form-modal-validation.js` | Shared modals | Generic client validation helper | OK | Mirrors server rules pre-submit |
| `loading-actions.js` | All panels (shared hook) | Nav progress bar, `tlRunWire` submit guard | OK | N/A |
| `shared/panel-page-search-scripts.blade.php` | Admin + Physio chrome | Filters static nav page list for ⌘K search | OK | Not domain data — Filament nav metadata |
| `admin/pages/templates.blade.php` (inline Alpine) | Templates | Edit modal draft from `window.adminTemplatesPayload`; submit via Livewire | OK | `Template` list from Livewire; no list filter UI |
| `admin/pages/plan-details.blade.php` (inline Alpine) | Plan details | View modals; discount filters use `wire:model.live` | OK | Discount rows filtered server-side on page |
| `admin/pages/patients.blade.php` | Patients | `wire:model.live` search, therapist search, status | OK | `PatientService::list(AdminPatientFilterData)` |
| `admin/pages/storage.blade.php` | Storage | `wire:model.live` search | OK | Livewire page query |
| `admin/pages/analytics.blade.php` | Analytics | `@script` chart render from JSON payload; filters via Livewire | OK | `AdminAnalyticsService` + date/period filters |
| `admin/pages/exercises.blade.php` | Exercises | Alpine `x-model` filters → `refetchLibrary` | OK | See `fetchLibraryPage` above |
| `partials/add-patient-modal.blade.php` (inline Alpine) | Add patient (Admin) | Therapist combobox `matches()` filters preloaded `@js($therapistOptions)` | **Borderline** | Options rendered server-side once; no server typeahead |
| Filament vendor JS (`public/js/filament/forms/*`, `tables/*`, etc.) | Filament resources | Framework widgets | OK (out of scope) | Filament handles table filter/query server-side when used |

### Admin — quarantined (`public/js/filament/filament/_orphaned/`)

| File | Would violate if wired? | Notes |
|---|---|---|
| `templates.js` | **Yes** — client search hides `.template-library-card` | Not referenced; Admin templates use Livewire list without search |
| `notifications.js` | **Yes** — client filter by type/unread | Not referenced; shared notifications use Livewire `$activeTab` |
| `analysis.js` | Partial — filter buttons toggle CSS only; fake loading | Not referenced; Admin analytics is Livewire-driven |
| `income.js` | Chart demo with hardcoded sample data | Not referenced |
| `appointments.js` | **Yes** — sample events + client session/patient filter | Not referenced; real appointments use Livewire + FullCalendar inline |
| `patient-cases.js` | OK — nav clicks only | Not referenced |

---

## Physio panel

| File / script | Page(s) | What it does | Class | Repo / service today |
|---|---|---|---|---|
| `filament/patients.js` | Patients list | Modal open/close, row navigation, `close-create-patient-modal` listener | OK | Table filter/search via `wire:model.live` on `PatientsList` → therapist patient repo/service |
| `filament/edit-template.js` | Edit template | Full question builder CRUD in memory (hardcoded seed); render/summary counts | **Secondary violation** (data ownership) | No persistence wiring — prototype UI; not filter-related |
| `filament/exercises.js` (library path) | Exercises | Filter state → `fetch` `ExerciseLibraryJsonController` with query params | OK | `ExerciseRepository::paginateForPhysioTherapist` + `physioLibraryStats` |
| `filament/exercises.js` (`contentFilter` / `applyQuickFilter`) | Exercises | Client-only `fully_documented` filter on loaded rows | **Latent violation** | No repo param; **not wired from Blade** (dead path) |
| `filament/exercises.js` (`sortExercisesByName`) | Exercises | Re-sorts after fetch | **Minor violation** | Repo `orderBy('name')` |
| `filament/exercises.js` (session usage path) | Exercise details | Loads `sessionUsage.allRows` from server once; `sessionUsageRowMatchesFilters`, date presets, client pagination slice | **Violation** | `SessionExerciseRepository::listForPhysioTherapistExerciseUsage` — **no filters, no pagination, returns full collection** |
| `filament/sidebar-footer.js` | Sidebar | Empty Alpine factory | OK | N/A |
| `resources/js/filament/appointments-calendar.js` | Appointments | FullCalendar bundle loader | OK | N/A |
| `appointments.blade.php` (`@script` inline) | Appointments | Calendar mount, layout, event fetch via Livewire | OK | `Appointments.php` passes status/patient into repo queries (`statusFilter`, toolbar patient id) |
| `analysis.blade.php` / `income-statement.blade.php` / `billing.blade.php` (`@script`) | Analysis, Income, Billing | Chart.js render from server JSON; currency **display** formatting | OK | Filters/aggregates from Livewire/services before payload |
| `subscription.blade.php` (inline Alpine) | Subscription | Billing-period tab switches pricing display within preloaded `plan.periods` | OK | Plans/periods from server `previewPayload`; not hiding plans |
| `subscription.blade.php` (`newAccessEndsLabel`) | Subscription | Client date preview for modal copy | **Borderline** | Server should own canonical end date on subscribe |
| `physio/pages/templates.blade.php` | Templates | Search input **with no handler**; dummy templates from `getDummyTemplates()` | **Dead UI** | No repo — placeholder page |
| `physio/patients/cases/index.blade.php` | Patient cases | `wire:model.live` search | OK | Livewire page query |
| `partials/physio-exercise-details-session-usage.blade.php` | Exercise details | Binds filters to Alpine session-usage getters | **Violation** (via `exercises.js`) | See session usage row above |

### Physio — quarantined

Same files as Admin quarantined set; none referenced from Physio views after Task 14.

---

## Patient panel

| File / script | Page(s) | What it does | Class | Repo / service today |
|---|---|---|---|---|
| *(none under `public/js/filament/`)* | — | Patient panel has no page-specific JS assets | — | — |
| `shared/loading-actions.js` | All panels | Nav progress | OK | N/A |
| `shared/pages/notifications.blade.php` | Notifications | Tab filters + date range via Livewire | OK | Notification query on component |
| `patient/styles.blade.php` + Filament pages | Profile, Reports, etc. | Server-rendered; no client list filters found | OK | Livewire/resources as applicable |

**Patient panel conclusion:** no active filter/business-logic violations in JS.

---

## 1b. Specific re-examination

### `PlanStatusFilterJS.js` (confirmed)

- **Page:** Admin → Subscription Plans (`subscription-plans.blade.php`).
- **Controls:** `#plan-status-filter`, `#plan-billing-filter` inside `wire:ignore` — no Livewire properties.
- **Logic:** `subscriptionPlansStatusFilterMatches`, `subscriptionPlansBillingFilterMatches`, DOM `display` toggles on `[data-subscription-plan-active]` / `[data-subscription-plan-periods]`.
- **Server:** `SubscriptionPlans::getPlansProperty()` → `planRepository->listAll(null)` renders **all** plans; comparison table columns get the same data attributes.
- **Repo gap:** `listAll(?bool $isActive)` supports status but is never called with a filter; **billing period** (`has_1_month`, etc.) has **no repository filter method**.

### `patients.js` (Physio)

- **Filter/search:** **None.** Only modal display and row click → profile URL.
- **Table filters:** Blade uses `wire:model.live.debounce` on `$search` and `$statusFilter`; server-side on `PatientsList`.
- **Task 14 SPA init:** `bootPatientsPage` on `DOMContentLoaded` + `livewire:navigated` — presentation only.

### `edit-template.js`

- **Filter/sort:** **None.**
- **Issue:** Entire template question list is owned in JS (`questions` array, add/edit/delete/required counts). Hardcoded seed data; no Livewire/repo persistence.
- **Classification:** Data-ownership / prototype debt — **out of Phase 2 filter scope** unless review wants it bundled.

### Exercise / template / appointment / billing dropdowns (high-risk sweep)

| Surface | Client decides rows? | Verdict |
|---|---|---|
| Admin Exercises library | No — server paginated | OK |
| Physio Exercises library | No — JSON endpoint paginated | OK |
| Physio Exercise details → session usage | **Yes** — full dump + JS filter/page | **Violation** |
| Admin Exercise details → session usage | No — `loadSessionUsage` | OK (mirror target for Physio) |
| Physio Appointments toolbar search/status | No — Livewire | OK |
| Admin/Physio/Shared Notifications | No — Livewire tabs | OK |
| Physio Templates search box | Inert markup | Dead UI |
| Admin Templates | No search UI | OK |
| Physio Subscription billing tabs | Display pricing slice only | OK |
| Admin Plan details discounts | Livewire filters | OK |

---

## 1c. Violation remediation map

### P0 — `PlanStatusFilterJS.js` (Subscription Plans)

| Layer | Current | Fix |
|---|---|---|
| **Repository** | `listAll(?bool $isActive = null)` exists; billing N/A | Add filtered list method (or extend `listAll`) with `?bool $isActive` **and** billing period param (e.g. `?int $billingMonths` matching `has_*_month` columns) — **SQL `WHERE`**, not PHP collection filter |
| **Service** | None for list filtering | Optional thin `SubscriptionPlanService::listForAdminPage(...)` if page should not call repo directly |
| **Livewire** | `getPlansProperty()` always `listAll(null)` | Add `$statusFilter`, `$billingPeriodFilter` public properties; `wire:model.live` on selects; remove `wire:ignore` from filters bar |
| **Blade** | Renders all plans + data attributes for JS | Render only filtered `$this->plans`; drop filter data attributes or keep for tests only |
| **JS** | Entire filter logic | **Delete file** (or strip to empty boot if something else needed — recon: nothing presentational left) |

**Wiring gap vs repo work:** Status = **wiring gap** (repo param exists). Billing period = **repo work needed**.

---

### P1 — Physio exercise details session usage (`exercises.js` + `ExerciseDetails.php`)

| Layer | Current | Fix |
|---|---|---|
| **Repository** | `listForPhysioTherapistExerciseUsage` — unfiltered `get()` | Add paginated filtered method mirroring admin: extend `ListExerciseSessionUsageData` or add physio-scoped DTO with therapist guard, search, patient_user_id, injury_id, date preset/range — **SQL** |
| **Interface** | `ISessionExerciseRepository` | New method + binding (already bound) |
| **Livewire** | `ExerciseDetails` loads all rows into `$sessionUsageRows` / Alpine `allRows` | Add `loadSessionUsage($page, $filters)` like Admin `ExerciseDetails::loadSessionUsage` |
| **Blade partial** | Alpine `x-model` on filters → client getters | Keep Alpine for UX debounce if desired, but **must call Livewire** on change (same pattern as `admin-exercise-details.js`) |
| **JS** | `sessionUsageRowMatchesFilters`, `sessionUsageDateMatchesPreset`, `sessionUsageFilteredRows`, client `slice` pagination | Remove filter/pagination logic; keep presentation (loading states, page button UI) |

**Reference implementation:** Admin exercise details already correct — **copy pattern, do not reinvent**.

---

### P2 — Minor / cleanup (batch or defer per review)

| Item | Fix |
|---|---|
| `sortExercisesByName` in Admin + Physio exercise libraries | Remove client re-sort; trust repo `orderBy('name')` |
| `contentFilter: 'fully_documented'` in `exercises.js` | Remove dead code **or** add `ExerciseLibraryQueryData` flag + repo `WHERE desc/instructions` if product wants it |
| `therapist-plan-subscription-form.js` `estimatedTotal()` | Move preview to Livewire computed property / small endpoint |
| `add-patient-modal` therapist combobox | OK for now; server typeahead if therapist list grows |
| `edit-template.js` question state | Separate task — wire to Template domain Actions/repo |
| `_orphaned/*.js` | Delete or leave quarantined; do not re-link without server filters |

---

## Prioritized fix list (Phase 2)

| Priority | Item | Effort | Type |
|---|---|---|---|
| **1** | Subscription Plans: Livewire filter props + `wire:model.live`; call `listAll($isActive)` for status | Low | Wiring gap |
| **2** | Subscription Plans: repo billing-period filter + Blade/Livewire integration | Medium | Repo + wiring |
| **3** | Subscription Plans: delete `PlanStatusFilterJS.js`; feature test asserts Livewire request + SQL filter | Low | Cleanup + test |
| **4** | Physio exercise details: repo paginated session usage (copy admin) | Medium | Repo work |
| **5** | Physio exercise details: Livewire `loadSessionUsage` + strip JS filter/pagination | Medium | Wiring + JS cleanup |
| **6** | Feature test: session usage filter round-trip (patient search → repo `WHERE`) | Low | Test |
| **7** | Remove redundant client sort; dead `contentFilter` path | Low | Cleanup |
| **8** | Therapist subscription `estimatedTotal` → server preview | Low | Business rule |
| **9** | Template builder / Physio templates search | Deferred | Prototype / dead UI |

---

## Explicitly OK (no Phase 2 action)

- **Physio `patients.js`** — modals/navigation only.
- **Admin/Physio exercise library pages** — filters hit repo via Livewire/JSON (orchestration in Alpine is fine).
- **Admin exercise details session usage** — already server-side.
- **Appointments calendar inline script** — rendering/layout; filters on Livewire component.
- **Analytics / Income / Billing charts** — render server-computed payloads.
- **Notifications (all panels)** — Livewire tab filters.
- **Patients lists (Admin + Physio)** — Livewire search/status.
- **Panel page search (⌘K)** — static nav metadata.
- **Form modal validation scripts** — pre-submit UX mirroring server rules.
- **Filament vendor JS** — framework.

---

## Tradeoffs / stop conditions

### Subscription Plans — instant filter without server round-trip?

Current JS gives zero-latency hide/show because all rows are already in the DOM. Moving to Livewire will add a round-trip (~50–300ms debounced). **Recommendation:** accept server round-trip — dataset is small (plan count), aligns with DDD, matches rest of admin. If product insists on instant feel, use Livewire `wire:model.live` with loading overlay (existing `x-loading` patterns) rather than client-side row decisions.

### Physio session usage — preload all rows for small histories?

Some therapists may have modest session counts; client filter feels instant. **Recommendation:** still move to server — admin already caps at 5,000 rows; physio full `get()` will not scale and diverges from admin. Mirror admin pagination/filter API.

### Physio Templates page

Search input is **dead**; data is **dummy**. Fixing search before real Template domain integration is wasted work — flag to product, not Phase 2 unless templates ship soon.

---

## Test plan (Phase 2)

For each fixed violation:

1. Feature/Livewire test: set filter property → assert rendered HTML includes/excludes expected plan/row.
2. Assert repository/query receives filter (mock repo or SQL assertion via `assertDatabaseQuery` / query log pattern used in Task 13).
3. Assert **no** `PlanStatusFilterJS.js` script tag (or file deleted).
4. Regression: full suite (1882+ tests baseline post–Task 14).

---

## Output checklist

- [x] Inventory all panel JS + inline scripts
- [x] Classify presentation vs violation
- [x] Map violations to repo/service/Livewire homes
- [x] Prioritized fix list (wiring gaps first)
- [x] Stop — **await review before Phase 2**

**No commit** (Najdi batching discretion).
