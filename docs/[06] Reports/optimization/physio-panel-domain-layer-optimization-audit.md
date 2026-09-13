# Physio Panel — Domain & Service Layer Optimization Audit

**Date:** 2026-09-01  
**Scope:** Backend layers that serve the Physio panel — Actions, Services, Repositories, DTOs, Export actions, and presentation-layer **calls into** those layers. UI/asset findings live in the companion doc: [`physio-panel-performance-optimization-audit.md`](./physio-panel-performance-optimization-audit.md).  
**Method:** Static code review against TheraLink DDD rules (Presentation → Application → Domain → Infrastructure).

**Priority legend:** 🔴 Critical · 🟠 High · 🟡 Medium · 🟢 Low · ✅ Keep as-is

---

## Layer responsibility reference (TheraLink DDD)

| Layer | Location | Responsibility | Physio panel today |
|-------|----------|----------------|-------------------|
| **Presentation** | `app/Filament/Physio/` | Thin pages; authorize; delegate | Often calls repositories directly (see L1) |
| **Application** | `app/Domains/*/Actions`, `Services` | Orchestration, `execute()` with DTOs | Generally good for mutations |
| **Domain** | Models, Events, ValueObjects | Data + invariants only | Models stay thin ✅ |
| **Infrastructure** | `Repositories`, `app/Core/` | Queries only, interfaces bound in `AppServiceProvider` | Mixed — some service-locator in repos |

This audit focuses on **fewer DB round trips**, **unified query functions**, **request-level memoization**, **cache consistency**, and **layer boundaries** — not Filament/CSS/JS (other report).

---

## Executive summary

The domain layer is **well-structured for mutations** (Actions + DTOs on appointments, patients, finance exports) and **strong on versioned analytics/finance caching**. The main backend waste patterns are:

1. **Repeated subscription resolution** — `FeatureAccessService::resolveCatalogPlan()` hits the DB on every metric gate check (up to **12×** per Analysis `loadAnalytics()`).
2. **Duplicate data fetches inside one request** — session exercises loaded twice in `CaseSessionPanel`; `getKeyInsight()` re-runs metrics the page already loaded; `TherapistSubscriptionAccountService` calls `findLatestPlanSubscriptionForTherapist()` twice.
3. **Multiple COUNT clones** where one aggregated SQL would suffice — exercises library stats (5×), case completion rate (4×), medical section counts (4×).
4. **Presentation → Repository bypass** — Dashboard, Appointments, and appointment detail concerns query repos/models directly instead of read services.
5. **Dead or divergent code paths** — unused `countThisWeekCached()`, export inactive-patients bypasses UI cache, dead `Analysis::buildExportData()`.

---

## ✅ Domain patterns already working well — do NOT regress

| Pattern | Where | Why keep |
|---------|-------|----------|
| Actions accept DTOs for writes | `CreatePatientAction`, `CompleteAppointmentAction`, `ExportIncomeStatementAction`, etc. | Clean application boundary |
| Export PDF/Excel in domain Actions | `ExportPhysioAnalyticsPdfAction`, `ExportCaseReportAction` | Controller only authorizes + streams |
| Versioned analytics cache | `AnalyticsRepository::rememberForPeriod()`, `bustAnalyticsCache` | Correct TTL + invalidation model |
| Finance stat card cache | `TransactionRepository::cachedStatCardTotals()` | Reduces income page load |
| Patient list cursor pagination + `with('user')` | `PatientRepository::listForTherapist()` | No N+1 on list rows |
| Appointment range eager loads | `AppointmentRepository::getForDate` / `getForRange` | Calendar-safe |
| Open-case count cache | `PatientRepository::countOpenCasesForTherapist()` | Dashboard-friendly |
| Plan **features** cached in Redis | `FeatureAccessService` — `plan_features:{id}` | Good; subscription **row** lookup is what repeats |
| Cross-domain via events | Patient created, subscription changes | Aligns with DDD rules |

---

## Findings by layer

### Repositories

#### R1. `SessionRepository::listForCase` — dual full-table scan 🔴

| | |
|---|---|
| **What happens** | Two queries load **all** sessions for a case: one DESC for display, one ASC for chronological ordinals (`id` only). |
| **Optimized?** | ❌ |
| **Change** | Single query ordered by `session_date`, `id`; compute ordinals in PHP, or one SQL with `ROW_NUMBER() OVER (ORDER BY session_date, id)`. |
| **Impact** | **−1 query per case session list**; scales with session count per case. |

**File:** `app/Domains/Sessions/Repositories/SessionRepository.php` (lines 13–41)

---

#### R2. `ExerciseRepository::physioLibraryStats` — 5 COUNT round trips 🟠

| | |
|---|---|
| **What happens** | Clones base query and runs **5 separate** `count()` calls (`total`, `defaultLibrary`, `myCustom`, `myActive`, `myInactive`). |
| **Optimized?** | ❌ |
| **Change** | One query with conditional aggregates, e.g. PostgreSQL `COUNT(*) FILTER (WHERE …)` or `SUM(CASE WHEN …)`. |
| **Impact** | **−4 DB round trips** per exercises page load / filter refresh. |

**File:** `app/Domains/Exercises/Repositories/ExerciseRepository.php` (lines 144–169)

---

#### R3. `AnalyticsRepository::getCaseCompletionRate` — 4 injury COUNTs 🟠

| | |
|---|---|
| **What happens** | Inside cached closure, runs **4** separate `injuriesForTherapist()->count()` queries (closed, active, caseload-in-period, previous closed). |
| **Optimized?** | ⚠️ Cached per period, but heavy on cache miss |
| **Change** | Single query with conditional aggregates over injuries for therapist + date predicates. |
| **Impact** | **−3 queries** on analytics cache miss for this metric. |

**File:** `app/Domains/Analytics/Physio/Repositories/AnalyticsRepository.php` (lines 524–567)

---

#### R4. `AnalyticsRepository::fetchInactivePatients` — PHP filter after full load 🟠

| | |
|---|---|
| **What happens** | Loads all patients with active cases + `withCount`/`withMax`, then filters 30-day inactivity in PHP `->filter()`. |
| **Optimized?** | ❌ for large caseloads |
| **Change** | Push cutoff into SQL (`HAVING` on max appointment date or subquery); keep cache wrapper. |
| **Impact** | Less memory + faster cache rebuild for inactive-patients metric and export. |

**File:** `app/Domains/Analytics/Physio/Repositories/AnalyticsRepository.php` (lines 612–644)

---

#### R5. `AnalyticsRepository::getStatCards` — service locator in repository 🟡

| | |
|---|---|
| **What happens** | Uses `app(IPatientRepository::class)` and `app(IAppointmentRepository::class)` inside repository method. |
| **Optimized?** | ❌ Layer smell (not perf-critical) |
| **Change** | Constructor-inject `IPatientRepository`, `IAppointmentRepository`. |
| **Impact** | Testability + explicit dependencies; enables future query batching at service level. |

**File:** `app/Domains/Analytics/Physio/Repositories/AnalyticsRepository.php` (lines 134–141)

---

#### R6. `AppointmentRepository::countThisWeekCached` — dead API 🟡

| | |
|---|---|
| **What happens** | Repository exposes cached week count; **no caller** in codebase. Dashboard/Appointments duplicate inline `cache()->remember()` keys instead. |
| **Optimized?** | ❌ Duplicated logic |
| **Change** | Wire `Dashboard` / `Appointments` to `countThisWeekCached()`, or remove method and document single cache key helper. |
| **Impact** | One canonical cache key; fewer divergent TTL bugs. |

**Files:** `app/Domains/Appointments/Repositories/AppointmentRepository.php`, `Dashboard.php`, `Appointments.php`

---

#### R7. `TemplateRepository::fieldHasAnsweredData` — per-field exists() 🟡

| | |
|---|---|
| **What happens** | Each field sync/mutation guard calls `exists()` individually. `answeredFieldIds()` batch API already exists. |
| **Optimized?** | ❌ N+1 on template field edits |
| **Change** | `TemplateService::syncCustomTemplateFields()` / `assertNoAnsweredFieldMutations()` — call `answeredFieldIds()` once, check membership in PHP. |
| **Impact** | **O(fields) queries → O(1)** on template save. |

**Files:** `app/Domains/Templates/Services/TemplateService.php`, `TemplateRepository.php`

---

#### R8. `adminLibraryStats` — 5 separate COUNTs 🟢

| | |
|---|---|
| **What happens** | Admin exercise stats use 5 global `Exercise::query()->count()` variants. |
| **Note** | Admin panel, not Physio — listed for symmetry; low priority for Physio roadmap. |

---

### Services

#### S1. `FeatureAccessService::resolveCatalogPlan` — no request memoization 🔴

| | |
|---|---|
| **What happens** | Every `hasAnalyticsMetric()`, `hasAutomation()`, `analyticsExportsEnabled()` calls `findLatestPlanSubscriptionForTherapist()` again. Analysis `loadAnalytics()` invokes `hasAnalyticsMetric` **up to 12 times** (10 metrics + 2 for key insight gate). Plan **features** are Redis-cached; subscription row is not. |
| **Optimized?** | ❌ |
| **Change** | Request-scoped memo: `private ?array $resolvedPlanByTherapist = []` keyed by `$therapistUserId`, or public `resolvePlanFeatures(int $id): ?SubscriptionPlan` called once from `Analysis::loadAnalytics()`. |
| **Impact** | **−10+ subscription queries** per Analytics Apply. |

**Files:** `app/Domains/Subscriptions/Services/FeatureAccessService.php`, `app/Filament/Physio/Pages/Analysis.php` (lines 202–233)

---

#### S2. `AnalyticsService::getKeyInsight` — duplicate metric fetches 🟠

| | |
|---|---|
| **What happens** | Calls `getBusiestDays()`, `getInactivePatients()`, then `getStatCards()` + `getPreviousPeriodStats()` — first two were often **already loaded** by `Analysis::loadAnalytics()` milliseconds earlier. |
| **Optimized?** | ❌ |
| **Change** | Add `getKeyInsightFromSlices(busiest, inactive, statCards, previous)` or pass precomputed arrays from presentation after single load pass. |
| **Impact** | **−2 heavy repository calls** (+ cache hits) per analytics page load when key insight enabled. |

**File:** `app/Domains/Analytics/Physio/Services/AnalyticsService.php` (lines 460–476)

---

#### S3. `TherapistSubscriptionAccountService::buildAccountContext` — duplicate subscription fetch 🟠

| | |
|---|---|
| **What happens** | Lines 30–33: `findLatestPlanSubscriptionForTherapist()` called **twice** (`$latestSubscription` fallback chain, then `$latestPlanSubscription`). Third query for cancellable subscription always runs when active. |
| **Optimized?** | ❌ |
| **Change** | `$latestPlanSubscription = findLatestPlanSubscription…` once; reuse for `$latestSubscription` fallback; run `findLatestCancellable…` only when `$hasActiveSubscription`. |
| **Impact** | **−1–2 queries** per subscription settings page load. |

**File:** `app/Domains/Subscriptions/Services/TherapistSubscriptionAccountService.php` (lines 30–39)

---

#### S4. `TransactionService::getStatementForPeriod` — overlapping aggregations 🟡

| | |
|---|---|
| **What happens** | Calls `statCardTotals()` (2 sum queries) then `getChartDataForPeriod()` which runs `expenseBreakdown` + `seriesForRange` — income/expense effectively aggregated twice for overlapping period. |
| **Optimized?** | ⚠️ Partially cached at repo level |
| **Change** | Single repository method returning totals + series + breakdown; or derive stat cards from `seriesForRange` totals when bucket semantics align. |
| **Impact** | **−1–2 queries** on income statement load (cache miss). |

**File:** `app/Domains/Finance/Services/TransactionService.php` (lines 97–114)

---

#### S5. `TransactionService::sumSessionPayments` — repeated system category lookup 🟡

| | |
|---|---|
| **What happens** | Every call runs `findSystemCategory('Session Fees', Income)` — used from `CaseSessionPanel` on each render via computed property. |
| **Optimized?** | ❌ |
| **Change** | Cache category ID in service (private `?int $sessionFeesCategoryId`) or config constant after first resolve. |
| **Impact** | **−1 query** per session panel render. |

**File:** `app/Domains/Finance/Services/TransactionService.php` (lines 119–127)

---

#### S6. `SessionExerciseService::assertCaseOpenForSession` — two sequential lookups 🟡

| | |
|---|---|
| **What happens** | Loads `WorkoutSession`, then separate `Injury::find()` on every add/update/remove. |
| **Optimized?** | ❌ |
| **Change** | `WorkoutSession::with('injury')->find()` or inject `ISessionRepository` / `IInjuryRepository` with join. |
| **Impact** | **−1 query** per exercise mutation. |

**File:** `app/Domains/Sessions/Services/SessionExerciseService.php` (lines 115–130)

---

#### S7. `SessionService::resolveCase` — direct `Injury::query()` 🟢

| | |
|---|---|
| **What happens** | Session service queries injury model directly instead of `IInjuryRepository`. |
| **Optimized?** | Layer consistency issue |
| **Change** | Inject `IInjuryRepository` for ownership/open checks. |
| **Impact** | Maintainability; enables shared eager-load conventions. |

---

#### S8. `FormEntryService` — direct Injury/WorkoutSession queries 🟢

| | |
|---|---|
| **What happens** | `assignToCase`, `assignToSession`, `saveAnswer` query models directly. |
| **Change** | Route ownership checks through injury/session repositories. |
| **Impact** | Consistent authorization queries; easier to optimize once centrally. |

---

#### S9. `PhysioPatientListService` — thin pass-through 🟢

| | |
|---|---|
| **What happens** | One-line delegates to `PatientRepository`. |
| **Status** | ✅ Acceptable at current scale |
| **Change** | Only merge into repository callers if it never gains logic; otherwise keep as stable application façade. |

---

#### S10. `PatientService` — cross-domain orchestration 🟡

| | |
|---|---|
| **What happens** | Orchestrates `PatientLimitNotificationService`, `IPatientPortalService`, `INotificationService`, `TherapistProfileUsageGuard` directly. |
| **Status** | ⚠️ Valid orchestration, but DDD prefers events for some side effects |
| **Change** | Long-term: fire `PatientCreated` events for portal/limit side effects (already partially event-driven). Not urgent for perf. |

---

### Actions

#### A1. Appointment mutation actions — primitive parameters 🟢

| | |
|---|---|
| **What happens** | `CompleteAppointmentAction`, `CancelAppointmentAction`, etc. take `(int $appointmentId, int $therapistId)` instead of a readonly DTO. |
| **Optimized?** | N/A (consistency) |
| **Change** | Introduce `AppointmentMutationData` when touching these actions. |
| **Impact** | Type safety; no direct perf gain. |

---

#### A2. `GenerateTherapistExportAction` — bypasses patient repository 🟡

| | |
|---|---|
| **What happens** | Uses `Patient::query()->count()` and chunk directly. |
| **Change** | Route through `IPatientRepository` for consistent therapist scoping and future filters. |
| **Impact** | Safety + one place to optimize bulk export queries. |

**File:** `app/Domains/Exports/Actions/GenerateTherapistExportAction.php`

---

#### A3. Export actions structure ✅

| | |
|---|---|
| **What happens** | `ExportPhysioAnalyticsPdfAction`, `ExportIncomeStatementAction`, etc. build data in `execute(AnalyticsFilterData)` — correct application layer. |
| **Remaining issue** | PDF generation is **synchronous** on HTTP worker (see companion report C5). Queue belongs in action/infrastructure, not controller. |

---

### Infrastructure / controllers (layer boundary)

#### L1. Filament pages call repositories directly 🟠

| | |
|---|---|
| **What happens** | `Dashboard.php`, `Appointments.php`, `PatientAppointmentsChain.php`, `ManagesAppointmentDetail.php` use `IPatientRepository`, `IAppointmentRepository`, or raw `AppointmentSchedule::query()` / `WorkoutSession::query()` from presentation. |
| **Optimized?** | ❌ Layer violation; duplicates query/cache logic |
| **Change** | Introduce read services, e.g. `PhysioDashboardQueryService`, `PhysioAppointmentQueryService`, `PhysioCaseSessionQueryService` — single place for caches, eager loads, and ownership scopes. |
| **Impact** | Fewer duplicate queries across pages; easier to add memoization. |

**Examples:**
- `Dashboard.php` — `IPatientRepository`, `IAppointmentRepository` (lines 58–184)
- `Appointments.php` — repository + `AppointmentSchedule::query()` (line 1519)
- `ManagesAppointmentDetail.php` — mixed repo + raw queries (lines 51–319)

---

#### L2. `CaseSessionPanel` — duplicate session-exercise fetch 🔴

| | |
|---|---|
| **What happens** | `getSessionProperty()` eager-loads `sessionExercises.exercise`; `getExercisesProperty()` calls `ISessionExerciseService::listForSession()` — **same rows, second query**. Also re-resolves `patient`, `case`, `session` on every Livewire render. |
| **Layer note** | Presentation should call **one** application read; not repo twice. |
| **Change** | Paginate from `$this->session->sessionExercises` OR drop eager-load and use service only; memoize patient/case on component. |
| **Impact** | **−1–2 queries per render** on busiest case UI. |

**File:** `app/Filament/Physio/Patients/Livewire/CaseSessionPanel.php` (lines 260–306)

---

#### L3. `ManagesAppointmentDetail` — duplicate context loads 🟡

| | |
|---|---|
| **What happens** | `getDetailAppointment()`, `loadDetailContext()`, and `getLastSessionForPatient()` overlap appointment/patient/session fetches. |
| **Change** | Single `AppointmentDetailContext` DTO loaded once per modal open. |
| **Impact** | **−2–3 queries** per appointment detail open. |

**File:** `app/Filament/Physio/Concerns/ManagesAppointmentDetail.php`

---

#### L4. `PhysioExportController` — raw ownership queries 🟡

| | |
|---|---|
| **What happens** | `authorizePatientOwnership()` uses `Patient::query()->exists()`; `authorizeCaseBelongsToPatient()` uses `DB::table('injuries')` — bypasses repositories. |
| **Change** | `IPatientRepository::belongsToTherapist()`, `IInjuryRepository::belongsToPatientUser()`. |
| **Impact** | Centralized scopes; same queries but one optimization point. |

**File:** `app/Http/Controllers/Exports/PhysioExportController.php` (lines 279–299)

---

#### L5. `TemplatesList` — per-row service calls from Blade 🟠

| | |
|---|---|
| **What happens** | Blade/Livewire calls `isActiveForTherapist()`, `canHardDelete()`, `isSystemTemplateHidden()` per template row — each delegates to `TemplateService` → DB. |
| **Change** | In `loadTemplates()`, preload `activeIds`, `hiddenSystemIds`, `hardDeletableIds` arrays; pass to view. |
| **Impact** | **O(templates) queries → O(1)** on templates page. |

**File:** `app/Filament/Physio/Pages/TemplatesList.php` (lines 157–170)

---

#### L6. `PatientMedicalHistory::refreshSectionCounts` — 4 COUNT services 🟢

| | |
|---|---|
| **What happens** | Four separate count service calls on mount. |
| **Change** | Optional `MedicalHistoryRepository::sectionCountsForPatient()` unified query. |
| **Impact** | **−3 queries** on medical history mount. |

---

#### L7. `Analysis::buildExportData` — dead duplicate 🟡

| | |
|---|---|
| **What happens** | Private `buildExportData()` mirrors `ExportPhysioAnalyticsPdfAction::buildExportData()`; exports go through `PhysioExportController` → action. |
| **Change** | Remove dead method; single export builder in action. |
| **Impact** | Less drift risk; no runtime perf until someone wires dead code. |

**File:** `app/Filament/Physio/Pages/Analysis.php` (line 166)

---

#### L8. `ExerciseDetails` — direct `Exercise::query()` in page 🟡

| | |
|---|---|
| **What happens** | Filament page queries exercise model directly (lines 130, 182, 242). |
| **Change** | Use `IExerciseRepository::findForTherapist()` for scoped reads. |
| **Impact** | Consistent authorization + eager loads. |

---

### Cache consistency

#### C1. Inactive patients — UI cached, export uncached 🟡

| | |
|---|---|
| **What happens** | `getInactivePatients()` uses Redis cache; `getInactivePatientsForExport()` / `InactivePatientsExport` call `fetchInactivePatients()` directly — **same heavy query, no cache**. |
| **Optimized?** | ❌ Inconsistent |
| **Change** | Export through cached path with explicit cache key, or shared `InactivePatientsQuery` with optional `bypassCache` flag for admin-only cases. |
| **Impact** | Faster inactive-patients Excel export; consistent data with UI. |

**Files:** `AnalyticsRepository.php`, `InactivePatientsExport.php`

---

#### C2. Analytics export action — full metric re-fetch 🟡

| | |
|---|---|
| **What happens** | `ExportPhysioAnalyticsPdfAction` calls full `analyticsService` metric methods independently (correct for async export); duplicates work if user exports immediately after viewing same period. |
| **Change** | Accept optional prebuilt payload from session/cache keyed by `therapist + period + version`. |
| **Impact** | Faster export when data already warm in analytics cache. |

---

## Unified functions to introduce (recommended API surface)

| Proposed function / service | Replaces | Benefit |
|----------------------------|----------|---------|
| `FeatureAccessService::resolvePlanFeatures(int $therapistId): ?SubscriptionPlan` | Repeated `resolveCatalogPlan` internals | One subscription lookup per request |
| `PhysioDashboardQueryService::stats(int $therapistId): DashboardStatsData` | Dashboard inline cache + repo calls | Single cache policy |
| `ExerciseRepository::physioLibraryStatsAggregated()` | 5× `count()` clones | One SQL trip |
| `AnalyticsRepository::injuryCountsForPeriod(...)` | 4× injury counts in completion rate | One SQL trip |
| `TemplateService::templateRowFlags(int $therapistId, Collection $templates): array` | Per-row `isActive` / `canHardDelete` | Batch flags for list UI |
| `SessionReadService::sessionWithExercises(int $id): SessionDetailData` | CaseSessionPanel double fetch | One read path |
| `AppointmentDetailContext::load(int $appointmentId, int $therapistId)` | ManagesAppointmentDetail overlaps | One modal open trip |
| `IPatientRepository::assertOwnedByTherapist(int $patientId, int $therapistId): void` | Export controller raw exists | Reusable authorization |

---

## Priority roadmap (domain layer only)

### Phase 1 — Highest ROI (1–3 days)

1. **S1** — Memoize `FeatureAccessService` plan resolution  
2. **L2** — Fix `CaseSessionPanel` duplicate session-exercise fetch  
3. **S3** — Dedupe `TherapistSubscriptionAccountService` subscription queries  
4. **R1** — Merge `SessionRepository::listForCase` dual scan  
5. **L5** — Batch template row flags in `TemplatesList`

### Phase 2 — Query consolidation (1 week)

6. **R2** — Unified exercises library stats query  
7. **R3** — Unified case completion rate counts  
8. **R4** — SQL-level inactive patient filter  
9. **R7** — Batch `answeredFieldIds` in template sync  
10. **S2** — `getKeyInsight` from preloaded slices

### Phase 3 — Architecture hygiene

11. **L1** — Physio read services; stop direct repo access from Filament  
12. **R6** — Wire or remove `countThisWeekCached`  
13. **L4** — Repository-based export authorization  
14. **S4/S5** — Income statement + session fee category optimization  
15. **C1** — Align inactive-patients export cache with UI

---

## Measurement (backend)

| Check | Tool | Target pages / actions |
|-------|------|------------------------|
| Queries per request | Laravel Debugbar / Telescope | Analysis Apply, Templates list, Case session panel render, Exercises API |
| Duplicate query detection | Telescope duplicate query tab | `subscriptions` table hits on Analysis |
| Cache hit rate | Redis `MONITOR` / custom logs | `analytics:*`, `plan_features:*`, `therapist:*:appt_*` |
| Export duration | `logbull` + request timing | All `PhysioExportController` routes |

---

## Related documents

| Document | Focus |
|----------|--------|
| [`physio-panel-performance-optimization-audit.md`](./physio-panel-performance-optimization-audit.md) | Frontend, Filament, assets, Livewire, nginx |
| `docs/najdi/audits/physio-panel-perf-recon-2026-08-02.md` | Earlier detailed recon |
| `.cursor/rules/theralink-ddd-laravel-architecture.mdc` | Layer rules this audit enforces |

---

*End of domain layer audit. Pair with the UI audit for a full Physio panel optimization program.*
