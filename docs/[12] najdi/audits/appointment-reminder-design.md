# Appointment Reminder (24h Before) — Phase 1 Design

**Design date:** 2026-07-22  
**Status:** ✅ Implemented (Jul 22, 2026) — matches this design; see `TheraLink-Project-Flows.md` §6/§13  
**Source recon:** `docs/najdi/audits/appointment-reminder-recon.md` (historical)

## 1. Approved product contract

This design treats the supplied decisions as fixed:

- one delayed job per eligible appointment, due at appointment start minus exactly 24 hours;
- no job for walk-ins/guests;
- no job when an appointment is created, rescheduled, or restored to Scheduled less than 24 hours before its start;
- WhatsApp only, mandatory, with no setting or opt-out;
- direct patient phone first; otherwise a guardian linked to this exact `patients.id` relationship;
- three Twilio variables: recipient name, appointment time in `g:i A` format, therapist full name;
- retry provider failures and leave a final log, audit event, and failed-job trace;
- all persistence through Actions → Services → Repositories and all audit rows through `AuditLogService`.

Twilio template contract for Phase 2:

- template: `theralink_appointment_reminder`
- Content SID: `HXfea8bae2f376b88e6c789c5d7b207e7a`
- `{{1}}`: resolved recipient full name
- `{{2}}`: appointment time formatted `g:i A`, such as `2:30 PM`
- `{{3}}`: therapist full name

The configuration plan is:

- `.env.example`: `TWILIO_WHATSAPP_APPOINTMENT_REMINDER_TEMPLATE_SID=` (empty placeholder; live SID `HXfea8bae2f376b88e6c789c5d7b207e7a` belongs in staging/production secrets only)
- `config/services.php`: `services.twilio.whatsapp_appointment_reminder_template`

The real `.env` is out of scope and will not be read, printed, or changed.

## 2. Appointment lifecycle coverage

All mutation entry points were traced. The existing public entry points are thin Actions delegating to `AppointmentService`; reminder lifecycle calls should be placed inside the successful service mutation paths so UI callers, calendar drag/resize, patient-profile booking, and future callers cannot bypass them.

| Entry point | Existing service path | Reminder behavior |
|---|---|---|
| `CreateAppointmentAction` | `AppointmentService::create()` | After persistence, arm only if `patient_id` is non-null, status is Scheduled, `reminder_sent_at` is null, and start is at least 24 hours away. Walk-ins return without a job or audit. Less-than-24-hour linked appointments emit `reminder.skipped_less_than_24h`. |
| `RescheduleAppointmentAction` | `AppointmentService::update()` | Compare the original and updated **start** (`date + time`). If unchanged, preserve `reminder_job_id` and `reminder_sent_at`. If changed, invalidate the old token and clear `reminder_sent_at`; re-arm only if the resulting status is Scheduled and the new start is at least 24 hours away. A changed start under 24 hours emits the skip audit. Duration-only, type, injury, or notes edits do not reset reminder state. |
| `CancelAppointmentAction` | `AppointmentService::cancel()` | On a successful transition, clear `reminder_job_id`; preserve `reminder_sent_at` as delivery history. |
| `MarkNoShowAction` | `AppointmentService::markNoShow()` | On a successful transition, clear `reminder_job_id`; preserve `reminder_sent_at`. |
| `CompleteAppointmentAction` | `AppointmentService::complete()` | Clear `reminder_job_id`. This is an additional necessary hook: a future Scheduled row can currently be completed manually before its start. Preserving a pending token would leave obsolete work. Preserve `reminder_sent_at`. |
| `DeleteAppointmentAction` | `AppointmentService::delete()` | Clear the token immediately before the hard delete. The old job would already no-op on a missing row, but explicit invalidation mirrors the lifecycle and makes the mutation deterministic. No reminder audit is required after the aggregate is deleted. |
| `RescheduleToScheduledAction` | `AppointmentService::revertToScheduled()` | Re-evaluate after the successful status change. If `reminder_sent_at` is already set for the unchanged slot, do not send a duplicate. Otherwise arm only when the start is at least 24 hours away. If it is under 24 hours, leave the token null and emit `reminder.skipped_less_than_24h`. |
| Closed-row date/time edit | `RescheduleAppointmentAction` → `AppointmentService::update()` | Invalidate and reset delivery state because the slot changed, but do not arm while status remains Cancelled/Missed/Completed. A later `RescheduleToScheduledAction` performs eligibility and arming. |
| `AppointmentService::confirm()` | No application Action or caller exists | No new hook is needed. The actual restore path is `RescheduleToScheduledAction`. If `confirm()` becomes reachable later, it must delegate to the same restore-and-arm logic rather than creating another reminder path. |
| Auto-close job | `CloseAppointmentAtEndTimeJob` | No reminder hook is needed at appointment end; the reminder job should already have completed. Its send-time status guard prevents delivery for a non-Scheduled row. |
| `linkSession()` | Completed appointment metadata only | No reminder state change. |

### Ordering rules

- Status-transition legality and therapist ownership remain exactly where they are today; reminder work runs only after those guards succeed.
- For cancellation/no-show/completion, update status first and then invalidate the reminder token. A queued job that races between those writes still sees the non-Scheduled status and exits.
- For a start-time change, invalidate the old token and clear the old sent marker before evaluating the new slot. The obsolete job then fails its token guard.
- Arming persists a fresh UUID, dispatches the delayed job, and records `reminder.armed` only after dispatch succeeds. If queue dispatch throws, the service conditionally clears the same token and rethrows; it must not leave a token claiming a nonexistent job.

## 3. Schema and model state

One migration will add two nullable columns to `appointment_schedules`:

| Column | Type | Purpose |
|---|---|---|
| `reminder_job_id` | string, nullable | UUID correlation token for the currently valid delayed reminder job. |
| `reminder_sent_at` | timestamp, nullable | Durable successful-delivery marker, independent from attempts/retry state. |

`reminder_job_id` intentionally mirrors `close_job_id`; the names do not collide and make the two independent delayed workflows explicit. It is not a queue provider job ID. No index is needed because execution loads by appointment primary key and compares the token on that row.

`AppointmentSchedule` will cast `reminder_sent_at` to `datetime`. Repository updates will use explicit methods rather than mass assignment, so neither new field needs to be accepted from UI payloads.

The existing `reminders` table will not be used: it has no appointment correlation, delivery/idempotency fields, or processing path.

## 4. DDD structure

### Action layer

- Existing lifecycle Actions remain the externally callable mutation entry points.
- `SendAppointmentReminderAction` is the only Action invoked by the queued job. It delegates the guarded delivery operation to `IAppointmentReminderService`.
- `RecordAppointmentReminderFinalFailureAction` delegates final-failure audit persistence to the service. This keeps `AuditLogService` and models out of the job.

Arming/invalidation lives in the existing `Action → IAppointmentService` paths, with `AppointmentService` invoking the dedicated reminder service at the exact successful mutation points above. This avoids Action-to-Action calls and ensures every existing UI route uses one aggregate lifecycle.

### Service layer

Add `IAppointmentReminderService` / `AppointmentReminderService` with responsibilities equivalent to:

- `arm(AppointmentSchedule $appointment, ?int $actorId = null): void`
- `invalidate(int $appointmentId): void`
- `resetAndReconcileAfterStartChange(AppointmentSchedule $appointment, ?int $actorId = null): void`
- `reconcileAfterRestore(AppointmentSchedule $appointment, ?int $actorId = null): void`
- `send(int $appointmentId, string $jobId): AppointmentReminderSendResult`
- `recordFinalFailure(int $appointmentId, string $jobId, Throwable $failure, int $attempts): void`

The exact return DTO names may be adjusted to existing naming conventions, but guards and outcomes must remain explicit and testable.

### Repository layer

Add `IAppointmentReminderRepository` / `AppointmentReminderRepository`. No reminder service or job performs Eloquent queries directly. Repository operations should include:

- fetch appointment state and required therapist/patient relations for execution;
- set/clear `reminder_job_id`, with conditional “clear only if token still matches” support;
- clear `reminder_sent_at` only when the appointment start changes;
- atomically mark sent only when appointment ID, current token, Scheduled status, and `reminder_sent_at IS NULL` still match;
- query direct patient and exact-relationship guardian recipient candidates.

### Bindings

`AppointmentServiceProvider` will bind:

- `IAppointmentReminderService` → `AppointmentReminderService`
- `IAppointmentReminderRepository` → `AppointmentReminderRepository`
- `IAppointmentReminderRecipientResolver` → `AppointmentReminderRecipientResolver`

Existing `IAppointmentService` and `IAppointmentRepository` bindings remain unchanged. No ownership or `EncryptedId` boundary is weakened.

## 5. Arming algorithm

The service captures one `$now` in application timezone (`Asia/Beirut`) and derives start from the appointment's stored date and time.

1. If `patient_id` is null, ensure `reminder_job_id` is null and return. Do not dispatch and do not audit; walk-ins are excluded rather than failed.
2. If status is not Scheduled, ensure the token is null and return.
3. If `reminder_sent_at` is non-null for the current unchanged slot, return without arming.
4. If `startAt < now + 24 hours`, ensure the token is null, emit `reminder.skipped_less_than_24h`, and return.
5. Equality is eligible: an appointment exactly 24 hours away may dispatch with a delay of “now.” The comparison is strictly less-than, matching the approved rule.
6. Mint a UUID, persist it as `reminder_job_id`, and dispatch `SendAppointmentReminderJob(appointmentId, jobId)` delayed until `startAt - 24 hours`.
7. If dispatch succeeds, emit `reminder.armed`. If dispatch fails, conditionally clear that UUID and propagate the infrastructure error to the originating mutation rather than falsely reporting a successful booking with a phantom reminder.

Recipient availability is deliberately resolved at send time, not arming time. This allows a phone/guardian correction made during the days before the appointment to take effect. A linked appointment with no current contact still gets a due job; at execution it records `reminder.skipped_no_contact` and terminates without retry.

## 6. Recipient resolver

Add an independently testable `IAppointmentReminderRecipientResolver` / `AppointmentReminderRecipientResolver` returning a small DTO such as:

- `phone`
- `recipientName`
- `recipientKind` (`patient` or `guardian`)
- `recipientUserId`

Resolution is appointment-relationship scoped:

1. Load the appointment's `patient_id` and the corresponding `patients` row/user.
2. If that patient user's phone normalizes to a complete E.164 value and matches `^\+[1-9]\d{6,14}$`, return the patient phone and patient full name.
3. Otherwise query `guardian_patients.patient_id = appointment.patient_id` exactly, join/load `guardianUser`, and select the first valid guardian deterministically by `guardian_patients.created_at`, then ID.
4. Return that guardian's phone and guardian full name.
5. If neither path yields a valid destination, return “no recipient.” The send service clears the current token, emits `reminder.skipped_no_contact`, and returns successfully without provider retry.

The resolver must not call or copy `NotificationDispatcher::resolvePhone()`: activation searches guardian links across every `patients` row sharing a clinical user. This feature must constrain the fallback to this appointment's exact `patients.id`.

The deterministic ordering handles the current schema's ability to store multiple guardian links without leaking to another therapist relationship. It does not introduce a new “primary guardian” concept.

Tests will create two patient relationships for the same child with different guardians and assert that each appointment resolves only its own relationship's guardian.

## 7. Send and idempotency flow

`SendAppointmentReminderJob` remains thin:

1. pass `appointmentId` and `jobId` to `SendAppointmentReminderAction` inside the retry boundary;
2. handle retry/final-failure mechanics only;
3. never query or mutate models and never construct recipient/template business data.

The service/action execution guards, in order:

- appointment exists;
- status is Scheduled;
- `patient_id` is non-null;
- stored `reminder_job_id` exactly equals the job payload token;
- `reminder_sent_at` is null.

Any failed guard is an obsolete/replayed job and returns without delivery or audit. For an eligible row:

1. resolve the fresh recipient;
2. build `MessageData` with the approved template SID/config and variables;
3. format time with `Carbon::parse($appointment->time)->format('g:i A')`, matching existing appointment displays and the AM/PM booking control;
4. call `IMessageChannel::send()`;
5. immediately after a successful return, conditionally set `reminder_sent_at = now()` and clear `reminder_job_id` only if the token still matches and the row is still Scheduled/unsent;
6. emit `reminder.sent` only after the sent marker is persisted.

`reminder_sent_at` prevents normal job replay and post-success retries from sending twice. A date/time reschedule resets it because the new slot is a new reminder obligation; non-start edits and status-only reversals do not.

There is an unavoidable external-side-effect boundary: if Twilio accepts the message and the PHP process dies before `reminder_sent_at` is written, a retry can duplicate the message. Twilio's current Content API call exposes no application idempotency key in this code path. The design minimizes the window by persisting immediately after return; it does not claim mathematically exact-once delivery that the provider contract cannot guarantee.

## 8. Retry and error boundary

### Proposal requiring Stop Gate 1 approval

- **3 total attempts** (initial attempt plus 2 retries)
- **30-second timeout per attempt**
- progressive backoff: **60 seconds before attempt 2, 300 seconds before attempt 3**

This is intentionally different from the auto-close job's `$tries = 1`. Approval of this design approves these values unless Najdi requests different values before Phase 2.

### Exact exception flow

`WhatsAppChannel` already catches Twilio/JSON provider failures and throws `MessageDeliveryException`. `AppointmentReminderService` does not swallow it. The job places a `try/catch` around `SendAppointmentReminderAction::execute()`, which is the boundary enclosing the Twilio call:

- attempts 1–2: catch the delivery exception, write a redacted structured retry log, call Laravel's `$this->release($delay)`, and return from `handle()`;
- attempt 3: catch it, invoke `RecordAppointmentReminderFinalFailureAction`, write the final structured log, call `$this->fail($exception)` so `failed_jobs` retains the trace, and return;
- no provider exception escapes `handle()`, so the worker is not crashed;
- `$this->attempts()` determines the delay/final branch. Manual `release()` is required because intentionally swallowing the exception would otherwise make Laravel regard the attempt as successful.

The same boundary will catch unexpected `Throwable` failures so the worker still receives controlled release/final-fail behavior. Provider messages and contacts must be redacted. If final audit persistence itself fails, the job logs that secondary failure, still marks the queue job failed with the original exception, and does not throw out of `handle()`.

No `failed()` callback will duplicate the final audit; final handling has one owner in the catch branch.

## 9. Audit contract

All events use `IAuditLogService::log()` with the appointment as target where it still exists. No inline `AuditLog::create()` is permitted.

| Event | When | Minimum non-sensitive context |
|---|---|---|
| `reminder.armed` | UUID persisted and delayed dispatch accepted | appointment ID, scheduled reminder timestamp, trigger (`create`, `reschedule`, or `restore`) |
| `reminder.sent` | Twilio returned successfully and `reminder_sent_at` persisted | appointment ID, channel `whatsapp`, recipient kind, attempt count, template name |
| `reminder.skipped_no_contact` | Due job has neither valid direct nor exact-relationship guardian phone | appointment ID; never include raw phone values |
| `reminder.skipped_less_than_24h` | Eligible linked appointment is created/rescheduled/restored inside the strict 24-hour boundary | appointment ID, trigger, appointment start |
| `reminder.failed_final` | Attempt 3 fails | appointment ID, attempt count, exception class, redacted error summary |

System/queue events use a null actor. Request-driven armed/skip events may pass the authenticated therapist actor ID already authorized by the appointment mutation. Audit failure does not expose Twilio credentials, template variables, or full phone numbers.

Walk-ins produce none of these events because they are excluded before reminder lifecycle creation.

## 10. Phase 2 file map

Expected implementation surface, subject only to convention-driven filename adjustment:

- migration adding `reminder_job_id` and `reminder_sent_at`;
- `AppointmentSchedule` casts;
- existing appointment lifecycle service integration;
- `IAppointmentReminderService` and `AppointmentReminderService`;
- `IAppointmentReminderRepository` and `AppointmentReminderRepository`;
- recipient DTO, resolver interface, and resolver implementation;
- `SendAppointmentReminderAction` and final-failure Action;
- `SendAppointmentReminderJob`;
- `AppointmentServiceProvider` bindings;
- Twilio config and `.env.example` entry;
- focused unit/feature tests plus updates to interface reflection tests if present.

No console schedule, email class, in-app notification type, AdminSetting, or generic `reminders` integration is planned.

## 11. Verification plan for Stop Gate 2

Focused tests will cover at least:

- create greater than 24 hours arms one delayed job and stores the matching UUID;
- exactly 24 hours is eligible;
- create/reschedule/restore less than 24 hours stores no token, dispatches no job, and audits the skip;
- walk-in creation never stores a token or dispatches/audits reminder work;
- date/time reschedule invalidates the old token, resets prior sent state, and arms a new token/job when eligible;
- notes/type/injury/duration-only edit preserves reminder token and sent state;
- date/time edit while closed resets state but does not arm until restored to Scheduled;
- cancel, no-show, complete, and delete invalidate pending work;
- restore to Scheduled arms when eligible and unsent, but does not duplicate an already-sent unchanged slot;
- stale-token, non-Scheduled, missing-row, and already-sent job replays do not call WhatsApp;
- direct patient recipient and variables are correct;
- guardian-managed recipient is selected from this exact relationship, including an adversarial second relationship/guardian;
- invalid/missing contact skips once with audit and no retry;
- time uses `g:i A` and therapist/recipient names occupy variables 1/3 correctly;
- successful send marks sent and replay does not send twice;
- simulated provider failures release with 60/300-second delays, then log, audit `reminder.failed_final`, and mark the job failed without escaping `handle()`;
- a transient provider failure followed by success produces one sent marker and no final-failure audit.

After focused tests pass, Stop Gate 2 requires two consecutive clean full-suite runs in the PHP 8.4 application container. The handoff will report exact pass/skip/fail counts for the focused run and each full-suite run; no rounded counts.

## Stop Gate 1

Only this design document was created. No migration, application/configuration change, Twilio call, test run, or commit was made. Phase 2 implementation must wait for explicit approval of this design, including the proposed **3 total attempts with 60-second and 300-second backoffs**.
