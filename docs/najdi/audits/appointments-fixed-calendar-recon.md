# Appointments page, pass 2: fixed calendar recon

Phase 1, read-only. Date: 2026-11-20. Branch: `work/from-play`. Nothing was rendered or run, so every number comes from source. Values marked *derived* are worked out from CSS and were not measured. FullCalendar's own CSS and JS defaults were not read, because neither copy has `node_modules`.

**Roots**
- MAIN = a `git archive main` copy in the session scratchpad.
- REPO = `/home/user/myproject`.

**MAIN files**
- `APPT_CSS` = `MAIN/public/css/filament/Physio/Pages/appointments.css`
- `FC_CSS` = `MAIN/public/css/filament/Physio/Pages/appointments-fullcalendar.css`
- `JS` = `MAIN/resources/js/filament/appointments-calendar.js`
- `BLADE` = `MAIN/resources/views/filament/physio/pages/appointments.blade.php`
- `SHELL_CSS` = `MAIN/public/css/filament/Physio/laralcn-sidebar.css`
- `SHELL_BLADE` = `MAIN/resources/views/filament/physio/laralcn/shell-open.blade.php`
- `PANEL_CSS` = `MAIN/public/css/filament/Physio/physio-panel.css`

**REPO files**
- `Calendar.tsx`, `CalendarFrame.tsx` and `fullcalendar.css` are in `resources/js/spa/components/common/canvas/calendar/`.
- `AppointmentsHeader.tsx` and `AppointmentsToolbar.tsx` are in `components/common/appointments/`.
- The page is `pages/physio/AppointmentsPage.tsx`.

## Headline findings

1. **Why React scrolls.** The calendar height is a constant, `Math.max(600, innerHeight − 260)` (`Calendar.tsx:24`, used at `:92`). It is read only on render, and no flex chain runs from the shell to the card. Three things follow:
   - Anything above the calendar that is taller than the guessed 260 px pushes the card down, and the shell body scrolls. Examples are the toolbar wrapping, the search opening to `w-64`, or the week layout switch.
   - A resize leaves the height stale.
   - Month rows overflow too. At 1440×900 a row is about 99 px, but three chips plus the day number and "+N more" need about 103 px (*derived*). That is the "rows grow" you saw.
2. **Production hides the top bar on this page.** `SHELL_BLADE:17-20` flags the appointments route as immersive, and `:151` and `:226` skip the header. Production therefore has 68 px more height than React will. Your rule 7 keeps the React top bar, so the calendar budget is smaller than production's. See Q1.
3. **Production can clip.** The 520 px floor (`FC_CSS:74-81`) sits inside `overflow: hidden` parents with `min-height: 0`. On a short window production probably clips the card instead of scrolling (*derived*). Your A5 asks for a page scroll instead, which is better, and the plan below does that.
4. **Some of the reported differences are not in the source.**
   - The week header row is `#f9fafb` in both.
   - Production's icon buttons are not white. They are `#f9fafb` with a `#f3f4f6` border, against React's `#f3f4f6` with a `#e5e7eb` border.
   - Desktop control heights differ by 2 px at most.

   The "bigger and heavier" look comes from the radius (12 px against 8 px), the glyphs (16 px muted against 14 px foreground), Today's white fill with a shadow, and React's looser vertical spacing. This should be measured in the browser before sizes are changed (see Q6).

---

## 1. How production sizes the calendar

**FullCalendar options** (`JS:514-551`)

| Option | Value | Line |
|---|---|---|
| `height` | `'auto'` at ≤767 px, otherwise `'parent'` | `JS:530`, re-applied every render `JS:219-222` |
| `expandRows` | `!isTimeGrid`: true in Month, false in Week and Day | `JS:531` |
| `dayMaxEvents` | 3 above 480 px, 1 at or below; read once | `JS:551` |
| `scrollTime` | `08:00:00`, fixed | `JS:535` |
| `slotMinTime` / `slotMaxTime` | `06:00` / `24:00` | `JS:533-534` |
| `slotDuration` | not set (FullCalendar default, 30 min) | |
| `fixedWeekCount` / `showNonCurrentDates` | true on desktop | `JS:525-526` |
| `contentHeight`, `aspectRatio`, `dayMaxEventRows` | not set | |

The page has no ResizeObserver and no `calc(100vh)`. FullCalendar handles window resize itself, because the height is `'parent'`.

**CSS chain at 768 px and up**
- `.appointments-page`: flex column, `flex: 1 1 auto`, `min-height: 0`, padding 0. Its ancestors are flex with `min-height: 0` too (`APPT_CSS:42-59`).
- `.cal-card` (`BLADE:825`): `#fff`, 1 px `#e5e7eb` border, radius 12 px, `overflow: hidden`, no padding (`APPT_CSS:443-448`).
- `.cal-card--timegrid`: flex column, `flex: 1 1 auto`, `min-height: 0`, `overflow: hidden` (`APPT_CSS:453-459`).
- `#appt-fullcalendar.appt-fc-root`: `flex: 1 1 auto`, `min-height: 0`, `overflow: hidden`, and a 520 px minimum at 768 px and up (`APPT_CSS:467-486`, `FC_CSS:74-81`).
- `.appt-fc-root .fc { height: 100% }` (`FC_CSS:96-98`).
- The document is `html, body { overflow: hidden; height: 100dvh }` (`SHELL_CSS:584-590`). The shell body is `overflow-y: auto` but does not scroll, because the page shrinks.

**Minimum calendar height**

| Viewport | Minimum | Line |
|---|---|---|
| 768 px and up | 520 px | `FC_CSS:74-81` |
| 481–767 px | 280 px | `FC_CSS:84-88` |
| ≤480 px | 240 px | `FC_CSS:90-94` |

**What scrolls**
- **Month:** nothing. Rows stretch to fill (`expandRows`).
- **Week and Day:** only the time grid (`.fc-scroller`). The day header stays fixed, and the grid opens at 08:00.
- **≤767 px:** the height is `auto` and the whole page scrolls (`APPT_CSS:1775-1785`).

*Derived* at 1440×900:
- The calendar root is about 758 px.
- Month rows are about 119 px each (six weeks plus a 44 px header).
- Week shows about 7.4 hours without scrolling.

## 2. How React sizes it today

**Options** (`Calendar.tsx:81-121`; the page only passes events, callbacks and the initial view and date)

| Option | Value | Line |
|---|---|---|
| `height` | ≤767 px: `'auto'`; otherwise `max(600, innerHeight − 260)` px | `:24`, `:92` |
| `expandRows` | `!isTimeGrid` | `:116` |
| `dayMaxEvents` | 3, or 1 at ≤480 px | `:21`, `:103` |
| `scrollTime` | browser-local hour − 1 when that hour is 7–17, else `08:00` | `:27-30`, `:98` |
| `slotMinTime` / `slotMaxTime` / `slotDuration` | `06:00` / `24:00` / `00:30` | `:94-96` |
| `slotLabelInterval` | `01:00` | `:97` |
| `eventMinHeight` | 26 | `:99` |
| `fixedWeekCount` / `showNonCurrentDates` | `!phone()` | `:88-89` |

The page's `{...options}` is spread after the defaults (`:121`), so the page can override `height` without changing `Calendar`.

**Wrapper chain**

| # | Element | Classes | Effect |
|---|---|---|---|
| 1 | `[data-shell-body]` | `min-h-0 flex-1 overflow-y-auto … pb-16 md:pb-0` (`AppShell.tsx:181`) | **This is what scrolls.** |
| 2 | padding box | `box-border w-full min-w-0 px-page-gutter py-4` (`:182`) | Block, not flex. |
| 3 | `Page` | `flex min-w-0 flex-1 flex-col gap-6` (`layout/Page.tsx:5`) | `flex-1` does nothing, because the parent is not flex. |
| 4 | `CalendarFrame` | `overflow-hidden rounded-xl border bg-card shadow-card` (`CalendarFrame.tsx:6`) | No height. |
| 5 | toolbar strip | `border-b px-4 py-3` (`:7`) | Inside the card. |
| 6 | body, `#appointments-calendar`, `.appointments-page`, `.appt-fc-root` | no sizing | |
| 7 | `.fc` | inline px height | |

**Why the page scrolls:** see headline 1.

Also note `scrollTime`. It reads the browser's local hour while the grid runs on wall-clock UTC (`:28` against `:85`), so the first scroll is off when the browser's zone differs from the clinic's.

## 3. The shell

All values are at 1024 px and up, on the appointments route.

**Route flags** (`PhysioShell.tsx:28-31, 40-43`): width `full`, header `full`, search shown, variant `inset`.

**Root and inset**
- Root: `h-svh min-h-0 overflow-hidden` (`layout/Sidebar.tsx:110-114`).
- Main column at md and up: `m-2`, 1 px border, `overflow-hidden` (`ui/sidebar.tsx:312-314`, `Sidebar.tsx:145-155`).

**Top bar:** `py-3` + a 36 px search button + a 1 px border = **61 px** (*derived*; `AppShell.tsx:158-161`, `PanelPageSearch.tsx:62`).

**Shell body**
- Classes as in section 2. Its parent is `relative flex min-h-0 flex-1 flex-col` (`AppShell.tsx:180`).
- Height: 100svh − 16 (margin) − 2 (border) − 61 (top bar) = **100svh − 79 px**.
- Page box after the 16 px top and bottom padding: **100svh − 111 px**.

**Mobile nav:** fixed, about 58.6 px tall, hidden at md and up. The body has `pb-16` below md (`MobileNav.tsx:62`, `AppShell.tsx:181`).

**Existing ways for a page to fill the height:** there are none in the shell. The nearest patterns are:
- The case page uses `[data-shell-body]` as its scroller and publishes `--case-scroller-h` (`CaseSessionList.tsx:15-35`).
- `app.css:102-104` is the only page-scoped override of the shell body: `[data-shell-body]:has([data-case-sticky-scope])`.

**Options**
- **A (recommended).** Add a `fill` flag to `AppShell`, set in `PhysioShell` only for `/physio-dashboard/appointments`, and only from `lg` up.
  - In fill mode, the padding box becomes `flex min-h-0 flex-1 flex-col`. The shell body stays `overflow-y-auto`, so a window shorter than the 520 px floor scrolls the page (your A5) instead of clipping as production does.
  - The page then needs kit props, because pages cannot use `flex-1`, `min-h-0` or `h-*` (section 7): `<Page fill>`, a `fill` layout for the calendar card, and `height: '100%'` passed through `Calendar` options.
  - The 260 px guess and the stale-on-resize problem go away, because FullCalendar's `'parent'`/`'100%'` handles resize, sidebar collapse and view switches.
- **B.** A page CSS file with `[data-shell-body]:has([data-appointments-fill])`, which mirrors the case-page rule. This works, but it puts layout in a CSS selector that is coupled to the page. A is more explicit and easier to test.
- **C.** `h-[calc(100svh-79px)]` in the page is blocked by `DesignSystemContractGuardTest.php:386-412`, and it would duplicate the shell's measurements.

## 4. Header and toolbar sizes (desktop)

**Structure**
- Production: the title row and the toolbar sit on the page background (`#f8fafc`). Only the calendar is in the card.
- React: the title row is outside the card, the toolbar is inside it (`CalendarFrame.tsx:7`).

**Page gutter**
- Production: 12 px top, 16 px bottom; inline 20 px, or 24 px at 1280 px and up (`SHELL_CSS:645-653`).
- React: 16 px top and bottom; inline 24 px at 768 px and up.

| Element | Production | React today |
|---|---|---|
| Title | 28 px / 700, tracking −0.03em, line-height 1.25 (`PANEL_CSS:175-196`) | Same (`AppointmentsHeader.tsx:20`) |
| Title row gap / margin below | gap 10 px × 16 px; 10 px below (`APPT_CSS:132-142`) | gap 12 px × 16 px; 24 px to the card (`Page` `gap-6`) |
| Stats strip | padding 10 px 16 px; gap 6 px × 14 px; radius **12 px**; 1 px `#e5e7eb`; `#fff`; about 38 px tall (`APPT_CSS:96-106`) | padding 10 px 16 px; gap 14 px; radius **16 px** (`rounded-xl`) (`AppointmentsHeader.tsx:24`) |
| Strip label / value | 12 px / 500 `#6b7280`; 16 px / 700 `#1a6b9e`, line-height 1 | 12 px / 500 `#667085`; 16 px / 700 primary; gap 6 px |
| Add Appointment | 36 px min, padding 8 px 16 px, 13 px / 500, radius **8 px**, gap 6 px, hover `#155a7f` (`APPT_CSS:297-314`) | `h-9` (36 px), `px-4`, 13 px / 500, radius **12 px**, gap **8 px**, 16 px icon, hover 90% (`AppointmentsToolbar.tsx:127-131`) |
| Icon buttons | 32×32, radius **8 px**, bg `#f9fafb`, border `#f3f4f6`, **14 px** icon in `#0f172a`; hover border primary/35, bg `#f3f4f6`, text primary; active: primary border and text, bg `#e8f2f8` (`APPT_CSS:234-259`) | 32×32 (`size-8`), radius **12 px**, bg `#f3f4f6`, border `#e5e7eb`, **16 px** icon in muted `#667085`; hover border primary/35, text primary; active as production (`ToolbarIconButton.tsx:47-55`) |
| Previous / Next | 32×32, radius 8 px, bg `#f9fafb`, border `#e5e7eb`, 16 px chevrons, hover `#f3f4f6` (`APPT_CSS:497-504`) | `ToolbarIconButton`, as the icon buttons above |
| Today | padding 5 px 12 px, about **30 px**, radius 8 px, bg `#f9fafb`, border `#e5e7eb`, 13 px, no shadow (`APPT_CSS:505-509`) | `outline`, `h-8` (**32 px**), `px-3`, radius 12 px, bg `#fff`, **`shadow-xs`**, 13 px / 500 (`:150-151`) |
| Period label | 13 px / 600, nowrap (`APPT_CSS:490-496`) | Same, plus a spinner (`:154-156`) |
| View switch track | padding 3 px, gap 2 px, `#f3f4f6`, radius 8 px; about 34 px (`APPT_CSS:510-513`) | `variant="track"`: padding 3 px, `bg-muted`, radius `rounded-lg` (12 px), gap 2 px (`SegmentedControl.tsx:44,54`) |
| View tab | padding 5 px 14 px, 13 px / 400, radius 6 px, `#6b7280`; active `#fff`, weight 500, 1 px `#e5e7eb` border (adds 2 px) (`APPT_CSS:514-521`) | padding 5 px 14 px, 13 px / 400, radius `rounded-md` (**10 px**); active card bg, 1 px border, weight 500 |
| Gaps inside the toolbar | 8 px everywhere; groups space-between (`APPT_CSS:191-229`) | 8 px; end group `lg:ms-auto`; wraps with a 12 px row gap (`:125-146`); the filter wrapper adds its own `gap-3` (`layout/Toolbar.tsx:12`) |
| Toolbar to calendar | 12 px margin (`APPT_CSS:191-198`) | Inside the card: 12 px padding plus a 1 px border, then the grid |
| Card | radius **12 px**, 1 px `#e5e7eb`, no shadow, no padding | radius **16 px**, 1 px border, **`shadow-card`**, no padding |

*Derived* vertical budget above the calendar:

| | Production | React (target) |
|---|---|---|
| Top padding | 12 px | 12 px |
| Title row and gap | 38 + 10 px | 38 + 10 px |
| Toolbar and gap | 36 + 12 px | 36 + 12 px |
| **Total** | **108 px** | **108 px** |

With the React top bar (79 px) and 16 px bottom padding, the calendar at 900 px tall is about **697 px** (production: about 758 px).

Radius tokens are confusing here. `rounded-lg` resolves to 12 px and `rounded-md` to 10 px in this token set (`tokens.css:99, 416`), so production's 8 px is closer to `rounded-sm`. Check this in the browser.

## 5. Week and Day

| Item | Production | React today |
|---|---|---|
| Header row bg | `#f9fafb` (`FC_CSS:111-115`) | `#f9fafb` (`fullcalendar.css:15, 106-110`); dark mode transparent |
| Header height / padding | min 44 px; padding 6 px 8 px | Same (`:16, 112-127`) |
| Weekday / date | 11 px / 600 uppercase, tracking 0.04em, muted; date 12 px / 600 | Same (`:513-534`) |
| **Today's header cell** | **bg `rgba(26,107,158,.08)`**; name and date `#1a6b9e` (`FC_CSS:158-165`) | **transparent** (`:544-546`, which overrides `:129-131`); text brand |
| Today column tint | 8% brand in Week **and Day** (`FC_CSS:200-203`) | 8% brand in Week; **Day resets it to transparent** (`:549-551`) |
| Past columns | no tint | `#f8fafc` gradient (`:571-573`), not on production |
| Axis bg / label | `#f9fafb`; 11 px, `#6b7280`, tabular; **no transform**, so FullCalendar's default puts the label at the top of its slot, under the line | 11 px muted; **`transform: translateY(-50%)`** and `padding-inline-end: 10px` (`:560-565`) |
| First label clipped | no | **yes.** `translateY(-50%)` centres the label on the hour line, so the top half of the first visible label is cut off by the scroller edge |
| Slot height | 48 px per 30 min (`FC_CSS:328-330`) | 48 px (`:17, 291-293`) |
| Hour / half-hour line | `#e5e7eb` / solid `#f3f4f6` (`FC_CSS:319-326`) | `#e5e7eb` / **dashed** `#f3f4f6` (`:282-289, 567-569`) |
| Now line | `#155a7f`, line and arrow (`FC_CSS:304-311`) | `--brand-deep` `#155a7f`, 2 px top border; the arrow is not styled (`:271-274`) |
| Event minimum height | 1.5 rem; 1.75 rem on the harness | 26 px option; 28 px on the harness; 20 px on the main |
| Opening scroll | fixed 08:00 | now − 1 h (see section 2) |

## 6. Month

| Item | Production | React today |
|---|---|---|
| Row rule | `expandRows`, 6 fixed weeks, height `'parent'`: equal rows, about 119 px at 900 px tall | `expandRows`, 6 weeks, a px height: about 99 px at 900 px tall, so 3 chips overflow and the row grows or scrolls |
| Chip | 12 px / 500, title 600, padding 2 px 6 px, radius 6 px, 3 px start border, no end border; height from content (`FC_CSS:217-243`) | Same font, padding, radius and border; laid out as a row with time first and a 6 px gap; 2 px top margin; about 21 px each (`:187-210, 618-660`) |
| Day number | 12 px / 600, padding 4 px 6px | Same (`:158-164`) |
| Today | number in a 24 px circle, `#1a6b9e`, white; cell tinted 8% | Same (`:166-181`) |
| "+N more" | `#1a6b9e`, 600, 11 px (`FC_CSS:366-370`) | Same (`:328-332`); popover radius 10 px |
| Limit | `dayMaxEvents: 3` | `dayMaxEvents: 3` |

The chip styles already match production, so the month problem is the height. Even with fill, the 520 px floor gives (520 − 44) / 6 ≈ 79 px a row, and 3 chips do not fit. `dayMaxEvents: true` fits as many chips as the row can hold and shows "+N more" for the rest, so rows never grow at any height. See Q4.

**Below 1024 px**
- Production: Week is an agenda with an Agenda / Week grid switch. At ≤767 px, Month shows count buttons and a day list, and Day stays a time grid with height auto.
- React: the same (`AppointmentsPage.tsx:100-102, 228-237, 345-360`). Nothing changes here.

## 7. Shared components that would change, and who else uses them

| Component | Planned change | Other users |
|---|---|---|
| `AppShell` (`shells/shared/AppShell.tsx`) | new `fill` prop, default off | every shell (physio, admin, patient); only appointments sets it |
| `PhysioShell` | set `fill` for the appointments path | none |
| `Page` (`layout/Page.tsx`) | new `fill` prop, default off | about every page; none passes it |
| `CalendarFrame` | toolbar slot moves out of the card; add a fill layout | **appointments only** |
| `Calendar` | none needed: the page passes `height` through options. The 260 px default stays for the dev showcase, or goes if A is accepted. | AppointmentsPage, `_dev/ComponentsShowcase.tsx:689` |
| `fullcalendar.css` | today header tint, Day today tint, axis label position, solid half-hour lines, past gradient | Calendar only: appointments and the dev showcase |
| `ToolbarIconButton` | new `tone`/`size` variant for production's 14 px glyph, `#f9fafb` bg and 8 px radius; default unchanged | `AppointmentsToolbar` (5 uses), `FilterBar` `moreIconOnly` (only appointments passes `moreIconOnly`) |
| `SegmentedControl` | new `size` for `track` (radius 8 / 6 px) | `track` is used by `AppointmentsToolbar` and `WeekAgenda`; other variants are used in about 20 places and are untouched |
| `Button` | prefer no change: Add Appointment and Today become `ToolbarButton`-style kit parts in `components/common/appointments/` | 119 files |
| `AppointmentsHeader`, `AppointmentsToolbar` | gaps, radius, strip | appointments only |
| `FilterBar` | none expected | 25 pages |

## 8. Tests that pin the current layout

- No test pins a class, a height or a FullCalendar option on this page.
- `AppShell.test.tsx:45-64` pins the body and padding-box classes per width. It needs a fill case; the existing cases stay.
- `PhysioShell.test.tsx:103-113` keeps the full header on appointments. It stays green.
- `AppointmentsPage.test.tsx`:
  - `:457-497` pins the `hidden` attribute on `#appointments-calendar` below and above 1024 px. Keep the id.
  - `:164-175` pins the stat `title` attributes, and `:191-203` the period label text.
  - Behaviour tests (`:74-224`, `:468-530`) are unaffected.
- `SegmentedControl.test.tsx:38-47` pins `tint` and `md`, not `track`.
- `MonthGrid.test.tsx` is not involved: MonthGrid is used only by `AppointmentsChainPage`.

**Guards that apply**
- Pages: layout-only classes (`DesignSystemContractGuardTest.php:386-412`) and no `style=` (`InlineStylesGuardTest.php:83-87`).
- `Calendar.tsx` may hold one `style=` (`InlineStylesGuardTest.php:33`).
- Kit files: no `className` or `style` props (`ComponentKitGuardTest.php:226-252`).
- New selectors in `fullcalendar.css` must match printed classes, and every new `var(--x)` must be defined (`CssReachabilityGuardTest.php:74-115`).
- Hex is allowed in `fullcalendar.css` (`PortalTokenGuardTest.php:25-31`), but tokens are preferred.
- Markup ceilings: `AppointmentsPage.tsx` holds 6 bare `<p>` and 1 variant ternary. Lower the ceiling if either count falls.
- Logical properties only.

## 9. Risks and open questions

**Q1. Top bar.** Production removes the top bar on this page, but your rule 7 keeps it. The React calendar will be about 60 px shorter than production at the same window size, and Month rows about 10 px shorter. I'll keep the top bar unless you say otherwise.

**Q2. Short windows.** Production clips. With option A, React scrolls the shell once the calendar would fall under 520 px, which is about a 631 px window. At 720 tall the calendar is about 517 px, so it hits the floor and scrolls by a few px. Options: lower the floor to 480 px, or accept that. **I propose a 480 px floor**, so 720 does not scroll.

**Q3. Opening scroll time.** Your A4 says "the same start time as today". React today uses now − 1 h, and production uses 08:00. I'll keep React's behaviour, and I'll fix the browser-zone and UTC mismatch only if you want it (it is a one-line change).

**Q4. Month overflow.** I propose `dayMaxEvents: true`, so rows never grow at any height. Production uses a fixed 3, which only works because production's rows are taller.

**Q5. View tab active border.** Production's active tab adds a 1 px border and moves by 2 px. Copy it exactly, or keep the size stable with a box-shadow ring? **I propose the ring**, which looks the same with no jump.

**Q6. "Bigger controls."** The source heights match production to within 2 px. Before changing sizes, Phase 2 will measure the computed sizes in the browser at 1600 px against your production screenshots. If the source is wrong somewhere (for example a `max-lg` touch class applying at 1600 px), the measurements win.

**Q7. Header row colour.** Both use `#f9fafb`. The real difference is today's cell: transparent in React, tinted on production. I'll change only today's cell. If your screenshot still shows a darker row, it is dark-mode or theme related, and I'll check it in the browser.

**Q8. React-only styling.** React adds a past-column gradient and dashed half-hour lines, which production does not have. I propose removing both to match production.

**Risks**
- `AppShell` is shared by every shell. `fill` must default off, and `AppShell.test.tsx` must prove the other cases are unchanged.
- `height: '100%'` needs every ancestor in the chain to have `min-h-0`. A missing link brings back the page scroll. Verify with `scrollHeight === clientHeight` on `[data-shell-body]`.
- The week agenda and the error state sit inside the card above the grid. In fill mode they must not push the grid past the floor.
- FullCalendar's internal CSS was not read. The default axis label alignment and chip margins are assumed from FullCalendar 6.1 behaviour.
- A `DesignSystemTokenGuardTest.php:62` exemption names `appointments-fullcalendar.css`, which does not exist in REPO. This is harmless, but stale.
