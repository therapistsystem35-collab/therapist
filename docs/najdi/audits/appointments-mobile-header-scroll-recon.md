# Appointments Mobile Layout — Compact Header + Restore Scroll (Phase 1)

**Date:** 2026-09-05  
**Scope:** `/physio-dashboard/appointments` Month view on phone-width viewports (375 / 414), plus the scroll-trap that cuts off later week rows  
**Status:** Phase 1 complete — **no application code changes**  
**Method:** current Blade/CSS + git history + authenticated kernel-rendered HTML. Pixel heights below are a CSS box-model reconstruction at `16px` rem against the live rules (see §1.3 for why a real-device / Chromium-emulation pass was not possible in this session).

---

## Executive summary

The immersive two-row header **is in the markup and the default CSS**, and the LaralCN shell header **is correctly hidden** on this page. Below `768px` a later, intentional `@media (max-width: 767px)` block **undoes that compaction** and restacks the same controls into five (plus view-tabs = six) full-width bands. That matches the bug-report screenshot: title, stats, full-width Add, icon tools, Prev/Next/Today + month label — then Month/Week/Day tabs — then a clipped calendar.

Scroll is not failing because `.physio-laralcn-shell__body` is missing. The body **is** the ancestor scroller (`overflow-y: auto; touch-action: pan-y`). It cannot reveal week 3+ because `.appointments-page` is still a **`100svh − Nrem` fixed-height** box (not the `flex: 1; min-height: 0` participant the task context assumed), and `overflow-x: clip` on that box plus `overflow: hidden` on `.cal-card` / `.appt-fc-root` clip the overflow instead of letting it grow into the shell scroller.

The pre-FullCalendar **mobile day-list** that hid `.appt-month-grid` below `768px` was removed on **2026-07-05** when FullCalendar replaced the custom month grid. The later immersive-header work did not remove it — it was already gone and was **never re-wired** to the FullCalendar grid in the screenshot. Phase 2 should fix the stacked header + scroll trap on the existing Month grid, not reinstate the day-list.

---

## Headline corrections to the task context

| Context claim | Confirmed? | Actual |
|---|---|---|
| Immersive layout hid the LaralCN header via `$livewire instanceof Appointments` | **Partly** | Header is hidden, but the gate is `request()->routeIs('filament.physio.pages.appointments')` — `Livewire::current()` is null at `LAYOUT_START` (comment in `shell-open.blade.php:17-21`). Live kernel HTML: **zero** `.physio-laralcn-shell__header`. |
| Compact ~20% / two-row header (title+stats, toolbar+nav) | **Desktop only** | Default CSS is two-row. `@media (max-width: 767px)` restacks into 5–6 bands. Blade even documents this (`appointments.blade.php:462-464`). |
| `.appointments-page` is `flex: 1; min-height: 0` inside the shell body | **False** | Still `height: calc(100svh − 2×frame-gap − inset-y − inset-bottom − 0.4rem)` (`appointments.css:48-58`). The immersive recon recommended flex-1; Phase 2 of that task shipped another magic calc instead. Mobile only adds `min-height: 0; overflow-x: clip` — it does **not** unset `height`. |
| `.cal-card` is `flex: 1 1 auto; min-height: 0`, Month overflow via `dayMaxEvents` | **True** | Blade always applies `cal-card--timegrid`. JS: `height: 'parent'`, `expandRows: !isTimeGrid`, `dayMaxEvents: 1` below 480px / `3` otherwise. Do not change this. |
| Mobile sweep hid the month grid below 768 in favor of a day-list | **Was true, then removed, never re-wired** | See §4. |

---

## 1. Does the compact two-row header apply at 375 / 414?

**No. A mobile `@media` override restacks the immersive rows.**

### 1.1 What the immersive pass actually built

Markup (`appointments.blade.php`) is already the two-row structure:

1. `.appt-row1` — sidebar trigger (mobile only) + title + `.appt-stat-strip`
2. `.appt-row2` — Add, icon search / filters / legends, Prev/Next/Today + short date, view tabs, icon export

Default CSS (`appointments.css:128-225`) keeps both rows horizontal (`display: flex; flex-wrap: wrap`). That is the ~20% desktop header verified at 1366×768 / 1920×1080.

### 1.2 What happens below 768px

`appointments.css:1169-1362` (`@media (max-width: 767px)`) plus `1364-1430` (`@media (max-width: 480px)`) **explicitly** stack those groups. Comment in-file:

> Phone / small tablet: reorganize into clear stacked bands …  
> 1) Title + stats  2) Add (full-width CTA)  3) Search + filters + legends  
> 4) Date navigation  5) View tabs + export

Concrete overrides that recreate the screenshot:

| Rule | Effect at 375 / 414 |
|---|---|
| `.appt-row1 { flex-direction: column; align-items: stretch }` | Title and stat strip become **two** rows (desktop had them on one line) |
| `.appt-row2 { flex-direction: column }` + `__left` / `__right` column | Add, tools, nav, tabs become **four** stacked bands |
| `.btn-add { width: 100%; min-height: 44px }` (42px ≤480) | Full-width “+ Add Appointment” row |
| `.appt-icon-btn` / `.nav-btn` / `.view-tab` → 40px tall | Tools, nav, and tabs each take a full 40px band |
| `.appt-sidebar-trigger` visible below 768 | Extra 28px control on the title row (desktop hides it) |

375px and 414px both match **both** mobile queries (`<768` and `<480`), so they get the tighter 480px numbers (title 1.25rem, stats stacked label/value, Add 42px). There is no “compact two-row still applies, something else is wrapping” path — the override is the stacking.

### 1.3 Measured / reconstructed heights

Live Chromium device emulation was **not** available this session (browser MCP namespace exposed no tools; no system Chrome/Playwright; `/login` POST without the browser JS extras bounced back to login). Heights below are a box-model reconstruction from the live CSS, `16px` rem, kernel-rendered structure, and the 480px rules that both widths hit.

**Shared header stack (identical at 375 and 414 — both `<480`):**

| Band | Contents | Height (px) | Source |
|---|---|---|---|
| 1. Title | 28px `size-7` sidebar trigger + 1.25rem title | **~30** | `.appt-row1__lead`, trigger.blade.php `size-7` |
| — gap | `.appt-row1` gap | 6 | `:1366` |
| 2. Stats | padding 7+7, label 10 + gap 2 + value 14 (column items) | **~40** | `:1375-1395` |
| — row1 margin | | 6 | `:1368` |
| 3. Add | full-width CTA | **42** | `:1402` |
| — gap | `.appt-row2` gap | 6 | `:1398` |
| 4. Tools | search / filters / legends icons | **40** | `:1294-1297` (767) |
| — gap | | 6 | |
| 5. Nav | Prev / Next / Today / “Sep 2026” | **40** | `:1314-1323` |
| — gap | | 6 | |
| 6. Views | Month / Week / Day + export icon | **40** | `:1347-1353` |
| — row2 margin | | 8 | `:1399` |
| **Header through nav (before tabs)** | bands 1–5 | **~176** | matches “five stacked rows before the tabs even appear” |
| **Header through tabs** | bands 1–6 | **~230** | everything above `.cal-card` |

Plus Filament leftovers that still wrap the page (header hidden, container not): `.fi-page-header-main-ctn` padding `0.1rem + 0.15rem` (~4px) and `.fi-page-content` padding `0.25rem / 0.5rem` (already subtracted from the page-height calc). Visual “~50% before the grid” on a short phone is the 230px header **plus** those insets **plus** the weekday header row inside `.cal-card` (~2.5rem / 40px at ≤480 in `appointments-fullcalendar.css:378`).

**Page vs calendar leftover** (page height still uses the magic `100svh` calc; tokens at this width: frame-gap 0.5rem, inset-y 0.25rem from the LaralCN body override, inset-bottom 0.5rem at ≤640, + 0.4rem literal):

| Viewport | `100svh` | `.appointments-page` height | Header through tabs | Calendar card leftover | Header / viewport | Header / page |
|---|---|---|---|---|---|---|
| **375×667** (iPhone SE) | 667 | **~632.6** | ~230 | **~403** | **35%** (49% if you count weekday header + insets as “chrome before week 1”) | **36%** |
| **414×896** (iPhone XR / 11) | 896 | **~861.6** | ~230 | **~632** | **26%** | **27%** |
| 390×844 (iPhone 12/13/14) | 844 | ~809.6 | ~230 | ~580 | 27% | 28% |

So: the five-row stack **does** apply at both requested widths. It is a much larger *fraction* of an SE-height screen than of a 414×896 screen. The screenshot’s “~50% before the grid” is the SE-class case (header + weekday row + content inset), not a second, different layout at 414.

Desktop two-row compaction is unchanged above 768 — the 767/480 blocks do not apply there.

---

## 2. Is `.physio-laralcn-shell__body` the scroll ancestor on mobile?

**Yes — it is in the ancestor chain. It is not allowed to scroll the clipped weeks.**

Authenticated kernel render of `/physio-dashboard/appointments` (physio user id 4), ancestor chain to `.appointments-page`:

```
html.fi
  body.fi-body.fi-panel-physio
    .fi-layout
      .physio-laralcn-shell
        .physio-laralcn-shell__provider
          .physio-laralcn-shell__inset          ← height + max-height: calc(100svh − 2×frame-gap)
            .physio-laralcn-shell__body         ← ★ overflow-y: auto; touch-action: pan-y
              .fi-main-ctn
                main.fi-main
                  .fi-page
                    .fi-page-header-main-ctn    ← header.fi-header display:none; padding remains
                      .fi-page-main
                        .fi-page-content
                          .cal-wrap.appointments-page
```

`.physio-laralcn-shell__header` is **absent** (immersive `@unless ($isImmersivePage)`).

Shell body rules (`laralcn-sidebar.css:342-356`) are unchanged and must stay:

```css
.physio-laralcn-shell__body {
    flex: 1 1 auto;
    min-height: 0;
    overflow-y: auto;
    touch-action: pan-y;
    -webkit-overflow-scrolling: touch;
    overscroll-behavior: contain;
}
```

Why that scroller still cannot reveal week 3+:

1. **`.appointments-page` has a definite `height`** (~633px on a 667 CSS viewport) so it does **not** grow with a 6-row month grid. The shell body therefore has nothing extra to scroll.
2. **Mobile `overflow-x: clip`** (`appointments.css:1207`) on that same box. Per CSS Overflow, if one axis is `clip`/`visible` and they disagree, the `visible` axis becomes `clip` (or `auto`). Either way the page no longer paints overflow into the ancestor. This is the trap.
3. **`.cal-card` / `.cal-card--timegrid` / `.appt-fc-root` are `overflow: hidden`** (`appointments.css:431-458`). Whatever FullCalendar cannot fit inside the leftover ~403px is clipped a second time.
4. **`appointments-fullcalendar.css` re-asserts `min-height: 520px`** on `.appointments-page .cal-card--timegrid .appt-fc-root` (specificity `0,3,0`) with **no mobile override**. The 767/480 `min-height: 280px / 240px` in `appointments.css` lose. The calendar root wants 520px inside a ~403px card → guaranteed clip on SE-height screens.

`touch-action: pan-y` on the body (and on `.fc-scroller` in `appointments-fullcalendar.css:89-91`) is present and must not be removed. The bug is overflow + fixed height, not a missing pan-y.

---

## 3. Is Month view truncated by a fixed-height overflow-hidden card?

**Yes.**

Month is still FullCalendar `dayGridMonth` with `height: 'parent'` and `expandRows: true` (`appointments-calendar.js:147-148, 168`). That is the correct model: stretch week rows into the parent, extra events via `dayMaxEvents` / “+N more”. Phase 2 must not add an internal month-grid scrollbar.

What goes wrong on a short phone:

| Layer | Height behavior | Overflow |
|---|---|---|
| `.appointments-page` | Fixed `100svh` calc (~633px @667) | `overflow-x: clip` → clips Y |
| `.cal-card--timegrid` | `flex: 1 1 auto; min-height: 0` → leftover after stacked header (~403px @667) | `overflow: hidden` |
| `.appt-fc-root` | `flex: 1` **and** winning `min-height: 520px` | `overflow: hidden` |
| `.fc` | `height: 100%` | parent-sized |
| Week rows | `expandRows: true` *if* parent height is definite; otherwise content-sized and clipped | no page-level escape |

On **375×667**, leftover calendar (~403px) minus weekday header (~40px) ≈ **363px** for up to 6 week rows ≈ **60px/row** if expandRows wins. That is readable but tight. If parent height is treated as auto (circular flex + 520px min-height), rows stay content-sized (~70–90px+) and only ~2 rows plus a sliver of the next stay in the visible 403px — which is the “cut off after week 2, Sep 6–12+ unreachable” report. On **414×896** the leftover is ~632px, so the same clip stack may already show all rows; the header is still the 5-band stack.

Either failure mode has the same Phase 2 requirement: **never make overflow permanently unreachable**. Even with a compact header, a 667-tall phone + 6 week rows + browser chrome must be able to scroll `.physio-laralcn-shell__body` as a fallback.

---

## 4. Mobile day-list — still in place, removed, or never wired to this grid?

**Removed by the FullCalendar migration; never re-wired to the grid in the screenshot.**

| Date | Commit | What happened |
|---|---|---|
| 2026-05-29 | `79cb65ae` | Custom Blade month grid + **`.appt-month-list`**. `@media (max-width: 767px) { .appt-month-grid { display: none } .appt-month-list { display: flex } }`. List showed only days that had appointments. |
| 2026-06-06 | `6cc488fe` | Those rules moved from an inline `<style>` into `appointments.css`. Markup stayed. |
| **2026-07-05** | **`47d9a6d8`** | FullCalendar integration **deleted** `.appt-month-grid` / `.appt-month-list` markup **and** the SECTION 4 CSS. Replaced with `#appt-fullcalendar.appt-fc-root`. **No listPlugin, no day-list Blade, no `display: none` on `.fc-daygrid`.** |
| 2026-08-26 | `0d0d333f` | Immersive header + `height: 'parent'`. Did **not** touch a day-list (already gone). Verified at 1366×768 / 1920×1080 only. |
| 2026-08-27 | `990586a6` | “responsive problem” pass. Added the **5-band stack** at ≤767. Calendar grid stays visible. The only `display: none` in that block is `.appt-stat-strip__sep`. |

Live HTML today: `appt-month-list` / `appt-month-grid` **absent**; `cal-card--timegrid` + `appt-fc-root` **present**.

The Project Flows “responsive sweep” checkbox for appointments is this later stacking/min-height work, not a day-list swap.

**Phase 2 implication:** fix the **grid layout + header compaction + scroll fallback**. Reinstating a day-list would be a new product decision (and would need new Blade/JS against FullCalendar events). Out of scope unless you explicitly ask for it.

---

## 5. Phase 2 direction (for approval — not started)

CSS + Blade layout only. No FullCalendar `dayMaxEvents` / drag / resize JS. No Action / Service / Repository / Model.

1. **Header — apply the same two-row compaction below 768px.** Stop restacking `.appt-row1` / `.appt-row2` into five bands. Keep icon-triggered search, merged Filters popover, icon-only legend/export, merged title+stats, short date. Keep the mobile sidebar trigger (shell header is still hidden). Touch targets can stay ≥40px *within* the two rows; they should not each become a full-width row.
2. **Height — actually do what the immersive recon recommended.** Make `.appointments-page` a `flex: 1 1 auto; min-height: 0` participant of `.physio-laralcn-shell__body` (the body is already `display: flex; flex-direction: column; min-height: 0`). Drop the `100svh − Nrem` calc. Do not invent a new `100dvh` formula.
3. **Scroll fallback (required, not cosmetic).** On short viewports, if header + 6 week rows exceed the body, the **shell body** must scroll. That means:
   - do not leave `overflow-x: clip` on `.appointments-page` without an explicit `overflow-y` that can pass surplus height to the ancestor (prefer growing the page, not a nested page scroller);
   - do not let `.cal-card` / `.appt-fc-root` `overflow: hidden` + a 520px min-height permanently hide week rows;
   - fix the **specificity leak**: `appointments-fullcalendar.css` `min-height: 520px` on `.appointments-page .cal-card--timegrid .appt-fc-root` must not beat the mobile 240/280px floors — or drop the 520px floor on phone heights so `height: 'parent'` + `expandRows` can compress rows first, with body scroll as the fallback if they still do not fit.
4. **Do not hide the Month grid** in favor of a day-list (see §4).
5. **Do not regress** `touch-action: pan-y` on `.physio-laralcn-shell__body` or `.fc-scroller`.
6. **Desktop 1366×768 and 1920×1080** two-row immersive layout must stay as-is (rules live in the default / `min-width: 768` layer).

Raw `@media` only. `.appt-` prefixed classes. No Tailwind responsive utilities.

---

## Files (Phase 2, when approved)

| File | Why |
|---|---|
| `public/css/filament/Physio/Pages/appointments.css` | Unstack ≤767 header; drop `100svh` height; overflow/flex so the shell body can scroll |
| `public/css/filament/Physio/Pages/appointments-fullcalendar.css` | Mobile min-height specificity; do not add a month-grid scrollbar |
| `resources/views/filament/physio/pages/appointments.blade.php` | Only if a wrapper/class is needed for the flex participant — no control redesign |
| `resources/views/filament/physio/laralcn/shell-open.blade.php` | Confirm only; immersive header gate is already correct |

---

## What this recon did not change

No CSS, Blade, JS, or PHP was edited except this document.

---

## STOP GATE

Phase 1 complete. Awaiting review before any Phase 2 code changes.
