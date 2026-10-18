# Admin Analytics v2: Phase 1 flow review (read only)

Date: 2026-10-12 · Branch: `play` (HEAD `1bf4d4c8`) · Scope: Admin panel analytics surfaces, end to end.

Baselines: `analytics-surface-audit.md` (2026-09-26, Physio focus) and `admin-analytics-page-audit.md` (2026-10-03, pre-overhaul recon). Neither is repeated. Cost per therapist is out of scope.

Method: code reading only. No code, migration, config or data was changed, and no database was queried. Anything that needs data to confirm is marked **unverified**.

---

## 0. Read this first

**The Admin Analytics page you described no longer exists in the code.** Commit `16c1e922` (2026-10-03, "overhaul analytics page") replaced it. Today the page is a filter bar plus nine cards: four current-state cards, four event cards, and revenue/refund cards per currency. There are no charts, no growth series, no status donut, no limits table and no storage figures on it.

So most bugs in your list belong to the **previous** version. Section 2.1 gives the cause of each from git history (`16c1e922^`) and says whether it can recur.

What the code has today that you may not expect:

1. A shared filter DTO and date-range resolver already exist (`AdminAnalyticsFilterData`, `AdminAnalyticsDateRangeResolver`), but only the Admin Analytics page uses them.
2. A nightly snapshot table and job already exist (`admin_analytics_daily_snapshots`, 00:10 Beirut), but **nothing reads the table**.
3. An `appointment_status_events` table and `appointment_schedules.status_source` column now exist (added 2026-09-27). The surface audit said status history was missing.
4. A guard test forbids ApexCharts in `public/js` (`tests/Unit/Architecture/DeadVendorAssetGuardTest.php:7`).
5. A second worktree, `.worktrees/play-analytics` (branch `analytics-to-play`, same commit `16c1e922`), exists. Do not edit both.

One new correctness risk found in this review, not in any earlier audit: the date window is converted to UTC before being bound to `timestamp` columns (section 2.6, item T1). It needs a one-row check before Phase 2 trusts any event count.

---

## 1. Verification of the Sep 26 audit

The Sep 26 audit is about the Physio panel. Its Admin sections were 1.7 (Dashboard) and 1.8 (Analytics).

| Audit item | Status today |
|---|---|
| 1.8 A11-A20 (growth, patient growth, subscription breakdown, limits table, revenue placeholder) | **Removed** by `16c1e922`. The repositories `PatientGrowthRepository`, `TherapistGrowthRepository`, `SubscriptionOverviewRepository`, `TherapistLimitsRepository` and their DTOs are deleted. |
| A21 CSV export | **Changed.** It now exports only the overview cards (section 1.1, point 7). |
| A22 per-therapist WhatsApp usage | **Unchanged.** `TherapistWhatsAppUsageService.php` still uses a hand-built range (`resolveLegacyRange`). |
| 1.7 Admin Dashboard (A1-A10) | **Unchanged.** Same services, same caches. A2 (distinct users incl. trashed rows) and A4 (revenue summed across currencies) are still true. |
| Headline fact 1: "no Filament widgets" | **Still true.** No class extends a Filament `Widget`, and `AdminPanelProvider` has no `->widgets()` call. The "widgets" you ask about are Blade sections inside Page classes. |
| Section D duplications | **Partly resolved** for Physio (`3fccdaa3`, `ef65d360`). For Admin, duplicates remain and new ones appeared (section 2.3). |
| B.2 Q1 "status history cannot be reconstructed" | **Superseded.** `appointment_status_events` exists, written by `AppointmentStatusEventRepository::record()`. No backfill, so history starts 2026-09-27. |
| B.2 Q2 "completed means not marked otherwise" | **Still true for rows**, but now measurable: `status_source` is `therapist`, `system` or `import`. Legacy rows default to `system`. |
| Audit F-16 (no interface or binding for `AnalyticsRepository`) | **Admin side fixed**, Physio side unchanged. `IAdminAnalyticsRepository` is bound in `AnalyticsServiceProvider.php` `register()`. |

---

## 2. Part 1: Current flow map

### 2.0 Surface inventory

| # | Surface | Route | Page class | Uses widgets? |
|---|---|---|---|---|
| S1 | Analytics | `/admin-dashboard/analytics` | `app/Filament/Admin/Pages/Analytics.php` | No |
| S2 | Dashboard | `/admin-dashboard/` | `app/Filament/Admin/Pages/Dashboard.php` | No |
| S3 | AI Usage | `/admin-dashboard/ai-usage` | `app/Filament/Admin/Pages/AiUsage.php` | No |
| S4 | AI Brief Limits | `/admin-dashboard/ai-brief-limits` (slug unverified) | `app/Filament/Admin/Pages/CaseBriefLimits.php` | No |
| S5 | Therapists list stats | Therapists page | `Pages/Therapist/Therapists.php:346` | No |
| S6 | Billing stats | Billing page | `Pages/Billing.php:45-64` | No |
| S7 | Storage | Storage page | `Pages/Storage/StoragePage.php:151` | No |
| S8 | Patients list counts | Patients page | `AdminPatientRepository::countByStatus()` | No |
| S9 | Therapist detail, Activity tab | Therapist details | `Livewire/AdminTherapistActivityTab.php` | No |
| S10 | System Activity | System Activity page | `Pages/SystemActivity.php` | No |

All pages are discovered by `->discoverPages(in: app_path('Filament/Admin/Pages'))` (`AdminPanelProvider.php`). Nothing is registered by hand. Leads, Contact Submissions, Whish Pay and Company Expenses showed no aggregate counts in a grep; not examined further.

"Widgets" in S1-S3 are Blade sections. They are not registered anywhere. They render from public Livewire properties or from `getViewData()`.

### 2.1 S1: Admin Analytics

**1. Route and page.** Slug `analytics`, group "Business", sort 5. `mount()` and `loadOverview()` both call `abort_unless(isAdmin)` (`Analytics.php:62,108`).

**2. Widgets.** None. The view `resources/views/filament/admin/pages/analytics.blade.php` (186 lines) renders the filter bar and one `@foreach` per card group. A skeleton of nine placeholders shows until `$overviewReady` is true (`:128-133`).

**3. Livewire state and filter flow** (`Analytics.php:33-51`).

| Property | Default | Notes |
|---|---|---|
| `period` | `'30_days'` | `7_days`, `30_days`, `90_days`, `12_months`, `custom` |
| `dateFrom`, `dateTo` | `''` | `Y-m-d`, used only when `period = custom` |
| `compare` | `true` | previous-period comparison switch |
| `planId`, `therapistId` | `''` | string, cast by `nullableId()` (`:202`) |
| `overviewReady` | `false` | |
| `planOptions`, `therapistOptions` | `[]` | filled in `mount()` from `getFilterOptions()` |

Flow: `setPeriod()` / `applyFilters()` / `clearDateRange()` call `refreshSections()` (`:146`). That validates the filter via `resolveFilter()` and queues `$wire.loadOverview()` with `$this->js(...)`. `loadOverview()` builds the filter, calls `AdminAnalyticsService::getOverview()`, and stores the result in `request()->attributes` and `RequestMemo` (`:119-121`). The result is deliberately kept out of public Livewire state. `getViewData()` returns it as `overview` (`:139`). No `wire:poll`. There is no `wire:model.live`, so the plan, therapist and compare inputs apply only on "Apply filters".

**4. Call chain and bindings.**

```
Analytics (Page)
  -> AdminAnalyticsService               (final class, injected in boot(), no interface)
       -> AdminAnalyticsDateRangeResolver (final, Support; also runs DB::table existence checks)
       -> AdminAnalyticsSectionCache      (final, Support-like service; Redis + lock)
       -> IAdminAnalyticsRepository       (bound: AnalyticsServiceProvider::register)
            -> AdminAnalyticsRepository   (raw DB::table over 8 tables)
                 -> AdminAnalyticsDefinitionsService (SQL builders for "active/paying/trial")
```

Only `IAdminAnalyticsRepository` has an interface and binding. Everything else is concrete and auto-resolved.

**5. Queries** (`AdminAnalyticsRepository::overview()` line 21, `eventWindow()` line 203).

| Card | Query |
|---|---|
| Active therapists | `users` join `therapist_profiles` join latest subscription (window function `ROW_NUMBER() OVER (PARTITION BY therapist_id ORDER BY created_at DESC, id DESC)`) join `subscription_plans`, left join demo payments; `is_active`, not deleted, subscription `status = active`, `subscription_ends_at > now()`. `COUNT(DISTINCT users.id)`. |
| Paying subscriptions | Same, plus `is_free_trial = false` and no payment with `payment_provider = 'demo'`. |
| Active trials | Same, plus `is_free_trial = true`. |
| Patients (current total) | `patients` join `users`, soft deletes excluded. Distinct `patients.user_id`, or `COUNT(patients.id)` when a therapist is selected. Runs once per window, but the value does not depend on the window. |
| New patients | Same base, `patients.created_at >= from AND < to`. |
| Appointments | `appointment_schedules`, `status != 'cancelled'`, `date >= local from date AND date < local to date`. |
| Reminders sent / failed | `audit_logs` join `appointment_schedules` on `entity_id` and `entity_type = AppointmentSchedule::class`, `created_at` in window, `COUNT(*) FILTER (WHERE action = 'reminder.sent')` and `'reminder.failed_final'`. |
| Send success rate | `sent / (sent + failed)`, rounded to 1 decimal, `null` if both are 0. |
| Revenue | `payments` join `subscriptions`, `status = 'paid'`, `paid_at` in window, grouped by `UPPER(currency)`. |
| Refunds | Same joins, `status = 'refunded'`, filtered on `payments.updated_at` (a proxy; there is no refund timestamp). |
| Average per paying therapist | `revenue / payingTherapists` where the denominator is the **current** paying count, not the count in the period. |

Plan filter: `scopeOwnedFact()` adds `whereIn(therapist_column, <therapistFacts subquery>)`. That embeds the window-function subquery again in every fact query (line 99-110 of the definitions service).

Per overview with compare on: 3 count queries plus about 7 queries per window, so about 17 round trips.

**6. Dates and time zones.** The resolver builds boundaries in `Asia/Beirut` (`AdminAnalyticsDateRangeResolver::TIMEZONE`), half-open `[from, to)`, `to = start of tomorrow` for presets and `end date + 1 day` for custom. It then calls `->utc()` on all four bounds (resolver lines 70-73). Appointments convert back to Beirut dates for the `date` column. Previous window: `fromLocal - (to - from in seconds)` (resolver lines 64-66). See section 2.6 for the two problems this creates.

**7. Caching.** `AdminAnalyticsSectionCache` (`TTL_SECONDS = 120`, plus 0-20 s jitter). Key `admin-analytics:v2:overview:{sha256 fingerprint}`. The fingerprint covers preset, from, to, previous from/to, compare, plan, therapist and timezone. Store: `Cache::store('redis')` hard-coded outside tests (`AdminAnalyticsSectionCache.php:22`). A 15 s lock with a 3 s block prevents stampedes. **No event invalidation.** The only invalidation hook, `BustAdminBillingCacheListener.php:26`, forgets a key that no longer exists.

**8. Export.** See 2.1a.

**9. Views and CSS.** One Blade file with an inline `<style nonce>` block of about 38 lines pushed through `@push('styles')`, classes prefixed `admin-analytics*`, container queries at 42 rem and 70 rem. `AdminStyleRegistry.php` lists `Analytics::class` under "PCD buttons / modals only". The old `public/css/filament/Admin/Pages/analytics.css` was deleted. Colors are hard-coded hex, not tokens. No JavaScript, no Chart.js on this page.

#### 2.1a CSV export

Button: `<x-physio.export-form route="filament.admin.exports.analytics">` (`analytics.blade.php:106`). The component name says "physio" but is used by the Admin panel.

Path: `POST /admin-dashboard/exports/analytics` (`AdminPanelProvider.php:96`) -> `AdminExportController::analytics()` (validates; accepts both new presets and legacy `weekly|monthly|yearly`) -> `RequestAdminExportAction` -> queued job -> `GenerateAdminExportAction::generateAnalytics()` -> `AdminAnalyticsService::buildFilter()` -> `ExportAdminAnalyticsAction::generate()`.

Content: a Meta block (generated at, period start, period end exclusive, plan filter, therapist filter), then one row per overview card (label, value, change label), per-currency revenue and average, refunds. It calls `getOverview()`, so it shares the page cache. Cells pass through `SpreadsheetFormulaGuard`. Audited as `admin.analytics_exported`. The file goes to R2 at `R2PathBuilder::adminExportPath()`. The export contains only what the cards show; no series, no per-therapist rows.

### 2.2 S2: Admin Dashboard

- **Page and view.** `Dashboard.php` (route `/`), `dashboard.blade.php` (415 lines). Cards are Blade, not widgets. Presence ("online now") is client-side Alpine fed by a Reverb presence channel (`dashboard.blade.php:13-45`).
- **State.** None. No filters.
- **Data.** `getViewData()` (`Dashboard.php:110-133`) resolves eight service calls with `app()` (lines 112-124). Every render runs all eight; each is cached.

| Value | Service call | Query source | Cache |
|---|---|---|---|
| Therapist totals | `TherapistService::stats()` | `TherapistRepository::countByStatus()` (Eloquent, `withLinkedUser`, 30-day expiring) | 60 s |
| Patient totals | `AdminPatientService::stats()` | `AdminPatientRepository::countByStatus()`: `User::whereHas('patients', withoutGlobalScopes)`, so trashed rows count | unverified |
| Storage | `StorageService::getSystemStats()` | `file_usage` grouped by `uploaded_by`, joined to `therapist_profiles` | yes (`ADMIN_STATS_CACHE_KEY`, TTL unverified) |
| Subscriptions | `TherapistService::subscriptionDashboardStats()` | `countActiveSubscriptions` (`subscription_ends_at > now`), 7-day window | 60 s |
| Monthly revenue | `AdminBillingService::monthlyRevenueDashboardStats()` | `PaymentRepository::sumPaidRevenueForCalendarMonth()`: `SUM(amount)` across currencies | 60 s, key per month |
| Attention | `AdminDashboardService::attentionStats()` | expired, failed or overdue payments in 48 h, high storage, pending activation | 60 s |
| WhatsApp 24 h | `AdminDashboardService::whatsappMessagesLast24h()` | `audit_logs` actions `patient.portal_activation_sent` and `reminder.sent` | 60 s |
| Recent activity | `AdminDashboardService::recentActivity()` | last 5 `audit_logs` | 30 s |

Violation: `resolveOnlineAccounts()` calls `AdminUserRepository` from the Page (`Dashboard.php:69`).

CSS: `public/css/filament/Admin/Pages/admin-dashboard.css`.

### 2.3 S3: AI Usage

- **Page.** `AiUsage.php`, slug `ai-usage`, group "Business". Uses `ValidatesCustomDateRangeApply` and `WithPagination`. `canAccess()`, `mount()` and `loadDashboard()` all check admin.
- **State.** `period` (`daily|weekly|monthly|yearly`, default `monthly`), `dateFrom`, `dateTo`, `labelFilter` (`all|request_1|request_2`), `statusFilter` (`all|success|failed`), `summary` (array), `chartPayload` (array), `chartsLoaded`, `chartsRevision`.
- **Filter flow.** `resolveFilter()` -> `AiUsageAdminService::buildFilter()` -> `AiUsageDateRangeResolver::resolve()` -> `AiUsageFilterData`. Charts are deferred with `$wire.loadChartSeries()` and dispatch `admin-ai-usage-updated` to JS.
- **Chain.** `AiUsage` -> `AiUsageAdminService` (concrete) -> `CaseAgentBriefRequestRepository` (concrete). No interface, no binding.
- **Queries** (`CaseAgentBriefRequestRepository.php`). `summarize()` (line 75) is one aggregate on `case_agent_brief_requests` (counts, sums of tokens, `COUNT(DISTINCT therapist_id)`). `dailyBuckets()` (line 102) groups `TO_CHAR(created_at, 'YYYY-MM-DD')` and zero-fills with `CarbonPeriod` (lines 120-121). `labelSplit()` (line 148). `paginateForAdmin()` (line 169) shows 20 rows per page with the therapist name eager loaded. Filter is `whereBetween(created_at, [from, to])`.
- **Time.** Carbon in app zone (Beirut). Weekly is Mon-Sun, ends at `endOfWeek/Month/Year` (resolver lines 32, 36, 40), so **the range extends into the future**.
- **Cache.** 60 s (`AiUsageAdminService::CACHE_TTL_SECONDS`), key `admin:ai-usage:v2:...` plus a version integer. `AiUsageAdminCache::bump()` runs on every `record()` (repository line 60), so any new AI call invalidates all keys.
- **Charts.** Chart.js through `<x-chart-js-script>`: line (tokens), donut (by request), bar (requests). Canvas ids `admin-ai-usage-*`, `wire:ignore`.
- **CSS.** `public/css/filament/Admin/Pages/ai-usage.css`.

### 2.4 S4: AI Brief Limits

`CaseBriefLimits.php` is a CRUD table of per-therapist monthly limits on AI briefs, not analytics. It shows a used count per therapist. The Page injects `CaseAgentBriefLimitRepository` and `CaseAgentBriefUsageRepository` directly (`CaseBriefLimits.php:16-17,79-81`), skipping a Service. CSS: `ai-brief-limits.css`. No chart, no cache found.

### 2.5 S5-S10: other count surfaces

| Surface | Source | Notes |
|---|---|---|
| S5 Therapists stats | `TherapistService::stats()` (`Therapists.php:346`) | Same cache as the Dashboard. Shows `expiring_soon` (30 days, `therapists.blade.php:166`). |
| S6 Billing | `AdminBillingService::statsGlobal()` -> `PaymentRepository::statsGlobal()` | All-time `SUM(amount)` of paid, mixed currency. |
| S7 Storage | `StorageService::getSystemStats()` and `listWithUsage()` | Ledger sum grouped by `file_usage.uploaded_by`. |
| S8 Patients | `AdminPatientRepository::countByStatus()` | Distinct users, trashed patient rows included. |
| S9 Therapist Activity tab | `TherapistWhatsAppUsageService` -> `AuditLogRepository::whatsAppUsageCounts()` | Activation plus reminder counts for one therapist. Boundaries use `<=` for the end; every other analytics query is half-open. |
| S10 System Activity | `audit_logs` list with actor filter | Not aggregated. Basis for a per-therapist timeline. |

### 2.6 Flow diagram

```mermaid
flowchart TD
  subgraph Pages
    A[Analytics page]
    D[Dashboard page]
    U[AiUsage page]
    L[CaseBriefLimits page]
  end
  A -->|AdminAnalyticsFilterData| AS[AdminAnalyticsService]
  AS --> RES[AdminAnalyticsDateRangeResolver]
  AS --> SC[AdminAnalyticsSectionCache - Redis 120s]
  SC --> IR((IAdminAnalyticsRepository))
  IR --> AR[AdminAnalyticsRepository]
  AR --> DEF[AdminAnalyticsDefinitionsService]
  AR --> T1[(users, therapist_profiles, subscriptions, plans)]
  AR --> T2[(patients, appointment_schedules, payments, audit_logs)]
  A -. CSV .-> EX[AdminExportController -> queue -> ExportAdminAnalyticsAction -> R2]
  EX --> AS
  D -->|app()| DS[TherapistService / AdminPatientService / StorageService / AdminBillingService / AdminDashboardService]
  DS --> DR[Concrete repositories, cache 30-60s]
  U --> UA[AiUsageAdminService - 60s + version key]
  UA --> UR[CaseAgentBriefRequestRepository] --> T3[(case_agent_brief_requests)]
  L --> LR[CaseAgentBriefLimit/UsageRepository]
  CRON[00:10 Beirut: theralink:capture-admin-analytics-snapshot] --> CAP[CaptureAdminAnalyticsDailySnapshotAction]
  CAP --> IR
  CAP --> SNAP[(admin_analytics_daily_snapshots - nobody reads)]
```

---

## 3. Part 2: Problems in the current flow

### 3.1 Bugs from your list: cause and status

| # | Reported bug | Cause (where) | Status today |
|---|---|---|---|
| 1 | Future dates plotted as zeros on the patient chart | `PatientGrowthRepository::getGrowthBuckets()` zero-filled a `CarbonPeriod` from `$from` to `$to` (`16c1e922^`). Weekly, monthly and yearly resolved `$to` to the end of the calendar period, so days after today got `count = 0`. | Removed from Admin Analytics. **Still present in AI Usage**: `CaseAgentBriefRequestRepository.php:120-121` fed by `AiUsageDateRangeResolver.php:32,36,40`. |
| 2 | "Patient account growth" shows daily counts, not cumulative | The repository returned `COUNT(*)` per bucket. There was no baseline and no running total. It also counted `patients` rows (links, soft-deleted included), not accounts. | Removed. Any rebuild must define cumulative explicitly: baseline count before `from` plus running sum. |
| 3 | Status donut locked to all time | `SubscriptionOverviewRepository::countByStatus()` / `countByPlan()` took no date parameter and counted every historical `subscriptions` row, several per therapist. | Removed. The new page has no status or plan breakdown. |
| 4 | "Therapists nearing limits" lists subscription expiry | `TherapistLimitsRepository::listNearLimits()` used `storage >= 80% OR subscription_ends_at within 30 days`. The label check `->between(startOfDay, +30 days)` was also always true for any future end date (fixed partly in `ef65d360`). | Removed. |
| 5 | Storage shows 0 MB for everyone | **Not provable from code.** Candidates: (a) `file_usage` is attributed only by `uploaded_by`; patient-portal uploads and admin-uploaded exercise docs do not count for a therapist. (b) Only three upload paths write the ledger: `UploadExerciseDocumentFileAction`, `UploadPatientDocumentFileAction`, `UploadInjuryDocumentFileAction` (via `DocumentFileUploader`). The migration `2026_06_30_000001` creates the table with no backfill, so files stored earlier have no ledger rows. (c) `formatStorageMb()` shows one decimal, so small files read `0.0 MB`. (d) A second source of truth, `therapist_profiles.storage_used_bytes`, drives quota enforcement and can disagree. | Gone from the Analytics page. **Still shown on Dashboard (S2) and Storage (S7). The snapshot job copies the same ledger value into `storage_bytes`.** First Phase 2 action: compare `SUM(file_usage.file_size)` with `SUM(storage_used_bytes)` in a read-only query. **Unverified.** |
| 6 | Deltas shown as raw numbers | `countTrendDelta()` returned `"+N vs prior period"` and treated 0 as not positive. | **Fixed** in `AdminAnalyticsService::change()` (line 140): absolute, percent, direction, `null` percent when the previous value is 0. Physio's `AnalyticsService.php:684` still uses raw integers and treats 0 as positive. |
| 7 | Contradictory revenue empty-state copy | `buildRevenueAvailability()` said "Revenue analytics will populate once ... at least 5 required" when fewer than 5 paid payments existed, while the Dashboard and Billing pages showed real revenue from the same table. | **Fixed.** `analytics.blade.php:173` now says "No paid revenue was recorded in this period." |

### 3.2 Other bugs and risks in current code

**T1. UTC window bound to local-time columns (high, unverified).** `AdminAnalyticsDateRangeResolver` returns `from`/`to` as UTC instants. The repository binds them to `created_at`, `paid_at`, `updated_at` and `audit_logs.created_at` (`AdminAnalyticsRepository.php`, the `where(... '>=', $from)` lines). Laravel formats a Carbon binding with `format('Y-m-d H:i:s')` in the instance's own zone and does no conversion. `config/app.php:94` sets `Asia/Beirut`, `config/database.php` has no `timezone` key, and Laravel creates `timestamp(0) without time zone` columns by default. If rows hold Beirut wall-clock time, every event window is shifted by 2-3 hours. A signup at 00:30 Beirut would count in the previous day. The unit test `AdminAnalyticsDateRangeTest.php:20-24` checks the resolver only, not the SQL. **Check:** insert one test row at 00:30 Beirut in a throwaway test database and see which window counts it. The same `->utc()` pattern is in `snapshotRows()` (repository lines 82-83), so the snapshot has the same shift.

**T2. Snapshot state is captured at the wrong time.** `CaptureAdminAnalyticsDailySnapshotAction` runs at 00:10 for "yesterday" but `snapshotRows()` evaluates `active`, `paying`, `trial` and `storage_bytes` as of the moment it runs (`isFuture()` at line 171). A subscription that ended at 23:30 yesterday is stored as inactive for yesterday. State columns therefore describe the next morning, not the snapshot date.

**T3. Snapshot is write-only.** No code reads `admin_analytics_daily_snapshots`. The model `AdminAnalyticsDailySnapshot` is used only by a test. The table has no `completed`, `cancelled`, `cases`, `seen`, `AI` or WhatsApp-by-template columns.

**T4. Previous-period maths across DST (medium).** `previousFrom = fromLocal->subSeconds(seconds)` (resolver line 66). For a window that crosses a Beirut DST change (last Sunday of March and October), the second count differs by 3600, so `previousFrom` can land at 23:00 or 01:00 instead of midnight. Appointment filters then use `toDateString()` and can be off by one day. A 12-month window always crosses at least one change. Use calendar-aware subtraction (`subDays`, `subMonthsNoOverflow`) or build previous bounds from dates.

**T5. "Average revenue per paying therapist" divides by today's paying count.** The denominator is current-state while the numerator is for the window. For a historical window the figure is wrong, and the previous window's average uses the same denominator.

**T6. Refunds are time-bucketed on `payments.updated_at`.** Any later edit of a refunded payment (for example `payment.amount_updated`) moves it into a new period. There is no `refunded_at`.

**T7. Patients card is not time-bound but is computed twice.** `eventWindow()` returns `patients` for both windows. The value is the same current total; one query is wasted when compare is on.

**T8. Mixed definition of "active".** The card says "Active therapists" but means "enabled account with an unexpired active subscription". It is not "used the product recently" (see 4.2).

**T9. AI Usage zero-fill into the future** (bug 1 above) plus `TO_CHAR` bucketing. Because the column holds app-zone time, bucketing is consistent there. No T1-style shift exists in AI Usage.

**T10. Reminder `send success rate` excludes skipped, and deleted appointments drop out.** The join to `appointment_schedules` removes sends for hard-deleted appointments. The tooltip is honest ("Accepted by WhatsApp provider"), and the label is not "delivery rate".

**T11. The Redis store is hard-coded.** `AdminAnalyticsSectionCache.php:22`. The rest of the app uses `cache()`. If Redis is down the page fails outside the lock timeout path.

**T12. Filter option lists ride on every Livewire round trip.** `therapistOptions` (all therapists) is a public property (`Analytics.php:51`). At 1,000 therapists that is tens of kilobytes per request.

### 3.3 Architecture violations (DDD rules)

| # | Violation | File and line |
|---|---|---|
| V1 | Page calls a repository directly | `Dashboard.php:69` (`AdminUserRepository`); `CaseBriefLimits.php:16-17,79-81` |
| V2 | Page resolves services with `app()` (service locator), eight times per render | `Dashboard.php:112-124` |
| V3 | A **Service** contains SQL (query builders), including a window-function subquery | `AdminAnalyticsDefinitionsService.php:22-125` |
| V4 | A **Support** class runs DB queries | `AdminAnalyticsDateRangeResolver.php` (`validateForeignFilters`, `DB::table('subscription_plans')`, `DB::table('users')`) |
| V5 | A **Repository** depends on a **Service** (inverted direction) | `AdminAnalyticsRepository.php:17-19` |
| V6 | An **Action** writes with `DB::table()->upsert` instead of a repository | `CaptureAdminAnalyticsDailySnapshotAction.php:29` |
| V7 | Raw `DB::table` over tables owned by other domains (users, patients, payments, audit_logs, file_usage) skips their models, soft-delete scopes and policies | `AdminAnalyticsRepository.php` (whole file) |
| V8 | No interface or binding for `AdminAnalyticsService`, `AdminDashboardService`, `AiUsageAdminService`, `CaseAgentBriefRequestRepository`, `CaseAgentBriefLimitRepository`, `CaseAgentBriefUsageRepository`, `TherapistWhatsAppUsageService` dependencies; `AdminDashboardService` injects concrete repositories (`TherapistRepository`, `PaymentRepository`, `AuditLogRepository`) | various |
| V9 | Cache logic in a Service via the `Cache` facade with a hard-coded store | `AdminAnalyticsSectionCache.php:22` |
| V10 | Component named `physio.export-form` used by the Admin panel | `analytics.blade.php:106` |

### 3.4 Duplicated logic

| Metric | Implementations | Where |
|---|---|---|
| Active subscription | 4: Definitions service SQL (status + ends_at + `is_active`); `snapshotRows` PHP re-implementation; `TherapistRepository::countActiveSubscriptions` (ends_at only); `TherapistRepository::countByStatus` `active` (user `is_active` only) | `AdminAnalyticsDefinitionsService.php:35-71`; `AdminAnalyticsRepository.php:168-177`; `TherapistRepository` |
| Paying / trial | 2: Definitions SQL and `snapshotRows` PHP | same |
| Reminders sent | 4: overview (join, half-open), Dashboard 24 h (no join), Therapist Activity tab (join, `<=` end), snapshot (join, sent + failed) | `AdminAnalyticsRepository.php:229-243`; `AuditLogRepository.php` `countAutomatedWhatsAppMessagesSince`, `whatsAppUsageCounts` |
| Patients total | 3: Analytics (distinct users, soft deletes excluded), Dashboard (distinct users, **trashed rows included**), snapshot (rows per therapist) | `AdminAnalyticsRepository.php:294`; `AdminPatientRepository::countByStatus` |
| Revenue | 3: Analytics (per currency), Dashboard month (all currencies summed), Billing all-time (summed) | `PaymentRepository.php:46-84` |
| Expiring soon | 3 windows: 7 days (Dashboard), 30 days (Therapists page), none in the new Analytics page | `TherapistRepository.php` |
| Storage used | 3: ledger sum (Dashboard, Storage, snapshot), `storage_used_bytes` counter (quota), none on the new page | `StorageRepository.php`; `ReconcileTherapistStorageUsageAction` |
| Date-range resolvers | 4+: `AdminAnalyticsDateRangeResolver`, `AiUsageDateRangeResolver`, `TherapistWhatsAppUsageService::resolveLegacyRange`, `ResolvesPeriodDateRange` (core, Physio), plus `ValidatesCustomDateRangeApply` for the apply flow | listed |
| Bucket zero-fill (`TO_CHAR` + `CarbonPeriod`) | Copy-pasted in AI Usage; was copy-pasted in two Admin repositories | `CaseAgentBriefRequestRepository.php:102-146` |

### 3.5 Dead code

| File and line | Item | Evidence |
|---|---|---|
| `AdminAnalyticsService.php:13-14` | `CACHE_PREFIX` constant, marked `@deprecated` | Only caller is the next row |
| `BustAdminBillingCacheListener.php:26` | Forgets `admin-analytics:revenue:availability`, a key that is never written | Key died with the old service |
| `AdminAnalyticsDefinitionsService.php:16,91-97` | `inactiveTrials()` and `INACTIVE_TRIAL_DAYS` | No caller in `app/` or `resources/` |
| `AdminAnalyticsExportData.php:13-14` | `dateFrom`, `dateTo` constructor fields | Set by `GenerateAdminExportAction.php`, never read; the filter already holds the dates |
| `Analytics.php:131-136` | `getCacheMetaProperty()` computes `seconds`, then returns a hard-coded label | The label ignores the TTL constant |
| `AdminAnalyticsService.php:35-40` | Legacy preset mapping (`daily`, `weekly`, `monthly`, `yearly`) | Page never sends them; kept for queued exports and the controller whitelist (`AdminExportController.php:32`) |
| `AdminAnalyticsDailySnapshot` model | Referenced only from `tests/Feature/Domains/Analytics/AdminAnalyticsSnapshotTest.php` | The action bypasses it with `DB::table` |
| `admin_analytics_daily_snapshots` table | No reader (T3) | |
| `.worktrees/play-analytics` | Full second checkout of the same commit | Risk of editing the wrong copy |

Not dead but misleading: the Therapists page shows `expiring_soon`; the Dashboard type hint mentions it (`Dashboard.php:77`) but the Dashboard does not render it.

### 3.6 Performance

- **Window-function subquery repeated.** `effectiveSubscriptions()` (`ROW_NUMBER` over all subscriptions) runs in every one of the three count queries, again inside `currentPlanTherapistIds()` for each fact query when a plan is chosen, and again in `snapshotRows()`. With a plan filter and compare on, it can run about 12 times per cache miss. Index `subscriptions(therapist_id)` only covers the partition key, not the order.
- **~17 queries per overview** on a miss, serial. A miss is bounded by the 15 s lock and the 120 s cache.
- **Audit-log join** `audit_logs` -> `appointment_schedules` on `entity_id`. The new `audit_logs(action, created_at)` index (migration `2026_10_03_000012`) helps. The join key `entity_id` is covered only by `(entity_type, entity_id)`.
- **Demo-payment lookup** `payments.payment_provider = 'demo'` joined to every facts query; index `(payment_provider, status)` exists and does not match `DISTINCT subscription_id`.
- **AI Usage invalidation.** `AiUsageAdminCache::bump()` on every AI request invalidates every cached filter combination.
- **Dashboard** runs eight cache lookups every render. `StorageService::getSystemStats()` is cached (`ADMIN_STATS_CACHE_KEY`, `StorageService.php:132-139`); on a miss it runs a grouped scan of `file_usage` joined to every therapist profile.
- **Missing date indexes** (relevant ones only; existing ones are listed in section 6.7): `appointment_schedules.created_at`; `case_agent_brief_requests.created_at` alone (existing index leads with `therapist_id`); `users.last_login_at`; `subscriptions (therapist_id, created_at desc, id desc)`.
- **Present and fine:** `appointment_schedules (date, time, status)` serves global date ranges; `payments (paid_at, currency, subscription_id) WHERE status = 'paid'`; `patients (created_at, therapist_id) WHERE deleted_at IS NULL`; `therapist_profiles (created_at, user_id)`; `users (last_seen_at)`; `appointment_status_events (therapist_id, occurred_at)` and `(to_status, occurred_at)`.

### 3.7 Time zone and period boundaries

- Platform zone is `Asia/Beirut`, hard-coded in two places (`AdminAnalyticsDateRangeResolver::TIMEZONE` and `AdminAnalyticsDefinitionsService::PLATFORM_TIMEZONE`) and defaulted a third time in `AdminAnalyticsFilterData::$timezone`.
- Boundaries are half-open and the unit tests cover DST for the resolver. The weak points are T1 (SQL binding) and T4 (previous window).
- `appointment_schedules.date`/`time` hold practice wall-clock time; each row also stores `timezone`. The overview counts appointments by Beirut date strings. This matches the Sep 26 audit's time-zone note and is correct for a Beirut-only user base.
- Presets end tomorrow at 00:00, so "30 days" is the last 30 full days plus today. A running (partial) day is compared with full days in the previous window.
- Prior-period correctness: equal length in seconds, not calendar-aligned, and no "to date" alignment for partial months. The page labels it "previous period", which is accurate.
- Custom range cap of 24 months is enforced (`resolver line 292`); preset `12_months` is variable length (365 or 366 days).
- AI Usage and the WhatsApp tab use their own calendar presets and are inconsistent with the Admin Analytics trailing windows.

---

## 4. Part 3: Data availability for the target page

Legend: **Available** = a defensible query exists today. **Partial** = usable with a stated limit. **Missing** = needs new data.

### 4.1 Subscription states (target 1)

| State | Source | Verdict | Notes |
|---|---|---|---|
| Paying | `subscriptions` latest per therapist (`status = active`), `subscription_plans.is_free_trial = false`, `therapist_profiles.subscription_ends_at > now`, no `payments.payment_provider = 'demo'` | Available | Already in `AdminAnalyticsDefinitionsService`. Admin-granted paid plans with no payment count as paying unless the provider is `demo`. Product must confirm that definition. |
| Trial | Same, `is_free_trial = true` | Available | Flag exists since 2026-08-15; earlier rows default false. |
| Grace | `subscription_ends_at` between `now - 3 days` and `now` | Available (derived) | `TherapistSubscriptionGuard::POST_EXPIRY_GRACE_DAYS = 3`. Separately `SubscriptionExpiryService::processGrace()` **extends** the end date by 3 days for an expiring subscription and writes a subscription with notes `Auto grace: ...`. So "grace" has two meanings; the second leaves a row you can recognise only by its notes text. |
| Expiring | `subscription_ends_at` within 7 or 30 days | Available | Make buckets exclusive (0-7, 8-30). |
| Cancelled | `subscriptions.status = 'cancelled'`, `cancelled_at` | Available | `cancelled_at` was in the original table; `status` was backfilled in `2026_07_04_000001`. `SubscriptionStatus` has `active`, `cancelled`, `expired` only. |
| Churned (historical) | None | Missing | No end-of-subscription event. The snapshot table can provide it going forward. |

### 4.2 Active this week (target 2)

| Signal | Where | Verdict |
|---|---|---|
| `users.last_login_at` | Set by `UpdateLastLoginAt` listener on login | Available, current value only, not indexed |
| `users.last_seen_at` | `RecordUserLastSeen` middleware on Admin, Physio, Patient panels and in `bootstrap/app.php:57`; throttled to one write per 2 minutes (`THROTTLE_MINUTES = 2`); indexed | Available, **current value only** |
| Presence (online now) | Reverb presence channel (Dashboard) | Live only, nothing stored |
| `audit_logs` | `device.new_login`, `auth.login.*`, and action rows with `user_id` | Partial: only audited actions, no table-wide `user_id, created_at` index (existing: `(user_id, action)`) |
| Sessions table | `device_fingerprints.last_seen_at` | Partial: per device, current only |

"Active therapists this week" now = `last_seen_at >= now - 7 days`. A historical "active in week W" or a trend is **Missing** because `last_seen_at` is overwritten. See 5.5.

### 4.3 New therapists and patients (target 3)

| Metric | Source | Verdict |
|---|---|---|
| New therapists per day | `therapist_profiles.created_at` joined to `users` (exclude `deleted_at`); index `(created_at, user_id)` | Available. Hard-deleted therapists vanish. |
| New patients per day | `patients.created_at`, `deleted_at IS NULL`, distinct `user_id` for accounts; partial index exists | Available. A patient linked to two therapists is one account but two rows; the platform view should say which. |
| Cumulative | Baseline `COUNT` before `from` plus a running sum | Available, needs an explicit baseline query or `SUM() OVER`. |

### 4.4 Funnel: lead -> signup -> activated -> paying (target 4)

| Stage | Source | Verdict |
|---|---|---|
| Lead | `therapist_leads` (`created_at`, `status`, `source`) | Available. Source is a string enum: `referral`, `cold_outreach`, `event`, `inbound` (`TherapistLeadSource`). |
| Lead -> signup | No foreign key. Leads have `phone_digits` (unique); users have `phone_normalized` | Partial: match by phone. Status `subscribed` is set by hand. Needs a `converted_user_id` column to be reliable. |
| Signup | `therapist_profiles.created_at`. Therapists are created by an admin (`CreateTherapistWithSubscriptionAction`, `ManagesAdminTherapistCreate`); there is no self-signup source | Available. No signup source field exists. |
| Activated (account) | `users.account_claimed_at` | Available, but older rows may be backfilled. Confirm. |
| First patient | `MIN(patients.created_at)` per `therapist_id` | Available. Index `(therapist_id, created_at)` wanted. |
| First appointment | `MIN(appointment_schedules.created_at)` per therapist | Available. Hard deletes can move "first". |
| Paying | First `payments.status = 'paid'` non-demo per therapist's subscriptions | Available. |

Do leads carry a source? **Yes**, `therapist_leads.source` (nullable, indexed). Source for therapists who did not come through a lead: **no**.

### 4.5 Sessions completed vs cancelled (target 5)

Source: `appointment_schedules` (`therapist_id` -> `users.id`, `date`, `time`, `status`, `status_source`, `timezone`). Statuses: `scheduled`, `completed`, `cancelled`, `missed`.

- **Auto-complete rule.** `CloseAppointmentAtEndTimeAction` flips `scheduled` to `completed` at end time with `status_source = system`. A "completed" row with `status_source = system` means "not marked otherwise", not "attended". Show both: confirmed by therapist (`status_source = therapist`) and auto-completed.
- **Over time.** Current status by appointment `date` is Available. Time of transition is Available from `appointment_status_events` (`from_status`, `to_status`, `actor_id`, `source`, `occurred_at`) **only from 2026-09-27**; legacy rows are default `system`.
- **Cancelled on which day** (when it was cancelled, not the appointment date): events table only.
- Hard-deleted appointments leave no row in `appointment_schedules`; their events survive (no FK) with `therapist_id`.

### 4.6 Session day by hour heatmap (target 6)

Available: `EXTRACT(DOW FROM date)` and `EXTRACT(HOUR FROM time)` over `appointment_schedules`. Both are practice wall-clock; do not convert through Beirut. Index `(date, time, status)` covers a date-range scan. Decide the status filter (exclude cancelled; include missed or not).

### 4.7 Cases per therapist (target 7)

A case is a row in `injuries`: `therapist_id` -> `users.id`, `user_id` (the patient's user), `status` (`active`, `on_hold`, `closed`), `injury_date` (clinical start, nullable), `end_date` (set when closed), `created_at`, plus `body_area`, `severity`. One patient can have several cases and several therapists, so cases are counted by `injuries.therapist_id`, never by joining on the patient's `user_id` alone (the Sep 26 audit's F-1 leak, fixed in `ef65d360`). Admin must not read clinical fields (diagnosis, body area). Counts of opened (`created_at`), open now, and closed are Available. Reopen history is lost (`end_date` cleared on reopen). Audit actions `injury.opened` and `injury.closed` exist but carry the actor, not a therapist column.

### 4.8 WhatsApp sent, delivered, failed by template and therapist (target 8)

Messages go out through `WhatsAppChannel` using Twilio content templates. The seven template settings in `config/services.php:46-65` are: activation, login-ready, OTP, account-locked, appointment reminder (clinic), appointment reminder (private), subscription expiry.

| Question | Answer |
|---|---|
| Where are messages logged? | **There is no message table.** Logging is by `audit_logs` rows from each caller, plus one dedicated table `subscription_expiry_whatsapp_deliveries` (status, `sent_at`, `failed_at`, per therapist profile). |
| Delivery callbacks stored? | **No.** `routes/` has no Twilio status-callback endpoint. `WhatsAppChannel::send()` discards the Twilio response, so the message SID is never stored. "Delivered" and "read" are **Missing**. |
| Sent | Available for reminders (`reminder.sent`), activation (`patient.portal_activation_sent`), login-ready (`patient.login_ready_message_sent`), OTP (`password_recovery.otp_sent`). Expiry: table. Account-locked: only the failure is audited (`account.lockout_notification_failed`). |
| Failed | Partial: `reminder.failed_final`, `patient.login_ready_message_failed`, `password_recovery.whatsapp_delivery_failed`, expiry `failed_at`. Retried attempts are not terminal events. |
| By template | Partial: the audit row does not store the template SID. Action name or `location_type` implies it (reminder clinic vs private). |
| Attributable to a therapist? | Reminders: via `entity_id` -> `appointment_schedules.therapist_id` (breaks if the appointment is hard-deleted). Activation: `entity_id` -> `patients.therapist_id`. Expiry: via profile. OTP, login-ready, lockout: patient or user level, not a therapist. 46 old `reminder.sent` rows carry only `channel` (per the Oct 3 audit). |

Everything above "delivered" needs a new message log table and a status webhook (section 5.4).

### 4.9 AI usage per therapist over time (target 9)

Source: `case_agent_brief_requests` (`therapist_id`, `label` = `request_1|request_2`, `model`, `status` = success/failed, `duration_ms`, `prompt_tokens`, `completion_tokens`, `total_tokens`, `created_at`). Available. `AiUsageAdminService` reads it today but only aggregates globally and lists rows; there is no group by therapist. Index `(therapist_id, created_at)` exists. Each generate stores two requests (one per label). Limits and usage per therapist: `case_agent_brief_limits`, `case_agent_brief_usage`. Cost per request is out of scope.

### 4.10 Engagement segments and needs-attention rules (target 10)

| Rule | Data | Verdict |
|---|---|---|
| Never logged in / inactive 7 or 14 days | `last_login_at`, `last_seen_at` | Available (current) |
| Trial with no patient or no appointment | trials (4.1) plus first patient/appointment (4.4) | Available |
| Paying but inactive | paying plus `last_seen_at` | Available |
| Expiring in 7 days and inactive | expiry plus `last_seen_at` | Available |
| Storage near limit | `file_usage` ledger vs `max_storage` | Partial, see bug 5 |
| Reminders failing | `reminder.failed_final` count per therapist | Partial |
| Power / active / casual / dormant segments | sessions per week, patients, `last_seen_at` | Available as thresholds; thresholds are a product decision |
| Trend ("slipping") | needs history | Missing without daily activity (5.5) |
| Failed or overdue payment | `payments.status` | Available |

### 4.11 Therapist detail activity timeline (target 11)

`audit_logs` holds `user_id` (actor), `action`, `entity_type`, `entity_id`, `old_values`, `new_values`, `created_at`. System Activity (S10) lists it. Gaps for a per-therapist timeline:

- No `therapist_id` column. Events caused by others (patient claims account, system reminder) have `user_id` null or the patient.
- Attribution needs a join per entity type (appointment, patient, injury, exercise).
- Indexes: `(entity_type, entity_id)`, `(user_id, action)`, `created_at`, `(action, created_at)`. There is no `(user_id, created_at)`.
- `ActivityPresenterRegistry` and `ActivityLabels` already turn actions into text; reuse them. `AuditActionCatalog` lists known actions.
- Add `appointment_status_events` (has `therapist_id`) for session events.

Verdict: **Partial.** Actor-based timeline works today. A full timeline needs a denormalised subject column (5.7).

---

## 5. Part 4: Proposed clean structure (design only)

### 5.1 Keep, refactor, delete

| Keep | Refactor | Delete |
|---|---|---|
| `IAdminAnalyticsRepository` binding pattern; `AdminAnalyticsSectionCache` (lock + jitter); `AdminAnalyticsFilterData` idea; `AppointmentStatusEvent` stack; `ExportAdminAnalyticsAction` + queue flow; `admin_analytics_daily_snapshots` table (extend it); Chart.js components; page-prefixed scoped styles | `AdminAnalyticsDefinitionsService` (move SQL to a repository, keep definitions as constants and rules); `AdminAnalyticsDateRangeResolver` (remove DB calls, fix T1 and T4); `snapshotRows` (one definition, evaluate at the snapshot instant); `Dashboard` (inject services in the constructor, no `app()`); `AiUsage` date handling (clamp future); `TherapistWhatsAppUsageService` (use the shared period) | Dead items in section 3.5; `CACHE_PREFIX` and the listener line; legacy preset mapping once queued exports drain; `AdminAnalyticsDailySnapshot` model only if still unused after the reader exists; the `.worktrees/play-analytics` checkout after merge |

### 5.2 Service split

Each service sits behind an interface-bound repository (`Interface/Repositories/I...`, bound in `AnalyticsServiceProvider`). Each returns a typed DTO, never arrays of mixed shape. A thin page action per dashboard area calls the service; Pages hold no queries.

| Area | Service | Repository interface | Typical content |
|---|---|---|---|
| Overview | `AdminOverviewAnalyticsService` | `IAdminOverviewRepository` | The nine existing cards, attention list, sparkline series |
| Therapists | `AdminTherapistAnalyticsService` | `IAdminTherapistAnalyticsRepository` | Subscription states, new and cumulative therapists, active this week, engagement segments, needs-attention, per-therapist detail and timeline |
| Patients | `AdminPatientAnalyticsService` | `IAdminPatientAnalyticsRepository` | New and cumulative patients, cases per therapist (counts only) |
| Sessions | `AdminSessionAnalyticsService` | `IAdminSessionAnalyticsRepository` | Completed vs cancelled vs missed, confirmed vs auto-completed, day by hour heatmap |
| Messaging | `AdminMessagingAnalyticsService` | `IAdminMessagingAnalyticsRepository` | Sent, failed, (later) delivered by template and therapist |
| Subscriptions | `AdminSubscriptionAnalyticsService` | `IAdminSubscriptionAnalyticsRepository` | Plan mix (current), expiry buckets, churn, funnel, revenue per currency, refunds |
| AI | `AiUsageAdminService` (existing, add interface) | `ICaseAgentBriefRequestRepository` | Add group by therapist and clamp to now |

Actions: `CaptureAdminAnalyticsDailySnapshotAction` (writes via a snapshot repository), `ExportAdminAnalyticsAction`, `BuildTherapistAnalyticsDetailAction`. Definitions (active, paying, trial, grace) live in one class that returns **rules**, and each repository applies them in its own SQL.

### 5.3 One shared period filter

Rename and extend `AdminAnalyticsFilterData` into `AnalyticsPeriod`, used by every area, the export and AI Usage:

- Fields: `preset`, `from`, `to` (half-open), `previousFrom`, `previousTo`, `compare`, `bucket` (`hour|day|week|month`, auto from length), `planId`, `therapistId`, `timezone`.
- Methods: `dbFrom()` / `dbTo()` (instants in the **storage** zone, fixing T1), `dateFrom()` / `dateTo()` (practice dates for appointment columns), `effectiveTo()` (clamped to now, so series never run into the future), `bucketKeys()` (zero-filled, partial-bucket flag), `fingerprint()`, `label()`.
- Previous period built with calendar-aware arithmetic (fixes T4); for months and years offer "same period last year" later.
- One resolver (Support class, no DB). The plan and therapist ID validation moves to the page-level action or a repository.
- Filter state on pages: one Livewire trait (`HasAnalyticsPeriod`) holding `period`, `dateFrom`, `dateTo`, `compare`, `planId`, `therapistId`; widgets (Blade sections or Livewire child components) receive the DTO, not raw strings.

### 5.4 Live with cache vs nightly snapshot

| Live + cache (120 s, per-section keys, existing lock) | Snapshot (nightly, read by charts) |
|---|---|
| Current-state counts (active, paying, trial, expiring, grace) | Daily subscription state counts (history of active, paying, trial, cancelled, churned) |
| Needs-attention lists, active this week | Daily active therapists (from activity table, 5.5) |
| Heatmap (indexed live scan; cache 10 min) | Daily sessions by status and source per therapist |
| Therapist detail timeline (paged) | Daily patients and cases per therapist (new and total) |
| Funnel (cohort, cache 10 min) | Daily WhatsApp sent and failed per therapist per template |
| | Daily AI requests and tokens per therapist |
| | Daily revenue per currency (already there per therapist) |
| | Storage bytes (after the 0 MB question is resolved) |

Snapshot design: extend `admin_analytics_daily_snapshots` (already unique on `snapshot_date, therapist_id`) with the columns above, add a small reader repository, fix T2 by evaluating state at `snapshot_date 23:59:59` Beirut (or accept "state at 00:10" and name the column honestly), and add a backfill command for event metrics that can be recomputed from source (appointments, patients, payments, AI requests). State metrics cannot be backfilled. Platform totals are `SUM` over therapist rows; a platform row is optional. Keep the job at 00:10 Beirut with `withoutOverlapping` and `onOneServer` (already set in `routes/console.php:26-31`).

### 5.5 last_active_at

`users.last_seen_at` already exists, is indexed, throttled to one write per 2 minutes, and runs on all panels. Use it as `last_active_at` with no new column. For history add `user_daily_activity` (`user_id`, `activity_date` in Beirut, `first_seen_at`, `last_seen_at`, `hits`) with unique `(user_id, activity_date)`. Write it from `RecordUserLastSeen` at most once per user per day (a cache key guard), so cost is one upsert per user per day. That gives weekly and daily active therapists and slipping trends, and feeds the snapshot. Do not use `audit_logs` for activity: sparse and unindexed for this.

### 5.6 Chart library

| Option | For | Against |
|---|---|---|
| **Keep Chart.js** (recommended) | Already loaded by `<x-chart-js-script>`, used by AI Usage and Physio; handled by existing Livewire destroy and rebuild, dark mode, reduced motion and CSP nonce patterns; vendor file pinned at `public/js/vendor/chart.js/4.4.1/` | No native heatmap; use a CSS or semantic HTML grid for the heatmap (more accessible) or the `chartjs-chart-matrix` plugin |
| ApexCharts via a Filament 4 plugin | Heatmap, sparkline and annotations built in | `tests/Unit/Architecture/DeadVendorAssetGuardTest.php:7` forbids ApexCharts under `public/js`; the plugins are widget-based (`ApexChartWidget`) and this panel has no widgets; a second runtime to cover with CSP nonces and Livewire teardown; Filament 4 plugin compatibility **unverified** here |

Recommendation: keep Chart.js; build the heatmap as an HTML grid with a color scale and a text alternative. Revisit ApexCharts only if the product wants interactions Chart.js cannot give, and then change the guard test deliberately.

### 5.7 Indexes (verify with `EXPLAIN (ANALYZE, BUFFERS)` on production volume before adding)

| Table | Index | Serves |
|---|---|---|
| `subscriptions` | `(therapist_id, created_at DESC, id DESC)` | Latest-subscription ranking used in every fact query |
| `subscriptions` | `(plan_id, status)` | Plan mix |
| `users` | `(last_login_at)` partial `WHERE role = 'therapist'`; `(role, account_claimed_at)` | Risk lists, activation funnel |
| `appointment_schedules` | `(therapist_id, created_at)` | First appointment, funnel |
| `patients` | `(therapist_id, created_at)` partial `WHERE deleted_at IS NULL` | First patient per therapist |
| `injuries` | `(therapist_id, created_at)` | Cases opened (check whether present) |
| `case_agent_brief_requests` | `(created_at)` | Admin date range without a therapist |
| `payments` | `(status, updated_at)` partial `WHERE status = 'refunded'`, or add `refunded_at` | Refunds (T6) |
| `audit_logs` | `(entity_type, entity_id, action)` or a `subject_therapist_id` column with `(subject_therapist_id, created_at)` | Timeline and reminder joins |
| `therapist_leads` | `converted_user_id` (new FK) | Lead to signup |
| `user_daily_activity` (new) | unique `(user_id, activity_date)`, index `(activity_date)` | Active therapists |
| `outbound_messages` (new) | `(therapist_id, created_at)`, `(template_key, status, created_at)`, unique `provider_sid` | Messaging |

Already present and sufficient: `payments (paid_at, currency, subscription_id) WHERE status = 'paid'`, `audit_logs (action, created_at)`, `therapist_profiles (created_at, user_id)`, `patients (created_at, therapist_id)` partial, `appointment_schedules (date, time, status)`, `appointment_status_events` (three indexes), `users (last_seen_at)`.

### 5.8 Messaging data (new)

An `outbound_messages` table (`therapist_id` nullable, `patient_id` nullable, `user_id`, `template_key`, `provider_sid`, `status` queued/sent/delivered/read/failed, `error_code`, `queued_at`, `sent_at`, `delivered_at`, `failed_at`), written by `WhatsAppChannel` after `messages->create()` returns, and updated by a signed Twilio status-callback route. History starts at deploy; existing audit rows can seed "sent" and "failed" for reminders and activation with `template_key` inferred. This is the only way to answer target 8 (delivered).

---

## 6. Open questions for your decision before Phase 2

1. **Scope.** Should Phase 2 rebuild only Admin Analytics, or also fix the Dashboard (S2) and AI Usage (S3) so the whole Admin panel uses the same period filter and definitions?
2. **Time storage (T1).** Do you want me to confirm, with one throwaway-test-database row, whether event timestamps are stored as Beirut wall-clock? If yes, the fix is to bind storage-zone instants instead of UTC.
3. **Definition of "active therapist".** Account is enabled with an unexpired subscription (today), or logged in or seen in the last 7 days, or both as separate cards?
4. **Paying definition.** Is a non-trial plan granted by an admin with no payment "paying"? Today only `payment_provider = 'demo'` is excluded.
5. **Grace.** Count the 3-day post-expiry window as its own state, and treat the "auto grace" extension as grace or as paying?
6. **Patient count.** Platform total as distinct accounts (users) or care relationships (rows)? Dashboard and Analytics disagree today.
7. **Storage 0 MB.** May I run one read-only aggregate on the development database (`SUM(file_usage.file_size)` vs `SUM(storage_used_bytes)`) at the start of Phase 2 to settle the cause? Production data is not reachable from here and will not be touched.
8. **Snapshot scope.** Extend `admin_analytics_daily_snapshots` with the columns in 5.4 and add a backfill for event metrics, or start clean from the deploy date?
9. **Activity history.** Approve the `user_daily_activity` table (5.5), or is current `last_seen_at` enough for "active this week"?
10. **WhatsApp delivery.** Approve the `outbound_messages` table and a Twilio status webhook (5.8)? Without it the page can show only "sent" and "failed", labelled as provider acceptance.
11. **Lead link.** Add `converted_user_id` to `therapist_leads` so the funnel can start from a lead, or match by phone only?
12. **Completed vs confirmed.** Show completed split into therapist-confirmed and auto-completed (using `status_source`)? Legacy rows all read as auto-completed.
13. **Heatmap statuses and zone.** Which statuses count (exclude cancelled only, or also missed), and is practice wall-clock time the right axis for an all-therapist view?
14. **Chart library.** Confirm Chart.js with an HTML-grid heatmap, or reverse the ApexCharts guard test deliberately.
15. **Worktree.** Which copy is authoritative, `play` or `.worktrees/play-analytics`, so Phase 2 edits only one?

---

*End of Phase 1. No code, migration, config or data was changed.*
