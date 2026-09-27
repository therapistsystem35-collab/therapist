# Physio Panel — Full Performance & Optimization Audit

**Date:** 2026-09-01  
**Scope:** Therapist Filament panel (`/physio-dashboard`), physio Livewire pages, shared assets, backend services, database, exports, auth middleware, and deployment/nginx caching.  
**Method:** Static codebase analysis + prior recon (`docs/najdi/audits/physio-panel-perf-recon-2026-08-02.md`). No production profiling in this pass.

**Priority legend:** 🔴 Critical · 🟠 High · 🟡 Medium · 🟢 Low · ✅ Already good — do not regress

---

## Executive summary

The Physio panel is a **server-rendered Livewire + Filament SPA** with a custom LaralCN shell. It is materially heavier than the Patient panel because:

1. **~440KB+ CSS and ~50KB+ global JS** load on every physio page regardless of route.
2. **Appointments** adds a **~516KB synchronous calendar bundle** at page top.
3. Several list pages run **uncached COUNT queries** or **per-row N+1** on every render/filter.
4. **All 9 PDF exports** run **synchronous DomPDF** on the HTTP worker.
5. ~~**Analytics** can fire **11 subscription-plan DB lookups** per filter apply when feature gates are checked repeatedly.~~ **Fixed (C4)** — subscription lookup memoized per request in `FeatureAccessService`.

Conversely, the team has already implemented strong patterns in several areas: **cursor pagination**, **Redis-backed dashboard/appointment stat caches**, **Pattern B1 exercises JSON island**, **Alpine draft modals (Pattern A)**, **Chart.js lazy load on Analysis**, **SPA mode**, and **correct no-store headers** for sensitive HTML.

This document lists every actionable issue with: what happens today, optimization status, recommended change, priority, and expected impact. Items marked ✅ should **not** be changed unless requirements shift.

---

## Panel architecture (baseline)

| Item | Value |
|------|--------|
| Provider | `app/Providers/Filament/PhysioPanelProvider.php` |
| Path | `physio-dashboard` |
| Navigation | SPA enabled (`->spa()`) |
| Pages | 22 custom Filament pages (no Filament Resources) |
| Global styles | `resources/views/filament/physio/styles.blade.php` |
| Global scripts | `resources/views/filament/physio/panel-scripts.blade.php` |
| API prefix | `/physio-api/*` (exercises JSON, etc.) |
| Middleware | `EnsureUserIsPhysioTherapist`, subscription lockout, `PreventSensitiveResponseCaching` |

---

## ✅ Already working well — do NOT change

These are intentional, correct, or high-ROI optimizations already in place. Changing them risks regressions without measurable gain.

### 1. SPA navigation (`->spa()`)

**What happens:** Filament wires Livewire Navigate; page transitions avoid full document reloads.  
**Status:** ✅ Optimized.  
**Action:** Keep. Do not disable SPA to “fix” caching — HTML must stay `no-store` for PHI.

### 2. Sensitive response caching (`PreventSensitiveResponseCaching`)

**What happens:** Physio HTML and `/physio-api` responses get `Cache-Control: no-store` (and auth `noindex` where applicable).  
**Status:** ✅ Correct for medical data.  
**Action:** Keep. Static assets (`/css`, `/js`, `/build`, fonts, images) are cached at nginx — that split is correct.

### 3. Cursor pagination (Patients list, Income statement)

**What happens:** Large lists use cursor pagination instead of offset `LIMIT/OFFSET` on deep pages.  
**Status:** ✅ Optimized for scale.  
**Action:** Keep. Extend this pattern to any new large tables.

### 4. Dashboard & appointment stat caches

**What happens:** `Dashboard.php` and `Appointments.php` use `cache()->remember()` (Redis) for expensive counts with short TTLs (~30–120s).  
**Status:** ✅ Good pattern.  
**Action:** Keep TTLs; invalidate on writes where events already exist.

### 5. Exercises page — Pattern B1 JSON island

**What happens:** `physio-api/exercises` serves JSON; table is `wire:ignore` with client-side filtering — avoids full Livewire morph on every keystroke.  
**Status:** ✅ Strong UX/perf pattern.  
**Action:** Keep; use as template for other heavy tables.

### 6. Alpine + Livewire modal drafts (Pattern A)

**What happens:** Settings location modal, form modals use instant Alpine open + `saveFromClient` — no slow `$wire.openModal().then()` round-trip before UI appears.  
**Status:** ✅ Optimized perceived performance.  
**Action:** Migrate any remaining anti-Pattern-A modals to this style only when touched.

### 7. Appointment range queries — eager loading

**What happens:** `getForRange()` eager-loads relationships needed by the calendar.  
**Status:** ✅ Avoids N+1 on calendar fetch.  
**Action:** Keep; verify new calendar fields add `with()` at source.

### 8. Analysis — Chart.js lazy load

**What happens:** Chart script and canvas work deferred via IntersectionObserver / idle callbacks.  
**Status:** ✅ Good.  
**Action:** Keep. `data-navigate-once` on Chart.js is done (B6 ✅).

### 9. nginx long-cache for static assets

**What happens:** Production nginx sets long `Cache-Control` on `/css/`, `/js/`, `/build/assets/`, fonts, images; PHP views use `?v=filemtime` busting.  
**Status:** ✅ CDN-ready (ASSET_URL prepare-only).  
**Action:** Keep; enable `ASSET_URL` when CDN goes live.

### 10. Subscription lockout middleware

**What happens:** Expired therapists blocked before page logic runs.  
**Status:** ✅ Correct security/perf (fail fast).  
**Action:** Keep.

---

## Findings by area

### A. Frontend — global assets & bundle size

#### A1. Global CSS overload on every physio page 🔴

| | |
|---|---|
| **What happens** | `styles.blade.php` links **all** major Physio CSS on every page: Vite `app.css` (~220KB), `patientCaseDetail.css` (~69KB), `form-modal.css` (~64KB), `dashboard.css`, settings, templates, etc. Total Physio CSS tree ~800KB on disk; **~440KB+ parsed per navigation** even on Dashboard or Settings. |
| **Optimized?** | ❌ No — largest single perf win available. |
| **Change** | Split into **route-scoped stacks**: base shell (typography, layout, tm-components) + per-page `@push('styles')` or Filament `$this->getCss()` / conditional `@include` in layout by route name. Priority unload: `patientCaseDetail.css`, `template-details.css`, `form-modal.css` off non-case/non-template routes. |
| **Priority** | 🔴 Critical |
| **Impact** | **−300–400KB CSS** on most pages; faster first paint, less style recalc, better mobile. |

**Files:** `resources/views/filament/physio/styles.blade.php`, `public/css/filament/Physio/**`

---

#### A2. Global JS: `exercises.js` + `modal-draft.js` on all pages 🟠 — done ✅

| | |
|---|---|
| **What happens** | `panel-scripts.blade.php` loads `exercises.js` (~36KB) and `modal-draft.js` (~16KB) globally. Only Exercises and modal-heavy pages need them. |
| **Optimized?** | ✅ Done — scoped to consuming pages via `@include` partials (`exercises-js.blade.php`, `modal-draft-js.blade.php`) with `@pushOnce` + `data-navigate-once`. |
| **Change** | Load via `@push('scripts')` on pages that use exercise picker or Pattern-A modals; or dynamic `import()` from a thin 2KB loader. |
| **Priority** | 🟠 High |
| **Impact** | **−50KB JS parse/compile** on ~18/22 pages. |

**Files:** `resources/views/filament/physio/panel-scripts.blade.php`

---

#### A3. Appointments calendar bundle — 516KB synchronous 🔴

| | |
|---|---|
| **What happens** | `appointments-calendar.bundle.js` (~516KB) loaded synchronously at top of Appointments view on every visit to that page. |
| **Optimized?** | ❌ No — blocks parsing; heavy for mobile. |
| **Change** | `defer` or `type="module"` + dynamic import after skeleton; split vendor (FullCalendar) chunk; consider `data-navigate-once` so SPA revisits do not re-fetch. Show toolbar/calendar skeleton immediately (Alpine shell). |
| **Priority** | 🔴 Critical (Appointments page only) |
| **Impact** | **TTI −1–3s** on mid devices; smoother SPA return visits. |

**Files:** `resources/views/filament/physio/pages/appointments.blade.php`, `public/js/filament/physio/appointments-calendar.bundle.js`

---

#### A4. `pain_image.png` — 313KB PNG, no WebP/lazy 🟡

| | |
|---|---|
| **What happens** | Case detail pain body map uses `public/Images/pain_image.png` (320KB) inline without `loading="lazy"` or modern format. |
| **Optimized?** | ❌ No |
| **Change** | Serve WebP/AVIF with PNG fallback; `loading="lazy"` if below fold; consider SVG hotspots for accessibility + size. |
| **Priority** | 🟡 Medium |
| **Impact** | **−250KB+** on case detail LCP when image in viewport. |

---

#### A5. Vite `app.css` in physio shell 🟡

| | |
|---|---|
| **What happens** | Full Tailwind/Vite bundle linked in physio `styles.blade.php` alongside scoped Filament CSS — potential duplication with Filament’s own theme CSS. |
| **Optimized?** | ⚠️ Partially — may be required for tm-* tokens. |
| **Change** | Audit purged physio-only CSS entry in Vite; avoid loading marketing/public utilities in panel. |
| **Priority** | 🟡 Medium |
| **Impact** | **−50–150KB** if deduplicated safely. |

---

### B. Frontend — Livewire rendering & UX

#### B1. Case session panel mounted when no session selected 🟠

| | |
|---|---|
| **What happens** | `PatientCaseDetail` embeds `CaseSessionPanel` Livewire even when `$selectedSessionId === null`; panel loads all session exercises on mount. |
| **Optimized?** | ❌ No |
| **Change** | `@if($selectedSessionId)` around Livewire mount, or lazy-mount on first session click via `wire:init` / dynamic component. |
| **Priority** | 🟠 High |
| **Impact** | **−1 Livewire component + queries** on case detail load; faster case page. |

**Files:** `app/Filament/Physio/Patients/Pages/PatientCaseDetail.php`, `resources/views/filament/physio/patients/cases/detail.blade.php`

---

#### B2. Medical history — unbounded row render 🟠

| | |
|---|---|
| **What happens** | Medical history renders all rehab/surgical/history rows without pagination or virtualization. |
| **Optimized?** | ❌ No for large charts |
| **Change** | Section pagination, collapsible accordions with lazy `wire:init`, or “load more” per section. |
| **Priority** | 🟠 High (grows with patient data) |
| **Impact** | Smaller DOM, faster morph on case pages with long histories. |

---

#### B3. No skeleton placeholders on Analytics / Income 🟡

| | |
|---|---|
| **What happens** | Heavy pages show empty chart/table until Livewire mount completes. |
| **Optimized?** | ❌ Perceived perf gap |
| **Change** | Reuse `tm-skeleton` / stat card placeholders (see loading pattern rule) during `wire:loading` or initial mount. |
| **Priority** | 🟡 Medium (UX) |
| **Impact** | Better perceived speed; no server cost reduction. |

---

#### B4. Appointment status changes — no optimistic UI 🟢

| | |
|---|---|
| **What happens** | Complete/cancel/no-show waits for full round-trip before calendar color updates. |
| **Optimized?** | ⚠️ Functional, not snappy |
| **Change** | Optimistic event color in calendar JS + rollback on error. |
| **Priority** | 🟢 Low |
| **Impact** | Snappier calendar UX only. |

---

#### B5. Stale `livewire:navigated` listener on Appointments 🟡 — done ✅

| | |
|---|---|
| **What happens** | Calendar init may register document listeners that persist after SPA navigate away — duplicate handlers on return. |
| **Optimized?** | ✅ Done — `livewire:navigating` teardown, `window.__physioCalendarInit` guard, install-generation guards, `data-navigate-once` on calendar bundle. |
| **Change** | `livewire:navigating` teardown; init guard `window.__physioCalendarInit`; use `data-navigate-once` on bundle script. |
| **Priority** | 🟡 Medium |
| **Impact** | Prevents duplicate fetches/listeners on repeat visits. |

---

#### B6. Chart.js missing `data-navigate-once` 🟡 — done ✅

| | |
|---|---|
| **What happens** | Analysis may re-inject Chart.js script on SPA navigation. |
| **Optimized?** | ✅ Done — `chart-js-script` component and Analysis `ensureChartJs()` fallback both set `data-navigate-once`. |
| **Change** | Add `data-navigate-once` to Chart script tag (Livewire Navigate convention). |
| **Priority** | 🟡 Medium |
| **Impact** | Avoid redundant script load on Analysis revisits. |

---

### C. Backend — database & application layer

#### C1. Templates list — per-row N+1 🔴

| | |
|---|---|
| **What happens** | Each template row calls `isActiveForTherapist()` / `canHardDelete()` → extra queries per row. |
| **Optimized?** | ❌ No |
| **Change** | Preload active template IDs + deletable IDs in one/two queries in `getViewData()` or repository; pass maps to Blade. |
| **Priority** | 🔴 Critical |
| **Impact** | **O(n) queries → O(1)** on templates page; scales with template count. |

**Files:** `app/Filament/Physio/Templates/Pages/TemplatesList.php` (and related template models)

---

#### C2. Patients list — uncached COUNTs per render 🟠

| | |
|---|---|
| **What happens** | Caseload total and filtered total COUNT run on each Livewire render/filter change without cache. |
| **Optimized?** | ❌ No |
| **Change** | Short TTL cache keyed by `therapist_id + filter hash`; bust on patient create/archive. |
| **Priority** | 🟠 High |
| **Impact** | **−2 COUNT queries** per interaction on busy practices. |

---

#### C3. Exercises API — five stat COUNTs every request 🟠

| | |
|---|---|
| **What happens** | `physio-api/exercises` runs 5 aggregate COUNTs on each page load and filter change. |
| **Optimized?** | ❌ No |
| **Change** | Single query with conditional aggregates, or cache stats 30–60s per therapist; return stats only when tab visible. |
| **Priority** | 🟠 High |
| **Impact** | **−4 DB round-trips** per exercises interaction. |

---

#### C4. Analytics — 11× subscription plan lookups per `loadAnalytics()` 🔴 — done ✅

| | |
|---|---|
| **What happens** | `FeatureAccessService::hasAnalyticsMetric()` called per metric; each may call `findLatestPlanSubscriptionForTherapist()` without request-level memoization. |
| **Optimized?** | ✅ Done — per-therapist subscription lookup memoized in `FeatureAccessService::resolveSubscription()` (request-scoped service instance); plan features still read from `Cache::remember` each call. |
| **Change** | Memoize resolved catalog plan on service (request singleton) or pass one `PlanFeatures` object into `loadAnalytics()`. |
| **Priority** | 🔴 Critical |
| **Impact** | **−10 DB queries** per Apply click on Analysis. |

**Files:** `app/Filament/Physio/Pages/Analysis.php`, `app/Domains/Subscriptions/Services/FeatureAccessService.php`

---

#### C5. All Physio PDF exports — synchronous DomPDF 🟠

| | |
|---|---|
| **What happens** | `PhysioExportController` (9 routes) renders PDF on HTTP request — blocks PHP-FPM worker, risk timeout on large datasets. |
| **Optimized?** | ❌ No |
| **Change** | Queue export job → store on disk/S3 → notify download link (Filament notification + signed URL). |
| **Priority** | 🟠 High |
| **Impact** | **Non-blocking UI**; better worker utilization; fewer 504s under load. |

---

#### C6. AI assistant — 60s blocking worker 🟠

| | |
|---|---|
| **What happens** | `send()` holds PHP worker up to 60s per message; no circuit breaker. |
| **Optimized?** | ❌ For concurrency |
| **Change** | Queue LLM call + polling/SSE stream; rate limit per therapist; timeout UI. |
| **Priority** | 🟠 High (ops) |
| **Impact** | Frees workers; improves stability when AI is slow. |

---

#### C7. `RecordUserLastSeen` — duplicate middleware execution 🟢

| | |
|---|---|
| **What happens** | Last-seen may update on every Livewire sub-request if middleware runs on all physio routes. |
| **Optimized?** | ⚠️ Verify |
| **Change** | Throttle updates (e.g. once per 60s per user in cache); skip on AJAX/Livewire poll-only requests if redundant. |
| **Priority** | 🟢 Low |
| **Impact** | Fewer writes to `users` table. |

---

### D. Network, CDN & caching

#### D1. Physio HTML correctly uncached ✅

See “Already working well” #2.

#### D2. Static assets — long cache + filemtime busting ✅

See #9. When enabling CDN, set `ASSET_URL` in production `.env` only.

#### D3. No HTTP/2 push or prefetch for critical physio chunks 🟢

| | |
|---|---|
| **What happens** | No `<link rel="modulepreload">` for calendar or Chart.js. |
| **Optimized?** | Neutral |
| **Change** | After route-scoped JS, add `modulepreload` for Appointments entry only on that route. |
| **Priority** | 🟢 Low |
| **Impact** | Marginal LCP improvement on Appointments. |

---

### E. Authentication & middleware

#### E1. Role + subscription gates ✅

Therapist role and subscription middleware run before page logic — correct fail-fast pattern.

#### E2. Livewire requests repeat full middleware stack ⚠️

| | |
|---|---|
| **What happens** | Every Livewire action re-runs auth, subscription, last-seen middleware (by design). |
| **Optimized?** | Acceptable |
| **Change** | Only optimize if profiling shows middleware as hot path; prefer throttling last-seen (C7). |
| **Priority** | 🟢 Low |

---

### F. Images & media uploads

#### F1. Patient/case uploads — verify intervention/image caching 🟡

| | |
|---|---|
| **What happens** | Thumbnails may be generated on the fly depending on implementation. |
| **Optimized?** | Audit per upload handler |
| **Change** | Generate thumbnails on upload; serve via nginx cached paths; lazy-load galleries in case detail. |
| **Priority** | 🟡 Medium |
| **Impact** | Faster case media sections. |

---

## Priority roadmap

### Phase 1 — Quick wins (1–3 days)

1. **A1** — Route-scope global CSS (unload case/template/modal CSS off unrelated pages).
2. **C1** — Fix Templates list N+1.
3. **C4** — Memoize subscription plan in Analytics feature checks. — done ✅
4. **A2** — Defer global `exercises.js` / `modal-draft.js` to consuming pages. — done ✅
5. **B6** — `data-navigate-once` on Chart.js (and calendar bundle). — done ✅ *(calendar `data-navigate-once` + listener teardown: B5 ✅)*

### Phase 2 — High impact (1–2 weeks)

6. **A3** — Defer/lazy-load appointments calendar bundle + skeleton.
7. **C2** — Cache Patients list COUNTs.
8. **C3** — Consolidate/cache exercises stat COUNTs.
9. **B1** — Lazy-mount CaseSessionPanel.
10. **C5** — Queue PDF exports.

### Phase 3 — Polish & scale

11. **B2** — Medical history pagination/virtualization.
12. **A4** — WebP + lazy pain image.
13. **B3** — Skeleton loaders on Analytics/Income.
14. **C6** — Queue AI assistant responses.
15. **A5** — Physio-specific Vite CSS entry audit.

---

## Measurement checklist (post-implementation)

Run before/after on staging with Chrome DevTools + Laravel Debugbar (or Telescope):

| Metric | Pages to test |
|--------|----------------|
| Transfer size (CSS/JS) | Dashboard, Settings, Patients, Case detail, Appointments, Analysis |
| Livewire request count per action | Templates filter, Patients search, Analysis Apply |
| DB queries per request | Same as above + exercises API |
| LCP / TTI | Appointments, Case detail |
| PHP worker occupancy | PDF export, AI send |

---

## Related documents

- `docs/najdi/audits/physio-panel-perf-recon-2026-08-02.md` — detailed recon (Aug 2026)
- `docs/[08] Sweid/[16] Public Pages/[01] public-pages-cdn-seo-performance-audit.md` — public site CDN/cache (nginx, ASSET_URL)
- `.cursor/rules/theralink-form-modal-pattern.mdc` — Pattern A modals
- `.cursor/rules/theralink-loading-pattern.mdc` — loading UI standards

---

## File index (primary touchpoints)

| Area | Path |
|------|------|
| Panel provider | `app/Providers/Filament/PhysioPanelProvider.php` |
| Global CSS | `resources/views/filament/physio/styles.blade.php` |
| Global JS | `resources/views/filament/physio/panel-scripts.blade.php` |
| Appointments | `app/Filament/Physio/Pages/Appointments.php`, `pages/appointments.blade.php` |
| Analysis | `app/Filament/Physio/Pages/Analysis.php` |
| Patients | `app/Filament/Physio/Patients/Pages/PatientsList.php` |
| Case detail | `app/Filament/Physio/Patients/Pages/PatientCaseDetail.php` |
| Templates | `app/Filament/Physio/Templates/Pages/TemplatesList.php` |
| Exercises API | Routes/controllers under `physio-api` |
| Exports | `app/Http/Controllers/Physio/PhysioExportController.php` |
| Cache middleware | `app/Http/Middleware/PreventSensitiveResponseCaching.php` |
| nginx cache | `docker/nginx/production.conf` |

---

*End of audit. Implement Phase 1 first for the best effort-to-impact ratio.*
