# Appointments Calendar Viewport-Height Recon

Date: 2026-08-26

Scope: Phase 1 only. Read-only audit of what controls the appointments calendar's height today,
ahead of making the calendar occupy ~90% of viewport height with internal scrolling instead of a
whole-page scroll. Builds on `docs/najdi/audits/appointments-header-compression-recon.md` (header
already compressed to title + stat strip + toolbar).

## 1. Calendar library — confirmed FullCalendar

`resources/js/filament/appointments-calendar.js` imports `@fullcalendar/core` +
`dayGridPlugin` + `timeGridPlugin` + `interactionPlugin` (v6-style modular imports), exposed as
`window.FullCalendarLib`. `public/js/filament/appointments-calendar.bundle.js` is the built
artifact actually loaded by the page (`appointments.blade.php:4-13` prefers the bundle, falls back
to `@vite` of the source file only if the bundle is missing). Views map: Month → `dayGridMonth`,
Week → `timeGridWeek`, Day → `timeGridDay` (`appointments-calendar.js:47-49`,
`appointments.blade.php:190`).

## 2. Current height config — homegrown JS measurement, not FullCalendar's fill-parent mode

FullCalendar does support `height: 'parent'` / `'100%'` + `expandRows`, but **this codebase does
not use it**. Instead there's a custom two-mode system in `appointments-calendar.js`:

- **Week / Day (`isTimeGridView`, :47-49):** `computeTimeGridHeight()` (:92-106) measures
  `window.innerHeight - cal-card.getBoundingClientRect().top - 24 - toolbarHeight` and returns a
  **pixel number**, clamped to a 520px floor. This number is set both as inline `style.height` on
  `#appt-fullcalendar` and as FullCalendar's `height` option (:128-135, :216-222), with
  `expandRows: false`. It's recalculated on `resize` (rAF-debounced, :157-193) and re-applied
  three times after view/data changes via `scheduleLayoutRefresh` (:149-153, immediate + 50ms +
  250ms) to absorb late layout shifts (fonts, Livewire morphs).
- **Month:** `applyScrollMode()` explicitly clears the inline height and sets FullCalendar
  `height: 'auto'`, `expandRows: true` (:116-125, :216 `fcHeight = isTimeGrid ? ... : 'auto'`).
  This means **Month view has no fill/scroll logic at all** — it renders at natural content height
  (row height × however many week-rows the month needs) and relies on the whole page scrolling to
  reveal the rest.

So today: Week/Day get an approximate viewport-fill via manual JS math (a real but fragile
substitute for `height: 'parent'`); Month gets none. Neither view sets FullCalendar to genuinely
fill a CSS-sized parent — the pixel height is *computed from the viewport*, not *inherited from a
flex container*, which is why `.cal-card`/`.appt-fc-root` in CSS (`appointments.css:277-301`,
`appointments-fullcalendar.css:70-79`) only declare a 520px `min-height` floor, not an actual
sizing relationship to their container.

## 3. Outer layout chain — `min-height` all the way down, no explicit `height` cap

Traced Filament panel shell → page content → `appointments.blade.php` root:

| Layer | Class | Rule | Source |
|---|---|---|---|
| `<html>` | `.fi` | `min-h-dvh` | `vendor/filament/filament/resources/css/base.css:1-3` |
| `<body>` | `.fi-body` | `min-h-dvh`; `.fi-main-ctn` inside gets `min-h-[calc(100dvh-4rem)]` when `.fi-body-has-top-navigation` | `base.css:5-44` |
| | `.fi-layout` | `flex h-full w-full overflow-x-clip` | `layout.css:47-49` |
| | `.fi-main-ctn` | `min-w-0 flex-1 flex-col` | `layout.css:51-53` |
| | `main.fi-main` | `h-full w-full` (Physio override forces `width:100% !important; max-width:none !important`, no height override) | `layout.css:55-57`, `physio-panel.css:73-84` |
| | `.fi-page-content` | padding/width overrides only, no height rule | `physio-panel.css:217-224` |
| Page root | `.appointments-page`, `.cal-wrap` | width/max-width/margin/padding reset only (`physio-panel.css:424-455` "Shared page roots" block) — **no `display:flex`, no height** | `physio-panel.css:431-432` |

**Every rule in this chain is `min-height` (or `h-full`, which only resolves against an ancestor
with a *definite* height — and here every ancestor above it is itself only `min-height`-bounded).
Per CSS height resolution, a `height:auto` ancestor makes percentage/`h-full` children collapse to
content size too. Net effect: the entire chain is "grows to content," and it's the browser that
scrolls the whole page — confirmed, matches the task's framing.**

There is an existing reusable utility, `.physio-page-shell` (`physio-panel.css:352-363`:
`display:flex; flex-direction:column; gap:1.25rem; min-height:100%`), used by *other* Physio pages
for a flex-column page body — but `appointments.blade.php`'s root (`cal-wrap appointments-page`)
does **not** use this class today. It's the closest existing precedent for the "header
shrink-to-content, body flex-grow" pattern Phase 2 wants, though it uses `min-height:100%` (still
not a hard cap) rather than an explicit `height`, so it alone won't be sufficient either — Phase 2
will need an explicit height (e.g. `height: calc(100dvh - 4rem)` or similar) at whichever level
becomes the flex-column root, not just `min-height`.

**Implication confirmed:** hitting ~90vh requires sizing the page wrapper (flex column, explicit
height), not just the calendar's own container — sizing the calendar container alone has no
definite-height ancestor to size "90%" *of*.

## 4. Month vs Week/Day — different handling required, and Month can't scroll internally like Week/Day

- **Week/Day:** `.cal-card--timegrid` (applied when `calView !== 'month'`,
  `appointments.blade.php:397`) is already `display:flex; flex-direction:column` with
  `.cal-toolbar-sticky` pinned (`flex-shrink:0`) and `.appt-fc-root` as `flex:1 1 auto`
  (`appointments.css:284-301`). This is the right shape already — FullCalendar's own timeGrid body
  scrolls internally (the `slotMinTime`/`slotMaxTime` 06:00–24:00 range with `scrollTime: 08:00:00`
  the task references, `appointments-calendar.js:236-238`). The gap is only that the *height fed
  into this flex chain* is a JS-computed viewport-relative pixel value instead of the container
  genuinely filling a CSS-sized ancestor.
- **Month:** gets **no** `cal-card--timegrid` class (plain `.cal-card`, not flex — `appointments.css:277-282`),
  and JS deliberately sets `height:'auto'`/`expandRows:true`. FullCalendar's `dayGridMonth` view
  has **no internal per-cell or per-grid scrollbar** by design — its overflow mechanism is
  `dayMaxEvents` (already set to 3, `appointments-calendar.js:254`), which collapses extra events
  per day into a "+N more" popover, not a scrollable list. So "90vh with internal scroll" for Month
  in practice means: the *grid* fills ~90vh (numeric/`'parent'` height + `expandRows:true` so the
  ~4-6 week-rows stretch evenly to fill that height), while per-day overflow stays popover-based —
  there's no equivalent of Week/Day's hour-grid scroll to wire up for Month, and Phase 2 shouldn't
  try to invent one.

## 5. Fixed Filament chrome to subtract

Only one fixed-height chrome element in this panel's navigation mode: the topbar,
`.fi-topbar { min-h-16 }` = 4rem/64px (`vendor/filament/filament/resources/css/components/topbar.css:6`).
This is already the basis for Filament's own `min-h-[calc(100dvh-4rem)]` on `.fi-main-ctn` when
`.fi-body-has-top-navigation` (confirms Physio panel uses top navigation, not a fixed-height
sidebar layout — no sidebar-height offset needed). **Recommend Phase 2 target "90% of
`(100dvh - 4rem)`"**, i.e. 90% of the content area actually available below the topbar, rather than
90% of raw `100vh` — the latter would overshoot on short viewports since the topbar isn't part of
the scrollable content area.

## 6. Print / export — fully decoupled, no risk

"Print Day" / "Export week" / "Export month" (`appointments.blade.php:456-501`) are plain `<a>`
links to `filament.physio.exports.appointments.{day,week,month}` routes, backed by
`ExportAppointmentsDayPdfAction` / `...WeekPdfAction` / `...MonthPdfAction`
(`app/Domains/Appointments/Actions/`). Each calls `Pdf::loadView(...)` (Dompdf) against its **own**
separate Blade view, server-rendered independently of the live calendar page's DOM/CSS/JS. There is
no shared stylesheet, no `window.print()`, and no dependency on `.appt-fc-root`/`.cal-card` sizing.
**Height/scroll changes to the live page cannot break these exports** — confirmed no print-specific
CSS override is needed.

## Summary for Phase 2

1. Achieving 90vh requires an explicit-`height` flex-column wrapper somewhere in
   `appointments.blade.php`'s own root (`.cal-wrap`/`.appointments-page`, or a new inner wrapper) —
   the existing Filament/Physio ancestor chain is `min-height`-only and won't cap anything on its
   own. Target height basis: `calc(100dvh - 4rem)` (below the topbar), not raw `100vh`.
2. Header block (title + stat strip + toolbar + calendar nav) stays shrink-to-content;
   `.cal-card` becomes `flex: 1 1 auto; min-height: 0` inside that wrapper.
3. Week/Day: swap the JS-computed viewport-pixel height for the container genuinely filling its
   flex-grown parent (FullCalendar `height: 'parent'`/`'100%'`) — the existing
   `.cal-card--timegrid` flex/sticky-toolbar shape is already correct and can likely be kept
   almost as-is once the parent has a real height. `computeTimeGridHeight()`'s viewport-rect math
   can likely be deleted rather than kept as a fallback.
4. Month: needs new flex/fill wiring (`cal-card--timegrid`-equivalent treatment or its own rule),
   FullCalendar height switched from `'auto'`/`expandRows:true`-on-content to
   `'parent'`/`expandRows:true`-filling-container. No internal grid scrollbar is expected or
   achievable for Month — `dayMaxEvents` popover overflow is the correct/only overflow model.
5. No print/export CSS changes needed.
6. Consider adopting `.physio-page-shell` for the flex-column pattern (used elsewhere in this
   panel) rather than inventing new page-root CSS from scratch, but note it only sets
   `min-height:100%` today — Phase 2 will need to add an explicit `height` alongside/instead of it
   for `.appointments-page` specifically, scoped so it doesn't affect the other pages already using
   that shared class.
