# Patient Panel Performance Recon — 2026-08-02

Phase 1 read-only recon. No code changes, no branch, no commits.

## Scope

Patient-facing surface only:

- `app/Filament/Patient/**`
- `app/Providers/Filament/PatientPanelProvider.php`
- Patient authenticated routes (report view/download, exports)
- `app/Domains/PatientPortal/**` (activation, report render/email)
- `app/Http/Controllers/Exports/PatientExportController.php`
- Shared components the patient panel mounts (sidebar badge, notifications page, LaralCN shell) — flagged, internals not audited beyond patient impact

Out of scope: Admin and Physio panel internals.

## Summary

The patient portal is a small Filament + Livewire surface (5 pages). No export-progress `wire:poll` exists here (that pattern is Admin-only). The main real issues are **synchronous DomPDF generation on report view/download**, **N+1 queries on the home page**, **unbounded session/case loads without pagination or virtualization**, **multi-query waterfalls on the notifications page**, and **15 s sidebar badge polling on every mounted page** (shared component).

---

## Findings Table

| # | Area | Status | File(s) | One-line note |
|---|------|--------|---------|---------------|
| 1 | Frontend Rendering | N/A | — | React.memo / component memo boundaries do not apply; Livewire is server-rendered. |
| 2 | Frontend Rendering | Already Handled | `app/Filament/Patient/Pages/*.php` | Heavy derived data uses `#[Computed]` (request-scoped cache); e.g. `Reports.php:54-267`, `CaseDetail.php:93-115`. |
| 3 | Frontend Rendering | N/A | — | React useCallback / referential prop stability not applicable to Livewire/Blade. |
| 4 | Frontend Rendering | N/A | — | No client global store (Redux/Zustand); Livewire component state only. |
| 5 | Frontend Rendering | Present | `CaseDetail.php:96-106`, `therapist-detail.blade.php:55-97`, `case-detail.blade.php:102-168` | Session tables and case lists render all rows with no virtualization or pagination. |
| 6 | Frontend Rendering | Present | `resources/views/filament/shared/pages/partials/notifications-toolbar.blade.php:68,77` | Patient notifications use `wire:model.live` on custom date fields — each change triggers a full Livewire round-trip + DB re-query. |
| 7 | Frontend Rendering | Already Handled | `resources/views/filament/shared/panel-page-search-scripts.blade.php:27-41` | Page search filters an in-memory Alpine list client-side; no server request per keystroke. |
| 8 | Frontend Rendering | Already Handled | Livewire 3 | Multiple `$this->property` updates in one action batch into a single request/response. |
| 9 | Frontend Rendering | Absent | Patient views | No scroll-position math for lazy-load; no IntersectionObserver usage found in patient templates. |
| 10 | Frontend Rendering | N/A | — | No Web Workers in patient panel; no heavy client-side compute. |
| 11 | Frontend Rendering | Absent | Patient views | No long-running client JS loops identified; DOM size grows with unbounded session lists (see #5). |
| 12 | Frontend Rendering | Already Handled | `reports.blade.php:109`, `case-detail.blade.php:123`, `therapist-detail.blade.php:63` | Loops use stable `wire:key` on `$relationship->id`, `$session->id`, `$injury->id`. |
| 13 | Frontend Rendering | Present | `case-detail.blade.php:182-344` | Exercises modal `@forelse ($sessions as $session)` mounts every session's exercise panels in DOM even when modal is closed. |
| 14 | Perceived UX | Absent | Patient pages | No skeleton placeholders; initial paint waits for Livewire mount (Filament page shell renders, data follows). |
| 15 | Perceived UX | Absent | `Reports.php:316-338` | Approve/decline waits for server before UI updates; no optimistic state. |
| 16 | Perceived UX | Already Handled | `PatientPanelProvider.php:102` | Filament `->spa()` enables client-side navigation between patient pages. |
| 17 | Perceived UX | N/A | — | Not a streaming SSR React app; Livewire issues partial HTML updates over HTTP. |
| 18 | Perceived UX | Already Handled | `reports.blade.php:44-45`, `profile.blade.php:263-265` | `wire:loading` / disabled states on approve, dismiss, save actions. |
| 19 | Perceived UX | Absent | Patient pages | No lazy-load of below-fold sections; all case/session data fetched on page load. |
| 20 | Perceived UX | Present | `PatientPanelProvider.php:106-138`, `styles.blade.php:1-13` | Every patient page loads Vite `app.css`, 6+ panel CSS files, and 4 shared script hooks regardless of page. |
| 21 | Perceived UX | Already Handled | Filament SPA | SPA transitions provide built-in navigation progress; no silent hangs observed in code. |
| 22 | Perceived UX | Absent | Patient shell | No `<link rel="preconnect">` for R2, Twilio, or font CDNs in patient render hooks. |
| 23 | Perceived UX | Absent | Patient views | No explicit aspect-ratio/size reservation for dynamic content regions. |
| 24 | Perceived UX | Already Handled | `laralcn/shell-open.blade.php` | LaralCN sidebar/header shell renders before page body content inside Filament layout. |
| 25 | Images/Media | N/A | Patient pages | No patient-served raster images; avatars come from `TheraLinkUiAvatarsProvider` (external URL). |
| 26 | Images/Media | N/A | — | No responsive `srcset` images in patient templates. |
| 27 | Images/Media | N/A | — | No below-fold `<img>` tags in patient portal pages. |
| 28 | Images/Media | N/A | — | Exercise attachments load via signed R2 URLs on click, not inline images on page load. |
| 29 | Images/Media | N/A | — | No layout-shifting inline images in patient views. |
| 30 | Images/Media | Already Handled | `styles.blade.php:11` | Vite/Tailwind; fonts via Bunny CDN in global CSP — no large custom font bundles in patient head. |
| 31 | Images/Media | Already Handled | Global CSP | `font-display` handled at CDN/framework level; not patient-specific. |
| 32 | Images/Media | N/A | — | No video elements in patient portal. |
| 33 | Images/Media | N/A | Patient panel | Critical assets self-hosted (`public/css/filament/Patient/*`); Vite build ~492 KB total (all panels share `app.css`). |
| 34 | Images/Media | Present | Patient blades | Inline SVG icons throughout (`reports.blade.php`, `case-detail.blade.php`) — acceptable size, no extra HTTP requests. |
| 35 | Images/Media | N/A | Static CSS | Patient CSS served from app origin; R2 used only for exercise attachments on demand. |
| 36 | JS Bundles | N/A | Patient panel | No React route bundles; Filament/Livewire/Alpine ship via framework, not app code-split routes. |
| 37 | JS Bundles | N/A | Patient panel | Patient pages do not import extra npm packages beyond shared Vite entries. |
| 38 | JS Bundles | N/A | — | Tree-shaking concern applies to Vite build globally, not patient-specific. |
| 39 | JS Bundles | N/A | — | No patient-specific bundle analysis run (read-only recon); shared `public/build` is ~492 KB. |
| 40 | JS Bundles | Already Handled | Filament | Framework scripts use defer/async patterns; patient adds shared scripts via `data-navigate-once`. |
| 41 | JS Bundles | Already Handled | Production | Vite production build minifies JS/CSS; patient static CSS is pre-built in `public/css/`. |
| 42 | JS Bundles | Already Handled | Patient pages | No charts/editors/maps initialized on patient load; ApexCharts not used in patient panel. |
| 43 | JS Bundles | N/A | — | No heavy client libraries on patient pages to replace. |
| 44 | JS Bundles | Already Handled | Vite | Hashed filenames in `public/build/` for long-term cache. |
| 45 | JS Bundles | N/A | — | Vendor/app chunk split is a global Vite concern; patient loads same entries as other panels. |
| 46 | JS Bundles | Present | `styles.blade.php:1-13`, per-page `@push('styles')` | Multiple render-blocking `<link>` tags in head plus per-page CSS pushed on top. |
| 47 | Network/API | Already Handled | Infrastructure | gzip/brotli typically at reverse-proxy; not patient-specific. |
| 48 | Network/API | Present | `RenderPatientSessionReportAction.php:27-29` | Session PDF render eager-loads **all** case sessions to compute session number — over-fetches unrelated rows. |
| 49 | Network/API | Present | `BaseNotificationsPage.php:45-133` | Notifications page runs list + 4 tab counts + filtered count + global unread — 6+ sequential DB queries per render. |
| 50 | Network/API | Present | `BaseNotificationsPage.php:106-117` | `countsByTab()` fires four separate `count()` queries (`NotificationRepository.php:240-244`) instead of one aggregated query. |
| 51 | Network/API | Absent | Patient pages | No duplicate concurrent identical fetches beyond Livewire's single component lifecycle. |
| 52 | Network/API | Present | `TherapistDetail.php:87-93`, `CaseDetail.php:100-104` | Injuries and sessions loaded unbounded — no limit/offset or cursor pagination. |
| 53 | Network/API | Absent | Patient Livewire | No outbound HTTP from patient pages with missing timeouts (Twilio is server-side on activation path only). |
| 54 | Network/API | Already Handled | `PreventSensitiveResponseCaching.php:31-36,55-57` | Patient dashboard responses get `Cache-Control: no-store`; static assets exempt. |
| 55 | Network/API | N/A | — | No client stale-while-revalidate data library; Livewire refetches on navigation. |
| 56 | Network/API | Absent | Patient panel | No per-item micro-request pattern; batch reads via Eloquent `with()`. |
| 57 | Network/API | Already Handled | Laravel | HTTP keep-alive handled by web server / Laravel HTTP client defaults. |
| 58 | Network/API | N/A | — | No edge cache for personalized patient HTML (correct — sensitive clinical data). |
| 59 | Network/API | Already Handled | Livewire `#[Computed]` | Request-scoped memoization on patient page computed properties; busted explicitly after mutations. |
| 60 | Caching | Absent | Patient reads | No Redis/server cache on patient portal reads — correct given encrypted clinical fields must not be cached. |
| 61 | Caching | Already Handled | `PreventSensitiveResponseCaching.php` | Sensitive patient paths forced `no-store`; static CSS/JS cacheable separately. |
| 62 | Caching | Already Handled | `Reports.php`, `CaseDetail.php`, `Profile.php` | Livewire `#[Computed]` memoizes per-request derived values. |
| 63 | Caching | N/A | Patient reads | No cache TTLs to tune — intentional absence for sensitive data. |
| 64 | Caching | N/A | — | No patient read cache layer to invalidate. |
| 65 | Caching | Present | `AccountActivationService.php:169` | Redis used only for activation rate-limit keys — not patient portal read acceleration. |
| 66 | Caching | N/A | — | Personalized Filament pages not suitable for fragment/page cache. |
| 67 | Caching | N/A | — | No cache warming paths for patient portal. |
| 68 | Caching | Absent | Patient panel | No service worker / PWA asset cache. |
| 69 | Database | Already Handled | `database/migrations/*notifications*` | Indexes on `to_user_id + status`, `to_user_id + read_at` support notification queries. |
| 70 | Database | Present | `Reports.php:311-314`, `reports.blade.php:181` | `caseCountForPatient()` runs `$patient->injuries()->count()` once per therapist card — classic N+1 on home. |
| 70 | Database | Already Handled | `Reports.php:63-69`, `CaseDetail.php:96-105`, `TherapistDetail.php:83-93` | Primary listings use `with()` eager loads for therapist, user, sessions, exercises. |
| 71 | Database | Absent | Patient queries | No inappropriate `SELECT *` patterns beyond normal Eloquent usage; no column-trim needed at current scale. |
| 72 | Database | Already Handled | Migrations | FK columns on `guardian_patients`, `notifications`, `injuries` have supporting indexes. |
| 73 | Database | N/A | Patient lists | No offset pagination implemented yet — cursor migration premature until pagination exists (see #52). |
| 74 | Database | N/A | — | No slow-query log analysis run in this recon pass. |
| 75 | Database | Absent | Patient reads | Repeated identical reads not Redis-cached — intentional for encrypted/sensitive data. |
| 76 | Database | N/A | Patient writes | Patient actions are single-row updates; no bulk insert loops on request path except `approveAccess` injury scan. |
| 77 | Database | N/A | — | Covering indexes not warranted without slow-query evidence at current scale. |
| 78 | Database | N/A | Patient dashboard | No aggregate dashboards requiring materialized views. |
| 79 | Database | Already Handled | Laravel | PDO connection pooling via Laravel's database layer. |
| 80 | Database | Present | `CaseDetail.php:96-106` | Full injury graph (all sessions × exercises × documents) loaded into memory on case detail mount. |
| 81 | Database | N/A | Patient reads | Multi-table joins are modest; denormalization not indicated. |
| 82 | Database | N/A | — | No read-replica routing in application. |
| 83 | Database | N/A | — | Table partitioning not applicable at current patient portal scale. |
| 84 | Database | N/A | — | No app-level query timeout configuration found for patient paths. |
| 85 | Backend Jobs | Present | `PatientPanelProvider.php:73-83`, `PatientReportViewService.php:48`, `PatientExportController.php:50,85` | Case/session PDF **view and download** render DomPDF synchronously on the HTTP request — not queued. |
| 85 | Backend Jobs | Already Handled | `QueuePatientCaseReportEmailAction.php:73`, `SendPatientCaseReportEmailJob.php:20` | Post-approval case report **email** delivery is queued (`ShouldQueue`). |
| 86 | Backend Jobs | Present | `PatientPanelProvider.php:79-82` | Inline PDF **view** routes call `$pdf->output()` and buffer full PDF before response — no stream. |
| 86 | Backend Jobs | Already Handled | `ExportResponse.php:23-31`, `PatientExportController.php:53-56` | PDF **download** uses `streamDownload` — streams to client. |
| 87 | Backend I/O | Present | `SendActivationMessageListener.php:24-28`, `NotificationDispatcher.php:43-48` | Phone-transfer activation (`Profile.php:233-245` → `TransferGuardianPortalAccessAction.php:116-120`) sends WhatsApp/Twilio synchronously on the Livewire request. |
| 88 | Backend | N/A | — | Not serverless; standard Laravel PHP-FPM deployment. |
| 89 | Backend | N/A | — | No profiling run in this recon pass. |
| 90 | Backend | Already Handled | Laravel DI | Services/repositories resolved once per request via container; signed URL disk clients reused. |
| 91 | Backend | Present | `NotificationDispatcher.php:49-60` | Twilio failures swallowed on activation path — no circuit breaker, but won't cascade (already non-blocking for caller). |
| 92 | Backend | Already Handled | `AccountActivationService.php:169` | Activation sends rate-limited via Redis `Cache::add`; separate from portal page reads. |
| 93 | Backend | Already Handled | Laravel/Blade | Compiled views and config cached in production (`php artisan view:cache`). |
| 94 | Backend | Already Handled | `NotificationDispatcher.php:59` | WhatsApp failure on activation does not block the transfer/activation HTTP response. |
| 95 | Measurement | Absent | — | No real-user monitoring (Core Web Vitals) instrumented on patient panel. |
| 96 | Measurement | N/A | — | Lighthouse not run in this recon pass. |
| 97 | Measurement | N/A | — | LCP not measured; patient hero content is text/card grids, not large images. |
| 98 | Measurement | N/A | — | CLS not measured; no obvious unreserved image slots. |
| 99 | Measurement | N/A | — | INP not measured; interactions are standard Livewire actions. |
| 100 | Measurement | Absent | CI | No performance budget checks in CI for patient panel bundle or metrics. |

### Additional patient-specific checks (from scope brief)

| Topic | Status | File(s) | One-line note |
|-------|--------|---------|---------------|
| Livewire re-render / wire:poll | Present | `resources/views/livewire/notification-badge-laralcn.blade.php:2` | Shared sidebar badge polls `wire:poll.15s="refresh"` on **every** patient page — 1 DB count query every 15 s per open tab. |
| Livewire re-render / wire:poll | Absent | Patient pages | No export-progress polling in patient panel (Admin `TherapistDetails` only). |
| N+1 on listings | Present | `Reports.php:311-314` | Per-card injury count query (see prompt #70). |
| Computed property caching | Already Handled | Patient `#[Computed]` pages | Request-scoped; explicit `unset()` after mutations in `Reports.php:355-367`, `Profile.php:432-435`. |
| Pagination / virtualization | Present | `TherapistDetail.php`, `CaseDetail.php`, `BaseNotificationsPage.php` | Cases/sessions unbounded; notifications paginated at 50 (`PER_PAGE = 50`). |
| Redis on patient reads | Already Handled | — | No encrypted-field caching; only activation rate-limit keys touch Redis. |
| R2 signed URL cost | Already Handled | `CaseDetail.php:117-127`, `ExerciseDocumentService.php:110-127` | Signed URLs generated on attachment click via Livewire round-trip, not on page load. |
| DomPDF sync on exports | Present | See prompt #85 | View + render paths are synchronous; email path is queued. |
| Blocking I/O on request path | Present | See prompts #85, #87 | DomPDF render + Twilio activation on select patient actions. |
| Filament patient asset size | Already Handled | `public/css/filament/Patient/*`, `public/build/` | Patient-specific CSS ~16 KB; shared Vite build ~492 KB loaded on all panels. |

---

## Recommended Fix Order

Ranked by (a) patient-facing perceived slowness, then (b) implementation risk under DDD layering.

### 1. Queue or pre-generate patient PDF view/download (High impact / Medium risk)

**Finding:** `PatientReportViewService` and `PatientExportController` call `RenderPatientCaseReportAction` / `RenderPatientSessionReportAction` synchronously; inline view routes buffer the full PDF (`PatientPanelProvider.php:79-82`).

**Why first:** Opening or downloading a case/session report is the slowest user-visible operation — DomPDF renders clinical data on demand.

**Suggested approach:** Introduce a `RequestPatientReportDownloadAction` + queued job (mirror therapist export pattern) or cache rendered PDFs in R2 keyed by injury/session + `report_generated_at` (never cache decrypted DB rows in Redis). Keep authorization in Action; return signed URL or poll status from a thin Filament/Livewire status component.

**Risk:** Medium — new job/status UX; must preserve audit logging and encrypted-field handling.

---

### 2. Fix home page N+1 injury counts (High impact / Low risk)

**Finding:** `Reports.php:311-314` + `reports.blade.php:181` — one `injuries()->count()` per displayed therapist.

**Suggested approach:** Add a `#[Computed] caseCountsByPatientId(): array` in `Reports.php` using a single `Injury::query()->whereIn(...)->groupBy('user_id','therapist_id')->selectRaw('count(*)')` query, or eager-load `injuries` count via `withCount('injuries')` on the `visiblePatients` query in Repository/Service layer.

**Risk:** Low — localized to Reports page; fits Repository query pattern.

---

### 3. Paginate or cap session/case lists (High impact / Medium risk)

**Finding:** `CaseDetail.php` loads all sessions + nested exercises/documents; `TherapistDetail.php` loads all injuries + sessions; blade renders full tables with no pagination (#5, #52, #80).

**Suggested approach:** Add pagination to case detail session table (Livewire `$page` + Repository limit/offset) and cap/lazy-load therapist case list. For exercises modal, load session exercises via a dedicated Livewire action when modal opens instead of pre-rendering all panels (#13).

**Risk:** Medium — UI changes + new repository methods; behavior must stay correct for long clinical histories.

---

### 4. Consolidate notifications page queries (Medium impact / Low risk)

**Finding:** `BaseNotificationsPage.php` triggers 6+ queries; `NotificationRepository::countsByTabForUsers()` runs four separate counts (#49, #50).

**Suggested approach:** Single aggregated query with conditional `SUM(CASE WHEN …)` for tab counts; optionally merge `countFiltered` when tab=all. Lives cleanly in `NotificationRepository`.

**Risk:** Low — shared page affects all panels but change is read-path only.

---

### 5. Gate sidebar notification badge polling (Medium impact / Low risk)

**Finding:** Shared `NotificationBadge` polls every 15 s on every patient page mount (`notification-badge-laralcn.blade.php:2`).

**Suggested approach:** Use `wire:poll.visible.15s` or poll only on notifications route; rely on existing `refresh-sidebar` event (#240-242 in `BaseNotificationsPage.php`) for immediate updates after read/delete.

**Risk:** Low — shared component; patient impact is primary beneficiary (always-mounted sidebar).

---

### 6. Move write-on-read off Reports mount (Medium impact / Low risk)

**Finding:** `Reports.php:40-41` calls `promoteNotApplicableReportsAccessForPortalViewer()` on every home load — can UPDATE rows and dispatch notifications.

**Suggested approach:** Run promotion via scheduled job or once per session (session flag / cache key on non-sensitive viewer id only), or on login listener.

**Risk:** Low — business logic already in `PatientPortalService`; move invocation point only.

---

### 7. Defer approve-access injury email fan-out (Medium impact / Low risk)

**Finding:** `PatientPortalService.php:52-59` loads all closed un emailed injuries synchronously during approve click before returning.

**Suggested approach:** Dispatch a single `QueuePendingCaseReportEmailsAction` job with `$patientId` instead of looping in the request.

**Risk:** Low — email path already queued per injury; batch dispatch reduces request latency.

---

### 8. Trim session PDF over-fetch (Low–Medium impact / Low risk)

**Finding:** `RenderPatientSessionReportAction.php:27-29` loads all case sessions to compute session number.

**Suggested approach:** Replace with `where session_date <= ?` count query or indexed position lookup in Repository.

**Risk:** Low — isolated to render action.

---

### 9. Queue guardian phone-transfer WhatsApp (Low–Medium impact / Medium risk)

**Finding:** `TransferGuardianPortalAccessAction` → `SendPatientActivationAction` → synchronous `SendActivationMessageListener` → Twilio (#87).

**Suggested approach:** Mark listener as `ShouldQueue` or dispatch `SendPatientActivationMessageJob`.

**Risk:** Medium — user expects "activation sent" confirmation; need failed-job handling/notification.

---

### 10. Debounce notifications date filter (Low impact / Low risk)

**Finding:** `wire:model.live` on custom date inputs re-queries on every partial date change (#6).

**Suggested approach:** Match Analytics pattern — Apply button or `wire:model.blur` for custom dates (Pattern C in filters rule).

**Risk:** Low — shared notifications toolbar; UX alignment with other panels.

---

## Shared Dependencies Flagged (not internally audited)

These components serve the patient panel but are shared across panels:

| Component | Patient impact |
|-----------|----------------|
| `App\Livewire\NotificationBadge` | 15 s DB poll on all pages |
| `App\Filament\Shared\Pages\BaseNotificationsPage` | Multi-query inbox |
| `resources/views/filament/shared/laralcn/sidebar-nav-groups.blade.php` | Mounts badge Livewire component |
| `resources/views/filament/shared/panel-page-search-scripts.blade.php` | Client-side only — OK |
| `PreventSensitiveResponseCaching` middleware | Correct no-store — OK |

---

## Stop Gate

Recon complete. **No code was changed.** Await explicit approval before implementing any recommended fix.
