# Phase 1 Recon — Same-Day Reschedule Reminder Suppression

> **Historical — superseded:** This audit describes an earlier appointment/subscription reminder state (template variable counts, send timing, and resend suppression may differ from today). For the current integrated behavior, see [`reminder-flow-final-verification.md`](./reminder-flow-final-verification.md) (2026-09-11).

**Date:** 2026-09-11  
**Scope:** Read-only code recon; no implementation changes

## Finding summary

There is one runtime call site of `AppointmentReminderService::resetAndReconcileAfterStartChange()`.
It is reached from the shared appointment update service used by both the calendar drag/resize flow
and the appointment edit form. The update service has the previous date and reminder state in memory,
but the reminder method is called only after the database update and accepts only an appointment ID.

Today the method always calls `resetState()`, which clears both `reminder_job_id` and
`reminder_sent_at`, then re-arms a scheduled appointment. `arm()` therefore no longer sees the
previously sent state. Same-day and cross-day changes are currently treated identically.

The natural Phase 2 decision point is the existing `AppointmentService::update()` orchestration,
where the old date, new date, whether the start changed, whether the patient changed, and the
pre-update `reminder_sent_at` state are all available. The audit event is useful evidence and already
contains the old/new date, but it should not be read back from the audit table to drive reminder
eligibility.

## Call-site inventory

### Runtime caller

| Call site | How reached | Previous date available? | Current behavior |
|---|---|---:|---|
| [`AppointmentService.php:240-245`](/home/user/myproject/app/Domains/Appointments/Services/AppointmentService.php:240) | `AppointmentService::update()` calls the reminder service when `$patientChanged` **or** the combined date/time start key changes | Yes, as `$originalDate` captured at [`:133-135`](/home/user/myproject/app/Domains/Appointments/Services/AppointmentService.php:133), and the updated date is on `$updated` | Calls reset by ID after persistence; no old-date or pre-reset sent-state context is passed |

The interface declaration at [`IAppointmentReminderService.php:20-23`](/home/user/myproject/app/Domains/Appointments/Interface/Services/IAppointmentReminderService.php:20)
is not another runtime caller. The implementation is [`AppointmentReminderService.php:168-179`](/home/user/myproject/app/Domains/Appointments/Services/AppointmentReminderService.php:168).

### Upstream appointment flows

- Calendar drag/drop (`rescheduleFromCalendar`) and resize both use
  [`persistCalendarReschedule()` at `Appointments.php:887-926`](/home/user/myproject/app/Filament/Physio/Pages/Appointments.php:887),
  which delegates to `RescheduleAppointmentAction`, then `AppointmentService::update()`.
- The appointment edit form delegates to the same action at
  [`Appointments.php:1503-1521`](/home/user/myproject/app/Filament/Physio/Pages/Appointments.php:1503).
- `RescheduleAppointmentAction::execute()` is only a delegation wrapper at
  [`RescheduleAppointmentAction.php:27-32`](/home/user/myproject/app/Domains/Appointments/Actions/RescheduleAppointmentAction.php:27).

The repository applies the new values at [`AppointmentRepository.php:198-209`](/home/user/myproject/app/Domains/Appointments/Repositories/AppointmentRepository.php:198).
The old model instance is therefore no longer a reliable source after that call. In the current
service, `$originalDate`, `$originalTime`, `$originalStart`, and the original patient values are
captured before persistence. The pre-update reminder state is also available on `$appointment`
before the update, but is not currently copied into a local decision value.

## Exact datetime audit trail

The audit entry is written in `AppointmentService::update()` immediately after the repository
update, before status resolution and before the reminder reset call:

[`AppointmentService.php:205-220`](/home/user/myproject/app/Domains/Appointments/Services/AppointmentService.php:205)

```text
action:     appointment.datetime.changed
target:     updated AppointmentSchedule model
old_values: { date: original YYYY-MM-DD, time: original HH:MM:SS }
new_values: { date: updated YYYY-MM-DD,  time: updated HH:MM:SS }
```

The time is normalized for audit with `substr(..., 0, 8)` by
[`auditTimeValue()` at `AppointmentService.php:533-536`](/home/user/myproject/app/Domains/Appointments/Services/AppointmentService.php:533).
The audit service persists the arrays as `old_values` and `new_values` at
[`AuditLogService.php:27-35`](/home/user/myproject/app/Domains/System_Loggings/Services/AuditLogService.php:27).

The repository test confirms the exact cross-day shape:

```text
action:     appointment.datetime.changed
old_values: { date: 2026-07-25, time: 14:30:00 }
new_values: { date: 2026-07-26, time: 16:00:00 }
```

See [`AppointmentReminderTest.php:464-488`](/home/user/myproject/tests/Feature/Domains/Appointments/AppointmentReminderTest.php:464).
The unit coverage likewise asserts the same payload shape at
[`AppointmentServiceTest.php:1403-1421`](/home/user/myproject/tests/Unit/Domains/Appointments/Services/AppointmentServiceTest.php:1403).

This payload is sufficient to classify a same-day change (`old_values.date === new_values.date`)
versus a cross-day change, but the current reminder behavior does not branch on that distinction.
The production audit case supplied for appointment 296 is the same-day example: 2026-09-11
17:00 → 16:30. The event should contain the same date in both values, while the current reset path
still clears the sent marker and re-arms. A cross-day event, such as the tested 2026-07-25 →
2026-07-26 example, follows that same reset/re-arm path today.

## Reminder reset and arming behavior

`resetAndReconcileAfterStartChange()` currently does the following:

1. [`AppointmentReminderRepository::resetState()` at `:50-58`](/home/user/myproject/app/Domains/Appointments/Repositories/AppointmentReminderRepository.php:50)
   sets `reminder_job_id = null` and `reminder_sent_at = null`.
2. It reloads the appointment with therapist/profile, patient, and location relationships.
3. If the appointment is `Scheduled`, it calls `arm($appointment, 'reschedule', $actorId)`.

`arm()` first returns when `reminder_sent_at` is non-null at
[`AppointmentReminderService.php:102-104`](/home/user/myproject/app/Domains/Appointments/Services/AppointmentReminderService.php:102).
That guard is defeated by `resetState()` on the current reschedule path.

Both relevant fixed-time branches are reachable through this call chain:

```text
resetAndReconcileAfterStartChange()
  → arm(..., 'reschedule')
    → armFixedTime() when therapist profile reminder_mode is FixedTime
```

The dispatch into `armFixedTime()` is at [`AppointmentReminderService.php:106-110`](/home/user/myproject/app/Domains/Appointments/Services/AppointmentReminderService.php:106).
Its immediate fallback branch is [`:442-491`](/home/user/myproject/app/Domains/Appointments/Services/AppointmentReminderService.php:442):
it creates a new job token, dispatches `SendAppointmentReminderJob`, and writes
`reminder.armed_immediate_fixed_time_fallback`. Consequently, a suppression decision made only
around the ordinary relative-mode `arm()` scheduling logic would be incomplete; the decision must
prevent the reset/re-arm sequence before either fixed-time scheduling or fallback can occur.

For comparison, fixed-time batch queueing at [`AppointmentReminderService.php:192-230`](/home/user/myproject/app/Domains/Appointments/Services/AppointmentReminderService.php:192)
has its own `reminder_sent_at` guard, but it is not called by
`resetAndReconcileAfterStartChange()`.

## Recommended capture point

Capture the prior start date and prior sent-state in `AppointmentService::update()` before
`AppointmentRepository::update()` at [`:175`](/home/user/myproject/app/Domains/Appointments/Services/AppointmentService.php:175).
The decision context should distinguish at least:

- previous date;
- new date;
- whether the start key changed;
- whether a patient/guest identity changed; and
- whether `reminder_sent_at` was non-null before the update.

The same-day suppression should apply only to a genuine start change where the prior reminder was
already sent and the old/new calendar dates match. A patient reassignment must continue to reset and
reconcile even when the appointment date is unchanged; the current condition intentionally combines
patient changes with start changes at [`:240`](/home/user/myproject/app/Domains/Appointments/Services/AppointmentService.php:240).

The existing datetime audit construction at [`:205-219`](/home/user/myproject/app/Domains/Appointments/Services/AppointmentService.php:205)
is the natural place to verify and record the old/new date comparison, but it is after persistence.
It can share the already captured values with the reminder decision. A separate audit-table lookup or
model observer is not indicated by this recon.

## Timezone source

There is no therapist-specific timezone field or resolver in the reminder flow found here. The
application timezone is hard-coded/configured as `Asia/Beirut` in
[`config/app.php:88-95`](/home/user/myproject/config/app.php:88), and the reminder service consistently
uses `config('app.timezone')`:

- `now(config('app.timezone'))` at [`AppointmentReminderService.php:106`](/home/user/myproject/app/Domains/Appointments/Services/AppointmentReminderService.php:106);
- appointment `date + time` parsed in that timezone by [`startAt()` at `:509-515`](/home/user/myproject/app/Domains/Appointments/Services/AppointmentReminderService.php:509);
- fixed-time “today” and cutoff comparisons at [`:402-433`](/home/user/myproject/app/Domains/Appointments/Services/AppointmentReminderService.php:402).

The appointment date is a date-only cast and the time is stored separately
([`AppointmentSchedule.php:51-60`](/home/user/myproject/app/Domains/Appointments/Models/AppointmentSchedule.php:51)).
Therefore Phase 2 should compare the stored date values as calendar dates under the same application
timezone convention used by `startAt()`/`now()`, not derive a UTC date from a timestamp.

## Other reset/reconciliation paths that must remain untouched

`resetState()` has one application call from the reschedule method; there are no other direct callers
in the application code. The other reminder lifecycle paths have different semantics:

| Path | Location | Semantics | Phase 2 treatment |
|---|---|---|---|
| `reconcileAfterRestore()` | [`AppointmentReminderService.php:181-190`](/home/user/myproject/app/Domains/Appointments/Services/AppointmentReminderService.php:181) | Re-arms after confirm/restore without clearing `reminder_sent_at` | Leave untouched; restoring a terminal appointment is new eligibility, and the existing sent guard remains meaningful |
| `confirm()` | [`AppointmentService.php:310-319`](/home/user/myproject/app/Domains/Appointments/Services/AppointmentService.php:310) | Status transition to Scheduled, then restore reconciliation | Leave untouched |
| `revertToScheduled()` | [`AppointmentService.php:369-391`](/home/user/myproject/app/Domains/Appointments/Services/AppointmentService.php:369) | Reopens a terminal appointment, then restore reconciliation | Leave untouched |
| `invalidate()` | [`AppointmentReminderService.php:163-166`](/home/user/myproject/app/Domains/Appointments/Services/AppointmentReminderService.php:163) | Clears only the job token on complete/cancel/missed/delete and settings rearm | Leave untouched |
| `RearmTherapistUpcomingRemindersAction` | [`RearmTherapistUpcomingRemindersAction.php:20-50`](/home/user/myproject/app/Domains/Appointments/Actions/RearmTherapistUpcomingRemindersAction.php:20) | Invalidates unsent upcoming jobs, then arms eligible unsent rows | Leave untouched; its query already restricts to `whereNull(reminder_sent_at)` |
| Fixed-time daily batch | [`SendFixedTimeAppointmentRemindersCommand.php:65-75`](/home/user/myproject/app/Console/Commands/SendFixedTimeAppointmentRemindersCommand.php:65) | Queues unsent appointments in the batch window | Leave untouched |

The completion/cancel/no-show invalidations are at
[`AppointmentService.php:321-360`](/home/user/myproject/app/Domains/Appointments/Services/AppointmentService.php:321).
They do not clear `reminder_sent_at`, which is appropriate because they are not creating a new
reminder eligibility window.

## Appointment 298 exclusion

The guest-to-patient conversion is a patient identity update, not a status transition or a distinct
datetime-reschedule path. In the edit form, patient selection sets `updatePatient: true` at
[`Appointments.php:1506-1518`](/home/user/myproject/app/Filament/Physio/Pages/Appointments.php:1506).
`AppointmentService::update()` detects that independently as `$patientChanged` at
[`AppointmentService.php:156-169`](/home/user/myproject/app/Domains/Appointments/Services/AppointmentService.php:156),
logs `appointment.patient.changed` at [`:187-203`](/home/user/myproject/app/Domains/Appointments/Services/AppointmentService.php:187),
and includes it in the reset condition at [`:240-245`](/home/user/myproject/app/Domains/Appointments/Services/AppointmentService.php:240).

Thus appointment 298 can exercise the same *method* through the patient-change branch even when its
date/time is unchanged, but it is not a same-day datetime suppression case. Phase 2 must preserve
the reset/re-arm behavior for this branch.

## Open questions for Phase 2

1. Does the desired rule suppress only a same-day start change after a successfully sent reminder,
   or also preserve an already queued unsent job when the time is nudged? The stated objective
   explicitly covers “reminder was already sent”; queued-but-unsent behavior needs an explicit policy.
2. When a same-day time nudge and patient reassignment occur in one update, should patient change
   always win and re-arm? This recon recommends yes, to preserve the existing new-recipient behavior.
3. Should a same-day change that moves the appointment to an already-past time retain the sent state,
   or should the existing status/reconciliation rules invalidate it? This affects the ordering of
   status resolution versus suppression.
4. Is `config('app.timezone')` permanently the business timezone, or is a therapist-specific timezone
   planned? A per-therapist timezone would materially change the date comparison contract.
5. Should Phase 2 add an explicit suppression audit action (for example, including old/new dates and
   the prior sent timestamp), or is the existing `appointment.datetime.changed` event sufficient for
   operational visibility?

## Stop gate

Phase 1 recon is complete. No code was changed. Stop here for review before Phase 2 scoping.
