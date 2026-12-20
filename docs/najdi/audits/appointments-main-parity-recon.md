# Appointments page: `main` parity recon (React SPA)

Phase 1, read-only. Date: 2026-11-20. Branch: `work/from-play`.
Sources: `main` read through `git archive main` into a scratch copy; nothing checked out. React read from the working tree.

**Blockers for Phase 2 (decide before approving):**

1. **Export has no backend on this branch.** `main` exports Day, Week and Month PDFs through `POST /physio-dashboard/exports/appointments/{day|week|month}` and `ExportAppointments{Day,Week,Month}PdfAction`. None of these actions or routes exist on `work/from-play`, and React has no export today (the brief's "Day PDF export" is not a current React feature). The export button cannot be wired without a backend change. The proposal is to leave it out.
2. **"Today" changes the view on `main`.** `goToday()` always switches to Day view. The brief says "Today jumps to the current date in the current view". The proposal follows the brief, as a deliberate difference.
3. **Stats week ≠ calendar week.** The stats count a Monday–Sunday week, while the calendar and week export use a Sunday-first week. This is inherited unchanged: the API already returns these numbers.

---

## 1. `main`: Filament appointments page

| Piece | Path on `main` |
|---|---|
| Page class | `app/Filament/Physio/Pages/Appointments.php` (`getHeading()`/`getSubheading()` return null, H1 is in Blade) |
| Blade | `resources/views/filament/physio/pages/appointments.blade.php` (+ `partials/appointment-detail-modal`, `appointment-form-modal`, `physio/livewire/appointment-booking-modal`) |
| JS | `resources/js/filament/appointments-calendar.js` (FullCalendar build, options L514-661) |
| CSS | `public/css/filament/Physio/Pages/appointments.css` (1903 lines), `appointments-fullcalendar.css` (720 lines); tokens `Physio/theme-tokens.css`, `Physio/physio-panel.css` |
| Stats | `app/Domains/Appointments/Actions/GetTherapistAppointmentStatsAction.php` |
| Export | `ExportAppointments{Day,Week,Month}PdfAction.php`, views `appointments/{day,week,month}-print.blade.php` |
| Strings | Hard-coded English in Blade; no lang keys. No RTL / `dir` handling. |

### Header (row 1, `.appt-row1`: flex, wrap, gap 10px 16px)

| Element | Label | Styling |
|---|---|---|
| H1 `.appointments-page__title` | "Appointments" | 28px / 700, letter-spacing -0.03em, `--physio-text` |
| Stats strip `.appt-stat-strip` (`role=group`, `aria-label="Appointment summary"`) | `Today N · Remaining N · Missed N` | flex baseline, gap 6px 14px, padding 10px 16px, bg `--tl-panel-surface` #fff, 1px `--tl-panel-border` #e5e7eb, radius 12px. Label 12px/500 #6b7280; value 16px/700 accent #1a6b9e; separator `·` in border colour |

### Toolbar (row 2, `.appt-row2`: space-between, wrap, gap 10px)

Start (`.appt-row2__left`, gap 8px):

| Element | Icon | Behaviour | Styling |
|---|---|---|---|
| `button.btn-add` "Add Appointment" | `plus` | Opens create modal on the calendar anchor date, 9:00 AM, 45 min, follow-up, clinic | bg #1a6b9e, #fff, radius 8px, padding 8px 16px, 13px/500, min-height 36px, hover #155a7f |
| Search `button.appt-icon-btn.appt-search-trigger` (title/aria "Search patient") | `search` | Expands inline into an input (not a modal) | see §5 |
| Filter `button.appt-icon-btn` (title/aria "Filters") | heroicon funnel | Dropdown with Status and Location selects | `--active` state: primary border/text, bg #e8f2f8 |
| Info `button.appt-icon-btn` (title/aria "View legends") | `info-circle` | Opens "Appointment legends" modal | |

`.appt-icon-btn`: 32px square (40px ≤767, 44px ≤1023), 1px `--appt-border-soft`, radius 8px, bg `--appt-surface-muted`; hover border rgba(26,107,158,.35), colour primary.

End (`.appt-row2__right`, gap 8px, `margin-left:auto`):

| Element | Behaviour | Styling |
|---|---|---|
| `button.nav-btn` prev / next (aria "Previous"/"Next") | ±1 month (day clamped), ±7 days, ±1 day | 32px square, radius 8px, 1px `--appt-border`, bg surface-muted |
| `button.today-btn` "Today" | `goToday()`: **switches to Day view** and today | padding 5px 12px, radius 8px, 13px |
| `span.cal-title` period label | Short label, full label as `title` tooltip | 13px/600 heading colour, nowrap |
| `.view-tabs` (`role=tablist`) Month / Week / Day | Changes view, remembers it in a cookie | track bg `--appt-border-soft` #f3f4f6, radius 8px, padding 3px, gap 2px; tab 5px 14px, 13px, radius 6px, muted; **active** bg #fff, heading colour, 500, 1px border |
| Export `appt-icon-btn appt-export-btn` | Per-view PDF (see §7) | `printer` icon |

Calendar: see §8-§10.

## 2. React: current page

| Piece | Path |
|---|---|
| Route | `resources/js/spa/router.tsx:159`, `/physio-dashboard/appointments` (shell `PhysioShell.tsx:47-48`) |
| Page | `resources/js/spa/pages/physio/AppointmentsPage.tsx` (526 lines) |
| Frame | `components/common/canvas/calendar/CalendarFrame.tsx` (card, toolbar, centred title) |
| Calendar | `components/common/canvas/calendar/Calendar.tsx` (`calendarDefaults()` :63-92, `eventCard` :50-61, `dayHeader` :37-46) |
| Calendar CSS | `components/common/canvas/calendar/fullcalendar.css` |
| Children | `FilterBar`, `FilterSelect`, `Combobox`, `Popover`, `SegmentedControl`, `LegendGroup`, `FormModal`, `ConfirmModal`, `Drawer`, `ErrorState`, `appointments/CalendarBookingFields.tsx`, `appointments/AppointmentDetailModal.tsx`, `appointments/appointmentDetail.ts` |
| API / hooks | `lib/api/physio/appointments.ts` (`fetchCalendarFeed`, `useCreateCalendarAppointment`, `useMoveCalendarAppointment`, `useSetAppointmentStatus`, `useDeleteCalendarAppointment`, `useCalendarPatientSearch`, `useBookingRequests`, `useRememberCalendarView`), `useFormModal`, `useSearchParams` (`?date`, `?book`, `?booking_requests`) |
| Translations | `lang/{en,ar}/physio.php` `appointments_page` (:62-~150), `appointment_status`, `appointment_detail`; `lang/en/kit.php` (`calendar`, `filter_bar`) |
| Library | `@fullcalendar/react` ^6.1.22, core/daygrid/timegrid/interaction ^6.1.21 (same family as `main`) |
| Unused here | `AppointmentLegend.tsx` and `MonthGrid.tsx` (both used by `patients/AppointmentsChainPage.tsx`; not dead). `appointment-palette.css` is not used by calendar events. |

Unused translation keys already present: `physio.appointments_page.{today,remaining,this_week,missed,appointment_summary,requests}` (en :68-72).

## 3. Side by side

| `main` element | React has it? | Where in React | Difference |
|---|---|---|---|
| H1 "Appointments" | No (only `usePageMeta` title) | — | Add H1 |
| Stats strip Today/Remaining/Missed | No | Data present in `meta.stats` of `/api/physio/calendar`, unread | Add, no backend needed |
| "Add Appointment" button | No | Booking only via `dateClick` or `?book=` | Add, reuse `openBooking(anchorDate)` |
| Search icon → inline input | Partly | Always-visible `Combobox` "Search patients" (`AppointmentsPage.tsx:225-244`) | Same server filter (`patient`/`guest`); different trigger and placement |
| Filter dropdown (Status, Location) | Yes | `FilterBar` "More filters" funnel, Popover/Drawer (:246-284) | React also has Source (online). Has count badge and "Clear"; `main` has none on desktop |
| Info → legends modal | Yes | "View legends" Popover (:290-312) | Popover vs modal; React lacks Type group (intentional: type has no colour) |
| Prev / Next | Yes | Inside centred title group (`CalendarFrame.tsx:36-42`) | Position: centred around title vs end side |
| "Today" | No | — | Add |
| Period label "Nov 2026" | Different | Large `h2` 18px semibold, centred, from FC `datesSet` | Format and size |
| Month/Week/Day segmented | Yes | `SegmentedControl` (:318-329) | Active = solid primary; `main` = white pill on grey track |
| Export icon | No | — | **Backend missing** (see blocker 1) |
| Default view | `main`: cookie, default Day (mobile UA: Week) | React: always Week (`useState('week')` :85); cookie written, never read | Note only |
| Booking requests drawer | Not on `main` page | React `?booking_requests=1` / pending event click | React-only, keep |

## 4. Stats strip

`main`, via `GetTherapistAppointmentStatsAction`:

- **Today**: `countForDate(today)`, every status. Uses `Carbon::now()` (app timezone).
- **Remaining**: `countForRange(today … end of current week, status=scheduled)`. Inclusive by date only, so earlier slots today still count.
- **Missed**: `countByStatusForWeek(missed, Mon…Sun)` for the whole current week.
- Week is **Monday–Sunday** (`ResolvesPeriodDateRange::currentWeek()`: `startOfWeek(MONDAY)`/`endOfWeek(SUNDAY)`).
- 30s cache; keys `therapist:{id}:appt_today_count`, `…:appt_remaining_week`, `…:appt_missed_week`, busted on writes.
- Always "now"-based; independent of the displayed date or view. On phones the labels read "Remaining this week" / "Missed this week".

React: **already returned**. `app/Http/Resources/Physio/Appointments/CalendarFeedResource.php:53-56` returns `stats: { today, remaining_week, missed_week }` from the same action on every `GET /api/physio/calendar` response. It's typed at `appointments.ts:70` and unused. Because it is computed from "now", not the requested range, it stays correct while viewing another month. No backend change needed. The counts refresh on every refetch, which runs after each mutation.

## 5. Search

`main`: icon button → inline expanding input ("Search patient...", 300ms debounce, min 2 chars). Searches patients (limit 8) and walk-in guest names (limit 5); listbox shows name + phone or "Walk-in". Selecting filters the calendar server-side (`patientId` / `guestName`). Selected state: input tinted #eef5fa with primary border, stays expanded, clear "×" button ("Clear patient filter"). Typing again clears the filter. Empty input + click outside collapses.

React: the same server filter through the "Search patients" `Combobox` (`useCalendarPatientSearch`, `GET /api/physio/calendar/patients?q=`, min 2 chars → `patient` or `guest` param). **Mapping**: keep the `Combobox` and its query as they are, and render it collapsed behind a search icon button that expands it inline. Show the active state on the button or input when a patient or guest is selected, with a clear control. No API change.

## 6. Filter and info

| | `main` | React |
|---|---|---|
| Filter | Funnel dropdown, Status (All/Scheduled/Completed/Cancelled/Missed) + Location (All/Clinic/Private) selects. Active class when either ≠ all. No desktop clear; phone has an "active filters" strip with "Clear filters". | `FilterBar` funnel ("More filters (N)" + warning count badge) → Popover (desktop) / bottom Drawer (phone). Status, Location, and Source (online, when `meta.booking_enabled`). "Clear" ghost button when active. |
| Info | Modal "Appointment legends": Status dots, Type squares, Location icons; Close. | Popover "View legends" with Status and Location `LegendGroup`. |

Proposal: keep React's filter contents and clear (feature-complete). Restyle the trigger as a square `main`-style icon button with the active tint plus the count. Keep the legend as a popover.

## 7. Export

`main`: one icon button whose form depends on the view. Day → `ExportAppointmentsDayPdfAction` (day list, "Xh Ym booked" excluding cancelled). Week → Sunday-based week PDF. Month → month PDF. Endpoints `POST /physio-dashboard/exports/appointments/{day|week|month}`, queued through the physio export queue.

React today: **nothing**. No export button, no route under `routes/`, and no `ExportAppointments*PdfAction` class on this branch. **Not possible without backend work** → leave out (blocker 1).

## 8. Event chips

| | `main` | React |
|---|---|---|
| Content | FC default: time + title (patient or guest, "—" fallback); native tooltip `"{time} · {patient}"` (eventDidMount) | Custom `eventCard`: title, time, and type label (time grid only); no tooltip |
| Time format | `{hour:'numeric', minute:'2-digit', omitZeroMinute:true, meridiem:'short'}` | Same |
| Location icon | 11px mask `::before` on title: building-office-2 (clinic) / home (private) | Same technique (fullcalendar.css :243-269) |
| Shape | 3px start border, radius 6px, 12px/500, padding 2px 6px; title 600 | 3px start border, radius 8px, padding 4px 8px, 12px/500; title 12.5px/600 |
| Scheduled | bg #d6e8f2, text #155a7f, accent #1a6b9e | bg #e0f2fe, text #075985, accent #0284c7 |
| Completed | bg #eaf3de, text #3b6d11, accent #639922 | bg #d1fae5, text #065f46, accent #059669 |
| Missed | bg #fecaca, text #991b1b, accent #dc2626 | bg #ffe4e6, text #9f1239, accent #e11d48 |
| Cancelled | bg #f3f4f6, text #6b7280, accent #9ca3af, opacity .9 | bg #f1f5f9, text #64748b, accent #94a3b8, opacity .9 |
| Dark | scheduled rgba(91,164,224,.18)/#9ec9ea/#5ba4e0; completed rgba(99,153,34,.18)/#b9de81/#94c748; missed rgba(220,38,38,.28)/#fecaca/#f87171; cancelled rgba(148,163,184,.12)/#94a3b8/#64748b | Own dark set (fullcalendar.css :64-78) |
| "+N more" | `dayMaxEvents` 3 (1 at ≤480); `.fc-more-link` #1a6b9e, 600, 11px | `dayMaxEvents` 3 (1 at ≤480); default styling |
| Overnight | `.fc-event-time::after "+"` | `appt-fc-event--continues-next-day` class |
| React-only | — | Online-booked teal accent + globe + pill; pending request dashed/striped (keep) |

## 9. Cells

| | `main` | React |
|---|---|---|
| Weekday header | 11px/600 uppercase, .04em, #6b7280, bg #f9fafb, min-height 44px | 11px/600 uppercase, .06em, muted, no header bg |
| Day number | 12px/600, padding 4px 6px, tabular-nums, **FC default position (top end)** | 12px/600, padding 4px 6px; start-aligned per brief |
| Today cell | bg rgba(26,107,158,.08) (.18 dark) | brand 8% / 18% tint, same idea |
| Today number | 24px pill, bg #1a6b9e, #fff | 24px filled circle, brand |
| Selected cell | none on desktop (`select` disabled) | none |
| Outside month | FC default (`.fc-day-other` opacity), shown with fixed 6 weeks on desktop, hidden on phone | muted number, same desktop/phone rule |
| Weekend | none | none |
| Borders | `--fc-border-color` #e5e7eb (dark rgba(148,163,184,.15)) | same values |
| Cell height | grid fills card (`height:'parent'`, min 520px) | `expandRows`, height `max(600, innerHeight-260)` |

## 10. Week and Day views

| | `main` | React |
|---|---|---|
| Header | Week: "MON" over "Nov 16" (11px name, 12px/600 date); Day: "FRIDAY" over "Nov 20". Today: both in #1a6b9e. Height 44px, bg #f9fafb | Weekday over 20px/600 number in a 36px circle, today = filled brand circle; header 60px |
| Time axis | 11px muted, tabular-nums, bg #f9fafb; labels "9 AM" | same format; no bg |
| Slot | 30 min, **48px** (3rem) per slot | 30 min, **36px** (2.25rem) |
| Range | 06:00–24:00, scroll 08:00 | 06:00–24:00, scroll now-1h (07-17) else 08:00 |
| Now line | #155a7f line + arrows | red line with dot |
| Today column | rgba(26,107,158,.08) | brand tint |
| Overlap | `slotEventOverlap: true` | `false` |
| Agenda view | Week at ≤1023px renders a per-day **Agenda** list with "Agenda / Week grid" switch; phone Month = count buttons + day agenda | **None** |

The brief's "Agenda view that exists in React" does not exist. React has only Month, Week and Day. The agenda is a `main`-only small-screen presentation (see §11).

## 11. Responsive on `main`

- **1024+**: two rows as above.
- **768–1023**: row 2 end group drops `margin-left:auto` and wraps to start; icon/nav buttons and view tabs grow to 44px; **Week renders as Agenda** (switch to grid available).
- **≤767 (390)**: toolbar becomes bands: [Add (fills) | search | filter | info] / [search field full width when open] / [Today, prev, next, title] / [view tabs (fills) | export]. Stats strip turns into a 3-column grid with label above value ("Remaining this week", "Missed this week"). Month view becomes count buttons per day (60px) plus an agenda list of the selected day under the grid. Week grid scrolls sideways (min-width 1050px). Height auto, page scrolls. Default view Week for mobile UA without cookie.
- **≤480**: dayMaxEvents 1, 10px event text, header 40px.

React today: centred title moves to its own first row below 768; Week grid also scrolls with min-width 1050px; height auto on phone; `pb-16 md:pb-0` reserves 64px for `MobileNav` (`shells/shared/MobileNav.tsx:62`, content-sized).

Note: the brief says the stats strip "stays on one line" below 768, while `main` uses a 3-column grid with stacked label/value. The brief's rule D5 ("where `main` differs on small screens, follow `main`") points to the grid. **Question below.**

## 12. Tests pinning the current React layout

`resources/js/spa/pages/physio/AppointmentsPage.test.tsx`:
- :101-107 `radio` 'Week' / 'Day' with `aria-checked` (SegmentedControl). Safe if `SegmentedControl` keeps radio semantics.
- :113-115 button 'View legends', `#appointments-legend-panel`.
- :123 meta title 'Appointments'.
- :129-158 button `/^(Filters|More filters)/`, labels 'Filter by status' / 'Filter by location' / 'Source', 'Clear', `/^More filters \(1\)/`.
- :166-201 'New appointment' dialog (opened via day click), 'Save appointment'.
- :253-298 `.fc-event`, detail actions, 'Delete'.
- :326-377 booking requests drawer.
No assertion on the centred title text.

`MonthGrid.test.tsx` pins `MonthGrid` only, which this page doesn't use. `AppointmentsChainPage.test.tsx` pins the chain page. No in-repo e2e. Ad-hoc scripts in `/home/user/playwright-verify` (`appt-*.mjs`) target Filament classes (`.view-tab`, `.cal-card`) and won't match React.

On `main`, Pest/Browser tests pin Filament (`AppointmentsCalendarSmokeTest` "Add Appointment", `AppointmentsDragResizeSmokeTest`). They're irrelevant to the SPA.

## 13. Risks and open questions

1. **Export (blocker)**: needs routes and actions that exist only on `main`. Proposal: omit the button. Alternative: you approve porting the backend separately.
2. **Today behaviour**: `main` switches to Day; the brief says keep the current view. Proposal: brief.
3. **Stats on mobile**: one line (brief A3) or a 3-column grid (`main`, brief D5)? Proposal: `main`'s grid with "this week" labels.
4. **Stats semantics**: the week is Monday–Sunday while the calendar starts Sunday, and Today counts cancelled appointments. Both are inherited from the API; changing them would be a backend change.
5. **Colours**: `main` and React status palettes differ (completed green shades, scheduled blue shades). Phase 2 switches to `main`'s values as tokens in `fullcalendar.css`. `appointment-palette.css` (chain page) is left alone, so the chain legend and calendar keep different blues unless you want them aligned.
6. **Agenda presentations** (Week ≤1023 and phone Month): `main` has them; React doesn't. Building them is pure client work on the existing feed (no backend). It is scope-heavy, so confirm in or out. Proposal: in, since D5 says follow `main` on small screens.
7. **Slot height 48px vs 36px**: matching `main` makes the Week grid ~33% taller. Proposal: match.
8. **Event chip content**: `main` uses FC default content (time then title), while React shows title, time and type label. Proposal: follow the brief (time, location icon, name). Keep the type line in time grid only if you want it.
9. **Default view**: React always opens on Week; `main` remembers the cookie (default Day). Reading the remembered view needs it in the API response (`PhysioUiPrefs::calendarView()` has no caller). Out of scope unless approved.
10. **i18n/RTL**: `main` is English-only with no RTL; React is translated (en/ar). New labels go through `lang/{en,ar}/physio.php`. Unlike the Exercises brief, this brief doesn't explicitly allow the lang files, but there are unused keys for most of them already. Confirm that adding "Add appointment"/"Today" keys is fine.
11. **"Add Appointment" defaults**: `main` uses the anchor date at 9:00 AM. React `openBooking(date)` already does the same.
12. `main` FullCalendar base CSS and the export-form component sources were not in the extracted paths; outside-month muting on `main` is assumed to be FC default.

## 14. Follow-ups logged (decided 2026-11-20, out of scope for this port)

| # | Kind | Item |
|---|---|---|
| F1 | Backend task | Appointments PDF export (day, week, month) needs the routes and `ExportAppointments{Day,Week,Month}PdfAction` from `main`. No export button until then. "Day PDF export" is removed from the keep list: it was never in React. |
| F2 | Follow-up | Remembered calendar view is written (`POST /api/physio/calendar/view`, cookie `physio_calendar_view`) but never read; `PhysioUiPrefs::calendarView()` has no caller. React keeps opening on Week. |
| F3 | Backend follow-up | Stats week is Monday–Sunday (`ResolvesPeriodDateRange::currentWeek()`) while the calendar week starts Sunday. Inherited as is. |

Deliberate differences from `main`: "Today" keeps the current view; `slotEventOverlap: false` (side by side events); legend stays a popover; filter keeps React's Source option and Clear.
