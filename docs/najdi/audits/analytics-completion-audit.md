# Analytics Completion Audit (Phase 1, read-only recon)

Date: 2026-09-27 · Branch: `analytics/block-d-cuts-and-metrics` (working tree, largely staged) · Scope: Physio analytics flow, UI/UX of the analytics surfaces, Admin plan feature coverage.

Conventions:

- Every claim cites `path:LINE`. Anything not verified in code or in the local database is marked **unverified**.
- Item numbering reuses `docs/najdi/audits/analytics-surface-audit.md` (P-x, A-x, F-x, §D-x) wherever the item still exists. New items get **N-x**. Items that were deleted since that audit are marked "cut".
- Therapist ID means `users.id` throughout, except `therapist_locations.therapist_profile_id`.
- Appointment data lives on `appointment_schedules`.
- Local DB numbers were taken from the Docker `app` container against the seeded local database on 2026-09-27. Local seed data does not reflect production.

---

## 0. Headline

1. **17 panels now live on the Analysis page**, governed by **11 plan gate keys**. Of the 11 keys, all 11 exist in the seeded catalogue and all 11 are checked in code — no orphans, no uncatalogued keys (verified, §D2).
2. **The two big correctness premises of the earlier audit are closed.** The cross-therapist case leak is gone (`AnalyticsRepository.php:627-636` pairs `injuries.user_id`+`injuries.therapist_id` and drops trashed patient links), and "completed" is now split into therapist-confirmed vs system auto-closed via `appointment_schedules.status_source` (`2026_09_27_000002_add_status_source_to_appointment_schedules_table.php:19-21`).
3. **The three most serious remaining gaps** are: the three new gated metrics are missing from both exports (§A.8), three panels are wired but their caches are never busted by the writes that change them (§A.2 / §A.3), and the stat-card grid and the chart grid switch breakpoints off *different* measurements — container width vs viewport width — so the five-card row lands as 4+1 at most real desktop widths (§B2.1).
4. **Plan differentiation is broken at the product level, not the code level.** Free Trial and Starter grant byte-identical feature sets (verified against the local `subscription_plans` rows, §D2). Every non-analytics capability — reminders content, exports other than analytics, exercise library, documents — is either gated by the single `automation_enabled` flag or not gated at all.

---

## Section A — Analytics flow completeness

### A.0 Panel inventory

Page shell: `app/Filament/Physio/Pages/Analysis.php:25-409`, view `resources/views/filament/physio/pages/analysis.blade.php`, partials `resources/views/filament/physio/pages/partials/analytics-attendance-section.blade.php` and `analytics-patient-table.blade.php`, styles `public/css/filament/Physio/Pages/analytics.css` (1327 lines).

Columns: **Renders** — does it exist and paint. **Period** — respects the selected period (`ResolvesPeriodDateRange::resolve`, `app/Core/Export/ResolvesPeriodDateRange.php:34-56`) or uses its own window. **Outcome** — which appointment-outcome definition. **Week** — week boundary. **Gate** — plan key. **Tests** — ✅ values asserted · ◐ render/gating only · ❌ none. **Export** — present in PDF and Excel, and does it match the page.

| # | Panel | File:LINE | Renders | Period | Outcome definition | Week | Gate key | Tests | Export |
|---|---|---|---|---|---|---|---|---|---|
| P1 | Stat card "Sessions confirmed" | `analysis.blade.php:176-197`; `AnalyticsRepository.php:150-159` | yes | yes | `status=completed AND status_source=therapist` ✅ | n/a | `stat_cards` | ✅ `AnalyticsNewMetricsTest.php:510` | PDF `analytics-report.blade.php:55-58`, Excel `SummarySheet` — match |
| P2 | Stat card "Active patients" | `analysis.blade.php:203`; `PatientCaseMetricsRepository.php:405-428` | yes | yes | n/a (case overlap) | n/a | `stat_cards` | ✅ `AnalyticsStatCardsTest.php:47` | yes — match |
| P3 | Stat card "New patients" | `analysis.blade.php:215`; `AnalyticsRepository.php:161-164` | yes | yes | n/a | n/a | `stat_cards` | ◐ | yes — match |
| P4 | Stat card "Appointments held" | `analysis.blade.php:227-247`; `AppointmentRepository.php:310-320` | yes | yes | `status NOT IN (cancelled, missed)`, confirmed or not — stated in the tooltip ✅ | n/a | `stat_cards` | ✅ `AnalyticsStatCardsTest.php:168` | yes — match |
| N-1 | Stat card "Reminders sent" | `analysis.blade.php:255-275`; `AnalyticsService.php:68-81` | yes | yes | n/a (audit rows) | n/a | `reminders_sent` | ✅ `RemindersSentAnalyticsTest.php:132` | **missing from both exports** |
| P5 | Stat-card trend deltas | `AnalyticsService.php:628-638` | yes | equal-length preceding window, **not calendar-aligned** | inherits | n/a | `stat_cards` | ✅ | yes |
| P6 | Key insight banner | `analysis.blade.php:284-292`; `AnalyticsService.php:578-626` | yes | **mixed** — busiest day and session delta use the period, the unbooked count is "as of today"; the banner does not say so | inherits | `session_busiest_days` **and** `unbooked_patients_list` (`PhysioAnalyticsMetricGate.php:65-71`) | ◐ zero state only (`PhysioAnalyticsPlanGatingTest.php:77`); sentence content ❌ | not exported |
| N-2 | "Mid-treatment, nothing booked" table | `analysis.blade.php:293-338`; `PatientCaseMetricsRepository.php:134-163` | yes | **own window — as of today**; the subtitle says so (`analysis.blade.php:321-324`) ✅ | activity counts any completed appointment incl. auto-closed, deliberately (`PatientCaseMetricsRepository.php:273-282`) | n/a | `unbooked_patients_list` | ✅ `AnalyticsNewMetricsTest.php:218,249` | yes, uncapped (`UnbookedPatientsSheet`, `analytics-report.blade.php:180-212`) — match |
| P7+P8 | "Appointments by status" chart (replaces booked-vs-completed **and** the status donut) | `analysis.blade.php:355-380`; `AnalyticsRepository.php:202-243` | yes | yes | five series: completed (confirmed), unconfirmed, missed, cancelled, scheduled ✅ | n/a | **none — ungated** | ✅ `AnalyticsRepositoryTest.php:218` | yes (`AppointmentsSheet`, `analytics-report.blade.php:81-103`) — match |
| P13 | "Case completion rate" card | `analysis.blade.php:392-418`; `AnalyticsRepository.php:451-495` | yes | yes | n/a (case dates) | n/a | `case_completion_rate` | ✅ `CaseCompletionRatePresentationTest.php:10` | yes (`CaseCompletionSheet`) — match |
| N-3 | "WhatsApp reminders sent" chart | `analysis.blade.php:421-441`; `AnalyticsService.php:89-99` | yes | yes | n/a | n/a | `reminders_sent` | ✅ `RemindersSentAnalyticsTest.php:77` | **missing from both exports** |
| P9 | "Cases opened vs closed" | `analysis.blade.php:445-470`; `AnalyticsRepository.php:367-421` | yes | yes | n/a | n/a | `case_opened_closed` | ✅ `AnalyticsCrossTherapistScopingTest.php:87`, `AnalyticsRepositoryTest.php:261` | yes (`CasesSheet`) — match |
| P10 | "Peak appointment hours" | `analysis.blade.php:473-498`; `AnalyticsRepository.php:423-449` | yes | yes | `status != cancelled` — includes auto-closed and future scheduled | n/a | `session_peak_hours` | ◐ markup only (`PeakLabelStyleTest.php`) — values ❌ | yes (`SchedulingSheet`) — match |
| N-4 | "No-show rate by weekday and hour" heatmap | `analytics-attendance-section.blade.php:8-96`; `AnalyticsService.php:172-262` | yes | yes | `missed ÷ (missed + confirmed-completed)`; unconfirmed excluded from both sides and reported separately ✅ | Monday first (`AnalyticsService.php:203`, `EXTRACT(ISODOW …)` `AnalyticsRepository.php:264`) ✅ | `no_show_by_slot` | ✅ `AnalyticsNewMetricsTest.php:57-176` | **missing from both exports** |
| N-5 | "Booking lead time" | `analytics-attendance-section.blade.php:98-127`; `AnalyticsService.php:273-324` | yes | yes | all statuses | n/a | `booking_lead_time` | ✅ `AnalyticsNewMetricsTest.php:178,203` | **missing from both exports** |
| P14 | "Busiest days of the week" | `analysis.blade.php:506-526`; `AnalyticsRepository.php:498-521` | yes | yes | `status != cancelled` | Monday first in the label map (`AnalyticsService.php:449-457`) ✅ | `session_busiest_days` | ❌ values | yes (`SchedulingSheet`) — match |
| N-6 | "Exercise library usage" bar list | `analysis.blade.php:536-565`; `AnalyticsRepository.php:545-570` | yes | yes (session date) | n/a | n/a | `exercise_library_usage` | ✅ `AnalyticsNewMetricsTest.php:374-443` | yes (`ExerciseUsageSheet`) — match |
| P11 | "Body areas treated" bar list (rebuilt) | `analysis.blade.php:568-594`; `AnalyticsRepository.php:586-616` | yes | yes (case open date) | n/a | n/a | `case_body_areas` | ✅ `AnalyticsNewMetricsTest.php:446-508` | yes (`BodyAreasSheet`) — match |

Cut since the earlier audit and confirmed gone from code, views, exports and the plan catalogue: **P8** as a separate donut, **P12** case severity, **P15** inactive-patients list, **P18** inactive-patients export, **P19** `getSessionsOverTime`, **P20** `getAvgSessionsPerCase`, **P25** dashboard "missed this week" property. Verified by grep across `app/`, `resources/`, `database/` — the only surviving references to the retired keys are in one test file (§A.4).

Other surfaces checked:

| Surface | Period | Week | Notes |
|---|---|---|---|
| Physio Dashboard (P21–P24) | own windows (today / this week / all-time open cases) | Mon–Sun via `GetTherapistAppointmentStatsAction.php:50,68` → `ResolvesPeriodDateRange::currentWeek()` ✅ | The duplicated week/today counting (§D-11) is gone: `Dashboard.php:100-122` now delegates to the shared action. "Open cases · Under your care" (`dashboard.blade.php:157-163`) still counts **patients**, not cases (§A.3). |
| Daily briefing (P27–P34) | today / this week / this calendar month | Mon–Sun via `GetDailyBriefingAction.php:54` ✅ | Key insight now plan-gated identically to the page (`GetDailyBriefingAction.php:99`) — §F-5 closed. |
| Appointments page stat strip (P35) | today / this week | Mon–Sun ✅ | Labels read "Remaining" and "Missed" on desktop; the window is only disclosed on phones (`appointments.blade.php:501,506`, class `appt-phone-only`). |
| Patients list (P36–P38) | none (all-time) | n/a | "Open cases" / "Closed cases" (`patients.blade.php:442-449`) count **patients**, not cases. |
| Income statement (P39–P43) | own resolver | Mon–Sun (`TransactionRepository.php:298-303`) ✅ | No analytics metric gate; gated only by `analytics_exports_enabled` for the PDF. |
| Subscription usage (P45) | 30-day trend | n/a | Unchanged. |
| Appointments week PDF export | week of the requested date | **Sunday-start** (`ExportAppointmentsWeekPdfAction.php:21`, `startOfWeek(Carbon::SUNDAY)`) ❌ | Calendar artefact, not a metric, but it contradicts "weeks run Monday to Sunday". |
| Appointments page week view | week of the cursor | **Sunday-start** (`Appointments.php:640`) ❌ | Same. |
| `TherapistRepository::subscriptionEndingRange` | "week" filter | `Carbon::now()->endOfWeek()` with no explicit day (`TherapistRepository.php:151`) | Locale-dependent; every other call site passes an explicit day. |

### A.1 What was planned and never built

Cross-reference of the 12 target metrics from `analytics-surface-audit.md:485-507`:

| # | Target metric | Status | Evidence |
|---|---|---|---|
| 1 | Revenue at risk (next 7 days), weighted by per-patient no-show rate | **not built** | Needs `appointment_schedules.fee_amount`/`fee_currency` — both absent (verified against the live schema). |
| 2 | No-show and late-cancel rate by weekday, time of day, new vs returning | **partially built** | No-show by weekday × hour is built and tested (N-4). The **new-vs-returning split is not built**; **late-cancel is not built** (`cancelled_at` absent, and `appointment_status_events` carries no pre-deploy history). |
| 3 | Patients mid-treatment with no future appointment, ranked by days since last visit | **built** | N-2, `PatientCaseMetricsRepository.php:146-163`. |
| 4 | Discharge vs silent drop-off ratio | **not built** | `injuries.closure_reason` absent. `injuries.discharge_summary` exists but is populated on **0 of 23** local cases. |
| 5 | Schedule utilization plus unsellable gaps under 30 minutes | **not built** | No availability table (`therapist_availability` and `availabilities` both absent). |
| 6 | Attendance with delivered reminder vs failed or unarmed | **partially built** | Reminder **volume** is built (N-1, N-3) from `audit_logs` `reminder.sent`. It is never joined to attendance, so the actual question — do reminded appointments get attended — is unanswered. Delivery receipts still absent. |
| 7 | Average visits and revenue per episode of care | **not built** | Visits are computable (median 3.5 sessions per closed case locally); revenue needs `transactions.appointment_id` or `injury_id`, both absent. |
| 8 | New vs returning patient mix over time | **not built** | No query exists. Fully computable today. |
| 9 | Rebooking rate at visit completion | **not built** | Newly *feasible* exactly rather than by proxy: `appointment_status_events` now records the confirm timestamp (`AppointmentStatusEventRepository.php:22-30`). Nothing reads it. |
| 10 | Booking lead time distribution | **built** | N-5, `AnalyticsRepository.php:294-315`. |
| 11 | Capacity forecast for the next 4 weeks | **not built** | Blocked on the same availability table as #5. |
| 12 | Outcome delta per condition, sessions to meaningful improvement | **not built** | Fully computable — see §C. |

**Score: 3 built (#3, #10, and the no-show half of #2), 2 partially built (#2, #6), 8 not built.** Against the original 12, that is 3 finished and 9 outstanding.

Four panels were built that were *not* on the original list: the unified appointments-by-status chart (P7+P8), exercise library usage (N-6), the rebuilt body-areas panel (P11), and the reminders-sent pair (N-1, N-3). Counting the whole Analysis surface: **17 panels live, 15 of them covered by value-asserting tests, 2 by render-only tests.**

### A.2 Built but not wired

1. **`AppointmentStatusEventRepository::historyFor()` has no caller.** `app/Domains/Appointments/Repositories/AppointmentStatusEventRepository.php:36-43`. The table is written on every transition and every hard delete (`AppointmentRepository.php:242-264,285-308`) but nothing ever reads the history — no UI, no metric, no export. The whole audit trail is currently write-only.
2. **`caseCompletionRate['total_active']` is computed and rendered nowhere.** Produced by an extra `COUNT(*)` at `AnalyticsRepository.php:467-469`, passed through `AnalyticsService.php:432`, and absent from the page (`analysis.blade.php:392-418`), from `CaseCompletionSheet.php:50-61` (whose docblock says it was deliberately cut) and from the PDF (`analytics-report.blade.php:127-137`). One wasted query per page load and per export.
3. **`AnalyticsService::NO_SHOW_MIN_SAMPLE` is read straight out of the service by a view** (`analytics-attendance-section.blade.php:14`). Wired, but it couples the partial to the service class rather than to the payload, which already carries `min_sample` (`AnalyticsService.php:255`).
4. **No plan gate key is defined-but-unchecked and none is checked-but-undefined.** Verified programmatically: `SubscriptionPlanFeatureCatalog::analyticsMetricKeys()` and the constants on `PhysioAnalyticsMetricGate` are the same set of 11, with an empty diff in both directions.

### A.3 Wired but broken

1. **Exercise library usage can be up to 120 s stale after the write that changes it.** `getExerciseUsage` is a versioned metric (`AnalyticsRepository.php:545-556`) but its source is the `session_exercise` pivot, and **no observer is registered on that pivot** (`app/Providers/AnalyticsServiceProvider.php:24-27` registers only `AppointmentSchedule`, `Injury`, `Patient`, `WorkoutSession`). Prescribing an exercise does not bump the version.
2. **`WorkoutSessionAnalyticsObserver` never bumps the analytics version.** `app/Domains/Analytics/Physio/Observers/WorkoutSessionAnalyticsObserver.php:34-37` only forgets the unbooked-patients key. Any future session-derived metric (including §C's proposal) will be stale for the TTL.
3. **Key insight mixes two time bases in one sentence with no disclosure.** `AnalyticsService.php:579-580` combines a period-scoped busiest day and a period-scoped session delta with an as-of-today unbooked count; the banner text (`analysis.blade.php:289`) states no window. The panel it draws the count from *does* disclose its window (`analysis.blade.php:321-324`), so the page contradicts itself.
4. **"Cases opened or closed … may differ from appointment activity below"** (`analysis.blade.php:449`). The appointments chart is **above** this panel (line 357), not below. The cross-reference is simply wrong.
5. **"Open cases" means patients on two surfaces.** `dashboard.blade.php:157-163` and `patients.blade.php:442-449` both label a **patient** count as a case count (`PatientCaseMetricsRepository.php:383-392` counts `Patient` rows with an open case). A therapist with one patient holding three open cases sees "1". §D-3 of the earlier audit, still open.
6. **Empty and locked states are applied inconsistently by page depth.** The stat grid renders a blurred zero-value preview under a lock overlay (`analysis.blade.php:170,280-282`); mid-page panels render an in-card lock block; the two reference panels are omitted outright (`analysis.blade.php:533`, comment at 527-530). Three different answers to the same question, deliberately — but the rule is undocumented anywhere a user can see.
7. **`InjuryAnalyticsObserver` still busts on `severity`.** `app/Domains/Analytics/Physio/Observers/InjuryAnalyticsObserver.php:25` keeps `severity` in `ANALYTICS_COLUMNS` although no surviving metric reads it. Harmless over-invalidation, and a leftover pointer to the cut panel.

### A.4 Dead code introduced by the recent work

1. **`tests/Feature/Filament/Admin/SubscriptionPlansPageTest.php:87,410,412` still pass the retired keys** `session_status_breakdown` and `case_severity` into plan payloads. Because both assertions compare against `SubscriptionPlanFeatureCatalog::normalizeForForm($features)` (lines 102, 425) and normalisation silently drops unknown keys (`SubscriptionPlanFeatureCatalog.php:130-134`), the tests still pass — but they no longer prove that selected metrics persist. They now prove only that unknown keys are filtered. **This is the one place the cut metrics survive in the repository.**
2. **`PhysioExportType::UnbookedPatientsXlsx` keeps the stored value `inactive_patients_xlsx`** (`app/Domains/Exports/Enums/PhysioExportType.php:16`). Deliberate and documented, for in-flight queue rows — but it needs a removal date, or it becomes permanent.
3. `injuries.severity` is still populated and indexed and is still in the cache-bust column list, with no reader. Not dead code exactly; a dangling dependency.
4. No orphaned query, service method or repository method was found in the analytics domain: all 19 public analytics service/repository methods have at least one production caller (verified by grep against `app/` and `resources/`). The old lapsed queries are gone — `PatientCaseMetricsRepository` now has exactly one lapsed definition (`lapsedCasesQuery`, `:263-271`) and one unbooked definition (`unbookedPatientsQuery`, `:146-163`) over a shared base (`openCaseActivityQuery`, `:283-325`).

### A.5 Schema items outstanding

Confirmed present:

- **`appointment_status_events`** — `database/migrations/2026_09_27_000001_create_appointment_status_events_table.php`, table exists locally. Append-only, no FK on `appointment_schedule_id` so history outlives hard deletes, `therapist_id` denormalised for tenant scoping, no backfill.
- **`appointment_schedules.status_source`** — `database/migrations/2026_09_27_000002_…`, column exists locally, `default 'system'` so legacy completed rows read as "Unconfirmed" until confirmed.

Migration state: all four `2026_09_27_*` migrations show **Ran** locally (`php artisan migrate:status`, batches 10–12). **Production and staging migration state is unverified** — it cannot be read from this environment. Given that `status_source` defaults to `'system'`, the deployment-day consequence is worth stating explicitly: until therapists start confirming, every historical completion reads as unconfirmed, so "Sessions confirmed" will read near zero and the no-show rate will report "not enough confirmed appointments" on most plans. That is correct behaviour and will look like a regression.

Still unbuilt (each verified absent against the live schema):

| Planned addition | Present | What it would unlock |
|---|---|---|
| `appointment_schedules.fee_amount`, `fee_currency` | no | Target metric #1 (revenue at risk), #7 revenue half. |
| `appointment_schedules.cancelled_at` | no | Late-cancel vs early-cancel, the missing half of #2. |
| `appointment_schedules.completed_at` | no | Superseded — `appointment_status_events.occurred_at` covers it for rows created after deploy. |
| availability table (`therapist_availability`) | no | #5 utilization and unsellable gaps, #11 capacity forecast. Blocks two metrics on its own. |
| `transactions.appointment_id` (or `injury_id`) | no | #7 revenue per episode. `transactions.patient_id` and `session_date` exist, so today only a fuzzy match is possible. |
| `injuries.closure_reason` | no | #4 discharge vs silent drop-off, reliably rather than heuristically. |
| `outcome_measures` table | no | Validated PROMs. Not needed for §C's pain-based proposal. |
| reminder delivery receipts | no | #6 at delivery level. The "Reminders sent" tooltip already admits this (`analysis.blade.php:266-268`). |

---

## Section B — UI and UX pass

### B1. Tooltips

Every tooltip, popover and hover element on the Physio analytics surfaces:

| # | Element | Mechanism | Can overflow? | Keyboard | Touch |
|---|---|---|---|---|---|
| T1 | "Sessions confirmed" info tip | CSS-only: `position:absolute` bubble inside a `position:relative` span, shown on `:hover`/`:focus-within` (`analytics.css:947-1002`); trigger is a real `<button>` with `aria-describedby` (`analysis.blade.php:178-190`) | yes — fixed `width:220px`, `left:50%` + `translateX(-50%)`, **no edge detection** | ✅ focusable button, `:focus-within` reveals, `:focus-visible` outline (`analytics.css:968-971`) | ✅ tap focuses the button |
| T2 | "Appointments held" info tip | same | **yes, and this is the common case** — it is the 4th of 4 cards, so it is the rightmost card in the 4-column layout, which is the default at any container ≥ 48rem (`analytics.css:190-194`) | ✅ | ✅ |
| T3 | "Reminders sent" info tip | same (`analysis.blade.php:257-269`) | **yes — the reported bug.** Rightmost card in the 5-column layout (`analytics.css:936-940`). `.analytics-page` has no horizontal padding (`analytics.css:1-4`) and `main.fi-main` is forced to `padding-inline: 0` (`physio-panel.css:75-84`), so the card's right edge *is* the viewport edge; ~110px of a 220px bubble lands off-screen | ✅ | ✅ |
| T4 | No-show heatmap cells | native `title=` on `<td>` (`analytics-attendance-section.blade.php:56`) | no (browser-positioned) | ❌ `<td>` is not focusable | ❌ hover-only |
| T5 | No-show day totals | native `title=` on `<td>` (`analytics-attendance-section.blade.php:69`) | no | ❌ | ❌ |
| T6 | Locked export buttons (3 of them) | native `title="Available on {plan} plan"` on a `<span aria-disabled>` with `pointer-events:none` (`analysis.blade.php:97,105,312`; `analytics.css:892-896`) | no | ❌ | ❌ — and `pointer-events:none` means the native tooltip never fires at all, on any input. The `aria-label` on the sibling lock block (`analytics-feature-lock.blade.php:26`) is the only accessible copy. |

The `@media (max-width: 639px)` rule at `analytics.css:1016-1021` flips the bubble to `left:0`, which fixes the phone case and only the phone case. Between 640px and the 5-column threshold the rightmost card's tooltip clips at every width.

**Recommendation — one mechanism for all six.** Keep the existing `analytics-info-tip` markup (button trigger + `role="tooltip"` + `aria-describedby`), since it is already keyboard- and touch-reachable, and fix positioning once:

1. Replace `left:50%; transform:translateX(-50%)` with CSS anchor positioning and `position-try-fallbacks: flip-inline, block-start` where supported, guarded by `@supports (anchor-name: --x)`; otherwise fall back to a `[data-tip-align="end"]` variant (`right:0; left:auto; transform:none`) applied to the tips on the last card of each row. Because the row length changes with the container, the class must be driven by the same `@container main` query that sets the column count (`analytics.css:190,936`), not by a viewport `@media`.
2. Constrain the bubble with `max-width: min(220px, calc(100cqi - 32px))` so it can never exceed the container.
3. Convert T4–T6 from native `title=` to the same component. For the heatmap that means a focusable trigger per cell, which is 70+ tab stops — instead, put the counts in the cell's accessible name (`aria-label` on the `<td>`) and add one always-visible legend line under the grid, and keep `title=` only as a mouse convenience.
4. For T6, drop `pointer-events:none` from `.analytics-export-btn--locked` and use a real disabled `<button>` so the lock reason is reachable by hover, focus and touch.

### B2. Layout

1. **The stat row and the chart rows switch on different measurements.** `.analytics-stat-grid` uses `@container main (min-width: 48rem)` for 4 columns and `@container main (min-width: 72rem)` for 5 (`analytics.css:190-194,936-940`), while `.analytics-two-col` and `.analytics-three-col` collapse on `@media (max-width: 1023px)` (`analytics.css:736-748`). `main.fi-main` is the container (`physio-panel.css:82-83`), so it is narrower than the viewport by the sidebar. Consequence: **the five-card row needs a 1152px container, which needs roughly a 1400px+ viewport with the sidebar expanded.** At every common desktop width between those, the five cards render 4 + 1, with the "Reminders sent" card alone on a second row at full column width. At container < 48rem it is 2 + 2 + 1. The single-column phone rule is a viewport `@media` again (`analytics.css:786-788`), so between a narrow container and a wide viewport the grid is 2-up at phone-ish widths.
2. **Patient names in the mid-treatment table have no ellipsis and will overflow.** `.analytics-inactive-table` is `table-layout: fixed` with the patient column at 34% desktop / 42% phone (`analytics.css:651-661,1144-1156`), and the cell content is `display:flex` (`analytics.css:584-588`). `.analytics-patient-link` sets `min-width: 0` (`analytics.css:1062-1066`) but the inner `<span>` holding the name (`analytics-patient-table.blade.php:40`) has no `overflow`/`text-overflow`. At 375px that span gets ~106px after the 28px avatar and 10px gap — a two-part Arabic or hyphenated name overflows the cell.
3. **The mid-treatment table header and body are two separate `<table>` elements** (`analytics-patient-table.blade.php:12-22` and `:25-75`) and only the body scrolls (`max-height: 285px; overflow-y: auto`, `analytics.css:681-687`). Once the list exceeds 285px the body is narrower than the header by the scrollbar width, so every column is offset by a few pixels. `scrollbar-width: thin` reduces it; it does not remove it. On the Windows touchscreens this panel targets, classic scrollbars are wider than the macOS overlay default.
4. **The no-show heatmap is the tightest grid.** Up to 13 hour columns at `min-width: 34px` (28px on phone, `analytics.css:1122-1123,1324-1326`) plus a day label, a total column and 3px `border-spacing` reach ~570px, against a ~568px half-column at a 1150px container. `.analytics-heatmap-scroll { overflow-x: auto }` (`analytics.css:1099-1101`) handles it, but the panel horizontally scrolls at the *default* desktop width rather than only on small screens, and there is no shadow or fade cue that it scrolls.
5. **Exercise-usage rows degrade well; body-area rows degrade the same way.** `.analytics-barlist__row` drops from `minmax(6rem,11rem)` to `minmax(5rem,9rem)` at ≤1023px and to label+value with the bar hidden at ≤639px (`analytics.css:1206-1211,1287-1291,1302-1320`). The label gets `white-space: normal; overflow: visible` on phone (`analytics.css:1313-1316`) so long exercise names wrap instead of truncating — correct, and the opposite of what the patient table does two panels up.
6. **Chart legends wrap cleanly** (`flex-wrap: wrap; gap: 6px 14px`, `analytics.css:383-391`). The five-item appointments-by-status legend with inline counts (`analysis.blade.php:359-380`) is the longest; at a half-column it wraps to two or three lines and pushes the 220px canvas down inside a card whose height is not reserved, so the card grows while its neighbour does not.
7. **Table rows with an action button:** `analytics-inactive-col-actions` is 14% desktop / 22% phone with a 32px-min-height Book button (`analytics.css:1096-1098`). At 375px, 22% of ~343px = ~75px for a button whose label plus padding is close to that. It will not clip, but it has no comfortable touch margin, and 32px is below the 44px minimum the rest of this page adopts at ≤1023px (`analytics.css:751-768`).

### B3. Consistency

1. **Headers, subtitles, unit labels.** Eyebrows are reused across unrelated sections: "Caseload" labels both "Cases opened vs closed" (`analysis.blade.php:447`) and "Body areas treated" (`:570`); "Scheduling" labels both "Booking lead time" (`analytics-attendance-section.blade.php:99`) and "Busiest days of the week" (`analysis.blade.php:508`). Subtitle phrasing splits between "in the selected period" (`:358`) and "in this period" (`:425,449,477,510`). Punctuation splits too: `:358` and `:510` end in a full stop, `:425`, `:449` and `:477` do not. Units are bare counts everywhere except the case-completion card (`%`), the no-show grid (`%`) and the exercise list (`×`).
2. **Empty states.** Every panel has one and nine of them go through the same partial (`analytics-chart-empty.blade.php`), which always says "No data for this period / Try selecting a wider date range" — including on the no-show grid and the mid-treatment list, where a wider date range is not the remedy (the list is not period-scoped at all). The mid-treatment table has its own, better empty state ("Every patient with an open case has a next appointment", `analysis.blade.php:328`), and the no-show panel adds a second, more useful message below the generic one when unconfirmed appointments exist (`analytics-attendance-section.blade.php:87-91`) — which reads as two stacked empty states.
3. **Loading states.** First paint loads the stat cards, case completion, reminders stat, unbooked list, exercise usage, body areas and key insight synchronously (`Analysis.php:220-246`); the six chart series defer to a queued microtask (`Analysis.php:253-257`). Two skeleton overlays cover the gap: one on the stat grid (`analysis.blade.php:164-169`) and one on the whole charts region driven by Alpine's `chartsBooting` plus a `wire:loading` twin (`analysis.blade.php:341-352`). Because the charts region is skeletoned as a single block and the cards inside it have no reserved heights, **the page does jump** when the payload arrives — the legend wraps (B2.6) and the heatmap's summary line appears above a table whose height depends on the hour span.
4. **Colour reuse across charts is ambiguous.** `#155a7f` is "Completed" in appointments-by-status (`analysis.blade.php:813`) *and* "Opened" in cases-opened-vs-closed (`:910`, legend swatch `:453`). `#1a6b9e` is "Closed" for cases (`:911`) *and* "Bookings" in lead time (`:854`). `#f59e0b` is "Unconfirmed" (`:814`, swatch `analytics.css:1047`) *and* the peak-bar highlight in peak hours and busiest days (`analysis.blade.php:755`). So amber means "needs your attention" in one chart and "this is your best hour" in another. The statuses themselves are consistent within the status chart, and the heatmap uses its own green→red ramp (`analytics.css:1129-1133`) which does not collide.
5. **Rows naming a patient.** The one such surface is the mid-treatment table: every row links to the profile and offers Book (`analytics-patient-table.blade.php:38-41,56-63`) ✅. Exercise rows link to the exercise detail page (`analysis.blade.php:548-552`) but have no action. Body-area rows have neither a link nor an action (`:580`), although a body area is a searchable filter on the Patients list — a missed link.

### B4. Copy

Verbatim, with findings.

Page:

- "Analytics" / "Track sessions, caseload trends, and clinical insights for your practice." (`analysis.blade.php:69-70`) — "clinical insights" promises more than the one clinical panel delivers (§C).

Stat cards:

- "Sessions confirmed" + tooltip: *"Appointments in this period you marked completed yourself. Appointments closed automatically at their end time are not counted here — they show as \"Unconfirmed\" in Appointments by status, and are included in \"Appointments held\"."* (`analysis.blade.php:177,187-189`) — accurate and the best copy on the page.
- "Active patients" (`:203`) — no tooltip. Means "had an open case overlapping the period", including cases closed during it. Ambiguous against "Appointments held" and against the Patients-list "Patients" count.
- "New patients" (`:215`) — no tooltip. Counts *links to this therapist*, so an existing patient user newly linked counts as new. Ambiguous.
- "Appointments held" + tooltip: *"Every appointment dated in this period that was not cancelled and not marked missed, whether or not you confirmed it. Always at least \"Sessions confirmed\"; the difference is appointments still unconfirmed."* (`:228,238-240`) — accurate. But "held" claims attendance for **future scheduled** appointments inside the period, which the query includes (`AppointmentRepository.php:310-320`). On the 1st of a month the card counts appointments that have not happened. **Inaccurate label.**
- "Reminders sent" + tooltip: *"WhatsApp reminders handed to the provider for appointments in this period. Delivery to the patient's phone is not tracked yet."* (`:256,266-268`) — accurate, and correctly refuses to claim delivery ✅.
- Trend sub-lines are bare signed integers with no window named anywhere on the card (`:192-194` etc.), while the case-completion card *does* name its window ("vs last month", `AnalyticsService.php:640-650`). Inconsistent, and `previousPeriodComparisonLabel` says "last month" for any 9–32-day window, so a custom 20-day range compares against "last month".

Panels:

- "Key insight — {message}" (`:289`). Sentences: "{Day} is your busiest day." / "Confirmed sessions are up|down N vs the previous period." / "N mid-treatment patient(s) have nothing booked." (`AnalyticsService.php:601-620`). Two clauses are period-scoped, one is as-of-today; the banner names no window. **Ambiguous.**
- "Mid-treatment, nothing booked" / "Needs attention" / *"Open cases with no upcoming appointment, as of today — this list is not scoped to the selected period. Longest since last activity first."* (`:296-324`) ✅ best-in-class disclosure. Badge reads "{n} patients" even when n = 1 (`:301`) — no pluralisation.
- Table headings "Last activity", "Days since", "Open cases" (`analytics-patient-table.blade.php:16-18`) — "Days since" is a dangling phrase; "days since *what*" is answered only in the panel subtitle. "Open cases" here counts cases; two panels away on the dashboard the same words count patients.
- "Appointments by status" / "Performance trend" / *"Appointments dated in the selected period. Unconfirmed = closed automatically at end time, not yet confirmed by you."* (`:356-358`) ✅.
- "Case completion rate" / "Clinical insights" / "{n} of {m} cases closed" / "Completion rate" (`:394-403`) — the eyebrow claims clinical insight for a throughput ratio. See §C.
- "WhatsApp reminders sent" / "Patient reminders" / *"Appointments dated in this period, counted on the appointment date rather than the day the reminder went out"* (`:423-425`) ✅ accurate; no full stop.
- "Cases opened vs closed" / "Caseload" / *"Cases opened or closed in this period, by case open and close dates — may differ from appointment activity below"* (`:447-449`) — **inaccurate**: the appointments chart is above.
- "Peak appointment hours" / "Capacity" / *"Appointments dated in this period, excluding cancelled, by start time"* (`:475-477`) — the eyebrow says "Capacity" but there is no availability data, so this is demand. **Inaccurate eyebrow.**
- "No-show rate by weekday and hour" / "Attendance" / the long min-sample subtitle (`analytics-attendance-section.blade.php:10-16`) ✅ the most careful copy in the codebase. Summary line "Not enough confirmed appointments to calculate · N missed of M (a rate needs 10)" ✅.
- "Booking lead time" / "Scheduling" / *"…Days between booking and the appointment date; rescheduled appointments are measured to their current date."* (`:99-104`) ✅. Summary "N logged after the fact, excluded" ✅.
- "Busiest days of the week" / "Scheduling" / *"Appointments dated in this period, excluding cancelled. Weeks run Monday to Sunday."* (`analysis.blade.php:508-510`) — accurate, but this panel excludes cancelled while the status chart above shows them, and neither says so.
- "For reference" / "Exercise library usage" / "Exercise library" / *"Most prescribed over sessions dated in this period, top 10."* (`:534-541`) ✅.
- "Body areas treated" / "Caseload" / *"Cases opened in this period by body area, top 7. Spelling and casing are grouped together."* (`:570-574`) — says **cases**, and the row value pluralises "case" correctly (`:586`) ✅. But the panel title says "areas **treated**" while the query counts areas **opened**; a case opened last year and treated all month is absent. **Inaccurate title.**
- Lock copy: "Available on Basic plan" / "Upgrade your subscription to unlock this insight." (`analytics-feature-lock.blade.php:30-32`) — always names Basic (`Analysis.php:120-123` hard-codes `BASIC_PLAN_NAME`), so if a third tier is ever added the message is wrong for it.
- Generic empty state: "No data for this period" / "Try selecting a wider date range" (`analytics-chart-empty.blade.php:8-9`) — wrong advice on the mid-treatment panel, which ignores the date range.

---

## Section C — Clinical insights slot

### C.1 Is the case completion rate the right occupant?

No. It fails the brief's own test: it tells the therapist about **throughput**, not about clinical work. `closed_this_period ÷ caseload_in_period` (`AnalyticsService.php:397-404`) moves when a therapist tidies up stale case records, and it moves in the same direction whether a case closed because the patient recovered or because they stopped coming. It also cannot distinguish the two — `injuries.closure_reason` does not exist, and `discharge_summary` is populated on 0 of 23 local cases. It belongs under a "Caseload" eyebrow next to "Cases opened vs closed", where its denominator is already explained.

### C.2 What clinical data actually exists

Local seeded database, 2026-09-27, all 23 cases and 89 sessions. **These are seed numbers and almost certainly do not reflect production — the pain values in particular are visibly synthetic (21 of 23 cases start at exactly 7).**

| Field | Population | Detail |
|---|---|---|
| `workout_sessions.pain_level_before` | **89 / 89 (100%)** | |
| `workout_sessions.pain_level_after` | **89 / 89 (100%)** | Both present on all 89 rows |
| `injuries.severity` | **23 / 23 (100%)** | moderate 12, mild 7, severe 4 |
| `injuries.body_area` | **23 / 23 (100%)**, 8 distinct | Knee 4, Shoulder 4, Ankle 3, Hip 3, Lower Back 3, Neck 3, Elbow 2, Wrist 1. **The free text is clean here** — already title-cased, no casing or whitespace variants. The repository's case- and whitespace-insensitive grouping (`AnalyticsRepository.php:596,610-612`) is therefore untested against real mess. |
| `injury_psychological.stress_level` | **1 / 23 cases (4%)** | `motivation_level` and `compliance_level` identical: 1 row |
| `injury_pain_points` | **0 rows** | Unusable |
| `injuries.discharge_summary` | **0 / 23** | Unusable |
| Sessions per case | min 1, median 4, mean 3.87, max 6; **0 cases with no sessions**; 22 of 23 have ≥ 2 | |
| Case duration, `injury_date` → `end_date`, closed cases | 8 closed cases: 21, 21, 21, 25, 26, 36, 51, 62 days; median 25.5 | All 8 closed cases have both dates |
| Closed cases median session count | 3.5 | |

Pain change per case, first session's `pain_level_before` → last session's `pain_level_after`, all 23 cases: every case improved, deltas from +2 to +6, median +5. Grouped by body area (n ≥ 1): Elbow +5.5, Neck +5, Shoulder +5, Hip +5, Wrist +5, Ankle +4.5, Knee +4.5, Lower Back +4. The uniformity is a seeding artefact.

**Conclusion: the only clinically complete data in this schema is the NPRS pair on `workout_sessions`, plus `body_area` and `severity` as grouping keys.** Everything psychological, every pain map and every discharge narrative is empty and cannot carry a panel.

### C.3 Candidate panels

All five are per-therapist scoped through the same pairing the rest of the domain uses (`injuries.therapist_id` + `patients.user_id`/`therapist_id`, `deleted_at IS NULL` — `AnalyticsRepository.php:627-636`). All five need a minimum-sample rule modelled on `NO_SHOW_MIN_SAMPLE` (`AnalyticsService.php:18`), because at n = 1 a median is theatre.

**C1 — Pain change per case, by body area.** Median NPRS points dropped from the first session's `pain_level_before` to the last session's `pain_level_after`, for cases with ≥ 2 scored sessions dated in the period, broken down by body area. Verified to run against the local DB:

```sql
with scoped as (
  select ws.injury_id, ws.session_date, ws.id, ws.pain_level_before, ws.pain_level_after
  from workout_sessions ws
  join injuries i on i.id = ws.injury_id
  join patients p on p.user_id = i.user_id and p.therapist_id = i.therapist_id
  where i.therapist_id = :therapist and p.deleted_at is null
    and ws.session_date between :from and :to
    and ws.pain_level_before is not null and ws.pain_level_after is not null
), ranked as (
  select injury_id, pain_level_before, pain_level_after,
         row_number() over (partition by injury_id order by session_date, id)            as rn_first,
         row_number() over (partition by injury_id order by session_date desc, id desc)  as rn_last,
         count(*)     over (partition by injury_id)                                      as n
  from scoped
)
select i.body_area,
       count(*)                                                                                as cases,
       percentile_cont(0.5) within group (order by f.pain_level_before - l.pain_level_after)    as median_drop
from ranked f
join ranked l on l.injury_id = f.injury_id and l.rn_last = 1
join injuries i on i.id = f.injury_id
where f.rn_first = 1 and f.n >= 2
group by i.body_area
order by median_drop desc;
```

Completeness needed: both pain columns on ≥ 2 sessions per case (currently 100% / 22 of 23 cases) and a body area (100%). **What the therapist does differently:** sees which presentations they move and which they do not, and reconsiders protocol or onward referral for the laggards. Rendered as a bar list, it reuses `analytics-barlist` verbatim.

**C2 — Sessions to meaningful improvement.** Median number of sessions until a case's `pain_level_after` first sits ≥ 2 points below the first session's `pain_level_before` (the conventional NPRS minimal clinically important difference; the threshold must be a named constant, not a magic number). Same `scoped` CTE, then a running comparison against the first value with `min(rn) filter (where …)`. Completeness: identical to C1. **Does differently:** knows whether "you should feel better in three visits" is a promise they actually keep, and spots cases already past the usual point with no change.

**C3 — Intra-session relief vs lasting change.** Two numbers side by side: mean `pain_level_before − pain_level_after` **within** a session (relief), and the C1 across-case delta (lasting change). Trivially computable, no new joins. **Does differently:** separates "every session feels good and nothing sticks" — a manual-therapy-only pattern — from durable progress. This is the sharpest diagnostic of the five and the cheapest to build.

**C4 — Outcome by intake severity.** C1's delta and C2's session count grouped by `injuries.severity` instead of body area. Completeness: 100% locally, but three buckets with 23 cases gives n = 4 in the smallest. **Does differently:** validates or breaks their own triage.

**C5 — Discharge profile.** For cases closed in the period: median days open and median sessions delivered. Verified to run (8 closed cases: median 25.5 days, 3.5 sessions). **Does differently:** gives them a real figure for "how long will this take" at the first consultation. Weakest of the five clinically — it is closer to throughput, which is what the slot currently holds.

### C.4 Ranking and recommendation

1. **C3 — intra-session relief vs lasting change.** Cheapest, most diagnostic, needs no minimum-sample gymnastics to be honest, and fits a narrow card as two numbers.
2. **C1 — pain change by body area.** Most actionable, reuses an existing component, but needs the min-sample rule and is the one most exposed to messy production `body_area` text.
3. **C2 — sessions to meaningful improvement.** Valuable, but requires agreeing and defending a threshold before it can ship.
4. **C4 — outcome by intake severity.** Good, small n.
5. **C5 — discharge profile.** Skip for this slot; it is another throughput metric.

**Recommendation: put C3 in the "Clinical insights" slot and move the case completion rate next to "Cases opened vs closed" under the "Caseload" eyebrow.** C3 answers a question only a clinician can act on, from the one clinical field this schema actually populates, in the ~35% column the slot occupies (`analytics.css:313-318`). Promote C1 to a full-width panel in the reference section once production `pain_level_*` coverage is measured — which is the prerequisite for all of this, since every number in §C.2 comes from seed data.

---

## Section D — Plan feature coverage (Admin panel)

### D1. The feature system

1. **Definition.** `app/Domains/Subscriptions/Support/SubscriptionPlanFeatureCatalog.php` is the single source: `analyticsMetricOptions()` (`:78-93`) lists the 11 keys with labels, `analyticsMetricKeys()` (`:98-101`) derives the key list, and `starterFeatures()` (`:20-30`) / `basicFeatures()` (`:39-58`) are the seeded shapes. `PhysioAnalyticsMetricGate` (`:19-39`) redeclares the same 11 as constants. There is no second catalogue.
2. **Storage.** One JSON column, `subscription_plans.features` (`database/migrations/2026_07_23_000001_add_features_to_subscription_plans_table.php`), cast to `array` (`SubscriptionPlan.php:46`), shaped `{automation_enabled: bool, analytics_exports_enabled: bool, analytics_metrics: string[]}`. All three fields are admin-editable. `normalizeForForm()` (`SubscriptionPlanFeatureCatalog.php:127-141`) coerces the booleans and filters `analytics_metrics` to the known keys, deduplicating and reindexing.
3. **Every gate that checks them.**

| Gate | File:LINE | Checks | Surface |
|---|---|---|---|
| `FeatureAccessService::hasAutomation` | `FeatureAccessService.php:36-39` | `automation_enabled` | Reminder send (`AppointmentReminderService.php:60`), fixed-time reminder queue (`QueueFixedTimeAppointmentRemindersAction.php:76`), expiry notices (`SubscriptionExpiryService.php:261`), monthly neglected-cases mail (`MonthlyNeglectedCasesReportService.php:56,87`), Settings reminder + location tabs (`Settings.php:87`, `ManagesPhysioSettingsReminders.php:164`, `ManagesPhysioSettingsLocations.php:89`), booking-modal location requirement (`ResolvesAppointmentBookingLocations.php:29-34`) |
| `FeatureAccessService::analyticsExportsEnabled` | `FeatureAccessService.php:41-44` | `analytics_exports_enabled` | Analysis header buttons (`Analysis.php:115-118` → `analysis.blade.php:49,72`), all three analytics export routes (`PhysioExportController.php:205-216`) |
| `PhysioAnalyticsMetricGate::access` | `PhysioAnalyticsMetricGate.php:48-57` | all 11 metric keys | Analysis page (`Analysis.php:218-246,284-306`), PDF/Excel payload (`ExportPhysioAnalyticsPdfAction.php:31-47`), daily briefing insight (`GetDailyBriefingAction.php:99`) |
| `PhysioAnalyticsMetricGate::allowsKeyInsight` | `PhysioAnalyticsMetricGate.php:65-71` | `session_busiest_days` ∧ `unbooked_patients_list` | Analysis banner, briefing insight |
| `RequiresActiveTherapistSubscription` | `app/Filament/Physio/Concerns/RequiresActiveTherapistSubscription.php:17-45` | lockout, not features | Page access to Analysis (`Analysis.php:27`) |
| Blade conditionals | `analysis.blade.php:43-63` | reads `$metricAccess` only — no independent checks | — |

No route middleware checks features. No Filament page is registered or hidden by a feature key.

4. **Admin UI.** `resources/views/filament/admin/pages/partials/subscription-plan-feature-gating-fields.blade.php`, used by both the create and edit modals on `app/Filament/Admin/Pages/SubscriptionPlans.php`. It is **two toggles plus an 11-checkbox list generated from `analyticsMetricOptions()`** (`:7-12,19-74`) — never free JSON. Submissions route through `SubscriptionPlanFormMapper::featuresToEditFormData()` (`SubscriptionPlanFormMapper.php:52-55`) → `normalizeForForm()`, so unknown keys cannot be saved through the UI.

### D2. Coverage matrix

Read from the live local `subscription_plans` rows (the seeder plus both September migrations applied), not from the catalogue source:

| Feature key | Free Trial (#1) | Starter (#2) | Basic (#3) |
|---|---|---|---|
| `automation_enabled` | ✗ | ✗ | ✓ |
| `analytics_exports_enabled` | ✗ | ✗ | ✓ |
| `stat_cards` | ✓ | ✓ | ✓ |
| `case_completion_rate` | ✓ | ✓ | ✓ |
| `session_peak_hours` | ✗ | ✗ | ✓ |
| `session_busiest_days` | ✗ | ✗ | ✓ |
| `case_opened_closed` | ✗ | ✗ | ✓ |
| `reminders_sent` | ✗ | ✗ | ✓ |
| `unbooked_patients_list` | ✗ | ✗ | ✓ |
| `no_show_by_slot` | ✗ | ✗ | ✓ |
| `booking_lead_time` | ✗ | ✗ | ✓ |
| `exercise_library_usage` | ✗ | ✗ | ✓ |
| `case_body_areas` | ✗ | ✗ | ✓ |
| **Total metrics** | **2 / 11** | **2 / 11** | **11 / 11** |

Free Trial's features come from `SubscriptionPlanSeeder::freeTrialPlanDefinition()` (`database/seeders/SubscriptionPlanSeeder.php:37`), which calls `starterFeatures()`.

Flags:

1. **Orphan keys (defined, never checked): none.** Verified programmatically — `array_diff(analyticsMetricKeys(), PhysioAnalyticsMetricGate constants)` is empty in both directions, all 11 each way.
2. **Ungated features.**
   - **"Appointments by status" has no key at all.** `Analysis.php:287` computes it unconditionally with the comment "always available (no plan gate)", and `ExportPhysioAnalyticsPdfAction.php:39` matches. So a Starter therapist gets the page's single richest chart and its PDF section and its Excel sheet for free. Deliberate, but it means Starter's real metric count is 3 panels, not 2.
   - **Six of the nine export types are not plan-gated at all**: `patientRecord`, `caseReport`, `incomeStatement`, `appointmentsDay`, `appointmentsWeek`, `appointmentsMonth` call only `authorizeTherapistProfile()` / ownership checks (`PhysioExportController.php:57,74,94,113,124,135`), never `authorizePhysioAnalytics()`. Only the three analytics exports are gated.
   - **The exercise library is not gated.** No `FeatureAccessService` call anywhere under `app/Domains/Exercises/`.
   - **Case documents and templates are not gated.**
   - Patient and storage limits *are* enforced, but through `therapist_profiles.max_patients` / `max_storage_mb` and `SubscriptionPlanUsageGuard` (`app/Domains/Subscriptions/Support/SubscriptionPlanUsageGuard.php:29-70`, called from the three assignment/fulfilment services) plus a runtime `assertCanAddPatient` on create (`PatientService.php:143`) — not through `features`. Two parallel entitlement systems.
3. **Keys checked but not in the catalogue: none** (same verification as #1). The admin UI cannot introduce one either, because `normalizeForForm` filters against `analyticsMetricKeys()`.
4. **Inconsistent gating.**
   - **Three gated metrics are on the page but in neither export.** `reminders_sent` (card and chart), `no_show_by_slot` and `booking_lead_time` are all absent from `ExportPhysioAnalyticsPdfAction::buildExportData()` (`:35-47`), from `AnalyticsExport::sheets()` (`AnalyticsExport.php:192-206`) and from `resources/views/exports/analytics-report.blade.php`. A Basic therapist sees three panels that cannot leave the screen. Not a leak — a coverage hole, and the reverse of the problem the gate was built to prevent.
   - **The mid-treatment Excel export is gated on the wrong key.** `PhysioExportController::unbookedPatients()` (`:50-55`) checks `analytics_exports_enabled` only, never `unbooked_patients_list`. A plan granting exports without that metric can export a list it cannot see. The bundled analytics exports get this right via `$when()`.
   - The daily briefing is now consistent with the page (`GetDailyBriefingAction.php:99`); the earlier §F-5 leak is closed.
5. **Plans with no differentiation: Free Trial and Starter grant byte-identical feature sets.** They differ only in `max_patients` (50 vs 150), `duration_days` (3 vs none) and price. Whatever the trial is meant to demonstrate, it demonstrates nothing the paid entry tier does not already restrict.
6. **Unreachable plan states.**
   - **`reminders_sent` without `automation_enabled`** renders a card and a chart that are structurally always 0, because the source rows are `audit_logs` `reminder.sent` (`AuditLogRepository.php:204-224`) and reminders are not sent at all without automation (`AppointmentReminderService.php:60`). Not reachable in the seeded plans — reachable in two clicks in the admin UI, which offers the metric checkbox and the automation toggle independently.
   - **The key insight needs two keys and says so nowhere.** Granting `session_busiest_days` alone, or `unbooked_patients_list` alone, silently suppresses the banner (`PhysioAnalyticsMetricGate.php:69-70`). The admin checkbox list gives no hint of the dependency.
   - **`analytics_exports_enabled` with zero metrics** produces an export of one ungated chart. Reachable in the UI.
   - No plan grants a metric whose data source is itself gated away, other than the reminders case.

### D3. Explicit answers

1. **Does every recently added panel have a key, and is it seeded for the right plans?** Yes for all six new gated panels — `reminders_sent`, `unbooked_patients_list`, `no_show_by_slot`, `booking_lead_time`, `exercise_library_usage`, `case_body_areas` are all in the catalogue and all present on the live Basic row, added by `2026_09_27_000003_add_reminders_sent_metric_to_basic_plan.php` and `2026_09_27_000004_update_analytics_metric_catalog_on_plans.php:25-31`. Both migrations edit the stored list in place rather than overwriting it, so admin customisations survive ✅. The exception is **"Appointments by status", which has no key by design** (§D2.2). The cut keys `case_severity`, `session_status_breakdown` and `inactive_patients_list` are removed from every plan by `2026_09_27_000004_…:23,36` ✅.

2. **A therapist whose plan cannot be resolved.** Traced through `FeatureAccessService::resolveCatalogPlan()` (`:51-79`):
   - **No subscription at all, or every subscription has `plan_id = null`** (manual `plan_json` extension): `findLatestPlanSubscriptionForTherapist` returns null (`SubscriptionRepository.php:118-126` filters `whereNotNull('plan_id')`), so `resolveCatalogPlan` returns null at `:57-59` and every gate answers false. **They see the page with all 11 metrics locked, plus the ungated appointments chart, and no exports.** Default-deny, documented as intentional at `:55-56` ✅.
   - **Plan row deleted after the subscription was written:** `$subscription->plan` is null → same default-deny (`:61-64`).
   - **Expired subscription:** `findLatestPlanSubscriptionForTherapist` **never looks at status, `ends_at` or expiry** — it takes the newest row with a `plan_id` by `id` descending. So an expired Basic therapist keeps full metric and export entitlement for as long as they can reach the page. Reaching it is separately blocked once `TherapistSubscriptionGuard::isLockedOut()` is true (`RequiresActiveTherapistSubscription.php:40-42`), but **during the post-expiry grace window they see everything**. That is consistent with the trait's documented intent; it is worth stating that entitlement and access are decided by two unrelated mechanisms.
   - **Malformed JSON:** if `features` is not valid JSON the `array` cast yields null and `?? []` handles it → default-deny ✅. But if `features.analytics_metrics` is a **scalar** (e.g. `{"analytics_metrics":"stat_cards"}`), `SubscriptionPlan::hasAnalyticsMetric()` calls `in_array($key, "stat_cards", true)` (`SubscriptionPlan.php:62`) and PHP 8 throws a `TypeError` — a 500 on the Analysis page, on every analytics export, and inside the daily briefing. Not reachable through the admin UI (`normalizeForForm` would itself fail first on `array_filter` of a string), so it needs a direct DB write, a bad seeder or a bad migration to occur. The gate has no defensive type check.

3. **Can an admin create a broken plan through the UI?** Not *broken* in the crash sense — the checkbox list plus `normalizeForForm` make invalid keys and malformed shapes unreachable. Admins can create **incoherent** plans, in four ways, none of which the form warns about: (a) `reminders_sent` with automation off — two permanently empty panels; (b) exactly one of the two key-insight dependencies — the banner vanishes with no explanation; (c) exports enabled with no metrics — an export containing one chart; (d) a duplicate of an existing tier's feature set, which is how Free Trial and Starter ended up identical.

4. **Capability outside analytics that should be gated and is not.**
   - **Exports other than analytics** — patient record, case report, income statement, and the daily/weekly/monthly appointment schedules: six queued PDF exports, no plan key (§D2.2). The most obvious packaging gap.
   - **The exercise library** — no key, despite per-therapist visibility machinery (`therapist_exercise_visibility`, `therapist_exercise_pins`) that would make library size a natural tier lever.
   - **Case documents and templates** — no key; both consume the storage quota, which *is* limited, so the intent may be that storage is the lever.
   - **WhatsApp reminders are gated, but coarsely.** One `automation_enabled` boolean covers reminder sending, fixed-time scheduling, expiry notices, the monthly neglected-cases email **and** whether the booking modal requires a clinic location (`ResolvesAppointmentBookingLocations.php:29-34`). Turning automation off for a tier silently changes a booking-form validation rule. That is not a plan feature; it is a behaviour change hiding behind one.
   - Patient and storage limits are covered by the parallel `max_patients` / `max_storage_mb` system, correctly enforced (§D2.2).

### D4. Target matrix

Free Trial should demonstrate the product, not mirror the cheapest paid tier. Starter should be honestly useful, not a lock-screen. Basic keeps everything.

| Feature key | Free Trial | Starter | Basic | Rationale |
|---|---|---|---|---|
| `automation_enabled` | ✓ | ✗ | ✓ | A 3-day trial that cannot send a reminder cannot demo the product's main automation. |
| `analytics_exports_enabled` | ✗ | ✗ | ✓ | Exports stay the paid differentiator. |
| `stat_cards` | ✓ | ✓ | ✓ | Baseline. |
| `case_completion_rate` | ✓ | ✓ | ✓ | Baseline; cheap. |
| `unbooked_patients_list` | ✓ | ✓ | ✓ | **Promote to Starter.** The one panel that directly makes a therapist money. It is the best possible advertisement for the tier above and costs one cached query. |
| `session_busiest_days` | ✓ | ✓ | ✓ | **Promote to Starter** — it is the key insight's other dependency, so promoting only one of the pair would silently kill the banner (§D2.6). |
| `session_peak_hours` | ✓ | ✗ | ✓ | Trial only, as a teaser. |
| `case_opened_closed` | ✓ | ✗ | ✓ | Trial only. |
| `reminders_sent` | ✓ | ✗ | ✓ | Must move with `automation_enabled`, never apart from it. |
| `no_show_by_slot` | ✗ | ✗ | ✓ | Needs a 10-appointment sample to say anything; pointless in 3 days. |
| `booking_lead_time` | ✗ | ✗ | ✓ | Same. |
| `exercise_library_usage` | ✓ | ✗ | ✓ | Trial only. |
| `case_body_areas` | ✓ | ✗ | ✓ | Trial only. |
| **Totals** | 11 metrics + automation | 4 metrics | 11 metrics + automation + exports | |

Where the current seeding differs from this target:

| # | Current | Target | File |
|---|---|---|---|
| 1 | Free Trial = `starterFeatures()`, 2 metrics, no automation | Own definition: 11 metrics, automation on, exports off | `SubscriptionPlanSeeder.php:37` — needs a `freeTrialFeatures()` on the catalogue |
| 2 | Starter grants 2 metrics | 4 — add `unbooked_patients_list` and `session_busiest_days` together | `SubscriptionPlanFeatureCatalog.php:25-28` + a migration in the pattern of `2026_09_27_000004_…` |
| 3 | "Appointments by status" ungated | Give it `session_status_breakdown` (revive the retired key) and grant it to all three tiers, so no panel sits outside the gate | `Analysis.php:286-287`, `ExportPhysioAnalyticsPdfAction.php:39` |
| 4 | `reminders_sent`, `no_show_by_slot`, `booking_lead_time` absent from exports | Add three PDF sections and three sheets | `ExportPhysioAnalyticsPdfAction.php:35-47`, `AnalyticsExport.php:192-206`, `analytics-report.blade.php` |
| 5 | Mid-treatment export gated on `analytics_exports_enabled` only | Also require `unbooked_patients_list` | `PhysioExportController.php:50-55` |
| 6 | Six non-analytics exports ungated | One `document_exports_enabled` key, granted to Starter and Basic | `PhysioExportController.php:57,74,94,113,124,135` |
| 7 | `automation_enabled` also decides a booking-form validation rule | Split that out of the feature flag | `ResolvesAppointmentBookingLocations.php:29-34` |
| 8 | `hasAnalyticsMetric` crashes on a scalar `analytics_metrics` | `is_array()` guard | `SubscriptionPlan.php:62` |
| 9 | Nothing asserts catalogue ⇄ gate parity, and nothing asserts the key-insight pair ships together | Add an architecture test over the two key sets and over each plan's dependency pairs | new test |
| 10 | `SubscriptionPlansPageTest.php:87,410,412` still pass retired keys, and pass vacuously | Use live keys and assert the selection round-trips | `tests/Feature/Filament/Admin/SubscriptionPlansPageTest.php` |

---

## Appendix — verification notes

- Gate ⇄ catalogue parity, plan feature rows, and every clinical count and prototype query in §C were run in the Docker `app` container against the local seeded database on 2026-09-27.
- Migration state was read with `php artisan migrate:status` in the same container. **Production and staging are unverified.**
- Schema presence/absence in §A.5 was read from `DB::getSchemaBuilder()`, not from migration filenames.
- Caller counts in §A.2 and §A.4 come from grep over `app/` and `resources/` only; test-only callers were excluded deliberately, which is why `historyFor()` reads as uncalled despite `tests/Unit/Domains/Appointments/AppointmentStatusEventsTest.php` existing.
- Rendered widths in §B2 are computed from the CSS, not measured in a browser. The container-vs-viewport breakpoint mismatch (B2.1) is read directly from `analytics.css:190,736,786,936` against `physio-panel.css:82-83`; the specific pixel thresholds are arithmetic from those rules and are **unverified in a real browser**.
