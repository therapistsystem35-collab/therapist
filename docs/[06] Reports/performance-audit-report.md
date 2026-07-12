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

TheraLink is **Livewire/Filament**, not React. Many frontend-bundle prompts are N/A; the real wins are **backend**: unbounded Eloquent loads, sync PDF/WhatsApp, Chart.js/Tabler CDNs.

**Already good:** Redis cache/session/queue, search debounce, slow-query → LogBull, R2 clinical docs, FullCalendar via Vite, cursor pagination on patients/finance, **Analytics KPI/chart Redis cache** (version-bust on writes), Chart.js canvases `wire:ignore`’d.

**Resolved so far (✅):** prompts **1**, **2**, **3**, **4**, **5**, **7**, **8**, **9**, **11**, **37**, **43** (Apex removed — Chart.js kept), **60** / **62** / **64** / **75** (Analytics).

---

> **Plain words:** Each item under **Findings by area** includes **Problem / Feels like / Fix / Solves** in everyday language.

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

| Order | What to fix | Skill prompts | Effort | Progress |
|------|-------------|---------------|--------|----------|
| 1 | Paginate exercise libraries (stop full `->get()`) | 5, 52, 80 | L | ✅ Grids + JSON; other unbounded lists still open |
| 2 | Queue DomPDF / Excel / WhatsApp / password-reset mail | 85–87 | M | Open |
| 3 | Bundle Chart.js; remove Tabler CDN | 22, 33, 40, 42 | M | Open (Apex dep removed ✅) |
| 4 | Cache Analytics chart/stat payloads; SQL-bound inactive patients | 2, 60, 62, 78, 80 | M | ✅ Cache done; SQL bound still open |
| 5 | Skeletons + `wire:loading` on heavy pages | 14, 18, 21 | M | Open |
| 6 | `wire:ignore` charts; trim Livewire morph payloads | 1, 13, 48 | S | ✅ Charts done; payload trim open |
| 7 | Remove unused Apex package or adopt it | 37, 43 | S | ✅ Removed Apex |
| 8 | RUM + Lighthouse CI budget | 95–100 | M | Open |

---

## Static scan snapshot

| Signal | Finding |
|--------|---------|
| Chart.js CDN | `analysis.blade.php`, `income-statement.blade.php`, billing blades |
| Tabler CDN | Physio patients + folder blades (`surgical-history`, `assessments`, `rehabilitation`, …) |
| Unbounded `->get()` | `ExerciseRepository`, `AnalyticsRepository` (inactive + charts), several patient folder repos |
| Sync PDF/Excel | `Export*Action`, `Analysis.php`, `Appointments.php`, portal render actions |
| `ShouldQueue` jobs | Only 2: appointment close, auto-decline reports |
| Cache remember | Admin stats, physio dashboard, finance cards, storage, **Analytics period metrics + inactive patients** (version-bust) |
| Search debounce | Pass — `wire:model.live.debounce.300ms` on list pages |

---

## Findings by area (what you should fix)

Each finding below has everyday language (**Problem / Feels like / Fix / Solves**) plus the technical status and files.

### Frontend rendering & re-render control (1–13)

#### 1. Eliminate unnecessary component re-renders ✅
- **Status:** Pass ✅ Resolved
- **In plain words:**
  - *Problem:* Charts could get torn down and redrawn whenever a small piece of the page updated.
  - *Feels like:* Charts flicker or “reset” when you change a filter.
  - *Fix:* Leave the chart drawing alone unless the data really changed.
  - *Solves:* Smoother Analysis, Billing, and Income Statement.
- **Evidence:** No React.memo (N/A). Livewire morphs full page roots; Chart.js canvases + JSON payloads on Analysis, Billing, and Income Statement use `wire:ignore` + data-stable `wire:key`.
- **Resolved:** 2026-07-12 — Applied on `analysis.blade.php`, `billing.blade.php`, `income-statement.blade.php`. Dashboard has no Chart.js.
- **Fix (done):** Wrap chart canvas + payload in `wire:ignore` + stable `wire:key`. Prefer Alpine drafts for modal fields (Pattern A) going forward.
- **Priority:** — | **Files:** physio Analysis / Billing / Income Statement blades

#### 2. Memoize expensive computed values ✅
- **Status:** Pass ✅ Resolved
- **In plain words:**
  - *Problem:* Analytics recalculated big numbers from the database on every visit.
  - *Feels like:* Analytics felt slow even when nothing changed for a few minutes.
  - *Fix:* Remember answers briefly; clear them when appointments/patients/cases/sessions change.
  - *Solves:* Faster Analytics; less database load in busy hours.
- **Evidence:** Analytics period metrics were recomputed every request; inactive patients alone used `Cache::remember`.
- **Resolved:** 2026-07-12 — `AnalyticsRepository` caches KPI/chart queries with versioned keys (`analytics:{therapistId}:v{n}:{metric}:{from}:{to}`, TTL 120s). `bustAnalyticsCache()` on appointment / injury / patient / session writes via Analytics-domain observers.
- **Priority:** — | **Files:** `AnalyticsRepository.php`, `*AnalyticsObserver.php`, `AnalyticsServiceProvider.php`

#### 3. Stabilize callbacks passed to children ✅
- **Status:** N/A ✅ Resolved
- **In plain words:**
  - *Problem:* This is a React-app idea (stable function props). TheraLink is not built that way.
  - *Feels like:* N/A — therapists never see this.
  - *Fix:* Nothing to build.
  - *Solves:* Avoids a pointless React-style rewrite.
- **Evidence:** React pattern; not applicable to Livewire/Alpine.
- **Fix:** None required.

#### 4. Split bloated global state ✅
- **Status:** N/A ✅ Resolved
- **In plain words:**
  - *Problem:* Big shared “global stores” can make unrelated screens refresh together. We don’t use that pattern.
  - *Feels like:* N/A today.
  - *Fix:* Keep screens focused; if one page grows huge, split it into smaller pieces later.
  - *Solves:* Stops over-engineering; keeps pages maintainable.
- **Evidence:** No Redux/context; Livewire page properties are local.
- **Fix:** None required. Guidance only: if a page grows past ~15 public props, split into Livewire children instead of one mega-page.

#### 5. Virtualize long scrolling lists
- **Status:** Pass ✅ Resolved
- **In plain words:**
  - *Problem:* The exercise library can load and draw every exercise at once.
  - *Feels like:* Exercises page gets slower as the catalog grows; scrolling can stutter.
  - *Fix:* Show a page (or load more) at a time, like the patient list.
  - *Solves:* Exercises stays usable with hundreds of items.
- **Evidence:** `ExerciseRepository` returns full ordered libraries via `->get()`; Admin/Physio Exercises pages render card grids from that set.
- **Fix:** Cursor/offset paginate (or infinite scroll) exercise cards (e.g. 24–48 per page). Keep JSON library endpoint paginated for pickers. Do **not** virtualize Filament tables that already paginate.
- **Priority:** P0 | **Files:** `app/Domains/Exercises/Repositories/ExerciseRepository.php`, `app/Filament/Admin/Pages/Exercises.php`, `app/Filament/Physio/Pages/Exercises.php`, `resources/views/filament/*/pages/exercises.blade.php`, `ExerciseLibraryJsonController.php`
- **Resolved:** 2026-07-12 — Admin/Physio card grids + `physio.api.exercises` use offset pagination (`ExerciseLibraryQueryData`, 36/page) with server-side filters and load-more. Full `->get()` list helpers remain only for non-grid callers (e.g. session pickers).

#### 6. Debounce text input and search
- **Status:** Pass
- **In plain words:**
  - *Problem:* Search that fires on every keystroke hammers the server and feels laggy.
  - *Feels like:* Typing in search feels sticky.
  - *Fix:* Wait ~300ms after typing stops before searching (already done on main lists).
  - *Solves:* Snappy typing; fewer wasted searches.
- **Evidence:** `wire:model.live.debounce.300ms` on Admin/Physio patients, therapists, appointments toolbar search.
- **Fix:** None required on primary lists. When adding new live search, default to **300ms** debounce (never bare `live` without debounce).
- **Priority:** —

#### 7. Throttle scroll and resize handlers
- **Status:** Pass ✅ Resolved
- **In plain words:**
  - *Problem:* Custom scroll/resize handlers can fire dozens of times per second and stutter the UI.
  - *Feels like:* Page janks while scrolling or resizing (if custom handlers are added).
  - *Fix:* Throttle handlers or use browser observers; leave FullCalendar alone.
  - *Solves:* Smooth scrolling if custom sticky/scroll features are added.
- **Evidence:** FullCalendar / Chart.js own listeners; little custom scroll math found.
- **Fix:** If you add custom sticky headers or scroll spy, use `requestAnimationFrame` or IntersectionObserver — don’t attach raw `scroll` handlers. Leave FullCalendar alone.
- **Priority:** P3
- **Resolved:** 2026-07-12 — No custom `scroll` handlers in app code. Only app-owned high-frequency listener is appointments calendar height sync: now a single `requestAnimationFrame`-coalesced `resize` (guarded against Livewire re-registration). FullCalendar / Chart.js / Filament vendor listeners left untouched. Prefer `matchMedia`, `ResizeObserver`, or `IntersectionObserver` for any future sticky/spy work (see #9).

#### 8. Batch related state updates
- **Status:** Pass ✅ Resolved
- **In plain words:**
  - *Problem:* Several separate updates in a row can redraw the screen multiple times for one action.
  - *Feels like:* One save feels like several little flashes.
  - *Fix:* Update related fields together; prefer draft-then-submit modals.
  - *Solves:* One clean refresh per action.
- **Evidence:** Alpine draft pattern on Income Statement / Pattern A modals is good; some Livewire methods still chain multiple `$set` / property writes that each can morph.
- **Fix:** For multi-field saves, assign all public props then one `$this->dispatch` / single refresh. Prefer Alpine drafts → one `wire:click` submit.
- **Priority:** P2 | **Files:** large Livewire pages (`Appointments.php`, `profile.blade.php` flows)
- **Resolved:** 2026-07-12 — Batched Alpine→Livewire chains: Appointments Edit closes detail inside `openEdit` (one morph); calendar view uses deferred `@entangle` only (no live `$wire.set`); export scope uses one `applyExportScope()` instead of 4× `$wire.set`; add-patient password generate + storage-quota save each one round-trip. Pattern A draft-then-submit screens left as-is.

#### 9. Replace scroll listeners with observers
- **Status:** N/A ✅ Resolved
- **In plain words:**
  - *Problem:* Watching scroll position in JS is wasteful when the browser can report visibility.
  - *Feels like:* N/A — we don’t have custom scroll-spy today.
  - *Fix:* Use IntersectionObserver if we lazy-load sections later.
  - *Solves:* Efficient “is this on screen?” checks when needed.
- **Evidence:** No custom scroll-position visibility math found.
- **Fix:** None. Use IntersectionObserver if you implement prompt 19 lazy sections.
- **Resolved:** 2026-07-12 — Confirmed no scroll-spy / sticky math in app code (paired with #7). Use IntersectionObserver when adding lazy sections (#19).

#### 10. Move heavy computation to Web Workers
- **Status:** N/A
- **In plain words:**
  - *Problem:* Heavy work on the main thread freezes taps and clicks.
  - *Feels like:* N/A in the browser; PDF/Excel is the real heavy work.
  - *Fix:* Run exports in background jobs (see #85), not in a browser worker.
  - *Solves:* UI stays usable while big files generate.
- **Evidence:** No client-side crypto/parse of large files.
- **Fix:** None. Keep DomPDF/Excel on the **queue** (prompt 85), not in a browser worker.

#### 11. Break up long main-thread tasks
- **Status:** Pass ✅ Resolved
- **In plain words:**
  - *Problem:* Starting many charts at once can freeze clicks for a moment.
  - *Feels like:* Brief freeze when Analytics opens.
  - *Fix:* Start charts section-by-section when idle or visible.
  - *Solves:* Page stays clickable while charts appear.
- **Evidence:** Chart.js init on Analysis with many canvases can block INP — Manual QA.
- **Fix:** Init charts per section after idle (`requestIdleCallback` / intersection); destroy offscreen charts. Bundle Chart.js so parse cost is controllable.
- **Priority:** P1 | **Manual QA:** Analysis page INP | **Files:** `analysis.blade.php`
- **Resolved:** 2026-07-12 — Analysis mounts one Chart.js instance per idle slice after `IntersectionObserver` (240px rootMargin); destroys when far offscreen; Chart.js script loads `async`. Bundling Chart.js still tracked under CDN prompts (22/33/40).

#### 12. Memoize list items and stabilize keys
- **Status:** Partial
- **In plain words:**
  - *Problem:* List rows without stable identities can flicker or reuse the wrong row state.
  - *Feels like:* Odd flicker or wrong row after add/remove.
  - *Fix:* Give every loop item a stable id key.
  - *Solves:* Lists update only the rows that changed.
- **Evidence:** Many `wire:key` on cards/modals; risk remains on older `@foreach` without keys.
- **Fix:** Grep Filament blades for `@foreach` / `@forelse` missing `wire:key` tied to model id (never loop index). Add keys on exercise cards, session lists, notification rows.
- **Priority:** P1 | **Files:** patient folder blades, `exercises.blade.php`, notifications

#### 13. Defer rendering offscreen components
- **Status:** Partial ✅ (Analysis charts)
- **In plain words:**
  - *Problem:* Heavy sections (charts) mount even if the user never scrolls to them.
  - *Feels like:* First load feels heavier than the top of the page needs.
  - *Fix:* Don’t build charts until that section is near the screen.
  - *Solves:* Faster first meaningful screen.
- **Evidence:** Pattern A modals mount closed (good). Analytics/billing charts still init with the page.
- **Fix:** Don’t mount Chart.js until the chart section is near viewport (IntersectionObserver) or tab is selected. Keep modal bodies Alpine-gated.
- **Priority:** P1 | **Files:** `analysis.blade.php`, `income-statement.blade.php`, billing
- **Resolved (partial):** 2026-07-12 — Analysis chart cards use IntersectionObserver + idle mount (see #11). Billing / income-statement still eager `buildCharts()`.

---

### Perceived performance & loading UX (14–24)

#### 14. Add skeleton loading placeholders
- **Status:** Partial
- **In plain words:**
  - *Problem:* Some screens show emptiness or a bare spinner while data loads.
  - *Feels like:* “Did my click work?” then content jumps in.
  - *Fix:* Show skeleton shapes that match the final layout.
  - *Solves:* Waiting feels intentional; less layout jump.
- **Evidence:** `<x-loading.table-overlay>` on Admin patients; section overlays on exercises; not universal on billing/storage/subscription tables.
- **Fix:** Add `x-loading.table-overlay` (or section overlay) on every Livewire-filtered table: billing, storage, therapist detail tables, Analysis filters. Match skeleton height to final rows to avoid CLS.
- **Priority:** P1 | **Files:** `resources/views/components/loading/*`, finance/billing/storage blades, Livewire table blades

#### 15. Apply optimistic UI updates
- **Status:** Partial
- **In plain words:**
  - *Problem:* Some toggles wait for the server before the screen updates.
  - *Feels like:* Simple switches feel slow.
  - *Fix:* Update the UI immediately, then confirm; roll back on failure.
  - *Solves:* Snappy toggles (currency, read, active, etc.).
- **Evidence:** Income Statement currency toggle is the reference optimistic pattern.
- **Fix:** Mirror that for: mark-notification-read, therapist active toggle, period pills where safe. Always rollback + Filament notification on failure.
- **Priority:** P2 | **Files:** notifications UI, therapist status actions, `income-statement.blade.php` (reference)

#### 16. Prefetch the next likely route
- **Status:** Partial
- **In plain words:**
  - *Problem:* Next page data starts only after you click.
  - *Feels like:* Short wait after navigation.
  - *Fix:* Optional: gently warm likely next patient summary on hover (no PHI left in browser).
  - *Solves:* Slightly faster common next clicks.
- **Evidence:** Filament SPA helps; no intentional data prefetch of patient detail from list hover.
- **Fix:** Optional: on patient-row hover (idle + good connection), warm Redis cache for that patient’s summary key — do **not** prefetch PHI into browser cache beyond session. Low priority vs P0 DB fixes.
- **Priority:** P3

#### 17. Stream server-rendered HTML progressively
- **Status:** N/A / Skip
- **In plain words:**
  - *Problem:* Streaming HTML early helps some server apps; Filament/Livewire isn’t a good fit here.
  - *Feels like:* N/A.
  - *Fix:* Skip; use shell + deferred widgets + cache instead.
  - *Solves:* Avoids a risky rewrite for little gain.
- **Evidence:** Classic Laravel + Livewire; streaming Filament shells is high risk / low reward.
- **Fix:** Skip. Prefer fast shell + deferred widgets (24, 13) and Redis cache instead of Response streaming.

#### 18. Show instant feedback on interactions
- **Status:** Partial
- **In plain words:**
  - *Problem:* Some buttons don’t show an immediate busy state.
  - *Feels like:* Export/save feels dead for half a second.
  - *Fix:* Busy button / disabled state on every async action; prevent double-clicks.
  - *Solves:* Clear feedback that the action started.
- **Evidence:** `x-loading.busy-button` widespread; gaps on legacy icon actions and some exports.
- **Fix:** Every export / WhatsApp / save button must use busy-button or `wire:loading` disabled state. Block double-submit on PDF export until queued (after prompt 85).
- **Priority:** P1 | **Files:** export buttons on Analysis, Appointments, case/session detail, activation actions

#### 19. Lazy-load below-the-fold page sections
- **Status:** Fail
- **In plain words:**
  - *Problem:* Below-the-fold charts load with the first paint.
  - *Feels like:* Analytics opens heavier than the top KPIs need.
  - *Fix:* Load lower charts when you scroll to them (or open a Charts tab).
  - *Solves:* Quicker first screen; work only when needed.
- **Evidence:** Analysis loads Chart.js CDN + all chart sections up front.
- **Fix:** Above-the-fold: KPI cards only. Below-fold charts: load script + data when scrolled into view (or “Charts” tab). Same for billing secondary charts.
- **Priority:** P0 | **Files:** `analysis.blade.php`, income-statement / billing chart sections

#### 20. Prioritize above-the-fold content first
- **Status:** Partial
- **In plain words:**
  - *Problem:* Top-of-page content competes with lower widgets for attention and work.
  - *Feels like:* Important numbers arrive no sooner than everything else.
  - *Fix:* Prioritize KPIs; defer charts and export libraries.
  - *Solves:* Useful content appears sooner.
- **Evidence:** Filament chrome paints; data widgets compete equally in `getViewData()`.
- **Fix:** Compute KPIs first (cached); defer chart payloads to a second Livewire call or lazy section. Don’t await Excel/PDF libs on page mount.
- **Priority:** P1 | **Files:** `Analysis.php`, Dashboard pages

#### 21. Add route-level loading states
- **Status:** Partial
- **In plain words:**
  - *Problem:* Some navigations don’t show a clear in-progress cue.
  - *Feels like:* Click a menu item and it feels like nothing happened.
  - *Fix:* Always show nav progress; skeleton heavy pages on first paint.
  - *Solves:* Navigation feels acknowledged.
- **Evidence:** Global `nav-progress` exists; some SPA transitions still feel empty.
- **Fix:** Ensure nav-progress fires on all Filament SPA navigations; add page-level skeleton for Analysis/Exercises first paint.
- **Priority:** P2 | **Files:** layout / nav-progress component, heavy page blades

#### 22. Preconnect to critical third-party origins
- **Status:** Fail
- **In plain words:**
  - *Problem:* Third-party CDNs add connection setup; better not to use them for charts/icons.
  - *Feels like:* Extra delay or blank charts if CDN is slow.
  - *Fix:* Don’t preconnect — remove Chart.js/Tabler CDNs and self-host (see #33).
  - *Solves:* Fewer outside dependencies on the critical path.
- **Evidence:** Chart.js (`cdnjs.cloudflare.com`) and Tabler (`cdn.jsdelivr.net`) with no preconnect — and they shouldn’t be third-party at all.
- **Fix:** **Don’t preconnect — remove the CDNs** (prompt 33). Self-host via Vite. If Turnstile/R2 remain, add `<link rel="preconnect">` only for those.
- **Priority:** P0 | **Files:** blades with CDN links listed in scan snapshot

#### 23. Reserve space to avoid load shift
- **Status:** Partial
- **In plain words:**
  - *Problem:* Late content can shove the page around as it arrives.
  - *Feels like:* Mis-clicks; layout jumps.
  - *Fix:* Reserve height for charts/images; match skeletons to final size.
  - *Solves:* Stable layout while loading.
- **Evidence:** Income Statement chart wrappers reserve height; avatars/images uneven.
- **Fix:** Fixed `min-height` / `aspect-ratio` on all chart cards and exercise image thumbs; skeletons with matching height (prompt 14).
- **Priority:** P2 | **Manual QA:** CLS

#### 24. Render a fast static shell first
- **Status:** Pass
- **In plain words:**
  - *Problem:* Users should see the app chrome immediately while data fills in.
  - *Feels like:* Mostly already good.
  - *Fix:* Keep shell fast; don’t block it on Analytics charts.
  - *Solves:* App feels loaded even while widgets finish.
- **Evidence:** Filament layout chrome independent of some widgets.
- **Fix:** Keep it. Don’t block layout on Analytics chart queries — defer those (19–20).

---

### Images, fonts & media (25–35)

#### 25. Convert images to modern formats
- **Status:** Partial
- **In plain words:**
  - *Problem:* Older image formats are larger than needed.
  - *Feels like:* Slower image-heavy screens.
  - *Fix:* Generate modern WebP thumbs on upload; keep originals for download.
  - *Solves:* Smaller downloads for display.
- **Evidence:** Clinical docs on R2; exercise images likely original uploads.
- **Fix:** On upload, generate WebP derivative for exercise/thumbnail display; keep original for download. Pipeline in Storage domain job (ties to 85).
- **Priority:** P2 | **Files:** Storage upload path, `ExerciseImage` model usage

#### 26. Serve responsive image sizes
- **Status:** Partial
- **In plain words:**
  - *Problem:* Phones may download a desktop-sized image.
  - *Feels like:* Wasted data and slower cards.
  - *Fix:* Serve small thumbs in lists; full size on detail.
  - *Solves:* Right-sized images per screen.
- **Evidence:** Single-size exercise/document images common.
- **Fix:** Serve thumb (e.g. 320w) in cards, full size only on detail. Use `srcset` if multiple derivatives exist.
- **Priority:** P2

#### 27. Lazy-load images below the fold
- **Status:** Partial
- **In plain words:**
  - *Problem:* Offscreen images download eagerly.
  - *Feels like:* First load competes with images you haven’t scrolled to.
  - *Fix:* Native lazy-load below the fold; keep hero images eager.
  - *Solves:* Faster first paint on image grids.
- **Evidence:** Not consistently applied on card grids.
- **Fix:** Add `loading="lazy"` + `decoding="async"` on exercise card images, document thumbs, below-fold avatars. Keep LCP avatar eager if it’s hero.
- **Priority:** P1 | **Files:** `exercises.blade.php`, document folder blades

#### 28. Compress and right-size large images
- **Status:** Partial
- **In plain words:**
  - *Problem:* Huge uploads get stored and served larger than display needs.
  - *Feels like:* Slow uploads and heavy pages.
  - *Fix:* Cap dimensions and compress before storage.
  - *Solves:* Leaner files without visible quality loss.
- **Evidence:** Upload validation exists; derivatives unclear.
- **Fix:** Enforce max dimension on upload (e.g. 2000px) + compression in Storage service before R2 put.
- **Priority:** P2 | **Files:** `app/Domains/Storage/Services/StorageService.php`, upload guards

#### 29. Set image dimensions to stop shift
- **Status:** Partial
- **In plain words:**
  - *Problem:* Images without reserved size make content jump when they load.
  - *Feels like:* Page lurches as pictures appear.
  - *Fix:* Set width/height or aspect-ratio boxes.
  - *Solves:* Stable layout.
- **Evidence:** Many `<img>` without width/height.
- **Fix:** Always set width/height or CSS aspect-ratio box on thumbs.
- **Priority:** P2

#### 30. Subset and preload web fonts
- **Status:** Partial
- **In plain words:**
  - *Problem:* Extra font weights delay text.
  - *Feels like:* Text appears late or flashes.
  - *Fix:* Load only used weights; preload the critical one if needed.
  - *Solves:* Text shows sooner.
- **Evidence:** Filament self-hosts Inter.
- **Fix:** Confirm only weights used are loaded; preload critical woff2 on panel layout if LCP text is late.
- **Priority:** P3

#### 31. Use swap to avoid invisible text
- **Status:** Partial
- **In plain words:**
  - *Problem:* Fonts can hide text until ready (invisible text).
  - *Feels like:* Blank text flash on load.
  - *Fix:* Use font-display swap so fallback text shows immediately.
  - *Solves:* Readable text from first paint.
- **Evidence:** Need to verify `font-display` on Filament font CSS.
- **Fix:** Ensure `font-display: swap` on panel font faces.
- **Priority:** P3 | **Manual QA**

#### 32. Lazy-load and poster-optimize video
- **Status:** N/A
- **In plain words:**
  - *Problem:* Auto-downloading video is heavy.
  - *Feels like:* N/A — no product video.
  - *Fix:* None.
  - *Solves:* —
- **Evidence:** No product video surfaces.
- **Fix:** None.

#### 33. Self-host critical third-party assets
- **Status:** Fail
- **In plain words:**
  - *Problem:* Charts and some icons load from other companies’ servers.
  - *Feels like:* Slower/less reliable first load; blank if CDN blocked.
  - *Fix:* Ship Chart.js with the app; replace Tabler with Heroicons you already use.
  - *Solves:* Faster, more reliable, better controlled assets.
- **Evidence:** Chart.js from cdnjs; Tabler webfont from jsDelivr on Physio patient/folder pages.
- **Fix:** (1) `npm i chart.js` → Vite entry, import on Analysis/Billing/Income Statement; delete CDN `<script>`. Prefer migrating to ApexCharts per design rules (`leandrocfe/filament-apex-charts`) and drop Chart.js entirely. (2) Replace `ti ti-*` with `x-physio.icon` / Heroicons; delete Tabler `<link>` tags.
- **Priority:** P0 | **Files:** `analysis.blade.php`, `income-statement.blade.php`, billing blades, `patients.blade.php`, `folders/*.blade.php`, `vite.config.js`

#### 34. Inline tiny critical SVGs and icons
- **Status:** Partial
- **In plain words:**
  - *Problem:* Tiny icons as separate requests add round-trips.
  - *Feels like:* Slightly slower chrome.
  - *Fix:* Prefer in-app Heroicon components; no icon-font CDNs.
  - *Solves:* Icons appear with the page.
- **Evidence:** Mix of Heroicon components and raw SVG.
- **Fix:** Prefer Blade Heroicon components (already design-standard). Don’t add icon font CDNs.
- **Priority:** P2

#### 35. Serve all static media via CDN
- **Status:** Partial
- **In plain words:**
  - *Problem:* Static files from one region are slower for distant users.
  - *Feels like:* Mostly OK for private SaaS; clinical files already on R2.
  - *Fix:* Keep R2 for docs; optional CDN in front of app assets later.
  - *Solves:* Good enough now; optional global speed later.
- **Evidence:** Clinical files on R2 (good). App CSS/JS from origin (OK for private SaaS).
- **Fix:** Keep R2 for documents. Optional: Cloudflare in front of app assets later — not blocking.
- **Priority:** P3

---

### JavaScript, bundles & build (36–46)

#### 36. Code-split the app by route
- **Status:** Partial
- **In plain words:**
  - *Problem:* Shipping all page scripts up front wastes download for pages you never open.
  - *Feels like:* Heavier first loads.
  - *Fix:* Load chart JS only on chart pages (like calendar already is).
  - *Solves:* Smaller default payload.
- **Evidence:** Vite has separate `appointments-calendar.js`; Chart.js not an entry at all (CDN).
- **Fix:** Add Vite entries: `charts.js` (Chart.js or Apex), load only on Analysis/Billing/Income Statement via `@vite`. Keep calendar entry page-scoped.
- **Priority:** P0 | **Files:** `vite.config.js`, `resources/js/*`, chart blades

#### 37. Remove unused dependencies and dead code ✅
- **Status:** Pass ✅ Resolved
- **In plain words:**
  - *Problem:* Unused Apex package sat in the project while Chart.js was used.
  - *Feels like:* Confusing stack; extra install weight.
  - *Fix:* Removed unused Apex; Chart.js is the one chart library.
  - *Solves:* Cleaner dependencies.
- **Evidence:** `leandrocfe/filament-apex-charts` was unused; Chart.js CDN powers Analysis / Billing / Income Statement.
- **Resolved:** 2026-07-12 — Removed Composer package + published `public/js/app/components/apexcharts.js`. Chart.js kept (Option A).
- **Priority:** — | **Files:** `composer.json`, `composer.lock`

#### 38. Tree-shake and dedupe the bundle
- **Status:** Partial
- **In plain words:**
  - *Problem:* Full library downloads when only part is needed.
  - *Feels like:* Larger JS than necessary after we bundle Chart.js.
  - *Fix:* Import only chart types you use.
  - *Solves:* Smaller chart bundle.
- **Evidence:** Vite handles this for app entries; CDN Chart.js is full UMD (no tree-shake).
- **Fix:** After bundling Chart.js, import only needed chart controllers if using tree-shakeable build.
- **Priority:** P2

#### 39. Analyze bundle composition for bloat
- **Status:** Partial
- **In plain words:**
  - *Problem:* Without a size report, bloat stays invisible.
  - *Feels like:* Slow creep of “why is this heavy?”
  - *Fix:* Run a bundle visualizer; gate size in CI later.
  - *Solves:* You can see and stop weight growth.
- **Evidence:** No CI bundle report found.
- **Fix:** Run `npx vite-bundle-visualizer` (or rollup-plugin-visualizer) once; document FullCalendar + chart sizes. Gate size in CI (prompt 100).
- **Priority:** P2

#### 40. Defer and async non-critical scripts
- **Status:** Fail
- **In plain words:**
  - *Problem:* Sync CDN scripts block or delay rendering.
  - *Feels like:* Page waits on Chart.js from the network.
  - *Fix:* Load chart scripts deferred / as modules with the app.
  - *Solves:* Content paints sooner.
- **Evidence:** Synchronous Chart.js `<script src="cdn…">` in page body.
- **Fix:** Vite module `type="module"` deferred by default; or `defer` if script tag remains during migration. Never sync CDN in head/body.
- **Priority:** P0

#### 41. Minify JS, CSS, and HTML
- **Status:** Pass
- **In plain words:**
  - *Problem:* Unminified assets waste bytes.
  - *Feels like:* Already handled in production build.
  - *Fix:* Keep Vite minify; confirm gzip at nginx.
  - *Solves:* Small served files.
- **Evidence:** Vite production minify.
- **Fix:** None. Confirm nginx gzip/brotli on (prompt 47).

#### 42. Lazy-initialize heavy client libraries
- **Status:** Partial
- **In plain words:**
  - *Problem:* Heavy libraries start even when unused on screen.
  - *Feels like:* Analytics pays chart cost immediately.
  - *Fix:* Initialize Chart.js when the chart area is needed.
  - *Solves:* Lighter startup.
- **Evidence:** FullCalendar page-scoped (good); Chart.js eager on Analysis.
- **Fix:** Dynamic `import('chart.js')` when chart section visible / export not needed for paint.
- **Priority:** P1

#### 43. Replace heavy libraries with lighter ones ✅
- **Status:** Pass ✅ Resolved (decision)
- **In plain words:**
  - *Problem:* Two chart libraries (Apex unused + Chart.js) meant duplicated intent.
  - *Feels like:* Confusion for future work.
  - *Fix:* Decision: keep Chart.js only (Apex removed).
  - *Solves:* One clear chart stack. CDN removal still open under #33.
- **Evidence:** Dual stack (unused Apex + Chart.js CDN) resolved by removing Apex; **Chart.js is the single runtime chart library**.
- **Resolved:** 2026-07-12 — Option A. Remaining work (self-host / Vite-bundle Chart.js, drop CDN) tracked under prompts 22 / 33 / 40.
- **Priority:** —

#### 44. Hash filenames for long-term caching
- **Status:** Pass
- **In plain words:**
  - *Problem:* Without hashed filenames, browsers may re-download or stay stale.
  - *Feels like:* Already good via Vite.
  - *Fix:* None.
  - *Solves:* Cached assets stay correct across deploys.
- **Evidence:** Vite hashed build assets.
- **Fix:** None.

#### 45. Split vendor and app bundles
- **Status:** Partial
- **In plain words:**
  - *Problem:* App and library code in one blob re-downloads more than needed after deploys.
  - *Feels like:* Slightly larger updates.
  - *Fix:* Keep vendor chunks separate from page glue when charts are bundled.
  - *Solves:* Smaller redeploys for users.
- **Evidence:** Vite defaults + calendar entry.
- **Fix:** After adding charts entry, keep vendor chunk separate from page glue code.
- **Priority:** P2

#### 46. Eliminate render-blocking CSS on load
- **Status:** Partial
- **In plain words:**
  - *Problem:* Big CSS up front delays first paint; Tabler CDN CSS blocks render.
  - *Feels like:* Slower first paint on patient folders.
  - *Fix:* Remove Tabler CSS; load page CSS only where needed.
  - *Solves:* Faster first paint.
- **Evidence:** Many per-page `<link>` tags in blades; Tabler CSS is render-blocking CDN.
- **Fix:** Remove Tabler CSS. Consolidate hot-path CSS into panel hooks where possible; keep page CSS but load only on that page.
- **Priority:** P1

---

### Network & API (47–59)

#### 47. Compress API responses in transit
- **Status:** Partial
- **In plain words:**
  - *Problem:* Uncompressed HTML/JSON is larger on the wire.
  - *Feels like:* Slower loads on weak networks.
  - *Fix:* Confirm gzip/brotli in nginx.
  - *Solves:* Smaller transfers.
- **Evidence:** Relies on nginx; verify Docker nginx gzip for `text/html`, `application/json`, Livewire.
- **Fix:** Confirm `gzip on` + types in nginx config used by Compose; enable brotli if available.
- **Priority:** P2 | **Files:** Docker/nginx config

#### 48. Trim oversized API payloads
- **Status:** Partial
- **In plain words:**
  - *Problem:* Sending more HTML/data than the screen needs slows every update.
  - *Feels like:* Heavy pages feel sluggish on refresh.
  - *Fix:* Paginate big lists; ignore chart DOM; select fewer columns.
  - *Solves:* Lighter round-trips.
- **Evidence:** Livewire morph can ship large HTML on heavy pages; exercise library full collection.
- **Fix:** Paginate libraries (5/52/80). `wire:ignore` charts. Select fewer columns on card queries (71).
- **Priority:** P0

#### 49. Parallelize independent async requests
- **Status:** Partial
- **In plain words:**
  - *Problem:* Independent work done one-after-another adds wait times.
  - *Feels like:* Dashboards wait longer than they must.
  - *Fix:* Don’t chain independent Livewire fetches; keep aggregates independent.
  - *Solves:* Combined wait ≈ slowest piece, not the sum.
- **Evidence:** PHP page mount often sequential service calls; some dashboard counts already separately cached.
- **Fix:** In Actions/Services assembling dashboards, run independent aggregates without depending on each other (already fine in PHP). Avoid waterfall Livewire: don’t chain `wire:init` fetches that wait on each other when data is independent.
- **Priority:** P2

#### 50. Eliminate sequential request waterfalls
- **Status:** Partial
- **In plain words:**
  - *Problem:* CDN → script → data chains delays.
  - *Feels like:* Charts appear late in a chain of waits.
  - *Fix:* Bundle charts + data in one path, or one lazy section round-trip.
  - *Solves:* Fewer sequential hops.
- **Evidence:** Chart CDN → then init → then data is a classic waterfall.
- **Fix:** Bundle charts + embed JSON payload in first HTML (cached server-side) so there’s one paint path, or lazy section with single round-trip.
- **Priority:** P1

#### 51. Deduplicate concurrent identical requests
- **Status:** Partial
- **In plain words:**
  - *Problem:* The same data requested twice wastes work.
  - *Feels like:* Double network/server hit for one screen.
  - *Fix:* Redis helps across requests; avoid duplicate $wire calls.
  - *Solves:* One fetch for one need.
- **Evidence:** Redis cache helps cross-request; in-request duplicate Livewire calls possible.
- **Fix:** Keep `Cache::remember` on hot reads. Avoid firing the same `$wire` method from multiple Alpine/Livewire hooks.
- **Priority:** P2

#### 52. Paginate large API responses
- **Status:** Partial ✅ (exercise JSON done)
- **In plain words:**
  - *Problem:* Huge lists returned in one response are slow to build, send, and render.
  - *Feels like:* Same as exercise/inactive “load everything.”
  - *Fix:* Paginate or cursor every large list; filter inactive in SQL.
  - *Solves:* Bounded, fast chunks.
- **Evidence:** Exercise `->get()`; analytics inactive patients `->get()` then PHP filter; several folder repos return full sets.
- **Fix:** Cursor/page all unbounded list endpoints and Livewire properties. Cap inactive list in SQL (`WHERE last_activity < ?` + `limit`). Paginate patient folder lists if clinics grow large.
- **Priority:** P0 | **Files:** `ExerciseRepository.php`, `AnalyticsRepository.php`, folder repositories
- **Resolved (partial):** 2026-07-12 — `ExerciseLibraryJsonController` returns `{ data, meta, stats }` with `page` / `per_page` / filters. Remaining: inactive-patients SQL bound + folder list pagination.

#### 53. Add timeouts and retry with backoff
- **Status:** Partial
- **In plain words:**
  - *Problem:* Calls to WhatsApp/storage can hang without timeouts.
  - *Feels like:* Feature freezes waiting on an outside service.
  - *Fix:* Timeouts; retries only in background jobs; soft fail with a message.
  - *Solves:* App recovers instead of hanging.
- **Evidence:** Twilio WhatsApp and R2 calls on request path.
- **Fix:** Explicit HTTP timeouts on Twilio/R2 clients; retries with backoff **only inside queued jobs** (not sync request). Fail soft with Filament notification.
- **Priority:** P1 | **Files:** `WhatsAppChannel.php`, Storage R2 client config

#### 54–59. HTTP cache / SWR / edge / client cache / batch / keep-alive / edge reads
- **Status:** N/A–Partial
- **In plain words:**
  - *Problem:* Browser/edge HTTP caches and service workers are a poor fit for private medical UI.
  - *Feels like:* Wrong layer for PHI screens.
  - *Fix:* Use Redis server cache; don’t cache medical API data in the browser SW.
  - *Solves:* Safe caching without leaking patient data.
- **Evidence:** Authenticated PHI UI; Redis server cache is the correct layer. Keep-alive is default for PHP HTTP clients when configured.
- **Fix:** Do **not** add service-worker API caches for medical data. Use Redis (60–64). Ensure Guzzle/HTTP pool keep-alive for Twilio if sync remains during migration. Skip edge caching of panel HTML.
- **Priority:** P3 (except Redis work = P0/P1)

---

### Caching (60–68)

#### 60. Add a server cache for hot data ✅
- **Status:** Pass ✅ Resolved (Analytics)
- **In plain words:**
  - *Problem:* Recomputing popular Analytics numbers every time wasted server time.
  - *Feels like:* Analytics was slower than needed.
  - *Fix:* Redis remembers therapist+period results briefly.
  - *Solves:* Hot Analytics reads are fast.
- **Evidence:** Admin/physio dashboard/finance/storage already cached; Analytics period metrics now use versioned `Cache::remember` (TTL 120s).
- **Resolved:** 2026-07-12 — Same pattern as finance stat cards.
- **Priority:** —

#### 61. Set correct Cache-Control headers
- **Status:** Partial
- **In plain words:**
  - *Problem:* Wrong Cache-Control either re-fetches everything or serves stale/sensitive data.
  - *Feels like:* Users re-download assets, or risk stale private pages.
  - *Fix:* Long cache hashed assets; private/no-store for panel HTML.
  - *Solves:* Fast static files; safe private pages.
- **Evidence:** Vite hashed assets; panel HTML must stay private.
- **Fix:** Ensure hashed `/build/assets/*` → `Cache-Control: public, max-age=31536000, immutable`. Panel routes → `private, no-store` (or short private). Never cache PHI responses publicly.
- **Priority:** P2 | **Files:** nginx / middleware

#### 62. Cache expensive computed results ✅
- **Status:** Pass ✅ Resolved (Analytics)
- **In plain words:**
  - *Problem:* Repeating the same chart math for the same inputs burned CPU.
  - *Feels like:* Same as slow Analytics under load.
  - *Fix:* Cache computed chart/KPI series (done for Analytics).
  - *Solves:* Repeated views are cheap.
- **Evidence:** Finance totals cached; Analysis chart/KPI series now cached per therapist + metric + date range.
- **Resolved:** 2026-07-12 — See prompt 2 / 60.
- **Priority:** —

#### 63. Choose sensible cache TTLs
- **Status:** Pass
- **In plain words:**
  - *Problem:* TTL too short barely helps; too long shows stale numbers.
  - *Feels like:* Stale or useless cache.
  - *Fix:* Keep short TTLs; bust on writes.
  - *Solves:* Fresh enough + still fast.
- **Evidence:** 30–60s stats; inactive patients 300s.
- **Fix:** Keep short TTLs for dashboards; use write invalidation (64) for correctness instead of multi-hour TTLs.

#### 64. Invalidate caches on writes ✅
- **Status:** Pass ✅ Resolved (Analytics)
- **In plain words:**
  - *Problem:* Cache that isn’t cleared on writes shows wrong numbers confidently.
  - *Feels like:* Analytics lied after booking a session.
  - *Fix:* Bump Analytics cache version when appointments/patients/cases/sessions change (done).
  - *Solves:* Numbers stay trustworthy.
- **Evidence:** Finance already busts on transaction writes; Analytics now version-busts on appointment / injury / patient / workout-session mutations via observers.
- **Resolved:** 2026-07-12 — `AnalyticsRepository::bustAnalyticsCache()` + `*AnalyticsObserver` classes. Exercise library keys still N/A until that cache exists.
- **Priority:** —

#### 65. Add an in-memory cache layer
- **Status:** Pass / N/A
- **In plain words:**
  - *Problem:* Memory cache without Redis would be weaker across servers.
  - *Feels like:* N/A — Redis already in place.
  - *Fix:* None.
  - *Solves:* Shared fast cache across app instances.
- **Evidence:** Redis already configured for cache/session/queue.
- **Fix:** None. Don’t add a second ad-hoc in-process cache unless profiling demands it.

#### 66. Cache rendered pages or fragments
- **Status:** N/A
- **In plain words:**
  - *Problem:* Caching whole authenticated pages risks wrong/private HTML.
  - *Feels like:* N/A for personalized medical UI.
  - *Fix:* Skip full-page cache.
  - *Solves:* Correctness over fragile page cache.
- **Evidence:** Personalized authenticated UI.
- **Fix:** Skip full-page cache. Fragment-cache only anonymized marketing if added later.

#### 67. Warm caches for hot paths
- **Status:** Partial
- **In plain words:**
  - *Problem:* First user after expiry pays the full slow cost.
  - *Feels like:* Occasional cold Analytics morning.
  - *Fix:* Optional: warm popular therapist keys before clinic hours.
  - *Solves:* Fewer cold-start waits.
- **Evidence:** No warming job for daily analytics.
- **Fix:** Optional artisan command / schedule to warm per-active-therapist analytics keys before morning clinic hours.
- **Priority:** P3

#### 68. Add a service worker asset cache
- **Status:** N/A
- **In plain words:**
  - *Problem:* Service workers caching APIs risk stale PHI.
  - *Feels like:* Not appropriate for this app now.
  - *Fix:* Skip (or assets-only later, carefully).
  - *Solves:* Safety first.
- **Evidence:** PHI-heavy authenticated app.
- **Fix:** Skip unless you carefully cache only hashed static assets with no API data. Not recommended now.

---

### Database (69–84)

#### 69. Index frequently queried columns
- **Status:** Partial
- **In plain words:**
  - *Problem:* Missing indexes make common filters scan too much data.
  - *Feels like:* Lists/search get slower as data grows.
  - *Fix:* Add indexes from slow-query evidence.
  - *Solves:* Filters stay fast.
- **Evidence:** Migrations include indexes; analytics/exercise filters need EXPLAIN via slow-query log.
- **Fix:** From LogBull slow queries, add missing indexes on filter/sort columns (therapist_id + status + dates).
- **Priority:** P1 | **Manual QA:** EXPLAIN | **Files:** new migrations as needed

#### 70. Fix N+1 query patterns
- **Status:** Partial
- **In plain words:**
  - *Problem:* Loading a list then querying each row separately explodes work.
  - *Feels like:* Slow pages with many related cards.
  - *Fix:* Eager-load relations; fix unbounded loads first.
  - *Solves:* Far fewer database round-trips.
- **Evidence:** Widespread `with()`; bigger issue is unbounded hydration.
- **Fix:** Audit Livewire `getViewData()` without `with()`. Prefer fixing 80/52 first. Add `with()` anywhere loops touch relations (therapist.user, images, etc.).
- **Priority:** P1

#### 71. Select only needed columns
- **Status:** Partial
- **In plain words:**
  - *Problem:* Fetching every column when cards need a few wastes I/O.
  - *Feels like:* Heavier than necessary list loads.
  - *Fix:* Select only fields the UI shows.
  - *Solves:* Leaner queries.
- **Evidence:** Card lists often `SELECT *`.
- **Fix:** For exercise cards / patient list rows, `select()` only columns the presenter needs.
- **Priority:** P2 | **Files:** repositories feeding card UIs

#### 72. Add composite indexes for filters
- **Status:** Partial
- **In plain words:**
  - *Problem:* Multi-column filters need matching multi-column indexes.
  - *Feels like:* Filtered patient/payment lists slow under load.
  - *Fix:* Add composites matching real filters.
  - *Solves:* Filter+sort stays indexed.
- **Evidence:** Patient/payment search filters common.
- **Fix:** After slow-query review, add composites matching real WHERE+ORDER BY (e.g. `(therapist_id, status, created_at)`).
- **Priority:** P1

#### 73. Switch to cursor-based pagination
- **Status:** Pass
- **In plain words:**
  - *Problem:* Deep OFFSET pages get slower and slower.
  - *Feels like:* Page 50 of a list crawls.
  - *Fix:* Cursor pagination (already on patients/finance); use for exercises too.
  - *Solves:* Deep pages stay fast.
- **Evidence:** Physio patients + finance transactions use cursor pagination.
- **Fix:** Use the same pattern for exercise library and any new large lists (don’t introduce OFFSET-only deep pages).
- **Priority:** —

#### 74. Profile and fix slow queries
- **Status:** Pass (tooling) / ongoing
- **In plain words:**
  - *Problem:* You can’t fix what you can’t see.
  - *Feels like:* Mystery slowness.
  - *Fix:* Use slow-query log weekly; fix top offenders.
  - *Solves:* Targeted DB fixes.
- **Evidence:** `SLOW_QUERY_MS` → LogBull in AppServiceProvider.
- **Fix:** Weekly triage of LogBull slow queries → index or rewrite. No new tooling required before acting on top offenders.
- **Priority:** P1 (process)

#### 75. Cache repeated read queries ✅
- **Status:** Pass ✅ Resolved (Analytics)
- **In plain words:**
  - *Problem:* Asking the DB the same Analytics question repeatedly wasted capacity.
  - *Feels like:* Repeat visits were as slow as the first.
  - *Fix:* Cache repeated Analytics reads (done).
  - *Solves:* Repeat views are cheap.
- **Evidence:** Analysis `loadAnalytics()` / `getKeyInsight` repeated repo reads now hit Redis for the same therapist+range.
- **Resolved:** 2026-07-12 — See prompts 2 / 60 / 62.
- **Priority:** —

#### 76. Batch inserts and updates
- **Status:** Partial
- **In plain words:**
  - *Problem:* Writing rows one-by-one multiplies overhead.
  - *Feels like:* Bulk assign/notify feels stuck.
  - *Fix:* Batch inserts; chunk jobs for fan-out.
  - *Solves:* Bulk actions finish faster.
- **Evidence:** Seeders/batch OK; watch notification fan-out and bulk assigns.
- **Fix:** When assigning many exercises/notifications, use bulk insert / chunked jobs — never per-row notify in request.
- **Priority:** P2

#### 77. Add covering indexes for hot reads
- **Status:** Fail / Skip for now
- **In plain words:**
  - *Problem:* Covering indexes can help hot reads but cost writes — premature now.
  - *Feels like:* N/A until proven.
  - *Fix:* Only after EXPLAIN proves need.
  - *Solves:* Avoid unused index cost.
- **Evidence:** Premature without EXPLAIN proof.
- **Fix:** After 69/72, only add INCLUDE/covering indexes for proven hot index→heap lookups.
- **Priority:** P3

#### 78. Materialize expensive aggregation queries
- **Status:** Fail
- **In plain words:**
  - *Problem:* Heavy reports recomputed from raw rows every time.
  - *Feels like:* Analytics under load still expensive on cold cache.
  - *Fix:* Redis now; later optional daily rollup tables.
  - *Solves:* Reports stay light as clinics grow.
- **Evidence:** Analytics charts recompute from raw rows.
- **Fix:** Short term: Redis cache (60). Medium term: daily summary table / scheduled rollup per therapist for chart series.
- **Priority:** P1 | **Files:** Analytics domain + optional migration

#### 79. Use database connection pooling
- **Status:** Partial
- **In plain words:**
  - *Problem:* Too many DB connections under FPM+queues can hurt.
  - *Feels like:* Rare connection pressure at scale.
  - *Fix:* Tune pool; add PgBouncer if needed.
  - *Solves:* Stable DB under concurrency.
- **Evidence:** PHP-FPM + Postgres Docker; no PgBouncer.
- **Fix:** Add PgBouncer when connection count hurts under queue workers + FPM. Tune `DB_POOL` / max connections first.
- **Priority:** P3

#### 80. Avoid loading whole tables into memory
- **Status:** Partial ✅ (exercise grids done)
- **In plain words:**
  - *Problem:* Loading whole tables into PHP to filter is slow and memory-heavy.
  - *Feels like:* Exercises / inactive patients can spike memory and time.
  - *Fix:* Filter in SQL; paginate; stream exports.
  - *Solves:* Biggest database win left.
- **Evidence:** Exercise full `get()`; analytics inactive `get()` + PHP `filter`; other folder `get()`s.
- **Fix:** Push filters to SQL; paginate; use `lazyById` / cursors for exports. **Highest DB impact fix in the repo.**
- **Priority:** P0 | **Files:** `ExerciseRepository.php`, `AnalyticsRepository.php`, patient folder repos
- **Resolved (partial):** 2026-07-12 — Admin/Physio exercise card UIs paginate via SQL filters. Remaining: inactive-patients PHP filter + other full-table `get()`s.

#### 81. Denormalize critical read paths
- **Status:** Partial
- **In plain words:**
  - *Problem:* Too many joins on hot badges slows dashboards.
  - *Feels like:* Badge counts feel sticky.
  - *Fix:* Keep denormalized counters (storage, max patients) where they help.
  - *Solves:* Hot badges stay instant.
- **Evidence:** Storage counters / `max_patients` on profile — good pattern.
- **Fix:** Continue denormalized counters for hot badges; avoid new multi-join dashboards without cache/rollup.
- **Priority:** P2

#### 82. Route reads to a replica
- **Status:** N/A
- **In plain words:**
  - *Problem:* Read replicas help when reads starve writes — not needed yet.
  - *Feels like:* N/A on single primary.
  - *Fix:* Skip until read load justifies it.
  - *Solves:* —
- **Evidence:** Single primary.
- **Fix:** Skip until read load justifies replica.

#### 83. Partition or archive huge tables
- **Status:** N/A
- **In plain words:**
  - *Problem:* Unbounded tables eventually slow everything.
  - *Feels like:* Not urgent yet.
  - *Fix:* Archive noisy logs/notifications later if needed.
  - *Solves:* Future-proof growth.
- **Evidence:** Premature.
- **Fix:** Plan archive for `system_errors` / notifications if growth becomes an issue.

#### 84. Add database query timeouts
- **Status:** Partial
- **In plain words:**
  - *Problem:* One runaway query can stall the whole app.
  - *Feels like:* Rare total slowdown from one bad query.
  - *Fix:* Set statement timeouts (longer for export jobs).
  - *Solves:* Protects everyone from one stuck query.
- **Evidence:** App slow-log only; no Postgres `statement_timeout`.
- **Fix:** Set `statement_timeout` (e.g. 15–30s) on app role; longer for queue connection for exports.
- **Priority:** P2 | **Files:** Postgres init / `database.php` options

---

### Backend & runtime (85–94)

#### 85. Offload slow work to background jobs
- **Status:** Fail
- **In plain words:**
  - *Problem:* PDF/Excel/WhatsApp/mail run inside the click.
  - *Feels like:* Button hangs; page feels frozen; timeouts on big exports.
  - *Fix:* Queue the work; return “preparing…”; notify/download when ready.
  - *Solves:* Instant clicks; heavy work in the background.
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
- **In plain words:**
  - *Problem:* Building a huge PDF fully in the web request uses lots of memory.
  - *Feels like:* Exports risk timeouts even if they start.
  - *Fix:* Generate in a job; download from storage when done.
  - *Solves:* Exports don’t crush the web server.
- **Evidence:** DomPDF can stream but still CPU-bound in request.
- **Fix:** After queuing (85), stream/download from storage (R2) when job finishes — don’t build PDF in the web worker.
- **Priority:** P1

#### 87. Replace blocking I/O with async
- **Status:** Partial
- **In plain words:**
  - *Problem:* Blocking outside calls tie up web workers.
  - *Feels like:* Other users wait while one export/WhatsApp runs.
  - *Fix:* Same as #85 — queue workers own slow I/O.
  - *Solves:* Higher concurrency.
- **Evidence:** Laravel queue worker is the async model.
- **Fix:** Same as 85 — move Twilio/R2/PDF off FPM workers onto `queue:work`.
- **Priority:** P0

#### 88. Reduce serverless cold starts
- **Status:** N/A
- **In plain words:**
  - *Problem:* Serverless cold starts don’t apply to PHP-FPM here.
  - *Feels like:* N/A.
  - *Fix:* None.
  - *Solves:* —
- **Evidence:** Long-running PHP-FPM.
- **Fix:** None.

#### 89. Profile and optimize hot paths
- **Status:** Partial
- **In plain words:**
  - *Problem:* Optimizing blindly wastes time.
  - *Feels like:* Guessing at slowness.
  - *Fix:* Use LogBull slow queries + local profiling on hot pages.
  - *Solves:* Fix the real hotspots.
- **Evidence:** LogBull + slow queries; no APM flamegraphs.
- **Fix:** Use slow-query triage + optional Laravel Debugbar locally on Analysis/Exercises. Add APM later if needed.
- **Priority:** P2

#### 90. Pool and reuse expensive resources
- **Status:** Pass
- **In plain words:**
  - *Problem:* Recreating DB/Redis clients every request would be wasteful.
  - *Feels like:* Already pooled.
  - *Fix:* None (PgBouncer later if needed).
  - *Solves:* Low per-request overhead.
- **Evidence:** Redis/DB pooling defaults.
- **Fix:** None beyond PgBouncer (79) if needed.

#### 91. Add a circuit breaker for slow deps
- **Status:** Fail
- **In plain words:**
  - *Problem:* When WhatsApp/storage is down, piled requests can drag the app.
  - *Feels like:* Activation/export freezes the flow.
  - *Fix:* Timeouts + short-circuit failures; show a friendly error.
  - *Solves:* One bad dependency doesn’t sink the page.
- **Evidence:** Twilio/R2 failures can stall activation/export UX.
- **Fix:** Timeouts + consecutive-failure short-circuit (cache flag) for WhatsApp; show Filament error without blocking unrelated page render. Queue isolation helps (85).
- **Priority:** P1 | **Files:** `WhatsAppChannel.php`, Storage client

#### 92. Rate-limit to protect under load
- **Status:** Partial
- **In plain words:**
  - *Problem:* Bursts of exports or activation spam can overwhelm the server.
  - *Feels like:* Everyone slows during abuse or accidental loops.
  - *Fix:* Rate-limit expensive actions.
  - *Solves:* Protects the clinic under spikes.
- **Evidence:** UploadGuard + portal activation limits exist.
- **Fix:** Rate-limit export endpoints and activation resend; throttle expensive Analytics filter spam per user.
- **Priority:** P2

#### 93. Compress and cache server templates
- **Status:** Partial
- **In plain words:**
  - *Problem:* Recompiling views/config every request is wasteful.
  - *Feels like:* Slightly slower production if caches aren’t built.
  - *Fix:* Run config/route/view/event cache on deploy.
  - *Solves:* Production stays lean.
- **Evidence:** Blade compiles; ensure `view:cache` / `config:cache` in deploy.
- **Fix:** Document deploy recipe: `config:cache`, `route:cache`, `view:cache`, `event:cache`.
- **Priority:** P2

#### 94. Gracefully degrade non-critical features
- **Status:** Partial
- **In plain words:**
  - *Problem:* Optional features (charts, WhatsApp) shouldn’t break the core screen.
  - *Feels like:* CDN/chart failure blanks a whole page.
  - *Fix:* Empty states + soft-fail WhatsApp on create.
  - *Solves:* Core workflow survives side-feature failure.
- **Evidence:** Chart empty states good; CDN failure can blank charts.
- **Fix:** After self-hosting charts, catch init errors and show empty-state. Never let WhatsApp failure fail patient create — already partially handled; keep that pattern.
- **Priority:** P1

---

### Measurement & budgets (95–100)

#### 95. Add real-user performance monitoring
- **Status:** Fail
- **In plain words:**
  - *Problem:* Lab tests miss what real therapists on real phones experience.
  - *Feels like:* You only hear about slowness from complaints.
  - *Fix:* Light real-user vitals into logging.
  - *Solves:* See real slow pages.
- **Evidence:** No web-vitals / RUM pipeline.
- **Fix:** Lightweight web-vitals beacon → LogBull or existing logging (LCP/CLS/INP/TTFB) on panel layouts. Segment by route name.
- **Priority:** P2

#### 96. Run Lighthouse and fix top issues
- **Status:** Fail
- **In plain words:**
  - *Problem:* Automated audits catch concrete front-end issues fast.
  - *Feels like:* Unknown paint/blocking problems.
  - *Fix:* Run Lighthouse on key pages; fix top hits.
  - *Solves:* Clear before/after improvements.
- **Evidence:** Not run / not in CI.
- **Fix:** Lighthouse (auth-aware or public login + one static shell) on Analysis, Exercises, Dashboard. Fix top opportunities (likely CDN, render-blocking CSS).
- **Priority:** P2 | **Manual QA**

#### 97. Reduce Largest Contentful Paint
- **Status:** Partial
- **In plain words:**
  - *Problem:* Slow main content makes the app feel slow to load.
  - *Feels like:* Long wait for the “real” content.
  - *Fix:* Cached KPIs, no CDN charts, skeletons.
  - *Solves:* Main content appears sooner.
- **Evidence:** Inferred: CDN + heavy server work hurt LCP.
- **Fix:** Fast cached KPIs (60), no sync CDN (33), skeletons (14). Re-measure after P0.
- **Priority:** P1 | **Manual QA**

#### 98. Reduce Cumulative Layout Shift
- **Status:** Partial
- **In plain words:**
  - *Problem:* Layout jumping causes mis-clicks and a cheap feel.
  - *Feels like:* Page shoves content around while loading.
  - *Fix:* Reserve space; stabilize images/fonts.
  - *Solves:* Visually stable screens.
- **Evidence:** Charts partially reserved; images/skeletons uneven.
- **Fix:** Prompts 14, 23, 29. Reserve chart boxes before data arrives.
- **Priority:** P1 | **Manual QA**

#### 99. Improve Interaction to Next Paint
- **Status:** Partial
- **In plain words:**
  - *Problem:* Slow response to taps feels unresponsive.
  - *Feels like:* Click → pause → reaction.
  - *Fix:* Lighter charts, pagination, queued exports, fewer morphs.
  - *Solves:* Clicks feel instant.
- **Evidence:** Chart init + large Livewire morphs.
- **Fix:** Prompts 1, 5, 11, 13, 85. Debounced search already helps typing INP.
- **Priority:** P1 | **Manual QA**

#### 100. Set a performance budget in CI
- **Status:** Fail
- **In plain words:**
  - *Problem:* Without a budget, speed quietly erodes as features pile up.
  - *Feels like:* App gets heavier release after release.
  - *Fix:* CI fails (or warns) when bundles exceed a size budget.
  - *Solves:* Regressions caught before ship.
- **Evidence:** No bundle size / Lighthouse budget gate.
- **Fix:** CI check: Vite asset total size cap for `charts` + `appointments-calendar` entries; fail PR if over budget. Optional Lighthouse CI later.
- **Priority:** P2 | **Files:** CI workflow, `vite.config.js`

---

## Prioritized fix backlog (execute in order)

| Epic | Prompts | Concrete work | Effort | Priority | Progress |
|------|---------|---------------|--------|----------|----------|
| Exercise library pagination | 5, 52, 71, 80 | Paginate repo + UI; trim columns | L | **P0** | ✅ #5 grids + JSON; 52/80 partial |
| Queue heavy IO | 85–87, 86, 53 | Jobs for PDF/Excel/WhatsApp/mail | M | **P0** | Open |
| Kill CDNs / bundle Chart.js | 22, 33, 36, 40, 42, 46 | Vite Chart.js; remove Tabler | M | **P0** | Apex removed ✅; CDN still open |
| Analytics cache + SQL bounds | 2, 60, 62, 64, 75, 78, 80 | Cache payloads; SQL filter inactive list | M | **P0** | ✅ Cache; SQL bound open |
| Lazy charts + wire:ignore | 1, 13, 19, 20, 50 | IntersectionObserver / deferred import | M | **P1** | ✅ wire:ignore; lazy load open |
| Loading UX | 14, 18, 21, 23 | table-overlay + busy-button gaps | M | **P1** | Open |
| Resilience | 91, 92, 94 | Timeouts, circuit, rate limits | S–M | **P1** | Open |
| Deps cleanup | 37, 43 | Apex xor Chart.js | S | **P1** | ✅ |
| Observability | 74, 89, 95–100 | RUM + Lighthouse + CI budget | M | **P2** | Open |
| Postgres hardening | 69, 72, 84, 79 | Indexes from slow log; statement_timeout | M | **P2–P3** | Open |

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
