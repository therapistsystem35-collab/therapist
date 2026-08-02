# Recon — Add Appointment + Background Job Lifecycle (End-to-End)

**Date:** 2026-07-28
**Mode:** Phase 1 read-only recon. No application code was edited, no migrations run, no commits made.
**Scope:** `AppointmentService::create()`, `AppointmentFieldGuard`, the reminder lifecycle
(`AppointmentReminderService` / `SendAppointmentReminderJob`), `CloseAppointmentAtEndTimeJob`,
`AppointmentScheduleStatusResolver`, DDD layering, and audit/PHI-redaction compliance.

Prior docs read as background (all verified against current code, not trusted blindly):

- `docs/najdi/audits/task-appointment-reminder-recon.md` (historical, superseded)
- `docs/najdi/audits/appointment-reminder-recon.md` (historical, superseded)
- `docs/najdi/audits/appointment-reminder-design.md` (design — marked "Implemented Jul 22, 2026")
- `docs/najdi/audits/task-appointment-location-type-recon.md` (2026-07-27, recon for a feature that
  has since shipped — see §9 below)

---

## 1. Creation path — `AppointmentService::create()`

File: `app/Domains/Appointments/Services/AppointmentService.php:38-91`

Confirmed behavior:

- **DB transaction**: the entire create body (repository insert, location-type audit log, auto-close
  scheduling, reminder arming) runs inside `DB::transaction()` (`AppointmentService.php:62-90`).
- **Patient-ownership 403**: when `patientId !== null`, the patient must belong to
  `therapist_id = $data->therapistId` or `abort_if($patient === null, 403)` fires
  (`AppointmentService.php:42-48`).
- **Injury-ownership 403**: when both `patientId` and `injuryId` are set, the injury must belong to
  the same patient's `user_id` or `abort_if(..., 403)` fires (`AppointmentService.php:50-56`). For a
  walk-in (`patientId === null`), any non-null `injuryId` is rejected with 403
  (`AppointmentService.php:58-60`) — an injury can never be attached to a guest row.
- **Walk-in vs linked-patient branching**: walk-in rows get `guest_patient_name` (trimmed) and
  `patient_id = null`; linked rows get `patient_id` and no ownership requirement on
  `guest_patient_name` (guard elsewhere enforces mutual exclusivity — see §2).
- **Forced `status = Scheduled`**: not in the service payload at all — enforced one layer down in
  `AppointmentRepository::create()` (`app/Domains/Appointments/Repositories/AppointmentRepository.php:126-132`),
  which force-sets `$data['status'] = AppointmentStatus::Scheduled->value` and
  `$data['workout_session_id'] = null` regardless of caller input. This matches the documented
  "repository is the last line of defense" contract exactly.
- After insert: an audit log `appointment.location_type.set` is written
  (`AppointmentService.php:78-84`), then `scheduleAutoClose()` (§5) and
  `reminderService->arm($appointment, 'create', $data->therapistId)` (§3) run in that order, then the
  row is refreshed and returned.

No discrepancy found versus the design doc for this section. One new-since-docs detail: `location_type`
is now a first-class column on both `CreateAppointmentData`/`UpdateAppointmentData` and is written and
audited on create/update (`AppointmentService.php:73-84`, `132-145`) — this feature has shipped since
`task-appointment-location-type-recon.md` (2026-07-27) was written; that recon's "not yet decided" framing
is stale for the DDD-flow question (see §9).

---

## 2. Field validation — `AppointmentFieldGuard`

File: `app/Domains/Appointments/Support/AppointmentFieldGuard.php`

| Rule | Constant / behavior | Location |
|---|---|---|
| Duration | `DURATION_MIN = 1`, `DURATION_MAX = 480` minutes | `AppointmentFieldGuard.php:14-16`, enforced `35-42` |
| Guest name max length | `GUEST_NAME_MAX = 150` (after `trim()`; blank-after-trim is allowed as "no guest name") | `AppointmentFieldGuard.php:18`, `44-61` |
| Notes max length | `NOTES_MAX = 5000` — **note: this constant is declared but not actually invoked anywhere inside `AppointmentFieldGuard` itself** (no `assertNotesLength()` method exists); it is only referenced from the Livewire layer (`Appointments.php`) for the HTML/Livewire `max:5000` rule, per `docs/[05] Najdi/audits/batch4-validation-findings.md:167` | `AppointmentFieldGuard.php:20` |
| Patient/guest mutual exclusivity | Exactly one of `patientId`/non-blank `guestPatientName` required; both or neither throws | `AppointmentFieldGuard.php:63-78` |
| Create-date-not-in-past | Only enforced in `assertValidForCreate()`, not `assertValidForUpdate()` — edits to past appointments remain allowed (intentional, for record correction) | `AppointmentFieldGuard.php:22-28`, `80-91` |

`assertValidForUpdate()` (`AppointmentFieldGuard.php:30-33`) only re-validates duration — it does not
re-check guest name length, mutual exclusivity, or date-not-in-past, which is correct since
`UpdateAppointmentData` never carries `patientId`/`guestPatientName` (those are immutable via a
dedicated path, per the service's own comment at `AppointmentService.php:93-98`).

**Cross-check against `docs/[05] Najdi/audits/batch4-validation-findings.md:164`** (fix-tracking doc,
not one of the four docs named in the task but the actual source of these exact values): the "Done" row
lists duration 1–480, guest name max 150 + non-blank-after-trim, mutual exclusivity, and create-only
date-not-in-past — **all four match current code exactly**. No drift found for this section.

---

## 3. Reminder lifecycle — `IAppointmentReminderService` / `AppointmentReminderService`

Files: `app/Domains/Appointments/Services/AppointmentReminderService.php`,
`app/Domains/Appointments/Interface/Services/IAppointmentReminderService.php`

### 3.1 Arm on create

`AppointmentService.php:87` calls `arm($appointment, 'create', $data->therapistId)` after
`scheduleAutoClose()`. Inside `arm()` (`AppointmentReminderService.php:34-112`):

1. **Gate not in the design doc** (see §3.5 below) — `hasAutomation()` / `isLockedOut()` short-circuit first.
2. Walk-in (`patient_id === null`): `clearJobId()` and return — **no dispatch, no audit** (`54-52` region, lines 49-53). Confirmed walk-ins are never armed.
3. Non-Scheduled status: clear token and return (defensive; not reachable on create since repository forces Scheduled).
4. `reminder_sent_at !== null`: return without re-arming (idempotency guard for the reconcile paths).
5. `<24h-away skip`: `if ($startAt->lt($now->copy()->addHours(24)))` (`AppointmentReminderService.php:68`) — **strictly less-than**, so exactly-24h is eligible, matching the design doc's rule. On skip: `clearJobId()` + audit `reminder.skipped_less_than_24h` with `appointment_id`, `trigger`, `appointment_start` (`70-81`). Confirmed this audit entry exists and fires exactly as documented.
6. Eligible: mint UUID, `setJobId()`, dispatch `SendAppointmentReminderJob::dispatch(...)->delay($remindAt)` where `$remindAt = $startAt->copy()->subHours(24)` (`85-92`) — i.e. **exactly `start − 24h`**, confirmed. Dispatch failure clears the token conditionally and rethrows (`93-97`), matching the design's "must not leave a token claiming a nonexistent job" rule.
7. Audit `reminder.armed` with `appointment_id`, `remind_at`, `trigger` (`101-111`).

### 3.2 Invalidate on cancel/missed/complete/delete

`AppointmentService::cancel()/markNoShow()/complete()/delete()` (`AppointmentService.php:190-267`)
all call `$this->reminderService->invalidate($id)` **after** the status write (or before the hard
delete for `delete()`), which calls `IAppointmentReminderRepository::clearJobId()`
(`AppointmentReminderRepository.php:30-35`) — this clears `reminder_job_id` only, **`reminder_sent_at`
is never touched by `invalidate()`**, confirmed preserved as delivery history exactly as the design
doc specifies.

### 3.3 Reset + re-arm on date/time change

`AppointmentService::update()` computes `$originalStart` before mutation and compares against
`$this->scheduleStartKey($updated)` after (`AppointmentService.php:107`, `165-170`). If the start
changed, `resetAndReconcileAfterStartChange($updated->id, $therapistId)` is called
(`AppointmentReminderService.php:119-130`), which does `resetState()` (clears **both**
`reminder_job_id` and `reminder_sent_at`, `AppointmentReminderRepository.php:45-53`) then re-arms
only if the refreshed row's status is Scheduled. A duration/type/injury/notes-only edit — where the
start key is unchanged — never calls this, so token and sent state are preserved, matching the design
doc.

### 3.4 Reconcile on restore-to-scheduled

`AppointmentService::confirm()` and `revertToScheduled()` (`AppointmentService.php:179-188`, `238-253`)
both call `reminderService->reconcileAfterRestore($id, $therapistId)`
(`AppointmentReminderService.php:132-141`), which re-fetches and calls `arm()` again — this naturally
reuses the "already sent for unchanged slot" idempotency guard in step 4 of §3.1, so a restore of an
already-delivered unchanged slot does not re-send. Confirmed matches design.

Note: per the design doc, `confirm()` has "no application Action or caller exists" — still true today;
grep across Actions/Filament confirms only `RescheduleToScheduledAction` is wired to a UI entry point.

### 3.5 Undocumented subscription/feature gate — FINDING

`AppointmentReminderService::arm()` opens with two guards **not mentioned anywhere in
`appointment-reminder-design.md`**:

```php
if (! $this->featureAccessService->hasAutomation((int) $appointment->therapist_id)) {
    return;
}

$therapist = User::query()->find((int) $appointment->therapist_id);

if ($therapist instanceof User && TherapistSubscriptionGuard::isLockedOut($therapist)) {
    return;
}
```
(`AppointmentReminderService.php:39-47`)

- `IFeatureAccessService::hasAutomation()` — `app/Domains/Subscriptions/Interface/Services/IFeatureAccessService.php:9`.
- `TherapistSubscriptionGuard::isLockedOut()` — `app/Domains/Therapists/Support/TherapistSubscriptionGuard.php:43-52`.

**This means a therapist without the automation plan feature, or a hard-locked-out (post-grace-period
expired) therapist, gets a completely silent no-op**: no token set, **no audit event of any kind**
(unlike the `<24h` skip, which does audit `reminder.skipped_less_than_24h`). A patient booked under
such a therapist simply never gets armed for a reminder, with zero trace in the audit log. This is a
gap relative to the design doc's stated audit contract (`appointment-reminder-design.md` §9, which
lists only `armed`/`sent`/`skipped_no_contact`/`skipped_less_than_24h`/`failed_final` as the exhaustive
event set) — a sixth silent-skip path exists in code with no corresponding audit event.

**Test coverage gap**: grepped `tests/Feature/Domains/Appointments/` and
`tests/Unit/Domains/Appointments/` for `hasAutomation` / `isLockedOut` — zero matches. The only tests
touching `hasAutomation()` are generic `FeatureAccessService`/`SubscriptionPlan` unit tests unrelated to
the appointment reminder flow. **The gating behavior inside `arm()` itself has no direct test
coverage** in the appointment domain test suite (`tests/Feature/Domains/Appointments/AppointmentReminderTest.php`
has no reference to either symbol).

### 3.6 Walk-ins never armed — confirmed

Confirmed via §3.1 step 2 and via `tests/Feature/Domains/Appointments/AppointmentReminderTest.php:177`
("never arms or audits reminder work for a walk-in appointment").

---

## 4. `SendAppointmentReminderJob`

File: `app/Domains/Appointments/Jobs/SendAppointmentReminderJob.php`

- **Dispatch timing**: minted in `AppointmentReminderService::arm()` at `$remindAt = $startAt->copy()->subHours(24)` (`AppointmentReminderService.php:86`, dispatched `91-92`) — confirmed `start − 24h` exactly.
- **`$tries = 3`** (`SendAppointmentReminderJob.php:25`), **`$timeout = 30`** (`:27`).
- **Backoff** `[60, 300]` via `backoff()` (`:32-35`) — matches the design doc's "60s before attempt 2, 300s before attempt 3."
- **Retry/final-failure flow** (`handle()`, `:42-80`): on `Throwable`, if `$attempt < $this->tries`, logs a warning (redacted via `LogRedactor::maskSensitiveSubstrings`, `:95`) and calls `$this->release($delay)`; on the final attempt, invokes `RecordAppointmentReminderFinalFailureAction` (wrapped in its own try/catch so a secondary audit failure doesn't escape), logs an error, then `$this->fail($failure)`. No throwable escapes `handle()`, matching the design doc's "worker not crashed" requirement.
- **Send-time guards**, all enforced inside `AppointmentReminderService::send()` (`AppointmentReminderService.php:143-153`), in the exact order specified by the design: row exists (`findForExecution`), `status === Scheduled`, `patient_id !== null`, `reminder_job_id === $jobId` (stale/replayed job detection), `reminder_sent_at === null`. Any guard failure returns silently — no delivery, no audit (confirmed intentional per design, since these are "obsolete/replayed job" cases, not user-facing failures).
- **Atomic mark-sent**: `markSentIfCurrent()` (`AppointmentReminderRepository.php:55-66`) is a single conditional `UPDATE ... WHERE id=? AND status='scheduled' AND reminder_job_id=? AND reminder_sent_at IS NULL`, returning `true` only if exactly 1 row was affected — this is the atomicity boundary preventing duplicate-send races, confirmed matches design intent.

### Queue isolation — confirmed, no bleed from the 2400s exports queue

- `config/queue.php:82-89` — a dedicated `exports` connection with `retry_after = 2400` (env
  `EXPORTS_QUEUE_RETRY_AFTER`), explicitly commented as "Kept separate from the 'redis' connection's
  retry_after (90s) so this does not affect the reservation window of every other job on the default
  queue." `SendAppointmentReminderJob` (like all other appointment jobs) does not call
  `onConnection()`/`onQueue()`, so it dispatches to the default `redis` connection
  (`config/queue.php:67-74`, `retry_after = 90`, env `REDIS_QUEUE_RETRY_AFTER`).
- **Worker process isolation confirmed**: `docker/queue-workers.sh` runs two separate `queue:work`
  processes in the `queue` container — `queue:work redis --queue=default --tries=3` and
  `queue:work exports --queue=exports --tries=1` — with an explicit comment explaining *why* one worker
  cannot safely cover both queues ("RedisQueue's retry_after is bound per connection instance, not per
  queue name"). `docker-compose.yml:67-74` wires this single `queue` service to
  `command: bash docker/queue-workers.sh`. This is exactly the separation item 4 of the task asked to
  verify — confirmed present and correctly reasoned about in the codebase's own comments.

---

## 5. `CloseAppointmentAtEndTimeJob`

File: `app/Domains/Appointments/Jobs/CloseAppointmentAtEndTimeJob.php`

- **Dispatch on create/reschedule**: `AppointmentService::scheduleAutoClose()` (`AppointmentService.php:339-349`) is called from `create()` (`:86`) and from `update()` only when the resolved status is Scheduled after a schedule change (`:161-163`) — confirmed both entry points arm a fresh `close_job_id` UUID.
- **Cancel/missed/reschedule clear `close_job_id`**: `cancel()` (`:205-207`), `markNoShow()` (`:220-222`), and `update()`'s unconditional clear-before-recompute (`:123-125`, "if not null, null it out" — happens on every update regardless of outcome, then `scheduleAutoClose()` re-arms it only if still Scheduled) all null the token before the status transition.
- **`$tries = 1`, no-retry-by-design**: `CloseAppointmentAtEndTimeJob.php:40` with docblock explicitly stating "Failure is acceptable — the appointment simply stays Scheduled and the therapist can complete it manually. No retries." Confirmed as intentional, distinct from the reminder job's `$tries = 3`.
- **Silent exit conditions** (`handle()`, `:52-72`): appointment not found → return; `status !== Scheduled` → return; `close_job_id !== $this->jobId` (stale token) → return. Only on all three guards passing does it force-set `status = Completed` and `close_job_id = null`. Confirmed matches doc.

---

## 6. Status resolution — `AppointmentScheduleStatusResolver`

File: `app/Domains/Appointments/Support/AppointmentScheduleStatusResolver.php`

- `afterScheduleChange(AppointmentStatus $current, CarbonInterface $endTime)` (`:19-30`): if `isTherapistConditioned($current)` (Cancelled or Missed, `:36-43`), the current status is returned unchanged — confirmed therapist-set Cancelled/Missed survive any date/time edit in `AppointmentService::update()` (`AppointmentService.php:150-153`).
- Otherwise (Scheduled or Completed), it auto-resolves off the end-time clock: past → Completed, future → Scheduled (`:27-29`). Only called from `update()` after a schedule-affecting field change, confirmed at `AppointmentService.php:150-158`.
- One nuance worth flagging: this resolver runs on **every** `update()` call, not just when date/time changed — so editing only `notes`/`type`/`injury_id` on an already-Completed-but-still-future row (edge case: a therapist marks something Completed then edits notes before its computed end time passes) would flip it back to Scheduled via this clock-check, since Completed is not therapist-conditioned. This is consistent with the domain's documented "Completed can be reverted... same flexibility" transition model (`AppointmentStatus.php:61-68`), not a bug, but worth noting as an edit-side-effect a reader might not expect from a "notes-only" edit.

---

## 7. DDD compliance check

Confirmed layering for the full create → reminder → close lifecycle:

- **Actions are thin one-liners** delegating straight to the service interface, no business logic: `CreateAppointmentAction.php:17-20`, `RescheduleAppointmentAction.php:30-33`, `CancelAppointmentAction.php:18-21`, `MarkNoShowAction.php:18-21`, `CompleteAppointmentAction.php:18-21`, `DeleteAppointmentAction.php:18-21`, `RescheduleToScheduledAction.php:24-27`, `SendAppointmentReminderAction.php:15-18`, `RecordAppointmentReminderFinalFailureAction.php:16-28`.
- **Interfaces + `AppointmentServiceProvider` bindings present** for all five appointment-domain contracts: `IAppointmentRepository`, `IAppointmentService`, `IAppointmentReminderRepository`, `IAppointmentReminderService`, `IAppointmentReminderRecipientResolver` (`app/Providers/AppointmentServiceProvider.php:23-34`).
- **Livewire/Filament entry points route only through Actions**: grepped `app/Filament/Physio/Pages/Appointments.php` and `app/Filament/Physio/Patients/Pages/PatientProfile.php` for all seven mutation Actions — every create/reschedule/cancel/complete/no-show/restore/delete call is `app(XAction::class)->execute(...)` (`Appointments.php:792,1229,1274,1462,1476,1490,1526,1540`; `PatientProfile.php:808`). No direct `AppointmentSchedule::update()`/`->save()` mutation calls found in either file.
- **Minor leak (read-only, not part of the create/job flow)**: `Appointments.php:1390-1397` and `:1414-1423` run a direct `AppointmentSchedule::query()->where(...)->count()` inline in the Livewire page to compute a "visit number" badge, bypassing the repository layer. This is read-only display logic, not a mutation, so it doesn't violate the create/status/reminder lifecycle being audited here, but it is technically business logic (an ordinal-count rule with its own explanatory comment) living in the Filament component rather than a repository/service method. Flagged for awareness, not a blocker for this recon's scope.
- No business logic leak found in the reminder or close-job jobs themselves — both delegate to Actions/Services (`SendAppointmentReminderJob.php:48-49`), except `CloseAppointmentAtEndTimeJob`, which does query/mutate `AppointmentSchedule` directly inside the job (`CloseAppointmentAtEndTimeJob.php:54,68-71`). This is the same pattern flagged in `appointment-reminder-recon.md` §2 ("The job itself reads and writes `AppointmentSchedule` directly... Future reminder delivery must borrow only its trigger/supersession lifecycle and still use the required Actions → Services → Repositories path") — confirmed still true today, and confirmed the reminder job was deliberately built differently (through `SendAppointmentReminderAction` → `IAppointmentReminderService`) specifically to avoid repeating this pattern. `CloseAppointmentAtEndTimeJob`'s direct-model-access remains an existing, unremediated architecture inconsistency, not something introduced by the reminder work.

---

## 8. Audit trail

- Reminder lifecycle audits all route through `IAuditLogService::log()` (constructor-injected into `AppointmentReminderService`, `AppointmentReminderService.php:30`): `reminder.armed` (`:101-111`), `reminder.skipped_less_than_24h` (`:70-81`), `reminder.sent` (`:192-204`), `reminder.skipped_no_contact` (`:159-165`), `reminder.failed_final` (`:219-230`). No inline `AuditLog::create()` calls exist in the Appointments domain reminder path — confirmed clean.
- `AppointmentService::create()`/`update()` also inject `IAuditLogService` directly now (`AppointmentService.php:30`) and log `appointment.location_type.set` / `appointment.location_type.changed` (`:78-84`, `137-145`) — this is new since `task-appointment-location-type-recon.md` was written, which explicitly said "`AppointmentService::create()`/`update()` do not currently inject or call it at all... worth confirming with Najdi." **That open question has since been resolved in code** — the dependency was added and it is used, narrowly scoped to `location_type` changes only (create/update do not audit any other field changes, e.g. duration/notes/type edits produce no audit row).
- `AuditLogService::log()` itself (`app/Domains/System_Loggings/Services/AuditLogService.php:16-37`) is the single canonical write path (`AuditLog::query()->create(...)`) — this is the intended service-owned write, not a bypass.
- **FINDING — inline `AuditLog::create()` outside the Appointments domain**: `app/Domains/PatientPortal/Jobs/AutoDeclineStalePendingReportsAccessJob.php:35` calls `AuditLog::create([...])` directly, bypassing `AuditLogService`. This is not part of the appointment create/reminder/close-job flow itself, but it is the same anti-pattern this task's item 8 asks to flag, and it was already called out as a known legacy issue in `appointment-reminder-recon.md` ("`patient.reports_access_auto_declined` — Cron auto-decline (inline AuditLog in job — legacy)"). Confirmed still present, unfixed, as of this recon. Per instructions, not touched.
- **FINDING — undocumented silent-skip path with no audit event**: see §3.5 — the `hasAutomation()`/`isLockedOut()` gate in `arm()` produces zero audit trail on skip, unlike every other skip branch in the same method.

---

## 9. PHI / logging / caching findings

- **`LogRedactor`** (`app/Core/Logging/LogRedactor.php`) is consistently used at every point PHI-adjacent data could reach a log in this flow: `SendAppointmentReminderJob::writeLog()` masks the exception message (`:95`); `AppointmentReminderService::recordFinalFailure()` masks the failure message before auditing (`:228`); `WhatsAppChannel::send()` masks the Twilio exception message before logging to the `logbull` channel (`app/Domains/Automation/Channels/WhatsAppChannel.php:53`). No raw phone number or patient name is ever passed into `Log::` calls in this flow — confirmed by reading every `Log::`/`log()` call reachable from `AppointmentReminderService`, `SendAppointmentReminderJob`, and `WhatsAppChannel`.
- The one place PHI (recipient name, phone) legitimately leaves the redaction boundary is the Twilio `contentVariables` payload itself (`WhatsAppChannel.php:47`) — this is the intended external delivery channel, not a logging surface, so it is out of `LogRedactor`'s scope by design.
- Audit `new_values` payloads for reminder events (`AppointmentReminderService.php:74-79`, `106-110`, `163-164`, `196-203`, `223-229`) contain only appointment IDs, timestamps, trigger names, channel/attempt/template metadata — **never** raw phone numbers or patient names, matching the design doc's "never include raw phone values" rule (`appointment-reminder-design.md` §9).
- **No encrypted field caching in Redis found for this flow**: `AppointmentSchedule` (`app/Domains/Appointments/Models/AppointmentSchedule.php:49-59`) has no `encrypted` casts at all — `status`/`type`/`location_type` are enum casts, `date` is a date cast, `duration` is an integer, `reminder_sent_at` is a datetime. The only Redis-cached value from the Appointments repository is `countThisWeekCached()` (`AppointmentRepository.php:283-293`), which caches a bare integer count under key `therapist:{id}:appt_this_week_count` for 30 seconds — no PHI, no encrypted field, nothing patient-identifying in the cached value or key.

---

## Summary of discrepancies / findings (not fixed, per read-only mandate)

1. **Undocumented gate, no audit** (§3.5): `AppointmentReminderService::arm()` checks `IFeatureAccessService::hasAutomation()` and `TherapistSubscriptionGuard::isLockedOut()` before anything else. Neither appears in `appointment-reminder-design.md`. Skipping here produces **no audit event** at all (contrast with the `<24h` skip, which does audit), and has **no test coverage** in the appointment domain's own test files.
2. **`NOTES_MAX` unused inside `AppointmentFieldGuard`** (§2): the constant exists but no method in the guard enforces it; enforcement lives only in the Livewire layer, so a direct/API-style call to `AppointmentService::create()`/`update()` bypassing the Livewire form could persist notes longer than 5000 chars. (This mirrors a broader class of Livewire-only validation gaps already documented in `docs/[05] Najdi/audits/batch4-validation-findings.md`.)
3. **Inline `AuditLog::create()`** persists in `app/Domains/PatientPortal/Jobs/AutoDeclineStalePendingReportsAccessJob.php:35` — outside the appointment flow, but the same anti-pattern item 8 asks to flag; already known/legacy, still unfixed.
4. **`CloseAppointmentAtEndTimeJob` reads/writes `AppointmentSchedule` directly**, bypassing the repository — a pre-existing, known architecture inconsistency (documented in `appointment-reminder-recon.md`), not introduced by this recon, not remediated.
5. **Minor read-only DDD leak**: visit-number computation queries `AppointmentSchedule` directly inside `app/Filament/Physio/Pages/Appointments.php:1390-1423` instead of via the repository — read-only, cosmetic, not part of the create/reminder/close-job mutation path.
6. **Stale open question resolved**: `task-appointment-location-type-recon.md`'s question about whether `AppointmentService` should gain an `IAuditLogService` dependency has been answered in code — it now has one, scoped narrowly to `location_type` changes.

No PHI-redaction violations found in the reminder/close-job logging paths; no encrypted-field Redis caching found in this flow.
