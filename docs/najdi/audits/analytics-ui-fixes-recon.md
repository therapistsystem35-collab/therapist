# Analytics UI Fixes Recon

Phase 1 read-only recon for `/physio-dashboard/analysis`.

## Page Shape

- Page class: `app/Filament/Physio/Pages/Analysis.php`
  - Filament page class: `App\Filament\Physio\Pages\Analysis`
  - Slug: `analysis`
  - View: `filament.physio.pages.analysis`
  - There is no `getWidgets()`/Filament widget array for these cards. This page is a custom Livewire Filament page with Blade card sections and deferred Chart.js payloads.
  - Summary/card data loads in `loadAnalytics()`.
  - Chart payloads load in `loadChartSeries()` into one public `chartPayload` bag.
- Main page view: `resources/views/filament/physio/pages/analysis.blade.php`
  - Root class: `analytics-page`
  - Card/layout classes are page-prefixed: `analytics-card`, `analytics-chart-card`, `analytics-two-col`, `analytics-charts-region`, etc.
  - The view pushes CSS from `public/css/filament/Physio/Pages/analytics.css`.
  - The view contains the inline Chart.js builders and the current `chartPalette()` function.
- Panel CSS convention:
  - Main CSS file uses raw `@container main (...)` and `@media (any-pointer: coarse)` rules.
  - Existing page classes are `analytics-*`.
  - Avoid Tailwind responsive utilities inside panel CSS. Note: the Blade currently has fixed-height utility classes like `h-[220px]`, but Phase 2 should not add responsive Tailwind utilities.

## Widgets And Components Located

1. Needs attention: Mid-treatment, nothing booked
   - Markup: `resources/views/filament/physio/pages/analysis.blade.php`
   - Title block classes: `analytics-unbooked-card`, `analytics-inactive-header`, `analytics-chart-title`
   - Table partial: `resources/views/filament/physio/pages/partials/analytics-patient-table.blade.php`
   - Page property: `Analysis::$unbookedPatients`
   - Loaded by: `Analysis::loadAnalytics()` via `AnalyticsService::getUnbookedPatients()`
   - Service/repository:
     - `app/Domains/Analytics/Physio/Services/AnalyticsService.php`
     - `app/Domains/Analytics/Physio/Repositories/AnalyticsRepository.php`
     - Underlying definition is delegated to `PatientCaseMetricsRepository::findUnbookedOpenCasePatientsForTherapist()`.
   - Phase 2 section-order change lands in `analysis.blade.php`; this section moves down after demand cards.

2. Appointment outcomes: Appointments by status
   - Markup/chart canvas: `resources/views/filament/physio/pages/analysis.blade.php`
   - Canvas id: `chart-appointments-by-status`
   - Legend classes: `analytics-legend`, `analytics-legend-swatch--completed`, `--missed`, `--cancelled`, `--scheduled`
   - JS builder key: `appointmentsByStatus` in the inline `chartBuilders` array.
   - Page payload: `Analysis::loadChartSeries()` assigns `appointmentsByStatus`.
   - Service: `AnalyticsService::getAppointmentsByStatus()`
   - Repository: `AnalyticsRepository::getAppointmentsByStatus()`
   - Export surfaces also consume this shape:
     - `resources/views/exports/analytics-report.blade.php`
     - `app/Domains/Analytics/Physio/Exports/Sheets/AppointmentsSheet.php`
   - Tests to review/update include:
     - `tests/Unit/Domains/Analytics/Physio/Repositories/AnalyticsRepositoryTest.php`
     - `tests/Feature/Domains/Analytics/PhysioAnalyticsPlanGatingTest.php`
     - `tests/Feature/Domains/Analytics/PhysioAnalyticsExportCoverageTest.php`
   - Phase 2 scheduled removal must start in the repository query, then update service keys/totals, Blade legend, JS dataset list, CSS scheduled swatch, exports, and tests.

3. Clinical insights: Pain relief vs lasting change
   - Partial: `resources/views/filament/physio/pages/partials/analytics-pain-change-card.blade.php`
   - Classes: `analytics-pain-card`, `analytics-pain-card__pair`, `analytics-pain-card__metric`, `analytics-pain-card__reading`, `analytics-pain-card__footnote`
   - Page property: `Analysis::$clinicalPainChange`
   - Loaded by: `Analysis::loadAnalytics()` via `AnalyticsService::getClinicalPainChange()`
   - Repository data: `AnalyticsRepository::getPainChange()`
   - Current always-visible explanatory paragraph is in `analytics-pain-change-card.blade.php` as `analytics-pain-card__footnote`.
   - Existing tooltip pattern to reuse: `analytics-info-tip`, `analytics-info-tip__trigger`, `analytics-info-tip__bubble` in `analysis.blade.php` and CSS.
   - Phase 2 change lands mostly in this partial, with any tooltip positioning CSS in `analytics.css`.

4. Throughput: Case completion rate
   - Markup: `resources/views/filament/physio/pages/analysis.blade.php`
   - Card class: `analytics-case-completion-card`
   - Stat classes: `analytics-case-completion-period`, `analytics-case-completion-rate-value`, `analytics-case-completion-rate-caption`, `analytics-case-completion-counts`, `analytics-case-completion-trend-chip`
   - CSS: `public/css/filament/Physio/Pages/analytics.css`
   - Page property: `Analysis::$caseCompletionRate`
   - Loaded by: `Analysis::loadAnalytics()` via `AnalyticsService::getCaseCompletionRate()`
   - Repository: `AnalyticsRepository::getCaseCompletionRate()`
   - Tests: `tests/Feature/Filament/Physio/AnalysisCaseCompletionCardTest.php`
   - Phase 2 centering/ring work lands in the Blade card markup and `analytics.css`.

5. Caseload: Cases opened vs closed
   - Markup/chart canvas: `resources/views/filament/physio/pages/analysis.blade.php`
   - Canvas id: `chart-cases-opened-closed`
   - Legend classes: `analytics-legend-swatch--opened`, `analytics-legend-swatch--closed`
   - JS builder key: `cases`
   - Page payload: `Analysis::loadChartSeries()` assigns `casesOpenedVsClosed`.
   - Service: `AnalyticsService::getCasesOpenedVsClosed()`
   - Repository: `AnalyticsRepository::getCasesOpenedVsClosed()`
   - Current colors:
     - Opened uses `chartPalette().volume`, currently purple.
     - Closed uses `chartPalette().closed`, currently green.
   - Phase 2 color change lands in the shared palette path, not the service query.

6. Attendance: No-show rate by weekday and hour
   - Partial: `resources/views/filament/physio/pages/partials/analytics-attendance-section.blade.php`
   - Card class: `analytics-noshow-card`
   - Grid classes: `analytics-heatmap-scroll`, `analytics-heatmap`, `analytics-heat`, `analytics-heat--0` through `analytics-heat--4`, `analytics-heat--sparse`, `analytics-heat__counts`, `analytics-heatmap-legend`
   - Page payload: `Analysis::loadChartSeries()` assigns `noShowBySlot`.
   - Service: `AnalyticsService::getNoShowBySlot()`
   - Repository: `AnalyticsRepository::getNoShowBySlot()`
   - Current behavior:
     - `rate` is null below `NO_SHOW_MIN_SAMPLE`.
     - `level` is computed from `noShowLevel(?int $rate)`, so sparse cells with real missed/completed counts get level 0 because rate is null.
     - Sparse cells show raw counts in visible text.
     - There is already a hatched sparse treatment and a text legend, but no visual low-to-high color swatch legend.
   - Phase 2 heatmap change lands in service level/rate payload, attendance partial, and heatmap CSS.

7. Booking habits: Booking lead time
   - Partial: `resources/views/filament/physio/pages/partials/analytics-attendance-section.blade.php`
   - Canvas id: `chart-booking-lead-time`
   - JS builder key: `bookingLeadTime`
   - Page payload: `Analysis::loadChartSeries()` assigns `bookingLeadTime`.
   - Service: `AnalyticsService::getBookingLeadTime()`
   - Repository: `AnalyticsRepository::getBookingLeadTimes()`
   - Current color: `chartPalette().volume`, currently purple.
   - Phase 2 color change lands in the shared palette path.

8. Demand by hour: Peak appointment hours
   - Markup/chart canvas: `resources/views/filament/physio/pages/analysis.blade.php`
   - Canvas id: `chart-peak-hours`
   - Wrapper classes: `analytics-peak-chart-wrap`, `analytics-peak-label`
   - JS builder key: `peak`
   - Page payload: `Analysis::loadChartSeries()` assigns `peakHours`.
   - Service: `AnalyticsService::getPeakHours()`
   - Repository: `AnalyticsRepository::getPeakHours()`
   - Current color: `peakBarBackgroundColor()` uses `chartPalette().volume` and `volumeMuted`, currently purple.
   - Phase 2 order and color changes land in `analysis.blade.php` and the shared palette path.

9. Demand by day: Busiest days of the week
   - Markup/chart canvas: `resources/views/filament/physio/pages/analysis.blade.php`
   - Canvas id: `chart-busiest-days`
   - JS builder key: `busiest`
   - Page payload: `Analysis::loadChartSeries()` assigns `busiestDays`.
   - Service: `AnalyticsService::getBusiestDays()`
   - Repository: `AnalyticsRepository::getBusiestDays()`
   - Current color: `peakBarBackgroundColor()` uses `chartPalette().volume` and `volumeMuted`, currently purple.
   - Phase 2 order and color changes land in `analysis.blade.php` and the shared palette path.

## Current Page Order

Defined directly in `resources/views/filament/physio/pages/analysis.blade.php`:

1. Header and filters
2. Stat cards
3. Key insight banner
4. Needs attention: Mid-treatment, nothing booked
5. Row 1: Appointment outcomes + Clinical insights
6. Patient reminders, when granted
7. Row 2: Caseload + Throughput
8. Row 3: Attendance + Booking habits
9. Row 4: Demand by hour + Demand by day
10. Reference section

Phase 2 requested order:

1. Header, filters, stat cards
2. Key insight banner
3. Demand by hour + Demand by day
4. Needs attention
5. Everything else in its current relative order

This is a Blade block move in `analysis.blade.php`. The chart payload keys do not need to change.

## Chart Colors And Brand Tokens

Current chart color sources:

- `resources/views/filament/physio/pages/analysis.blade.php`
  - Inline `chartPalette()` returns:
    - `volume`: `#4a3aa7` light / `#9085e9` dark, currently purple.
    - `volumeMuted`: purple rgba variants.
    - `volumeFill`: purple rgba variants.
    - `closed`: `#1baf7a` light / `#199e70` dark.
    - `status.completed`: `#155a7f`
    - `status.missed`: `#e24b4a`
    - `status.cancelled`: `#cbd5e1`
    - `status.scheduled`: `#7fb3d5`
- `public/css/filament/Physio/Pages/analytics.css`
  - `.analytics-page` defines:
    - `--analytics-volume: #4a3aa7`
    - `--analytics-volume-soft: rgba(74, 58, 167, 0.14)`
    - `--analytics-closed: #1baf7a`
  - Dark theme overrides:
    - `--analytics-volume: #9085e9`
    - `--analytics-volume-soft: rgba(144, 133, 233, 0.18)`
    - `--analytics-closed: #199e70`
  - Legend swatches use `--analytics-volume` and `--analytics-closed` for opened/closed/reminders.
  - Status swatches are hardcoded, including completed blue/greenish-blue and scheduled light blue.

Brand color definitions found elsewhere:

- `resources/views/login/login.css` comment names primary `#207FBF`, secondary `#4CAF93`, background `#EBF5EE`.
- Public pages and email templates also use `#207FBF` and `#4CAF93`.
- Existing panel variables include `--physio-primary` in CSS fallbacks, but no dedicated chart palette helper/config was found.

Phase 2 recommendation:

- Promote the analysis chart palette in one shared page-local place first, because current chart colors are split between inline JS and CSS custom properties.
- Conservative option: replace `--analytics-volume`/`--analytics-volume-soft` with brand blue variables, `--analytics-closed` with brand green, and make `chartPalette()` read CSS custom properties from `.analytics-page` instead of duplicating hex values.
- If broader reuse is desired, create a small shared chart palette source and have the Blade expose it to JS/CSS, but avoid per-widget hardcoding.

## Phase 2 Landing Map

1. Clinical insights footnote tooltip
   - Edit `resources/views/filament/physio/pages/partials/analytics-pain-change-card.blade.php`.
   - Remove always-visible `analytics-pain-card__footnote`.
   - Add an `analytics-info-tip` trigger next to the heading or heading row.
   - Reuse tooltip CSS in `public/css/filament/Physio/Pages/analytics.css`, adding a pain-card heading wrapper only if needed.

2. Case completion card centering/ring
   - Edit the card block in `resources/views/filament/physio/pages/analysis.blade.php`.
   - Add a wrapper around the metric block if needed, e.g. an `analytics-case-completion-body`.
   - Edit `public/css/filament/Physio/Pages/analytics.css` for vertical/horizontal centering.
   - If needed, add a CSS radial/conic progress ring driven by the already available `rate` value via an inline custom property.

3. Brand colors on charts
   - Edit `chartPalette()` in `analysis.blade.php`.
   - Edit chart CSS variables and swatches in `analytics.css`.
   - Replace purple `volume`, `volumeMuted`, and `volumeFill` with brand blue equivalents.
   - Keep green reserved for completed/positive series like closed cases.
   - Affected charts/builders: booking lead time, reminders, cases opened, peak hours, busiest days, bar list fills.

4. Remove Scheduled from Appointments by status
   - Edit `AnalyticsRepository::getAppointmentsByStatus()` to exclude scheduled at the query level and remove the scheduled select/key.
   - Edit `AnalyticsService::getAppointmentsByStatus()` keys, return docblock, totals, and trimmed datasets.
   - Edit `analysis.blade.php` legend and `appointmentsByStatus` chart series.
   - Remove scheduled swatch CSS from `analytics.css` if unused.
   - Update export table/view and `AppointmentsSheet`.
   - Update tests that assert scheduled in appointments-by-status.

5. Section order
   - Move the demand row block in `analysis.blade.php` from after attendance/booking to immediately after the key insight banner.
   - Keep the row classes/canvas IDs unchanged.

6. No-show heatmap
   - Edit `AnalyticsService::getNoShowBySlot()` so every rated cell can carry an intensity based on raw `missed / rated`, even below the public display threshold.
   - Keep `rate` nullable for visible percentage threshold, or add a separate `intensity_rate`/`display_rate` distinction.
   - Edit `analytics-attendance-section.blade.php` so sparse cells do not render raw `x/y` text; counts stay in `title`/tooltip and `aria-label`.
   - Add visual low-to-high legend swatches in the same partial.
   - Edit `analytics.css` heat classes to use one red scale for `analytics-heat--1` through `--4`, while keeping `analytics-heat--sparse` visibly neutral/hatched and distinguishable from low risk.

## Verification Notes For Phase 2

- Required by task after implementation: run the Pest suite twice inside the app container and confirm identical counts both runs.
- Likely command shape needs confirming from repo/docker conventions before running. `docker-compose.local.yml` is present.
- Do not commit; leave diff for manual review.
