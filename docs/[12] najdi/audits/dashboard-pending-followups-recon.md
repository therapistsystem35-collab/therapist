# Therapist Dashboard Pending Follow-Ups — Phase 1 Recon

Date: 2026-07-22  
Scope: read-only investigation for PRD §4.1. No application code or tests were changed or run.

## Executive summary / stop-gate recommendations

The canonical clinical session record is `workout_sessions`, not an appointment or a
session document. A workout session belongs directly to an injury through
`workout_sessions.injury_id`; its clinical date is `workout_sessions.session_date`.

Recommended Phase 2 behavior, subject to approval:

1. Open means `injuries.status IN ('active', 'on_hold')`; `closed` is closed.
2. Evaluate at **open-case grain**, returning the patient plus the qualifying case. A
   recent session on case A should not hide overdue open case B, and this gives an
   unambiguous case-detail link. Multiple overdue open cases may produce multiple rows
   for one patient.
3. “More than 30 days” is strict: `last_session_date < today - 30 days`. A session exactly
   30 days ago is not overdue. The title's “30+” conflicts slightly with the confirmed
   wording; the confirmed wording should control.
4. **Include cases that never had a session** and render “Never.” `MAX(session_date) IS
   NULL` is infinitely overdue under the confirmed wording. This makes a newly opened
   no-session case appear immediately; explicit approval is requested below. A grace
   period based on `injury_date` would be a different rule.
5. Use one bounded SQL query (`LIMIT 6`: five display rows plus a `hasMore` sentinel), a
   `NOT EXISTS` recent-session predicate, and a correlated/lateral `MAX` for display and
   ordering. Do not filter hydrated candidates in PHP or query sessions per row.
6. Keep the bounded list uncached initially. It follows existing live dashboard-list
   behavior and avoids invalidation across session and injury mutations.
7. Show five. There is no full view with identical semantics, so do not add a misleading
   “View all” link. The similar Analytics table must first be consolidated onto this rule.
8. A dashboard read is not audit-worthy. Add no audit event.

## 1. Case and session data model

### Injury status

`injuries.status` is a nullable string, not an enum/database enum
(`database/migrations/2026_04_29_000013_create_injuries_table.php`). `InjuryService`
accepts exactly `active`, `on_hold`, and `closed`. The running PostgreSQL database also
contains exactly those three distinct values.

The current physio definition of open is authoritative here:
`PatientRepository::OPEN_INJURY_STATUSES` is `['active', 'on_hold']`, used by physio list
filtering and the dashboard Open cases count
(`app/Domains/Patients/Repositories/PatientRepository.php:34-35,264-298`). Thus:

- Open: `active`, `on_hold`
- Closed: `closed`
- `NULL`/unknown legacy value: not open

There is semantic drift elsewhere: `Patient::is_active` and parts of Analytics use only
`active`. They should not redefine this dashboard rule.

### Exact last-session path

```text
patients.user_id
  -> injuries.user_id (also injuries.therapist_id = patients.therapist_id)
  -> injuries.id
  -> workout_sessions.injury_id
  -> MAX(workout_sessions.session_date)
```

- `Patient::injuries()` joins on `user_id` and adds therapist scoping
  (`app/Domains/Patients/Models/Patient.php:128-137`).
- `Injury::workoutSessions()` is a direct `hasMany`
  (`app/Domains/Injuries/Models/Injury.php:81-84`).
- `WorkoutSession` has required `injury_id`, `therapist_id`, and `session_date`, with the
  latter cast to `date` (`app/Domains/Sessions/Models/WorkoutSession.php:24-49`).

`appointment_schedules.workout_session_id` is nullable and linked only by an explicit
operation after appointment completion. Completed appointments are not guaranteed to
represent workout sessions, and workout sessions need not have appointments. A
`session_document` only has upload timestamps; those are not clinical session dates.

The Appointments detail page independently uses the same clinical interpretation: its
last-session lookup queries `WorkoutSession` through injury `user_id`, ordered by
`session_date` then `id` (`app/Filament/Physio/Pages/Appointments.php:1319-1329`).

### Never-session edge case

There is no sentinel date; `MAX(session_date)` is `NULL`. Recommendation: include and
label “Never.” This prevents an untreated open case from disappearing permanently. The
tradeoff is immediate visibility for a brand-new case; this is flagged for confirmation.

### Therapist scoping

All ownership boundaries should be explicit:

```text
patients.therapist_id = :logged_in_user_id
injuries.therapist_id = :logged_in_user_id
workout_sessions.therapist_id = :logged_in_user_id
```

The first is the roster boundary. The second preserves `Patient::injuries()` semantics
for people linked to multiple therapists. The third is defense in depth. A manual join on
`user_id` alone is unsafe. Existing coverage lives in
`tests/Unit/Domains/Patients/PatientInjuriesTherapistScopingTest.php`.

## 2. Existing dashboard architecture

### Current component and Blade structure

`app/Filament/Physio/Pages/Dashboard.php` is a Filament page using magic Livewire computed
property getters. Each getter resolves a bound interface from the container.

- `getRecentPatientsProperty()` calls
  `IPatientRepository::recentForTherapist($id, 5)`. The repository scopes by therapist,
  eager-loads `user`, orders by newest patient ID, and applies SQL `LIMIT 5`.
- `getOpenCaseCountProperty()` calls
  `IPhysioPatientListService::countOpenCasesForTherapist()`. There is **no current
  `getActivePatientCountProperty()`**; older project-flow prose and a dashboard assertion
  saying “Active patients” are stale relative to the Blade's “Open cases.”
- `getTodayAppointmentCountProperty()`, `getRemainingWeekCountProperty()`, and
  `getMissedWeekCountProperty()` call cached appointment repository counts.
- `getTodayScheduleProperty()` calls live `IAppointmentRepository::getForDate()`.
- `getTodaySchedulePreviewProperty()` applies in-memory `take(5)` to the full day;
  `getTodayScheduleHasMoreProperty()` checks `count() > 5`.
- `getRecentPatientsHasMoreProperty()` is merely `recentPatients->isNotEmpty()`, so “View
  all patients” appears for any non-empty preview, not only when more than five exist.

The dashboard is one Blade file,
`resources/views/filament/physio/pages/dashboard.blade.php`; it has no list partials.
Phase 2 should follow the computed-property convention but need not invent a partial.

### Caching

The “30-second dashboard cache” applies only to appointment count properties
(`Dashboard.php:73-143`). Open/closed case counts are cached inside `PatientRepository`
for **60 seconds** (`ACTIVE_COUNT_TTL_SECONDS`) and explicitly invalidated by mutations.
Recent Patients and Today's Schedule are uncached live list queries.

Recommendation: leave pending follow-ups uncached and bounded to six rows. This provides
immediate correctness after session create/update/delete and case status changes. If
production measurement later warrants caching, use a repository-owned per-therapist key,
a short TTL, and invalidation from both `InjuryService` and `SessionService`; do not
long-cache decrypted hydrated models.

### Caps and full-view links

- Recent Patients: SQL `LIMIT 5`; footer links to `PatientsList`; footer appears whenever
  any row exists.
- Today's Schedule: full-day query then `take(5)`; footer links to `Appointments` only
  when there are more than five.

For pending follow-ups, query six, display five, and infer `hasMore` from row six without
a count query. The generic Patients page cannot filter by session recency, so it is not a
truthful full view.

Analytics has a similar “Inactive patients” table, but its repository currently:

- uses completed `appointment_schedules.date`, not `workout_sessions.session_date`;
- treats only `active` as open;
- substitutes `patients.created_at` when no completed appointment exists;
- hydrates all candidates and filters/sorts in PHP; and
- caches the result for 300 seconds.

See `app/Domains/Analytics/Repositories/AnalyticsRepository.php:21-28,547-619`. It cannot
be reused or linked as-is. Consolidating it onto a canonical follow-up query is sensible
future work but broader than this scoped dashboard task.

## 3. Query and performance recommendation

### Single-query shape

Use an open-injury query joined to the therapist's patient roster:

```sql
SELECT p.*, i.id AS pending_case_id, i.title AS pending_case_title,
       (SELECT MAX(ws.session_date)
          FROM workout_sessions ws
         WHERE ws.injury_id = i.id
           AND ws.therapist_id = :therapist_id) AS last_session_date
FROM patients p
JOIN injuries i
  ON i.user_id = p.user_id
 AND i.therapist_id = p.therapist_id
WHERE p.therapist_id = :therapist_id
  AND p.deleted_at IS NULL
  AND i.status IN ('active', 'on_hold')
  AND NOT EXISTS (
      SELECT 1 FROM workout_sessions recent_ws
       WHERE recent_ws.injury_id = i.id
         AND recent_ws.therapist_id = :therapist_id
         AND recent_ws.session_date >= :cutoff
  )
ORDER BY last_session_date ASC NULLS FIRST, i.id ASC
LIMIT 6;
```

`NOT EXISTS` naturally includes never-session cases and is cheaper than aggregating all
sessions just to qualify rows. The `MAX` is for label/order. Join user display fields in
the query or eager-load users in one additional constant query; never lazy-load user,
injuries, or sessions per row.

Define the threshold once in the domain/repository layer, e.g.
`PENDING_FOLLOW_UP_DAYS = 30`. Blade and `Dashboard.php` should not calculate it. An
explicit cutoff argument internally is useful for deterministic tests.

### Existing indexes

Migrations and live `php artisan db:table` output from PostgreSQL were checked:

- `patients`: `idx_patients_therapist_id (therapist_id)` and unique
  `(user_id, therapist_id)`.
- `injuries`: `idx_injuries_user_status (user_id, status)` and
  `(user_id, therapist_id)`.
- `workout_sessions`: `(injury_id, session_date)` and
  `(therapist_id, session_date)`.

These are sufficient for the proposed patient-scoped bounded query at the expected
low-thousands-per-therapist scale. `(injury_id, session_date)` supports both the existence
check and max-date lookup. No Phase 2 index migration is recommended without an
`EXPLAIN (ANALYZE, BUFFERS)` showing a need.

At materially larger scale, consider a partial index such as
`(therapist_id, user_id, id) WHERE status IN ('active','on_hold')`; adding it now is
premature. N+1 is avoided by the query above; it would arise only from looping through
patients/cases and calling `workoutSessions()->max()` or lazy relations.

## 4. UI and navigation conventions

Recent Patient rows are not whole-row links. Each has a “View details” action to
`PatientProfile::getUrl()` with encrypted `patient_id`
(`resources/views/filament/physio/pages/dashboard.blade.php:123-159`). Schedule rows are
not clickable.

The Cases table's direct-detail convention uses both encrypted `patient_id` and `case_id`
for `PatientCaseDetail` (`resources/views/filament/physio/patients/cases/index.blade.php`).
`PatientCaseDetail::mount()` decrypts both, verifies patient ownership, and verifies that
the case belongs to the patient before loading it
(`app/Filament/Physio/Patients/Pages/PatientCaseDetail.php:139-174`).

Recommendation: give each pending row an explicit “View case” action using
`PatientCaseDetail::getUrl()` and `EncryptedId::encode()` for both IDs. This matches the
dashboard action-link pattern and lands on the relevant case. A whole-row link is not a
current convention and complicates accessibility/nested controls.

Dashboard styles use `physio-dashboard__...` page-scoped BEM classes. Responsive rules
are in `public/css/filament/Physio/Pages/dashboard.css`, loaded from
`resources/views/filament/physio/styles.blade.php`, and use raw `@media`/`@container`
queries. No responsive Tailwind prefixes are used. Although the task text mentions a
scoped `<style>` block, the exact current dashboard convention is its scoped CSS asset;
Phase 2 should extend that asset.

## 5. Architecture and audit implications

- Add the contract to `IPatientRepository` and implement it in `PatientRepository`, or
  use an equivalently bound dedicated read repository if a typed DTO warrants it. The
  existing `PatientServiceProvider` already binds `IPatientRepository` to the concrete.
- Prefer a typed DTO/read model with patient ID/name/initials, case ID/title, and nullable
  last-session date rather than ad-hoc attributes on a Patient.
- Keep status/threshold/query logic outside Livewire and Blade. The page supplies the
  authenticated therapist ID and exposes preview/has-more presentation properties.
- Existing dashboard reads call repository/service interfaces directly; no Action is
  needed solely for ceremony because there is no mutation.
- Do not add audit logging for rendering this read-only operational list.

## 6. Stop-gate decisions requested

Please explicitly approve or change:

1. **Never session:** include immediately and display “Never” (recommended), or define a
   grace rule such as waiting 30 days from `injury_date`.
2. **Grain:** one row per overdue open case (recommended), including multiple rows for a
   patient with multiple overdue cases; or one patient row using the newest session
   across every case.
3. **Boundary:** strict more-than-30-days (recommended), not inclusive day 30.
4. **Caching:** uncached bounded query (recommended).
5. **Full view:** no “View all” until a semantically identical full view exists
   (recommended); Analytics consolidation remains separate scope.

Phase 2 has not started.
