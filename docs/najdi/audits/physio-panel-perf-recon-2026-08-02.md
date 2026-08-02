# Physio Panel Performance Recon — 2026-08-02

Phase 1 read-only recon. No code changes, no branch, no commits.

## Scope

Physio (therapist) Filament panel surface only:

- `app/Providers/Filament/PhysioPanelProvider.php`
- `app/Filament/Physio/**` (Pages, Patients/Pages, Patients/Livewire, Livewire, Templates, Concerns)
- `resources/views/filament/physio/**` (1100-line analysis, 1137-line appointments, 1033-line income-statement, etc.)
- Shared components the physio panel mounts (notification badge, notifications page, LaralCN shell) — compared against patient panel findings
- Domain services/repos exclusively or heavily serving physio: Analytics, Finance/Transactions, Appointments, Patients, Subscriptions, AiAssistant, Exports

Out of scope: Admin and Patient panel internals.

## Summary

The physio panel is significantly heavier than the patient panel. Key real issues are:
**repeated subscription DB queries on every analytics filter change** (11 calls per `loadAnalytics()`),
**all 9 export routes render DomPDF synchronously on the HTTP request**,
**AI assistant `send()` blocks a PHP worker for up to 60 s per chat message with no circuit breaker**,
**`template-details.css` (1531 ln) and `patientCaseDetail.css` (2196 ln) loaded globally on every physio page**,
**a stale `livewire:navigated` listener persists on `document` after the first visit to Appointments**,
and **Chart.js script tag lacks `data-navigate-once`** (re-injects on SPA navigation).

---

## Findings Table

| # | Area | Status | File(s) | One-line note |
|---|------|--------|---------|---------------|
| 1 | Frontend Rendering | N/A | — | React.memo / component memo boundaries do not apply; Livewire is server-rendered. |
| 2 | Frontend Rendering | Present | `Analysis.php:200-232`, `FeatureAccessService.php:41-74` | `loadAnalytics()` calls `featureAccessService->hasAnalyticsMetric()` 11 times; each call fires a fresh `findLatestPlanSubscriptionForTherapist()` DB query — no per-request memoization in `resolveCatalogPlan()`. |
| 3 | Frontend Rendering | N/A | — | React useCallback / referential prop stability not applicable to Livewire/Blade. |
| 4 | Frontend Rendering | N/A | — | No client global store (Redux/Zustand); Livewire component state only. |
| 5 | Frontend Rendering | Present | `PatientMedicalHistory.php:1504`, `CaseSessionPanel.php:827`, `patients/folders/medical-history.blade.php:1116` | Medical history page renders all rehab/surgical/medical-history rows with no virtualization or pagination; CaseSessionPanel loads all session exercises on mount. |
| 6 | Frontend Rendering | Already Handled | `appointments.blade.php:233`, `analysis.blade.php`, `income-statement.blade.php` | Appointments toolbar search: `wire:model.live.debounce.300ms`. Analysis/Income date inputs: Apply button (Pattern C). |
| 7 | Frontend Rendering | Already Handled | `analysis.blade.php:610-622` | Chart rebuild uses `requestIdleCallback` / `requestAnimationFrame` — heavy DOM work yielded off the interaction path. |
| 8 | Frontend Rendering | Already Handled | Livewire 3 | Multiple `$this->property` updates in one action batched into a single request/response. |
| 9 | Frontend Rendering | Absent | Physio views | No `IntersectionObserver` for lazy-scroll triggering beyond the analytics chart observer. |
| 10 | Frontend Rendering | N/A | — | No Web Workers in physio panel; LLM calls are server-side. |
| 11 | Frontend Rendering | Absent | Physio views | No runaway client JS loops; large DOM from unbounded medical-history rows (see #5). |
| 12 | Frontend Rendering | Already Handled | Patient/case/session loops | All `@foreach` loops use `wire:key` on entity `->id`. |
| 13 | Frontend Rendering | Present | `PatientCaseDetail.php:924`, `patients/cases/detail.blade.php:739` | The embedded `CaseSessionPanel` Livewire component is always mounted in the DOM even when no session is selected (`$selectedSessionId === null`), loading all session exercises up-front. |
| 14 | Perceived UX | Absent | Analytics, Income Statement pages | No skeleton placeholders; chart canvases remain empty (or show an empty-state) while the Livewire mount completes. |
| 15 | Perceived UX | Absent | `Appointments.php` | Appointment status-change actions (complete, cancel, no-show) wait for full server round-trip before updating the calendar — no optimistic event colour switch. |
| 16 | Perceived UX | Already Handled | `PhysioPanelProvider.php:130` | `->spa()` enables client-side SPA navigation across all physio pages. |
| 17 | Perceived UX | N/A | — | Not a streaming SSR React app; Livewire issues partial HTML updates over HTTP. |
| 18 | Perceived UX | Already Handled | `appointments.blade.php` (wire:loading on form buttons), `patients/cases/detail.blade.php` | Forms use `wire:loading.attr="disabled"` / `wire:loading.class` on submit buttons. |
| 19 | Perceived UX | Absent | `Analysis.php:94-98`, `IncomeStatement.php:158-165` | All analytics metric data and income charts fetched on page mount; nothing is deferred until scroll-into-view. |
| 20 | Perceived UX | Present | `styles.blade.php:1-19` | `template-details.css` (1 531 ln) and `patientCaseDetail.css` (2 196 ln) are loaded as render-blocking `<link>` on **every** physio page (dashboard, analytics, appointments, etc.) via the shared `styles.blade.php`. |
| 21 | Perceived UX | Already Handled | Filament SPA | SPA progress bar + Livewire transition covers navigation loading state. |
| 22 | Perceived UX | Absent | Physio panel head | No `<link rel="preconnect">` for LLM provider hosts (OpenRouter / Gemini / Cloudflare AI) or R2. |
| 23 | Perceived UX | Absent | `analysis.blade.php`, `income-statement.blade.php` | Chart.js canvas elements have no explicit `width`/`height` or `aspect-ratio` reservation; layout shifts when charts first paint. |
| 24 | Perceived UX | Already Handled | `laralcn/shell-open.blade.php:169` | LaralCN sidebar/header shell renders before page body content. |
| 25 | Images/Media | N/A | — | No raster patient images served; avatars from `TheraLinkUiAvatarsProvider` (external URL). |
| 26 | Images/Media | N/A | — | No physio-served responsive `srcset` images. |
| 27 | Images/Media | N/A | — | No below-fold `<img>` tags in physio portal pages. |
| 28 | Images/Media | N/A | — | Patient documents/exercise attachments load via signed R2 URLs on click, not inline on page load. |
| 29 | Images/Media | N/A | — | No layout-shifting inline images in physio views. |
| 30 | Images/Media | Already Handled | `styles.blade.php:14` | Fonts via Bunny CDN in global Vite build; no large custom font bundles in head. |
| 31 | Images/Media | Already Handled | Global CSP | `font-display` handled at CDN/framework level. |
| 32 | Images/Media | N/A | — | No video elements in physio portal. |
| 33 | Images/Media | Already Handled | `public/css/filament/Physio/*` | Critical CSS self-hosted; no cross-origin dependency for above-fold styles. |
| 34 | Images/Media | Present (minor) | Various physio blades | Inline SVG paths in `<x-physio.icon>` custom component — file renders SVG markup per-use rather than a sprite. Acceptable at current count; no extra HTTP requests but adds DOM markup. |
| 35 | Images/Media | N/A | — | Physio CSS served from app origin. R2 only for patient/exercise attachments on demand. |
| 36 | JS Bundles | N/A | — | No React route bundles; Filament/Livewire/Alpine ship via framework. |
| 37 | JS Bundles | N/A | — | Physio pages do not import dead npm packages beyond shared Vite entries. |
| 38 | JS Bundles | N/A | — | Tree-shaking is a global Vite build concern, not physio-specific. |
| 39 | JS Bundles | N/A | — | Bundle analysis not run in this recon pass; shared `public/build/` ~492 KB + FullCalendar ~252 KB. |
| 40 | JS Bundles | Already Handled | Filament, `panel-scripts.blade.php` | Framework scripts use `defer`/`async`; physio adds shared scripts via `data-navigate-once`. |
| 41 | JS Bundles | Already Handled | Production | Vite production build minifies JS/CSS; physio static CSS is pre-built in `public/css/`. |
| 42 | JS Bundles | Present | `analysis.blade.php:530`, `income-statement.blade.php:831`, `subscription-overview.blade.php:66` | `<x-chart-js-script>` tag lacks `data-navigate-once`; on SPA navigation between physio pages that all embed Chart.js it re-injects the script tag on each visit. Chart.js is idempotent (re-assigns `window.Chart`) so correctness is preserved, but it triggers redundant script evaluation per SPA nav. FullCalendar is vite-lazy (only on appointments blade) — not affected. |
| 43 | JS Bundles | N/A | — | No heavy client libraries on physio pages to replace with lighter alternatives at this scope. |
| 44 | JS Bundles | Already Handled | Vite | Content-hashed filenames in `public/build/` for long-term caching. |
| 45 | JS Bundles | N/A | — | Vendor/app chunk split is a global Vite concern; physio loads same shared entries. |
| 46 | JS Bundles | Present | `styles.blade.php:1-19` | 15 render-blocking `<link>` tags loaded on every physio page (see also #20); includes page-specific CSS for dashboard, templates, and patient case detail even on unrelated pages. |
| 47 | Network/API | Already Handled | Infrastructure | gzip/brotli at reverse-proxy; not physio-specific. |
| 48 | Network/API | Present | `Analysis.php:164-183` | `buildExportData()` (called from analytics export routes) re-calls 10 analytics service methods independently, duplicating the same `AnalyticsFilterData` computations already loaded in the live `loadAnalytics()` — though served from the 120s analytics cache, this is a separate unrelated code path that runs 10 `Cache::remember` lookups instead of reading from the Livewire component's already-computed state. |
| 49 | Network/API | Present | `AnalyticsRepository.php:36-39` | Each of the 10 analytics metrics calls `metricCacheKey()` which issues a `Cache::get(cacheVersionKey)` independently — 10 separate version-key reads to build 10 cache keys. Could be batched to one read. |
| 50 | Network/API | Present | `FeatureAccessService.php:46-74`, `Analysis.php:200-232` | `resolveCatalogPlan()` fires `findLatestPlanSubscriptionForTherapist()` fresh on every call — 11 identical DB queries per `loadAnalytics()` invocation (same as prompt #2). |
| 51 | Network/API | Absent | Physio pages | No duplicate concurrent identical Livewire fetches beyond the single component lifecycle. |
| 52 | Network/API | Already Handled | `PatientsList.php:51`, `IncomeStatement.php:44`, `SubscriptionHistoryTable.php:19` | PatientsList and IncomeStatement use cursor pagination; SubscriptionHistoryTable uses offset pagination at 10/page. |
| 53 | Network/API | Present | `GeminiInteractionsClient.php:258`, `OpenAiCompatibleChatClient.php:408` | AI clients have configurable timeouts (Gemini: 30s default, OpenRouter: 60s default). **No retry-with-exponential-backoff.** `ConnectionException` maps to `GeminiInteractionException` and surfaces as the static `UNAVAILABLE_REPLY` string — no retry. |
| 54 | Network/API | Already Handled | `PreventSensitiveResponseCaching.php` | Physio authenticated pages get `Cache-Control: no-store`; static assets exempt. |
| 55 | Network/API | N/A | — | No client stale-while-revalidate data library; Livewire refetches on navigation. |
| 56 | Network/API | Absent | Physio panel | No per-item micro-request pattern; batch reads via Eloquent `with()`. |
| 57 | Network/API | Already Handled | Laravel | HTTP keep-alive handled by web server / Laravel HTTP client defaults. |
| 58 | Network/API | N/A | — | No edge cache for personalized physio HTML (correct — sensitive clinical data). |
| 59 | Network/API | Already Handled | `AnalyticsRepository`, `TransactionRepository`, `AppointmentRepository` | Server-side `Cache::remember` for hot analytics, finance, and appointment stat reads. |
| 60 | Caching | Present | `AnalyticsRepository.php:36-39` | `metricCacheKey()` reads the version key fresh on every invocation (`Cache::get(cacheVersionKey, 0)` called 10× per page load); no per-request memoization of the version integer. |
| 61 | Caching | Already Handled | `PreventSensitiveResponseCaching.php` | Sensitive physio paths forced `no-store`; static CSS/JS cacheable separately. |
| 62 | Caching | Already Handled | `AnalyticsRepository`, `TransactionRepository`, `AppointmentRepository` | Versioned `Cache::remember` for analytics metrics (120s TTL), finance stat cards (60s TTL), appointment counts (30s TTL). |
| 63 | Caching | Already Handled | `AnalyticsRepository.php:21`, `TransactionRepository.php:19`, `AppointmentRepository.php:17` | TTLs are intentional and documented (120s analytics; 60s finance; 30s appointment counts). |
| 64 | Caching | Already Handled | `AnalyticsRepository::bustAnalyticsCache()`, `TransactionRepository::bustStatCardCache()` | Cache invalidated via version-increment on writes (appointments, sessions, transactions). |
| 65 | Caching | Already Handled | Config | Redis used for analytics, finance, appointment stat card caches; AI rate-limiter uses `RateLimiter` facade. |
| 66 | Caching | N/A | — | Personalized Filament pages not suitable for fragment/page cache. |
| 67 | Caching | N/A | — | No cache warming paths for physio portal. |
| 68 | Caching | Absent | Physio panel | No service worker / PWA asset cache. |
| 69 | Database | Already Handled | `database/migrations/*appointments*` | Indexes on `appointment_schedules(therapist_id, date)`, `patients(therapist_id)`, `transactions(therapist_id)`. |
| 70 | Database | Present | `PatientsList.php:541-551` | `getPortalStatusBadgesProperty()` calls `TherapistPortalStatusResolver::resolveForPatientUser($patient->user)` in a loop over the 20 patients on the current page — potential per-row evaluation cost depending on resolver internals. Patient `user` is eager-loaded by the patient list query, so no N+1 on the user join itself. |
| 70 | Database | Already Handled | `AppointmentRepository.php:53-75`, `PhysioPatientListService` | FullCalendar event feed eager-loads `patient.user:id,first_name,last_name` and `injury:id,title`. Patient list uses eager loads. No N+1 on appointment or patient listing. |
| 71 | Database | Absent | Physio queries | No inappropriate `SELECT *` patterns beyond normal Eloquent hydration; repos select specific columns where needed. |
| 72 | Database | Already Handled | Migrations | FK columns on `appointment_schedules`, `transactions`, `injuries` have supporting indexes. |
| 73 | Database | Already Handled | `PatientsList.php`, `IncomeStatement.php` | Both use cursor pagination (keyset-based). Subscription history uses standard offset but at 10/page — acceptable. |
| 74 | Database | N/A | — | No slow-query log analysis run in this recon pass. |
| 75 | Database | Already Handled | Analytics, Finance, Appointments | Repeated reads cached with `Cache::remember` at appropriate TTLs. |
| 76 | Database | N/A | Physio writes | Single-row updates per action; no bulk insert loops on request path. |
| 77 | Database | N/A | — | Covering indexes not warranted without slow-query evidence at current scale. |
| 78 | Database | Present | `IncomeStatement.php:158-165` | On mount: calls `loadStatement()` (which calls `transactionService->getStatementForPeriod()` — a heavy aggregation) and `loadCategoryTable()` in sequence on the same request. Neither is cached at the repository level by default (TransactionRepository stat cards are cached, but `getStatementForPeriod` with series + breakdown uses `sumByType` — needs verification whether that path is also cached). |
| 79 | Database | Already Handled | Laravel | PDO connection pooling via Laravel's database layer. |
| 80 | Database | Present | `PatientMedicalHistory.php` | All medical history entries, surgical history, rehabilitation records loaded into memory on page mount — no per-section lazy loading or pagination for long clinical histories. |
| 81 | Database | N/A | — | Multi-table joins are modest; denormalization not indicated. |
| 82 | Database | N/A | — | No read-replica routing in application. |
| 83 | Database | N/A | — | Table partitioning not applicable at current scale. |
| 84 | Database | N/A | — | No app-level query timeout configuration found for physio paths. |
| 85 | Backend Jobs | Present | `PhysioExportController.php:35-256` | **All 9 physio export routes render synchronously on the HTTP request:** analytics PDF + Excel (2), inactive patients Excel (1), patient record PDF (1), case report PDF (1), income statement PDF (1), appointments day/week/month PDFs (3). DomPDF runs in-process; no queuing. |
| 86 | Backend Jobs | Already Handled | `ExportResponse.php` | `ExportResponse::streamPdf()` and `ExportResponse::stream()` stream binary content to the client (no full in-memory buffer). |
| 87 | Backend I/O | Present | `AiAssistantWidget.php:140-283`, `OpenAiCompatibleChatClient.php:461-466`, `GeminiInteractionsClient.php:258-284` | `AiAssistantWidget::send()` is a synchronous Livewire action that holds the PHP-FPM worker for the full LLM round-trip (Gemini default 30s; OpenRouter default 60s). Under concurrent AI chat load, workers pile up. |
| 88 | Backend | N/A | — | Not serverless; standard Laravel PHP-FPM deployment. |
| 89 | Backend | N/A | — | No profiling run in this recon pass. |
| 90 | Backend | Already Handled | Laravel DI | Services/repositories resolved once per request via container. |
| 91 | Backend | Present | `AiAssistantWidget.php:226-283`, LLM clients | No circuit breaker for AI LLM providers. A degraded provider (e.g. OpenRouter returning 5xx) causes every `send()` call to run for the full timeout duration (up to 60s) before failing with `UNAVAILABLE_REPLY`. |
| 92 | Backend | Already Handled | `AiAssistantRateLimiter.php` | Per-therapist AI message rate limiting via `RateLimiter` facade. |
| 93 | Backend | Already Handled | Laravel/Blade | Compiled views and config cached in production. |
| 94 | Backend | Present | `PhysioPanelProvider.php:176-197`, `AiAssistantWidget.php:73-101` | AI assistant Livewire widget always mounted when addon is active — `mount()` calls `refreshAccess()` which calls `IAddonAccessService::hasActiveAddon()` on every physio page load. Additionally the `CONTENT_START` render hook emits `ai-assistant-page-marker` with `json_encode($context)` on every physio page request regardless of whether the widget is visible. |
| 95 | Measurement | Absent | — | No real-user monitoring (Core Web Vitals) instrumented on physio panel. |
| 96 | Measurement | N/A | — | Lighthouse not run in this recon pass. |
| 97 | Measurement | N/A | — | LCP not measured; physio above-fold is card/text layout, not large images. |
| 98 | Measurement | N/A | — | CLS not measured. Chart canvas placeholders (no reserved size, see #23) are a CLS risk. |
| 99 | Measurement | N/A | — | INP not measured; interactions are standard Livewire actions. |
| 100 | Measurement | Absent | CI | No performance budget checks in CI for physio panel bundle or metrics. |

---

### Special-attention checks (from scope brief)

| Topic | Status | File(s) | One-line note |
|-------|--------|---------|---------------|
| Analytics Chart.js SPA pattern | Already Handled | `analysis.blade.php:531-1099` | Compliant: `@script/@endscript`, `wire:ignore` on JSON payload, `$wire.on('analytics-charts-updated')`, no `DOMContentLoaded`/`livewire:navigated` listeners, `requestIdleCallback` per chart. |
| Analytics Chart.js memory leak (destroy on re-render) | Already Handled | `analysis.blade.php:625-641` | `destroyCharts()` called before every rebuild; `destroyOneChart()` used individually; `window.__theralinkAnalyticsChartInstances` global checked so no instance leaks across navigations. |
| Income Statement Chart.js pattern | Already Handled | `income-statement.blade.php:833-1031` | Compliant: `@script/@endscript`, `wire:ignore` on JSON payload, `destroyCharts()` before rebuild. |
| Subscription overview Chart.js pattern | Already Handled | `subscription-overview.blade.php:67-185` | Compliant: `@script/@endscript`, `destroyChart()` before rebuild. |
| FullCalendar Pattern D compliance | Partial | `appointments.blade.php:476, 478-831` | `wire:ignore` on `#appt-fullcalendar` ✅; `@script/@endscript` ✅; `refetchEvents()` via `$wire.on('appointments-updated')` ✅. **Flag**: `document.addEventListener('livewire:navigated', onAppointmentsNavigated)` at lines 808-811 is inside the `@script` IIFE. The handler is cleaned up when returning to Appointments (old handler removed before new registered), but it is **never removed when navigating away** — the handler fires on every SPA navigation across the physio panel, returning early via the `#appt-fullcalendar` guard. No double-init on return (IIFE fires first), but there is an accumulating stale-then-replaced listener on `document`. |
| FullCalendar re-init on every Livewire update | Already Handled | `appointments.blade.php:476` | `wire:ignore` on the FullCalendar mount element prevents Livewire morphdom from touching it; Livewire state changes dispatch `appointments-updated` which calls `refetchEvents()` only — no re-init. |
| N+1 on appointment listing | Absent | `AppointmentRepository.php:62-75` | `getForRange()` eager-loads `patient.user:id,first_name,last_name` and `injury:id,title`. No N+1. |
| N+1 on patient roster (PatientsList) | Absent | `PhysioPatientListService` / list repo | Patient list uses cursor pagination with `with()` eager loads via the service layer. |
| Feature-gating before analytics compute | Already Handled | `Analysis.php:200-232` | Gate checks (`hasAnalyticsMetric()`) happen **before** calling `analyticsService->get*()` — no analytics data is computed for gated widgets. |
| Feature-gating repeated subscription query | Present | `FeatureAccessService.php:46-74` | **11 fresh `findLatestPlanSubscriptionForTherapist()` DB queries per `loadAnalytics()`** (see prompt #2 / #50). `resolveCatalogPlan()` has no per-request memoization. |
| AI Assistant — synchronous on request path | Present | `AiAssistantWidget.php:140` | `send()` blocks PHP-FPM worker for full LLM round-trip. No async/queued path. |
| AI Assistant — timeouts | Already Handled (partial) | `GeminiInteractionsClient.php:258`, `OpenAiCompatibleChatClient.php:408` | Gemini: 30s timeout; OpenRouter: 60s timeout (configurable). Timeouts exist but are long — combined with no circuit breaker, a slow provider ties up workers. |
| AI Assistant — circuit breaker | Absent | `AiAssistantWidget.php:226-283` | No circuit breaker around LLM calls. Catch blocks return `UNAVAILABLE_REPLY` but do not short-circuit subsequent requests while the provider is degraded. |
| AI Assistant — addon check on every page | Present | `PhysioPanelProvider.php:176-197`, `AiAssistantWidget.php:83-101` | Widget `mount()` calls `IAddonAccessService::hasActiveAddon()` on every physio page load when AI is enabled. Depends on addon service implementation cost. |
| Redis cache — encrypted fields | Absent (correct) | `AnalyticsRepository`, `TransactionRepository` | Cached values are computed aggregates (counts, sums), not raw encrypted column values. Correct. |
| DomPDF sync — physio exports | Present | `PhysioExportController.php:35-256` | All 9 physio export routes (analytics PDF/Excel, inactive-patients Excel, patient-record PDF, case-report PDF, income-statement PDF, appts day/week/month PDF) render synchronously on the HTTP request. No queuing. |
| Therapist bulk export trigger | Already Handled | `Exports/Jobs/GenerateTherapistExportJob.php`, `RequestTherapistExportAction.php` | The bulk ZIP export uses a proper `ShouldQueue` job. The physio-facing trigger (`RequestTherapistExportAction`) only creates the `TherapistExportRequest` record and dispatches the job — no unbounded queries on the request path. |
| Sidebar badge polling (physio) | Already Handled | `notification-badge-laralcn.blade.php:2` | Physio panel uses `wire:poll.visible.15s="refresh"` — already includes the `.visible` modifier. **This differs from the patient panel recon finding** which cited `wire:poll.15s` (no `.visible`). Both panels share the same `notification-badge-laralcn.blade.php` file; the `.visible` fix is already in place. Patient panel recon recommendation #5 may already be resolved. |
| Calendar auto-refresh / additional physio polling | Absent | Physio views | No additional `wire:poll` beyond the shared badge. FullCalendar re-fetches via `$wire.on('appointments-updated')` event, not a timer. |
| Filament physio asset/bundle size | Present | `styles.blade.php:1-19` | Panel loads 15 render-blocking `<link>` tags globally. Heavy page-specific CSS — `template-details.css` (1 531 ln), `patientCaseDetail.css` (2 196 ln) — loaded on **every** physio page including analytics and appointments. FullCalendar CSS (297 ln, loaded via `@vite` in appointments blade only) is correctly scoped. AI assistant CSS (643 ln) is conditional on config — OK. |
| `<x-chart-js-script>` SPA re-injection | Present | `analysis.blade.php:530`, `income-statement.blade.php:831`, `subscription-overview.blade.php:66` | Tag lacks `data-navigate-once`; re-injects on SPA navigation between chart-bearing pages. Low risk (Chart.js is idempotent) but adds redundant script evaluation. |

---

## Recommended Fix Order

Ranked by (a) physio-facing perceived slowness / daily-use friction, then (b) implementation risk under DDD layering.

---

### 1. Memoize `resolveCatalogPlan()` per request — 11 DB queries on every analytics reload (High impact / Low risk)

**Finding:** `FeatureAccessService::resolveCatalogPlan()` calls `findLatestPlanSubscriptionForTherapist()` fresh on every call. `Analysis::loadAnalytics()` calls `hasAnalyticsMetric()` 11 times, firing 11 sequential subscription DB queries per analytics page load and per filter-period change.

**Suggested approach:** Add a `private ?Subscription $cachedPlanSubscription = null` (or `array` keyed by therapist ID) to `FeatureAccessService` so the subscription is fetched once per service lifetime (one request). Alternatively, expose a single `getAllAnalyticsMetricFlags(int $therapistUserId, array $keys): array` batch method and call it once at the top of `loadAnalytics()`.

**Risk:** Low — change is inside the service; no layer boundary crossed. DDD-clean: stays in the Subscriptions domain service.

---

### 2. Queue all physio DomPDF exports (High impact / Medium risk)

**Finding:** All 9 export routes in `PhysioExportController` render DomPDF synchronously. Analytics, patient-record, and case-report PDFs involve the most data and are slowest.

**Suggested approach:** Mirror the therapist bulk ZIP pattern (queued job + signed-URL polling). For individual PDFs (patient record, case report, income statement): introduce a `RequestPhysioExportAction` that creates a short-lived export request record, dispatches a queued job, and returns a signed URL when ready. For appointment print PDFs (day/week/month), these are likely fast enough for sync but should at minimum be measured.

**Risk:** Medium — new job/status UX; authorization must transfer to the job; encrypted-field handling must stay inside the job. Analytics PDFs can reuse the Analytics cache (already warm), reducing job run time.

---

### 3. Add circuit breaker for AI LLM providers (High impact / Medium risk)

**Finding:** `AiAssistantWidget::send()` holds a PHP-FPM worker for up to 60 s per message. A degraded OpenRouter/Gemini causes PHP workers to pile up across concurrent chat requests. No automatic fast-fail while provider is down.

**Suggested approach:** Wrap LLM client calls with a simple Redis-backed circuit breaker (e.g. `spatie/laravel-backup` style, or hand-rolled with `Cache::remember` on failure-count key). Trip after N consecutive failures within a window; fast-fail with `UNAVAILABLE_REPLY` while open; half-open probe after cool-off. Also consider reducing the OpenRouter timeout from 60 s to 30 s to match Gemini — most LLM streaming responses arrive within 15–20 s.

**Risk:** Medium — requires new infrastructure class in `AiAssistant` domain; must not break normal operation; circuit state must survive across workers (Redis key).

---

### 4. Remove stale `livewire:navigated` listener from Appointments blade (Medium impact / Low risk)

**Finding:** `appointments.blade.php:808-811` registers a `document` event listener for `livewire:navigated` inside a `@script` block. After first visit to Appointments, the handler fires on every SPA navigation across the physio panel for the session lifetime, returning early via the `#appt-fullcalendar` guard. Unnecessary event-loop overhead on every SPA navigation while the handler is registered.

**Suggested approach:** Remove the `livewire:navigated` listener entirely. The `@script` directive already re-runs the IIFE on each SPA navigation when the Appointments component mounts — so `initCalendar()` is called at the right time by the IIFE itself. The extra listener is redundant and should be removed. `$wire.on('appointments-updated', refetchEvents)` already handles filter/mutation-triggered refetches correctly.

**Risk:** Low — removing a redundant listener; SPA re-init still works via `@script`.

---

### 5. Scope per-page CSS — stop loading template/patient-case styles globally (Medium impact / Low risk)

**Finding:** `styles.blade.php` loads `template-details.css` (1 531 ln) and `patientCaseDetail.css` (2 196 ln) on every physio page including analytics, appointments, and income statement.

**Suggested approach:** Move page-specific CSS into per-page `@push('styles')` blocks in their respective blade views (or use Filament's `getStyles()` method on the Page class). Only `physio-panel.css`, `laralcn-sidebar.css`, `form-modal.css`, and the shared UI files need to be globally loaded.

**Risk:** Low — pure CSS reorganization; no PHP or business logic changes.

---

### 6. Add `data-navigate-once` to `<x-chart-js-script>` (Medium impact / Low risk)

**Finding:** `chart-js-script.blade.php` emits a `<script src="...chart.umd.js">` tag without `data-navigate-once`. On SPA navigation between any two chart-bearing physio pages (analysis → income-statement → subscription), Chart.js is re-injected and re-evaluated on every visit.

**Suggested approach:** Add `data-navigate-once` to the `<script>` tag in `chart-js-script.blade.php` so Livewire/Filament's SPA deduplication prevents redundant re-execution.

**Risk:** Low — one attribute change on a shared component; Chart.js loading is idempotent so the change is safe.

---

### 7. Reserve chart canvas dimensions to prevent CLS (Low–Medium impact / Low risk)

**Finding:** Analytics and income-statement chart canvases have no explicit `width`/`height` or CSS `aspect-ratio` reservation. When Chart.js paints, layout shift occurs.

**Suggested approach:** Add a `min-height` or `aspect-ratio` to chart wrapper elements in `analysis.blade.php` and `income-statement.blade.php` CSS. A fixed `height: 280px` (matching chart options) on the `.chart-wrapper` class is sufficient to eliminate CLS.

**Risk:** Low — CSS-only change.

---

### 8. Reduce analytics cache version-key reads (Low impact / Low risk)

**Finding:** `AnalyticsRepository::metricCacheKey()` calls `Cache::get(cacheVersionKey, 0)` on every invocation. For a full analytics page load (10 metrics), that's 10 separate cache reads just to build keys, before the 10 `Cache::remember` calls.

**Suggested approach:** Read the version key once per service call batch, not per metric. Expose a `getAnalyticsMetrics(int $therapistId, Carbon $from, Carbon $to, array $keys): array` batch method in the repository that reads the version key once and dispatches all metric queries.

**Risk:** Low — internal repository refactor; no API surface change; verifiable by counting cache operations.

---

### 9. Paginate / lazy-load medical-history sections (Low–Medium impact / Medium risk)

**Finding:** `PatientMedicalHistory.php` loads all medical-history, surgical-history, and rehabilitation records on mount. For patients with long clinical histories this can load hundreds of rows into memory and render a 1 116-line blade.

**Suggested approach:** Add per-section pagination (`$page_medical`, `$page_surgical`, `$page_rehab`) or a lazy-load accordion that fetches section content only on first open. Lives cleanly in the Patients domain Service/Repository layer.

**Risk:** Medium — multi-section UI change; clinical correctness must be preserved.

---

### 10. Remove write-on-render from physio pages if any (Low impact / Low risk)

**Preliminary finding:** No write-on-mount equivalents found in physio pages (unlike the patient panel's `promoteNotApplicableReportsAccessForPortalViewer()` on Reports home). Physio dashboard computed properties are read-only. No action needed here — flagged as verified-clean.

---

## Shared Dependency Comparison (Patient panel vs Physio panel)

| Component | Patient panel finding | Physio panel finding |
|-----------|----------------------|----------------------|
| `notification-badge-laralcn.blade.php` | Cited as `wire:poll.15s` (Present) | **`wire:poll.visible.15s` — Already Handled.** Both panels share the same file; the `.visible` fix is already committed. Patient panel recon finding #5 may be moot. |
| `BaseNotificationsPage` / notifications inbox | Multi-query pattern (Present) | Same shared page; physio `Notifications.php` extends it. Same multi-query issue applies to physio panel notifications — **not re-audited per scope brief, but same fix applies**. |
| `PreventSensitiveResponseCaching` | Already Handled | Already Handled — same middleware. |
| `panel-page-search-scripts.blade.php` | Already Handled (client-side Alpine) | Already Handled — same shared partial. |
| LaralCN shell | Already Handled | Already Handled — same shell. |
| `ExportResponse::streamPdf()` | PDF view sync (patient panel uses for DomPDF inline view) | Physio uses `ExportResponse::streamPdf()` correctly (streams not buffers). Different from patient panel's inline view which buffered in memory. |

---

## Stop Gate

Recon complete. **No code was changed.** Await explicit approval before implementing any recommended fix.
