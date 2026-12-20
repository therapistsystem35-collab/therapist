# Analysis + Income Statement: `main` parity recon and plan (React SPA)

Phase 1, read-only. Date: 2026-11-20. Branch: `work/from-play`. Nothing was run, so every finding is source-based.

**Roots**
- MAIN = `/tmp/claude-1000/-home-user-myproject/e866986c-7336-4f93-b950-45af3f2e839c/scratchpad/main-src`
- REPO = `/home/user/myproject`

**Headline findings**
1. **No backend change is required for either page.** The Analysis API already returns everything `main` renders, including the no-show heatmap and the per-metric upgrade plan names. The React page ignores them.
2. **Analysis differs in almost every section.** Order is wrong, one whole panel is missing, and eyebrows, info tips, legends, summaries, named locks and the Book action are absent.
3. **Income Statement differs in tab content.** `main` puts the transactions table with edit/delete on Sessions and only Quick Entry on Accounting; React has it the other way round.

## 0. Decisions needed before Phase 2

| # | Question | Default in this plan |
|---|---|---|
| D1 | React has an "Appointment activity" card (8am–12pm cumulative line) that `main` does not have. | Keep it, moved below every `main` section. Removing it is one isolated step (A9). |
| D2 | React transactions tables have a `#` row-number column; `main` does not. A test asserts it (`IncomeStatementPage.test.tsx:106-108`). | Remove it on this page to match `main`'s columns. |
| D3 | React's Accounting tab shows the table beside Quick Entry. On `main` the table lives on Sessions. | Follow `main`. Nothing is lost: list, edit and delete move to Sessions. |
| D4 | "Book" on `main` opens the shared calendar modal (editable patient picker, numeric duration). React's nearest is `PatientBookingModal` (fixed patient card, duration select, subtitle "Schedule a session for this patient"). | Use `PatientBookingModal`. Exact parity means extracting the modal inline in `AppointmentsPage.tsx:396-426` into a shared component (extra complex step, touches Appointments). |
| D5 | `main` validates a bad custom range with danger toasts and clears both dates. React disables Apply and shows an inline error. | Keep React's behaviour. |
| D6 | `main`'s income tabs are `role="tablist"`; React's `SegmentedControl` is a radio group, and React remembers the tab per session. | Keep both (invisible; tests rely on `radio`). |
| D7 | Several strings are built in PHP in English (key insight, `trend_display`, `period_range`, weekday, hour and lead-time bucket labels, body areas). | Leave as is. Translating them is a BACKEND change. |
| D8 | `resources/lang-parts/ar/physio/analytics.php` currently holds English text (lines 7-30 read). | New keys follow suit unless real Arabic is wanted. |
| D9 | `main` uses Title Case ("Income Statement", "Total Revenue", "Edit Transaction", "Credit (Income)"); React uses sentence case. | Change the values to `main`'s exact strings. |

## 1. Conventions confirmed, and the traps they set

| Guard (`REPO/tests/Unit/Architecture/`) | What it means here |
|---|---|
| `DesignSystemContractGuardTest.php:338-344, 386-412` | Page `className` tokens may only be `flex`, `flex-col`, `flex-wrap`, `grid`, `grid-cols-*`, `md:`/`lg:grid-cols-*`, `col-span-*`, `gap-*`, `items-*`, `justify-*`, `min-w-0`, `w-full`, `hidden`, `md:block`, `md:hidden`, `sr-only`. No raw `button`/`input`/`select`/`textarea`. No `className` on kit components. |
| `UiDebtGuardTest.php:119-148` and `DesignSystemContractGuardTest.php:349-352` | **Trap.** Any token in `pages/**` (tests included) matching `analytics-…`, `exercise-…`, `exercises-…`, `patients-…`, `plan-…`, `system-…`, `error-…`, `physio-…` fails, even mid-string after a hyphen. Do not port `main`'s ids such as `analytics-peak-hours-tip`. Use `useId()`. |
| `ComponentKitGuardTest.php:233-252` | No file under `components/common` may declare or destructure `className` or `style`. |
| `InlineStylesGuardTest.php:28-40` | Pages: zero `style={`. A kit file needs an allowlist entry with a reason. `components/ui/progress.tsx` is already listed, so `Meter` is free. |
| `PortalTokenGuardTest.php:180-205` | No hex, `rgb(` or `hsl(` in any `.tsx` or in CSS under `components/`. Colours go in `REPO/resources/js/spa/styles/chart-palette.css`. |
| `DesignSystemTokenGuardTest.php:493` | No `[color-mix(` classes outside `components/ui`. Use opacity modifiers. |
| `PageMarkupRatchetTest.php` with `page-markup-ceilings.php` | Bare `<p>`, `<span>`, `<div>` and `variant={a ? b : c}` in pages may only fall. If a count drops, lower the ceiling in the same change. |
| `TranslationSourceGuardTest.php:111-120`, `react-only-ceilings.php` | Every `t()` key must exist in en and ar. Hard-coded strings ceiling is 0. |
| `LogicalDirectionClassGuardTest.php:18` | No `ml-`/`mr-`/`pl-`/`pr-`/`text-left`/`text-right`/`rounded-l-`/`rounded-r-`. |
| `CssReachabilityGuardTest.php` | Every `var(--x)` used must be defined. |
| `SpaIconImportGuardTest.php` | Icons only through `REPO/resources/js/spa/components/common/icons/index.ts`. |

Existing tokens already equal `main`'s analytics tints, so reuse them:

| `main` colour | Existing token |
|---|---|
| `#e8f2f8` / `#155a7f` | `primary-soft` / `primary-ink` |
| `#eaf3de` / `#3b6d11` | `status-success` / `status-success-foreground` |
| `#faeeda` / `#854f0b` | `status-warning` / `status-warning-foreground` |
| `#fcebeb` / `#a32d2d` | `status-danger` / `status-danger-foreground` |

`main` type scale (`MAIN/public/css/filament/Physio/physio-panel.css:34-49`): 2xs 11px, xs 12px, sm 13px, base 14px; radius sm 8px, md 12px; muted `#6b7280`. `SoftButton tone="info" size="section"` is already the port of `pcd-btn--secondary-sky pcd-btn--section-edit`.

## 2. File index

**Analysis, `main`**
- `MAIN/app/Filament/Physio/Pages/Analysis.php`
- `MAIN/resources/views/filament/physio/pages/analysis.blade.php`
- `MAIN/resources/views/filament/physio/pages/partials/analytics-{feature-lock,pain-change-card,locked-export-button,attendance-section,info-tip,chart-empty,patient-table}.blade.php`
- `MAIN/public/css/filament/Physio/Pages/analytics.css`
- `MAIN/app/Domains/Analytics/Physio/Services/AnalyticsService.php`
- `MAIN/app/Domains/Analytics/Physio/Support/{PhysioAnalyticsMetricGate,AnalyticsUpgradeHints}.php`
- `MAIN/app/Filament/Concerns/ValidatesCustomDateRangeApply.php`
- `MAIN/resources/views/filament/physio/partials/appointment-booking-host-alpine.blade.php`
- `MAIN/resources/views/filament/physio/livewire/appointment-booking-modal.blade.php`
- `MAIN/resources/views/components/physio/export-form.blade.php`

**Analysis, React**
- `REPO/resources/js/spa/pages/physio/AnalysisPage.tsx`
- `REPO/resources/js/spa/pages/physio/AnalysisPage.test.tsx`
- `REPO/resources/js/spa/pages/physio/analysisCharts.ts`
- `REPO/resources/js/spa/pages/physio/analysisCharts.test.ts`
- `REPO/resources/js/spa/lib/api/physio/analysis.ts`
- `REPO/app/Http/Controllers/Api/Physio/PhysioAnalysisController.php`
- `REPO/app/Domains/Analytics/Physio/Presenters/PhysioAnalysisPresenter.php`
- `REPO/app/Http/Resources/Physio/Analysis/PhysioAnalysisResource.php`
- `REPO/app/Domains/Analytics/Physio/Services/AnalyticsService.php`
- `REPO/resources/js/spa/pages/physio/patients/PatientBookingModal.tsx`

**Income, `main`**
- `MAIN/app/Filament/Physio/Pages/Finance/IncomeStatement.php`
- `MAIN/resources/views/filament/physio/pages/finance/income-statement.blade.php`
- `MAIN/resources/views/filament/physio/livewire/income-statement-transactions-table.blade.php`
- `MAIN/resources/views/filament/physio/pages/finance/partials/{quick-entry-card,transactions-panel,create-transaction-modal,edit-transaction-modal}.blade.php`
- `MAIN/app/Filament/Physio/Concerns/ManagesIncomeStatementTransactions.php`
- `MAIN/public/css/filament/Physio/Pages/income-statement.css`
- `MAIN/app/Domains/Finance/Support/{CurrencyFormatter,CurrencyHelper,IncomeStatementPeriodResolver}.php`
- `MAIN/resources/views/components/ui/pagination-footer.blade.php`

The `categories-section`, `category-*` partials are used only by Settings on `main`, not by this page.

**Income, React**
- `REPO/resources/js/spa/pages/physio/IncomeStatementPage.tsx`
- `REPO/resources/js/spa/pages/physio/IncomeAccountingTab.tsx`
- `REPO/resources/js/spa/pages/physio/IncomeStatementPage.test.tsx`
- `REPO/resources/js/spa/lib/api/physio/income.ts`
- `REPO/app/Http/Controllers/Api/Physio/PhysioIncomeStatementController.php`
- `REPO/app/Http/Resources/Physio/Income/IncomeStatementResource.php`
- `REPO/app/Domains/Finance/Requests/TransactionRules.php`

**Shared**
- `REPO/resources/lang-parts/{en,ar}/physio/analytics.php`
- `REPO/resources/js/spa/styles/chart-palette.css`
- `REPO/resources/js/spa/components/common/**`
- `REPO/routes/api.php:439-445`, `REPO/routes/panels.php:75-81`

---

## 3. Page 1: Therapist Analysis (`/physio-dashboard/analysis`)

### 3.1 Order

| `main` render order (`analysis.blade.php`) | React order (`AnalysisPage.tsx`) |
|---|---|
| 1 Header with exports (68-107) | Header (85-94) |
| 2 Toolbar: period pills and date range (110-155) | DateRangeFilter (95-101) |
| 3 Stat cards (159-258) | **Appointment activity card, not on `main`** (106-128) |
| 4 Key insight banner (261-268) | Stat cards (129-135) |
| 5 Peak hours, Busiest days, equal columns (285-345) | Key insight (136) |
| 6 Unbooked patients, full width (347-393) | Unbooked (137-157) |
| 7 Appointments by status, Pain card, 65/35 (396-441) | One 2-column grid (158-174): status, pain, cases, completion, peak, busiest, reminders, lead time |
| 8 WhatsApp reminders, full width (443-471) | Exercise usage table (175-183) |
| 9 Cases opened vs closed, Completion rate, 65/35 (475-549) | Body areas table (184) |
| 10 No-show heatmap, Booking lead time, equal (552, partial) | |
| 11 "For reference": Exercise usage, Body areas (558-633) | |
| 12 Booking modal (636) | |

### 3.2 Section by section

**S1 Header**
- `main`: H1 "Analytics" (28px/700, tracking -0.03em) and subtitle "Track sessions, caseload trends, and clinical insights for your practice." (0.93rem muted). From 768px the row aligns to the bottom, space-between.
- `main` exports enabled: "Export PDF" (file-text icon) and "Export Excel" (download icon), both sky secondary buttons. They post `period`, `date_from`, `date_to`, show "Queuing…", then a toast "{label} queued".
- `main` exports locked (`analytics-locked-export-button.blade.php`): the same two buttons with a lock icon, `aria-disabled="true"`, still focusable, opacity .55. A tooltip below, end-aligned, says "Exports are available on the {plan} plan." or "Exports are not included in your plan."
- React differs. Title and subtitle match (85-87). Export PDF is `variant="warning"` and Export Excel `variant="violet"`, no icons (90-91). The locked state is a `Badge` "Exports require {plan}" / "Exports unavailable" (93).

**S2 Toolbar**
- `main`: one card (padding 12px 16px) with two bordered groups (`#f9fafb`, radius 10px), space-between.
  - "PERIOD" label and pills Weekly / Monthly / Yearly. Active pill is a soft tint (`#e8f2f8`, `#155a7f`, 28% blue border) and is active only while both date inputs are empty.
  - "DATE RANGE" label, From date, "to", To date, "Apply" (primary compact, disabled until both dates are set, busy "Applying…"), and "Clear" (ghost compact, shown only when both dates are set).
  - A pill click clears the dates and remembers the period. Clear clears the dates only.
- React differs (95-101). There is no card and no group labels. The pills are Weekly / Monthly / Yearly / **Custom**, solid primary when active. The date pickers appear only after Custom. "Clear dates" is always shown in custom mode.
- React defect: `onClear={() => choosePeriod('')}` (100) also resets the period and posts `remember('')` (72). I expect the server to reject the empty value and the hook swallows the error; `rememberRules` was not read.

**S3 Stat cards**
- `main`: 4 cards, 5 when `reminders_sent` is granted. Each has a 38px tinted icon tile at the start, then label (13px muted), value (24px/600) and trend (12px/500, green when `*_trend_up`, else red).

| Card | Icon, tint | Info tip |
|---|---|---|
| Sessions completed | calendar-check, blue | "Completed appointments in this period." |
| Active patients | users, green | none |
| New patients | user-plus, amber | none |
| Appointments held (`sessions_in_period`) | calendar-days, blue | "Completed appointments in this period." |
| Reminders sent (`remindersSent.count`) | bell, blue | "WhatsApp reminders handed to the provider for appointments in this period. Delivery to the patient's phone is not tracked yet." |

- `main` locked (no `stat_cards`): the grid is blurred (3px, opacity .45) under an overlay lock, height 120. On a period change a skeleton overlay covers the grid.
- React differs (129-135). No icons and no tips. The Reminders card has no tone (134). There is no locked state: with `statCards` null it prints zeros in the danger tone. The grid is auto-fit `minmax(12rem)`.

**S4 Key insight**
- `main`: a bordered band (`#f9fafb`, radius 8px, padding 10px 16px) with an 8px `#155a7f` dot and "**Key insight** — {message}". Shown only when the message is filled.
- React differs: a `Card` titled "Key insight" with a header rule (136).

**Feature lock, used by S3 and S5-S10** (`analytics-feature-lock.blade.php`)
- `main`: a dashed panel with a pill "Available on {plan} plan" or "Not included in your plan" (lock icon), and a hint "Upgrade your subscription to unlock this insight." or "Contact support if you need this insight."
- React differs. `LockedInsight` is an `EmptyState` (26-35) and is always called with `plan={null}` (161, 168, 169, 170, 173). The API already sends the plan names (`PhysioAnalysisPresenter.php:42-52`), but the TS type has no `upgrade` field (`analysis.ts:37-72`).

**Chart empty state** (`analytics-chart-empty.blade.php`)
- `main`: "No data for this period" / "Try selecting a wider date range" (no full stop), compact, in a reserved height, with a per-panel icon.
- React differs. One calendar icon for every panel, the description ends with a full stop (`en/physio/analytics.php:8`), and no height is reserved.
- React defect: `ChartContent` (37-41) renders `ChartJs` with no `ChartFrame`, so the canvas has no fixed-height parent.

**S5a Peak appointment hours**
- `main`: eyebrow "Demand by hour", tip "Busiest start times, excluding cancelled appointments." Gate `session_peak_hours`. Bar chart 220px, labels 8am to 5pm. The unique peak bar is full strength, the rest 42% alpha. An HTML label "Peak" (amber `#f59e0b`, 11px/600) sits above the peak bar when `peak_index >= 0`. Empty icon clock-off. Lock 220.
- React differs (170). No eyebrow, tip or "Peak" label. `analysisCharts.test.ts:38-43` asserts there is no label. The lock names no plan.

**S5b Busiest days of the week**
- `main`: eyebrow "Demand by day", tip "Busiest weekdays, excluding cancelled appointments." Gate `session_busiest_days`. Bar chart 220px, Mon to Sun, same peak colouring. Empty icon calendar-off. Lock 220.
- React differs (171). The title is "Busiest days". It uses `countChart('Sessions', …)` (63), so there is no peak colouring and the dataset label is hard-coded. There is no lock branch, so a locked plan sees "No data".

**S6 Mid-treatment, nothing booked**
- `main`: shown only with `unbooked_patients_list` access. Eyebrow "Needs attention", tip "Open cases with no next appointment."
- `main` header end, only when the count is above 0: an amber pill "{n} patient(s)" and a compact "Export" button, or the locked compact button. The export posts no fields.
- `main` table (`analytics-patient-table.blade.php`), in a 285px scroll box with a sticky header:

| Column | Content | Width |
|---|---|---|
| Patient | 28px initials avatar and name, linked to the profile | 34% |
| Last activity | date (`M d, Y`) or muted "No visits yet"; hidden below 40rem | 20% |
| Days since activity | pill "{n} day(s)", red when above 35, else amber | 17% |
| Open cases | "{n} open", end-aligned, muted when 0 | 15% |
| Actions (sr-only header) | "Book" secondary compact; aria "Book an appointment for {name}" | 14% |

- `main` empty row: check-circle icon and "Every patient with an open case has a next appointment".
- `main` truncated note: "Showing the {shown} longest-waiting of {total} — export for the full list."
- `main` after a booking the page reloads (`Analysis.php:160-164`).
- React differs (137-157):
  - It sits before the demand row and has no eyebrow or tip.
  - The count is a hard-coded English subtitle `${n} patients need attention` (140).
  - Export is shown only when exports are enabled (141), and never locked.
  - The header is "Inactive" (149). The pill has no singular. "No visits yet" is hard-coded (148). Open cases is a bare number (150).
  - **There is no Book column and no truncated note.**
  - The empty text is shorter. There is no scroll box or sticky header.

**S7a Appointments by status**
- `main`: eyebrow "Appointment outcomes", tip "Completed, missed, and cancelled appointments." Always available. Legend "Completed {n} · Missed {n} · Cancelled {n}" from `totals`, with "–" until loaded. Stacked bar chart 220px, `maxBarThickness` 48 when `sparse`. Empty icon calendar-off.
- React differs (159). No eyebrow, tip or legend. Dataset labels are hard-coded English (`analysisCharts.ts:93-95`).

**S7b Pain relief vs lasting change** (`analytics-pain-change-card.blade.php`)
- `main`: eyebrow "Clinical insights". The tip sits at the end of the heading row: "Pain scores recorded before and after sessions." Gate `clinical_pain_change`. Lock 180.
- `main` empty (trending-down icon): "No scored sessions in this period" / "Record pain before and after a session to see it here."
- `main` data: two tinted tiles.
  - "SESSION CHANGE": "{relief, 1 dp} points" or "Not enough sessions yet". Meta "{n} session(s)" plus " (a figure needs {min_sessions})" when relief is null.
  - "CASE CHANGE": "{lasting, 1 dp} points" or "Not enough cases yet". Meta "{n} case(s)" plus " (a figure needs {min_cases})".
- `main` comparison bars, when either figure exists: "Session" and "Case" rows with an 8px track, a fill of `value / max(1, relief, lasting)`, and the value or "—". The case fill uses the closed colour.
- The service's `reading` sentence is not rendered on `main`. Do not add it.
- React differs (160-167). Two `StatCard`s with no "points" unit. "Not enough data" and "{n} sessions" are hard-coded. There is no "needs N" text and no comparison bars. The empty state has no description or icon. The TS type lacks `min_sessions` and `min_cases`.

**S8 WhatsApp reminders sent**
- `main`: full-width card, shown only with `reminders_sent`. Eyebrow "Patient reminders", tip "Reminders grouped by appointment date." Legend "Reminders sent". Line chart 200px (fill, tension 0.4, point radius 3, width 2). Empty 200.
- React differs (172): half width inside the grid, no eyebrow, tip or legend.

**S9a Cases opened vs closed**
- `main`: eyebrow "Caseload", tip "Cases opened and closed in this period." Gate `case_opened_closed`. Legend "Opened {sum} · Closed {sum}". Grouped bars 200px. Empty icon folder-off. Lock 200.
- React differs (168): no eyebrow, tip or legend; labels are hard-coded (`analysisCharts.ts:166-167`); the lock names no plan.

**S9b Case completion rate**
- `main`: eyebrow "Throughput", no tip. Gate `case_completion_rate`. Lock 180. Centred column:
  - `period_range` (12px muted)
  - a 178px ring (conic gradient at `rate`%) with "{rate, 1 dp}%" (36px/600, volume colour) and the caption "Completion rate"
  - "{closed} of {caseload} cases closed"
  - a trend chip (green with trending-up, red with trending-down, or grey) showing `trend_display`
- React differs (169). A `StatCard` with "62.5%" and either `trend_display` or a hard-coded "x of y cases closed". There is no ring, period, counts line or chip. The TS type lacks `period_range`, `trend_positive` and `trend_negative` (`analysis.ts:44`).

**S10a No-show rate by weekday and hour** (`analytics-attendance-section.blade.php:12-120`)
- `main`: eyebrow "Attendance". Tip "Missed appointments by weekday and start hour. Hatched cells have fewer than {min_sample} appointments." Gate `no_show_by_slot`. Lock 250.
- `main` summary: "**{overall_rate}%** overall · {missed} missed of {rated}", or "**Not enough completed or missed appointments to calculate** · {missed} missed of {rated} (a rate needs {min_sample})".
- `main` heatmap table: an sr-only caption, hour columns, and a "Day" total column. Rows Mon to Sun.
  - Cells are coloured by `level` 0-4, hatched when `sparse`, and show "{rate}%" only when the rate is not null.
  - Each cell has a title "{missed} missed of {rated}[ — too few for a rate]" and an aria-label.
  - The total cell shows "{rate}%" or "—".
- `main` legend: "No-show rate", five swatches, "Low", "High". The table scrolls sideways with edge shadows, min-height 250.
- `main` empty: "No attended or missed appointments in this period" / "Completed or missed appointments build the rate."
- React: **missing entirely.** `charts.noShowBySlot` is returned (`PhysioAnalysisPresenter.php:167`) but is neither typed nor rendered.

**S10b Booking lead time**
- `main`: eyebrow "Booking habits", tip "Days between booking and appointment date." Gate `booking_lead_time`. Summary "Median **{n} day(s)** · {same_day_share}% same day · {total} bookings[ · {backdated} logged after the fact, excluded]". Bar chart 200px with 7 buckets. Empty 200. Lock 200.
- React differs (173): no eyebrow, tip or summary; the "Bookings" label is hard-coded (65); the TS type lacks the summary fields.

**S11 "For reference"**
- `main`: shown when either panel is granted. A top rule and the heading "FOR REFERENCE" (13px/600 uppercase muted). Equal columns, or one when only one panel is granted. A panel is omitted, not locked, when the plan lacks it.
- React: no heading and no section wrapper.

**S11a Exercise library usage**
- `main`: eyebrow "Exercise library", tip "Most prescribed exercises in this period." A bar list: the name links to exercise details, a 10px track with a `share`% fill, then "{times}×" and a sub-line "{n} patient(s)". Empty icon chart-bar-off, 200.
- React differs (175-183): a `DataTable` (Exercise / Prescribed / Patients), shown only when `has_data`, so the empty state never appears.

**S11b Body areas of new cases**
- `main`: eyebrow "Case mix", tip "New cases grouped by body area." The same bar list: label, bar, "{count}" and a sub-line "case(s)". Empty icon body-scan.
- React differs (184): a bare `DataTable` with a "Share" column, no card or title, shown only when `has_data`.

**S12 Booking modal**
- `main`: the shared appointment modal, prefilled with the patient.
- React: missing. See D4.

### 3.3 Chart spec (`analysis.blade.php:656-1036`)

- Shared options: responsive, `maintainAspectRatio: false`, legend and title off. X axis has no grid or border. Y axis begins at zero, no border, grid `rgba(0,0,0,0.06)`, tick padding 6. Bars have radius 3 and `borderSkipped: false`. Font 12px.
- Charts mount lazily. React's `ChartJs` has a `lazy` prop for this.

| Colour | `main` light | `main` dark | React today (`chart-palette.css:33-37`) |
|---|---|---|---|
| volume | `#1a6b9e` | `#5ba4e0` | `var(--brand)`; dark value not verified |
| closed and completed | `#639922` | `#94c748` | `#059669` |
| missed | `#e24b4a` | `#f87171` | `#f43f5e` |
| cancelled | `#cbd5e1` | `#94a3b8` | `#cbd5e1` |

- No-show heat: `#f3f4f6`, `#fee2e2`, `#fecaca`, `#fca5a5`, `#ef4444`; ink `#7f1d1d`, white on level 4. Sparse cells are 135° stripes of `#f3f4f6` and `#e5e7eb`. Dark values are at `analytics.css:1436-1440, 1547-1556`.
- React defect: the palette is memoised on `[data]` only (`AnalysisPage.tsx:56`), so a theme switch keeps the old colours.

### 3.4 Responsive behaviour (`analytics.css`)

Every breakpoint is a container query on the panel's `main`, not the viewport.

| Container width | Effect |
|---|---|
| below 40rem | One column everywhere. Toolbar stacks and groups wrap. Header buttons go full width, 44px. Bar-list track is hidden and labels wrap. "Last activity" column is hidden (Patient 42%, Actions 22%). Heat cells are at least 28px. |
| 40rem and up | Stat cards 2-up. With five cards the fifth spans the row until 48rem. |
| 48rem and up | Stat cards 4-up, or 3-up when five. |
| below 52rem | Chart rows stack. Card min-height 286px (completion 252px). Pills stretch. Touch targets 44px and input font 16px. |
| 52rem and up | Chart rows sit side by side: 65/35 or equal. |
| 60rem and up | Five stat cards in one row. |
| below 22rem | Pain tiles stack. |

- `(any-pointer: coarse)` also forces 44px targets.
- Card min-heights: 312px charts, 272px completion, 310px bar lists.
- The tooltip bubble is 220px wide, centred, and end-aligned on the last card of each stat row.
- Dark theme: surfaces swap, the tooltip inverts, and the chart palette changes as above.

React uses viewport breakpoints (`lg:grid-cols-2`, 158) and an auto-fit stat grid, and reserves no min-heights.

---

## 4. Page 2: Income Statement (`/physio-dashboard/income-statement`)

### 4.1 Section by section

**I1 Header**
- `main` (`income-statement.blade.php:65-83`): H1 "Income Statement", subtitle "Track income, expenses, and profitability over time." One "Export PDF" button (file-text icon, sky secondary) posting `period`, `date_from`, `date_to`, `currency`; busy "Queuing…".
- React differs: the title is "Income statement" (`en/physio/analytics.php:60`); the button is `variant="secondary"` with no icon (`IncomeStatementPage.tsx:87`).

**I2 View bar**
- `main` (101-218): one row, space-between. Tabs on the start side, the filter button on the end side.
- `main` tabs Sessions / Accounting / Analytics: an inline grey track (`#f3f4f6`, border, radius 12px, padding 4px). Each tab is 14px/600 with padding 8px 16px. The active tab is the soft tint. The default is Sessions.
- React differs (89-95): both controls sit on the start side with `gap-3`. The active tab is solid primary.

**I3 Filter menu**
- `main` trigger: a 36px button with a funnel icon and a label that names the period: "Weekly", "Monthly", "This year" or "Custom range". It is tinted when a custom range is applied. The title is "Period, date range, and currency".
- `main` popover, end-aligned, at least 15rem wide, with 11px uppercase labels:
  1. "Period": a select with Weekly / Monthly / This year. It applies at once and remembers the period.
  2. "Date range": two date inputs with "to" between them.
  3. "Currency": two equal pills "USD ($)" and "LBP (L.L.)". It switches at once and saves, with a toast "Display currency updated" and a body naming the currency.
  4. Actions: "Apply" (primary compact, disabled until both dates are set, closes the popover) and "Clear" (ghost, only when a custom range is applied, closes).
- React differs (96-129). The trigger is an icon-only funnel named "Filters" with no period label and no active tint. The popover is start-aligned. It holds a `DateRangeFilter` with pills including Custom (115-121) and a currency control labelled "Currency:" (122-127). The yearly option reads "Yearly", not "This year". The currency toast is "Currency updated." (`en/physio/shell.php:111`).

**I4 Sessions tab** (`transactions-panel.blade.php`)
- `main`: a card with the title "Transactions" and a muted sub-line with the period range ("Nov 1 – Nov 30, 2026").
- `main` table:

| Column | Content |
|---|---|
| Date | `M d, Y` |
| Description | description, or the category name, or "—". When both exist, the category is a small muted second line. |
| Credit (Income) | "+{amount}" green/600, or a muted "—" |
| Debit (Expense) | "-{amount}" red/600, or a muted "—" |
| Actions | pencil ("Edit transaction") and trash ("Delete transaction") icon buttons |

- `main` details: cells are start-aligned; rows tint on hover.
- `main` empty: receipt-off icon, "No transactions in this period." / "Add a transaction from the Manage tab or change the period filter."
- `main` pager (`pagination-footer.blade.php`): "← Prev", "Showing **a–b** of **N** transactions · Page **x** of **y**", "Next →". 20 per page.
- React differs (`IncomeStatementPage.tsx:171-195`):
  - A bare `DataTable` with no card, title or range line.
  - It has the extra `#` column (174).
  - The description is one line, "desc · category" (176).
  - Amounts are end-aligned plain text (177-178), and the headers are lower-case "(income)" / "(expense)".
  - **There is no Actions column.**
  - The pager fakes page numbers 1, 2, 3 from the cursors (186-193), although `transactions.total` is returned and `DataTable` supports `mode: 'cursor'` (`DataTable.tsx:52-63`).
  - The empty copy differs.

**I5 Accounting tab** (`quick-entry-card.blade.php`)
- `main`: **only** the Quick Entry card, full width.
- `main` header: "Quick Entry"; a "Categories" button (cog icon, sky secondary compact, links to Settings, categories section); and on 1023px and below an "Add transaction" button (plus icon) that opens the create modal.
- `main` form, one row of six cells:

| Field | Detail |
|---|---|
| Type * | select: Income / Expense. Changing it clears the category. |
| Category * | select starting with "Select…" |
| Description | text, max 255, placeholder "e.g. Session payment / Rent" |
| Amount ($) * or Amount (L.L) * | text with decimal keypad. Adds thousands separators while typing, max 2 decimals. Placeholder "e.g. 100$" or "e.g. 100,000 L.L". |
| Date * | date, defaults to today |
| Save | sky secondary button, busy "Saving…" |

- `main` toast on save: "Transaction added".
- React differs (`IncomeAccountingTab.tsx`):
  - A two-column layout: the table with edit/delete, plus a 20rem Quick Entry card (150-191).
  - The form is vertical under a "Transaction details" heading (260).
  - Type is a `SegmentedControl` (262-271).
  - The field order is Type, Category, Amount, Date, Description.
  - Description has an "Optional" hint. Amount shows "e.g. 100" as both hint and placeholder, with no formatting.
  - Save is `variant="primary"` (184). Categories is a ghost link with a tag icon (169).
  - There is no mobile "Add transaction" button and no create modal.

**I6 Add Transaction modal** (`create-transaction-modal.blade.php`)
- `main`: "Add Transaction" / "Record a new income or expense entry." A two-column grid: Type, Category, Description (full width), Amount, Date. Footer Cancel / Save.
- React: missing.

**I7 Edit Transaction modal** (`edit-transaction-modal.blade.php`)
- `main`: "Edit Transaction" / "Update the transaction details." Same grid. Footer Cancel / "Save changes". Toast "Transaction updated".
- React differs (193-214): no subtitle; the title is "Edit transaction"; it uses the vertical form with the wrong order.

**I8 Delete confirm** (`income-statement-transactions-table.blade.php:288-315`)
- `main`: "Delete Transaction". "Are you sure you want to delete **{name}**? This action cannot be undone." Cancel / Delete ("Deleting…"). Toast "Transaction deleted".
- React differs (216-234): "Delete transaction for {name}? This cannot be undone."

**I9 Analytics tab, stat cards** (`income-statement.blade.php:236-279`)
- `main`: three cards. Each has a 3px accent bar on the start edge, a 44px bordered icon tile, an 11.5px uppercase label and a 1.65rem/700 value. Cards lift on hover.

| Card | Icon | Accent | Value |
|---|---|---|---|
| Total Revenue | trending-up | blue | default colour |
| Total Expenses | trending-down | red | default colour |
| Net Profit | banknotes | green, or red on a loss | green `#3b6d11`, or red |

- `main` Net Profit sub-line: "{margin, 1 dp}% margin", shown only when the margin is not 0 or the revenue is above 0.
- React differs (134-138). Default `StatCard`s with no icons or accent and sentence-case labels. The expenses tone is `warning`. The margin hint is always shown, with no fixed decimal ("75% margin").

**I10 Revenue vs Expenses**
- `main`: columns 3fr / 2fr. Eyebrow "Trend", title "Revenue vs Expenses", and a legend line above the chart (10px swatches).
- `main` chart: line, 220px, two filled series (tension 0.35, width 2, point radius 4 up to 12 points else 2, hover radius 6). The chart legend is off. Y ticks and tooltips are formatted as currency. Y grid `rgba(0,0,0,0.05)`.
- `main` colours: revenue `#1a6b9e`, expenses `#e07b54`. The blade's legend swatch for revenue is `#155a7f`, which does not match the line.
- `main` empty: chart-line-off icon, "No transactions in this period" / "Add income or expense entries to see the trend."
- React differs (139-153): equal columns; no eyebrow; a subtitle that `main` does not have. The Chart.js legend is at the bottom, expenses are amber, and nothing is formatted as currency (`analysisCharts.ts:268-306`). Height 280. The empty state has no icon.

**I11 Expense Breakdown**
- `main`: eyebrow "Breakdown", title "Expense Breakdown".
- `main` chart: doughnut, 180px, cutout 68%, 2px white borders, hover offset 4, legend off. A centre overlay shows "Total Expenses" (10px) and the formatted total (16px/700).
- `main` legend list below: swatch, category name, formatted amount; max-height 180px with scroll.
- `main` palette, by index: `#1a6b9e`, `#155a7f`, `#f59e0b`, `#e07b54`, `#8b5cf6`, `#ec4899`, `#14b8a6`, `#6366f1`, `#f97316`, `#84cc16`.
- `main` empty: chart-donut-off icon, "No expense data yet" / "Add expense transactions to see the breakdown."
- React differs (154-167). A subtitle not on `main`. A plain doughnut with a bottom legend, no cutout, no centre total and no amount list (`analysisCharts.ts:308-324`). The palette differs at indexes 3, 5 and 8 (`:262`). The empty copy differs.

### 4.2 Responsive behaviour (`income-statement.css`, viewport media queries)

| Viewport | Effect |
|---|---|
| 1280px and up | Chart heights 240 / 200. Stat gap 20px. |
| 1199px and below | Quick Entry grid becomes 3 by 2. |
| 1023px and below | Stat cards 2-up with Net Profit spanning the row; cards padding 16px, radius 10px; value 1.375rem. Charts stack; heights 190 / 180. Donut legend is a 2-column grid. View bar stacks: tabs full width, then the filter button full width (44px) with a full-width popover. Quick Entry form is hidden and the header becomes stacked full-width "Categories" and "Add transaction" buttons (44px). Table rows become bordered cards with uppercase labels (Date, Description, Credit, Debit, Actions) and 48px action buttons. Inputs use 16px text. |
| 767px and below | Tabs share the width equally, 13px. |
| 639px and below | Stat cards 1-up. Donut legend 1 column. Popover dates wrap and "to" is hidden. |
| 399px and below | Chart heights 170 / 160. Stat value 18px, icon 38px. |
| coarse pointer | 44px targets. |

Tab panels fade and slide on change (0.22s in, 0.16s out). On a period or currency change, skeleton overlays cover the stat grid and the chart row.

---

## 5. Data gaps

**BACKEND changes required: none**, as long as D4 and D7 stay at their defaults.

| Need | Status |
|---|---|
| Plan names for locks | Returned in `upgrade.*` (`PhysioAnalysisPresenter.php:42-52`). Frontend type only. |
| No-show heatmap | Returned as `charts.noShowBySlot` (`:167`), with the lock flag (`:174`). Frontend only. |
| Pain `min_sessions` / `min_cases`; completion `period_range`, `trend_*`; lead-time summary fields; `peak_index` | Returned unfiltered through `PhysioAnalysisResource`. Frontend types only. |
| Unbooked `truncated`, `flagged_count`, `initials`, `last_session_date` | Returned. `patient_id` is encrypted, which `PatientBookingModal` accepts. |
| Refresh after booking | Frontend: refetch the analysis query when the modal closes. Whether the server's unbooked cache is busted on booking was **not verified**; check `REPO/app/Domains/Analytics/Physio/Observers/AppointmentScheduleAnalyticsObserver.php`. If it is not, that is a BACKEND fix. |
| Income range label, total, raw totals, margin, `currency`, `lbp_rate` | Returned (`IncomeStatementResource.php:51-75`). |
| Currency strings for donut legend, axis ticks and tooltips | Format on the client, as `main` does: LBP is `round(amount × rate)` with separators plus " L.L"; USD is "$" with 2 decimals. |
| Amount input with commas | Accepted. The rule is `string` (`TransactionRules.php:45`) and the controller strips commas (`PhysioIncomeStatementController.php:158`). |

BACKEND only if a default is overturned:
- D7: translate server-built strings.
- D4 exact: none, but it becomes a larger frontend refactor.

---

## 6. Implementation plan

Tags: **simple** is one file plus its test. **complex** is multi-file or a shared component.

Rules for every step:
- No `className` or `style` props on kit components.
- All copy through `t()`, with keys in both lang-part files.
- Logical properties only.
- Colours through tokens only.

### Phase F: foundations (both pages depend on these)

**F1 (simple) Chart tokens.** File: `REPO/resources/js/spa/styles/chart-palette.css`.
- Extend the `[data-portal="physio"]` block (55-60) with `main`'s closed, completed and missed colours, a peak-label colour, the expense line colour `#e07b54`, a 10-step series palette in `main`'s order, and no-show heat levels 0-4 with ink and stripe colours.
- Add a `[data-portal="physio"][data-theme="dark"]` block with `main`'s dark values.
- Risk: these tokens are read by `analysisCharts.ts` only, but keep them physio-scoped so Admin does not change.

**F2 (simple) Lang keys.** Files: `REPO/resources/lang-parts/en/physio/analytics.php` and the `ar` twin.
- `analysis_page`, new keys: toolbar labels; the eyebrows; one tip text and one "About …" label per panel; legend labels; lock and locked-export reasons; unbooked strings (badge singular/plural, column headers, "{n} open", Book and its aria label, the truncated note, the full empty text); pain strings; completion strings; the no-show summary, cell labels and legend; the lead-time summary parts; "For reference"; bar-list units; dataset labels.
- `analysis_page`, changed values: `busiest_days` to "Busiest days of the week"; drop the full stop in `try_selecting_a_wider_date_range`.
- `income_statement_page`, new keys: filter trigger labels and title; period options; "to"; Transactions title; empty copy; the modal titles and subtitles; the delete sentence in two parts; donut centre label and empty copy; eyebrows; legend labels; amount unit hints and placeholders.
- `income_statement_page`, changed values (D9): the Title Case strings; `currency` to "Currency".
- Plurals: use `tChoice`, as `PatientBookingModal.tsx:215` does.
- Keep the keys the Appointment activity card uses, unless D1 removes it.

**F3 (simple) `SegmentedControl` tint variant.** File: `REPO/resources/js/spa/components/common/SegmentedControl.tsx` and its test.
- Add `variant="tint"`: grey track with a border, the active option in the soft tint with a 28% primary border.
- Add `size="md"` for the income tabs.
- Do not change `default` or `track`.

**F4 (simple) `SoftButton` compact size.** File: `REPO/resources/js/spa/components/common/SoftButton.tsx` and its test. Add `size="compact"` (padding 5px 12px, 11px text) and confirm `aria-disabled` passes through.

**F5 (simple) `InfoTip`.** New: `REPO/resources/js/spa/components/common/InfoTip.tsx` and a test.
- A 20px info button with an accessible name and a 220px dark bubble, inverted in dark theme.
- Build it on `@/components/ui/tooltip`. It must also open on click or tap, because `main`'s opens on focus.
- Props: `label`, `children`, `align`.

**F6 (simple) `FeatureLock` and `LockedActionButton`.** New: `REPO/resources/js/spa/components/common/FeatureLock.tsx` and a test.
- `FeatureLock`: props `plan`, a height step (120 / 180 / 200 / 220 / 250) and `overlay`.
- `LockedActionButton`: an `aria-disabled` `SoftButton` with a lock icon and a reason bubble. It performs no action.

**F7 (complex) Insight card family.** New folder: `REPO/resources/js/spa/components/common/insights/`, with tests.
- `InsightCard`: eyebrow, title, optional tip, header-end slot, legend slot, summary slot, a min-height step, and a roomier density for income (padding 20px 24px).
- `InsightLegend`: a swatch keyed by token name (classes spelled out, as in `canvas/charts/parts.tsx:7-16`), a label, an optional count, and "·" separators.
- `InsightSummary`, `InsightBanner` (key insight) and `InsightSectionHeading`.
- `InsightRegion`: sets a named container and takes a `busy` flag that shows `SectionOverlay variant="skeleton"`.
- `InsightRow`: `wide` (65/35), `equal` or `single`, switching at a 52rem container width.
- `ChartSlot`: a reserved height of 200 or 220.
- Risk: Tailwind container-query variants are already used in `RecordTable.tsx:60-65`, but confirm that the shell's content area gives the container a sensible width.

**F8 (complex) `StatCard` variants and the insight stat grid.** Files: `REPO/resources/js/spa/components/common/StatCard.tsx`, its test, and a new `insights/InsightStatGrid.tsx`.
- `variant="insight"`: leading 38px tile with an `iconTone` (`primary`, `success`, `warning`).
- `variant="finance"`: start accent bar, 44px bordered tile, uppercase label, large value, a `valueTone`, hover lift.
- `InsightStatGrid`: container-query columns as in 3.4, a `five` flag, and a `locked` slot that blurs the cards under a `FeatureLock` overlay.

**F9 (simple) `BarList`.** New: `insights/BarList.tsx` and a test. Rows of label (optional link), `Meter` and value with a sub-line. The track hides below 40rem. Add `size="lg"` and neutral-track tones for volume and closed to `REPO/resources/js/spa/components/common/Meter.tsx`.

**F10 (complex) `ProgressRing`.** New: `insights/ProgressRing.tsx` and a test.
- Prefer SVG circles with `strokeDasharray` attributes, which need no inline style.
- If the conic-gradient version is used instead, add the file to `inlineStyleAllowedFiles()` in `REPO/tests/Unit/Architecture/InlineStylesGuardTest.php` with a reason.

**F11 (complex) `HeatmapTable`.** New: `insights/HeatmapTable.tsx` and a test. Takes hours, rows and labels as props; draws the caption, cells, sparse hatch, titles, aria-labels, total column, scroll shadows and legend. All strings come in already translated.

**F12 (complex) `PeakBarChart`.** New: `REPO/resources/js/spa/components/common/canvas/charts/PeakBarChart.tsx` and a test.
- Wraps `ChartJs` and positions an HTML "Peak" label above bar `peakIndex`.
- It reads the bar position from an `afterDatasetsDraw` plugin.
- Use an HTML overlay with `direction: ltr`, as `main` does, not canvas text.

**F13 (simple) `PeriodRangeToolbar`.** New: `REPO/resources/js/spa/components/common/PeriodRangeToolbar.tsx` and a test.
- The Analysis toolbar card: tint pills, always-visible From / "to" / To `DatePicker`s, Apply (disabled until complete and ordered) and Clear (only when a range is applied).
- Props mirror `DateRangeFilter`.
- Leave `DateRangeFilter` untouched; other pages use it.

**F14 (simple) `FilterMenuButton`.** New: `REPO/resources/js/spa/components/common/FilterMenuButton.tsx` and a test. A funnel icon and a label, 36px, with an `active` tint, full width with space-between on 1023px and below. It forwards its ref so `Popover` can use it as the trigger.

**F15 (simple) Icons.** File: `REPO/resources/js/spa/components/common/icons/index.ts`, and `registry.ts` if the registry test requires it.
- Add `TrendingUpIcon` and whichever "off" glyphs the installed `lucide-react` actually exports.
- **Not verified:** the Lucide names for clock-off, calendar-off, folder-off, chart-bar-off, body-scan, chart-line-off, chart-donut-off and receipt-off.
- Where none exists, use the nearest existing icon and record it as an icon-set difference.

### Phase A: Analysis page

**A1 (simple) Types.** File: `REPO/resources/js/spa/lib/api/physio/analysis.ts`. Add `upgrade`, `charts.noShowBySlot`, and the missing fields on pain, completion, peak, busiest, lead time and unbooked. No runtime change.

**A2 (complex) Chart builders.** Files: `REPO/resources/js/spa/pages/physio/analysisCharts.ts` and its test.
- Take dataset labels as arguments or from `t()`.
- Use peak colouring for busiest days.
- Set the Y grid colour.
- Expose `peak_index` for `PeakBarChart`.
- Replace the "no drawn label" test (38-43) with a `PeakBarChart` test.

**A3 (complex) Header, toolbar, stat cards, insight.** File: `REPO/resources/js/spa/pages/physio/AnalysisPage.tsx`.
- Export buttons become `SoftButton tone="info"` with icons, or two `LockedActionButton`s.
- Swap `DateRangeFilter` for `PeriodRangeToolbar`.
- Fix Clear so it does not reset or re-remember the period.
- Use `InsightStatGrid` with the five cards, tips, icons and the lock.
- Use `InsightBanner`.
- Re-read the palette on theme change through `useDocumentTheme`.

**A4 (complex) Chart rows in `main` order.** Same file.
- Wrap everything in `InsightRegion`, with `busy` set while refetching.
- Row 1: peak (`PeakBarChart`) and busiest.
- Row 2: status with its legend; the pain card comes in A5.
- Reminders: full width.
- Row 3: cases with its legend; completion comes in A5.
- Row 4: lead time with its summary; the heatmap comes in A5.
- Every chart sits in a `ChartSlot`. Every lock is `FeatureLock` with `data.upgrade[...]`. Busiest days gets its lock branch.
- Use "–" for legend counts while pending.

**A5 (complex) New widgets.** Same file; consider moving them to `REPO/resources/js/spa/pages/physio/analysis/AnalysisPanels.tsx`, with layout classes only. Pain card, completion card, no-show card and the "For reference" section with two `BarList` cards, including their empty states when access is granted but there is no data.

**A6 (complex) Unbooked card and booking.** Files: `AnalysisPage.tsx` and a new `insights/AttentionTable.tsx`.
- `AttentionTable`: a self-contained table on `@/components/ui/table`, like `RecordTable`. Sticky header, 285px scroll, fixed column widths, "Last activity" hidden below 40rem.
- The card: eyebrow, tip, amber count badge, Export or locked Export, the five columns, the empty row and the truncated note.
- Book opens `PatientBookingModal` (D4) with the row's `patient_id`.
- On close, refetch the analysis query.

**A7 (simple) Appointment activity (D1).** Same file. Move the card below "For reference", or delete it together with `activityChart`, its test and its five lang keys if the user says remove.

**A8 (complex) Tests.** File: `REPO/resources/js/spa/pages/physio/AnalysisPage.test.tsx`.
- Update the fixture type and the assertions on lines 97-104, 110, 121-130 and 155-158.
- Add cases for: `main` order; five versus four cards; the stat lock; named locks; locked export buttons with their reason; the heatmap in both summary states with a sparse cell; the lead-time summary with and without backdated; pain pending states; the unbooked empty, truncated and Book flows; and the reference section with one or both panels.
- Keep test strings free of the forbidden prefixes from section 1.

### Phase I: Income Statement

**I1 (complex) Charts and money formatting.** Files: `analysisCharts.ts`, its test, and a new `REPO/resources/js/spa/lib/format/statementAmount.ts` with a test.
- Series chart: legend off, expense token, hover radius 6, currency ticks and tooltips.
- Donut: cutout 68%, 2px card-coloured borders, hover offset 4, legend off, the F1 series tokens.
- Update the tests at 67-92, which assert a bottom legend.

**I2 (complex) Header, view bar, filter menu.** File: `REPO/resources/js/spa/pages/physio/IncomeStatementPage.tsx`.
- Export button as `SoftButton tone="info"` with the file-text icon.
- View bar: tabs on the start side, filter on the end side.
- Tabs: `SegmentedControl variant="tint" size="md"`.
- Trigger: `FilterMenuButton` with the period summary label and `active` on a custom range.
- Popover, end-aligned: Period `Select`, two `DatePicker`s with "to", currency pills, Apply and Clear (both close it).
- Keep the session tab memory (D6).

**I3 (complex) Analytics tab.** Same file, plus a new `canvas/charts/DonutPanel.tsx` for the centre total and the legend list.
- Three `StatCard variant="finance"` with icons, the loss state, and the margin rule and 1-decimal format.
- Two `InsightCard`s (roomy) in a 3fr / 2fr row with the legend line, reserved heights and `main`'s empty states.
- The row needs a kit wrapper, because `lg:grid-cols-[3fr_2fr]` may pass the page allowlist but the heights will not.

**I4 (complex) Sessions tab.** Files: `IncomeStatementPage.tsx`, and split `IncomeAccountingTab.tsx` into `REPO/resources/js/spa/pages/physio/income/IncomeTransactionsPanel.tsx` (card, table, edit and delete modals) and `income/IncomeQuickEntry.tsx`.
- Card with the title and `period_label`.
- Columns as on `main`: two-line description, coloured amounts, Actions with `aria-label`s, no `#` (D2).
- Cursor pagination with a client-side page counter and `total`, label "transactions".
- `main`'s empty state.
- Phone layout as labelled cards. The current `mobile` prop renders `ListRow`s, which is close but not the same; decide in review whether a `DataTable` option is worth it.
- Edit modal with subtitle and `main`'s field order. Delete copy as on `main`.

**I5 (complex) Accounting tab.** File: `income/IncomeQuickEntry.tsx`.
- Quick Entry only (D3).
- A horizontal six-cell form with `main`'s order and `Select` for Type.
- Amount label with the unit hint, `main`'s placeholders, and thousands formatting on input (strip to digits and 2 decimals before submit).
- Save as `SoftButton tone="info"`. Categories as a sky compact link with the settings icon.
- On 1023px and below: hide the form and show an "Add transaction" button that opens a `FormModal` "Add Transaction".
- The six-cell grid and its breakpoints need a kit layout component, for example `components/common/InlineFormRow.tsx`.

**I6 (complex) Tests.** File: `REPO/resources/js/spa/pages/physio/IncomeStatementPage.test.tsx`.
- Update: lines 102-108 (the `#` and "·" assertions); 111-122 (margin, subtitles, empty copy); 93-96 and 165-202 (the "Filters" button name, the radios Yearly and Custom); 144-163 (Type is now a select; ids); 204-212 (pager button names).
- Add: the filter label per period; custom range active; Sessions edit and delete; Accounting showing no table; the create modal on a narrow viewport; the loss state; the donut legend amounts in USD and LBP; pager text with the total.

### Order of work

1. F1, F2, F15 (independent).
2. F3-F6, F9, F13, F14 (independent of each other).
3. F7, F8, F10, F11, F12.
4. A1, then A2, A3, A4, A5, A6, A7, A8.
5. I1, then I2, I3, I4, I5, I6.

Phases A and I can run in parallel once F is done. Both touch `analysisCharts.ts` (A2 and I1), so sequence those two steps.

### Risks

1. **Prefix guard** (section 1) is the most likely surprise failure, including inside test files.
2. **Container queries.** `main` measures the panel's content area. If the React shell's content wrapper is not the container, breakpoints will fire at the wrong widths. Check at 820px and 1024px viewports with the sidebar open.
3. **Shared components.** `StatCard`, `SegmentedControl`, `SoftButton` and `Meter` are used across the app. Add variants only; never change defaults. Run their own tests.
4. **Ratchets.** Removing markup from pages can lower the counts in `page-markup-ceilings.php`, which fails until the ceiling is lowered in the same change.
5. **Peak label positioning** depends on Chart.js layout timing; cover resize and theme switch.
6. **Radix tooltip on touch.** Without the click toggle, tips are unreachable on phones.
7. **Icon glyphs** will not all match (Tabler/Heroicons on `main`, Lucide here).
8. **Dark `--brand`.** I did not verify what `--chart-volume` resolves to in dark today; F1 sets it explicitly.
9. **Test churn.** About 60% of the assertions in the two page tests change. Budget for it.
10. **Unbooked cache** after booking (section 5) is unverified.

---

## 7. Verification plan

**Vitest** (each screen's own tests, plus the kit files touched)
- `REPO/resources/js/spa/pages/physio/AnalysisPage.test.tsx`
- `REPO/resources/js/spa/pages/physio/analysisCharts.test.ts`
- `REPO/resources/js/spa/pages/physio/IncomeStatementPage.test.tsx`
- `REPO/resources/js/spa/pages/physio/patients/PatientBookingModal.test.tsx`
- New: tests for every F5-F14 component and for `statementAmount`.
- Existing kit tests: `SegmentedControl.test.tsx`, `StatCard.test.tsx`, `SoftButton.test.tsx`, `Meter.test.tsx`, `DateRangeFilter.test.tsx` (must be unchanged), `icons/registry.test.tsx`.
- Also the TypeScript check and lint.

**Architecture guards** (`REPO/tests/Unit/Architecture/`, file scans only)
`DesignSystemContractGuardTest`, `UiDebtGuardTest`, `ComponentKitGuardTest`, `InlineStylesGuardTest`, `PortalTokenGuardTest`, `DesignSystemTokenGuardTest`, `PageMarkupRatchetTest`, `TranslationSourceGuardTest`, `LogicalDirectionClassGuardTest`, `CssReachabilityGuardTest`, `SpaIconImportGuardTest`, `QueryErrorStateGuardTest`, `DataDisplayPrimitiveGuardTest`, `OverlayPrimitiveGuardTest`.

**Backend**
None planned. If section 5's cache check leads to a fix, run `REPO/tests/Feature/Api/PhysioPracticePagesTest.php` (lines 68-234 cover both endpoints).

**Screenshots**
`main` cannot be run locally, so comparison is against the Blade and CSS sources in sections 3 and 4. Use fixtures so no login is needed. Treat the images as temporary: keep them out of git and delete them when done.

- Widths: 1440, 1280, 1024, 820 and 390px. Themes: colored, white, dark. One Arabic (RTL) pass per page.
- Analysis states:
  1. Full plan with data: five cards, every chart, heatmap with sparse cells, unbooked truncated.
  2. Four cards (no reminders).
  3. Fully locked plan: stat blur, every lock with a plan name, locked exports with the tooltip open.
  4. A lock with no plan name.
  5. Empty period: every empty state.
  6. Pain pending ("Not enough sessions yet").
  7. Custom range applied: no pill active, Clear visible.
  8. Unbooked empty.
  9. Booking modal open.
  10. An info tip open on the last card of a row.
- Income states:
  1. Sessions with rows, including a two-line description.
  2. Sessions empty.
  3. Sessions at 1024px and 390px (card rows).
  4. Accounting at 1440px, 1100px and 390px (inline form at the first two, buttons only at the last).
  5. Add Transaction modal.
  6. Edit modal.
  7. Delete confirm.
  8. Analytics with data: donut legend and centre total.
  9. Analytics empty.
  10. Net loss.
  11. Filter popover open, on a period and on a custom range.
  12. LBP currency.
  13. Pager on page 2.

**Not verified in this recon**
- Lucide icon export names.
- The shell's container width.
- The dark value of `--brand`.
- The unbooked cache bust on booking.
- `StatementPeriodRules::rememberRules` rejecting an empty period.
- The exact API of `REPO/resources/js/spa/components/common/SectionLabel.tsx` (a possible home for the small uppercase filter labels).
