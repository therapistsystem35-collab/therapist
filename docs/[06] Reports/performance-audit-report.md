# TheraLink Performance Audit Report

| Field | Value |
|-------|-------|
| **Date** | 2026-07-12 |
| **Scope** | Laravel 12 + Livewire 3 + Filament (Admin / Physio / Patient) + Docker (Postgres, Redis, queue worker) |
| **Method** | Static code analysis only (grep, file reads, config review) — no Lighthouse / RUM / production profiling |
| **Reference skill** | [docs/SKILLS/performance-audit.md](../SKILLS/performance-audit.md) |
| **Related** | [docs/sweid/skills/[01] ui report.md](../sweid/skills/[01]%20ui%20report.md) (UI audit) |

> **Limitation:** Main-thread task length, LCP/CLS/INP, and real bandwidth were not measured in a browser. Items marked **Manual QA** need a follow-up lab/RUM pass.

This report maps each of the **100 skill prompts** to TheraLink with **Status → Evidence → Fix**. It is a findings + action list, not the skill’s 100-commit loop.

---

## Executive summary

TheraLink is **Livewire/Filament**, not React. Many frontend-bundle prompts are N/A; the real wins are **backend**: unbounded Eloquent loads, sync PDF/WhatsApp, Chart.js/Tabler CDNs, incomplete analytics caching.

**Already good:** Redis cache/session/queue, search debounce, slow-query → LogBull, R2 clinical docs, FullCalendar via Vite, cursor pagination on patients/finance.

### Health by skill area

| Area | Prompts | Pass | Partial | Fail | N/A | Grade |
|------|---------|------|---------|------|-----|-------|
| Frontend rendering & re-render | 1–13 | 2 | 3 | 1 | 7 | **B−*** |
| Perceived performance & loading UX | 14–24 | 2 | 7 | 2 | 0 | **B−** |
| Images, fonts & media | 25–35 | 1 | 4 | 2 | 4 | **C+** |
| JS, bundles & build | 36–46 | 2 | 4 | 2 | 3 | **C** |
| Network & API | 47–59 | 0 | 5 | 1 | 7 | **B−** |
| Caching | 60–68 | 2 | 5 | 0 | 2 | **B−** |
| Database | 69–84 | 2 | 9 | 3 | 2 | **C+** |
| Backend & runtime | 85–94 | 1 | 4 | 3 | 2 | **C** |
| Measurement & budgets | 95–100 | 0 | 2 | 3 | 1 | **D** |

\*Inflated by React N/As; Livewire still has list/keys/skeletons work.

### Do this first (action order)

| Order | What to fix | Skill prompts | Effort |
|------|-------------|---------------|--------|
| 1 | Paginate exercise libraries (stop full `->get()`) | 5, 52, 80 | L |
| 2 | Queue DomPDF / Excel / WhatsApp / password-reset mail | 85–87 | M |
| 3 | Bundle Chart.js (or Apex); remove Tabler CDN | 22, 33, 40, 42, 43 | M |
| 4 | Cache Analytics chart/stat payloads; SQL-bound inactive patients | 2, 60, 62, 78, 80 | M |
| 5 | Skeletons + `wire:loading` on heavy pages | 14, 18, 21 | M |
| 6 | `wire:ignore` charts; trim Livewire morph payloads | 1, 13, 48 | S |
| 7 | Remove unused Apex package or adopt it | 37, 43 | S |
| 8 | RUM + Lighthouse CI budget | 95–100 | M |

---

## Static scan snapshot

| Signal | Finding |
|--------|---------|
| Chart.js CDN | `analysis.blade.php`, `income-statement.blade.php`, billing blades |
| Tabler CDN | Physio patients + folder blades (`surgical-history`, `assessments`, `rehabilitation`, …) |
| Unbounded `->get()` | `ExerciseRepository`, `AnalyticsRepository` (inactive + charts), several patient folder repos |
| Sync PDF/Excel | `Export*Action`, `Analysis.php`, `Appointments.php`, portal render actions |
| `ShouldQueue` jobs | Only 2: appointment close, auto-decline reports |
| Cache remember | Admin stats, physio dashboard, finance cards, storage, inactive patients only |
| Search debounce | Pass — `wire:model.live.debounce.300ms` on list pages |

---

## Findings by area (what you should fix)

### Frontend rendering & re-render control (1–13)

#### 1. Eliminate unnecessary component re-renders
- **Status:** N/A (React) / Partial (Livewire)
- **Evidence:** No React.memo. Livewire morphs full page roots; charts already use `wire:ignore` on Income Statement.
- **Fix:** On Analysis/Billing/Dashboard, wrap every Chart.js canvas + JSON payload in `wire:ignore` + stable `wire:key` so Livewire updates don’t destroy/reinit charts. Prefer Alpine drafts for modal fields (Pattern A) instead of Livewire round-trips per keystroke.
- **Priority:** P1 | **Files:** `resources/views/filament/physio/pages/analysis.blade.php`, `finance/income-statement.blade.php`, billing blades

#### 2. Memoize expensive computed values
- **Status:** Partial
- **Evidence:** Analytics / Analysis build chart series in PHP on each request; only inactive-patient list uses `Cache::remember`. Finance has `cachedStatCardTotals`.
- **Fix:** Move chart series + KPI aggregates into `AnalyticsService` / repository with `Cache::remember` keys scoped by `therapist_id` + period/filters (TTL 60–300s). Invalidate on appointment/payment/patient writes (prompt 64).
- **Priority:** P0 | **Files:** `app/Domains/Analytics/Repositories/AnalyticsRepository.php`, `app/Filament/Physio/Pages/Analysis.php`

#### 3. Stabilize callbacks passed to children
- **Status:** N/A
- **Evidence:** React pattern; not applicable.
- **Fix:** None.

#### 4. Split bloated global state
- **Status:** N/A
- **Evidence:** No Redux/context; Livewire page properties are local.
- **Fix:** None. Avoid stuffing unrelated filters into one mega-Livewire page if a page grows past ~15 public props — split Livewire children instead.

#### 5. Virtualize long scrolling lists
- **Status:** Fail
- **Evidence:** `ExerciseRepository` returns full ordered libraries via `->get()`; Admin/Physio Exercises pages render card grids from that set.
- **Fix:** Cursor/offset paginate (or infinite scroll) exercise cards (e.g. 24–48 per page). Keep JSON library endpoint paginated for pickers. Do **not** virtualize Filament tables that already paginate.
- **Priority:** P0 | **Files:** `app/Domains/Exercises/Repositories/ExerciseRepository.php`, `app/Filament/Admin/Pages/Exercises.php`, `app/Filament/Physio/Pages/Exercises.php`, `resources/views/filament/*/pages/exercises.blade.php`, `ExerciseLibraryJsonController.php`

#### 6. Debounce text input and search
- **Status:** Pass
- **Evidence:** `wire:model.live.debounce.300ms` on Admin/Physio patients, therapists, appointments toolbar search.
- **Fix:** None required on primary lists. When adding new live search, default to **300ms** debounce (never bare `live` without debounce).
- **Priority:** —

#### 7. Throttle scroll and resize handlers
- **Status:** Partial
- **Evidence:** FullCalendar / Chart.js own listeners; little custom scroll math found.
- **Fix:** If you add custom sticky headers or scroll spy, use `requestAnimationFrame` or IntersectionObserver — don’t attach raw `scroll` handlers. Leave FullCalendar alone.
- **Priority:** P3

#### 8. Batch related state updates
- **Status:** Partial
- **Evidence:** Alpine draft pattern on Income Statement / Pattern A modals is good; some Livewire methods still chain multiple `$set` / property writes that each can morph.
- **Fix:** For multi-field saves, assign all public props then one `$this->dispatch` / single refresh. Prefer Alpine drafts → one `wire:click` submit.
- **Priority:** P2 | **Files:** large Livewire pages (`Appointments.php`, `profile.blade.php` flows)

#### 9. Replace scroll listeners with observers
- **Status:** N/A
- **Evidence:** No custom scroll-position visibility math found.
- **Fix:** None. Use IntersectionObserver if you implement prompt 19 lazy sections.

#### 10. Move heavy computation to Web Workers
- **Status:** N/A
- **Evidence:** No client-side crypto/parse of large files.
- **Fix:** None. Keep DomPDF/Excel on the **queue** (prompt 85), not in a browser worker.

#### 11. Break up long main-thread tasks
- **Status:** Partial
- **Evidence:** Chart.js init on Analysis with many canvases can block INP — Manual QA.
- **Fix:** Init charts per section after idle (`requestIdleCallback` / intersection); destroy offscreen charts. Bundle Chart.js so parse cost is controllable.
- **Priority:** P1 | **Manual QA:** Analysis page INP | **Files:** `analysis.blade.php`

#### 12. Memoize list items and stabilize keys
- **Status:** Partial
- **Evidence:** Many `wire:key` on cards/modals; risk remains on older `@foreach` without keys.
- **Fix:** Grep Filament blades for `@foreach` / `@forelse` missing `wire:key` tied to model id (never loop index). Add keys on exercise cards, session lists, notification rows.
- **Priority:** P1 | **Files:** patient folder blades, `exercises.blade.php`, notifications

#### 13. Defer rendering offscreen components
- **Status:** Partial
- **Evidence:** Pattern A modals mount closed (good). Analytics/billing charts still init with the page.
- **Fix:** Don’t mount Chart.js until the chart section is near viewport (IntersectionObserver) or tab is selected. Keep modal bodies Alpine-gated.
- **Priority:** P1 | **Files:** `analysis.blade.php`, `income-statement.blade.php`, billing

---

### Perceived performance & loading UX (14–24)

#### 14. Add skeleton loading placeholders
- **Status:** Partial
- **Evidence:** `<x-loading.table-overlay>` on Admin patients; section overlays on exercises; not universal on billing/storage/subscription tables.
- **Fix:** Add `x-loading.table-overlay` (or section overlay) on every Livewire-filtered table: billing, storage, therapist detail tables, Analysis filters. Match skeleton height to final rows to avoid CLS.
- **Priority:** P1 | **Files:** `resources/views/components/loading/*`, finance/billing/storage blades, Livewire table blades

#### 15. Apply optimistic UI updates
- **Status:** Partial
- **Evidence:** Income Statement currency toggle is the reference optimistic pattern.
- **Fix:** Mirror that for: mark-notification-read, therapist active toggle, period pills where safe. Always rollback + Filament notification on failure.
- **Priority:** P2 | **Files:** notifications UI, therapist status actions, `income-statement.blade.php` (reference)

#### 16. Prefetch the next likely route
- **Status:** Partial
- **Evidence:** Filament SPA helps; no intentional data prefetch of patient detail from list hover.
- **Fix:** Optional: on patient-row hover (idle + good connection), warm Redis cache for that patient’s summary key — do **not** prefetch PHI into browser cache beyond session. Low priority vs P0 DB fixes.
- **Priority:** P3

#### 17. Stream server-rendered HTML progressively
- **Status:** N/A / Skip
- **Evidence:** Classic Laravel + Livewire; streaming Filament shells is high risk / low reward.
- **Fix:** Skip. Prefer fast shell + deferred widgets (24, 13) and Redis cache instead of Response streaming.

#### 18. Show instant feedback on interactions
- **Status:** Partial
- **Evidence:** `x-loading.busy-button` widespread; gaps on legacy icon actions and some exports.
- **Fix:** Every export / WhatsApp / save button must use busy-button or `wire:loading` disabled state. Block double-submit on PDF export until queued (after prompt 85).
- **Priority:** P1 | **Files:** export buttons on Analysis, Appointments, case/session detail, activation actions

#### 19. Lazy-load below-the-fold page sections
- **Status:** Fail
- **Evidence:** Analysis loads Chart.js CDN + all chart sections up front.
- **Fix:** Above-the-fold: KPI cards only. Below-fold charts: load script + data when scrolled into view (or “Charts” tab). Same for billing secondary charts.
- **Priority:** P0 | **Files:** `analysis.blade.php`, income-statement / billing chart sections

#### 20. Prioritize above-the-fold content first
- **Status:** Partial
- **Evidence:** Filament chrome paints; data widgets compete equally in `getViewData()`.
- **Fix:** Compute KPIs first (cached); defer chart payloads to a second Livewire call or lazy section. Don’t await Excel/PDF libs on page mount.
- **Priority:** P1 | **Files:** `Analysis.php`, Dashboard pages

#### 21. Add route-level loading states
- **Status:** Partial
- **Evidence:** Global `nav-progress` exists; some SPA transitions still feel empty.
- **Fix:** Ensure nav-progress fires on all Filament SPA navigations; add page-level skeleton for Analysis/Exercises first paint.
- **Priority:** P2 | **Files:** layout / nav-progress component, heavy page blades

#### 22. Preconnect to critical third-party origins
- **Status:** Fail
- **Evidence:** Chart.js (`cdnjs.cloudflare.com`) and Tabler (`cdn.jsdelivr.net`) with no preconnect — and they shouldn’t be third-party at all.
- **Fix:** **Don’t preconnect — remove the CDNs** (prompt 33). Self-host via Vite. If Turnstile/R2 remain, add `<link rel="preconnect">` only for those.
- **Priority:** P0 | **Files:** blades with CDN links listed in scan snapshot

#### 23. Reserve space to avoid load shift
- **Status:** Partial
- **Evidence:** Income Statement chart wrappers reserve height; avatars/images uneven.
- **Fix:** Fixed `min-height` / `aspect-ratio` on all chart cards and exercise image thumbs; skeletons with matching height (prompt 14).
- **Priority:** P2 | **Manual QA:** CLS

#### 24. Render a fast static shell first
- **Status:** Pass
- **Evidence:** Filament layout chrome independent of some widgets.
- **Fix:** Keep it. Don’t block layout on Analytics chart queries — defer those (19–20).

---

### Images, fonts & media (25–35)

#### 25. Convert images to modern formats
- **Status:** Partial
- **Evidence:** Clinical docs on R2; exercise images likely original uploads.
- **Fix:** On upload, generate WebP derivative for exercise/thumbnail display; keep original for download. Pipeline in Storage domain job (ties to 85).
- **Priority:** P2 | **Files:** Storage upload path, `ExerciseImage` model usage

#### 26. Serve responsive image sizes
- **Status:** Partial
- **Evidence:** Single-size exercise/document images common.
- **Fix:** Serve thumb (e.g. 320w) in cards, full size only on detail. Use `srcset` if multiple derivatives exist.
- **Priority:** P2

#### 27. Lazy-load images below the fold
- **Status:** Partial
- **Evidence:** Not consistently applied on card grids.
- **Fix:** Add `loading="lazy"` + `decoding="async"` on exercise card images, document thumbs, below-fold avatars. Keep LCP avatar eager if it’s hero.
- **Priority:** P1 | **Files:** `exercises.blade.php`, document folder blades

#### 28. Compress and right-size large images
- **Status:** Partial
- **Evidence:** Upload validation exists; derivatives unclear.
- **Fix:** Enforce max dimension on upload (e.g. 2000px) + compression in Storage service before R2 put.
- **Priority:** P2 | **Files:** `app/Domains/Storage/Services/StorageService.php`, upload guards

#### 29. Set image dimensions to stop shift
- **Status:** Partial
- **Evidence:** Many `<img>` without width/height.
- **Fix:** Always set width/height or CSS aspect-ratio box on thumbs.
- **Priority:** P2

#### 30. Subset and preload web fonts
- **Status:** Partial
- **Evidence:** Filament self-hosts Inter.
- **Fix:** Confirm only weights used are loaded; preload critical woff2 on panel layout if LCP text is late.
- **Priority:** P3

#### 31. Use swap to avoid invisible text
- **Status:** Partial
- **Evidence:** Need to verify `font-display` on Filament font CSS.
- **Fix:** Ensure `font-display: swap` on panel font faces.
- **Priority:** P3 | **Manual QA**

#### 32. Lazy-load and poster-optimize video
- **Status:** N/A
- **Evidence:** No product video surfaces.
- **Fix:** None.

#### 33. Self-host critical third-party assets
- **Status:** Fail
- **Evidence:** Chart.js from cdnjs; Tabler webfont from jsDelivr on Physio patient/folder pages.
- **Fix:** (1) `npm i chart.js` → Vite entry, import on Analysis/Billing/Income Statement; delete CDN `<script>`. Prefer migrating to ApexCharts per design rules (`leandrocfe/filament-apex-charts`) and drop Chart.js entirely. (2) Replace `ti ti-*` with `x-physio.icon` / Heroicons; delete Tabler `<link>` tags.
- **Priority:** P0 | **Files:** `analysis.blade.php`, `income-statement.blade.php`, billing blades, `patients.blade.php`, `folders/*.blade.php`, `vite.config.js`

#### 34. Inline tiny critical SVGs and icons
- **Status:** Partial
- **Evidence:** Mix of Heroicon components and raw SVG.
- **Fix:** Prefer Blade Heroicon components (already design-standard). Don’t add icon font CDNs.
- **Priority:** P2

#### 35. Serve all static media via CDN
- **Status:** Partial
- **Evidence:** Clinical files on R2 (good). App CSS/JS from origin (OK for private SaaS).
- **Fix:** Keep R2 for documents. Optional: Cloudflare in front of app assets later — not blocking.
- **Priority:** P3

---

### JavaScript, bundles & build (36–46)

#### 36. Code-split the app by route
- **Status:** Partial
- **Evidence:** Vite has separate `appointments-calendar.js`; Chart.js not an entry at all (CDN).
- **Fix:** Add Vite entries: `charts.js` (Chart.js or Apex), load only on Analysis/Billing/Income Statement via `@vite`. Keep calendar entry page-scoped.
- **Priority:** P0 | **Files:** `vite.config.js`, `resources/js/*`, chart blades

#### 37. Remove unused dependencies and dead code
- **Status:** Partial
- **Evidence:** `leandrocfe/filament-apex-charts` present; custom pages use Chart.js CDN instead.
- **Fix:** Either migrate charts to Apex and remove Chart.js, **or** remove unused Apex composer package. Don’t ship both.
- **Priority:** P1 | **Files:** `composer.json`, chart pages

#### 38. Tree-shake and dedupe the bundle
- **Status:** Partial
- **Evidence:** Vite handles this for app entries; CDN Chart.js is full UMD (no tree-shake).
- **Fix:** After bundling Chart.js, import only needed chart controllers if using tree-shakeable build.
- **Priority:** P2

#### 39. Analyze bundle composition for bloat
- **Status:** Partial
- **Evidence:** No CI bundle report found.
- **Fix:** Run `npx vite-bundle-visualizer` (or rollup-plugin-visualizer) once; document FullCalendar + chart sizes. Gate size in CI (prompt 100).
- **Priority:** P2

#### 40. Defer and async non-critical scripts
- **Status:** Fail
- **Evidence:** Synchronous Chart.js `<script src="cdn…">` in page body.
- **Fix:** Vite module `type="module"` deferred by default; or `defer` if script tag remains during migration. Never sync CDN in head/body.
- **Priority:** P0

#### 41. Minify JS, CSS, and HTML
- **Status:** Pass
- **Evidence:** Vite production minify.
- **Fix:** None. Confirm nginx gzip/brotli on (prompt 47).

#### 42. Lazy-initialize heavy client libraries
- **Status:** Partial
- **Evidence:** FullCalendar page-scoped (good); Chart.js eager on Analysis.
- **Fix:** Dynamic `import('chart.js')` when chart section visible / export not needed for paint.
- **Priority:** P1

#### 43. Replace heavy libraries with lighter ones
- **Status:** Partial
- **Evidence:** Design rules mandate Apex; runtime uses Chart.js CDN + unused Apex package.
- **Fix:** Standardize on **one** chart library (prefer Apex per `.cursor/rules/filament-design.mdc`). Remove the other.
- **Priority:** P1

#### 44. Hash filenames for long-term caching
- **Status:** Pass
- **Evidence:** Vite hashed build assets.
- **Fix:** None.

#### 45. Split vendor and app bundles
- **Status:** Partial
- **Evidence:** Vite defaults + calendar entry.
- **Fix:** After adding charts entry, keep vendor chunk separate from page glue code.
- **Priority:** P2

#### 46. Eliminate render-blocking CSS on load
- **Status:** Partial
- **Evidence:** Many per-page `<link>` tags in blades; Tabler CSS is render-blocking CDN.
- **Fix:** Remove Tabler CSS. Consolidate hot-path CSS into panel hooks where possible; keep page CSS but load only on that page.
- **Priority:** P1

---

### Network & API (47–59)

#### 47. Compress API responses in transit
- **Status:** Partial
- **Evidence:** Relies on nginx; verify Docker nginx gzip for `text/html`, `application/json`, Livewire.
- **Fix:** Confirm `gzip on` + types in nginx config used by Compose; enable brotli if available.
- **Priority:** P2 | **Files:** Docker/nginx config

#### 48. Trim oversized API payloads
- **Status:** Partial
- **Evidence:** Livewire morph can ship large HTML on heavy pages; exercise library full collection.
- **Fix:** Paginate libraries (5/52/80). `wire:ignore` charts. Select fewer columns on card queries (71).
- **Priority:** P0

#### 49. Parallelize independent async requests
- **Status:** Partial
- **Evidence:** PHP page mount often sequential service calls; some dashboard counts already separately cached.
- **Fix:** In Actions/Services assembling dashboards, run independent aggregates without depending on each other (already fine in PHP). Avoid waterfall Livewire: don’t chain `wire:init` fetches that wait on each other when data is independent.
- **Priority:** P2

#### 50. Eliminate sequential request waterfalls
- **Status:** Partial
- **Evidence:** Chart CDN → then init → then data is a classic waterfall.
- **Fix:** Bundle charts + embed JSON payload in first HTML (cached server-side) so there’s one paint path, or lazy section with single round-trip.
- **Priority:** P1

#### 51. Deduplicate concurrent identical requests
- **Status:** Partial
- **Evidence:** Redis cache helps cross-request; in-request duplicate Livewire calls possible.
- **Fix:** Keep `Cache::remember` on hot reads. Avoid firing the same `$wire` method from multiple Alpine/Livewire hooks.
- **Priority:** P2

#### 52. Paginate large API responses
- **Status:** Fail
- **Evidence:** Exercise `->get()`; analytics inactive patients `->get()` then PHP filter; several folder repos return full sets.
- **Fix:** Cursor/page all unbounded list endpoints and Livewire properties. Cap inactive list in SQL (`WHERE last_activity < ?` + `limit`). Paginate patient folder lists if clinics grow large.
- **Priority:** P0 | **Files:** `ExerciseRepository.php`, `AnalyticsRepository.php`, folder repositories

#### 53. Add timeouts and retry with backoff
- **Status:** Partial
- **Evidence:** Twilio WhatsApp and R2 calls on request path.
- **Fix:** Explicit HTTP timeouts on Twilio/R2 clients; retries with backoff **only inside queued jobs** (not sync request). Fail soft with Filament notification.
- **Priority:** P1 | **Files:** `WhatsAppChannel.php`, Storage R2 client config

#### 54–59. HTTP cache / SWR / edge / client cache / batch / keep-alive / edge reads
- **Status:** N/A–Partial
- **Evidence:** Authenticated PHI UI; Redis server cache is the correct layer. Keep-alive is default for PHP HTTP clients when configured.
- **Fix:** Do **not** add service-worker API caches for medical data. Use Redis (60–64). Ensure Guzzle/HTTP pool keep-alive for Twilio if sync remains during migration. Skip edge caching of panel HTML.
- **Priority:** P3 (except Redis work = P0/P1)

---

### Caching (60–68)

#### 60. Add a server cache for hot data
- **Status:** Partial
- **Evidence:** Admin patient stats, therapist stats, physio dashboard counts, finance cards, storage bytes cached; **Analytics charts mostly not**.
- **Fix:** Cache Analysis KPI + chart payloads per therapist + filter hash (60–300s). Mirror finance `Cache::remember` pattern.
- **Priority:** P0 | **Files:** `AnalyticsRepository.php`, `Analysis.php`

#### 61. Set correct Cache-Control headers
- **Status:** Partial
- **Evidence:** Vite hashed assets; panel HTML must stay private.
- **Fix:** Ensure hashed `/build/assets/*` → `Cache-Control: public, max-age=31536000, immutable`. Panel routes → `private, no-store` (or short private). Never cache PHI responses publicly.
- **Priority:** P2 | **Files:** nginx / middleware

#### 62. Cache expensive computed results
- **Status:** Partial
- **Evidence:** Finance totals cached; Analysis recomputes.
- **Fix:** Same as 60 — treat chart series as computed results with explicit keys.
- **Priority:** P0

#### 63. Choose sensible cache TTLs
- **Status:** Pass
- **Evidence:** 30–60s stats; inactive patients 300s.
- **Fix:** Keep short TTLs for dashboards; use write invalidation (64) for correctness instead of multi-hour TTLs.

#### 64. Invalidate caches on writes
- **Status:** Partial
- **Evidence:** Patients/appointments/finance forget patterns exist; analytics keys need audit.
- **Fix:** On appointment/payment/patient/exercise mutations, `Cache::forget` matching analytics/dashboard/exercise keys. Document key naming convention in Analytics domain.
- **Priority:** P1 | **Files:** domain Actions that mutate those aggregates

#### 65. Add an in-memory cache layer
- **Status:** Pass / N/A
- **Evidence:** Redis already configured for cache/session/queue.
- **Fix:** None. Don’t add a second ad-hoc in-process cache unless profiling demands it.

#### 66. Cache rendered pages or fragments
- **Status:** N/A
- **Evidence:** Personalized authenticated UI.
- **Fix:** Skip full-page cache. Fragment-cache only anonymized marketing if added later.

#### 67. Warm caches for hot paths
- **Status:** Partial
- **Evidence:** No warming job for daily analytics.
- **Fix:** Optional artisan command / schedule to warm per-active-therapist analytics keys before morning clinic hours.
- **Priority:** P3

#### 68. Add a service worker asset cache
- **Status:** N/A
- **Evidence:** PHI-heavy authenticated app.
- **Fix:** Skip unless you carefully cache only hashed static assets with no API data. Not recommended now.

---

### Database (69–84)

#### 69. Index frequently queried columns
- **Status:** Partial
- **Evidence:** Migrations include indexes; analytics/exercise filters need EXPLAIN via slow-query log.
- **Fix:** From LogBull slow queries, add missing indexes on filter/sort columns (therapist_id + status + dates).
- **Priority:** P1 | **Manual QA:** EXPLAIN | **Files:** new migrations as needed

#### 70. Fix N+1 query patterns
- **Status:** Partial
- **Evidence:** Widespread `with()`; bigger issue is unbounded hydration.
- **Fix:** Audit Livewire `getViewData()` without `with()`. Prefer fixing 80/52 first. Add `with()` anywhere loops touch relations (therapist.user, images, etc.).
- **Priority:** P1

#### 71. Select only needed columns
- **Status:** Partial
- **Evidence:** Card lists often `SELECT *`.
- **Fix:** For exercise cards / patient list rows, `select()` only columns the presenter needs.
- **Priority:** P2 | **Files:** repositories feeding card UIs

#### 72. Add composite indexes for filters
- **Status:** Partial
- **Evidence:** Patient/payment search filters common.
- **Fix:** After slow-query review, add composites matching real WHERE+ORDER BY (e.g. `(therapist_id, status, created_at)`).
- **Priority:** P1

#### 73. Switch to cursor-based pagination
- **Status:** Pass
- **Evidence:** Physio patients + finance transactions use cursor pagination.
- **Fix:** Use the same pattern for exercise library and any new large lists (don’t introduce OFFSET-only deep pages).
- **Priority:** —

#### 74. Profile and fix slow queries
- **Status:** Pass (tooling) / ongoing
- **Evidence:** `SLOW_QUERY_MS` → LogBull in AppServiceProvider.
- **Fix:** Weekly triage of LogBull slow queries → index or rewrite. No new tooling required before acting on top offenders.
- **Priority:** P1 (process)

#### 75. Cache repeated read queries
- **Status:** Partial
- **Evidence:** Same as 60/62.
- **Fix:** Cache analytics + any dashboard count still hitting DB every request.
- **Priority:** P0

#### 76. Batch inserts and updates
- **Status:** Partial
- **Evidence:** Seeders/batch OK; watch notification fan-out and bulk assigns.
- **Fix:** When assigning many exercises/notifications, use bulk insert / chunked jobs — never per-row notify in request.
- **Priority:** P2

#### 77. Add covering indexes for hot reads
- **Status:** Fail / Skip for now
- **Evidence:** Premature without EXPLAIN proof.
- **Fix:** After 69/72, only add INCLUDE/covering indexes for proven hot index→heap lookups.
- **Priority:** P3

#### 78. Materialize expensive aggregation queries
- **Status:** Fail
- **Evidence:** Analytics charts recompute from raw rows.
- **Fix:** Short term: Redis cache (60). Medium term: daily summary table / scheduled rollup per therapist for chart series.
- **Priority:** P1 | **Files:** Analytics domain + optional migration

#### 79. Use database connection pooling
- **Status:** Partial
- **Evidence:** PHP-FPM + Postgres Docker; no PgBouncer.
- **Fix:** Add PgBouncer when connection count hurts under queue workers + FPM. Tune `DB_POOL` / max connections first.
- **Priority:** P3

#### 80. Avoid loading whole tables into memory
- **Status:** Fail
- **Evidence:** Exercise full `get()`; analytics inactive `get()` + PHP `filter`; other folder `get()`s.
- **Fix:** Push filters to SQL; paginate; use `lazyById` / cursors for exports. **Highest DB impact fix in the repo.**
- **Priority:** P0 | **Files:** `ExerciseRepository.php`, `AnalyticsRepository.php`, patient folder repos

#### 81. Denormalize critical read paths
- **Status:** Partial
- **Evidence:** Storage counters / `max_patients` on profile — good pattern.
- **Fix:** Continue denormalized counters for hot badges; avoid new multi-join dashboards without cache/rollup.
- **Priority:** P2

#### 82. Route reads to a replica
- **Status:** N/A
- **Evidence:** Single primary.
- **Fix:** Skip until read load justifies replica.

#### 83. Partition or archive huge tables
- **Status:** N/A
- **Evidence:** Premature.
- **Fix:** Plan archive for `system_errors` / notifications if growth becomes an issue.

#### 84. Add database query timeouts
- **Status:** Partial
- **Evidence:** App slow-log only; no Postgres `statement_timeout`.
- **Fix:** Set `statement_timeout` (e.g. 15–30s) on app role; longer for queue connection for exports.
- **Priority:** P2 | **Files:** Postgres init / `database.php` options

---

### Backend & runtime (85–94)

#### 85. Offload slow work to background jobs
- **Status:** Fail
- **Evidence:** DomPDF/Excel in `Export*Action`, `Analysis.php`, `Appointments.php`, portal render actions; WhatsApp in request; `ResetPasswordNotification` sync notify.
- **Fix:** Create queued jobs: `GeneratePdfExportJob`, `GenerateExcelExportJob`, `SendWhatsAppMessageJob`. Request enqueues + returns “preparing…”; notify/download when ready. Implement `ShouldQueue` on mail/OTP notification.
- **Priority:** P0 | **Files:**  
  - `app/Domains/Patients/Actions/ExportPatientRecordAction.php`  
  - `ExportCaseReportAction.php`  
  - `ExportIncomeStatementAction.php`  
  - `RenderPatientSessionReportAction.php` / `RenderPatientCaseReportAction.php`  
  - `app/Filament/Physio/Pages/Analysis.php`  
  - `app/Filament/Physio/Pages/Appointments.php`  
  - `WhatsAppChannel.php` / `NotificationDispatcher.php`  
  - `ResetPasswordNotification.php`

#### 86. Stream large responses instead of buffering
- **Status:** Partial
- **Evidence:** DomPDF can stream but still CPU-bound in request.
- **Fix:** After queuing (85), stream/download from storage (R2) when job finishes — don’t build PDF in the web worker.
- **Priority:** P1

#### 87. Replace blocking I/O with async
- **Status:** Partial
- **Evidence:** Laravel queue worker is the async model.
- **Fix:** Same as 85 — move Twilio/R2/PDF off FPM workers onto `queue:work`.
- **Priority:** P0

#### 88. Reduce serverless cold starts
- **Status:** N/A
- **Evidence:** Long-running PHP-FPM.
- **Fix:** None.

#### 89. Profile and optimize hot paths
- **Status:** Partial
- **Evidence:** LogBull + slow queries; no APM flamegraphs.
- **Fix:** Use slow-query triage + optional Laravel Debugbar locally on Analysis/Exercises. Add APM later if needed.
- **Priority:** P2

#### 90. Pool and reuse expensive resources
- **Status:** Pass
- **Evidence:** Redis/DB pooling defaults.
- **Fix:** None beyond PgBouncer (79) if needed.

#### 91. Add a circuit breaker for slow deps
- **Status:** Fail
- **Evidence:** Twilio/R2 failures can stall activation/export UX.
- **Fix:** Timeouts + consecutive-failure short-circuit (cache flag) for WhatsApp; show Filament error without blocking unrelated page render. Queue isolation helps (85).
- **Priority:** P1 | **Files:** `WhatsAppChannel.php`, Storage client

#### 92. Rate-limit to protect under load
- **Status:** Partial
- **Evidence:** UploadGuard + portal activation limits exist.
- **Fix:** Rate-limit export endpoints and activation resend; throttle expensive Analytics filter spam per user.
- **Priority:** P2

#### 93. Compress and cache server templates
- **Status:** Partial
- **Evidence:** Blade compiles; ensure `view:cache` / `config:cache` in deploy.
- **Fix:** Document deploy recipe: `config:cache`, `route:cache`, `view:cache`, `event:cache`.
- **Priority:** P2

#### 94. Gracefully degrade non-critical features
- **Status:** Partial
- **Evidence:** Chart empty states good; CDN failure can blank charts.
- **Fix:** After self-hosting charts, catch init errors and show empty-state. Never let WhatsApp failure fail patient create — already partially handled; keep that pattern.
- **Priority:** P1

---

### Measurement & budgets (95–100)

#### 95. Add real-user performance monitoring
- **Status:** Fail
- **Evidence:** No web-vitals / RUM pipeline.
- **Fix:** Lightweight web-vitals beacon → LogBull or existing logging (LCP/CLS/INP/TTFB) on panel layouts. Segment by route name.
- **Priority:** P2

#### 96. Run Lighthouse and fix top issues
- **Status:** Fail
- **Evidence:** Not run / not in CI.
- **Fix:** Lighthouse (auth-aware or public login + one static shell) on Analysis, Exercises, Dashboard. Fix top opportunities (likely CDN, render-blocking CSS).
- **Priority:** P2 | **Manual QA**

#### 97. Reduce Largest Contentful Paint
- **Status:** Partial
- **Evidence:** Inferred: CDN + heavy server work hurt LCP.
- **Fix:** Fast cached KPIs (60), no sync CDN (33), skeletons (14). Re-measure after P0.
- **Priority:** P1 | **Manual QA**

#### 98. Reduce Cumulative Layout Shift
- **Status:** Partial
- **Evidence:** Charts partially reserved; images/skeletons uneven.
- **Fix:** Prompts 14, 23, 29. Reserve chart boxes before data arrives.
- **Priority:** P1 | **Manual QA**

#### 99. Improve Interaction to Next Paint
- **Status:** Partial
- **Evidence:** Chart init + large Livewire morphs.
- **Fix:** Prompts 1, 5, 11, 13, 85. Debounced search already helps typing INP.
- **Priority:** P1 | **Manual QA**

#### 100. Set a performance budget in CI
- **Status:** Fail
- **Evidence:** No bundle size / Lighthouse budget gate.
- **Fix:** CI check: Vite asset total size cap for `charts` + `appointments-calendar` entries; fail PR if over budget. Optional Lighthouse CI later.
- **Priority:** P2 | **Files:** CI workflow, `vite.config.js`

---

## Prioritized fix backlog (execute in order)

| Epic | Prompts | Concrete work | Effort | Priority |
|------|---------|---------------|--------|----------|
| Exercise library pagination | 5, 52, 71, 80 | Paginate repo + UI; trim columns | L | **P0** |
| Queue heavy IO | 85–87, 86, 53 | Jobs for PDF/Excel/WhatsApp/mail | M | **P0** |
| Kill CDNs / one chart stack | 22, 33, 36, 40, 42, 43, 46 | Vite charts; remove Tabler; Apex vs Chart.js decision | M | **P0** |
| Analytics cache + SQL bounds | 2, 60, 62, 64, 75, 78, 80 | Cache payloads; SQL filter inactive list | M | **P0** |
| Lazy charts + wire:ignore | 1, 13, 19, 20, 50 | IntersectionObserver / deferred import | M | **P1** |
| Loading UX | 14, 18, 21, 23 | table-overlay + busy-button gaps | M | **P1** |
| Resilience | 91, 92, 94 | Timeouts, circuit, rate limits | S–M | **P1** |
| Deps cleanup | 37 | Apex xor Chart.js | S | **P1** |
| Observability | 74, 89, 95–100 | RUM + Lighthouse + CI budget | M | **P2** |
| Postgres hardening | 69, 72, 84, 79 | Indexes from slow log; statement_timeout | M | **P2–P3** |

---

## Manual QA checklist

- [ ] Lighthouse on `/physio-dashboard/analysis`, exercises, dashboard
- [ ] Network tab: zero Chart.js/Tabler CDN requests after fix
- [ ] Export PDF → request returns fast; job builds file; download works
- [ ] Exercise library with 500+ rows stays paginated / smooth
- [ ] Analytics filter change hits Redis after first load
- [ ] CLS on finance currency toggle
- [ ] Queue lag under WhatsApp + PDF burst

---

## Summary

**Fix first:** paginate exercises, queue PDF/WhatsApp, remove Chart.js/Tabler CDNs, cache analytics. Everything else in the skill either already passes, is N/A for Livewire, or is P2 measurement/tuning.

*Mapped 1:1 from [docs/SKILLS/performance-audit.md](../SKILLS/performance-audit.md). No application code was changed for this report.*
