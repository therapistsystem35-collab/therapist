# Admin Panel Performance Recon — 2026-08-03

Phase 1 read-only recon. No code changes, no branch, no commits.

## Scope

Admin Filament panel only:

- `app/Providers/Filament/AdminPanelProvider.php`
- `app/Filament/Admin/**` (Pages, Livewire, Concerns, Navigation)
- `resources/views/filament/admin/**`
- Domain services exclusively or heavily serving Admin: `AdminAnalyticsService`, `AdminDashboardService`, `AdminBillingService`, `StorageService`, `SystemActivityAdminService`, `TherapistService`, `AdminPatientService`, `ExportContactSubmissionsAction`
- Shared components mounted by Admin (`BaseNotificationsPage`, LaralCN shell, `NotificationBadge`) — compared against Physio panel findings from `physio-panel-perf-recon-2026-08-02.md`; only Admin-specific differences noted.

Out of scope: Patient and Physio panel internals (except shared component admin-specific usage).

## Method

All 100 prompts from `performance-audit.md` reviewed against actual Admin panel code. React/Next.js-specific prompts (1–4, 8, 10–12, 16, 17 most of 36–46) are N/A and are marked with a one-line reason. Findings are tied to real files and line numbers.

## Special-Attention Results

### Dashboard stat card caching

**Confirmed correct:** `TherapistService::stats()` → `admin:therapists:stats` (60s), `AdminPatientService::stats()` → `admin:patients:stats` (60s), `StorageService::getSystemStats()` → `admin:storage:stats` (60s), `AdminDashboardService::attentionStats()` → `admin:dashboard:attention_stats` (60s), and `TherapistService::subscriptionDashboardStats()` → `admin:dashboard:subscription_stats` (60s). All five are read from cache on every Dashboard load after the first warm hit — no recomputation.

**Known issue status — `admin:patients:stats` not busted by Physio patient ops:**
**CONFIRMED FIXED** (not a current issue). `PatientService.php:272` calls `AdminPatientListCacheInvalidator::forget()` after a Physio-side patient creation, and `UnlinkPatientFromTherapistAction.php:85` calls it on patient unlink. Both are in the Domain layer so they fire regardless of which panel triggered the action. This was evidently resolved since the concern was first noted.

**Not cached (new findings):** Two Dashboard data calls have no cache wrapper:
- `AdminBillingService::monthlyRevenueDashboardStats()` → 2 SQL queries (SUM on payments table) on every Dashboard load.
- `AdminDashboardService::recentActivity()` → 1 SQL query (SELECT … LIMIT 5 ORDER BY created_at DESC on audit_logs) on every Dashboard load.

### AdminAnalyticsService — 11x-query bug check

**Absent.** `AdminAnalyticsService::loadAnalytics()` (called from `Analytics.php:131–142`) makes 6 independent service calls: `getSummary()`, `getTherapistGrowth()`, `getPatientGrowth()`, `getSubscriptionBreakdown()`, `getRevenueAvailability()`, `getTherapistLimits()`. Every one wraps its own `cache()->remember()` at 120s TTL. No repeated/redundant query pattern analogous to the Physio 11x-query bug exists. `buildSummary()` does call `storageService->getSystemStats()` internally, but that hits the same `admin:storage:stats` 60s cache key — it is a cheap cache read, not a DB query.

### Therapist list — N+1 on subscription/quota per-row

**Absent from list query itself.** `TherapistService::getFilteredTherapists()` delegates to the repository; no evidence of per-row subscription/quota sub-queries in the list path.

**Present in plan payload computed property.** `Therapists.php::getPlansPayloadProperty()` (lines 628–665) iterates over all active `SubscriptionPlan` rows and calls `$this->discountRepository->findActiveForPlan($plan->id)` inside the loop — 1 query for plans + 1 query per plan for its active discount = N+1 DB queries. Same pattern repeated verbatim in `TherapistDetails.php::getPlansPayloadProperty()` (lines 776–831). Both are Livewire computed properties (no memoization across renders). `DiscountSubscriptionPlanRepository::findActiveForPlan()` has no `cache()` wrapper.

### Billing page — payment history pagination, synchronous PDF

**No synchronous PDF generation found.** The Billing page shows payment rows; no PDF rendering on the Admin side.

**Unbounded list (serious).** `AdminPaymentsTable::render()` (lines 83–88) calls `billingService->listAll()` which calls `paymentRepository->listAll()` and returns the entire matching collection (Eloquent `->get()` with no limit). Every filter change re-renders the Livewire component, re-fetching all matching rows into PHP memory. No pagination exists on this table. As payment records grow this becomes a large memory and transfer problem.

### System Activity — filter dropdown query cost

**Present (uncached).** Three dropdown-population methods fire expensive aggregate queries over the entire `audit_logs` table on every filter interaction:

- `SystemActivityAdminService::actionOptions()` → calls `auditLogRepository->countByAction()` (full `GROUP BY action COUNT(*)` scan) + `listDistinctActions()` (full `DISTINCT action` scan) on every render and every panel-category filter change.
- `SystemActivityAdminService::actorOptions()` → `AuditLog::query()->distinct()` over `user_id` with `with(['user'])` eager-load — full distinct scan + N user lookups on every render.
- `SystemActivityAdminService::entityTypeOptions()` → full `DISTINCT entity_type` scan + `countByEntityType()` GROUP BY scan on every render.

None of these results are cached. As `audit_logs` grows (it records every admin/physio/patient action), these queries grow linearly.

### Contact Submissions — export synchrony and dataset size

**Synchronous, fully in-memory.** `ExportContactSubmissionsAction::generate()` (lines 22–84) calls `contactSubmissionService->listAll($data->filter)` which loads the entire filtered result into a PHP collection, then writes all rows to `php://temp` and reads the buffer back with `stream_get_contents()`. The final `response()->streamDownload()` streams that pre-built buffer string — it is not genuinely chunked/streaming. For small contact tables this is fine; for large exports under a wide date range it buffers everything in memory.

**Max dataset size is bounded** by the contact submissions table (public contact form), which realistically stays small — this is low urgency.

### Therapist export trigger from TherapistDetails

**Already handled.** `TherapistDetails::confirmExportTherapist()` (line 1241) calls `RequestTherapistExportAction::execute()` which dispatches a queued job. The only on-path cost is one `TherapistExportRequest` model insert + `refreshExportStatus()` (one SELECT on `therapist_export_requests`). No additional query cost beyond the already-async job system.

**Issue: `wire:poll.3s.keep-alive` always-on.** `therapist-details.blade.php:388` polls `refreshExportStatus()` every 3 seconds with `keep-alive` unconditionally. This fires a `TherapistExportRequest` DB query every 3 seconds for any admin viewing any therapist detail page, even when no export is active. Should be conditioned on `$this->exportStatus` being `pending` or `generating`.

### Database backup trigger

**N/A — no local DB backup action exists.** `LogsAccess.php` renders only an external link to the LogBull UI in a new tab. No server-side database backup streaming action is present in the Admin panel.

### Storage page — cached aggregate and per-therapist list

**System aggregate: correctly cached.** `StorageService::getSystemStats()` is wrapped in `cache()->remember('admin:storage:stats', 60)` — confirmed in `StorageService.php:133–139`.

**Per-therapist list: uncached.** `StoragePage::getViewData()` (lines 133–137) calls `$this->storageService->listTherapistsWithUsage(search: $this->search)` on every render. This runs a full SQL JOIN query across all `therapist_profiles` rows. No caching on the list result. With an empty search it returns every therapist. The query itself is a single efficient JOIN (not N+1), so it is acceptable at current scale but has no cache layer.

### Redis cache — encrypted field safety

**No encrypted fields cached.** Admin-facing cache keys (`admin:therapists:stats`, `admin:patients:stats`, `admin:storage:stats`, `admin:dashboard:attention_stats`, `admin:analytics:*`, `admin:dashboard:subscription_stats`) store only counts, sums, and percentage aggregates — no PII or encrypted model fields. `therapist:{id}:storage_used_bytes` stores an integer byte count. All cache values are safe.

### Sidebar notification badge — polling frequency

**Already handled (shared component, same fix as Physio).** `NotificationBadge` Livewire component uses `wire:poll.visible.15s` (confirmed in `notification-badge-laralcn.blade.php:2` and `notification-badge.blade.php:6`). Admin sidebar mounts this badge via `sidebar-nav-groups.blade.php:82,125`. Same `visible` guard applies — no polling when the sidebar is offscreen.

### Admin panel asset / bundle size — Analytics charts

**Chart.js, not ApexCharts.** The Admin Analytics page (`analytics.blade.php:269`) uses `<x-chart-js-script :dataAttributes="['admin-analytics-chartjs' => '1']" async />`. The `chart-js-script` component includes `data-navigate-once` (`chart-js-script.blade.php:10`) — the SPA re-injection bug found in Physio panel (#42 in physio recon) is **not present** on Admin Analytics because `data-navigate-once` was already in the component template. Admin panel does not load FullCalendar or other heavy chart dependencies beyond Chart.js and the shared Filament Alpine bundle.

**No CSS render-blocking bloat matching Physio's issue.** Admin `styles.blade.php` does not appear to include the 1531-line `template-details.css` or 2196-line `patientCaseDetail.css` loaded globally on every Physio page. Admin-specific CSS scope is narrower.

---

## Findings Table

| # | Area | Status | File(s) | One-line note |
|---|------|--------|---------|---------------|
| 1 | Frontend Rendering | N/A | — | React.memo / memoization boundaries do not apply; Livewire is server-rendered. |
| 2 | Frontend Rendering | N/A | — | No expensive in-component computations on every re-render; data loaded in `mount()` / `getViewData()`. |
| 3 | Frontend Rendering | N/A | — | React useCallback / prop stability not applicable. |
| 4 | Frontend Rendering | N/A | — | No client global store (Redux/Zustand). |
| 5 | Frontend Rendering | Already Handled | `Therapists.php:580-582`, `SystemActivity.php:357-392` | All large tables are paginated (Therapists, SystemActivity, ContactSubmissions). AdminPaymentsTable is the exception (see #52). |
| 6 | Frontend Rendering | Already Handled | `SystemActivity.php:84` | `updatedSearch` trims and resets page — no on-every-keystroke expensive work; no global debounce needed beyond Livewire's request batching. |
| 7 | Frontend Rendering | N/A | — | No Alpine scroll/resize handlers on admin pages. |
| 8 | Frontend Rendering | Already Handled | Livewire 3 | Multiple Livewire property updates in one action batched into single request/response. |
| 9 | Frontend Rendering | N/A | — | No IntersectionObserver-dependent scroll triggers needed on current admin pages. |
| 10 | Frontend Rendering | N/A | — | No CPU-heavy client-side computation; all aggregates are server-side. |
| 11 | Frontend Rendering | N/A | — | No runaway client-side loops identified. |
| 12 | Frontend Rendering | Already Handled | Admin loop views | `wire:key` used on paginated items in admin views. |
| 13 | Frontend Rendering | N/A | — | No heavy offscreen components that mount unconditionally (unlike Physio's CaseSessionPanel). |
| 14 | Perceived UX | Absent | `dashboard.blade.php` | Dashboard stat cards show no skeleton while initial data loads; blank card shells appear during first Livewire mount. |
| 15 | Perceived UX | Absent | `Therapists.php`, `SystemActivity.php` | Status-change and filter actions wait for full server round-trip with no optimistic UI. |
| 16 | Perceived UX | Already Handled | `AdminPanelProvider.php:96` | `->spa()` enabled; SPA navigation covers route transitions. |
| 17 | Perceived UX | N/A | — | Not a streaming SSR React app. |
| 18 | Perceived UX | Already Handled | Admin forms/actions | Livewire `wire:loading` states present on action buttons across admin forms. |
| 19 | Perceived UX | Absent | `Dashboard.php:94-116` | Dashboard loads all stat data synchronously on mount; no below-fold deferred sections. |
| 20 | Perceived UX | Already Handled | `AdminPanelProvider.php:98-110` | Critical admin CSS injected via `PanelsRenderHook::HEAD_START`; admin CSS scope is narrower than Physio. |
| 21 | Perceived UX | Already Handled | Filament SPA | SPA progress bar + Livewire transition. |
| 22 | Perceived UX | Absent | `AdminPanelProvider.php` | No `<link rel="preconnect">` for R2 or any third-party origin used during admin sessions. |
| 23 | Perceived UX | N/A | — | No layout-shifting images on admin pages. |
| 24 | Perceived UX | Already Handled | `laralcn/shell-open.blade.php` | LaralCN sidebar/header shell renders before page body content. |
| 25 | Images/Media | N/A | — | No raster images served from admin pages; avatars via `TheraLinkUiAvatarsProvider`. |
| 26 | Images/Media | N/A | — | No responsive `srcset` images on admin pages. |
| 27 | Images/Media | N/A | — | No below-fold `<img>` tags on admin pages. |
| 28 | Images/Media | N/A | — | No patient documents displayed inline in admin panel. |
| 29 | Images/Media | N/A | — | No layout-shifting inline images. |
| 30 | Images/Media | Already Handled | Shared styles | Fonts via Bunny CDN in global Vite build. |
| 31 | Images/Media | Already Handled | Global CSP | `font-display` handled at CDN/framework level. |
| 32 | Images/Media | N/A | — | No video elements in admin panel. |
| 33 | Images/Media | Already Handled | `public/css/filament/Admin/*` | Admin CSS self-hosted. |
| 34 | Images/Media | N/A | — | Admin uses `<x-heroicon-*>` components (no raw SVG blob inline). |
| 35 | Images/Media | N/A | — | Admin static CSS served from app origin. |
| 36 | JS Bundles | N/A | — | No React route bundles; Filament/Livewire/Alpine ship via framework. |
| 37 | JS Bundles | N/A | — | No dead npm dependencies identified in admin scope. |
| 38 | JS Bundles | N/A | — | Tree-shaking is a global Vite concern. |
| 39 | JS Bundles | Already Handled | `analytics.blade.php:269`, `chart-js-script.blade.php` | Chart.js loaded with `data-navigate-once` — no SPA re-injection bug (unlike original Physio finding #42). Admin does not load FullCalendar. |
| 40 | JS Bundles | Already Handled | Filament, `panel-scripts.blade.php` | Framework scripts `defer`/`async`; shared scripts use `data-navigate-once`. |
| 41 | JS Bundles | Already Handled | Production | Vite production build minifies JS/CSS. |
| 42 | JS Bundles | Already Handled | `chart-js-script.blade.php:10` | `data-navigate-once` present — re-injection on SPA nav prevented. |
| 43 | JS Bundles | N/A | — | No heavy client library candidates to swap on admin pages. |
| 44 | JS Bundles | Already Handled | Vite | Content-hashed filenames in `public/build/`. |
| 45 | JS Bundles | N/A | — | Vendor/app chunk split is global Vite concern. |
| 46 | JS Bundles | Already Handled | Admin styles | Admin `styles.blade.php` does not carry the 3700+ lines of physio page-specific CSS that was a blocking issue on Physio panel. |
| 47 | Network/API | Already Handled | Infrastructure | gzip/brotli at reverse proxy. |
| 48 | Network/API | Present | `AdminPaymentsTable.php:83-88` | `billingService->listAll()` returns the entire matching payment collection per render — no pagination, unbounded as payments grow. |
| 49 | Network/API | Already Handled | `AdminAnalyticsService.php` | Each of the 6 analytics calls returns from `cache()->remember()` in one hop. |
| 50 | Network/API | Already Handled | `Dashboard.php:94-116` | Dashboard data calls hit 60s stat caches; no sequential waterfall of slow queries. |
| 51 | Network/API | Already Handled | Livewire | Single component lifecycle per request; no duplicate concurrent Livewire fetches. |
| 52 | Network/API | Present | `AdminPaymentsTable.php:83-88`, `PaymentRepository.php:22-25` | Payments table has no server-side pagination — `listAll()` fetches every row per render. |
| 53 | Network/API | N/A | — | No outbound HTTP from admin panel request path (DB and cache only). |
| 54 | Network/API | Already Handled | `PreventSensitiveResponseCaching.php` | Authenticated admin pages get `Cache-Control: no-store`. |
| 55 | Network/API | N/A | — | No client stale-while-revalidate library. |
| 56 | Network/API | N/A | — | No per-item micro-request pattern on admin pages. |
| 57 | Network/API | Already Handled | Laravel | HTTP keep-alive handled by web server / Laravel HTTP client defaults. |
| 58 | Network/API | N/A | — | No edge cache for personalized admin HTML. |
| 59 | Network/API | Already Handled | `AdminAnalyticsService.php`, `AdminDashboardService.php` | Server-side `Cache::remember` for analytics and dashboard stat reads. |
| 60 | Caching | Present (partial) | `AdminBillingService.php:41,46-80`, `AdminDashboardService.php:46-53` | `statsGlobal()`, `monthlyRevenueDashboardStats()`, and `recentActivity()` have no `cache()->remember()` wrapper; they re-query the DB on every Dashboard/Billing page load. |
| 61 | Caching | Already Handled | `PreventSensitiveResponseCaching.php` | Authenticated admin paths forced `no-store`. |
| 62 | Caching | Already Handled | `AdminAnalyticsService.php:52-109` | All 6 analytics service methods use `cache()->remember()` at 120s TTL. |
| 63 | Caching | Already Handled | `TherapistService.php:534,541`, `AdminPatientService.php:89`, `StorageService.php:134-139`, `AdminDashboardService.php:29-44` | Stat card TTLs are intentional and documented (60s therapists/patients/storage/attention; 120s analytics). |
| 64 | Caching | Already Fixed | `PatientService.php:272`, `UnlinkPatientFromTherapistAction.php:85` | Previously flagged: "Physio patient create/unlink does not bust `admin:patients:stats`" — **confirmed resolved**: both Physio-side patient create and unlink call `AdminPatientListCacheInvalidator::forget()`. |
| 65 | Caching | Already Handled | Config | Redis used for all admin stat caches. |
| 66 | Caching | N/A | — | Personalized Filament pages not suitable for fragment/page cache. |
| 67 | Caching | N/A | — | No cache-warming paths needed given short (60s) TTLs. |
| 68 | Caching | Absent | Admin panel | No service worker / PWA asset cache. (Not a priority for an admin panel.) |
| 69 | Database | N/A | — | Index analysis requires query profiler/DB tooling; not determinable from code alone. |
| 70 | Database | Present | `Therapists.php:628-665`, `TherapistDetails.php:776-831` | `getPlansPayloadProperty()` loops over active plans calling `discountRepository->findActiveForPlan($plan->id)` per iteration — 1+N queries (N = active plan count); no caching or batch fetch. |
| 71 | Database | Already Handled | Repository selects | Hot queries use specific column selects rather than `SELECT *` in the StorageRepository and Analytics repositories. |
| 72 | Database | N/A | — | Composite index analysis requires profiler/EXPLAIN; not determinable from code. |
| 73 | Database | Present | `AdminPaymentsTable.php:83-88` | Billing payments table has no pagination — all matched rows fetched and sent to view per render. |
| 74 | Database | N/A | — | Slow query log/profiler analysis not run in this recon pass. |
| 75 | Database | Present | `SystemActivityAdminService.php:38-83`, `AuditLogRepository.php:37-76` | `countByAction()`, `countByEntityType()`, `listDistinctActions()`, `actorOptions()` — four aggregate/distinct queries over all `audit_logs` on every SystemActivity page render; none are cached. |
| 76 | Database | N/A | — | No bulk insert/update paths on admin request path. |
| 77 | Database | N/A | — | Covering index analysis requires profiler. |
| 78 | Database | Already Handled | Stat caches | Dashboard and analytics caches act as pre-computed read models (60s–120s TTL). |
| 79 | Database | Already Handled | Laravel | DB connection pool managed by PHP-FPM / Laravel config. |
| 80 | Database | Present | `AdminPaymentsTable.php:83-88` | `billingService->listAll()` loads entire matched payment collection into PHP memory per render — no chunking or cursor. |
| 81 | Database | N/A | — | No hot cross-join read paths identified that would benefit from denormalization. |
| 82 | Database | N/A | — | No read replica configured; single DB appropriate at current scale. |
| 83 | Database | N/A | — | `audit_logs` table could benefit from future time-based partitioning as it grows (note for future). |
| 84 | Database | N/A | — | Statement timeouts are an infrastructure/DB config concern, not in-code. |
| 85 | Backend/Concurrency | Already Handled | `TherapistDetails.php:1234-1255`, `RequestTherapistExportAction.php` | Therapist export trigger dispatches a queued job; no on-path computation beyond a model insert. |
| 86 | Backend/Concurrency | Present (partial) | `ExportContactSubmissionsAction.php:22-84` | Contact CSV export uses `streamDownload()` but builds full in-memory buffer first (`php://temp` + `stream_get_contents()`); not genuinely chunked. Low urgency given small contact table. |
| 87 | Backend/Concurrency | N/A | — | No blocking I/O on admin request path beyond DB queries. |
| 88 | Backend/Concurrency | N/A | — | Not serverless. |
| 89 | Backend/Concurrency | N/A | — | No profiler data available in this recon pass. |
| 90 | Backend/Concurrency | Already Handled | Laravel | DB client and cache client reused across requests via Laravel's service container. |
| 91 | Backend/Concurrency | N/A | — | No external API dependencies on admin request path. |
| 92 | Backend/Concurrency | N/A | — | Admin panel is behind `EnsureUserIsAdmin` auth — no public rate-limit exposure. |
| 93 | Backend/Concurrency | Already Handled | Laravel | Blade templates compiled and cached. |
| 94 | Backend/Concurrency | N/A | — | No non-critical external features that could cascade-fail on admin pages. |
| 95 | Monitoring | N/A | — | RUM setup is outside recon scope. |
| 96 | Monitoring | N/A | — | Lighthouse audit not run. |
| 97 | Monitoring | N/A | — | LCP measurement not run. |
| 98 | Monitoring | N/A | — | CLS measurement not run. |
| 99 | Monitoring | Present | `therapist-details.blade.php:388` | `wire:poll.3s.keep-alive="refreshExportStatus"` fires a DB query every 3s unconditionally, even when no export is in progress. |
| 100 | Monitoring | N/A | — | Performance budget CI not in scope for this recon pass. |

---

## Recommended Fix Order

Only confirmed present issues, ranked by (a) admin daily-use friction and (b) implementation risk within DDD layering.

| Priority | Finding | Effort | Risk |
|----------|---------|--------|------|
| **1** | **AdminPaymentsTable — unbounded `listAll()`** (`AdminPaymentsTable.php:83-88`, `PaymentRepository.php:22-25`). All matched payments fetched into memory per render; no server-side pagination. Growing table will eventually OOM or timeout. | Medium — add `paginateAll()` path to `AdminPaymentsTable`, add pagination controls to the Blade view, wire filter changes to reset page. | Low — pagination already exists in `AdminBillingService::paginateAll()` and `PaymentRepository::paginateAll()`. |
| **2** | **SystemActivity filter dropdowns — uncached aggregate queries** (`SystemActivityAdminService.php:38-83`, `AuditLogRepository.php:37-76`). Four `GROUP BY`/`DISTINCT` scans over `audit_logs` on every filter change. Add a short cache (30s–60s) for `countByAction()`, `countByEntityType()`, `listDistinctActions()`, and `actorOptions()`. | Low — wrap each repository method in `cache()->remember()` with a warm key like `audit_logs:counts:action` etc. | Low — dropdown data is descriptive, not transactional; slight staleness is acceptable. |
| **3** | **Dashboard — `monthlyRevenueDashboardStats()` uncached** (`AdminBillingService.php:46-80`). 2 payment SUM queries per Dashboard load. Add a `cache()->remember('admin:dashboard:monthly_revenue', 60)` wrapper in the service. | Trivial — one `cache()->remember()` call. | Low — invalidate on new payment creation (add to payment write actions). |
| **4** | **Dashboard — `recentActivity()` uncached** (`AdminDashboardService.php:46-53`). Live `audit_logs` query on every Dashboard load. Add a short cache (30s) keyed to `admin:dashboard:recent_activity`. | Trivial — one `cache()->remember()` call. | Low — data is descriptive activity feed; 30s staleness is acceptable. |
| **5** | **Plans N+1 in `getPlansPayloadProperty()`** (`Therapists.php:628-665`, `TherapistDetails.php:776-831`). 1+N queries per plan count per page render. Replace with a single `DiscountSubscriptionPlan::query()->whereIn('subscription_plan_id', $planIds)->where(…)->get()` to batch-fetch all active discounts, then index by `subscription_plan_id`. | Low — Repository layer change; the two identical `getPlansPayloadProperty()` methods could be extracted to a shared trait. | Low — read-only query change. |
| **6** | **Billing — `statsGlobal()` uncached** (`AdminBillingService.php:41`, `PaymentRepository.php:38-64`). 4 queries per Billing page visit. Add a `cache()->remember('admin:billing:stats_global', 60)` wrapper and bust on payment write. | Trivial. | Low. |
| **7** | **TherapistDetails — `wire:poll.3s.keep-alive` unconditional** (`therapist-details.blade.php:388`). Export status queried every 3s regardless of export state. Condition the poll block on `$this->exportStatus` being `pending` or `generating` with an Alpine `x-if` or a Blade `@if`. | Trivial — one Blade condition. | Low — no behaviour change when export is active. |
| **8** | **StoragePage — `listTherapistsWithUsage()` uncached** (`StoragePage.php:134-137`, `StorageRepository.php:125-158`). Per-render JOIN query over all therapists. Add a short cache (30s) keyed by search term, or use the existing system stats cache as a warm-first check. | Low — one `cache()->remember()` in `StorageService::listTherapistsWithUsage()`. | Low — data is usage stats; 30s staleness acceptable. |
| **9** | **Contact CSV export — in-memory full buffering** (`ExportContactSubmissionsAction.php:22-84`). Whole filtered dataset loaded then streamed. Refactor to use chunked cursor iteration writing directly to the stream callback. | Low–Medium — restructure `generate()` to accept a writable stream and use `chunkById()`. | Low — result is identical bytes from client perspective. |
| **10** | **BaseNotificationsPage — 4 separate count queries per render** (shared with Physio recon finding). `BaseNotificationsPage.php:62-133` computes `tabCounts`, `totalFilteredCount`, `unreadCount`, and `globalUnreadCount` as four independent DB queries on every render. A single combined count query (or a short-TTL per-user cache) would eliminate the 3 redundant reads. | Low–Medium — shared component fix propagates to Admin, Physio, and Patient panels simultaneously (zero duplication). | Low — purely a read-path optimization. |

---

## Shared Component Overlap Notes

Items where a fix to a **shared** component automatically covers Admin panel without any Admin-specific code change:

- **Notification badge polling** — `wire:poll.visible.15s` fix already applied; covers Admin automatically via the shared `NotificationBadge` component.
- **BaseNotificationsPage multi-query** — fix #10 above should be applied once to `Filament/Shared/Pages/BaseNotificationsPage.php`; benefits Admin, Physio, and Patient Notifications pages simultaneously.
- **Chart.js `data-navigate-once`** — already present in the shared `chart-js-script.blade.php` component; Admin Analytics inherits this correctly. No Admin-specific fix needed.
