# Task 14 Recon — Eliminate Page-Load Flash (All Panels)

**Scope:** Admin, Physio, Patient panels — hard refresh vs SPA navigation flash.  
**Branch:** `dev`  
**Date:** 2026-07-15  
**Mode:** Phase 1 recon only (no code changes).  
**App:** `http://localhost:8080` (demo accounts: `admin@example.com` / `physio@example.com` / `patient1@example.com`, password `password`)

---

## Verdict (read this first)

| Question | Answer |
|---|---|
| Hard refresh only? | **No** |
| SPA navigation only? | **No** |
| Both? | **Yes — both modes flash**, with **different mechanisms** |
| Same root cause on all three panels? | **Shared primary cause (CSS timing), different SPA surface** |

**Primary cause (all panels):** page-specific CSS is mostly loaded via `<link rel="stylesheet">` **inside the Livewire page body**, not in `<head>`. Body stylesheets are **not render-blocking**. First paint shows unstyled / half-styled markup (including oversized SVGs that have no intrinsic size).

**Secondary cause (Admin + Physio only):** both panels use Filament `->spa()`. On `wire:navigate`, Livewire morphs HTML first, then injects newly discovered stylesheets. That window produces the same FOUC even when the CSS file eventually lives in `<head>` via `@push('styles')` (Notifications).

**Patient panel difference:** `PatientPanelProvider` does **not** call `->spa()`. Every sidebar click is a full document load. Flash is the hard-refresh / body-CSS path only — there is no SPA stylesheet-injection path.

**Notifications oversized bell** is a *symptom* of the CSS-timing bug amplifed by `<x-ui.icon>` (SVG with `viewBox` only — no `width`/`height`). Size depends entirely on `.notif-empty__icon` in `notifications.css`. Until that rule applies, the browser paints a huge raw SVG.

**CSP / Task 11:** not the blocker. `style-src` allows `'self'` + `'unsafe-inline'`. Local env has `CSP_REPORT_ONLY=false` (enforcing), but stylesheets from `/css/...` are allowed. No evidence CSP delays stylesheet application.

**DOMContentLoaded / SPA chart-style init:** real on a **subset** of interactive pages, but **not** the primary “every page” flash. Orphan `public/js/filament/filament/notifications.js` is **not referenced** by the shared Notifications view.

---

## 1a. Hard refresh vs SPA navigation

### Panel SPA configuration

| Panel | Path | `->spa()` |
|---|---|---|
| Admin | `/admin-dashboard` | **Yes** (`AdminPanelProvider`) |
| Physio | `/physio-dashboard` | **Yes** (`PhysioPanelProvider`) |
| Patient | `/patient-dashboard` | **No** |

### Methodology

1. **HTML instrumentation** — authenticated `Request::create` through the HTTP kernel; count `<link rel="stylesheet">` in `<head>` vs `<body>` and list page CSS paths.
2. **Browser network (Admin Patients hard refresh)** — document request at `T`, page CSS (`patients.css`, `patientCaseDetail.css`) at `T+~700ms`. Confirms non-blocking body CSS load after HTML starts.
3. **Browser SPA nav** — Admin Dashboard → Patients via page search (`wire:navigate` → `POST /livewire/update`). Settled UI correct after morph; stylesheet requests often absent when CSS already cached from prior visit (FOUC is then “link-not-yet-in-document”, not “download latency”).
4. **Visual mid-FOUC capture** — automation waits for load/settled paint, so oversized-icon frames were not reliably screenshot-frozen. Classification below combines network/HTML evidence with the known SVG sizing contract.

Flash columns: **Y** = flash expected/observed from evidence; **N** = not expected; **n/a** = Patient has no SPA.

### Per-page table

| Panel | Page | URL | Page CSS location | Hard refresh flash | SPA nav flash | Notes |
|---|---|---|---|---|---|---|
| Admin | Notifications | `/admin-dashboard/notifications` | **HEAD** (`@push('styles')`) | **Mild / low** | **Y** | Head CSS helps full load; SPA still injects CSS after morph. Oversized empty-state bell when CSS not applied. |
| Admin | Patients (list) | `/admin-dashboard/patients` | **BODY** (5 links) | **Y** | **Y** | Network: page CSS ~700ms after document on hard refresh. |
| Admin | Dashboard | `/admin-dashboard` | Head panel CSS only (no page body links) | **Low** | **Low** | Relies on `admin.styles` hook in head; less page-specific FOUC. |
| Admin | Analytics | `/admin-dashboard/analytics` | **BODY** (`analytics.css`) | **Y** | **Y** | Charts already use `@script` + `$wire.on('admin-analytics-updated')` (good SPA pattern). FOUC still from body CSS. |
| Admin | Settings | `/admin-dashboard/settings` | **BODY** (3 links) | **Y** | **Y** | |
| Physio | Notifications | `/physio-dashboard/notifications` | **HEAD** (`@push('styles')` + physio extra) | **Mild / low** | **Y** | Same shared view as Admin. |
| Physio | Patients (list) | `/physio-dashboard/patients` | **BODY** (5 links) | **Y** | **Y** | Also loads `patients.js` with `DOMContentLoaded` (init bug, not primary FOUC). |
| Physio | Dashboard | `/physio-dashboard` | Head panel CSS only | **Low** | **Low** | |
| Physio | Appointments | `/physio-dashboard/appointments` | **BODY** (3 links) | **Y** | **Y** | `@script` + `livewire:navigated` for calendar; body CSS FOUC separate. |
| Physio | Analysis | `/physio-dashboard/analysis` | **BODY** (2 links) | **Y** | **Y** | `@script` + `livewire:navigated` for charts; body CSS FOUC separate. |
| Patient | Notifications | `/patient-dashboard/notifications` | **HEAD** (`@push('styles')`) | **Mild / low** | **n/a** | No SPA. Full reload each nav. |
| Patient | Home (Reports) | `/patient-dashboard` | **BODY** (`reports.css`) | **Y** | **n/a** | |
| Patient | Profile | `/patient-dashboard/profile` | **BODY** (2 links) | **Y** | **n/a** | |

**Summary of 1a:** flash is **not SPA-only**. Treating it as chart-style `@script`/`$wire.on` alone would miss the dominant CSS-placement bug and under-fix Patient (no SPA).

---

## 1b. SPA-init / `DOMContentLoaded` audit

### Shared chrome (explains “every page” chrome, not page body FOUC)

| Asset | Role | SPA notes |
|---|---|---|
| `filament/{admin,physio,patient}/styles.blade.php` via `STYLES_AFTER` | Panel chrome CSS in **head** | Present on every full load; persists across SPA |
| `filament/shared/loading-body` + `loading-scripts` | Nav progress / action loading | Admin + Physio; `data-navigate-once` on loading JS |
| `resources/views/vendor/filament-panels/components/layout/base.blade.php` | Dark-mode `livewire:navigated` listener | Correct for theme; not FOUC source |
| `public/js/shared/lebanon-phone-input.js` | `DOMContentLoaded` **and** `livewire:navigated` + morph hooks | Already SPA-aware |

### `@push('styles')` (correct head placement) — only 2 views found

- `resources/views/filament/shared/pages/notifications.blade.php`
- `resources/views/filament/admin/pages/subscription-plans-view-mode.blade.php`

~**53** Filament Blade views still emit `rel="stylesheet"` (mostly **in page body**).

### Livewire / Filament JS init relying on full-page load

| File | Listener | Still loaded by a view? | Risk |
|---|---|---|---|
| `public/js/filament/filament/notifications.js` | `DOMContentLoaded` | **No** (orphaned) | Dead code — not Notifications FOUC |
| `public/js/filament/filament/patients.js` | `DOMContentLoaded` | **Yes** — Physio `patients.blade.php` | Filters/UI init miss on SPA revisit |
| `public/js/filament/SubscriptionPlans/PlanStatusFilterJS.js` | `DOMContentLoaded` + `livewire:navigated` | **Yes** — Admin subscription-plans | Partial SPA coverage |
| `public/js/filament/filament/edit-template.js` | `DOMContentLoaded` | **Yes** — Physio edit-template | SPA revisit init miss |
| `public/js/filament/filament/exercises.js` | `livewire:navigated` | **Yes** — Physio `panel-scripts` | SPA-aware |
| `public/js/filament/filament/{analysis,appointments,templates,income,preview-template,patient-cases}.js` | `DOMContentLoaded` | **No current Blade refs found** | Likely legacy orphans |
| Physio `appointments.blade.php` / `billing.blade.php` / `analysis.blade.php` | `livewire:navigated` inside `@script` | Yes | Chart/calendar SPA pattern (already addressed for charts); not the global FOUC |
| Admin `analytics.blade.php` | `@script` + `$wire.on('admin-analytics-updated')` | Yes | **Proven good pattern** for chart re-init |
| `resources/views/components/turnstile-scripts.blade.php` | `DOMContentLoaded` | Auth pages only | Out of panel scope |

### Notifications empty-state icon (observed symptom)

```blade
{{-- resources/views/filament/shared/pages/notifications.blade.php --}}
<x-ui.icon name="bell" class="notif-empty__icon" />
```

```blade
{{-- resources/views/components/ui/icon.blade.php — no width/height attributes --}}
<svg viewBox="0 0 24 24" ... {{ $attributes }}>
```

```css
/* public/css/filament/shared/notifications.css */
.notif-empty__icon { width: 40px; height: 40px; ... }
```

Until `notifications.css` applies, the SVG has no capped size → oversized raw icon flash.

---

## 1c. Hard-refresh / asset-order / CSP

### `<head>` order (Filament layout)

From `resources/views/vendor/filament-panels/components/layout/base.blade.php`:

1. `HEAD_START` → CSP bootstrap meta/nonce  
2. Inline `x-cloak` CSS  
3. `@filamentStyles` + theme/fonts  
4. `@stack('styles')` ← `@push('styles')` lands here (Notifications)  
5. `STYLES_AFTER` ← panel `styles.blade.php` (chrome CSS)

Page body `<link>` tags (Patients, Analytics, Profile, etc.) are **after** first paint opportunity.

### CSP (Task 11)

- Header: enforcing `Content-Security-Policy` locally (`CSP_REPORT_ONLY=false`).
- `style-src 'self' … 'unsafe-inline'` — same-origin stylesheets allowed.
- Nonce applies to scripts, not to blocking stylesheet fetch order.
- **Conclusion:** CSP is not causing the 1–2s unstyled flash.

### Evidence: body CSS timing (Admin Patients hard refresh)

Browser network after navigating to `/admin-dashboard/patients`:

| Resource | Relative timing |
|---|---|
| Document `GET /admin-dashboard/patients` | `T` |
| `patientCaseDetail.css` | `T + ~710ms` |
| `patients.css` | `T + ~711ms` |

Those links are emitted in the page body, so the browser may paint before they apply.

---

## Root-cause model (for Phase 2 decision tree)

```
                    ┌─────────────────────────────────────┐
                    │ Unstyled / half-styled first paint  │
                    └─────────────────┬───────────────────┘
                                      │
              ┌───────────────────────┴───────────────────────┐
              ▼                                               ▼
   A. Page CSS not in <head>                         B. SPA stylesheet inject
      (body <link> on ~50 views)                        (Admin + Physio only)
              │                                               │
              ▼                                               ▼
   Hard refresh FOUC on those pages                  Morph HTML → then add <link>
   Patient: every navigation (no spa)                Flash even for @push head CSS
              │                                               │
              └───────────────────────┬───────────────────────┘
                                      ▼
                    C. Amplifiers
                       - <x-ui.icon> / SVGs without intrinsic size
                       - Page-specific layout rules only in late CSS
                       - (Secondary) DOMContentLoaded-only page JS
```

**Decision tree mapping (task brief):**

| Branch | Applies? | Implication |
|---|---|---|
| SPA-navigation-specific only | **No** | Do not ship `@script`-only fixes as the whole solution |
| Also present on hard refresh | **Yes** | Fix stylesheet load order (move page CSS to head / panel assets); add SVG size safety net |
| Different per panel | **Partially** | Same CSS-placement fix for all three; SPA inject path only Admin/Physio; Patient has no SPA |

---

## Phase 2 recommendations (for review — **do not implement yet**)

### Must-do (primary FOUC)

1. **Move page CSS into `<head>`** for all Filament page views:
   - Prefer `@push('styles')` (already proven on Notifications), or register assets via Filament panel/theme hooks so SPA discovery still works early.
   - Highest leverage: shared partials (`form-modal.css`, `pagination-footer.css`, `patientCaseDetail.css`) into panel `styles.blade.php` if used on many pages.
2. **SVG safety net** (as briefed), scoped per panel prefix, e.g. under `.fi-panel-admin` / `.fi-panel-physio` / `.fi-panel-patient`:
   ```css
   svg { width: 1em; height: 1em; }
   ```
   Plus intrinsic size on `<x-ui.icon>` (width/height or default class) so empty-state bell cannot explode even if CSS is late.
3. **Do not** use a global `visibility: hidden` until-ready guard as the main fix.

### Should-do (secondary SPA init)

4. Migrate still-loaded `DOMContentLoaded` scripts (`patients.js`, `PlanStatusFilterJS.js`, `edit-template.js`) to `@script` / immediate init + `$wire.on` / `livewire:navigated` (chart pattern).
5. Delete or quarantine orphaned `public/js/filament/filament/notifications.js` and other unreferenced `DOMContentLoaded` page scripts to avoid false leads.

### Panel-specific notes

- **Admin / Physio:** after head CSS move, re-test SPA nav to pages whose CSS was never visited this session (cold stylesheet inject).
- **Patient:** no SPA; full-reload FOUC should disappear once body CSS is moved to head. Optional later: enable `->spa()` only after CSS strategy is solid.

---

## Stop

Phase 1 complete. **Await review before Phase 2 implementation.** No commit.
)
