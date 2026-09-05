# Physio Panel — Touch Scroll Recon (Phase 1)

**Date:** 2026-09-05  
**Scope:** Therapist Filament panel (`/physio-dashboard` and all Physio routes)  
**Platform:** Windows touchscreen laptops (Chromium/Edge) — finger scroll broken; mouse/trackpad OK; iOS Safari OK  
**Status:** Phase 1 complete — **no code changes**

---

## Executive summary

Touch scroll failure on **Windows/Chromium touchscreen laptops** across the Physio panel is most likely caused by a **combination of nested scroll architecture + `background-attachment: fixed` on shell ancestors that still applies on hybrid devices**, plus **page-local nested scrollers and FullCalendar interaction drag logic** that lack explicit `touch-action: pan-y` on their scroll containers.

A prior fix (2026-09-02, documented in `docs/[08] Sweid/[20] Scrollable touch/physio-panel-touch-scroll-fix.md`) already added `touch-action: pan-y` to `.physio-laralcn-shell__body` and scoped `background-attachment: scroll` under `@media (pointer: coarse)`. **That coarse-pointer guard likely does not match Windows hybrid laptops** (touchscreen + trackpad), which often report `pointer: fine` even during finger input — leaving `background-attachment: fixed` active and known to break nested touch scroll on Windows/Chromium.

Panel-wide failure is **not** explained by FullCalendar or Chart.js alone (those are page-scoped). Panel-wide failure **is** explained by the LaralCN shell scroll model + fixed backgrounds on hybrid Windows hardware.

---

## Prior fix inventory (already in codebase)

| Item | File | Rule | Notes |
|------|------|------|-------|
| Main scroll pan | `public/css/filament/Physio/laralcn-sidebar.css` | `.physio-laralcn-shell__body { touch-action: pan-y; overflow-y: auto; overscroll-behavior: contain; -webkit-overflow-scrolling: touch; }` | Primary panel scroller |
| Fixed-bg mitigation (coarse only) | same file, `@media (pointer: coarse)` | `background-attachment: scroll` on `.physio-laralcn-shell`, `__provider`, `.fi-layout`, sidebar panels | **May not apply on Windows hybrid laptops** |
| Modal scroll lock | `public/js/filament/filament/modal-draft.js` | `theralinkBodyScrollLock` targets `.physio-laralcn-shell__body` | Phase 2 (2026-09-02) migration |

---

## 1. FullCalendar (Appointments)

### JS config — `resources/js/filament/appointments-calendar.js`

| Option | Value | Notes |
|--------|-------|-------|
| `plugins` | dayGrid, timeGrid, **interaction** | Interaction plugin always loaded |
| `editable` | `true` | Enables event drag |
| `eventStartEditable` | `true` | |
| `eventDurationEditable` | `true` | Enables resize handles |
| `selectable` | **not set** (defaults false) | No date-range selection drag |
| `eventAllow` | `() => true` | |
| Handlers | `dateClick`, `eventClick`, `eventDrop`, `eventResize` | |

**`preventDefault()` usage in project code:**

| Location | Trigger | Scope | Likely Windows-touch impact |
|----------|---------|-------|------------------------------|
| `appointments-calendar.js:182` | `eventClick` → `info.jsEvent.preventDefault()` | Only on event chip click | Low — click handler, not touchmove |
| FullCalendar interaction plugin (vendor) | Global `window` `touchmove` `{ passive: false }` | When `isWindowTouchMoveCancelled === true` | **High on Appointments page during/after event drag** |

**FullCalendar interaction plugin behavior** (`node_modules/@fullcalendar/interaction/index.js`):

- Registers `touchstart` on calendar container (`passive: true`).
- On drag features with `touchScrollAllowed = false` (**EventDragging**, **EventResizing**, date selection if enabled):
  - Sets global `isWindowTouchMoveCancelled = true` via `cancelTouchScroll()`.
  - Global `touchmove` handler calls `ev.preventDefault()` — **blocks native scroll anywhere on the page while flag is set**.
- `EventDragging.SELECTOR = '.fc-event-draggable, .fc-event-resizable'` — with `editable: true`, all events get `fc-event-draggable`.
- `eventClick` preventDefault in app code does **not** check `pointerType`.

**No project-level `touchstart`/`touchmove`/`pointerdown` handlers** on the calendar beyond FullCalendar vendor code. Orphaned `public/js/filament/filament/_orphaned/appointments.js` targets `#calendar` (legacy) and is **not** loaded by current Appointments page.

### Blade init — `resources/views/filament/physio/pages/appointments.blade.php`

- Mount: `<div id="appt-fullcalendar" class="appt-fc-root" wire:ignore>`
- Config JSON: `#appt-calendar-config`
- Calendar JS loaded **only on Appointments page** via Vite (`appointments-calendar.js`).

### CSS — calendar files

**Primary FullCalendar skin:** `public/css/filament/Physio/Pages/appointments-fullcalendar.css`  
(Not `appointments.css` — that file handles page layout/toolbar/modals.)

| Selector searched | `touch-action` rule? |
|-------------------|---------------------|
| `.fc`, `.fc-scroller`, `.fc-scroller-liquid`, `.fc-daygrid-body`, `.fc-timegrid-body`, `.appt-fc-root` | **None** |

FullCalendar vendor CSS (bundled in `@fullcalendar/core`) sets:

```css
.fc .fc-scroller { -webkit-overflow-scrolling: touch; position: relative; }
```

No `touch-action` on `.fc-scroller`.

**Appointments layout scroll nesting** — `public/css/filament/Physio/Pages/appointments.css`:

| Selector | Overflow | `touch-action` | Role |
|----------|----------|----------------|------|
| `.appointments-page` | fixed `height: calc(100svh - …)` flex column | none | Page fills shell; **shell body may not scroll** on this page |
| `.cal-card--timegrid` | `overflow: hidden` | none | Calendar card |
| `.cal-card--timegrid .appt-fc-root` | `overflow: hidden` | none | FC mount — internal `.fc-scroller` scrolls |
| `.appt-toolbar-patient-dropdown` | `overflow-y: auto` | none | Small dropdown only |

**Assessment:** FullCalendar is a **likely cause for Appointments calendar scroll** (Week/Day timegrid uses internal `.fc-scroller`; Month uses daygrid). Global vendor `touchmove` preventDefault during event drag/resize is Windows-Chromium-specific in impact. **Not a panel-wide cause** (JS loaded only on Appointments). Missing `touch-action: pan-y` on `.fc-scroller` / `.appt-fc-root` is a Phase 2 candidate for calendar-only fix.

---

## 2. Chart.js `wire:ignore` wrappers (Income Statement, Analytics)

### Pattern (confirmed SPA chart pattern)

**Analytics** — `resources/views/filament/physio/pages/analysis.blade.php`:

- `wire:ignore` on **canvas elements only** (7 charts), plus JSON payload `#analytics-chart-payload`.
- Wrappers: `.analytics-chart-wrap`, `.analytics-peak-chart-wrap`, `.analytics-chart-card` — **no `wire:ignore` on wrapper divs**.

**Income Statement** — `resources/views/filament/physio/pages/finance/income-statement.blade.php`:

- `wire:ignore` on `#is-chart-series` and `#is-chart-donut` canvases, plus `#is-chart-payload`.
- Wrappers: `.is-chart-series-wrap`, `.is-chart-donut-wrap`, `.is-chart-donut-canvas`.

### CSS — no `touch-action` on chart surfaces

| File | Chart-related rules | `touch-action` |
|------|---------------------|----------------|
| `public/css/filament/Physio/Pages/analytics.css` | `.analytics-chart-wrap`, `.analytics-peak-chart-wrap` — `position: relative`; canvas `display: block; width/height: 100%` | **None** |
| `public/css/filament/Physio/Pages/income-statement.css` | `.is-chart-series-wrap`, `.is-chart-donut-wrap` — fixed heights; `.is-donut-center { pointer-events: none }` | **None** |

### Chart.js interaction config

Both pages use standard non-capturing interaction:

```js
interaction: { mode: 'index', intersect: false }
```

Tooltip `position: 'nearest'` (Income Statement). No project code attaches document-level touch listeners to charts. Chart.js listens on the canvas element only.

**Assessment:** Chart.js is **unlikely to cause panel-wide scroll failure**. It may **locally** compete for vertical pan when the finger starts on a canvas on Analytics/Income pages (Windows Chromium defers to the element under the finger). **Low–medium likelihood** as a page-local contributor; **not** the primary panel-wide cause. Phase 2 option: `touch-action: pan-y` on chart wrapper divs (not canvas drag logic).

---

## 3. Drag / sortable / reorder UI

### Search results (Physio panel)

| Location | Mechanism | `touch-action` / scroll impact |
|----------|-----------|--------------------------------|
| **Template builder** — `resources/views/filament/physio/templates/edit-template.blade.php` + `resources/js/filament/physio/template-survey-preview.js` | HTML5 `draggable="true"` on `.tpl-designer-card__header`; `dragstart`/`dragover`/`drop` | Header only: `touch-action: none` in CSS — **correctly scoped to drag handle row**, not scroll container |
| **Template builder CSS** — `public/css/filament/Physio/Pages/surveyjs-physio.css:369` | `.tpl-designer-card__header { touch-action: none; }` | Scoped to card header; canvas scroll container `.tpl-designer__canvas { overflow: auto }` has **no** touch-action |
| **Templates list CSS** — `public/css/filament/Physio/Pages/templates.css` | `.drag-handle[draggable="true"]` styling | **No** `touch-action` — HTML5 DnD only (desktop-oriented) |
| **Exercises, case/session forms, patient flows** | No Sortable.js, no Alpine drag directives found | N/A |
| **Pain map** — `public/css/filament/Physio/Patient/painMap.css:137` | `.pcd-pain-map-editor__canvas { touch-action: none; }` | Modal-only; required for marker drag — **correctly scoped to canvas** |

No evidence of `touch-action: none` applied to an **ancestor scroll container** panel-wide. Template designer `touch-action: none` on card headers is intentional and page-local.

**Assessment:** Drag/reorder UI is **not a panel-wide cause**. Template builder and pain map are **page/modal-local** with correctly scoped `touch-action: none`.

---

## 4. Physio panel CSS — all `touch-action`, `-ms-touch-action`, `overscroll-behavior`

Complete grep across `public/css/filament/Physio/**` (excluding Admin/Patient/public):

### `touch-action` (entire Physio CSS tree — 3 rules only)

| File | Selector | Rule | Scoped element | Likely Windows-touch cause? |
|------|----------|------|----------------|----------------------------|
| `laralcn-sidebar.css:350` | `.physio-laralcn-shell__body` | `touch-action: pan-y` | Main panel scroll container | **Mitigation** (already present) |
| `Patient/painMap.css:137` | `.pcd-pain-map-editor__canvas` | `touch-action: none` | Pain map drawing surface (modal) | Only when modal open + touching canvas |
| `Pages/surveyjs-physio.css:369` | `.tpl-designer-card__header` | `touch-action: none` | Template question card drag header | Template edit page only |

**No `-ms-touch-action` anywhere in Physio CSS.**

### `overscroll-behavior` (Physio CSS)

| File | Selector | Rule | Notes |
|------|----------|------|-------|
| `laralcn-sidebar.css:352` | `.physio-laralcn-shell__body` | `overscroll-behavior: contain` | Main scroller |
| `laralcn-sidebar.css:695` | `[data-sidebar='content']` | `overscroll-behavior: contain` | Sidebar nav scroll |
| `laralcn-sidebar.css:742` | `html.laralcn-sidebar-mobile-open, body` | `overscroll-behavior: none` | Mobile sidebar open lock |
| `Pages/surveyjs-physio.css:138,1967` | `.tpl-designer__props`, mobile props sheet | `contain` | Template builder |
| `Pages/income-statement.css:1393` | `.is-table-scroll` @767px | `overscroll-behavior-x: contain` | Horizontal table scroll |
| `Patient/assigned-templates.css:80` | (horizontal scroll container) | `overscroll-behavior-x: contain` | Assigned templates |

### Shared CSS loaded on all Physio pages (via `styles.blade.php`)

| File | Touch-related rules | Applies to Physio |
|------|---------------------|-------------------|
| `public/css/filament/form-modal.css` | `overscroll-behavior: none/contain` on `.tm-overlay`, modal body; **no `touch-action`** | Modals only |
| `public/css/filament/modal-overlay.css` | `overscroll-behavior: none` on `.tl-modal-overlay` + html/body lock | Teleported modals |
| `resources/css/filament-panel.css` (Vite/Tailwind) | **No touch rules** | LaralCN utility classes |

**Tailwind responsive utilities exception:** 11 blade files documented in `docs/[02] Decisions/physio-tailwind-responsive-exception.md` — none introduce `touch-action`.

---

## 5. Main scroll containers

### Architecture

```
html / body                    ← NOT primary scroll (Filament + LaralCN)
.physio-laralcn-shell          ← background-attachment: fixed (see below)
  .physio-laralcn-shell__inset  ← fixed height: calc(100svh - 2×frame-gap)
    .physio-laralcn-shell__header  ← sticky (hidden on Appointments immersive)
    .physio-laralcn-shell__body    ← ★ PRIMARY SCROLL: overflow-y: auto; touch-action: pan-y
      .fi-main / .fi-page / page content
```

Defined in `resources/views/filament/physio/laralcn/shell-open.blade.php` + `laralcn-sidebar.css`.

### Scroll container inventory

| Container | File | `overflow-y: auto` | `touch-action: pan-y` | Default browser behavior | Windows-touch risk |
|-----------|------|--------------------|-----------------------|--------------------------|-------------------|
| **`.physio-laralcn-shell__body`** | `laralcn-sidebar.css` | ✅ | ✅ | Explicit pan-y | **Primary target** — fix present but may be undermined by fixed backgrounds on hybrid devices |
| **`[data-sidebar='content']`** | `laralcn-sidebar.css` | ✅ | ❌ | Default | Medium — sidebar nav on mobile/off-canvas |
| **`.tm-modal__body`** | `form-modal.css` | ✅ | ❌ | Default | Medium — when modal open |
| **`.fc-scroller`** (FullCalendar vendor) | core CSS | ✅ (internal) | ❌ | `-webkit-overflow-scrolling: touch` only | **High on Appointments** Week/Day views |
| **`.tpl-designer__canvas`** | `surveyjs-physio.css` | `overflow: auto` | ❌ | Default | Medium — template builder only |
| **`.analytics-inactive-scroll`** | `analytics.css` | ✅ | ❌ | Default | Low — small list |
| **`.is-donut-legend`** | `income-statement.css` | ✅ | ❌ | Default | Low |
| **`.is-table-scroll`** | `income-statement.css` | horizontal | ❌ | Default | Low — horizontal only |
| **Page modals** (`.exercise-modal`, etc.) | various | ✅ | ❌ | Default | Modal-local |

### `background-attachment: fixed` (critical for Windows hybrid)

Still active on **fine-pointer devices** (likely including Windows touchscreen laptops):

| Selector | File | Rule |
|----------|------|------|
| `.physio-laralcn-shell` | `laralcn-sidebar.css:38` | `background-attachment: fixed` |
| `.physio-laralcn-shell__provider` | `:50` | same |
| `.fi-body:has([data-physio-laralcn-shell]) .fi-layout` | `:384` | `background-attachment: fixed !important` |
| `.laralcn-sidebar-panel__inner`, `.laralcn-sidebar-mobile__panel` | `:466` | same |

Mitigation exists only under:

```css
@media (pointer: coarse) { … background-attachment: scroll; }
```

**Windows hybrid laptops typically match `(pointer: fine)` and `(hover: hover)`** even when the user scrolls with a finger — so this mitigation **does not run**. This matches the documented root cause from the 2026-09-02 report and explains **panel-wide** failure persisting after `touch-action: pan-y` was added to the shell body.

---

## Prioritized likely causes (Phase 2 candidates)

| Priority | Cause | Scope | Confidence | Suggested Phase 2 direction (CSS only) |
|----------|-------|-------|------------|----------------------------------------|
| **P0** | `background-attachment: fixed` on shell ancestors on hybrid Windows (`pointer: fine`) | **Panel-wide** | **High** | Broaden media query (e.g. `(hover: none), (pointer: coarse), (any-pointer: coarse)`) or set `background-attachment: scroll` on shell when touch scrolling is required — **CSS only** |
| **P1** | Nested scroll containers without explicit `touch-action: pan-y` | Page-local + shell | **Medium–High** | Add `touch-action: pan-y` to `.fc-scroller`, `.tm-modal__body`, `[data-sidebar='content']`, and other `overflow-y: auto` containers — **never on drag handles** |
| **P2** | FullCalendar interaction global `touchmove` preventDefault during event drag/resize | **Appointments only** | **High (calendar)** | Scope via CSS: `touch-action: pan-y` on `.fc-scroller`; ensure event chips keep `touch-action: manipulation` or none only on `.fc-event` — **do not change drag JS** |
| **P3** | Chart canvas capturing pan on finger-down | Analytics, Income | **Low–Medium** | `touch-action: pan-y` on `.analytics-chart-wrap`, `.is-chart-*-wrap` |
| **P4** | Stuck modal/sidebar `overflow: hidden` on html/body | Intermittent | **Low** | Verify lock release; out of scope for CSS-only pass unless repro shows stuck state |

---

## Pages called out in verification checklist — quick map

| Page | Primary scroller | Notable touch competitors |
|------|------------------|---------------------------|
| **Appointments** (Month/Week/Day) | `.fc-scroller` (internal) + shell body (minimal on immersive layout) | FullCalendar EventDragging, fixed page height |
| **Income Statement** | `.physio-laralcn-shell__body` | Chart canvases, `.is-table-scroll` horizontal |
| **Analytics** | `.physio-laralcn-shell__body` | 7 chart canvases |
| **Template edit** | `.tpl-designer__canvas`, `.tpl-designer__props` | `.tpl-designer-card__header { touch-action: none }` |
| **Patients / Settings / Case detail** | `.physio-laralcn-shell__body` | Modals (`.tm-modal__body`) |

---

## What Phase 2 should NOT touch (per task brief)

- FullCalendar drag/resize/reschedule **JavaScript logic**
- Chart.js rendering or interaction **JavaScript**
- Actions / Services / Repositories / Models
- Tailwind responsive utilities in panel CSS (raw `@media` / `@container` only, except documented 11-file blade exception)

---

## STOP GATE

Phase 1 complete. **No code was changed.** Awaiting approval before Phase 2 targeted CSS / touch-action scoping.

Recommended first Phase 2 bisect on a Windows touchscreen device:

1. DevTools → Rendering → emulate `(hover: none)` or force `background-attachment: scroll` on `.physio-laralcn-shell` — if scroll restores panel-wide, confirm **P0**.
2. Appointments Week view → finger-scroll empty slot area vs event chip — bisect **P2** vs **P1** on `.fc-scroller`.
3. Analytics → finger-scroll over chart vs gutter — bisect **P3**.
