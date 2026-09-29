# Remove Unconfirmed — Phase 2 Summary: Appointment Auto-Complete Flow

Date: 2026-09-29
Branch: `dev` (working tree, uncommitted)

Companion to `remove-unconfirmed-audit.md` (the read-only recon). This document
describes the auto-complete flow **as it now behaves** after the Phase 2 code
changes, and what was removed to get there.

## 1. One-Line Summary

An appointment that passes its end time is closed by a queued job and becomes an
ordinary **Completed** appointment. There is no longer an intermediate
"Unconfirmed" state: the therapist does not need to confirm it, the UI does not
label it differently, and analytics counts it the same as a manual completion.

## 2. The Flow, End to End

### 2.1 Arming the job (unchanged)

`AppointmentService::scheduleAutoClose()` (via `rearmAutoClose()`) runs on
create and on any reschedule of a `Scheduled` appointment:

1. Mint a UUID correlation token (`$jobId`).
2. Resolve the appointment's end instant in the practice timezone
   (`IAppointmentClock::endAt()`).
3. Dispatch `CloseAppointmentAtEndTimeJob` delayed until that instant. A
   backdated appointment dispatches with no delay.
4. Persist the token to `appointment_schedules.close_job_id`.

Supersession is token-based: a reschedule/cancel/missed rewrites or nulls
`close_job_id`, so a stale job exits silently when it eventually runs.

### 2.2 The job fires

`CloseAppointmentAtEndTimeJob` (1 try, 30s timeout) delegates to
`CloseAppointmentAtEndTimeAction::execute()`, which bails out unless all three
guards pass:

- the appointment still exists,
- its status is still `Scheduled`,
- its `close_job_id` still matches the job's token.

On success it clears `close_job_id`, then calls
`AppointmentRepository::updateStatus($id, Completed, System)` and invalidates
pending reminders.

Failure is acceptable by design: the row simply stays `Scheduled` and the
therapist completes it by hand.

### 2.3 What `updateStatus()` now writes — the key change

**Before:** wrote `status = completed` **and**
`appointment_schedules.status_source = system` on the current row, plus a
status event.

**Now:** writes only `status = completed` on the current row, plus the status
event. The event still carries `source = system`, so
`appointment_status_events` remains a full audit trail of who/what drove each
transition.

The current row therefore no longer records *who* completed it. That was the
single fact the whole Unconfirmed mechanic was built on.

### 2.4 What the therapist sees

`AppointmentSchedule::displayStatusValue()` / `displayStatusLabel()` now return
the plain status and label. `isUnconfirmed()` is deleted.

Every surface that already deferred to those helpers therefore shows
**Completed** with no further change: the calendar event class, the shared
appointment detail modal, the dashboard "today" badge, the day/week/month print
badges, and the patient appointments chain.

### 2.5 Completing manually

`AppointmentService::complete()` lost its special branch. Previously, calling
complete on a completed+system row "confirmed" it by rewriting the source to
`therapist`. Now `complete()` runs the ordinary transition guard for every
appointment, so completing an already-completed appointment is rejected the
same way regardless of how it was completed.

## 3. Analytics Consequences

| Metric | Before | Now |
| --- | --- | --- |
| `getStatCards()` → `sessions_completed` | completed **and** source = therapist | all completed rows |
| `getAppointmentsByStatus()` | `completed` (therapist only), `unconfirmed`, `missed`, `cancelled` | `completed` (all), `missed`, `cancelled` |
| `getNoShowBySlot()` → `attended` | completed **and** source = therapist | all completed rows |
| No-show denominator | `missed + therapist-confirmed attended` | `missed + all completed` |

Auto-closed sessions now count as attended, which raises the no-show
denominator and makes the sample threshold easier to reach.

### Copy changes that followed

- Stat card, PDF export and `SummarySheet`: "Sessions confirmed" → **"Sessions completed"**.
- Stat card tip: "Appointments added in this period" → "Completed appointments in this period".
- Key insight sentences: "confirmed sessions are up/down/level" → "completed sessions…".
- Attendance heatmap: "Not enough confirmed appointments to calculate" →
  "Not enough completed or missed appointments to calculate"; cell titles and
  aria-labels now say "completed or missed".

The Excel `AppointmentsSheet` needed no column change — it already exported only
Completed/Missed/Cancelled, and now receives the correct all-completed figure.

## 4. Removed Entirely

- `AppointmentSchedule::isUnconfirmed()`, plus `status_source` from `$fillable` and `$casts`.
- `AppointmentRepository::hasTherapistConfirmedCompletion()`.
- Current-row `status_source` writes in `updateStatus()` and `recordInitialStatus()`.
- `Analysis::$showConfirmationNote`, `dismissConfirmationNote()`, `resolveShowConfirmationNote()`.
- The "Appointments now need confirming" note block in `analysis.blade.php`.
- `analytics_confirmation_note_dismissed_at` from `TherapistProfile` `$fillable`/`$casts`.
- All `unconfirmed` CSS: appointments, fullcalendar, dashboard, analytics legend,
  patient chain, and day/week print stylesheets.

A grep across `app/`, `resources/`, `database/` (excluding migrations) and
`public/css` for `status_source`, `isUnconfirmed`, `unconfirmed`,
`hasTherapistConfirmedCompletion` and `analytics_confirmation_note` now returns
nothing.

## 5. Kept Deliberately

- **`AppointmentStatusSource`** — still used by `AppointmentStatusEvent`,
  `AppointmentStatusEventRepository`, `AppointmentService`,
  `CloseAppointmentAtEndTimeAction` and `AppointmentRepository::updateStatus()`
  for event history. The enum docblock was trimmed to drop the Unconfirmed
  sentence.
- **`appointment_status_events.source`** — the audit trail of therapist vs
  system transitions survives intact.

## 6. Schema State — Outstanding

This landed as **Option A** from the audit: the code no longer reads or writes
the current-row column, but the column is still there.

- `appointment_schedules.status_source` still exists (`string(20)`, default
  `'system'`). Inserts are unaffected because of the default; the value is now
  dead data.
- `therapist_profiles.analytics_confirmation_note_dismissed_at` still exists and
  is now unused.
- The already-run 2026-09-27 migrations were **not** edited, as the audit
  required.

The audit's recommendation was Option B (a new cleanup migration dropping both
columns). That migration has **not** been written. It remains the follow-up.

## 7. Test State

Updated: `AnalyticsBlockEBehaviourTest`, `AnalyticsNewMetricsTest`,
`AnalysisFeatureGatingTest`, `SpreadsheetFormulaInjectionExportTest`,
`AnalyticsRepositoryTest`, `AppointmentStatusEventsTest`,
`AppointmentRepositoryTest`, `AppointmentServiceTest`.

**Known cleanup debt:** several of these still pass `'status_source' => …` in
their fixtures. Because the attribute was removed from `$fillable`, mass
assignment now silently drops it and the row falls back to the column default.
The assertions are still correct — nothing reads the column — but the fixture
lines are dead and misleading, and they should be stripped (necessarily so
before any Option B migration drops the column).
