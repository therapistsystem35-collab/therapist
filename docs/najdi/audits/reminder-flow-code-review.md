# Appointment WhatsApp reminder flow code review

> **Historical — superseded:** This audit describes an earlier appointment/subscription reminder state (template variable counts, send timing, and resend suppression may differ from today). For the current integrated behavior, see [`reminder-flow-final-verification.md`](./reminder-flow-final-verification.md) (2026-09-11).

**Date:** 2026-09-12  
**Mode:** Read-only review; no production or test code changed  
**Scope:** Appointment reminder arming, rescheduling, restoration, settings re-arm,
fixed-time batching, queued delivery, template selection, recipient resolution,
auditing, and direct `AppointmentService` callers. Subscription reminders, storage
alerts, and unrelated appointment behavior are excluded.

Severity scale:

- **Structural:** should be fixed before this code is touched again.
- **Worth fixing:** a real issue, but not urgent.
- **Stylistic:** a preference or clarity issue, not a defect.

## 1. Architecture and responsibility boundaries

### Finding 1.1 — `AppointmentReminderService` still has several independent reasons to change

**Severity: structural**

`AppointmentReminderService` is 688 lines and has nine constructor dependencies
(`AppointmentReminderService.php:36-45`). It owns:

- feature and subscription eligibility (`:52-85`);
- relative and fixed-time scheduling (`:47-131`, `:381-467`);
- resend-window reconciliation (`:138-197`);
- queue dispatch and arm auditing (`:472-507`);
- delivery and final-failure handling (`:243-355`);
- Twilio variable construction and sanitization (`:573-640`);
- audit redaction (`:532-570`);
- clinic location and callback-phone formatting (`:642-686`).

These responsibilities change independently: timing policy, Twilio template shape,
audit policy, and clinic contact formatting have already changed in separate rounds
of work. The recipient and template resolvers are cleanly extracted, but the service
remains a coordination service, policy service, formatter, dispatcher, and audit
adapter at once. This is now a practical maintenance problem rather than only a
class-size preference: a template-variable edit requires reopening the same class
that contains scheduling and queue-state invariants.

A future fix would separate scheduling/reconciliation, message composition, and
delivery outcome/audit coordination behind narrow application-layer collaborators.
The current public service can remain the lifecycle facade.

### Finding 1.2 — Dependency direction is clean around the timing helpers

**Assessment: clean**

The dependency direction is one-way:

`AppointmentService` / command / re-arm action → `IAppointmentReminderService` →
repository, recipient/template resolvers, channel, and stateless timing helpers.

`AppointmentReminderSendInstantResolver` and `AppointmentReminderWindow` depend only
on their arguments, Carbon, configuration, and `ReminderMode`; neither calls back
into the service or reads reminder state (`AppointmentReminderSendInstantResolver.php:21-46`,
`AppointmentReminderWindow.php:17-54`). There is no circular reasoning or service
state passed back from either helper.

### Finding 1.3 — Persisted reminder state is owned by the repository

**Assessment: clean**

All database writes to `reminder_job_id` and `reminder_sent_at` are in
`AppointmentReminderRepository.php:28-57` and `:103-113`. The service's
`forceFill()` calls at `AppointmentReminderService.php:299-302` and `:494` update
only the already-loaded in-memory model so subsequent audit serialization sees the
persisted state; they do not call `save()`.

The service does query `User` directly for subscription lockout
(`AppointmentReminderService.php:68-70`), but it does not bypass the repository for
reminder-state persistence.

### Finding 1.4 — The appointment reminder repository also acts as a Patients read port

**Severity: worth fixing**

`IAppointmentReminderRepository` exposes `findPatientRelationship()` and
`guardianLinksForPatient()` (`IAppointmentReminderRepository.php:41-46`), implemented
with direct Patients-domain queries at `AppointmentReminderRepository.php:116-132`.
Those methods are used only by `AppointmentReminderRecipientResolver.php:27-38`.

This makes a reminder-state repository responsible for recipient/contact discovery
across another domain. A future fix would put those reads behind a dedicated
recipient/contact query port, leaving the reminder repository focused on appointment
selection and reminder state.

## 2. Consistency

### Finding 2.1 — The shared resolver unifies the send-instant ladder; remaining flow differences are necessary

**Assessment: clean**

The same `AppointmentReminderSendInstantResolver::resolve()` is used by relative
arming (`AppointmentReminderService.php:113-116`), fixed-time catch-up (`:448-451`),
and fixed-time batch queuing (`:225-228`).

The surrounding shapes differ for valid reasons:

- relative mode can resolve immediately after general eligibility checks;
- fixed-time direct arming must decide whether the future daily batch owns the row,
  whether today's cutoff has passed, and whether the appointment itself has passed
  (`:408-446`);
- mode-switch re-arm intentionally invalidates, reloads, and then delegates to
  `arm()` so the newly stored therapist mode is read (`RearmTherapistUpcomingRemindersAction.php:27-36`);
- the batch command has already selected a matching fixed-time therapist and a
  rolling 24-hour appointment window before calling `queueForFixedTimeBatch()`.

This is not three accidental implementations of the same decision. The resolver
unifies the common instant calculation while each caller retains its distinct
ownership gate.

### Finding 2.2 — Linking a patient to an unsent walk-in without changing time does not arm a reminder

**Severity: structural**

`AppointmentService::update()` reconciles reminders when the start changes
(`AppointmentService.php:241-250`). In the patient-only branch, it invalidates only
when the new `patient_id` is null (`:251-254`). It does nothing when an unsent
walk-in is linked to a real patient without a date/time change.

On creation, walk-ins are deliberately left unarmed because `arm()` clears their job
ID (`AppointmentReminderService.php:88-91`). Therefore, a later walk-in-to-patient
link can leave an otherwise eligible scheduled appointment with no reminder job.
Existing tests cover switching between linked patients and preserving already-sent
state, but no reviewed test covers this unsent walk-in-to-linked transition.

A future fix would explicitly reconcile this transition while preserving the
existing rule that patient-only edits do not resend an already-sent reminder.

### Finding 2.3 — The fixed-time batch contract comment describes the wrong window

**Severity: worth fixing**

`IAppointmentReminderService.php:36-39` says the batch queues reminders for the
"same calendar day." The repository actually selects starts in the rolling interval
`(now, now + 24 hours]` (`AppointmentReminderRepository.php:84-94`), including
next-day appointments. The implementation and tests use the rolling window; the
interface comment is stale and can mislead future callers.

### Finding 2.4 — One stable audit name no longer precisely describes every resolved instant

**Severity: stylistic**

`reminder.armed_immediate_fixed_time_fallback`
(`AppointmentReminderService.php:464`) can describe either a send at `now` when
fewer than ten minutes remain or a send at `now + 10 minutes` for the catch-up
branch. "Immediate" is therefore not literal for every event. The action is stable
operational API and should not be casually renamed, but its wording reflects an
earlier phase of the design.

## 3. Error handling and failure paths

### Finding 3.1 — Channel send occurs before the atomic state transition

**Severity: structural**

`AppointmentReminderService::send()` calls the external channel at `:287-292` and
only then calls `markSentIfCurrent()` at `:294-296`. Two workers can both pass the
read guards and both send to Twilio before either conditional update wins. A
successful Twilio call followed by a database failure also causes the job to retry
while the row still appears unsent.

This is the known claim-before-send race. It is catalogued here only; changing it is
explicitly outside this review.

### Finding 3.2 — Kill-switch completion leaves an armed-looking token with no live job

**Severity: worth fixing**

When WhatsApp reminders are disabled, `send()` writes
`reminder.skipped_whatsapp_reminders_disabled` and returns without clearing
`reminder_job_id` (`AppointmentReminderService.php:270-282`). The queue job completes
successfully because no exception is thrown. The behavior is explicit and tested at
`AppointmentReminderTest.php:928-954`, so it is deliberate, not accidental.

The resulting row is nevertheless ambiguous: it has a job token and no sent
timestamp, but the job that owned the token is gone. `queueForFixedTimeBatch()` then
rejects it because a token is present (`AppointmentReminderService.php:215-219`).

### Finding 3.3 — Permanent delivery failure also leaves an armed-looking token

**Severity: worth fixing**

After the third failed attempt, `recordFinalFailure()` records
`reminder.failed_final` but never clears the matching job ID
(`AppointmentReminderService.php:324-355`). `SendAppointmentReminderJob` then marks
the queue job failed (`SendAppointmentReminderJob.php:71-87`). As with the kill
switch, the appointment remains unsent with a token that no live job will consume,
and fixed-time batch re-queue is blocked.

### Finding 3.4 — Eligibility is checked while arming, not again while sending

**Severity: worth fixing**

Feature access and subscription lockout are checked in `arm()`
(`AppointmentReminderService.php:52-85`) and in the fixed-time command
(`SendFixedTimeAppointmentRemindersCommand.php:55-61`). `send()` does not repeat
either check (`AppointmentReminderService.php:243-322`).

If eligibility changes after a job is armed, the queued job can still deliver as
long as status, patient, token, and sent timestamp pass the send guard. The reviewed
lockout test verifies arm-time suppression only
(`LockedTherapistJobGatingTest.php:30-49`). Whether delivery-time eligibility should
be rechecked is a product-policy decision, but the current behavior should be made
explicit because it differs from arm-time expectations.

### Finding 3.5 — An audit failure after successful dispatch reports failure while leaving the job queued

**Severity: worth fixing**

`dispatchAndRecordArmedReminder()` persists the token, dispatches the job, updates
the in-memory model, and only then writes the armed audit
(`AppointmentReminderService.php:480-506`). The dispatch failure path clears a
matching token and rethrows (`:484-491`), which is deliberate and sound.

If the audit write at `:496-506` throws, however, the method reports failure even
though the token and queue job already exist. In the fixed-time command, the
per-appointment catch prints "Failed to queue" (`SendFixedTimeAppointmentRemindersCommand.php:73-82`),
which is factually wrong for this partial-success case.

### Finding 3.6 — The appointment job does not swallow delivery failures

**Assessment: clean**

Unlike the previously reviewed subscription WhatsApp pattern, appointment delivery
exceptions are not converted into success. `SendAppointmentReminderJob` releases
attempts one and two using the declared 60/300-second backoff and calls `fail()` on
the final attempt (`SendAppointmentReminderJob.php:57-87`).

The job deliberately catches a failure while recording the final-failure audit
(`:77-82`) so an audit outage cannot replace the original delivery failure. It then
logs and fails with the original exception. `writeLog()` also catches logging
failures (`:100-108`) to protect the queue retry boundary. These catches are
intentional, although the final audit can consequently be absent.

The fixed-time command catches one appointment's queueing failure and continues
with other rows (`SendFixedTimeAppointmentRemindersCommand.php:73-82`); that is
batch isolation, not delivery-exception swallowing.

### Finding 3.7 — Missing relationships degrade safely, but a missing therapist bypasses eligibility

**Severity: worth fixing**

`findForExecution()` eager-loads therapist/profile, patient/user, and even a
soft-deleted assigned location (`AppointmentReminderRepository.php:17-25`).
Variable building uses null-safe fallbacks, and missing recipient contact clears the
matching token and audits `reminder.skipped_no_contact`.

The notable edge is a missing therapist row. `arm()` treats it as relative mode and
cannot apply the therapist subscription lockout (`AppointmentReminderService.php:68-72`,
`:374-378`). A previously armed `send()` can still address the patient and emit
fallback therapist/location text because it does not require the therapist
relationship to exist. That is safe from a crash, but not necessarily the intended
authorization or delivery result.

A soft-deleted assigned location is intentionally available through `withTrashed()`.
A soft-deleted patient is not loaded by `findPatientRelationship()` and therefore
falls through to guardian lookup or `skipped_no_contact`; the audit does not
distinguish deletion from a genuinely missing number.

## 4. Testability and coupling

### Finding 4.1 — Timing math is directly testable; orchestration time uses Laravel's mockable clock

**Assessment: clean, with a stylistic limitation**

The subtle send-instant calculation receives an explicit `$now`
(`AppointmentReminderSendInstantResolver.php:21`) and the batch repository query
receives a Carbon instant (`AppointmentReminderRepository.php:81-84`). Service,
command, and re-arm orchestration use Laravel `now()` calls
(`AppointmentReminderService.php:104,223,301`,
`SendFixedTimeAppointmentRemindersCommand.php:34`,
`AppointmentReminderRepository.php:62,112`).

Those calls are not constructor-injected, but they are consistently controllable
with `Carbon::setTestNow()`, which the reminder feature suites centralize through
`reminderBootstrapTestClock()` (`AppointmentReminderTestHelpers.php:143-151`).
The current tests are deterministic. A clock abstraction would enable smaller
service unit tests, but its absence is not currently a correctness defect.

### Finding 4.2 — The reminder channel fake implements the real interface and mirrors failure classification

**Assessment: clean**

Both production `WhatsAppChannel` and `RecordingAppointmentReminderChannel`
implement `IMessageChannel::send(MessageData): void`
(`IMessageChannel.php:9-12`, `WhatsAppChannel.php:15-24`,
`AppointmentReminderTestHelpers.php:22-32`).

The fake records the same `MessageData` object passed to production and simulates
provider failure by throwing `MessageDeliveryException` with a `TwilioException` as
its previous exception (`AppointmentReminderTestHelpers.php:35-45`). That matches
`classifyFailureReason()` (`AppointmentReminderService.php:357-371`). It is a true
test double for the service-facing contract, not a reminder-only alternate API.

The fake does not reproduce channel-internal sender validation, `whatsapp:` prefixing,
JSON serialization, or Twilio client calls. Those are `WhatsAppChannel`
responsibilities rather than differences in the injected interface contract.

### Finding 4.3 — The global no-op channel can make a newly added send test pass without observing delivery

**Severity: stylistic**

`tests/TestCase.php:40-48` binds a no-op `IMessageChannel` for general test safety.
The reminder suites correctly override it with the recording fake. A future test
that exercises `send()` but forgets that override can observe state changes without
asserting an outbound message. This is a testing convention hazard, not a production
coupling defect.

## 5. Readability for someone new to the codebase

### Finding 5.1 — The send-instant resolver is legible without project history

**Assessment: clean**

`AppointmentReminderSendInstantResolver::resolve()` is 25 lines and reads as an
ordered ladder:

1. passed start → no reminder;
2. fewer than ten minutes → now;
3. more than 24 hours → start minus 24 hours;
4. otherwise → now plus ten minutes.

The two named constants and comments at the exact ten-minute and 24-hour boundaries
make the non-obvious strict comparisons explicit
(`AppointmentReminderSendInstantResolver.php:17-45`). A newcomer should understand
the result within a few minutes.

The class comment still mentions relative and fixed modes although mode is no longer
an argument. It is accurate context—the callers apply mode-specific gating—but
naming the relevant callers would reduce the small amount of historical knowledge
needed.

### Finding 5.2 — Fixed-time window anchoring is correct-looking but not self-evident

**Severity: worth fixing**

`AppointmentReminderWindow::sameWindow()` clearly distinguishes relative calendar
days from fixed-time batch cycles (`AppointmentReminderWindow.php:17-31`). The
difficulty is `fixedTimeBatchAnchorKey()` (`:34-54`):

- the candidate begins on the appointment's calendar date at reminder time;
- `startAt <= candidate` moves it back one day;
- a `while` loop advances it in 24-hour steps;
- equality is then based on an ISO string.

The inclusive-end comment explains the first adjustment, but not why the loop is
needed, what interval the anchor represents, or how daylight-saving transitions
are intended to behave. A newcomer must consult tests or reconstruct the repository
query's `(now, now + 24h]` boundary to be confident.

A future readability fix could document the invariant in prose and add named local
values for the candidate window end without changing the algorithm.

### Finding 5.3 — `armFixedTime()` is long but its branch ownership is readable

**Assessment: clean**

`armFixedTime()` (`AppointmentReminderService.php:381-467`) has several returns, but
the comments identify the owner of each branch: future day belongs to the batch,
past starts are skipped, and same-day appointments before the cutoff wait for the
scheduler. Its length reflects necessary policy divergence rather than mixed
low-level mechanics after queue dispatch was extracted.

## 6. Dead weight

### Finding 6.1 — The cleanup pass's three dead-code claims are verified

**Assessment: clean**

- The removed nested fixed-time branch was genuinely unreachable. Before calling
  the resolver, `armFixedTime()` already rejects `startAt <= now`
  (`AppointmentReminderService.php:418-432`), and the resolver returns null only for
  that same condition (`AppointmentReminderSendInstantResolver.php:27-29`). The
  remaining null guard at `AppointmentReminderService.php:453-457` is defensive;
  the duplicate nested audit branch is gone.
- `$patientChanged` is absent from `IAppointmentReminderService`,
  `AppointmentReminderService::resetAndReconcileAfterStartChange()`, and its sole
  production call at `AppointmentService.php:242-250`. The local
  `$patientChanged` in `AppointmentService::update()` remains used for appointment
  audit and patient-only invalidation (`AppointmentService.php:145,164-167,187-202,251-254`);
  it is not the removed dead argument.
- The resolver's mode parameter and `ReminderMode` import are gone. All production
  calls are the two-argument calls at `AppointmentReminderService.php:113,225,448`.
  Mode-specific gating happens before those calls, and the resolver requires no
  service state.

### Finding 6.2 — The resolver's final unit test retains a stale mode-oriented shape

**Severity: stylistic**

`AppointmentReminderSendInstantResolverTest.php:64-72` is still named as a
relative-versus-fixed comparison but now invokes the identical mode-free method
twice with identical inputs. It preserves the cleanup pass's required test name and
assertions, but it no longer proves two distinct code paths.

### Finding 6.3 — `recipientUserId` is produced and tested but unused by production delivery

**Severity: stylistic**

`AppointmentReminderRecipientData::$recipientUserId` is populated at
`AppointmentReminderRecipientResolver.php:72-79` and asserted in a recipient test,
but no appointment reminder production code reads it. The send audit records only
`recipient_kind` (`AppointmentReminderService.php:312`). It may be intentional
future audit context, but it is currently dead payload.

### Finding 6.4 — No other clear dead code was found

**Assessment: clean**

All imports in the reviewed production files are used. The single-caller private
formatting and redaction methods in `AppointmentReminderService` retain useful names
and keep the variable builder readable; inlining them would not improve clarity.
Both Twilio template config keys are selected by location type and varied in tests.
The two ten-minute constants in the resolver currently share a value but represent
different business thresholds and are not dead duplication.

## 7. Concurrency and race conditions (observational only)

The following processes can plausibly touch one appointment's reminder state at the
same time:

1. **Two `arm()` calls:** both can generate and dispatch jobs; the last
   `setJobId()` wins, and the earlier job should become stale at the send guard.
2. **Fixed-time batch versus restore/direct arm:** `queueForFixedTimeBatch()` checks
   the model's in-memory token before writing, so two callers can both pass the
   non-atomic check and dispatch. Last token wins; the other job normally no-ops.
3. **Two batch command instances:** scheduler-level `withoutOverlapping()` and
   `onOneServer()` reduce this risk, but the query/check/write sequence itself is
   not atomic.
4. **Reschedule versus queued worker:** `resetState()` followed by reload and re-arm
   has a window in which the old worker can already have passed its token guard.
5. **Cancel, complete, missed, or delete versus queued worker:** status update and
   token invalidation prevent a worker that reads afterward, but cannot recall a
   worker that already passed the read guard and is calling Twilio.
6. **Settings re-arm versus queued worker:** the explicit
   invalidate → reload → arm sequence creates a brief tokenless window and can race
   with execution of the superseded job.
7. **Two workers executing the same job:** both can pass the read guard and send
   before `markSentIfCurrent()`; this is the known claim-before-send race.
8. **Twilio success versus database failure:** delivery can succeed while
   `markSentIfCurrent()` throws, causing a retry against an unsent-looking row.
9. **Patient/location edit versus worker:** recipient and content variables are
   resolved from the execution-time load, but an edit committed after that load can
   make the already-built outbound content stale.
10. **Kill-switch or eligibility change versus worker:** the kill switch can change
    after its check, while feature/subscription eligibility is not checked during
    send at all.
11. **Final-failure recording versus re-arm:** `recordFinalFailure()` checks the
    token and silently skips an obsolete job, but a matching failure can be audited
    immediately before another process supersedes the token.
12. **Armed-audit failure versus caller retry:** the job may already be dispatched
    when the audit throws; a caller retry can dispatch a replacement and leave the
    first job stale.

The token comparisons and conditional `markSentIfCurrent()` update prevent many
stale jobs from changing database state, but they do not prevent an external send
that has already started. No concurrency fix is proposed in this review.

## 8. Security and data handling

### Finding 8.1 — Patient names and normal callback phones are redacted from send audits

**Assessment: clean**

`reminder.sent` passes the recipient name in variable `1` through
`LogRedactor::maskContact()`, which returns `***` for a plain name
(`AppointmentReminderService.php:545-550`, `LogRedactor.php:82-103`). Variables `5`
and `6` use phone detection and `maskPhone()` (`AppointmentReminderService.php:548-569`).
Final-failure messages and queue logs use `maskSensitiveSubstrings()`
(`AppointmentReminderService.php:346`, `SendAppointmentReminderJob.php:100-105`).

No recipient phone or patient name is included directly in arm, skip, suppression,
or final-failure audit payloads. The raw values are present only in the intended
outbound `MessageData`.

### Finding 8.2 — Clinic location text and therapist display names remain readable in `audit_logs`

**Severity: worth fixing**

The `content_variables` audit copy leaves date/time unchanged by design. Variable
`4` (therapist display name) passes only through `maskSensitiveSubstrings()`, which
masks email addresses and phone-like `+` strings but not names
(`AppointmentReminderService.php:545-550`, `LogRedactor.php:49-63`).

Clinic variable `5` can contain an address plus maps URL. It passes through
`auditReminderContactOrLocationVariable()`, but non-phone text is again sent to
`maskSensitiveSubstrings()` and therefore remains readable
(`AppointmentReminderService.php:557-569`, `:592-597`). The prior final verification
describes clinic phone/location keys as redacted, which overstates what the helper
does for an address.

Clinic addresses may be public business information and therapist names may be
operationally acceptable, so this is not automatically a PHI breach. It is,
however, inconsistent with the method's "Redacted copy" contract and deserves an
explicit audit-retention decision.

### Finding 8.3 — Non-normalized callback-phone formats can evade the audit phone detector

**Severity: worth fixing**

The callback variable uses raw location/therapist phone text
(`AppointmentReminderService.php:667-685`). Audit masking recognizes only an
optional leading plus followed by digits, spaces, or hyphens (`:564`). A stored
format containing parentheses or other punctuation can fall through to generic
substring masking and remain readable. Recipient destination phones do not have
this issue because `AppointmentReminderRecipientResolver` normalizes and validates
them before send.

### Finding 8.4 — The cleanup pass did not widen audit exposure

**Assessment: clean**

The cleanup changed resolver/reconciliation signatures, removed unreachable timing
code, centralized dispatch, and clarified comments. It did not change
`buildReminderVariables()`, `auditReminderContentVariables()`, sanitizer fallbacks,
variable order, or any audit payload. The exposures above predate the cleanup pass.

## 9. Performance

### Finding 9.1 — The every-minute command loads every fixed-time profile and filters in PHP

**Severity: worth fixing**

`SendFixedTimeAppointmentRemindersCommand.php:37-46` fetches all fixed-time profiles
with a non-null reminder time on every minute of every day, then filters the current
`HH:MM` in memory. Work grows with all fixed-time therapists, not only the few
scheduled for that minute. At scale, this is the first batch-query cost likely to
become visible.

### Finding 9.2 — Settings re-arm performs multiple queries and writes per appointment

**Severity: worth fixing**

The re-arm action loads a collection, then for each row performs an invalidate
update, `findForExecution()` with relations, an additional therapist/profile query
inside `arm()`, and usually another state write plus dispatch
(`RearmTherapistUpcomingRemindersAction.php:19-36`,
`AppointmentReminderService.php:68-70`). Future-day fixed-time appointments go
through the same work only for `armFixedTime()` to clear the token and defer to the
daily batch (`AppointmentReminderService.php:411-415`).

This is an O(n) loop with several database round trips per appointment. It is
correct but will make reminder-setting changes slower for therapists with large
upcoming schedules.

### Finding 9.3 — Recipient resolution repeats an eager-loaded patient query

**Severity: worth fixing**

`findForExecution()` already eager-loads `patient.user`
(`AppointmentReminderRepository.php:20-23`), but
`AppointmentReminderRecipientResolver` always calls
`findPatientRelationship()` and reloads the same patient/user
(`AppointmentReminderRecipientResolver.php:27-29`). Guardian lookup is legitimately
additional, but the normal direct-patient path pays a redundant query on every send
attempt.

### Finding 9.4 — The fixed-time appointment expression may not use existing indexes efficiently

**Severity: worth fixing**

The batch query filters on `(date + "time")`
(`AppointmentReminderRepository.php:89-94`). The schema has indexes around
therapist/date, therapist/status, and date/time/status, but no reviewed expression
index matching `date + time`. PostgreSQL may not be able to use the existing indexes
efficiently for the range expression as appointment volume grows. The query is also
PostgreSQL-specific.

### Finding 9.5 — The batch appointment loop itself does not have an N+1 relationship problem

**Assessment: clean**

`findUnsentScheduledForFixedTimeBatch()` does not eager-load relationships, but
`queueForFixedTimeBatch()` needs only appointment columns and the resolver. It does
not access therapist, patient, or location relationships. The command eager-loads
each matched profile's user once (`SendFixedTimeAppointmentRemindersCommand.php:40-42`).
Missing eager loads in this particular loop are therefore appropriate.

### Finding 9.6 — The batch's reported queued count can exceed actual dispatches

**Severity: worth fixing**

The command increments `$queued` after every non-throwing service call
(`SendFixedTimeAppointmentRemindersCommand.php:73-75`), while
`queueForFixedTimeBatch()` has several successful no-op returns
(`AppointmentReminderService.php:215-231`). The console summary can overstate work,
which reduces its usefulness during performance and operations investigations.

## Prioritized one-hour list

If given one hour, the practical order would be:

1. Define and test audit policy for clinic location, therapist name, and unusual
   callback-phone formats; stop claiming those fields are fully redacted unless
   they actually are.
2. Cover and correct the unsent walk-in-to-linked-patient transition without
   changing already-sent patient-only behavior.
3. Decide and document terminal token semantics for kill-switch skips and permanent
   failures; both currently leave dead armed-looking state.
4. Correct the stale same-calendar-day interface comment and the misleading batch
   queued count.
5. Remove the redundant direct-patient query and reduce the most obvious re-arm
   round trips if time remains.

The send-before-claim race is the highest concurrency risk, but it is intentionally
outside this project and is not a safe one-hour patch. Decomposing the 688-line
service is the main structural follow-up, but it should be a separately tested
refactor rather than squeezed into the same hour as behavioral fixes.
