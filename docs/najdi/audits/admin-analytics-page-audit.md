# Admin analytics page audit — Phase 1 read-only recon

Date: 2026-10-03  
Scope: Admin panel (`Filament 4` / `Livewire 3`), extending `docs/najdi/audits/analytics-surface-audit.md`. This document does not repeat that audit's full surface inventory or its previously identified correctness defects.

## Executive recommendation

The requested page is feasible in useful, independently shippable slices, but not every requested label is supported by trustworthy historical data today.

- Keep **Chart.js** for the whole page. The Admin Analytics page, Physio Analytics, Admin AI Usage, subscription chart, patient/case charts, and Filament's own chart assets already use Chart.js. A bundled `public/js/app/components/apexcharts.js` artifact is present in the working tree, but repository search finds no application/view reference to it; the existing `DeadVendorAssetGuardTest` in fact says that path must not be shipped. It is therefore not an active chart surface. Chart.js supports the requested line, bar, doughnut, and matrix-like heatmap presentation without introducing a second lifecycle, CSP, accessibility, or bundle integration.
- Treat payments as the revenue source and always group/display by currency. Existing “revenue” sums mix currencies and must not be reused as one monetary total.
- Treat reminder audit events as the historical analytics source, with `appointment_schedules.reminder_sent_at` as a reconciliation/current-state source. The product records provider handoff, not provider delivery. Therefore the honest label is **Send success rate**, not “delivery rate,” until delivery receipts exist.
- Use live indexed aggregates plus short Redis caches initially. Add a daily snapshot/event table before claiming historical churn, exact funnel-stage transition dates, or provider delivery rate.
- Preserve the existing DDD shape in Phase 2: Page → Actions/Services → repository interfaces → concrete repositories bound in a ServiceProvider. Do not place aggregate SQL in Livewire or Blade.

## 1. Current state (delta from the surface audit)

### Page and export

The page is `app/Filament/Admin/Pages/Analytics.php` with `resources/views/filament/admin/pages/analytics.blade.php`. It is a custom Filament `Page`, not a collection of Filament widget classes.

Current first paint loads:

- four rendered cards: new therapists, new patients, subscriptions expiring within 30 days, and storage at/near limit;
- a “therapists nearing limits” table;
- a revenue-availability placeholder; and
- total storage for the CSV export (not a rendered card).

Charts are deferred with a Livewire call queued after first paint. The deferred payload contains therapist sign-ups, patient-row growth, and all-time subscription status/plan counts. Blade instantiates Chart.js directly: two line charts and one doughnut. The page already destroys instances on refresh and rebuilds them on theme changes.

`AdminAnalyticsService` caches most results for 120 seconds. Its cache keys include only date range for dated metrics; all-time subscriptions, limits, and revenue availability use global keys. The current period choices are weekly, calendar month, calendar year, and custom. “Monthly” is the default. The service compares only new therapists and new patient rows with the immediately preceding equal-length window and reports an absolute difference, not a percentage.

`ExportAdminAnalyticsAction` exports CSV through the same service. It contains summary values, therapist/patient growth buckets, subscription status, up to 50 limit rows, and total storage. It does not export the requested revenue, reminders, appointments, funnel, adoption, platform health, or leaderboards. Export generation is audited as `admin.analytics_exported`.

### Existing queries and important semantics

| Existing query | Current meaning | Important limitation to carry into Phase 2 |
|---|---|---|
| Therapist totals/growth | `therapist_profiles` joined to `users`; growth uses profile `created_at` | Raw query builder includes soft-deleted users unless explicitly filtered. “Active” currently means `users.is_active`, not recent use or a valid paid plan. |
| Patient totals/growth | Count of `patients` rows and their `created_at` | A patient may have one row per therapist; these are care relationships, not unique patient accounts. Raw query includes soft-deleted rows. Rename or change to distinct active patient users. |
| Subscription breakdown | All `subscriptions` grouped by current `status` and plan | Multiple historical subscriptions per therapist are counted. It is not a current-customer breakdown. |
| Expiring soon | Active user profiles whose single `subscription_ends_at` is within 30 days | Not plan-filterable without choosing the therapist's effective/latest subscription. |
| Revenue availability | Count of paid `payments`, threshold 5 | Merely gates a placeholder; no revenue series exists. |
| Storage/limit list | Sum `file_usage.file_size` grouped by `uploaded_by`, compared with profile quota | Correct current-state concept, but the near-limit table does not link to the therapist and performs a global grouped scan. |

### Chart library decision

Use Chart.js everywhere on this page, including a small custom heatmap renderer/plugin (a semantic HTML grid may be the more accessible primary rendering, with color as a secondary cue). Reasons:

1. It is already loaded by the shared `<x-chart-js-script>` component and used by this page.
2. Existing Livewire refresh, instance cleanup, dark-mode, reduced-motion, CSP nonce, and empty-state patterns can be retained.
3. Adding ApexCharts would create a second global runtime and a second set of Livewire lifecycle/error handling for no required chart type.
4. Filament's chart widgets are also Chart.js-based, but converting this established custom page to widget classes is not necessary. Reusable custom Livewire sections are preferable for lazy loading.

## 2. Metric feasibility

Legend:

- **Ready**: present-day schema can answer it with defensible semantics.
- **Partial**: useful answer exists, but history, attribution, or the requested wording is incomplete.
- **Not possible**: the named fact is not recorded; do not infer it from a proxy.
- Cost assumes indexed production tables at roughly 1,000 therapists / 100,000 patients / 1–5 million appointments and audit rows: **Low** is a narrow index lookup, **Medium** is an indexed range aggregation/join, **High** is a large JSON scan, distinct multi-join, or per-time-zone transformation.

“Index needed” means a Phase 2 migration should be evaluated with `EXPLAIN (ANALYZE, BUFFERS)`; names below describe column order, not mandated index names.

### A. Overview cards (all with previous-period comparison)

| Metric | Source tables and columns | Data/history | Cost / index needed | Verdict |
|---|---|---|---|---|
| Active therapists | `users(role,is_active,deleted_at,last_login_at)`, `therapist_profiles(user_id)`; optionally current subscription | Current state exists. Historical “was active in period” does not. Define card as enabled therapist accounts at period end, or use “logged in during period” from `last_login_at` only for current last occurrence. | Low. Add partial `users(role,is_active,deleted_at)` if planner needs it. A previous-period delta needs snapshots. | **Partial** |
| Paying subscriptions | `subscriptions(therapist_id,plan_id,status,created_at,cancelled_at)`, `subscription_plans(is_free_trial)`, `therapist_profiles.subscription_ends_at` | Current effective paying customers are derivable by selecting latest/effective non-trial subscription and unexpired profile. Exact historical active-at-date is not: subscriptions have no per-row start/end interval. | Medium. Add `(therapist_id, created_at DESC)` and possibly `(status,plan_id,created_at)`. Snapshot needed for historical comparisons. | **Partial** |
| Monthly revenue | `payments(amount,currency,status,paid_at,subscription_id)` → subscription/therapist/plan | Paid history exists for the lifetime of `payments`; refunds need a defined net/gross policy. Never sum currencies together. | Medium. Add partial `(paid_at,currency,subscription_id) WHERE status='paid'`; current indexes do not lead with `paid_at`. | **Ready** |
| Active trials | Effective subscription joined to `subscription_plans.is_free_trial`, profile end, active user | Trial flag exists only since migration `2026-08-15`; older plan rows were backfilled by default false unless seed/deployment corrected them. Historical active-trial population is unavailable. | Medium. Same effective-subscription indexes as above. | **Partial** |
| Total patients | `patients(id,user_id,therapist_id,is_active,deleted_at,created_at)` | Choose and label one definition: active care relationships (`patients` rows) or unique patient accounts (`COUNT DISTINCT user_id`). Current and creation history exist; hard-deleted rows are gone. | Low/medium. Add `(created_at,therapist_id)` and consider `(user_id) WHERE deleted_at IS NULL`. | **Ready** |
| New patients | `patients.created_at`, with `deleted_at`; optionally distinct `user_id` | Reliable for retained rows from table creation. Hard deletions and the current repository's inclusion of soft-deleted rows can distort history. | Low/medium. Add `(created_at,therapist_id)`; filter soft deletes explicitly. | **Partial** |
| Appointments | `appointment_schedules(date,time,timezone,therapist_id,status,created_at)` | Appointment volume by scheduled date is available for extant rows; rows are hard-deleted and status transition history is absent. | Medium. Existing therapist/date indexes help per therapist; add global `(date,therapist_id,status)` for admin ranges. | **Partial** |
| Reminders sent | `audit_logs(action,entity_type,entity_id,new_values,created_at)` plus appointment therapist; `appointment_schedules.reminder_sent_at` | Audit events preserve sends even when appointment state is later reset, but deleted appointments break the join. State column only holds latest current success. Legacy rows include 46 `reminder.sent` entries with only `channel`, so dimensions are incomplete. | Medium/high. Add `(action,created_at,entity_type,entity_id)`; avoid JSON predicates for total sent. | **Partial** |
| Reminder delivery rate | No provider delivery receipt/status exists. `reminder.sent` means accepted by the channel call; `reminder.failed_final` means local final failure. | Historical provider delivery is absent. A **send success rate** can be computed from terminal sent vs final-failed events, subject to missing/skipped and deleted-appointment attribution. | Not applicable for true delivery. Event/snapshot schema required. | **Not possible** |

Previous-period changes are Ready for event counts/revenue, Partial for mutable current-state counts, and should display both absolute and percentage change with “—” when the previous value is zero.

### B. Growth

| Metric | Source tables and columns | Data/history | Cost / index needed | Verdict |
|---|---|---|---|---|
| Therapist sign-ups over time | `therapist_profiles.created_at,user_id`, `users.deleted_at` | Reliable for retained profiles; hard-deleted therapists disappear. Existing implementation is usable after explicit deleted-user semantics. | Medium range group. Add `therapist_profiles(created_at,user_id)`. | **Ready** |
| Patient sign-ups over time | `patients.created_at,user_id,therapist_id,deleted_at` or `users.created_at` for unique accounts | Current graph counts relationships, not accounts. Both alternatives exist for retained rows; choose plain-language label accordingly. | Medium. Add `patients(created_at,therapist_id)` or use `users(role,created_at)`. | **Ready** |
| Funnel: therapist created | `therapist_profiles.created_at` | Exists for retained rows. | Low/medium; created-at index. | **Ready** |
| Funnel: activated | `users.account_claimed_at` is the defensible activation event; `portal_enabled_at` is enablement, not completion | Timestamp exists, but older accounts/backfills may not reflect the true event. Confirm historical deployment/backfill before publishing conversion. | Low. Add `(role,account_claimed_at)` partial for therapists. | **Partial** |
| Funnel: first patient | `MIN(patients.created_at)` grouped by `therapist_id` | Exists for retained/non-hard-deleted relationships. | Medium. `(therapist_id,created_at)` needed. | **Partial** |
| Funnel: first appointment | `MIN(appointment_schedules.created_at)` (adoption) or scheduled `date/time` (service date), grouped by therapist | Exists only while appointments remain; hard deletes can move/remove “first.” Use creation time for funnel. | Medium. `(therapist_id,created_at)` needed. | **Partial** |
| Funnel: paid plan | First paid non-trial subscription/payment: subscriptions/plans/payments | Payment `paid_at` is strongest evidence. Admin-granted paid plans without payment require subscription-created event semantics. History exists only for retained rows. | Medium/high join. Index paid payment time and subscription therapist/plan. | **Partial** |

Funnel cohorts must start with therapists created in the selected period and follow them forward; applying the same date window independently to every stage would be a misleading funnel. An “as of” cutoff should be shown.

### C. Revenue and subscriptions

| Metric | Source tables and columns | Data/history | Cost / index needed | Verdict |
|---|---|---|---|---|
| Revenue over time | Paid `payments.paid_at,amount,currency`; join subscription plan/therapist | Good from payment history; gross vs net-of-refunds must be specified. Separate series/cards by currency. | Medium. Partial paid-at/currency index. | **Ready** |
| Subscriptions by plan | Effective/latest `subscriptions.plan_id,therapist_id,status` joined to plans | Current breakdown is feasible. Existing all-row query overcounts therapists with multiple subscriptions; historical active plan mix is not recoverable exactly. | Medium. `(therapist_id,created_at DESC)` and `(plan_id,status)`. | **Partial** |
| Expiring in 7 / 30 days | `therapist_profiles.subscription_ends_at,user_id`; effective subscription for plan | Current forward-looking state is reliable, not date-range history. Make buckets mutually exclusive: 0–7 and 8–30. | Low/medium. Add `therapist_profiles(subscription_ends_at,user_id)`. | **Ready** |
| Churned: expired and not renewed | Subscription status/cancel time plus current profile end and later subscriptions/payments | Current “expired now and no later renewal” population is approximable. Historical churn date/cohort and reactivation are not reliable because the subscription row has no actual end timestamp/history. | High temporal anti-join. Snapshot/event table required for trustworthy trend. | **Partial** |
| Whish payments | `whish_payment_intents(status,purpose,amount,currency,created_at,payment_id,subscription_id,last_error)` and fulfilled `payments` | Intent and success/failure history exists from the Whish table's introduction. Use intents for checkout conversion/failure, payments for booked revenue. | Medium. Existing `(purpose,status)` plus add `(created_at,purpose,status)` if charted. | **Ready** |
| Average revenue per therapist | Paid revenue by currency / defined denominator (paying therapists or active therapists) | Feasible, but must say “Average revenue per paying therapist” and define monthly cohort. Cross-currency total is invalid. | Medium/high. Same payment index and effective-subscription query. | **Ready** |

### D. Therapist leaderboards (top 10, therapist names only, linked to Admin therapist detail)

| Metric | Source tables and columns | Data/history | Cost / index needed | Verdict |
|---|---|---|---|---|
| Most patients | `patients.therapist_id,created_at,deleted_at`; users/profile for name/link | Available for active relationships; hard-deleted history is lost. Date filter can mean patients added in period; all-time current caseload is a different metric. | Medium. `(therapist_id,created_at) WHERE deleted_at IS NULL`. | **Ready** |
| Most appointments | `appointment_schedules.therapist_id,date,status` | Available for extant rows; hard deletes lost. | Medium. Existing therapist/date helps; global date-first index likely needed. | **Partial** |
| Most reminders sent | Audit sent events joined to appointment therapist | Legacy channel-only payload is still countable if appointment exists; deleted appointment makes ownership unavailable. | Medium/high. Audit composite index; future events should denormalize `therapist_id`. | **Partial** |
| Most cases opened | `injuries.therapist_id,created_at` (adoption event) or `injury_date` (clinical onset) | Use `created_at` to mean opened in platform. Rows cascade on user deletion; no soft delete. | Medium. Add `(therapist_id,created_at)`. | **Ready** |
| At risk: paying, no login in 14 days | Effective paid non-trial subscription + `users.last_login_at` | Current risk list is feasible; `NULL` means never logged in. Historical risk is not. | Medium. Add therapist-role/last-login and effective-subscription indexes. | **Ready** |
| Inactive trials | Effective trial plan/profile end + `last_login_at` and/or no patient/appointment adoption | Feasible only after defining “inactive” (recommended: no login for 7 days, with trial still open). Pre-trial-flag history is weak. | Medium/high. Same indexes; snapshot if trending. | **Partial** |

Every row can link by therapist user/profile ID to the existing Admin therapist detail route. Do not expose patient names, case titles, diagnoses, or reminder recipient details.

### E. Reminders

| Metric | Source tables and columns | Data/history | Cost / index needed | Verdict |
|---|---|---|---|---|
| Sent over time | `audit_logs.action='reminder.sent',created_at`; payload has therapist/location on modern rows | Best historical source, but 46 legacy rows have only `channel`; deleted appointments cannot be re-attributed via join. Bucket by audit `created_at` for send time, not appointment date. | Medium. `(action,created_at)`. | **Partial** |
| Failed over time | `reminder.failed_final`, payload `failure_reason,location_type` | Final failures are explicitly audited by current code; only reliable since that event was deployed. Failed retry attempts are intentionally not terminal events. | Medium/high if JSON grouped. Add composite audit index; snapshot/extracted columns at scale. | **Partial** |
| Skipped over time | `reminder.skipped_*` audit actions | Some reasons are logged (feature gate, subscription lockout, no contact, global disable, fixed-time configuration/passed). Other early exits—guest/unlinked, non-scheduled, already sent, stale job, some timing windows—return silently. | Medium. `(action,created_at)` supports prefix/range poorly; explicit action list plus index. | **Partial** |
| Skip reasons | Audit action names and selected payload | Breakdown is only of logged skips, not all eligible attempts. Present as “Recorded skip reasons.” | Medium. Same index. | **Partial** |
| Failure reasons | `new_values.failure_reason` on `reminder.failed_final` | Structured current reasons exist; older/other events may lack it. Do not display raw error text. | High JSON group. Prefer future typed event table/snapshot dimension. | **Partial** |
| Delivery rate trend | No delivery receipt; sent and failed terminal audits | Only “send success rate” = sent / (sent + final failed) can be shown, with a methodology tooltip. It is not recipient delivery/read rate. | Medium after audit index. | **Not possible** as named; **Partial** if renamed |
| Clinic vs private reminders | Modern sent/final-failed payload `location_type`; appointment `location_type` fallback | Modern rows support it. The 46 legacy channel-only sent rows need an “Unknown” segment; joins fail for deleted appointments. | Medium/high JSON expression/join. Snapshot/extracted dimension recommended. | **Partial** |

#### Source-of-truth decision

Use audit rows as the **historical event source** because they retain event time, failure/skip type, and modern dimensions, and a reminder may be reset/re-sent. Use `appointment_schedules.reminder_sent_at` only to reconcile the current appointment's latest sent state and detect instrumentation gaps. It cannot represent failures, skips, repeated sends, or deleted appointments.

Future-proofing recommendation: emit one immutable terminal reminder event with `appointment_id`, `therapist_id`, `occurred_at`, outcome, reason, location type, provider message ID, and (when received) provider delivery status. Backfill old data with explicit `unknown` dimensions; do not manufacture clinic/private for the 46 channel-only rows.

### F. Appointments

| Metric | Source tables and columns | Data/history | Cost / index needed | Verdict |
|---|---|---|---|---|
| Volume over time | `appointment_schedules.date,time,timezone,therapist_id,status` | Current scheduled-date history for rows that still exist. Hard deletes are lost. | Medium. `(date,therapist_id,status)` or partition/snapshot at very large scale. | **Partial** |
| Clinic vs private | `appointment_schedules.location_type` | Available since the location migration/backfill; validate values and include Unknown if any. | Medium. Include location in date index only if plans justify it. | **Ready** |
| Completed vs cancelled | Current `status` | Only final/current status exists. Status changes are not timestamped, and “completed” is auto-assigned at end time, so it is not verified attendance. Label it plainly as recorded status. | Medium. Date/status index. | **Partial** |
| Busiest weekday × hour heatmap | `date,time,timezone`, therapist profile timezone fallback | Available for extant appointments. Convert each appointment's local wall-clock consistently; see §4. Exclude cancelled/missed only if UI states that rule. | High over long ranges due to per-row time-zone handling. Date-first index; daily/hourly snapshot if volume reaches millions. | **Ready** |

### G. Patients and clinical usage

| Metric | Source tables and columns | Data/history | Cost / index needed | Verdict |
|---|---|---|---|---|
| Portal activation rate | Patient users `account_claimed_at` / eligible retained patient users; `portal_enabled_at` describes invitation availability | Current numerator/denominator exists. Activation timestamps may be backfilled/legacy; denominator must deduplicate users shared across therapists when unfiltered, but therapist filter uses relationships. | Medium distinct join. Add `users(role,account_claimed_at)` and `patients(therapist_id,user_id)`. | **Partial** |
| Guardians linked | `guardian_patients(patient_id,guardian_user_id,created_at)` | Current links and creation events exist; deleted links have no history. Clarify count of patients with guardian vs number of links. | Low/medium. Add `guardian_patients(created_at,patient_id)` if trended. | **Ready** |
| Cases opened / closed | `injuries.therapist_id,created_at,status,end_date` | Opened should use `created_at`; closed can use `end_date`, but status transition history is absent and reopening can rewrite meaning. | Medium. `(therapist_id,created_at)` and `(therapist_id,end_date,status)`. | **Partial** |
| Sessions | `workout_sessions.therapist_id,session_date,created_at` | Retained session history is available. | Medium. Existing `(therapist_id,session_date)`. | **Ready** |
| Case reports emailed | `audit_logs` case email actions; `injuries.report_emailed_at` current last state | Audit has emailed/failed/skipped events; field is only latest state. Reliable only since instrumentation. | Medium/high. Audit action/time index. | **Partial** |
| Case/session reports downloaded | Patient audit actions `patient.case_report_downloaded`, `patient.session_report_downloaded`; views are separately audited | Patient downloads exist from logging introduction. Therapist-side `ExportCaseReportAction` renders a PDF but has no equivalent specific download audit, so total platform downloads are incomplete. | Medium/high. Audit action/time index; future events should include therapist ID explicitly. | **Partial** |
| Exports | `physio_export_requests(therapist_id,export_type,status,requested_at,generated_at)` and `physio.export_downloaded` audit | Queued Physio exports are countable since 2026-09-01 table introduction. Older synchronous exports and specific report renders are incomplete; downloads count only audited paths. | Medium. Add `(requested_at,therapist_id,status,export_type)`; existing index leads with therapist/status. | **Partial** |
| Exercises assigned | `session_exercise.created_at` → `workout_sessions.therapist_id` | Assignment rows exist and are timestamped; deletion/cascade removes history and unique constraint means current assignment, not immutable event. | Medium. Add `session_exercise(created_at,session_id)`; session join. | **Partial** |

No clinical content (diagnoses, notes, body area, report contents, exercise notes) is required or permitted for this Admin page.

### H. Feature adoption

Denominator recommendation: distinct enabled therapist accounts with at least one login or business action in the selected period. If the product instead wants all enabled accounts, label it “of enabled therapists.” Store the definition in one service, not independently per card.

| Adoption metric | “Used in period” evidence | Data/history | Cost / index needed | Verdict |
|---|---|---|---|---|
| Reminders | Distinct therapist IDs from terminal reminder events; appointment join fallback | Legacy/deleted appointment attribution incomplete. | High distinct audit join; denormalized event/snapshot strongly recommended. | **Partial** |
| Patient portal | Distinct therapists whose related patient claimed account in period, or portal report activity | Patient `account_claimed_at` exists, but one patient can relate to multiple therapists and attribution must use the relationship. | Medium/high distinct join; patient therapist/user indexes. | **Partial** |
| Exercises | Distinct `workout_sessions.therapist_id` joined from `session_exercise.created_at` | Retained assignments only. | Medium/high; assignment created/session index. | **Partial** |
| Templates | `form_entries.therapist_id,assigned_at,created_at` | Assignment timestamp and therapist ID exist; deleted/unassigned entries may remove or mutate historical use. | Medium. Add `(therapist_id,assigned_at)`. | **Partial** |
| Exports | Distinct `physio_export_requests.therapist_id` by `requested_at` | Reliable for queued export system from 2026-09-01 onward. | Medium. `(requested_at,therapist_id,export_type)`. | **Partial** |

### I. Platform health

| Metric | Source tables and columns | Data/history | Cost / index needed | Verdict |
|---|---|---|---|---|
| Storage used vs quota, top 10 | `file_usage.uploaded_by,file_size`; `therapist_profiles.user_id,max_storage`; names | Current state is available. No historical storage trend. Use `storage_used_bytes` only if reconciliation guarantees are documented; current analytics already sums ledger rows. | Medium/high global aggregation. Existing `uploaded_by` index; consider maintained per-therapist total or current profile counter after reconciliation. | **Ready** |
| Failed jobs, last 7 days | `failed_jobs.failed_at,queue` | Rows exist while retained; `queue:forget`, retry cleanup, or pruning deletes history. Never expose exception/payload on analytics. | Low/medium. Add `failed_jobs(failed_at,queue)`. | **Partial** |
| Last successful backup | Latest `audit_logs.action='system.backup_completed'`, `created_at`, safe metadata | Available since scheduled-backup auditing was deployed and as long as audit retention keeps it. Absence means “No recorded successful backup,” not proof none occurred. | Low with audit composite index. | **Ready** |
| Failed logins over time | `audit_logs.action='auth.login.failed',created_at,entity_id` | Failed events are logged, but attempts that immediately produce locked status are intentionally omitted from `auth.login.failed` and separately logged as locked/blocked. Chart should include all three or label narrowly. | Medium. `(action,created_at)`. | **Partial** |

## 3. Filters and applicability

### Proposed controls

- Presets: trailing 7, 30, 90, and 365 days (label “12 months”), plus custom inclusive dates. Unlike the current calendar week/month/year presets, trailing windows make comparisons stable. If calendar periods remain, say so explicitly.
- Compare with immediately preceding equal-duration period, on by default for cards and compatible trend series.
- Plan: the therapist's effective plan **as of now** for operational/current metrics. Historical plan-at-event filtering is not reliable without subscription intervals/snapshots; mark it “Current plan” in the UI.
- Therapist: one therapist or All. Options contain therapist names; results remain aggregate and leaderboards collapse to that therapist when selected.

### Applicability matrix

| Metric family | Date | Compare | Current plan | Therapist | Notes |
|---|---:|---:|---:|---:|---|
| Sign-ups, new patients, appointments, reminders, revenue, Whish, cases, sessions, reports, exports, exercises, templates, failed logins/jobs | Yes | Yes | Yes, with caveat | Yes where therapist-owned | Plan is current-plan attribution, not plan at event. Failed jobs/backups are platform-wide only. |
| Current active therapists, paying subscriptions, active trials, total patients, plan mix, expiring, at-risk, inactive trials, storage | Snapshot only | No reliable historical compare | Yes | Yes | Date picker should not pretend to rewind current state. Show “Current” badge or require snapshots. |
| Funnel | Cohort start date | Cohort comparison | Current plan only (misleading for old cohorts) | Yes | Stages may occur after selected cohort window; show as-of date. Prefer no plan filter until plan-at-event exists. |
| Churn | Approximate date only | Partial | Yes | Yes | Needs subscription event/snapshot data for a trustworthy historical series. |
| Heatmap | Yes | Optional | Yes, current plan | Yes | Convert/bucket in practice time zone. |
| Last successful backup | No (current latest) | No | No | No | Platform-wide health indicator. |

The page service should produce a normalized filter DTO containing `from`, exclusive `to`, compare range, current plan ID, therapist user ID, and a stable cache-key fingerprint. Validate therapist role and plan existence server-side.

## 4. Time zones

The application time zone is `Asia/Beirut`. Each therapist profile also has a `timezone` (default `Asia/Beirut`), and each appointment stores a non-null `timezone` after the 2026-09-12 backfill.

Rules:

1. **Business/platform events** (`created_at`, `paid_at`, audit events, failed jobs, backups) should be stored/queried as instants and bucketed in the app/business zone, `Asia/Beirut`, for the all-platform view. Convert filter boundaries from app zone to storage/UTC instants before querying.
2. **Practice activity** (appointment weekday/hour heatmap, scheduled appointment volume, reminder appointment-local dimensions) should be bucketed in the appointment's stored practice zone. For therapist-filtered views, the therapist/profile zone can label the chart; the appointment's stored zone remains authoritative for historical appointments.
3. **Mixed-zone all-platform charts** need an explicit label: “Practice local time” for heatmap means Monday 09:00 in each practice's local clock, aggregated together. Do not convert those wall-clock appointment `date`/`time` values into Beirut first.
4. Previous/current intervals must be half-open `[from, to)` to avoid double counting boundary timestamps and DST overlaps.

Where they disagree: a payment, signup, audit event, or reminder send near midnight may fall on different calendar days in Beirut and the therapist's zone. Platform revenue/growth assigns it to Beirut day; practice heatmap assigns the appointment to its own stored zone. The current growth SQL uses PostgreSQL `TO_CHAR(timestamp)` without an explicit `AT TIME ZONE`, so results depend on the database session zone; Phase 2 must make conversion explicit.

## 5. Performance and aggregation strategy

### Expected scale and hot tables

No reachable runtime database was available from this workspace (the configured PostgreSQL hostname is not resolvable here), so production counts were not guessed. Phase 2 must capture `pg_class.reltuples`, actual counts off-peak, retention settings, and `EXPLAIN (ANALYZE, BUFFERS)` before adding indexes. Capacity assumptions for design are:

| Class | Tables | Expected relative size / behavior |
|---|---|---|
| Small dimensions | plans, therapist profiles, subscriptions, Whish intents | Hundreds to low tens of thousands; simple indexes/live queries. |
| Medium facts | patients, injuries, workout sessions, guardian links, form entries, export requests, file usage | Tens/hundreds per therapist; indexed live aggregates are reasonable. |
| Large facts | appointment schedules, session exercises, audit logs | Hundreds/thousands per therapist; date-range queries must start from a selective date/action/therapist index. Audit JSON grouping is the main risk. |
| Operational log | failed jobs | Usually small because of pruning, but retention makes it unsuitable as a durable history source. |

### Recommended execution model

- Render the filter bar and a lightweight overview skeleton immediately.
- Load overview cards as one lazy Livewire section. Load growth/revenue, reminders, appointments/heatmap, usage/adoption, and health as separate lazy sections so one slow query does not block the page.
- Avoid one request per card. Each repository should use conditional aggregates and shared bases to return a section DTO in one or a few queries.
- Cache completed section DTOs in Redis for **120 seconds** initially, matching current behavior. Key by schema/version, section, from/to instants, comparison flag, current plan ID, therapist ID, and timezone mode. Example shape: `admin-analytics:v2:{section}:{filter-hash}`. Add 0–20 seconds jitter and a per-key lock/stale-while-revalidate strategy to prevent a filter-click stampede.
- Do not use broad cache flushes. Event listeners/observers may version only affected sections; TTL remains the safety net. Export must use the same service definitions and filters, not duplicate SQL.
- Cap custom ranges (recommended 24 months live); use month buckets beyond 90 days and day buckets at or below 90 days.
- Return top 10 from SQL, never hydrate all therapists. Keep chart payloads numeric/label-only and paginate any future detail drawer.

### Metrics that need snapshots/events rather than live-query claims

Required before trustworthy historical reporting:

- active therapists, paying subscriptions, active trials, plan mix, storage/quota, at-risk users, and inactive trials **as they were on a past date**;
- churn and reactivation by date/cohort;
- exact activation funnel transitions where current rows can be deleted or timestamps were historically absent/backfilled;
- provider-level reminder delivered/undelivered/read rate;
- complete reminder skip outcomes and reason/location attribution;
- durable failed-job counts if failed rows are pruned.

A daily `admin_analytics_daily_snapshots` fact keyed by date + therapist + current plan can hold non-sensitive counts and monetary totals by currency. A separate immutable reminder delivery-event table is preferable to embedding high-volume reminder dimensions in a generic snapshot. This is a Phase 2+ migration, not part of this recon.

The appointment weekday/hour heatmap can remain live while the date-first index performs well. Move it to a daily therapist/timezone/hour aggregate only when plans show unacceptable scans at production cardinality. Audit JSON reason breakdowns should move first.

## 6. Privacy and presentation rules

- Only aggregate counts, percentages, currency totals, and non-clinical operational states appear.
- Therapist names are permitted in top-10/risk/storage lists and link to Admin therapist detail.
- Never show patient names, contact details, identifiers, report filenames, reminder recipients, audit raw JSON, job payloads/exceptions, case titles, diagnoses, notes, body areas, or any clinical content.
- Enforce minimum-cell suppression (recommended: hide or combine slices below 5) for breakdowns that could reveal activity for a very small therapist cohort, especially after plan + therapist/date filtering.
- Tooltips must use plain language: “Sent to WhatsApp provider,” “Recorded final failure,” “Current plan,” and “Recorded status.” Avoid “MRR” unless expanded to “Monthly recurring revenue,” and do not call provider handoff “delivered.”
- Export applies the same privacy rules and authorization as the page. Formula sanitization already used by `ExportAdminAnalyticsAction` should remain.

## 7. Proposed Phase 2 breakdown

Each step below is independently reviewable and shippable. Every step includes repository tests, service/DTO tests, Livewire authorization/filter tests, query-plan evidence on representative data, empty/loading/error states, accessible labels, and export parity where relevant.

### Step 1 — Foundation and overview

- Introduce the normalized filters (7/30/90 days, 12 months, custom, compare, current plan, therapist), shared definitions, cache fingerprint/versioning, and lazy section shell.
- Add repository interfaces and ServiceProvider bindings under the Admin Analytics domain; keep SQL out of Page/Blade.
- Ship defensible cards first: active therapists (clearly “current”), paying subscriptions (current), paid revenue by currency, active trials (current), total/new patients, appointments, reminders handed off, and send success rate (renamed, caveated).
- Add the necessary low-risk date indexes after query-plan review.
- Update the CSV to use identical filters/definitions.

### Step 2 — Growth, funnel, revenue, and subscriptions

- Ship therapist/patient growth, cohort funnel with an as-of date, revenue by currency, effective current plan breakdown, 7/30-day expiries, Whish intent outcomes, and average revenue per paying therapist.
- Keep churn as a clearly marked current approximation or omit it until the snapshot/event migration is approved; do not ship a false historical churn chart.

### Step 3 — Therapist leaderboards and reminders

- Ship linked top-10 lists for patients, appointments, reminder handoffs, cases opened, paying/no-login risk, and defined inactive trials.
- Ship reminder sent/final-failed/recorded-skipped trends and recorded reason breakdowns, with Unknown for legacy dimensions and explicit coverage dates.
- Add the immutable reminder event/delivery ingestion design if true delivery rate is approved.

### Step 4 — Appointments

- Ship volume, clinic/private, recorded completed/cancelled status, and the practice-local weekday/hour heatmap.
- Validate DST/multi-time-zone cases and retain a non-color textual/table alternative for the heatmap.

### Step 5 — Clinical usage and adoption

- Ship portal activation, guardian links, cases/sessions, instrumented report/email/download/export counts, exercise assignments, and adoption percentages.
- Label every partial-history metric with its reliable-since date determined from deployment records; do not infer that date solely from migration filenames.

### Step 6 — Platform health and durable snapshots

- Ship top storage/quota, failed jobs in seven days, last recorded successful backup, and failed/locked/blocked login trends.
- Add scheduled daily snapshots for historical current-state, churn, storage, and durable operational counts. Backfill only where facts are defensible; leave unknowns explicit.

## Phase 2 acceptance gates

Before implementation is considered complete:

1. Product approves definitions for active therapist, patient count (relationships vs unique people), paying, trial inactivity, revenue/refunds, ARPT denominator, adoption denominator, and appointment inclusion statuses.
2. Finance confirms currency presentation; no mixed-currency sum is permitted.
3. Reminder UI says “send success” until provider delivery receipts are persisted.
4. Production query plans and row counts validate every new index/snapshot decision.
5. Date bucketing tests cover Beirut DST and at least one therapist timezone different from the app zone.
6. A final privacy review confirms there are no patient names or clinical/audit payload content in HTML, Livewire state, chart JSON, caches, or CSV.
7. Panel styling follows the project constraint: scoped `<style>` blocks, page-prefixed classes, and raw `@media` / `@container` rules.

## Key evidence inspected

- Existing baseline: `docs/najdi/audits/analytics-surface-audit.md`
- Page/view/style: `app/Filament/Admin/Pages/Analytics.php`, `resources/views/filament/admin/pages/analytics.blade.php`, `public/css/filament/Admin/Pages/analytics.css`
- Admin analytics domain: `app/Domains/Analytics/Admin/**`, including `ExportAdminAnalyticsAction`
- Current bindings/observers: `app/Providers/AnalyticsServiceProvider.php`
- Core facts and indexes: user, therapist, patient, appointment, subscription, payment, Whish, audit, injury, workout/session exercise, guardian, form entry, export, file usage, and failed-job migrations
- Reminder semantics: `AppointmentReminderService`, `AppointmentReminderRepository`, `SendAppointmentReminderJob`, and `AuditLogRepository`
- Portal/report/export/login/backup audit emitters and scheduled backup route

No application code, data, migration, or booking-appointment work was changed during the Phase 1 recon documented above.

## Phase 2 Step 1 — seeded query-plan evidence (2026-10-03)

This section was added during the approved Step 1 implementation. The plans were captured on PostgreSQL 16 against an isolated local testing database inside a transaction that was rolled back. The generated dataset met the requested minimum exactly: **200 therapists, 20,000 patients, 200,000 appointments, and 200,000 audit rows** (plus 20,000 paid payments). `ANALYZE` ran before each plan. No existing application data was changed.

### Gross paid revenue by currency

```text
HashAggregate (actual time=2.654..2.656 rows=2)
  Group Key: upper(currency)
  Memory Usage: 24kB
  -> Bitmap Heap Scan on payments (actual time=0.235..1.691 rows=5010)
       Recheck Cond: paid_at >= now()-30 days AND paid_at < now() AND status='paid'
       -> Bitmap Index Scan on payments_paid_at_currency_subscription_index
            (actual time=0.187..0.188 rows=5010)
Planning Time: 1.242 ms
Execution Time: 2.744 ms
Buffers: shared hit=239
```

Result: the new partial paid-payment index is selected and keeps the 30-day, per-currency aggregate below 3 ms on the seeded volume.

### Reminder sends in the last 30 days

```text
Aggregate (actual time=14.806..14.808 rows=1)
  -> Bitmap Heap Scan on audit_logs (actual time=3.137..12.334 rows=48343)
       Recheck Cond: created_at >= now()-30 days AND created_at < now()
       Filter: action='reminder.sent'
       Rows Removed by Filter: 1667
       -> Bitmap Index Scan on audit_logs_created_at_index
            (actual time=2.789..2.790 rows=50010)
Planning Time: 0.305 ms
Execution Time: 14.911 ms
Buffers: shared hit=2715
```

Result: PostgreSQL chose the pre-existing date-only index for this deliberately low-selectivity seed distribution rather than the new `(action, created_at)` index. The execution is still under 15 ms. Production `EXPLAIN` must decide whether both indexes remain justified once real action cardinality is known.

### Distinct new patients, excluding soft-deleted patient and user rows

```text
Aggregate (actual time=14.739..14.745 rows=1)
  -> Sort distinct input (actual time=13.914..14.254 rows=5010; quicksort 193kB)
       -> Hash Join to non-deleted users (actual time=1.522..13.125 rows=5010)
            -> Seq Scan on users (actual time=0.007..8.612 rows=20200)
            -> Bitmap Heap Scan on patients (actual time=0.304..0.883 rows=5010)
                 -> Bitmap Index Scan on patients_created_at_therapist_id_active_index
                      (actual time=0.274..0.275 rows=5010)
Planning Time: 2.901 ms
Execution Time: 14.992 ms
Buffers: shared hit=401 read=91
```

Result: the new partial patient index is selected. The remaining user scan is small at this seed size; production evidence should determine whether a partial patient-role/user index adds value.

### Therapist profile creation range

```text
Aggregate (actual time=0.065 rows=1)
  -> Seq Scan on therapist_profiles (actual time=0.014..0.058 rows=60)
       Rows Removed by Filter: 140
Planning Time: 0.529 ms
Execution Time: 0.086 ms
Buffers: shared hit=5
```

Result: with only 200 rows, a sequential scan is correctly cheaper than the new `(created_at, user_id)` index. The index is intended for production-scale growth filters; retain it only if the production plan uses it.
