# Physio panel mobile recon — Phase 1

Date: 2026-09-09. Scope: `/physio-dashboard/*`, view layer only.

**Status: source recon and design options prepared; authenticated visual recon is blocked. Phase 1 is not fully verified. No implementation changes, commits, or pushes were made.**

## Evidence and capture limitation

Findings below distinguish **source-confirmed** CSS/markup/configuration, **reported** behavior from the supplied brief, and **unverified** rendered behavior. Pixel dimensions derived from `rem` assume a 16px root; these are not browser measurements. No screenshots were attached with the brief itself.

The local Docker app and nginx are running; nginx exposes port 8080. Installed Playwright/Chromium became usable after extracting missing browser libraries into `/tmp` (no project dependencies or system packages installed). Navigating to `/physio-dashboard` redirects to `/login`. Normal login with the documented seeded demo account returned “Unable to verify request. Please try again.” A subsequent attempt waited for the Turnstile token before submitting: no token arrived in 20 seconds, with `brunhild.challenges.cloudflare.com` reporting `net::ERR_NAME_NOT_RESOLVED`. Authentication/security configuration was not changed and no challenge bypass was attempted.

An existing authenticated local session or working approved audit login is needed to finish captures. A clarification was sent during recon. No authenticated screenshots, event bounding boxes, live toolbar wraps, contrast measurements, or desktop pixel diffs are claimed here.

| Navigation page | Route under `/physio-dashboard` | 375×667, DPR 2 | 390×844, DPR 2 |
| --- | --- | --- | --- |
| Dashboard | `/` | Blocked by login | Blocked by login |
| Patients | `/patients` | Blocked by login | Blocked by login |
| Appointments | `/appointments` | Month/Week/Day + booking/detail pending | Month/Week/Day + booking/detail pending |
| Exercises | `/exercises` | Blocked by login | Blocked by login |
| Templates | `/templates` | Blocked by login | Blocked by login |
| Analytics | `/analysis` | Blocked by login | Blocked by login |
| My Income | `/income-statement` | Blocked by login | Blocked by login |
| Subscription | `/subscription` | Blocked by login | Blocked by login |
| Notifications | `/notifications` | Blocked by login | Blocked by login |
| Settings | `/settings` | Blocked by login | Blocked by login |

Navigation is sourced from `app/Filament/Physio/Pages`, including `Finance/IncomeStatement.php`. `PhysioPanelProvider.php` discovers these pages and renders custom LaralCN navigation; built-in Filament navigation/topbar are disabled. Live visibility still depends on the account/subscription and must be verified once authenticated.

## Confirmed asset scope and breakpoints

The expected `resources/css/filament/Physio/**` directory **does not exist**. Maintained Physio CSS is in `public/css/filament/Physio/**`. Physio Blade explicitly loads public assets; do not create a speculative resources CSS tree. See `resources/views/filament/physio/styles.blade.php:8`, `resources/views/filament/physio/pages/appointments.blade.php:4`, and `app/Filament/Physio/Support/PhysioStyleRegistry.php`.

There is no single universal breakpoint across the panel. The existing Appointments phone/tablet boundary is **767px / 768px**, suitable for this proposed redesign: all new mobile declarations inside `@media (max-width: 767px)`. Existing narrower rules must remain and be considered in cascade order. This defines tablet preservation as widths **≥768px**, consistent with the calendar and shell; device labels alone cannot define CSS behavior.

| Asset (relative to `public/css/filament/Physio/`) | Existing width queries |
| --- | --- |
| `Pages/appointments.css` | min 768; max 1024 + min 768; max 767; max 480 |
| `Pages/appointments-fullcalendar.css` | min 768; max 767; max 480 |
| `Pages/dashboard.css` | max 640; containers `main` min 30rem/52rem, `follow-ups` min 36rem; reduced-motion query |
| `Pages/patients.css` | min 640/768/1280; max 640/767/768/900/1200; coarse-pointer query |
| `Pages/exercises.css` | min 480/640/768/1024; max 768/1024/1200 |
| `Pages/templates.css` | max 480/767/768/1024; `main` min 36rem/56rem/80rem; `template-card` max 25.99rem |
| `Pages/analytics.css` | max 639/1023; `main` min 48rem |
| `Pages/income-statement.css` | min 1280; max 399/639/767/1023/1199; coarse-pointer query |
| `Pages/subscription.css` | min 480/640/768/1024; `main` min 48rem |
| `Pages/settings.css` | min 1100; max 480/560/640/860/960/1099/1279; `main` and `appt-settings-panel` container queries |
| `laralcn-sidebar.css` | min 768; min 1024 + max 1280; max 480/640/960; coarse/any-coarse pointer query |
| `physio-panel.css` | min 768; max 640 |

Physio patient-detail assets also contain 480/520/640/767/768/900/1024/1100 and container thresholds; they are not proposed for this nav-page redesign. `Physio/Patient/**` means patient records inside the Physio panel, distinct from the excluded Patient panel, but expansion into those screens is unnecessary here.

**Dashboard correction:** actual selectors are `.physio-dashboard*`; `--dash-*` are variables. Its existing max-640 block at `dashboard.css:674` reduces the outer gap and stacks follow-up items. The “no mobile treatment / .dash- not checked” premise is outdated; the empty schedule module itself has no mobile size override.

## Per-page findings and proposed file touches

P0 denotes the requested first implementation tranche, not a claim that source inspection proves a total outage. Remaining pages list only substantive P1 candidates; no cosmetic backlog is proposed. Every page's shared header inherits the source-confirmed 32px avatar and 36px phone theme trigger discussed below.

CSS filenames below refer to `public/css/filament/Physio/Pages/`; Blade names refer to `resources/views/filament/physio/` unless stated otherwise. All sizing risks require computed-size/hit-area verification before being accepted as rendered failures.

| Page | Current state → specific breakage/evidence | Proposed direction | Priority | Estimated file-touch list |
| --- | --- | --- | --- | --- |
| Appointments | Existing phone styles; toolbar controls explicitly 40px; event text 10px under 480px; Month limited to one event; seven narrow Week columns. Reported illegibility aligns with source. | Select toolbar + Month + Week strategy below; preserve Day/today initialization and data feed. | P0 | `appointments.css`, `appointments-fullcalendar.css`, `pages/appointments.blade.php`, `pages/partials/appointment-form-modal.blade.php`, `pages/partials/appointment-detail-modal.blade.php`; `resources/js/filament/appointments-calendar.js` only if selected rendering needs it. |
| Dashboard | Stats and workspace already stack. Empty schedule has 24px vertical padding plus a 56px icon box; follow-ups also precede the rail. Reported excess scrolling is plausible; actual module height/fold position pending. Header account/theme targets are small in source. | Compact the schedule empty state only; preserve useful explanatory text and DOM reading order. Enlarge panel links and header targets after measuring. | P0 | `dashboard.css`, optionally `pages/dashboard.blade.php`; `../laralcn-sidebar.css` for header, optionally `laralcn/shell-open.blade.php`. |
| Patients | Main buttons and final mobile filterbar already specify 44px (`patients.css:73`, `:2958`); stacked filters are present. No additional page-specific P0/P1 established without rendering. | Check long names, search results, row actions and open filters at both widths; retain working mobile rules. | P1 verification; implementation only if confirmed | `patients.css`, optionally `pages/patients.blade.php`; no planned domain changes. |
| Exercises | Responsive card grid exists. New exercise uses `.pcd-btn--section-edit` with 34px minimum; existing 44px override requires `.pcd-header-actions`, which is not its header wrapper. | Measure and raise the actual header button target through `.exercises-page` scoping; audit form close controls. Ignore unused legacy `.icon-close-btn` rules unless rendered. | P1 candidate | `exercises.css`, optionally `pages/exercises.blade.php` and the used exercise form partial. |
| Templates | Library reflow and overflow clipping exist. Rendered card action class `.template-card-icon-btn` is 1.85rem square (~29.6px), `templates.css:627`. Create template also uses compact PCD button outside `.pcd-header-actions`. | Enlarge targets and reserve corner-button space so it does not cover title/content. Confirm clipping does not conceal controls. | P1 | `templates.css`, optionally `pages/templates.blade.php`. Builder is a separate follow-on screen, not assumed necessary. |
| Analytics | Phone toolbar stacks under 639px and charts reduce columns. No rendered P0/P1 proven. Compact-button and fixed-table CSS are risks only; a small decorative stat icon is not a touch failure. | Inspect actual export/filter actions and populated inactive-patient table; reflow only demonstrated clipping or undersized controls. | P1 verification | `analytics.css`, optionally `pages/analysis.blade.php`. |
| My Income | Mobile `.is-btn-icon` is 40×40 (`income-statement.css:1413`). Tables intentionally keep 640/560px minimum widths inside horizontal scrollers. Coarse-pointer 44px overrides omit `.is-btn-icon`. | Raise icon target; if strict no horizontal scrolling includes internal tables, use mobile stacked labeled rows, preserving desktop tables. | P1 | `income-statement.css`, `pages/finance/income-statement.blade.php` if row presentation changes. |
| Subscription | Responsive plans exist. History note action is 2rem square (~32px), `subscription.css:1306`; used in `livewire/subscription-history-table.blade.php:124`. | Enlarge history action and ensure its action column accommodates 44px plus padding. Inspect plan/history overflow. | P1 | `subscription.css`, optionally `livewire/subscription-history-table.blade.php`. |
| Notifications | Inherits shared `BaseNotificationsPage` and shared Blade/CSS. Coarse-pointer rules already enlarge bulk buttons, checkboxes and date controls. No additional page-specific P1 proven from source alone. | Inspect filters, row actions, selected-state bulk bar and modal; any fixes must be Physio-only selectors in an already loaded Physio stylesheet. Do not edit shared notifications assets. Do not open unread messages during read-only recon: opening can mark them read. | P1 verification | `../physio-panel.css` with `.fi-panel-physio .notif-page` / uniquely scoped modal selectors; no shared file edits. |
| Settings | Existing tabs/panels and reminder preview reflow. Password visibility buttons use `.tm-input-toggle` (18px icon + small padding); generic input defaults are 40px and 14px text. Actual override/target size pending. Old `.switch` CSS alone does not prove a current control exists. | Audit password toggles, inputs, tabs and reminder controls; expand active controls via `.tm-settings-page`, use 16px phone input text if needed. | P1 candidate | `settings.css`, optionally `pages/settings.blade.php`; no shared `form-modal.css` edits. |

### Scope exceptions discovered during recon

- Booking is **currently a shared `x-form-modal` dialog**, not a dedicated slide-over, despite an older inline “slide-over search” comment. Shared component/CSS must remain unchanged; add a unique appointment modal class through the existing `modal-class` prop in the Physio partial if needed.
- Appointment detail uses `x-teleport="body"`. `.appointments-page .appt-detail-modal` will **not** match its teleported DOM. Scope directly to a unique appointment overlay class, plus a Physio body/panel ancestor verified in the actual DOM. The partial is also used by the Physio patient appointment chain: introduce a calendar-specific optional marker if its styles must affect only the calendar.
- Notifications lives at `resources/views/filament/shared/pages/notifications.blade.php`, not a Physio `pages/notifications.blade.php`. Editing that shared file would violate isolation. `physio-panel.css` is already loaded and can hold Physio-prefixed overrides.
- The discovered public CSS, Physio shell, modal partials, income subdirectory and subscription history partial are the corrected potential view-layer scope. No PHP page change is currently necessary. No Actions, Services, Repositories, Models, DTOs or migrations are proposed.

## Appointments deep dive

### Toolbar inventory and wrapping

`pages/appointments.blade.php:425–751` has a title/sidebar row with a Today/Remaining/Missed summary, followed by `.appt-row2`:

1. Add Appointment button.
2. Collapsed patient search button; expanded search field and conditional clear button/results.
3. Filters button opening status/location controls.
4. Legends/info button.
5. Previous, Next, Today, noninteractive date title.
6. Month, Week, Day tabs.
7. One currently visible view-specific output button: print Day as PDF, export Week, or export Month. Three forms exist; they are not three simultaneous buttons.

`.appt-row2`, its left/right groups, tools, nav and views all wrap. Phone rules remove right-group auto margin but retain nested flexible wrapping rather than a deterministic row template (`appointments.css:185–222`, `:1182`). The date title is nowrap. Expanded search changes the available width. Therefore a desktop “two-row” comment does not guarantee two physical rows at 375px. The supplied cramped-toolbar report is consistent, but the exact row count, rectangles, overlap and wrapping difference at 390px remain unmeasured.

At ≤767px, `.appt-icon-btn` and `.nav-btn` are 40×40, `.today-btn`/`.view-tab` have 40px minimum height, and search has 40px minimum height with 16px text. These fall short of the brief's target guarantee. Check Add, search-clear, filter options, sidebar trigger and dropdown items too; button minimum height alone does not guarantee both dimensions or non-overlapping hit areas.

### Month

- `appointments-calendar.js:168` sets `dayMaxEvents` to **1 at ≤480px, otherwise 3** when constructing the calendar. This does not support assuming today's code always renders 2–3 full pills on fresh phone load. The supplied screenshot description may reflect another revision or resize history. No resize-specific option update is present there.
- Under 480px, `appointments-fullcalendar.css:389` sets event font size to **10px**, padding **1px 2px**, nowrap/ellipsis and overflow clipping. Event title/time/main each clip; location icons add another 11px plus 4px margin. Color fill remains visible, but identifying time/name/status is difficult with so little width.
- `.fc-more-link` becomes block-level, 10px, ellipsized; it has **no explicit 44px minimum hit area**. Exact height depends on inherited line-height and FullCalendar markup. It must be measured; no fabricated “14px measured” result is supplied.
- Day width is `(actual grid width − borders) / 7`, not `375 / 7`. Even with zero page inset, 375/7 ≈53.6px and 390/7 ≈55.7px are only upper bounds. Event width is smaller after cell margins/borders/padding. At 360px, seven separate 44px targets need at least 308px before all other spacing. Narrow month cells may need reduced phone insets or a full-width agenda access control to meet this requirement.
- Status owns fill/text/left accent; location is an icon, not another status color. Preserve legend meaning and textual status in accessible names/agenda. Dark scheduled/completed fills are both translucent blue, so color alone is especially inadequate. Contrast has not been measured across themes.

### Week and Day

- Week uses seven `timeGridWeek` columns. With content width `C` and time gutter `G`, usable day width is approximately `(C − G − borders) / 7`. At a hypothetical C=343px and G=50px, it is ~41.9px before borders; this is an illustration, **not a measured page width**. Simultaneous appointments shrink available targets further. Seven 44px columns need 308px plus gutter, insets and borders; stacked simultaneous events need more.
- `appointments-fullcalendar.css:313` sets time slots to **3rem (~48px)**; slot duration is not explicitly set in the app config; installed `node_modules/@fullcalendar/timegrid/index.js:20` defaults it to 30 minutes. That suggests ~96px per hour before borders, subject to actual computed layout. Do not describe current hour rows as measured short simply because the supplied screenshot did. Short-event CSS uses **1.75rem (~28px)** minimum event height, below 44px, and all phone events still receive 10px text.
- Day is the strongest structural baseline: one column avoids the seven-column squeeze. That supports the brief's assessment, but does not constitute visual confirmation. Short/overlapping appointment targets, internal scroll and toolbar still need attention. Increasing `eventMinHeight` alone can visually distort duration/overlap; use a readable agenda fallback for dense overlaps rather than stacking overlapping hit regions.

### Booking and detail dialogs

- Booking: `pages/partials/appointment-form-modal.blade.php:1` invokes `x-form-modal`; mobile shared CSS uses 12px overlay padding, max-height `100dvh − 24px`, a scrolling body, single-column form grids and stacked 44px footer buttons (`public/css/filament/form-modal.css:944`). This is existing mobile treatment.
- Gaps: shared close button is 2.2rem (~35.2px), input default 2.5rem (~40px)/14px text. Appointment AM/PM choices explicitly force 40px height (`appointments.css:1394`) and move to a second row ≤480px. Audit patient-picker rows, hour/minute fields, duration/type choices, validation wrapping, keyboard-open footer access and safe-area padding. Preserve draft recovery and submit locks; do not submit during recon.
- Detail: `.appt-detail-modal` is 620px capped at `100vw − 32px`; `.dc-body` stacks ≤767px and action rows adapt ≤480px. Close is already 44×44 (`appointments.css:1022`). There is **no card max-height/vertical scrolling rule in this stylesheet** while `.detail-card` has `overflow:hidden`; long notes/session history could put content/actions beyond a 667px viewport. Reproduce using existing long data before treating it as confirmed. A scoped `dvh` cap with a scrollable body is the likely direction.
- Both dialogs require actual opening at both widths, focus/close/backdrop checks, content-scroll checks and a software-keyboard test. These remain blocked by authentication.

### Initialization and feed invariants

`Appointments.php:128–134` pins year/month/day to today on mount and reads `PhysioUiPrefs::calendarView('day')`. **Fresh preference defaults to Day; a valid saved view cookie is respected.** Preserve both rather than forcing Day on every revisit. Navigation retains the therapist's chosen date after initial load.

`pages/appointments.blade.php:775` retains the `wire:ignore` calendar island. JS uses `events: (info) => $wire.getCalendarEvents(info.startStr, info.endStr)` (`appointments-calendar.js:173`), `appointments-updated` schedules refetch (`:346`), and `appointments-calendar-sync` drives `gotoDate`/`changeView` (`:313–355`). Date click currently opens booking; event click dispatches existing detail data. Do not silently replace date click with selection without choosing that behavior in the Month option.

Any mobile JS option must be gated by the same width boundary, restore desktop options on crossing back, keep visible range/date semantics and export range consistent, and clean up listeners on Livewire SPA teardown. Do not build a second event-fetching pipeline or duplicate calendar mount. A new list plugin is not currently installed/imported: installed packages are core/daygrid/timegrid/interaction, so a plugin dependency change is outside the present CSS/Blade/JS-config-only scope.

## Appointments Month/Week/Day mobile redesign options

These are review options, **not approved implementation**. Select a toolbar (T), Month (M), and Week (W) treatment. Day retains its current date/view semantics and gets the common toolbar plus readable targets.

### Toolbar options

| Option | Concrete phone layout | Tradeoffs and feed risk |
| --- | --- | --- |
| **T1 — explicit three bands (recommended)** | Band 1: Add Appointment + Search + Filters + Legends, each ≥44px. Band 2: Previous / Today / Next and date, with the date allowed its own line when needed. Band 3: equal-width Month/Week/Day tabs + 44px output button. Expanded search gets its own full-width line. Title/summary remains above. | Most predictable and discoverable; costs more vertical space than a menu. Primarily CSS/markup, lowest feed risk. At 360px label width may require shortening the mobile Add label with a full accessible name; do not shrink controls to fit. |
| T2 — compact actions menu | Band 1: date + Previous/Next/Today with controlled wrapping. Band 2: view tabs. Band 3: Add + Search + a labeled More menu containing Filters, Legends, and output. Show active-filter count on More. | Less permanent chrome; secondary actions take an extra tap, filter state easier to miss. Menu focus, positioning and labels add markup work; feed unchanged. |
| T3 — bottom action bar | Top: date navigation and view tabs; fixed bottom bar: Add, Search, Filters, More (Legends/output). Reserve bottom space in calendar/overlays. | Best thumb access and more top space, but keyboard, safe areas, nested scrolling and modal layering make it highest layout risk. No feed change, more invasive shell interaction. |

T1 is intentionally three clear bands, not a promise of exactly three rendered rows with all locales/font sizes/search states. Design for controlled wrapping at 360px.

### Month rendering options

| Option | Concrete rendering and interaction | Legibility / density / implementation risk |
| --- | --- | --- |
| **M1 — counts plus selected-day agenda (recommended)** | Day cells show date + appointment count and optional noninteractive status dots; no miniature patient-name pills. A count/day-summary control selects a date and opens a full-width agenda below the grid or in an accessible sheet. Agenda rows ≥44px show time, patient, textual status and open existing detail. Keep Add and empty-date booking reachable. | Best balance of month overview and readable details. Requires a deliberate distinction between selecting a summary and existing date-click booking. Medium JS/markup risk: derive rows from the existing calendar event cache, refetch through the same feed and synchronize filter/date changes; never request an independent range. If actual cell width cannot give a nonoverlapping 44px control at 360px, use a full-width date/agenda entry control rather than claiming undersized cells pass. |
| M2 — one short pill + large overflow entry | Retain grid and one abbreviated/truncated event per day, make event target ≥44px, and replace tiny +more with a labeled ≥44px action opening the day's details. Give full text to assistive technology. | Closest to current implementation and lowest renderer risk, but least readable names. Narrow cells may not fit 44px width; a pill plus a 44px more target makes month rows tall. Accept only after a 360px geometry prototype proves the target requirement; otherwise this option is not feasible. |
| M3 — month agenda replacing grid on phones | Keep Month tab and month navigation/range, show appointments grouped by date with full-width rows and clear empty-date booking access. Retain desktop month grid. | Highest text legibility/lowest overview density; easiest large targets. Highest implementation risk: app-owned presentation inside the island must synchronize with existing events, exports and empty/filter/loading states. A FullCalendar list-plugin approach would require a separately approved dependency scope expansion. |

### Week treatment options

| Option | Concrete layout | Tradeoffs |
| --- | --- | --- |
| **W1 — grouped week agenda (recommended)** | Week tab retains seven-day range and export; appointments are full-width rows grouped by day. Show date navigation and booking affordance even on empty days. | Readable and meets width targets without sideways scrolling; loses spatial duration comparison. Medium/high rendering work using the existing feed. No silent switch of the Week tab to Day semantics. |
| W2 — week overview + selected-day time grid | Noninteractive seven-day overview plus a full-width date selector; a selected day uses the existing Day-like time grid. Preserve week range state explicitly for Week navigation/export and agenda summaries. | Retains time positioning with large targets, but displays one day's detail at a time. State synchronization is more complex; server visible range must not accidentally shrink the week feed. |
| W3 — wide seven-day grid inside a scroller | Give each day a usable minimum width, retain time grid and scroll horizontally inside calendar. | Lowest structural change and good schedule comparison, but adds two-axis touch interaction and conflicts with a strict “no horizontal scroll at 360px” requirement. Not recommended under this brief; would need an explicit exception even if page-level overflow stays zero. |

**Recommended review choice: T1 + M1 + W1.** These recommendations do not pre-authorize a new list plugin or business logic. If avoiding new presentation logic is paramount, T1 can be developed first after approval, but that alone does not complete the Month/Week ergonomics requirement.

## Dashboard deep dive

- DOM order: three stat cards → Today's schedule → pending follow-ups → rail with Quick actions → Recent patients (`pages/dashboard.blade.php`). At phone widths the workspace is one column; pending follow-ups, not just the schedule empty state, also push Quick actions down. Keep visual and keyboard reading order aligned if a later decision moves Quick actions.
- Base dashboard gap is 24px, max-640 gap 20px; stats gap 12px, workspace/main/rail gaps 20px. Stats become three columns only at a 30rem `main` container; workspace becomes two columns at 52rem (`dashboard.css:56`, `:143`).
- Empty schedule: 24px top + bottom padding, 32px icon with 12px padding on each side (~56px box), 12px icon margin, title, 5.6px copy margin and explanatory sentence (`dashboard.css:609–644`). This accounts for roughly 160–170px of inner module height with typical line heights, before its parent header/list padding. **Estimate only**; no min-height enforces a measured tall module. A mobile horizontal icon/text arrangement with 12–16px vertical padding should reduce it without reducing touch targets.
- Target the schedule section specifically, e.g. `.physio-dashboard__panel[aria-labelledby='physio-dashboard-schedule-heading'] .physio-dashboard__empty`, rather than compacting every unrelated empty state globally. Add a `.physio-dashboard__schedule-empty` marker if that is clearer.
- Top header is a custom sticky LaralCN row, default minimum 4.25rem (~68px), with sidebar trigger/breadcrumb (“Physio” fallback), panel-page search, theme and avatar (`laralcn/shell-open.blade.php:125` onward). Avatar button is 2rem (~32px). At ≤640 theme trigger is 2.25rem (~36px) tall; ≤480 minimum width is 6.5rem (~104px). The label already hides under 960px. Actual clipping/search visibility at true 375px remains unverified. Appointments intentionally omits this header and has its own mobile sidebar trigger.

## Related touch-scroll bugs

**Background-attachment mitigation remains incomplete in source.** `laralcn-sidebar.css:754` now matches `(pointer: coarse), (any-pointer: coarse)`, so the old “coarse only” diagnosis in `physio-touch-scroll-recon.md` is partly stale. However its `background-attachment: scroll` is not important, while `.fi-body:has([data-physio-laralcn-shell])` / `.fi-layout` at `:384` and sidebar inners at `:466` use `fixed !important`. The body selector is also absent from the final override. Thus some fixed backgrounds survive even when the touch query matches. Actual Windows touch-scroll reproduction is still pending.

If header work already touches `laralcn-sidebar.css`, a **phone-only**, appropriately specific correction may overlap this task. Do not broaden a fix to touchscreen desktop/laptop widths: that would contradict the pixel-identical desktop/tablet constraint. Full Windows laptop remediation remains a separately scoped item.

**FullCalendar drag prevention: P2 note only.** Current `.fc-scroller` already has `touch-action: pan-y` (`appointments-fullcalendar.css:105`). Vendor interaction code still uses `preventDefault` during touch drag; the project's `eventClick` preventDefault at JS line 182 is a click handler, not the same global touchmove behavior. Keep editable/drag/drop semantics intact; no vendor changes or speculative drag fixes proposed.

## Cross-reference: `docs/[07] Skills/ui-audit.md`, items 9–18

This file was read as the requested checklist reference, not invoked as its autonomous implementation/commit loop. The explicit Phase-1-only and no-commit instructions take precedence.

| Item | Current evidence / remaining verification |
| --- | --- |
| 9 — Iconography | Heroicon/Physio icon components are present; location icons use masks. Check accessible names on live icon buttons. Decorative icon dimensions are not touch target dimensions. |
| 10 — Consistency | 40px calendar controls, 44px detail close, ~29.6px template card action, ~32px avatar/history action show inconsistent target guarantees. No cosmetic consistency work proposed. |
| 11 — Breakpoints | Existing 767/768 calendar boundary confirmed; Dashboard max640/container rules confirmed. Capture 360, 375, 390, 767, 768, 1024 and 1440 in later verification. |
| 12 — Horizontal scroll | Calendar overflow clipping exists but cannot prove content remains reachable. Income deliberately scrolls wide tables; Settings tabs also use a horizontal scroller in shared modal CSS at ≤480. Check document, shell and component overflow separately. Strict no-horizontal-scroll requires reflow, not hiding overflow. |
| 13 — Flexible grid | Dashboard uses named container queries; patient filters/templates/analytics already reflow. Main problem is event density within seven columns, not absence of all responsive grids. |
| 14 — 44×44 targets | Concrete source gaps above. Verify bounding boxes, pseudo-element hit regions, adjacency and overlap on controls, event/summary entries, popovers, modal choices and close buttons. |
| 15 — Layout shift | Calendar has a skeleton, boot events and min-height floors (240px ≤480, 280px ≤767, 520px ≥768). Check delayed feed/fonts and expanded-search transitions; no runtime shift score available. |
| 16 — Safe areas | Shell sidebar uses top/bottom `env(safe-area-inset-*)` at `laralcn-sidebar.css:671`. No such declarations found in appointment styles or shared form modal CSS. Physio view scan found no `viewport-fit=cover`; inherited final viewport meta remains to inspect. Do not edit shared layout without resolving panel isolation. |
| 17 — Sticky header | Custom shell header already sticky; Appointments intentionally immersive. No hide/reveal-scroll implementation is warranted by this mobile recon alone. Bottom-bar option would need keyboard/safe-area tests. |
| 18 — Density | Calendar squeezes names into 10px pills while dashboard empty schedule has stacked icon/copy padding. Proposed month agenda and schedule-specific compaction address opposite density problems. |

## Desktop/tablet isolation argument — conditional, not a pixel-diff result

1. Append all new CSS within `@media (max-width: 767px)`; preserve every existing base/tablet rule and token. At viewport widths ≥768px these new declarations are inapplicable, so **CSS-only changes cannot change those computed styles**. Any optional narrower container query must remain inside this max-width guard.
2. Scope calendar changes through `.appointments-page .appt-row2*`, `.appointments-page .appt-icon-btn`, `.appointments-page .nav-btn`, `.appointments-page .today-btn`, `.appointments-page .view-tab`, `.appointments-page .appt-fc-root .fc-*`. Never add standalone `.fc`, `.nav-btn`, `.search-input`, bare tags, or global `html/body` styling. Existing generic selectors are not a license to add new ones.
3. Scope Dashboard changes to `.physio-dashboard*`, and header fixes to `.physio-laralcn-shell__header*` / `.physio-laralcn-shell .physio-theme-selector__trigger`. Remaining pages use `.patients-page`, `.exercises-page`, `.templates-page`, `.analytics-page`, `.is-page`, `.physio-subscription*`, `.tm-settings-page`, and `.fi-panel-physio .notif-page` as appropriate.
4. Teleported booking/detail overlays need unique Physio/appointment markers on their rendered overlay; use the existing `modal-class` extension point. Do not modify shared `.tm-*`/notification assets. Verify the marker survives teleport and does not unintentionally affect the patient appointment chain.
5. A class-only Blade addition can preserve layout, but reordered markup, duplicated controls, new wrappers, changed text, and JS options **are not proven harmless by a media query**. T1 should prefer mobile CSS grid placement using existing DOM. Options with alternate content must demonstrate unchanged desktop DOM presentation/accessibility and avoid unguarded option changes.
6. JS mobile options must be inactive on fresh desktop load and fully restored after phone→tablet resize; keep selected date/filter/feed behavior unchanged. This is especially important because existing `dayMaxEvents` is chosen at construction.

The argument above establishes a workable isolation strategy. Only deterministic before/after captures can satisfy the requested pixel-identical hard gate; none have been produced yet.

## Remaining gates and handoff

Before treating Phase 1 as complete:

- Obtain an authenticated local session/working challenge path; capture all ten pages at 375×667 and 390×844. Record route, theme, browser version, root font size, viewport/DPR, date, filters and data state with each screenshot.
- Capture all calendar views, expanded search/filter/legend states, a Month overflow day, dense Week overlaps, booking and long detail dialogs. Use existing demo data; do not create appointments or open unread notifications as a shortcut. If suitable records are absent, record that gap rather than fabricate live evidence.
- Measure actual event/more-link dimensions, Week gutter/columns/slot heights, toolbar row rectangles, schedule module height, Quick actions/Recent patients positions and header targets. Test 360px overflow and keyboard/safe-area behavior. Verify no stateful writes were triggered by inspection.
- Save a desktop/tablet before baseline for every proposed touched page (768, 1024, 1280/1440 as applicable), including theme and deterministic date/data. Mark dynamic regions explicitly; do not hide unexplained pixel differences.

**STOP before implementation.** Review T1/T2/T3, M1/M2/M3 and W1/W2/W3 and explicitly approve the selected combination and corrected view-file scope. A selection does not erase the missing visual baseline; complete it before Phase 2 changes.

After explicit approval, retain the supplied verification gates: before/after phone captures; pixel-identical desktop/tablet comparisons; every interactive target on touched pages ≥44×44; no horizontal scrolling at 360px; unchanged `wire:ignore`/range feed/`appointments-updated`; no domain-layer edits. Keep logical changes separated for Najdi to commit; this agent must not commit, stage, or push.

Full Pest baseline belongs to the implementation verification gate and was **not run for this read-only document**. When authorized implementation reaches that gate, first run `docker top myproject-app-1 | grep artisan` to avoid a concurrent testing database collision, then `docker compose exec app php artisan test` without `--parallel`. Require two consecutive identical complete runs with exact pass/fail/skip counts. Report the named pre-existing `PatientProfilePageTest` line-368 failure separately and exclude it from acceptance counts as instructed; preserve raw counts/output too. Do not claim a regression without the requested controlled baseline comparison. No stash, reset, migration, or test-data mutation was performed here.

Existing unrelated service/test edits and `reminder-stale-time-audit.md` were left untouched. During recon an additional unrelated `PatientDashboardTest.php` modification appeared; it was also left untouched.
