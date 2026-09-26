# Analytics Surface Audit (Phase 1, read-only recon)

Date: 2026-09-26 · Branch: `dev` · Scope: whole codebase, emphasis on the Physio panel.

Conventions:

- Every claim cites `path:LINE`. Anything not verified in code is marked **unverified**.
- "Therapist ID" always means `users.id`. This was verified in code: `appointment_schedules.therapist_id → users` (`database/migrations/2026_04_29_000033_create_appointment_schedules_table.php:16`), `patients.therapist_id → users` (`database/migrations/2026_04_29_000002_create_patients_table.php:16`), `injuries.therapist_id → users` (`database/migrations/2026_04_29_000013_create_injuries_table.php:16`), `workout_sessions.therapist_id → users` (`database/migrations/2026_04_29_000016_create_workout_sessions_table.php:17`) and `transactions.therapist_id → users` (`database/migrations/2026_06_15_000002_create_transactions_table.php:15`). The one exception is `therapist_locations.therapist_profile_id → therapist_profiles.id` (`database/migrations/2026_08_30_000003_create_therapist_locations_table.php`, create block).
- App time zone is `Asia/Beirut` (`config/app.php:94`). Every `Carbon::now()` below resolves in that zone.
- Size key: XS < 1h, S ≤ half a day, M 1–2 days, L 3+ days.

---

## 0. Headline facts

1. **There are no Filament widgets.** No class extends `StatsOverviewWidget`, `ChartWidget`, `TableWidget` or `Widget`, and no panel provider calls `->widgets()`. All panels register pages only (`app/Providers/Filament/PhysioPanelProvider.php:88-90`, `app/Providers/Filament/AdminPanelProvider.php:66`, `app/Providers/Filament/PatientPanelProvider.php:51-52`, `app/Providers/Filament/PublicPanelProvider.php:27`). Every metric is a custom Livewire page property or a custom Livewire component rendering Blade and Chart.js.
2. **70 analytics items** were found (67 live, 3 dead code): 46 in the Physio panel (including exports, the daily briefing and dead code), 23 in the Admin panel, and 1 scheduled report. The Patient panel has none (see §1.9). The public site renders no live numbers (§1.9).
3. The three most serious correctness issues are:
   - **Cross-therapist leak.** Case metrics join injuries to patients on `user_id` only and never filter `injuries.therapist_id` (`app/Domains/Analytics/Physio/Repositories/AnalyticsRepository.php:749-754`).
   - **"Completed" means "not otherwise marked".** Every scheduled appointment is auto-flipped to `completed` at its end time (`app/Domains/Appointments/Actions/CloseAppointmentAtEndTimeAction.php:40-43`).
   - **Status history is not recorded.** Status transitions and hard deletes are not audited or timestamped anywhere (`app/Domains/Appointments/Services/AppointmentService.php:334-420`).
4. **Premise correction.** The brief says `AppointmentService::update()` does not audit date and time changes. It does: `appointment.datetime.changed` is written with old and new date and time at `app/Domains/Appointments/Services/AppointmentService.php:207-222`. What is *not* audited is **status changes** (`complete` 334, `cancel` 345, `markNoShow` 360, `confirm` 323, `revertToScheduled` 382), **auto-close** (`CloseAppointmentAtEndTimeAction.php:40-43`) and **hard delete** (`AppointmentService.php:413-419`, `app/Domains/Appointments/Repositories/AppointmentRepository.php:247-249`).

---

## A. Inventory table

Legend. Scoped: ✅ correct · ⚠️ partially or conditionally wrong · ❌ leaks. Cached: TTL in seconds, or "no". Tested: ✅ values asserted · ◐ render or gating only · ❌ none. Verdict: C = correct · S = suspect · W = wrong · D = dead code.

| # | Name | Panel | Page | File | Metric | Source tables | Scoped | Cached | Tested | Verdict |
|---|---|---|---|---|---|---|---|---|---|---|
| P1 | Sessions completed | Physio | Analytics | `AnalyticsRepository.php:140-144` | count appts status=completed in range | appointment_schedules | ✅ | 120 | ✅ | S |
| P2 | Active patients | Physio | Analytics | `PatientCaseMetricsRepository.php:201-224` | patients with a case overlapping range | patients, injuries | ✅ | 120 | ✅ | C |
| P3 | New patients | Physio | Analytics | `AnalyticsRepository.php:146-149` | patient rows created in range | patients | ✅ | 120 | ◐ | C |
| P4 | Sessions this week/month/year | Physio | Analytics | `AppointmentRepository.php:256-266` | appts not cancelled/missed in range | appointment_schedules | ✅ | 120 | ✅ | S |
| P5 | Stat-card trend deltas | Physio | Analytics | `AnalyticsService.php:27-38,536-543` | current − equal-length previous window | (as P1–P4) | ✅ | 120 | ✅ | S |
| P6 | Key insight sentence | Physio | Analytics + Daily briefing | `AnalyticsService.php:485-531` | busiest day + completed delta + inactive count | appointment_schedules, patients, injuries | ✅ | mixed | ◐ | S |
| P7 | Appointments booked vs completed | Physio | Analytics | `AnalyticsRepository.php:259-306` | per bucket: status≠cancelled; status=completed | appointment_schedules | ✅ | 120 | ✅ | S |
| P8 | Appointment status donut | Physio | Analytics | `AnalyticsRepository.php:308-348` | count per status in range | appointment_schedules | ✅ | 120 | ◐ | S |
| P9 | Cases opened vs closed | Physio | Analytics | `AnalyticsRepository.php:350-404` | injuries by injury_date / end_date | injuries, patients | ❌ | 120 | ❌ | W |
| P10 | Peak appointment hours | Physio | Analytics | `AnalyticsRepository.php:406-432`, `AnalyticsService.php:210-234` | appts not cancelled by hour, 8am–5pm only | appointment_schedules | ✅ | 120 | ◐ | S |
| P11 | Body areas treated | Physio | Analytics | `AnalyticsRepository.php:434-459` | top 7 body_area of injuries opened in range | injuries, patients | ❌ | 120 | ❌ | W |
| P12 | Case severity | Physio | Analytics | `AnalyticsRepository.php:461-484` | severity of injuries opened in range | injuries, patients | ❌ | 120 | ❌ | W |
| P13 | Case completion rate | Physio | Analytics | `AnalyticsRepository.php:542-587` | closed in range ÷ caseload overlapping range | injuries, patients | ❌ | 120 | ✅ | W |
| P14 | Busiest days of week | Physio | Analytics | `AnalyticsRepository.php:589-614` | appts not cancelled by DOW | appointment_schedules | ✅ | 120 | ❌ | S |
| P15 | Inactive patients list (UI, cap 25) | Physio | Analytics | `AnalyticsRepository.php:621-747` | patients with active case, last completed appt < today−30 | patients, injuries, appointment_schedules | ✅ | 300 | ✅ | S |
| P16 | Analytics PDF export | Physio | Analytics → queued | `ExportPhysioAnalyticsPdfAction.php:23-39` | all of P1–P15 | as above | ❌ (inherits P9–P13) | inherits | ◐ | W |
| P17 | Analytics Excel export (8 sheets) | Physio | Analytics → queued | `ExportPhysioAnalyticsExcelAction.php:15-48`, `AnalyticsExport.php:47-57` | as P16 | as above | ❌ | inherits | ◐ | W |
| P18 | Inactive patients Excel export | Physio | Analytics → queued | `AnalyticsRepository.php:646-653` | unbounded P15 | as P15 | ✅ | no | ✅ | S |
| P19 | `getSessionsOverTime` | — | none | `AnalyticsService.php:60-124`, `AnalyticsRepository.php:180-257` | completed/cancelled/missed per bucket | appointment_schedules | ✅ | 120 | ❌ | D |
| P20 | `getAvgSessionsPerCase` | — | none | `AnalyticsService.php:328-359`, `AnalyticsRepository.php:486-540` | workout sessions ÷ distinct injuries | workout_sessions, injuries, patients | ❌ | 120 | ❌ | D |
| P21 | Today's appointments | Physio | Dashboard | `Filament/Physio/Pages/Dashboard.php:102-117` | all appts on today (all statuses) | appointment_schedules | ✅ | 30 | ◐ | S |
| P22 | Upcoming sessions ("This week") | Physio | Dashboard | `Dashboard.php:122-143` | scheduled appts today→Saturday | appointment_schedules | ✅ | 30 | ◐ | S |
| P23 | Open cases ("Under your care") | Physio | Dashboard | `Dashboard.php:87-96` → `PatientCaseMetricsRepository.php:179-188` | **patients** with ≥1 active/on_hold case | patients, injuries | ✅ | 60 | ✅ | S (label) |
| P24 | Pending follow-ups (list, 5 of 6) | Physio | Dashboard | `PatientCaseMetricsRepository.php:87-150` | open cases with no workout session in 30 days | patients, injuries, workout_sessions | ✅ | no | ✅ | C |
| P25 | Missed this week (property) | Physio | Dashboard (not rendered) | `Dashboard.php:148-169` | missed appts Sun–Sat | appointment_schedules | ✅ | 30 | ❌ | D |
| P26 | Today's schedule / next appt / has-more | Physio | Dashboard | `Dashboard.php:177-214` | today's rows; first scheduled with time ≥ now | appointment_schedules | ✅ | no | ✅ | C |
| P27 | Briefing: today count + 3 rows | Physio | Daily briefing modal | `GetDailyBriefingAction.php:56-61,108` | as P26 | appointment_schedules | ✅ | no | ◐ | C |
| P28 | Briefing: follow-ups (total ≤ 6) | Physio | Daily briefing | `GetDailyBriefingAction.php:64-74` | P24; "total" is capped at 6 | as P24 | ✅ | no | ◐ | S |
| P29 | Briefing: open case count | Physio | Daily briefing | `GetDailyBriefingAction.php:112` | P23 | as P23 | ✅ | 60 | ◐ | S |
| P30 | Briefing: unread notifications | Physio | Daily briefing | `GetDailyBriefingAction.php:113` | unread notifications | notifications | ✅ (unverified internals) | unverified | ◐ | C |
| P31 | Briefing: upcoming week | Physio | Daily briefing | `GetDailyBriefingAction.php:76-81` | P22 (uncached copy) | appointment_schedules | ✅ | no | ◐ | S |
| P32 | Briefing: missed this week | Physio | Daily briefing | `GetDailyBriefingAction.php:83-88` | missed Sun–Sat | appointment_schedules | ✅ | no | ◐ | S |
| P33 | Briefing: weekly insight | Physio | Daily briefing | `GetDailyBriefingAction.php:90-98` | P6 over a Sun–Sat week | as P6 | ✅ | mixed | ◐ | S |
| P34 | Briefing: month revenue/expenses/net | Physio | Daily briefing | `GetDailyBriefingAction.php:100-134` | P40 for the calendar month | transactions | ✅ | 60 | ◐ | C |
| P35 | Appointments page stat cards (today / remaining week / missed week) | Physio | Appointments | `GetTherapistAppointmentStatsAction.php:26-78` | as P21, P22, P25 | appointment_schedules | ✅ | 30 | ✅ | S |
| P36 | Total patients (caseload) | Physio | Patients list | `PatientsList.php:291-300` → `PhysioPatientListService.php:52-55` | unfiltered patient count | patients | ✅ | yes (TTL unverified) | unverified | C |
| P37 | Open cases | Physio | Patients list | `PatientsList.php:305-314` | as P23 | patients, injuries | ✅ | 60 | ✅ | S (label) |
| P38 | Closed cases | Physio | Patients list | `PatientsList.php:319-328` → `PatientCaseMetricsRepository.php:190-199` | **patients** with no open case | patients, injuries | ✅ | 60 | unverified | S (label) |
| P39 | Transaction count | Physio | Income statement | `ManagesIncomeStatementTransactions.php:460` | count of transactions in filter | transactions | ✅ (unverified internals) | unverified | ◐ | C |
| P40 | Revenue / Expenses / Net / Margin | Physio | Income statement | `TransactionRepository.php:77-104` | SUM(amount) by type over transaction_date | transactions | ✅ | 60 | ✅ | C |
| P41 | Income vs expense series | Physio | Income statement | `TransactionRepository.php:137-151,234-247` | SUM by bucket | transactions | ✅ | no | ✅ | C |
| P42 | Expense breakdown by category | Physio | Income statement | `TransactionRepository.php:117-135` | SUM by category | transactions, transaction_categories | ✅ | no | ✅ | C |
| P43 | Income statement PDF | Physio | Income statement → queued | `GeneratePhysioExportAction.php` (IncomeStatementPdf branch) | P40–P42 | transactions | ✅ | inherits | unverified | C |
| P44 | Session paid flag / session paid total | Physio | Patient case detail | `TransactionRepository.php:156-210` | SUM/flags by patient + session_date | transactions | ✅ | no | ✅ | C |
| P45 | Usage snapshot + 30-day trends | Physio | Subscription | `Subscription.php:165-195` → `TherapistUsageService.php` | patients vs max; storage vs quota; daily created | patients (withTrashed), file_usage | ✅ | no | ✅ | C |
| P46 | Exercise session-usage stats (JSON) | Physio + Admin | Exercise details | `SessionExerciseRepository.php:97-124`, `BuildsExerciseSessionUsageQuery.php:31-35` | usage counts, distinct patients/sessions | session_exercise, workout_sessions, injuries | ✅ (physio filtered by `injuries.therapist_id`) | no | unverified | C |
| A1 | Therapists total | Admin | Dashboard | `TherapistRepository.php:202-226` | profiles with a non-deleted user | therapist_profiles, users | n/a | 60 | ✅ | C |
| A2 | Patients total/active/disabled | Admin | Dashboard | `AdminPatientRepository.php:52-70` | **distinct users** with any patient row (incl. trashed rows) | users, patients | n/a | 60 | ✅ | S |
| A3 | Active subscriptions | Admin | Dashboard | `TherapistRepository.php:228-235` | profiles with subscription_ends_at > now | therapist_profiles | n/a | 60 | ✅ | C |
| A4 | Revenue this month vs prior | Admin | Dashboard | `AdminBillingService.php:44-86`, `PaymentRepository.php:74-84` | SUM payments.amount paid in calendar month | payments | n/a | 60 | ✅ | W (mixed currency) |
| A5 | Expiring (7-day window) | Admin | Dashboard | `TherapistRepository.php:237-246` | ends_at in notification window, not blocked | therapist_profiles, users | n/a | 60 | ✅ | C |
| A6 | WhatsApp messages last 24h | Admin | Dashboard | `AuditLogRepository.php:195-218` | audit rows activation_sent + reminder.sent | audit_logs | n/a | 60 | ✅ | S |
| A7 | Attention: expired / payment alerts / high storage / pending activation | Admin | Dashboard | `AdminDashboardService.php:35-52` | see §1.7 | therapist_profiles, payments, file_usage, users | n/a | 60 | ✅ | S |
| A8 | Online now + therapist names | Admin | Dashboard | `AdminDashboardService.php:57-74` | users seen in last 5 min | presence (unverified table) | n/a | no | ✅ | C |
| A9 | Recent activity feed | Admin | Dashboard | `AdminDashboardService.php:76-89` | last 5 audit rows | audit_logs | n/a | 30 | ◐ | C |
| A10 | Storage total / avg per therapist | Admin | Dashboard | `StorageRepository.php:101-121` | SUM file sizes | therapist_profiles, file_usage | n/a | no | ✅ | C |
| A11 | New therapists + trend | Admin | Analytics | `TherapistGrowthRepository.php:13-19`, `AdminAnalyticsService.php:109-137` | profiles created in range | therapist_profiles, users | n/a | 120 | ✅ | S |
| A12 | "New patient accounts" + trend | Admin | Analytics | `PatientGrowthRepository.php:13-18` | **patient rows** (links) created in range, incl. soft-deleted | patients | n/a | 120 | ❌ | W (label + soft deletes) |
| A13 | Subscriptions expiring within 30 days | Admin | Analytics | `TherapistGrowthRepository.php:36-47` | active users, ends_at within 30 days | therapist_profiles, users | n/a | 120 | ◐ | S |
| A14 | Storage at / near limit | Admin | Analytics | `StorageRepository.php:101-121` | ≥95% / 80–95% | therapist_profiles, file_usage | n/a | 120 | ✅ | C |
| A15 | Total/active therapists, total patients (computed, not rendered) | Admin | Analytics (CSV only) | `AdminAnalyticsService.php:124-129` | totals | therapist_profiles, users, patients | n/a | 120 | ◐ | S |
| A16 | Therapist growth chart | Admin | Analytics | `TherapistGrowthRepository.php:49-84` | profiles created per day/month | therapist_profiles | n/a | 120 | ✅ | S |
| A17 | Patient growth chart | Admin | Analytics | `PatientGrowthRepository.php:25-59` | patient rows per day/month | patients | n/a | 120 | ❌ | W |
| A18 | Subscription breakdown (status, plan), all-time | Admin | Analytics | `SubscriptionOverviewRepository.php:12-41` | COUNT(*) subscriptions by status / plan | subscriptions, subscription_plans | n/a | 120 | ◐ | S |
| A19 | Revenue availability placeholder | Admin | Analytics | `AdminAnalyticsService.php:214-226` | paid payment count ≥ 5 | payments | n/a | 120 | ✅ | C |
| A20 | Therapist limits table | Admin | Analytics | `TherapistLimitsRepository.php:14-102` | storage ≥80% or ends ≤30d | therapist_profiles, users, file_usage | n/a | 120 | ❌ | W |
| A21 | Admin analytics CSV export | Admin | Analytics → queued | `ExportAdminAnalyticsAction.php:63-73` | A11–A20 | as above | n/a | inherits | ✅ | inherits |
| A22 | Per-therapist WhatsApp usage | Admin | Therapist detail → Activity tab | `TherapistWhatsAppUsageService.php:23-43`, `AuditLogRepository.php:169-193` | activation + reminder.sent per therapist | audit_logs, patients, appointment_schedules | ✅ | no | ✅ | C |
| A23 | Billing global stats | Admin | Billing | `AdminBillingService.php:35-42`, `PaymentRepository.php:46-72` | all-time paid SUM, counts by status | payments | n/a | 60 | unverified | W (mixed currency) |
| R1 | Monthly neglected-cases workbook | — | Email (scheduler) | `routes/console.php:91-93`, `PatientCaseMetricsRepository.php:107-114` | P24 unbounded (cap 1000) | as P24 | ✅ | no | ✅ | C |

Count: P1–P46 (46), A1–A23 (23) and R1 give 70 rows. P19, P20 and P25 are dead code, and P43 and P39 are thin wrappers. Excluding the three dead items, **67 live surfaces**.

---

## 1. Per-item detail

Fields for each item: (1) location · (2) panel/page/route · (3) definition + query · (4) sources, soft deletes, therapist scoping · (5) time range · (6) leak? · (7) cache/polling · (8) performance · (9) tests · (10) verdict.

### 1.1 Physio → Analytics page (`/physio-dashboard/analysis`)

Page shell: `app/Filament/Physio/Pages/Analysis.php:26-411` and view `resources/views/filament/physio/pages/analysis.blade.php`.

- Therapist ID is `auth()->id()` (`Analysis.php:366-369`).
- Gate: `authorize('viewAny', Patient::class)` (`Analysis.php:182,231`) plus `RequiresActiveTherapistSubscription` (`Analysis.php:28`).
- Per-metric plan gates come from `FeatureAccessService::hasAnalyticsMetric` (`Analysis.php:308-328`, `app/Domains/Subscriptions/Services/FeatureAccessService.php:46-49`).
- Period windows: `weekly` is Mon–Sun, `monthly` is the calendar month, `yearly` is the calendar year. A custom range runs from `startOfDay` to `endOfDay` (`Analysis.php:339-364`). All windows use the app time zone (Asia/Beirut). Future days inside the window are included.
- First paint loads stat cards, completion, inactive list and insight synchronously (`Analysis.php:180-224`). Charts load deferred via `$wire.loadChartSeries()` (`Analysis.php:222,229-298`). Tests load synchronously (`Analysis.php:300-303`).
- No `wire:poll` exists anywhere in the view. Every recompute is triggered by a period or filter change.
- Caching: `rememberForPeriod` uses a 120 s TTL (`AnalyticsRepository.php:20,115-127`), keyed by `analytics:{therapist}:v{version}:{metric}:{from}:{to}` (`AnalyticsRepository.php:90-93`). The version is bumped by observers (§1.1.x cache notes).

**P1 Sessions completed**
1. `AnalyticsRepository.php:140-144`; card markup `analysis.blade.php:131-141`.
2. Physio › Analytics, stat card 1.
3. `COUNT(*) FROM appointment_schedules WHERE therapist_id=? AND status='completed' AND date BETWEEN from AND to`.
4. appointment_schedules. The table has no soft deletes, and rows are hard-deleted (`AppointmentRepository.php:244-249`). There is no join to `patients`, so appointments of soft-deleted or unlinked patients still count (see §F-8).
5. Calendar window on the `date` column (wall-clock date). No `whereDate`.
6. Scoped correctly.
7. 120 s. Status changes do **not** bust the cache (see §F-4).
8. Uses index `idx_appt_therapist_status` or `idx_appt_therapist_date` (`2026_04_29_000033_create_appointment_schedules_table.php:32-39`). Low risk.
9. `tests/Unit/Domains/Analytics/Physio/Repositories/AnalyticsRepositoryTest.php:69`.
10. **Suspect.** "Completed" is auto-assigned at end time (`CloseAppointmentAtEndTimeAction.php:32-43`), and past-dated creates or edits resolve to completed (`AppointmentScheduleStatusResolver.php:19-30`, `AppointmentService.php:89-97,228-236`). The card therefore counts "not marked cancelled or missed", not "attended".

**P2 Active patients**
1. `PatientCaseMetricsRepository.php:201-224`, called from `AnalyticsRepository.php:152-156`.
2. Stat card 2.
3. `COUNT patients WHERE therapist_id=? AND EXISTS injury (scoped by user_id+therapist_id) WHERE injury_date<=to AND (end_date IS NULL OR end_date>=from)`.
4. patients (Eloquent, so soft-deleted rows are excluded) and injuries. The `whereHas('injuries')` path correlates `injuries.therapist_id` via `PatientInjuriesRelation::getRelationExistenceQuery` (`app/Domains/Patients/Relations/PatientInjuriesRelation.php:62-72`).
5. Overlap window. `whereDate` is applied to the `injury_date` and `end_date` columns, which are already date-typed. The cast prevents index use on those columns, but the therapist filter bounds the scan.
6. Correct. Injuries with a NULL `injury_date` are silently excluded, because NULL is not ≤ `to`.
7. 120 s.
8. Low.
9. `tests/Unit/Domains/Analytics/Physio/Services/AnalyticsStatCardsTest.php:49,119`.
10. **Correct.** The label "Active patients" means "had an open case at any point in the window", which includes cases closed during the window.

**P3 New patients**
1. `AnalyticsRepository.php:146-149`.
2. Stat card 3.
3. `COUNT patients WHERE therapist_id=? AND created_at BETWEEN from 00:00 AND to 23:59:59`.
4. patients (Eloquent, so soft deletes are excluded).
5. Timestamp window in the app time zone.
6. Correct.
7. 120 s. Busted on patient create, delete and restore (`PatientAnalyticsObserver.php:21-44`).
8. Low.
9. Only indirectly, via the stat-card cache test (`AnalyticsRepositoryTest.php:283`). The value itself is not asserted: **untested value**.
10. **Correct**, with one semantic caveat. This counts *links to this therapist*. An existing patient user newly linked to this therapist also counts as "new", and a patient unlinked later disappears from history (the row is soft-deleted).

**P4 Sessions this week/month/year**
1. `AppointmentRepository.php:256-266` via `AnalyticsRepository.php:159-163`. The label switch is at `analysis.blade.php:171-178`.
2. Stat card 4.
3. `COUNT appts WHERE therapist_id=? AND date BETWEEN ? AND status NOT IN ('cancelled','missed')`.
4. appointment_schedules.
5. Calendar window, which includes future scheduled appointments.
6. Correct.
7. 120 s.
8. Low.
9. `AnalyticsStatCardsTest.php:170,235`.
10. **Suspect.** It mixes past attended appointments with future bookings, so the number moves within the period without anything happening. The name `countForWeek` is misleading because it is used for any range.

**P5 Stat-card trend deltas**
1. `AnalyticsService.php:27-38,536-543,677-686`.
2. Stat cards, sub-line.
3. Current minus previous, where the previous window is the equal-length window of days immediately before `from`.
4. As P1–P4.
5. For `monthly` in March (31 days), the previous window is 29 Jan–28 Feb. The case-completion label says "last month" (`AnalyticsService.php:548-558`). For `yearly` the comparison is the full year before, even though the current year is partial.
6. Correct.
7. 120 s, cached separately per window.
8. This doubles the stat-card query cost, because two windows are computed.
9. `AnalyticsStatCardsTest.php:119,235`.
10. **Suspect.** The previous window is not aligned to calendar months, and a partial current period is compared against a full previous period. A delta of 0 is shown as positive (`'positive' => $delta >= 0`, `AnalyticsService.php:684`). Deltas are raw integers, never percentages.

**P6 Key insight**
1. `AnalyticsService.php:485-531`, rendered at `analysis.blade.php:193-200`.
2. Analytics banner. The daily briefing reuses it (P33).
3. Three sentences: (a) the unique peak day of the week from P14, (b) the completed-sessions delta from P1 and P5, (c) the count from P15.
4. As P1, P14 and P15.
5. P14 and P1 use the selected window. P15 is **always a rolling 30 days from today**, regardless of the selected window.
6. Correct.
7. Mixed: 120 s and 300 s.
8. It re-runs `getStatCards` for both windows and `getInactivePatients`. That work is duplicated with P1–P5 and hidden by the cache.
9. `tests/Unit/Domains/Therapists/GetDailyBriefingActionTest.php:10` (zero state only). Sentence content is **untested**.
10. **Suspect.** Mixing time bases inside one sentence is misleading. On the Analytics page it is shown only when both `session_busiest_days` and `inactive_patients_list` are allowed (`Analysis.php:209-212`), but the daily briefing shows it with **no plan gate** (§F-5).

**P7 Appointments booked vs completed** (always visible, no plan gate: `Analysis.php:252-253`)
1. `AnalyticsRepository.php:259-306`, service `AnalyticsService.php:126-148`, view `analysis.blade.php:220-236`.
2. Chart 1.
3. Per day (range ≤ 31 days) or per month: `SUM(status != 'cancelled')` as *booked* and `SUM(status = 'completed')` as *completed*.
4. appointment_schedules.
5. Buckets on `date`. The trailing zero buckets are trimmed (`AnalyticsService.php:569-603`).
6. Correct.
7. 120 s.
8. Low.
9. `AnalyticsRepositoryTest.php:191,221,251`, `tests/Unit/Domains/Analytics/Physio/AnalyticsPeriodTrimTest.php`.
10. **Suspect.** "Booked" includes `missed` and future `scheduled`, so the booked-vs-completed gap blends no-shows with the future. Trimming at the last non-zero bucket hides future booked days only if they are empty.

**P8 Appointment status donut** (gate `session_status_breakdown`)
1. `AnalyticsRepository.php:308-348`, `AnalyticsService.php:150-184`, view `analysis.blade.php:244-269`.
2. Chart 2.
3. `COUNT(*) GROUP BY status` in range, mapped to completed, noshow (missed), cancelled and scheduled.
4. appointment_schedules.
5. Calendar window on `date`. This includes future `scheduled` rows, and past `scheduled` rows whose auto-close job has not run.
6. Correct.
7. 120 s.
8. Low.
9. Gating only (`tests/Feature/Filament/Physio/AnalysisFeatureGatingTest.php:50,105`). Values are **untested**.
10. **Suspect.** Each percentage is rounded independently (`AnalyticsService.php:160-165`), so the legend can sum to 99 or 101. The "No-show" share is understated by the auto-complete behaviour (P1).

**P9 Cases opened vs closed** (gate `case_opened_closed`)
1. `AnalyticsRepository.php:350-404`, with the join helper at `AnalyticsRepository.php:749-754`.
2. Chart 3.
3. Opened: `COUNT injuries WHERE injury_date BETWEEN` per bucket. Closed: `COUNT injuries WHERE end_date BETWEEN` per bucket. The base is `injuries JOIN patients ON injuries.user_id = patients.user_id WHERE patients.therapist_id = ?`.
4. injuries and patients. The **raw join adds no `patients.deleted_at IS NULL`** (Eloquent does not apply the Patient soft-delete scope to a joined table), so injuries of soft-deleted patient rows still count. **`injuries.therapist_id` is never filtered.**
5. Calendar buckets on date columns.
6. **Leaks.** `patients` is unique on `(user_id, therapist_id)` (`2026_04_29_000002_create_patients_table.php:51`), and a patient user can be linked to several therapists: the "care team" event is at `app/Domains/Patients/Services/PatientService.php:251-255`. If a user is a patient of therapists A and B, **A's chart counts B's cases**. The model relation deliberately prevents this (`app/Domains/Patients/Models/Patient.php:164-180`), and the analytics join bypasses it.
7. 120 s. `InjuryAnalyticsObserver` busts only `injuries.therapist_id`'s cache (`InjuryAnalyticsObserver.php:31-52`), so A's cache holding B's cases is not busted when B edits. The staleness is bounded by the TTL.
8. The filter is on `patients.therapist_id`, so the indexes `injuries_therapist_id_status_index` and `injuries_therapist_id_injury_date_end_date_index` (`2026_09_19_000002…:15-17`, `2026_09_19_000004…:15-17`) go unused. Row growth is linear in the patients' total injuries across all therapists.
9. **Untested** (values and scoping).
10. **Wrong.**

**P10 Peak appointment hours** (gate `session_peak_hours`)
1. `AnalyticsRepository.php:406-432`, `AnalyticsService.php:210-234`.
2. Chart 4.
3. `EXTRACT(HOUR FROM time)` count for non-cancelled appointments. The service keeps **only hours 8–17** (`AnalyticsService.php:221-224`).
4. appointment_schedules.
5. Calendar window. `time` is the wall clock in the practice zone. The `timezone` snapshot column is display-only (`AppointmentClock.php:45-60`), so no conversion is needed.
6. Correct.
7. 120 s.
8. Low.
9. Markup only (`tests/Feature/Filament/Physio/AnalysisCaseCompletionCardTest.php:42`).
10. **Suspect.** Appointments before 08:00 or from 18:00 are silently dropped. It counts `missed` appointments as demand, which may be intended.

**P11 Body areas treated** (gate `case_body_areas`)
1. `AnalyticsRepository.php:434-459`.
2. Chart 5.
3. Top 7 `injuries.body_area` for injuries with `injury_date` in range.
4. Same leaky join as P9.
5. Calendar window.
6. **Leaks** (as P9).
7. 120 s.
8. As P9.
9. **Untested.**
10. **Wrong.** Also, `body_area` is a free string (`2026_04_29_000013_create_injuries_table.php:21`); whether it is normalised on input is **unverified**.

**P12 Case severity** (gate `case_severity`)
1. `AnalyticsRepository.php:461-484`, `AnalyticsService.php:259-326`.
2. Chart 6.
3. Severity counts for injuries opened in range. Values are normalised to mild, moderate and severe; others are dropped.
4. Same leaky join.
5. Calendar window.
6. **Leaks.**
7. 120 s.
8. As P9.
9. **Untested.**
10. **Wrong** (scoping). Severity is validated to mild, moderate or severe on write (`InjuryService.php:300-312`).

**P13 Case completion rate** (gate `case_completion_rate`)
1. `AnalyticsRepository.php:542-587`, `AnalyticsService.php:361-406`, view `analysis.blade.php:387-411`.
2. Card: "X% · N of M cases closed · K currently active · trend chip".
3. closed = injuries with `end_date` in range. caseload = injuries overlapping the range. total_active = injuries with `status='active'` (on_hold is excluded). previous_closed covers the equal-length previous window. rate = closed ÷ caseload.
4. Leaky join, as P9.
5. Overlap window plus the equal-length previous window. `total_active` is **all-time current**, not period-bound.
6. **Leaks.**
7. 120 s.
8. Four queries, as P9.
9. `tests/Unit/Domains/Analytics/Physio/CaseCompletionRatePresentationTest.php:10,42`, `AnalysisCaseCompletionCardTest.php:13`. Presentation only; scoping is untested.
10. **Wrong** (scoping). Its "currently active" also disagrees with the Dashboard "Open cases" (P23), which counts patients with active **or on_hold** cases (§D-3).

**P14 Busiest days of the week** (gate `session_busiest_days`)
1. `AnalyticsRepository.php:589-614`, `AnalyticsService.php:408-442`.
2. Chart 8.
3. `EXTRACT(DOW FROM date)` count for non-cancelled appointments. The peak is shown only if it is unique (`AnalyticsService.php:641-658`).
4. appointment_schedules.
5. Calendar window.
6. Correct.
7. 120 s.
8. Low.
9. **Untested** values.
10. **Suspect.** It is a raw count, not normalised by the number of each weekday in the window, so a month with five Mondays biases toward Monday. It also includes future scheduled appointments and missed ones.

**P15 Inactive patients** (gate `inactive_patients_list`)
1. `AnalyticsRepository.php:621-747`, `AnalyticsService.php:444-462`, view `analysis.blade.php:440-528`.
2. Table capped at 25 rows (`AnalyticsRepository.php:28`), plus "Export".
3. Patients of this therapist with ≥1 injury `status='active'` (on_hold excluded) and `COALESCE(MAX(completed appt date), patients.created_at::date) < today−30`. Ordered oldest first. Row fields: name, phone, last session, days inactive, open-case count.
4. patients (Eloquent, soft deletes excluded), injuries via the relation (correctly scoped), appointment_schedules via a correlated subquery. The subquery has no therapist filter, but it is keyed on `patient_id`, which is therapist-specific, so it is safe.
5. **Rolling 30 days from `Carbon::today()`, ignoring the page period.** App time zone.
6. Correct.
7. 300 s under a non-versioned key (`AnalyticsRepository.php:22,39-42`). It is forgotten on appointment Eloquent events and workout-session events (`AppointmentScheduleAnalyticsObserver.php:36-40`, `WorkoutSessionAnalyticsObserver.php`). It is **not** forgotten on injury status change or on builder-level status updates.
8. The correlated subquery runs per patient row, and `whereRaw(COALESCE(...)) < ?` is not sargable. Cost scales with the therapist's patient count. The subquery uses `idx_appt_patient_id`. Medium at around 1k+ patients.
9. `AnalyticsRepositoryTest.php:98-169`, `tests/Feature/Filament/Physio/AnalysisInactivePatientsTest.php:90,113,142`.
10. **Suspect.** Workout sessions do not count as activity, even though the cache is busted on session writes, while the Dashboard's follow-up list (P24) uses *only* workout sessions (§D-2). Rows have no link or action to the patient (`analysis.blade.php:480-500`: plain `<tr>`, no href).

**P16 / P17 Analytics PDF / Excel export**
1. Data is built in `ExportPhysioAnalyticsPdfAction.php:23-39`. The PDF view is `resources/views/exports/analytics-report.blade.php`. The Excel workbook is `AnalyticsExport.php:47-57` with 8 sheets under `app/Domains/Analytics/Physio/Exports/Sheets/`.
2. Header buttons (`analysis.blade.php:33-68`) post to `PhysioExportController::analyticsPdf/analyticsXlsx` (`app/Http/Controllers/Exports/PhysioExportController.php:30-48`). The export is queued, then built by `GeneratePhysioExportAction.php:65-104`.
3. All of P1–P15. The inactive list is unbounded (P18 logic).
4. Inherits the P9–P13 **leak**.
5. `ResolvesPeriodDateRange::resolve` (`app/Core/Export/ResolvesPeriodDateRange.php`) is the same Mon–Sun and calendar logic as the page.
6. Leaks (P9–P13).
7. It reuses the metric cache. A long-lived queue worker also memoises the version integer in a static (`AnalyticsRepository.php:37,100-107`), so it can read an old version key. The staleness is bounded by the 120 s TTL.
8. DomPDF renders synchronously in the job. The row count is bounded, except for the inactive list.
9. Route gating: `AnalysisFeatureGatingTest.php:189,201,217`. Content is **untested**.
10. **Wrong** (inherits the leak). **Plan-gate gap:** the controller checks only `analytics_exports_enabled` (`PhysioExportController.php:205-216`), and `buildExportData` computes *every* metric regardless of `hasAnalyticsMetric`. The seeded plans pair exports with all nine metrics (`SubscriptionPlanFeatureCatalog.php:46-56`), but plan features are admin-editable JSON (`SubscriptionPlanFeatureCatalog.php:122-138`), so a custom plan with exports and a metric subset would export locked metrics.

**P18 Inactive patients Excel export**
1. `AnalyticsRepository.php:646-653`, `ExportPhysioInactivePatientsExcelAction.php`, `InactivePatientsExport.php`.
2. Button at `analysis.blade.php:444-457`, route `PhysioExportController.php:50`.
3. P15 without the cap.
4. As P15.
5. As P15.
6. Correct.
7. Not cached; live data (`AnalysisInactivePatientsTest.php:142`).
8. Unbounded: it hydrates every inactive patient plus `user`. OK in a queued job.
9. `AnalysisInactivePatientsTest.php:113,142`.
10. **Suspect**, for the same definition issue as P15.

**P19 `getSessionsOverTime` / P20 `getAvgSessionsPerCase`: dead code**
There are no callers outside their own definitions (grep over `app/`, `resources/` and `tests/`). P20 also uses the leaky join (`AnalyticsRepository.php:494-498,513-516`) and ignores `workout_sessions.therapist_id`. **Dead.**

**Cache invalidation (applies to P1–P15)**
- The observers are registered in `app/Providers/AnalyticsServiceProvider.php:21-24`.
- `AppointmentScheduleAnalyticsObserver` fires only on Eloquent `created`, `updated` and `deleted` (`AppointmentScheduleAnalyticsObserver.php:17-30`).
- Every status transition goes through `AppointmentRepository::updateStatus`, a query-builder `update` (`AppointmentRepository.php:230-235`). Delete is a builder `delete` (`AppointmentRepository.php:247-249`). **Neither fires model events**, so complete, cancel, missed, revert and delete leave the analytics cache stale for up to 120 s, and the inactive list for up to 300 s.
- `CloseAppointmentAtEndTimeAction` uses `forceFill()->save()` (`CloseAppointmentAtEndTimeAction.php:40-43`), so it does bust.
- Existing tests cover only Eloquent paths (`tests/Unit/Domains/Analytics/Physio/Observers/AnalyticsCacheBustDisciplineTest.php:21-80`).

### 1.2 Physio → Dashboard (`/physio-dashboard/`)

Page: `app/Filament/Physio/Pages/Dashboard.php`. View: `resources/views/filament/physio/pages/dashboard.blade.php`. Access: `isPhysioTherapist()` plus `viewAny Patient` (`Dashboard.php:37-42`). All windows use `Carbon::now()` in the app time zone; `AppointmentClock::todayFor()` (`AppointmentClock.php:141-149`) exists but is not used. The page calls repositories directly rather than a service or action.

**P21 Today's appointments.** `Dashboard.php:102-117` calls `AppointmentRepository::countForDate` (`AppointmentRepository.php:311-317`), which counts all statuses on today with `whereDate('date', ?)`. `whereDate` casts a column that is already a date, which can defeat `idx_appt_therapist_date` (low impact). Cached 30 s under the key shared with P35. Rendered at `dashboard.blade.php:132-141` with the meta line "All statuses". Tested via `tests/Unit/Domains/Appointments/Actions/GetTherapistAppointmentStatsActionTest.php:23` (same repository call). **Suspect:** cancelled appointments count toward "today's appointments", and "today" is Beirut's date, not the practice zone's.

**P22 Upcoming sessions, "This week".** `Dashboard.php:122-143` calls `countForRange(today → Saturday, status=scheduled)` (`AppointmentRepository.php:325-336`). The week is **Sun–Sat**. Cached 30 s. It includes earlier-today appointments that are past but not yet auto-closed. **Suspect**, because of the week-boundary mismatch with the Analytics page (§D-1).

**P23 Open cases, "Under your care".** `Dashboard.php:87-96` calls `PatientCaseMetricsRepository::countOpenCasesForTherapist` (`PatientCaseMetricsRepository.php:179-188`), which counts **patients** having any `active` or `on_hold` case (`app/Domains/Patients/Repositories/Concerns/ConstrainsPatientOpenCases.php:12,22-28`). Correctly scoped via the relation. Cached 60 s. Tested at `tests/Unit/Domains/Patients/PatientInjuriesTherapistScopingTest.php:80`. **Suspect (label):** it counts patients, not cases.

**P24 Pending follow-ups.** `PatientCaseMetricsRepository.php:87-150` returns open (active or on_hold) cases with no *workout session by this therapist* on or after today−30. Cases with no session at all are included. Ordered by the last session, nulls first. The join correctly matches on `user_id` **and** `therapist_id` (`PatientCaseMetricsRepository.php:134-137`). The dashboard fetches 6 and shows 5 (`Dashboard.php:67-82`), and each row links to the case (`dashboard.blade.php:108`). Not cached. Tested in `tests/Unit/Domains/Patients/Repositories/PendingFollowUpTest.php:18-93`. **Correct.**

**P25 Missed this week.** `Dashboard.php:148-169` is computed but **never rendered**; grep finds `missedWeekCount` only in the briefing view. **Dead.**

**P26 Today's schedule, next appointment, has-more.** `Dashboard.php:177-214`, with `getForDate` at `AppointmentRepository.php:101-124` eager-loading `patient.user`, `injury` and `therapistLocation` (no N+1). "Next" is the first scheduled appointment with `time >= now` on the Beirut clock. Tested in `tests/Unit/Filament/Physio/DashboardNextAppointmentTest.php`. **Correct** for Beirut practices.

### 1.3 Physio → Daily briefing modal (Livewire `PhysioDailyBriefing`)

Component: `app/Livewire/PhysioDailyBriefing.php:22-255`. Data: `app/Domains/Therapists/Actions/GetDailyBriefingAction.php:42-136`. It auto-opens once per day (`PhysioDailyBriefing.php:89-101`) after higher-priority popups (`PhysioDailyBriefing.php:201-210`). Weeks run **Sun–Sat** (`GetDailyBriefingAction.php:51-52`).

- **P27** Today count and three preview rows: `GetDailyBriefingAction.php:56-61,108`. Correct.
- **P28** Follow-ups: `GetDailyBriefingAction.php:64-74`. `followUpTotal` is `count()` of a fetch **limited to 6**, so the total is capped at 6. **Suspect:** the label can understate.
- **P29** Open cases: `GetDailyBriefingAction.php:112`, same as P23.
- **P30** Unread notifications: `GetDailyBriefingAction.php:113`. Internals **unverified**.
- **P31** Upcoming week: `GetDailyBriefingAction.php:76-81`. An uncached copy of P22.
- **P32** Missed this week: `GetDailyBriefingAction.php:83-88`. An uncached copy of P35's missed count. The chip is at `resources/views/livewire/physio-daily-briefing.blade.php:191`.
- **P33** Weekly insight: `GetDailyBriefingAction.php:90-98`. This is P6 over Sun–Sat. **No plan gating**: it reveals "busiest day" and the inactive-patients count to plans lacking `session_busiest_days` and `inactive_patients_list` (the starter plan list is at `SubscriptionPlanFeatureCatalog.php:24-31`). **Suspect / gating breach.**
- **P34** Month revenue, expenses and net: `GetDailyBriefingAction.php:100-134` via `TransactionRepository::cachedStatCardTotals` (60 s). Correct.
- Tests: `GetDailyBriefingActionTest.php:10,50` cover only the zero state and role rejection.

### 1.4 Physio → Appointments page and Patients list

- **P35** `GetTherapistAppointmentStatsAction.php:26-78` computes today, remaining week and missed week on a Sun–Sat week, cached 30 s. `forgetCache` is called on page writes (`app/Filament/Physio/Pages/Appointments.php:537-544`, `ManagesAppointmentBooking.php:699`). The Dashboard duplicates this logic with the same cache keys instead of calling the action (`Dashboard.php:102-169`). Tested at `GetTherapistAppointmentStatsActionTest.php:23`.
- **P36–P38** `PatientsList.php:291-328`. P37 and P38 count **patients** with and without open cases. The labels say "Open cases" and "Closed cases". **Suspect labels.**

### 1.5 Physio → Income statement (`Finance/IncomeStatement`)

- Period resolver: `app/Domains/Finance/Support/IncomeStatementPeriodResolver.php:16-85`. Weekly is **Mon–Sun** (`:77-85`). Monthly buckets by week (`:59-72`).
- **P40** `TransactionRepository.php:77-112` sums `amount` by type over `transaction_date`, cached 60 s via a version key (`TransactionRepository.php:18-39,97-104`). **P41** series at `:137-151,234-247`. **P42** category breakdown at `:117-135`.
- All are scoped by `transactions.therapist_id`. Tests: `tests/Unit/Domains/Finance/Repositories/TransactionRepositoryTest.php`, `tests/Feature/Filament/Physio/IncomeStatementPageTest.php`, `tests/Unit/Finance/IncomeStatementPeriodResolverTest.php`. **Correct.**
- **P44** Session payment flags and sum (`TransactionRepository.php:156-210`) match on `(therapist_id, category=Session Fees, patient_id, session_date)`. Index: `transactions_therapist_patient_session_date_index` (`2026_09_19_000007_add_patient_session_date_to_transactions_table.php:26`).

### 1.6 Physio → Subscription page and exercise usage

- **P45** `Subscription.php:165-195`, `TherapistUsageService.php`. The patient trend counts **withTrashed** creations (`PatientCaseMetricsRepository.php:58-76`), which is intentional for quota history. `whereBetween(DB::raw('DATE(created_at)'))` is not sargable but is bounded by `therapist_id`. Tested: `tests/Unit/Domains/Therapists/Services/TherapistUsageServiceTest.php`.
- **P46** `SessionExerciseRepository.php:97-124`. Physio scoping is `injuries.therapist_id = auth id` (`BuildsExerciseSessionUsageQuery.php:31-35`), and it is enforced as mandatory (`ListExerciseSessionUsageAction.php:36-37`). Throttled at 60/min (`routes/web.php:110-113`). **Correct.**

### 1.7 Admin → Dashboard (`/admin-dashboard/`)

Page: `app/Filament/Admin/Pages/Dashboard.php:97-122`. Every stat is recomputed on page load, subject to the caches noted below. There is no polling.

- **A1** `TherapistRepository.php:202-226` (60 s, `TherapistService.php:280-285`). Uses `withLinkedUser` = `whereHas('user')`, which excludes soft-deleted users (`TherapistProfile.php:94-97`). Only `total` is rendered (`dashboard.blade.php:34`). The `expiring_soon` (30-day) value is computed but unused on this page.
- **A2** `AdminPatientRepository.php:52-70`. Counts **distinct users** that have any patient row, *including trashed rows* (`withoutGlobalScopes`). Rendered at `dashboard.blade.php:53-54`.
- **A3** `TherapistRepository.php:228-235`. Based on `subscription_ends_at` on the profile, not `subscriptions.status`.
- **A4** `AdminBillingService.php:44-86` and `PaymentRepository.php:74-84`. `SUM(amount)` of paid payments in the calendar month, **across currencies** (`payments.currency`: `2026_04_29_000030_create_payments_table.php:18`), and **excluding `addon_payments`** (`2026_07_23_120004_create_addon_payments_table.php`). The month-over-month change is a percentage. **Wrong** whenever more than one currency exists; whether that happens in production is **unverified**.
- **A5** `TherapistRepository.php:237-246`: a 7-day window, excluding blocked users.
- **A6** `AuditLogRepository.php:195-218`: counts `reminder.sent` audit rows. Those mean "handed to provider", not delivered (§B-6).
- **A7** `AdminDashboardService.php:35-52`, with:
  - expired: `TherapistRepository.php:248-255`
  - payment alerts: failed or overdue payments *touched* in 48 h (`PaymentRepository.php:86-99`). Any `updated_at` bump re-surfaces old failures.
  - high storage: `StorageRepository.php:101-121`
  - pending activation: `TherapistRepository.php:257-263`
- **A8–A10**: `AdminDashboardService.php:57-89`, `StorageRepository.php:101-121`. The storage query is a single SQL aggregate (`tests/Feature/Filament/Admin/AdminDashboardTest.php:209`).
- Tests: `AdminDashboardTest.php:25-229`, `tests/Unit/Domains/Therapists/Repositories/TherapistStatCardsTest.php`, `tests/Unit/Core/Audit/AuditLogRepositoryAutomatedWhatsAppTest.php`, `tests/Unit/Domains/Users/UserPresenceRepositoryTest.php`.

### 1.8 Admin → Analytics (`/admin-dashboard/analytics`)

Page: `app/Filament/Admin/Pages/Analytics.php:132-179`. Service: `app/Domains/Analytics/Admin/Services/AdminAnalyticsService.php`. Cache: 120 s keyed by date range (`:23-25,265-274`), with no version busting. The resolver is Mon–Sun and calendar-based, plus a `daily` period (`AdminAnalyticsDateRangeResolver.php:14-43`).

- The previous window is equal-length (`AdminAnalyticsService.php:236-244`), with the label "vs prior period". A delta of 0 is labelled "not positive" (`:253-255`), the opposite of Physio P5.
- **A11 / A16** `TherapistGrowthRepository.php:13-19,49-84` uses `DB::table` joined to users with **no `users.deleted_at` filter**. So its totals (`:21-34`) differ from A1, which excludes soft-deleted users. Test: `tests/Unit/Domains/Analytics/Admin/TherapistGrowthRepositoryTest.php`.
- **A12 / A17** `PatientGrowthRepository.php:13-59` uses `DB::table('patients')` with **no `deleted_at` filter**. It counts patient-therapist links, not patient accounts, yet the view labels them "New patient accounts" (`resources/views/filament/admin/pages/analytics.blade.php:128`). `TO_CHAR(created_at)` bucketing relies on the DB session time zone, which is **unverified**. **Untested. Wrong.**
- **A13** `TherapistGrowthRepository.php:36-47`: 30 days, `users.is_active`. A different definition from A5 (§D-5).
- **A15** total and active therapists and total patients are computed (`AdminAnalyticsService.php:124-129`) but not rendered. They are consumed by the CSV export (`ExportAdminAnalyticsAction.php:65`).
- **A18** `SubscriptionOverviewRepository.php:12-41` groups by `subscriptions.status`. That status is backfilled by migration (`2026_07_04_000001_add_status_to_subscriptions_table.php`) and updated by the expiry service (`SubscriptionExpiryService.php:404`). Whether it stays in sync with `therapist_profiles.subscription_ends_at` is **unverified**, so A3 and the "active" slice can disagree. It is all-time and ignores the period (`tests/Feature/Filament/Admin/AnalyticsPageTest.php:99`).
- **A20** `TherapistLimitsRepository.php:14-102`. **Bug at `:71-76`:** `now()->between(now()->startOfDay(), now()->addDays(30)->endOfDay())` is always true, so `subscriptionSoon` reduces to `ends_at >= now`. A therapist in the table for storage whose subscription ends in 11 months is labelled "Storage and subscription". **Untested. Wrong.**
- **A21** CSV: `ExportAdminAnalyticsAction.php:21-73` is audited, and tested in `tests/Unit/Domains/Analytics/Admin/ExportAdminAnalyticsActionTest.php:13`.
- **A22** `TherapistWhatsAppUsageService.php:23-43` and `AuditLogRepository.php:169-193`. It joins on `audit_logs.entity_id` for `entity_type = Patient` or `AppointmentSchedule`. Hard-deleted appointments drop out of the count because the join target is gone, so historical usage shrinks over time. **Correct otherwise.** Tests: `TherapistWhatsAppUsageServiceTest.php`, `AuditLogRepositoryWhatsAppUsageTest.php`.
- **A23** `PaymentRepository.php:46-72`: all-time paid sum across currencies.

### 1.9 Other surfaces checked (no analytics found)

- **Patient panel.** `app/Filament/Patient/Pages/Reports.php:77,95` count visible patient relationships for UI only. There are no metrics.
- **Public site.** `resources/views/welcome.blade.php` and `resources/views/public/**` contain no live or hard-coded platform statistics (grep for count or number patterns found none).
- **API.** The only aggregate JSON endpoint is P46 (`routes/web.php:110-126`). There is no `routes/api.php`.
- **Scheduled jobs** (`routes/console.php:12-113`). No job precomputes or snapshots metrics. R1 (monthly neglected-cases email) is the only report. Storage reconciliation maintains the denormalised `therapist_profiles.storage_used_bytes` (`app/Domains/Storage/Actions/ReconcileTherapistStorageUsageAction.php:42`), which is used for quota, not analytics.
- **Notification badges** (`app/Livewire/NotificationBadge.php`, `ContactSubmissionBadge.php`) are operational counters and out of scope.
- **Denormalised counters.** `patient_therapist_visits.visits_count` / `last_visited_at` (`2026_04_29_000003_create_patient_therapist_visits_table.php:17-19`) are **no longer written for new patients** (`PatientService.php:70-72`), yet `AdminCreatePatientAction.php:206-211` still inserts them. They are unusable for reporting.

---

## B. Data model capability map

### B.1 Column inventory (metric-relevant columns only)

| Table | Column | Populated? | Notes |
|---|---|---|---|
| appointment_schedules | `therapist_id` | always | FK users (`…000033…:16`) |
| | `patient_id` | nullable | Null for guest appointments (`guest_patient_name`, `:17-18`). `nullOnDelete`, but patients are soft-deleted, so the FK normally survives |
| | `injury_id` | nullable | Optional link to a case (`:19`). Coverage **unverified**. Metrics per case via appointments are therefore unreliable |
| | `date`, `time` | always | Wall-clock in the practice zone (`:20-21`) |
| | `duration` | always, default 45 | `:22` |
| | `type`, `location_type`, `therapist_location_id` | always / nullable | `:23`, `2026_07_27_000003…`, `2026_08_30_000004…` |
| | `status` | always | scheduled / completed / cancelled / missed (`AppointmentStatus.php:11-18`). Semantics are weak (B.2 Q2) |
| | `timezone` | always (backfilled Asia/Beirut) | Display snapshot only (`AppointmentClock.php:45-60`) |
| | `reminder_sent_at` | nullable | Set on send (`AppointmentReminderService.php:507`, `AppointmentReminderRepository.php:163`). **Reset to null on reschedule** (`AppointmentReminderRepository.php:57`) |
| | `workout_session_id` | nullable | Set only by an explicit link (`AppointmentService.php:425-458`). Sparse |
| | `created_at`, `updated_at` | always | `updated_at` also bumps on status changes (the Eloquent builder update touches timestamps), so it cannot identify *which* change happened |
| | `deleted_at` | **absent** | Hard delete |
| patients | `therapist_id`, `user_id` | always | Unique pair (`…000002…:51`). One row per therapist link |
| | `created_at` | always | Link creation time, not first visit |
| | `first_visit_date` | nullable, **nulled on create** (`PatientService.php:162`) | Only set via a profile edit. Effectively unusable |
| | `reffered_by` (sic), `referred_date` | nullable free text / date | Nulled on create (`PatientService.php:161`), editable later (`:295,302`) |
| | `is_active`, `deleted_at` | always / nullable | Soft deletes (`:44,48`) |
| injuries (cases) | `therapist_id`, `user_id` | always | `…000013…:15-16` |
| | `status` | nullable in schema, validated to active/on_hold/closed (`InjuryService.php:35,314-323`) | No history of on_hold periods |
| | `injury_date` | nullable | Case start. Nulls are excluded from every metric |
| | `end_date` | required iff closed (`InjuryService.php:325-334`, `UpdateCaseRules.php:22-29`) | Cleared on reopen (`ManagesPatientCaseFieldModals.php:463-470`), so reopen history is lost |
| | `body_area`, `injury_type`, `severity`, `diagnose` | nullable | severity is validated. The others are free text (normalisation **unverified**) |
| | `discharge_summary` | nullable text | `2026_08_01_000001…:14` |
| | `referred_by_dr`, `date_of_referral` | nullable | `2026_08_20_120000…:14-15` |
| workout_sessions | `therapist_id`, `injury_id`, `session_date` | always | Clinical session record (`…000016…:16-18`) |
| | `pain_level_before/after` | nullable, 0–10 (`SessionFieldGuard.php:18-20,77-88`) | Only outcome-like numeric |
| | `duration_minutes` | nullable | `:22` |
| injury_psychological | `stress_level`, `motivation_level` | nullable tinyint | Scale **unverified** (`…000021…:16-17`) |
| injury_pain_points | `severity` | mild/moderate/severe per body-map point | `2026_07_31_000001…` |
| transactions | `amount`, `type`, `transaction_date`, `patient_id`, `session_date` | patient_id and session_date nullable | Session fees are recorded manually per payment (`RecordSessionPaymentAction.php:42-56`). **No `appointment_id`, no `injury_id`** |
| audit_logs | `action`, `entity_type`, `entity_id`, `old_values`, `new_values`, `created_at` | always | Index on `created_at` added (`2026_09_19_000003_add_created_at_index_to_audit_logs_table.php`) |
| therapist_profiles | `subscription_ends_at`, `max_patients`, `max_storage`, `currency`, `lbp_rate` | mixed | `…000001…:20-24` |
| therapist_locations | name, address, phone, coords, maps_url | — | **No hours or availability** |
| subscriptions / payments / addon_payments | status, amount, currency, paid_at | — | Currency per row |
| reminders | `remind_at`, `status` | — | Therapist personal reminders, not appointment reminders. Irrelevant |

### B.2 Explicit answers

1. **Can status history be reconstructed?** **No.** The audit trail covers only these appointment events: create (`appointment.location_type.set`, `AppointmentService.php:99-105`), datetime change (`:207-222`), patient change (`:190-206`) and location change (`:180-189`). Status transitions (`:323-380`), auto-close (`CloseAppointmentAtEndTimeAction.php:40-43`), status re-derivation after an edit (`AppointmentService.php:228-236`) and hard delete (`:413-419`) write **no audit row and no timestamp**. Reminder audit rows (`reminder.*`) give partial timing clues only. Date and time history **is** reconstructible from `appointment.datetime.changed` (contrary to the brief's premise), but only for edits made after that audit was introduced (introduction date **unverified**).
2. **Cancellation vs late cancellation vs no-show vs completed.** Only `cancelled`, `missed` and `completed` exist (`AppointmentStatus.php:11-18`). There is **no late-cancel concept**, no `cancelled_at` and no cancellation reason. Nothing is enforced: every status can transition to every other (`AppointmentStatus.php:52-80`). `completed` is assigned automatically at end time unless the therapist intervenes, so it means "not marked otherwise". A past appointment edited to a new past time is forced back to `completed` (`AppointmentScheduleStatusResolver.php:27-29`).
3. **Treatment plan, episode, session count, discharge.** The only episode-of-care proxy is the **case** (`injuries`): status active/on_hold/closed, `injury_date` → `end_date`, and an optional `discharge_summary`. There is **no treatment plan, no planned or authorised session count, no discharge type or reason**, and no distinction between discharged and dropped. Visits per case can be derived from `workout_sessions.injury_id` (required) or `appointment_schedules.injury_id` (optional).
4. **Price, fee, monetary value.** **Absent on appointments.** Money exists only as manually recorded `transactions` per `(patient_id, session_date)` in a "Session Fees" category (`RecordSessionPaymentAction.php:17,42-56`), plus a legacy description backfill (`2026_09_19_000007…:31-38`). This is per payment event, not per appointment or plan. Unpaid appointments have no value. No price list exists.
5. **Referral source.** Captured only as free text: `patients.reffered_by` / `referred_date` and `injuries.referred_by_dr` / `date_of_referral`. These hold a referring clinician, not an acquisition channel. They are nulled at patient creation and optional afterwards. Unusable for channel analytics without normalisation.
6. **Clinical outcome measures.** Only `workout_sessions.pain_level_before/after` (0–10 NPRS-like, nullable), psychological stress and motivation levels, and severity labels. There are **no validated PROMs** (ODI, NDI, PSFS, LEFS, etc.). Pain completeness is **unverified** (it needs a data query).
7. **Working hours, availability.** **Not modelled.** `therapist_locations` has no hours, and there is no availability, schedule template or closed-day table. The only reminder timing is on the profile (`2026_09_03_140000_add_reminder_timing_to_therapist_profiles_table.php`). Utilization has no denominator.
8. **Booking vs start timestamps.** Booking: `appointment_schedules.created_at` (app time zone). Start: `date` + `time` (wall clock, practice zone). Lead time is derivable, but a reschedule overwrites `date`/`time`. The original values survive only in `appointment.datetime.changed` audit rows. Backdated entries (created after the fact) produce negative lead times and would need filtering.

**Time-zone note (flag for review).** The brief states that the practice zone never governs appointment times. In code, the auto-close instant is computed in the **practice zone**: `endAt()` → `startAt()` → `zoneFor()` → `practiceZone()` (`AppointmentClock.php:36-43,97-116`, used by `AppointmentService.php:572-583`). The status of an appointment (hence "completed" metrics) therefore depends on the practice zone. Meanwhile, dashboards compute "today" in the app zone (`Asia/Beirut`), not the practice zone. This is recorded as observed behaviour, not a recommendation to change the rule.

---

## C. Gap analysis against target metrics

Categories: **T** = computable today (an existing query already yields it), **Q** = computable with a query change only, **N** = needs a new column or table, **X** = not feasible.

| # | Target metric | Verdict | Exact data / required additions |
|---|---|---|---|
| 1 | Revenue at risk (next 7 days), weighted by per-patient historical no-show rate | **N** (Q-proxy possible) | Future load: `appointment_schedules` where status=scheduled and date in [today, +7]. No-show rate: `missed ÷ (missed+completed)` per `patient_id`, which is understated by auto-complete. Value: no per-appointment price. A proxy is the patient's average `transactions.amount` for the Session Fees category. Proper version needs **`appointment_schedules.fee_amount` + `fee_currency`** (or a therapist price list keyed by `type`). |
| 2 | No-show and late-cancel rate by day of week, time of day, new vs returning | **Q** for no-show; **N** for late-cancel | DOW from `date`, hour from `time`, and new vs returning from the earliest appointment per `patient_id`. Late-cancel needs **`cancelled_at` timestamp** (or a status-event table) plus a threshold relative to `date`+`time`. |
| 3 | Patients mid-treatment with no future appointment, ranked by days since last visit | **Q** | Patients with an injury in (active, on_hold) scoped by `injuries.therapist_id`, and NOT EXISTS an appointment with status=scheduled AND date ≥ today. Last visit = MAX(completed `appointment_schedules.date`) or MAX(`workout_sessions.session_date`). This is close to P15/P24, which differ on the activity source (§D-2). |
| 4 | Discharge vs silent drop-off ratio | **Q** (heuristic) / **N** (reliable) | Discharge = cases `status=closed` with `end_date`. Drop-off = open case with no activity for more than N days (heuristic), or closed cases without a `discharge_summary`. Reliable version needs **`injuries.closure_reason`** (enum: discharged_goals_met, self_discharged, dropped_out, referred_on, …). |
| 5 | Schedule utilization plus unsellable gaps under 30 minutes | **N** | Gaps between consecutive booked appointments per day are computable (Q) from `date`, `time` and `duration`. Utilization needs an **availability table** (`therapist_availability`: therapist_id, location_id, weekday, start, end, effective range, plus exceptions). |
| 6 | Attendance with delivered reminder vs failed or unarmed | **Q** at "sent" level; **N** at "delivered" level | Sent: `appointment_schedules.reminder_sent_at` (reset on reschedule) or `audit_logs` `reminder.sent` / `reminder.failed_final` / `reminder.skipped_*` by `entity_id`. Delivered: no provider receipts exist. Needs a **delivery-status column or table fed by provider webhooks**. Attendance is weakened by auto-complete. |
| 7 | Average visits and revenue per episode of care | **Q** for visits; **N** for revenue | Visits: COUNT `workout_sessions` per `injury_id` (reliable), or appointments per `injury_id` (sparse). Revenue: `transactions` has no `injury_id` or `appointment_id`. Needs **`transactions.appointment_id`** (or `injury_id`); a fuzzy match on (patient_id, session_date) is only a proxy. |
| 8 | New vs returning patient mix over time | **Q** | First appointment (or first completed appointment) per `patient_id` per therapist, bucketed by month. |
| 9 | Rebooking rate at visit completion | **Q** (proxy) / **N** (exact) | Proxy: for each completed appointment, whether another appointment for the same patient has `created_at` on or before the end of that visit's day and `date` later. Exact needs **`completed_at`** / status events, because completion time is not stored and auto-close runs asynchronously. |
| 10 | Booking lead time distribution | **Q** | `(date + time) − created_at`. Handle time zones (created_at in the app zone, date/time in the practice zone), exclude backdated rows, and use `appointment.datetime.changed` for reschedules. |
| 11 | Capacity forecast for the next 4 weeks | **N** | Demand (scheduled appointments by week) is Q. Capacity needs the availability table from #5. |
| 12 | Outcome delta per condition, and sessions to meaningful improvement | **Q** (pain only, completeness unverified) / **N** (validated PROMs) | `workout_sessions.pain_level_before` at the first session vs the last session per `injury_id`, grouped by `injuries.body_area` or `injury_type`. "Meaningful" needs an agreed threshold (for example ≥ 2 points NPRS). Validated outcomes need a **`outcome_measures` table** (injury_id, instrument, score, measured_at). |

**Summary.** None of the 12 is **T**: no existing query produces any of them. Four are fully **Q**: #3, #8, #10 and no-show part of #2. Five are **Q** with a proxy or caveat: #4, #6 (sent), #7 (visits), #9, #12 (pain). Needing schema: #1 (fee), #2 late-cancel (`cancelled_at`), #5 and #11 (availability), #6 delivered (receipts), #7 revenue (`transactions.appointment_id`). None is strictly **X**, but #5 and #11 are not feasible without new tables.

---

## D. Duplication and inconsistency report

1. **Week boundary.**
   - Mon–Sun is used by the Analytics weekly period (`Analysis.php:351-354`), exports (`ResolvesPeriodDateRange.php`), the Income Statement (`IncomeStatementPeriodResolver.php:77-85`) and Admin Analytics (`AdminAnalyticsDateRangeResolver.php:30-33`).
   - **Sun–Sat** is used by the Dashboard (`Dashboard.php:131,156-157`), the Appointments stats (`GetTherapistAppointmentStatsAction.php:49,65-66`), the Daily briefing (`GetDailyBriefingAction.php:51-52,92-93`) and `countThisWeekCached` (`AppointmentRepository.php:351-361`).
   - Result: "this week" differs between the Dashboard and Analytics on Sundays.
2. **"Lapsed patient", three definitions.**
   - (a) Analytics inactive (P15): per patient, `active` cases only, last *completed appointment*, created_at fallback, 30 days.
   - (b) Dashboard and briefing follow-ups (P24): per *case*, `active`+`on_hold`, last *workout session*, 30 days.
   - (c) The key-insight sentence says "patients with open cases haven't visited in over 30 days" (`AnalyticsService.php:522-526`) but counts (a).
   - The same patient can be on one list and not the other.
3. **"Open / active cases", three definitions.**
   - Dashboard and Patients list "Open cases" = **patients** with active|on_hold (`PatientCaseMetricsRepository.php:179-188`).
   - Analytics "currently active" = **injuries** with status=active only, and cross-therapist leaky (`AnalyticsRepository.php:558-560`).
   - Analytics "Active patients" = patients with a case overlapping the period (P2).
4. **New patients, Admin vs therapist.**
   - Therapist: `patients` rows via Eloquent, **excluding soft-deleted** (P3).
   - Admin Analytics: `patients` rows via `DB::table`, **including soft-deleted**, labelled "accounts" (A12).
   - Admin Dashboard total: **distinct users**, including trashed rows (A2).
   - **Σ(therapists' "New patients") ≠ Admin "New patient accounts"** whenever a patient was unlinked. **Admin Dashboard patients ≠ Admin Analytics total patients** whenever a user has more than one therapist.
5. **Subscriptions "expiring soon", three windows.**
   - Admin Dashboard: 7-day notification window, excluding blocked (A5).
   - Admin Analytics: 30 days, `is_active` (A13).
   - `TherapistRepository::countByStatus`: 30 days (computed, unused on the dashboard, `:211-219`).
   - The therapist limits table: 30 days, with a buggy label (A20).
6. **Active subscriptions.** The dashboard uses `therapist_profiles.subscription_ends_at` (A3); the Analytics donut uses `subscriptions.status` (A18).
7. **Therapist totals.** Admin Dashboard excludes soft-deleted users (A1); Admin Analytics and CSV include them (`TherapistGrowthRepository.php:21-34`).
8. **Revenue.**
   - Admin Dashboard: calendar month, subscription payments only, mixed currency (A4).
   - Billing: all time (A23).
   - Admin Analytics: says revenue is "not enough data" once below 5 payments (A19).
   - Therapist revenue (P40) is a completely different ledger (practice income). It is correctly separate, but the word "Revenue" is shared.
9. **"Session" is overloaded.** Analytics "Sessions completed" counts *appointments*. Dashboard and briefing follow-ups use *workout sessions*. "Sessions this month" is non-cancelled, non-missed appointments, including future ones. "Booked" in P7 includes missed; "Sessions in period" excludes missed.
10. **Previous period.** Physio counts a delta of 0 as positive (`AnalyticsService.php:684`); Admin counts it as not positive (`AdminAnalyticsService.php:253-255`). Physio labels it "last month" but uses equal-length days (`AnalyticsService.php:548-558`). The Admin revenue comparison uses a true calendar month (`AdminBillingService.php:52-62`).
11. **Code duplication.**
    - The Dashboard re-implements `GetTherapistAppointmentStatsAction` using the same cache keys (`Dashboard.php:102-169` vs `GetTherapistAppointmentStatsAction.php:35-78`).
    - The briefing re-runs the same counts uncached (`GetDailyBriefingAction.php:76-88`).
    - `getKeyInsight` recomputes stat cards and the inactive list already loaded on the page (`AnalyticsService.php:487-501`).
    - Admin and Physio each have their own growth/period helpers (`AdminAnalyticsService.php:228-244` vs `AnalyticsRepository.php:756-759`).
12. **Admin vs therapist number that will not match.**
    - WhatsApp reminders: Admin counts `reminder.sent` rows joined to live appointments (A22). Hard-deleted appointments disappear from the per-therapist count but stay in the 24 h platform count (A6).
    - Plan gating: a Starter therapist sees the busiest day in the briefing but a locked card on Analytics (P33 vs P14).

---

## E. UI and UX inventory (what the therapist sees)

**Analytics page** (`analysis.blade.php`; styles in `public/css/filament/Physio/Pages/analytics.css`, loaded via `@push('styles')` at `:2-4`):

1. Header: "Analytics" title, **Export PDF** and **Export Excel** (locked style for plans without exports) (`:29-68`).
2. Filter bar: period pills (weekly / monthly / yearly, remembered via `PhysioUiPrefs`, `Analysis.php:101,128`), plus a custom From/To date range with Apply and Clear (`:78-116`).
3. Four stat cards (`:131-178`): Sessions completed · Active patients · New patients · Sessions this week/month/year. Units are raw counts. Each card has a **signed integer delta vs the previous equal-length window**, with no percentage, benchmark or tooltip explaining the comparison window. None of the cards is clickable. For locked plans the cards show zeros under a lock overlay (`:189`).
4. Key insight banner (`:193-200`): one to three sentences, with no link.
5. Chart grid, deferred Chart.js (`:220-440`; Chart.js loaded at `:560,1088`):
   - Booked vs completed (always visible)
   - Appointment status donut, with percentages that can mis-sum
   - Cases opened vs closed
   - Peak hours (8am–5pm only)
   - Body areas (top 7)
   - Case severity donut
   - Case completion rate card (rate %, "N of M cases closed", "K currently active", trend chip "±n vs last month")
   - Busiest days
6. Inactive patients table (`:440-528`): patient, last session, days inactive (amber above 30, red above 35), open cases. There is an Export button, but **rows are not links** and there is no "book" or "message" action. It is capped at 25 with a note to export the rest (`:524`).

Assessment:

- **Only one element leads to an action** (inactive export). Everything else is descriptive.
- Dead weight:
  - Body areas and severity, which are static case-mix descriptors that are also leaky.
  - Peak hours, which is truncated.
  - The booked-vs-completed and status donut, which largely duplicate each other.
- There are no period benchmarks, targets or percentages anywhere.

**Dashboard** (`dashboard.blade.php`; `public/css/filament/Physio/Pages/dashboard.css`):

1. Greeting.
2. Today's schedule (5 rows, link to Appointments, next-appointment highlight) (`:15-36`).
3. Pending follow-ups (5 rows, each linking to the case detail) (`:75-108`).
4. Key metrics, three cards with no comparisons (`:131-166`): Today's appointments ("All statuses") · Upcoming sessions ("This week") · Open cases ("Under your care", which is actually patients).
5. Quick actions (`:172-208`).
6. Recent patients (`:219-257`).

The follow-ups list is the only actionable analytics on the Dashboard.

**Daily briefing modal** (`resources/views/livewire/physio-daily-briefing.blade.php`): today's appointments, follow-ups, chips (open cases, unread, upcoming week, missed week), weekly insight, and month revenue, expenses and net, with deep links to Appointments, Patients, Notifications, Analytics and Income statement (`PhysioDailyBriefing.php:83-87`).

**CSS approach.** This matches the brief's description. Page-scoped stylesheets are loaded per page via `@push('styles')`, with page-prefixed BEM classes (`analytics-*`, `physio-dashboard__*`, `physio-daily-briefing__*`). Responsive behaviour lives in a few `@media` blocks inside those files (3 in `analytics.css`, 4 in `dashboard.css`), not Tailwind responsive utilities. The Dashboard view uses the stray Tailwind utility `size-4` on icons (`dashboard.blade.php:137,148,159`), which is harmless.

---

## F. Risk register (ordered by severity)

| # | Severity | Type | Risk | Reference |
|---|---|---|---|---|
| F-1 | **High** | Privacy / scoping | Case metrics (P9, P11, P12, P13, and the P16/P17 exports) include injuries created by **other therapists** for shared patient users, and injuries of soft-deleted patient rows. The exported PDF and Excel carry these counts to a third party. No test covers it. | `AnalyticsRepository.php:749-754`; the correct pattern is at `PatientCaseMetricsRepository.php:134-137` |
| F-2 | **High** | Correctness | "Completed" is the default outcome of every appointment not explicitly marked, which inflates sessions completed and understates no-show everywhere (P1, P7, P8, P15, target #1, #2, #6, #9). | `CloseAppointmentAtEndTimeAction.php:32-43`, `AppointmentScheduleStatusResolver.php:19-30` |
| F-3 | **High** | Correctness / auditability | Appointment status changes and hard deletes leave no audit or timestamp, so there is no status history, no late-cancel, no completed_at, and deleted appointments vanish from all history. | `AppointmentService.php:323-420`, `AppointmentRepository.php:230-249` |
| F-4 | Medium | Correctness (staleness) | Status changes and deletes bypass the observers (builder updates), so the Analytics cache is stale for up to 120 s and the inactive list for up to 300 s after complete, cancel, missed, revert or delete. | `AppointmentRepository.php:230-235,247-249`; `AppointmentScheduleAnalyticsObserver.php:17-30` |
| F-5 | Medium | Plan gating | The daily briefing insight reveals gated metrics (busiest day, inactive count) to all plans. The export path ignores per-metric gates. | `GetDailyBriefingAction.php:90-98`; `PhysioExportController.php:205-216`; `ExportPhysioAnalyticsPdfAction.php:23-39` |
| F-6 | Medium | Correctness | Admin revenue sums mixed currencies and excludes add-on revenue. | `PaymentRepository.php:46-84`; `payments.currency` (`…000030…:18`) |
| F-7 | Medium | Correctness | The therapist limits "subscription soon" test is always true, so labels are wrong. | `TherapistLimitsRepository.php:71-76` |
| F-8 | Medium | Scoping / correctness | Appointment metrics do not join `patients`, so appointments of unlinked (soft-deleted) patients keep counting. Admin patient growth includes soft-deleted rows and is mislabelled "accounts". | `AnalyticsRepository.php:140-144` et al.; `PatientGrowthRepository.php:13-59`; unlink at `UnlinkPatientFromTherapistAction.php:60-71` (guard ignores appointments, `PatientRelationshipGuardRepository.php:70-86`) |
| F-9 | Medium | Time zone | "Today" and period windows use the app zone (Beirut), not the practice zone. `AppointmentClock::todayFor` is unused by the dashboards. Auto-close uses the practice zone, which conflicts with the stated rule (§B note). | `config/app.php:94`; `Dashboard.php:110,130`; `AppointmentClock.php:36-43,141-149` |
| F-10 | Medium | Consistency | Three week definitions, three lapsed-patient definitions, three expiring-soon windows (§D-1, D-2, D-5). | §D |
| F-11 | Low | Correctness | Peak hours drops appointments before 08:00 and from 18:00. | `AnalyticsService.php:221-224` |
| F-12 | Low | UX correctness | A "last month" label on an equal-length window; zero deltas shown as positive; donut rounding. | `AnalyticsService.php:536-558,160-165,684` |
| F-13 | Low | Performance | The inactive list uses a correlated subquery plus a non-sargable `whereRaw(COALESCE…)` per patient. Injury queries filter on `patients.therapist_id`, so the new `injuries(therapist_id, …)` indexes are unused. `whereDate` on date columns. `DATE(created_at)` range. | `AnalyticsRepository.php:718-747,749-754`; `AppointmentRepository.php:117,315`; `PatientCaseMetricsRepository.php:63` |
| F-14 | Low | Correctness | Briefing `followUpTotal` is capped at 6. | `GetDailyBriefingAction.php:64-65` |
| F-15 | Low | Runtime | A static version memo persists in long-lived queue workers, which can serve stale versioned keys (bounded by the TTL). | `AnalyticsRepository.php:37,100-107` |
| F-16 | Low | Architecture (DDD) | `AnalyticsRepository` is a concrete class with no interface or ServiceProvider binding (the provider only registers observers, `AnalyticsServiceProvider.php:21-24`). It resolves other domains' repositories through the `app()` service locator (`AnalyticsRepository.php:152,159`). Filament pages call repositories directly (`Dashboard.php:59,75,115,136,162,185`). Admin repositories use raw `DB::table`, bypassing model scopes (`PatientGrowthRepository.php`, `TherapistGrowthRepository.php`). | as cited |
| F-17 | Info | Dead code | P19, P20, P25; `AppointmentRepository::countThisWeekCached` / `countUniquePatientsForWeek` have no callers (`AppointmentRepository.php:290-304,351-361`); `sessions_this_week*` alias keys (`AnalyticsService.php:53-56`). | as cited |

---

## G. Recommendations (not implemented)

### Delete

| Item | Rationale | Size |
|---|---|---|
| `AnalyticsService::getSessionsOverTime` and the repository query (`AnalyticsService.php:60-124`, `AnalyticsRepository.php:180-257`) | No callers | XS |
| `AnalyticsService::getAvgSessionsPerCase` and the repository query (`AnalyticsService.php:328-359`, `AnalyticsRepository.php:486-540`) | No callers, and leaky | XS |
| `Dashboard::getMissedWeekCountProperty` (`Dashboard.php:148-169`) | Never rendered | XS |
| `AppointmentRepository::countThisWeekCached`, `countUniquePatientsForWeek`, `thisWeekCountKey` (keep the key in `forgetCache` until caches have expired) | No callers | XS |
| `sessions_this_week*` alias keys and the Blade fallbacks (`AnalyticsService.php:53-56`, `analysis.blade.php:181-183`) | Legacy aliases | XS |
| Body areas and case severity charts (P11, P12), *or* fix them and move them to a clinical-mix section | Low decision value and currently leaky. Product call | XS |

### Fix in place

| Item | Rationale | Size |
|---|---|---|
| `injuriesForTherapist()` (`AnalyticsRepository.php:749-754`): join on `user_id` **and** `injuries.therapist_id = patients.therapist_id`, filter `injuries.therapist_id = ?`, add `patients.deleted_at IS NULL`, and add a two-therapist regression test | Closes F-1 and uses the existing indexes | S |
| Bust analytics and inactive caches in `AppointmentService` status and delete paths, or make `updateStatus`/`delete` go through Eloquent | Closes F-4 | S |
| Gate the briefing insight and the exports by `hasAnalyticsMetric` | Closes F-5 | S |
| `TherapistLimitsRepository.php:71-76` window check | F-7 | XS |
| Admin revenue: group by currency (or convert), and decide on including `addon_payments` | F-6 | S |
| `PatientGrowthRepository`: exclude soft-deleted rows, and relabel "New patient links", or count distinct users | F-8, §D-4 | XS |
| Peak hours: derive the range from the data (min/max hour) | F-11 | XS |
| Previous-period label and alignment (calendar-aligned for monthly and yearly, partial-to-date comparison); make zero deltas neutral; use largest-remainder rounding for donuts | F-12 | S |
| Relabel "Open cases" / "Closed cases" to "Patients with open cases" / "Patients without open cases", or change the queries to count cases | §D-3 | XS |
| Make inactive-patient rows link to the patient profile (reuse the Dashboard link pattern at `dashboard.blade.php:243`) | Turns the list into an action | XS |
| Briefing `followUpTotal`: use a real count query | F-14 | XS |
| Use `AppointmentClock::todayFor($therapistId)` for "today" and week windows on the Dashboard, briefing and Appointments stats | F-9 | M |

### Rewrite

| Item | Rationale | Size |
|---|---|---|
| One canonical "lapsed / needs follow-up" definition in `PatientCaseMetricsRepository` (activity = completed appointment **or** workout session, open = active+on_hold, per case), used by P15, P24, P6 and R1 | §D-2; also yields target #3 | M |
| One shared week/period resolver for Physio and Admin (pick Mon–Sun or Sun–Sat once) | §D-1 | S |
| The Dashboard key-metric cards should call `GetTherapistAppointmentStatsAction` / a single service, not repositories | §D-11, F-16 | S |
| Introduce `AnalyticsRepositoryInterface` plus a binding in `AnalyticsServiceProvider`; inject collaborators instead of calling `app()` | F-16, the DDD constraint | M |
| Analytics page information architecture: lead with actionable lists (#3 at-risk patients, follow-ups), then rates (no-show %, completion %) with calendar-aligned comparisons; demote descriptive charts | §E | M |
| Semantics of "completed": record whether a status was set by the therapist or by auto-close (for example `status_source`), and show "Unconfirmed" for auto-closed appointments | F-2 | M (needs a column) |

### Add new

| Item | Rationale | Size |
|---|---|---|
| `appointment_status_events` (appointment_id, from, to, actor_id or `system`, occurred_at), written by every status path, auto-close and delete | Unlocks history, late-cancel (#2), rebooking (#9), `completed_at`, and audit of deletes (F-3) | M |
| `appointment_schedules.cancelled_at` (or derive from the events table) plus an optional `cancellation_reason` | Target #2 | S (with the table above) |
| `appointment_schedules.fee_amount` + currency (or a price list by type) and `transactions.appointment_id` | Targets #1, #7 | M |
| `therapist_availability` (+ exceptions) | Targets #5, #11 | L |
| `injuries.closure_reason` | Target #4 | S |
| Reminder delivery receipts (provider webhook → status on the reminder audit or a dedicated table) | Target #6, "delivered" level | L (provider-dependent, **unverified** that the provider exposes receipts) |
| `outcome_measures` table (instrument, score, measured_at, injury_id) | Target #12 beyond pain | M |
| Query-only metrics available now: at-risk mid-treatment list (#3), booking lead-time histogram (#10), new vs returning mix (#8), no-show by weekday and hour (#2 part), visits per case (#7 part) | No schema change | S each |

---

*End of Phase 1. No code, tests, migrations, or other files were changed.*
