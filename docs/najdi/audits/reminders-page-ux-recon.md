# Reminders page UX fixes: Phase 1 recon

Date: 2026-11-14. Branch: dev. Read-only. No code or data was changed.
Data source: the local dev database `therapist` only (read-only transactions through psql in `myproject-postgres-1`). Production and staging were not touched.

## Summary

1. The Reem Azar and Sami Tannous rows are seed data from `WhatsAppReminderDemoSeeder`, not a reschedule. There is no early-send bug behind them. Section 4 of the task (reschedule fix) is not triggered.
2. The expected send time has one source of truth, `AppointmentReminderSendInstantResolver::resolve()`. The planned time is not stored in any column. It lives only in the delayed Redis job and in an audit entry, so the page has to compute it.
3. Upcoming is driven by appointments (today and tomorrow only). History is driven by reminder rows filtered on the reminder's `occurred_at`, with no check on the appointment date. That is why future appointments appear in History.
4. Local dev has 18 future appointments for its one therapist. Real volume cannot be measured from here. A realistic busy therapist is in the low hundreds, so Upcoming needs pagination.
5. The modal has one Livewire action, `loadDetails`, scoped by therapist id, policy and the plan gate. It only works for rows that have a reminder message, which is a gap for the new "every row has Details" rule.

Five decisions are needed before Phase 2. They are listed at the end.

## 1. Reem Azar and Sami Tannous

### Verdict

Seed data. Both rows were written by `database/seeders/Local/WhatsAppReminderDemoSeeder.php` on 2026-11-04 at 12:26:54. No reminder was ever armed or sent for these appointments, and neither appointment was rescheduled.

### The rows

`appointment_reminder_messages` (trimmed to the relevant columns):

| id | appt id | patient | appt date / time | status | job_id | wamid | occurred_at | sent_at | delivered_at | read_at | created_at |
|---|---|---|---|---|---|---|---|---|---|---|---|
| 1 | 445 | Sami Tannous | 2026-11-29 14:15 | read | demo-whatsapp-reminders | wamid.DEMOFB… | 2026-11-04 10:26:54 | 10:26:57 | 10:27:03 | 10:40:54 | 2026-11-04 12:26:54 |
| 2 | 450 | Reem Azar | 2026-11-29 14:15 | delivered | demo-whatsapp-reminders | wamid.DEMOSQ… | 2026-11-04 07:26:54 | 07:26:57 | 07:27:03 | null | 2026-11-04 12:26:54 |

The same two patients each have a second demo row for their Nov 22 13:00 appointments (ids 7 and 8, appointments 449 and 444, statuses `failed` 131049 and `delayed`).

The appointments:

| id | patient_id | date | time | status | reminder_job_id | reminder_sent_at | created_at | updated_at |
|---|---|---|---|---|---|---|---|---|
| 445 | 65 | 2026-11-29 | 14:15 | scheduled | null | null | 2026-11-28 09:00 | 2026-11-28 09:00 |
| 450 | 66 | 2026-11-29 | 14:15 | scheduled | null | null | 2026-11-28 09:00 | 2026-11-28 09:00 |

### Evidence that it is seed data

- `job_id = 'demo-whatsapp-reminders'` is the seeder's constant (`WhatsAppReminderDemoSeeder.php:35`), and the wamid starts with `wamid.DEMO` (line 116).
- Every one of the 14 rows in the table has `created_at = 2026-11-04 12:26:54`. 11 carry the demo job id and the other 3 are the seeder's `demo:` backfill rows. There is no real reminder row in local dev.
- The seeder picks the therapist's 14 latest-dated appointments (`orderByDesc('date')->limit(14)`, lines 47-52) and stamps each scenario at "now minus N hours" (line 82), not at start minus 24h. Scenario 0 is `read` at 2 hours ago and scenario 1 is `delivered` at 5 hours ago. 12:26:54 minus 2h is 10:26:54 (Sami, Read) and minus 5h is 07:26:54 (Reem, Delivered). That matches the page exactly.
- Neither appointment has `reminder_sent_at` or `reminder_job_id`. The real send path sets `reminder_sent_at` when it sends.
- The appointments themselves are seeded: their `created_at` is in the future (Nov 28).

### Audit history

`audit_logs` has zero rows for appointments 444, 445, 449 and 450 (`entity_type = App\Domains\Appointments\Models\AppointmentSchedule`). There is no `appointment.datetime.changed`, no `reminder.armed` and no `reminder.sent`. A real reschedule writes `appointment.datetime.changed` with the old and new date and time (`AppointmentService.php:211-226`).

### The code path that picks which row to show

- History: `TherapistReminderReadRepository::visible()` (lines 152-179) keeps the latest row per send window, where a window is `(appointment_schedule_id, appointment_date)`. The table reads date, time and location from the row's snapshot columns and never joins to the appointment.
- Upcoming: `latestForAppointments()` (repo lines 99-122) takes the newest visible row per appointment. `TherapistUpcomingRemindersService::state()` (lines 165-169) accepts it only when `reminder_sent_at` is set, or when the row's `appointment_date` equals the appointment's current date and it is not a not-sent row that a re-arm replaced.

The demo rows pass that rule because the seeder snapshots the appointment's current date. So the page shows them faithfully. The data is unrealistic, the selection logic is not at fault.

### Is a new reminder armed?

Not applicable, there was no reschedule. Nothing is armed for 445 or 450 (`reminder_job_id` is null), and these seeded appointments were never passed through `arm()`.

### How a real reschedule behaves (for reference)

`AppointmentReminderService::resetAndReconcileAfterStartChange()` (lines 184-250):

- If a reminder was already sent and the new start is in the same window (relative mode: same calendar date in the practice zone; fixed-time mode: same batch), it audits `reminder.resend_suppressed_same_window` and keeps the sent state. No second reminder goes out.
- Otherwise it clears `reminder_job_id` and `reminder_sent_at` and calls `arm($appointment, 'reschedule')`. The old sent row is never changed or deleted. A new row with a new job id is written when the new job runs.
- The old delayed job is not removed from the queue. When it wakes, `send()` sees that its job id is no longer current, closes any open row as `replaced` (hidden from the therapist page) and sends nothing.

Under this logic the Upcoming tab already ignores an old-window row after a move to another day. The existing test "ignores a reminder row from an earlier day once the appointment moved" covers it. One limit: the window test compares the date only, never the time.

### Side effect to expect in Phase 2

After the new tab split, the demo rows will show Nov 19 to Nov 29 appointments as Read, Delivered or Not delivered in Upcoming, days before any reminder could have gone out. That is the seeder's doing. See decision 5.

## 2. Expected send time

### Single source of truth

`AppointmentReminderSendInstantResolver::resolve(CarbonInterface $startAt, ReminderMode $mode, CarbonInterface $now): ?CarbonImmutable` (`Support/AppointmentReminderSendInstantResolver.php:27-51`). The `$mode` argument is unused (`unset($mode)`), so both modes share one ladder:

1. Start already passed: `null`.
2. Start is under 10 minutes away: `$now` (send immediately).
3. Start minus 24h is still in the future: start minus 24h.
4. Otherwise (booked inside the 24h window): `$now` plus 10 minutes.

`$now` is the moment of arming, not the appointment's creation time. On a fresh booking they are the same. After a reschedule, a settings change or a restore, the fallback is "re-arm time plus 10 minutes".

### Relative mode

`AppointmentReminderService::arm()` (lines 143-147) calls `resolve()` with `$now = clock->nowFor(therapist)` and `$startAt = clock->startAt(appointment)`, then dispatches `SendAppointmentReminderJob` with `->delay($sendAt)`.

### Fixed-time mode

- `QueueFixedTimeAppointmentRemindersAction` runs every minute (`routes/console.php:91-96`). When the practice-zone clock reads the therapist's `reminder_time`, it queues appointments starting in the next 24 hours.
- Each one goes through `queueForFixedTimeBatch()`, which calls the same `resolve()`. Because start minus 24h is never in the future at that point, the actual send is batch time plus 10 minutes, or immediately when the start is under 10 minutes away.
- `armFixedTime()` (lines 781-887) handles an appointment booked for today after the cutoff, again through `resolve()`.
- `AppointmentReminderSendInstantResolver::fixedTimeBatchAt($startAt, $reminderTime, $practiceZone)` (lines 60-72) returns the batch that will pick an appointment up: the reminder time on the start's own day, or the day before when the start is at or before it.

### Time zone

The practice zone is `therapist_profiles.timezone`, read through `AppointmentClock::practiceZone()` with the default `Asia/Beirut`.

One correction to the task's wording. The practice zone does not only govern the send time. Per `IAppointmentClock` (doc block, lines 10-19), an appointment's `date` and `time` are a wall clock, and every instant the engine acts on (reminders, auto-close, past or future) reads that wall clock in the therapist's current practice zone. `appointment_schedules.timezone` is a display label only. So "has this appointment started" for the tab split must use `IAppointmentClock::startAt()`, and the displayed appointment time stays the stored wall clock.

### Is the planned time stored?

No column holds it. It exists in three places:

- The delayed job's availability time in Redis (`QUEUE_CONNECTION=redis`). Not queryable in any sensible way.
- `audit_logs`, action `reminder.armed`, `new_values.remind_at` (for example `{"appointment_id":269,"remind_at":"2026-11-17T14:30:00+02:00","trigger":"create"}`). This is an audit trail, not a source to read from.
- `appointment_schedules.reminder_job_id`, which says that something is armed, not when.

So it must be computed. The page already does this in `TherapistUpcomingRemindersService::state()` (lines 193-208), with two weak spots:

- For an armed appointment it passes `appointment.updated_at` as the arm time. In the "24h before" case that does not matter. In the fallback case, any later edit to the row (notes, for example) shifts the displayed time away from the real one.
- For fixed-time mode before the batch runs it shows the batch time, while the real send is about 10 minutes later.

Phase 2 can fix both without a migration by adding one shared method on the resolver (for example `expectedSendAt(startAt, mode, reminderTime, practiceZone, armedAt)`) that composes `fixedTimeBatchAt()` and `resolve()`, used by the Upcoming rows, the Reminder column and the modal. An exact value in every case would need a new nullable column on `appointment_schedules`, written by `arm()`. See decision 3.

## 3. Tab split

### Upcoming today

- Driven by appointments. `TherapistUpcomingRemindersService::forTherapist()` (lines 59-69) calls `AppointmentRepository::getForRange($therapistId, $today, $tomorrow)`, with today and tomorrow taken in the practice zone. No limit and no pagination.
- Excludes cancelled appointments and walk-ins (no `patient_id`). Completed and missed appointments are included and show "No reminder" unless a matching reminder row exists.
- An appointment that already started today stays in the list until the day ends.
- Status comes from the `state()` ladder: matching reminder row, then opted out, no contact, armed (Scheduled or stuck), fixed-time batch pending, else Not sent.

### History today

- Driven by `appointment_reminder_messages`, through `TherapistReminderReadRepository::paginateForTherapist()`. No join to appointments.
- The period filter applies to `arm.occurred_at` (repo lines 133-137), ordered by `occurred_at` descending, 20 per page (`whatsapp_reminder_log.therapist_default_per_page`).
- A queued row is written with `occurred_at = now` when the job starts working, and the mapper shows Queued and Delayed as Scheduled. Nothing looks at the appointment date. In local dev the demo seeder makes this far more visible than it would be in real use, but the overlap is real: any reminder row for a not-yet-started appointment sits in History while the appointment also sits in Upcoming.
- The four cards come from `countsForTherapist()`, one aggregate over the same period and search conditions as the table, ignoring the status filter.

### What has to change

- Upcoming: select every appointment whose start instant (wall clock read in the practice zone) is after now, soonest first, excluding cancelled ones and walk-ins. Replace `getForRange(today, tomorrow)` with a "from now on" repository method. Group by the appointment's date.
- Past: keep it driven by reminder rows, and add a condition that the row's snapshot start (`appointment_date` plus `appointment_time`) is at or before now in the practice zone. This can be a plain tuple comparison against the practice-zone local date and time, so it needs no migration. The practice zone is one value per therapist.
- Period filter and ordering in Past: today both use `occurred_at`. See decision 2.
- Status filter and search on Upcoming: the search can go into the query. The status cannot, because the status of an appointment without a reminder row is decided in PHP by `state()`. See section 4.
- The "Cancelled" tag in Past needs the appointment's status, so the Past query needs a left join to `appointment_schedules` (or a batched lookup). "Reminder actually sent" maps to `accepted_at` or `sent_at` being set on the row.
- `tab` currently accepts `upcoming` and `history` (`Reminders.php:87-88`, normalized at line 465). `history` has to map to `past`.

### Cancelled, completed, missed, deleted today

| Case | Upcoming | History |
|---|---|---|
| Cancelled | Excluded | No status check. The reminder row stays visible. A queued row is closed as `appointment_closed` (hidden) only when its job wakes up |
| Completed | Included, shows "No reminder" or the matching row | Same as cancelled |
| Missed | Same as completed (the enum has no separate no-show value) | Same as cancelled |
| Deleted appointment | Gone. Appointments are hard-deleted, there is no soft delete on `appointment_schedules` | The row survives with `appointment_schedule_id` set to null and keeps its snapshot |
| Soft-deleted patient | Row stays, profile link hidden, the patient's own mobile is ignored | Row stays, profile link hidden |

A conflict in the task to settle: 1.2 says an appointment must never be in both tabs, while section 4 says an old window's sent reminder stays in Past while Upcoming shows the new window. See decision 1.

## 4. Volume

Local dev has one therapist with 306 appointments in total: 18 in the future, all between Nov 16 and Nov 29, with a busiest day of 8. That says nothing about real load, and production is not reachable from here.

A working estimate: 8 to 12 patients a day, 5 or 6 days a week, booked 2 to 8 weeks ahead, gives roughly 100 to 500 future appointments for a busy therapist. Recurring bookings could push it higher.

Upcoming needs pagination. Today it loads its whole range and builds every row in PHP, which was fine for two days and is not fine for hundreds of rows on one screen.

The catch is the status filter and the "X upcoming patients may not get their reminder" banner. Both need the status of every future appointment, and that status is computed in PHP. The practical approach:

- Load all future appointments for the therapist with lean columns, compute the state once with the existing batched lookups (the query count is already constant, covered by a test), then filter and paginate in memory. Pages break at 25 but extend to the end of the current day's group.
- Put a safety cap in config next to the page size, so a pathological account cannot load an unbounded list.

Moving the whole ladder into SQL would duplicate the rules that live in `state()` and is not recommended.

## 5. Current modal

### Livewire action

One method: `Reminders::loadDetails(string $encryptedId): ?array` (`Reminders.php:269-291`). The row's Details button calls the Alpine `openDetail(id)` (`reminders.blade.php:29-42`), which calls `$wire.loadDetails(id)`. The modal stays mounted and is opened by Alpine.

### Scoping

1. `authorizeLog()` runs first, and also on every Livewire request through `hydrate()`. It aborts with 403 when the plan has no automation (`AppointmentReminderEligibility::sendsReminders()`, which calls `FeatureAccessService::hasAutomation()`, plan key `automation_enabled`), or when the `viewOwnLog` policy denies.
2. The id is `EncryptedId` (Laravel `Crypt`). A raw, tampered or unknown value returns null. No error detail leaks.
3. `reminderLog->ownedMessage(auth()->id(), $id)` uses the visibility query with `therapist_id` set to the logged-in user.
4. `$this->authorize('viewOwn', $message)` through `AppointmentReminderMessagePolicy`.
5. `detailForMessage()` checks the therapist id once more.

### Data loaded

`detailPayload()` (`Reminders.php:392-417`) returns only: `patient_name`, `label`, `tone`, `reason`, `recipient_name`, `is_guardian`, `appointment`, `location`, `button_reply`, `is_older_record`, and a `timeline` list of `text`, `at` and `is_reply`.

Message text, phone numbers, wamid, template names, prices and Meta error codes are not in the payload. The DTO allow-list keeps them out, and an existing test asserts this.

### What Phase 2 needs that is missing today

- Per-step times for the tracker (scheduled, sent, delivered, read). The row DTO has `sentAt`, `deliveredAt` and `readAt`, but the payload does not pass them as separate fields.
- The expected send time for a Scheduled reminder.
- The patient profile URL and the WhatsApp chat URL for the footer. Both come from `TherapistReminderContactService` today and are rendered in `row-actions.blade.php`.
- A way to open Details for an Upcoming row that has no reminder row yet (Scheduled, or Not sent with a reason). Today those rows have no Details button, because `loadDetails` takes a message id. The task wants Details on every row, so a second entry point keyed by an encrypted appointment id is needed, scoped by `therapist_id` and the same gate. This is a new surface and must be covered by the cross-tenant test.

### Padding bug

`.tm-modal__body` has no padding in the shared `public/css/filament/form-modal.css` (lines 142-153). The bounded modal classes that add spacing exist only in Admin page stylesheets, which the Physio panel does not load. The fix belongs in `reminders.css` under the `.rm-` prefix and should leave the shared file alone.

### Current markup the task replaces

- Subtitle (`detail-modal.blade.php:7`): "Where this reminder is, and everything WhatsApp told us about it."
- Vertical timeline `<ol class="rm-timeline">` (lines 25-36).
- A "Reminder" list with Patient, "Sent to" (always shown), Appointment and Location (lines 43-66).
- No footer buttons.

## Files confirmed

All files named in the task exist. Others in the feature:

- Services: `TherapistReminderLogService`, `TherapistReminderContactService`, `AppointmentReminderRecipientResolver`
- Support: `TherapistReminderStatusMapper`, `TherapistReminderReasonCopy`, `WhatsAppChatLink`, `AppointmentReminderEligibility`
- DTOs: `TherapistReminderRowData`, `TherapistReminderDetailData`, `TherapistReminderTimelineEntryData`, `TherapistReminderContactData`, `TherapistReminderFilterData`
- Repositories: `TherapistReminderReadRepository`, `TherapistReminderLookupRepository` and their interfaces, bound in `AppointmentsServiceProvider.php:38-39`. The upcoming query lives in `AppointmentRepository::getForRange()`
- Enum: `TherapistReminderLabel`
- Partial: `row-actions.blade.php` (will be dead after Phase 2)
- Config: `config/whatsapp_reminder_log.php` lines 29-35 (`therapist_not_delivered_after_hours`, `therapist_default_per_page`, `therapist_armed_grace_minutes`)

## Not verified

- Production volume and whether any real early-send exists in production. Only local dev was read.
- The claim that a queued row of a cancelled appointment stays visible as Scheduled until its job fires comes from reading the code. It was not run.
- The code tracing was done by reading. The resolver, the upcoming state ladder, the row-visibility query and the appointment clock were re-read directly. The remaining line references come from a delegated read and were not each re-opened.

## Decisions needed

1. **Rescheduled appointment with an already-sent reminder.** Rule 1.2 (never in both tabs) and section 4 (old window stays in Past, new window in Upcoming) conflict for this one case. Recommended: treat "never in both tabs" as "the same appointment time never appears in both". The old sent reminder shows in Past under its original date and time, and the appointment's new time shows in Upcoming. A sent reminder whose original time is still in the future stays out of Past until that time passes.
2. **What Past is built from and what the period filters.** Recommended: Past stays a list of reminders (one row per send window) for appointments that have started, and the period filter and newest-first order switch from the reminder's `occurred_at` to the appointment's start. Past appointments that never had any reminder row do not appear. The alternative, listing every past appointment, would add hundreds of "no reminder" rows and change what the cards count.
3. **Expected send time: compute or store.** Recommended: compute through one shared resolver method, no migration. Known limit: for an appointment booked inside its 24h window and edited afterwards, the "Sends" time can be off by the gap between arming and the last edit, inside a 10 minute send delay. The exact alternative is an additive nullable column on `appointment_schedules` written by `arm()`.
4. **Upcoming filtering and pagination in memory.** Recommended as described in section 4, with a safety cap in config. Say so if you want a different cap than 500 appointments.
5. **Demo seeder.** After Phase 2 the demo rows will show far-future appointments as Read or Delivered in Upcoming. Options: leave the seeder alone (it is outside this feature and the page is behaving correctly), or change `WhatsAppReminderDemoSeeder` to stamp each scenario relative to the appointment start so local data looks realistic. The second option means re-running the seeder, which replaces its own demo rows in local dev. Recommended: change the seeder, but only with your go-ahead since it touches local data.

Smaller defaults I will apply unless told otherwise:

- A future appointment already marked completed or missed stays in Upcoming with "No reminder", as it does today. Only cancelled ones are excluded.
- Details on an Upcoming row with no reminder row opens the same modal through a second, appointment-keyed action with the same scoping and gate.
- The fallback test in section 8 item 6 asserts "arm time plus 10 minutes", which equals creation plus 10 minutes for a new booking.

## Known flaky test (separate from this work)
SendMonthlyNeglectedCasesReportCommandTest failed once in a parallel full run (expected 1 MonthlyNeglectedCasesReportMail, got 0) and passed 3 times when run on its own. Likely shared state under parallel runs (mail fake, cache key or clock). Not fixed here; to investigate separately.
