# Appointment Reminder Stale-Time Bug — Phase 1 Audit

> **Historical — superseded:** This audit describes an earlier appointment/subscription reminder state (template variable counts, send timing, and resend suppression may differ from today). For the current integrated behavior, see [`reminder-flow-final-verification.md`](./reminder-flow-final-verification.md) (2026-09-11).

**Audit date:** 2026-09-09  
**Scope:** Read-only recon of appointment create → update/reschedule → reminder arm/invalidate → delayed job → Twilio variable binding. No code changes.  
**Environment:** Local Docker (`myproject-app-1`, DB `therapist`, timezone `Asia/Beirut`).

---

## Executive summary

The reminder pipeline **does not embed appointment time in the queue job payload**. `SendAppointmentReminderJob` carries only `(appointmentId, jobId)`; Twilio `{{2}}` is built from a **fresh DB read at send-time** in `AppointmentReminderService::send()` → `buildReminderVariables()`.

A controlled tinker reproduction (create → reschedule 14:30 → 16:00 → simulate send) confirms the **standard reschedule path works**: DB time updates, `reminder_job_id` rotates, the stale token no-ops, and the current token sends `{{2}} = "4:00 PM"` matching `16:00:00` in `appointment_schedules.time`.

**We did not reproduce stale `{{2}}` on the happy path.** Given the architecture, a WhatsApp message showing the *old* clock time after a *successful* DB reschedule should only occur if:

1. The reminder **already fired before** the reschedule (correct for the old slot; no re-arm if `< 24h` away), or  
2. The **DB row still holds the old time** at send (persistence/UI failure, not send-path caching), or  
3. The therapist changed **date only** (or moved to the same clock time) — `{{2}}` is **time-only**; there is no date variable in the template contract, or  
4. A **race** at the exact reminder-fire instant (unconfirmed; narrow window).

The highest-confidence **flow defects** related to reschedule are about **delivery timing and orphaned Redis jobs**, not cached time literals: when start changes, reset clears the correlation token but **does not delete** the old delayed Redis entry (by design — stale jobs self-no-op). If `resetAndReconcileAfterStartChange()` is **not** invoked, an old job can still fire at the **old** `remind_at` wall clock; however it would still read **live** `appointment.time` and put that into `{{2}}`.

**Intersection with `{{4}}`/`{{5}}` location work:** Same send path (`buildReminderVariables()` lines 414–437). Calendar drag previously cleared `therapist_location_id` (Sept 2026 audit F1); **current code preserves it** (`Appointments.php:909–911`). Location fallback bugs can affect `{{4}}`/`{{5}}` but not `{{2}}` unless misreported as a “time” issue.

---

## Phase 1 — Create path (baseline)

### Entry point

| Step | Location |
|------|----------|
| UI: form save | `App/Filament/Physio/Pages/Appointments.php:1491–1505` → `CreateAppointmentAction` |
| UI: patient chain | `App/Filament/Physio/Patients/Concerns/ManagesPatientAppointmentBooking.php:265` → `CreateAppointmentAction` |
| Action | `App/Domains/Appointments/Actions/CreateAppointmentAction.php:30–32` → `AppointmentService::create()` |
| Service | `App/Domains/Appointments/Services/AppointmentService.php:39–107` |

### Scheduling mechanism

**Per-appointment delayed queue job — not cron polling.**

No appointment-reminder entries in `routes/console.php`. The scheduler container runs subscription/maintenance commands only.

Arming logic (`AppointmentReminderService::arm()`, lines 45–155):

1. Gates: automation feature, subscription lockout, `patient_id`, `Scheduled` status, `reminder_sent_at IS NULL`.
2. **Relative mode (default):** `remindAt = startAt − 24 hours`; skip if `startAt < now + 24h` (`lines 111–126`).
3. **Fixed-time mode:** `remindAt = (appointment.date − 1 day) + therapist.reminder_time` in app timezone (`armFixedTime()`, lines 320–401).
4. Mint UUID → persist `reminder_job_id` → `SendAppointmentReminderJob::dispatch($id, $jobId)->delay($remindAt)`.

### Job payload at schedule-time

```46:49:app/Domains/Appointments/Jobs/SendAppointmentReminderJob.php
    public function __construct(
        public readonly int $appointmentId,
        public readonly string $jobId,
    ) {}
```

**No appointment time, date, or template variables are serialized.** Delay is computed from live appointment row at arm-time and stored in the queue driver's delayed set (Redis `queues:default:delayed` in production).

### DB columns

Migration `database/migrations/2026_07_22_000001_add_reminder_state_to_appointment_schedules_table.php`:

- `reminder_job_id` (nullable UUID correlation token)
- `reminder_sent_at` (nullable timestamp)

Appointment `date` + `time` live on `appointment_schedules` (migration `2026_04_29_000033`, `time` column type `time`).

---

## Phase 2 — Update / reschedule path

### All mutation entry points

| Entry | Calls | Reminder hook |
|-------|-------|---------------|
| Form edit | `Appointments.php:1465–1480` → `RescheduleAppointmentAction` | `AppointmentService::update()` |
| Calendar drag | `Appointments.php:841–844` → `persistCalendarReschedule()` | same |
| Calendar resize | `Appointments.php:858–861` → `persistCalendarReschedule()` | same |
| Patient booking | Create only — no reschedule | — |
| Status: cancel / complete / no-show / delete | `ManagesAppointmentDetail.php` → respective Actions | `invalidate()` |
| Revert to scheduled | `RescheduleToScheduledAction` → `revertToScheduled()` | `reconcileAfterRestore()` |
| Therapist reminder timing settings | `UpdateTherapistReminderTimingAction` → `RearmTherapistUpcomingRemindersAction` | bulk invalidate + re-arm |
| Therapist display name settings | `UpdateTherapistReminderDisplayNameAction` | **no re-arm** (name read at send-time) |

**No Filament Resource** under `app/Filament/**/Resources/**Appointment**`.  
**No Appointment observer** for reminders (`AppointmentScheduleAnalyticsObserver` only busts analytics cache).

### Reset trigger condition

```216:221:app/Domains/Appointments/Services/AppointmentService.php
        if ($patientChanged || $originalStart !== $this->scheduleStartKey($updated)) {
            $this->reminderService->resetAndReconcileAfterStartChange(
                $updated->id,
                $therapistId,
            );
        }
```

Start key (`lines 461–464`):

```php
$appointment->date->format('Y-m-d') . ' ' . substr((string) $appointment->time, 0, 8);
```

**Re-arm fires when:** `date`, `time`, or patient/guest assignment changes.  
**Re-arm does NOT fire when:** duration, type, notes, `location_type`, or `therapist_location_id` alone change.

### Reset + re-arm behavior

```162:173:app/Domains/Appointments/Services/AppointmentReminderService.php
    public function resetAndReconcileAfterStartChange(int $appointmentId, ?int $actorId = null): void
    {
        $this->repository->resetState($appointmentId);  // clears reminder_job_id AND reminder_sent_at

        $appointment = $this->repository->findForExecution($appointmentId);

        if ($appointment !== null && $appointment->status === AppointmentStatus::Scheduled) {
            $this->arm($appointment, 'reschedule', $actorId);
        }
    }
```

- Clears old token (invalidates orphaned Redis jobs — they no-op at send).
- Clears `reminder_sent_at` (allows re-send after reschedule even if previously sent).
- Re-arms only if still `Scheduled` and eligibility gates pass.

### Invalidate-only paths

| Transition | Method | Effect on reminder |
|------------|--------|-------------------|
| Complete | `invalidate()` | Clears `reminder_job_id` only |
| Cancel / no-show / delete | `invalidate()` | Clears token; delete removes row |
| Auto-close | **None** (`CloseAppointmentAtEndTimeJob` bypasses service) | Pending job no-ops on `status !== Scheduled`; token may remain set |

### Suspect areas — verdict

| Suspect | Verdict |
|---------|---------|
| Stale time literal in job payload | **Ruled out** — payload is ID + token only |
| Orphaned delayed Redis jobs | **Confirmed pattern** — not deleted; invalidated via token mismatch at send (`send()` line 193) |
| Denormalized reminder time column | **Ruled out** — none; only `date`/`time` on appointment row |
| Redis cache of appointment data | **Ruled out for send path** — `findForExecution()` queries DB; Filament cache keys are dashboard stats only (`Appointments.php:1585–1600`) |
| Model `updated` observer for reminders | **Ruled out** — none wired |
| `resetAndReconcile` skipped on time change | **Ruled out on standard paths** — Pest + tinker confirm rotation when time changes |
| Direct repository bypass | **Same-pattern risk** — no standard UI path; would still send **live** DB time (see reproduction §2.6c) |

### Calendar / FullCalendar time handling

- JS: `resources/js/filament/appointments-calendar.js:306–310` — `formatDropDateTime()` uses browser-local `getHours()`/`getMinutes()` (no UTC conversion).
- PHP: `persistCalendarReschedule()` normalizes `HH:MM` → `HH:MM:00` (`Appointments.php:892–896`).
- **F1 (Sept 2026 audit) resolved:** drag/resize now passes `therapistLocationId` from existing row (`Appointments.php:909–911`); covered by `AppointmentsPageTest.php:786–810`.

---

## Phase 2.6 — Reproduction evidence (Tinker, read-only, rolled back)

Command: `docker compose exec app php artisan tinker` inside transaction + `Carbon::setTestNow(2026-09-01 10:00 Asia/Beirut)`.

Helper: `assignTherapistBasicAutomationPlan()` from `tests/Unit/Domains/Support/helpers.php`.

### 2.6a — Standard create → reschedule → send (happy path)

| Stage | `time` (DB) | `reminder_job_id` | Queue delay (relative) | Send result |
|-------|-------------|-------------------|------------------------|-------------|
| After create | `14:30:00` | `22aa0e09-…` | `2026-09-09 14:30:00` (start − 24h) | — |
| After reschedule to `16:00:00` | `16:00:00` | `554bd1cf-…` (**changed**) | `2026-09-09 16:00:00` (**updated**) | — |
| Stale token send (`22aa0e09-…`) | `16:00:00` | (current token) | — | **0 messages** (no-op) |
| Current token send (`554bd1cf-…`) | `16:00:00` | cleared after send | — | **`{{2}} = "4:00 PM"`** |

`scheduleStartKey`: `"2026-09-10 14:30:00"` vs `"2026-09-10 16:00:00"` → not equal → reset invoked.

### 2.6b — Fixed-time mode reschedule (same day, time change)

Therapist `reminder_mode = fixed_time`, `reminder_time = 20:00:00`. Reschedule `14:30 → 16:00` same date:

- `reminder_job_id` **rotated** (old `0aa664e0-…` → new `9e6500b0-…`)
- DB `time = 16:00:00`

Fixed-time delay depends on **appointment date**, not clock time — same-day time-only change re-queues at the **same** `remind_at` (previous calendar day at 20:00) but with a **new token**; stale job no-ops.

### 2.6c — Repository bypass without reminder reset (risk simulation)

Direct `AppointmentRepository::update()` changed `time` to `16:00:00` **without** calling `resetAndReconcileAfterStartChange()`:

- Original token still matched when send was invoked immediately.
- **`{{2}} = "4:00 PM"`** (new DB time) — **not** `2:30 PM`.

**Conclusion:** Even when the delayed job is **not** re-queued, message content follows the **live DB row**, not the delay computed at arm-time. A stale **clock time in WhatsApp** implies the DB still held the old time when `send()` ran, or the user received an **earlier** send.

### 2.6d — Feature gate note

Without `assignTherapistBasicAutomationPlan()`, create returns `reminder_job_id = null` and skips arming (`reminder.skipped_feature_gate`). Not related to stale time after reschedule, but explains empty `reminder_job_id` rows in dev DB.

---

## Phase 3 — Send path

### Job execution chain

```
SendAppointmentReminderJob::handle()          [Jobs/SendAppointmentReminderJob.php:51–88]
  → SendAppointmentReminderAction::execute()    [Actions/SendAppointmentReminderAction.php:15–18]
    → AppointmentReminderService::send()        [Services/AppointmentReminderService.php:186–261]
      → findForExecution()                      [Repositories/AppointmentReminderRepository.php:16–24]
      → buildReminderVariables()                [Services/AppointmentReminderService.php:414–437]
      → WhatsAppChannel::send()                 [Automation/Channels/WhatsAppChannel.php:52–56]
```

### Send-time guards (`send()`, lines 190–196)

Aborts (no Twilio call) when:

- Row missing, not `Scheduled`, no `patient_id`
- `reminder_job_id !== $jobId` (stale orphaned job)
- `reminder_sent_at !== null` (already delivered)

### Twilio template binding

**SID selection** — env-driven, not hardcoded:

```27:44:app/Domains/Appointments/Services/AppointmentReminderTemplateResolver.php
        [$configKey, $templateName] = match ($locationType) {
            AppointmentLocationType::Clinic => [
                'services.twilio.whatsapp_appointment_reminder_template',
                'theralink_appointment_reminder',
            ],
            AppointmentLocationType::Private => [
                'services.twilio.whatsapp_appointment_reminder_private_template',
                'theralink_appointment_reminder_private',
            ],
        };
```

Production SIDs (`HXaf357a2ff03bae92f5d0bdfcbf119e15` clinic, `HX5bedc639db9d951484e7e327eb4911fc` private) come from `.env` via `config/services.php:47–54`.

**Variable assembly:**

| Var | Source | Line ref |
|-----|--------|----------|
| `{{1}}` | Recipient name (patient or guardian) | `:419–421` |
| `{{2}}` | `Carbon::parse((string) $appointment->time)->format('g:i A')` | `:421` |
| `{{3}}` | `reminder_display_name` or therapist full name | `:416–422` |
| `{{4}}` | Clinic location line **or** private contact phone | `:425–434` |
| `{{5}}` | Clinic phone fallback chain | `:435` (clinic only) |

**`{{2}}` uses time column only — no appointment date** in any variable. Rescheduling to a different day while keeping the same clock time yields an unchanged `{{2}}`.

### Queue / worker config

- Worker: `docker/queue-workers.sh` — `queue:work redis --queue=default`
- Rate limit: `AppServiceProvider.php:417–422` — 25/sec `appointment-reminders`
- `config/queue.php`: all connections `after_commit => false` (create arms inside `DB::transaction()` but delay is 24h+ — not a practical stale-read issue)

### Cancel / no-show / restore flows

| Flow | Orphaned job risk | Stale `{{2}}` risk |
|------|-------------------|-------------------|
| Cancel / no-show / delete | Token cleared; job no-ops | **None** — job exits on status |
| Complete (manual) | Token cleared | **None** |
| Auto-complete (`CloseAppointmentAtEndTimeJob`) | Token **not** cleared (F3) | **None** — status guard; token may linger |
| Revert to scheduled | `reconcileAfterRestore()` re-arms if unsent | Send uses live DB |
| Reschedule after send + `< 24h` | reset clears sent marker; arm skips | **No new send** — by design |

---

## Findings inventory

### Confirmed (reproduced or directly evidenced)

| ID | Finding | Location | Evidence |
|----|---------|----------|----------|
| C1 | Job payload never contains time | `SendAppointmentReminderJob.php:46–49` | Code + tinker |
| C2 | `{{2}}` built from live DB at send | `AppointmentReminderService.php:186–188, 421` | Code + tinker §2.6a |
| C3 | Reschedule rotates token + re-queues when start changes | `AppointmentService.php:216–221`, `AppointmentReminderService.php:162–173` | Tinker §2.6a; `AppointmentReminderTest.php:207–235` |
| C4 | Stale token send no-ops | `AppointmentReminderService.php:193–195` | Tinker §2.6a (0 messages) |
| C5 | Orphaned Redis jobs not deleted; invalidated by token | `AppointmentReminderRepository.php:49–56`, design doc §2 | Architecture |
| C6 | No cron-based reminder polling | `routes/console.php` | Grep |

### Same pattern, unconfirmed in production

| ID | Finding | Location | Risk |
|----|---------|----------|------|
| U1 | Race: job starts after DB time update but **before** `resetState()` in same request | `AppointmentService.php:168–221` | Would send **new** time at **old** fire time — wrong **when**, not old `{{2}}` |
| U2 | Race: job starts before DB time update with matching token | narrow window | Could send old `{{2}}` if DB not yet updated |
| U3 | Auto-close leaves `reminder_job_id` set | `CloseAppointmentAtEndTimeJob.php:52–72` | Job no-ops; cosmetic DB state |
| U4 | `{{2}}` has no date — date-only reschedule with same clock | `AppointmentReminderService.php:421` | User-perceived “stale time” |
| U5 | Reminder sent before reschedule; no second send if `< 24h` | `arm()` lines 111–126 | Expected product behavior |
| U6 | Direct repository/API bypass of `AppointmentService::update()` | No UI path found | Would skip re-queue; content still live DB (§2.6c) |
| U7 | Fixed-time mode: `remind_at` ignores appointment clock time | `armFixedTime()` lines 352–355 | Wrong **delivery** wall clock on date moves; `{{2}}` still live |

### Ruled out for stale `{{2}}`

- Cached appointment reads in send path  
- Denormalized reminder time column  
- Twilio template caching variables from arm-time  
- Filament dashboard cache affecting send  
- Appointment Eloquent observer missing reminder hook (never existed by design)

---

## Root cause assessment

**There is no single line where appointment time is captured into the queue payload and later reused for `{{2}}`.** The implementation intentionally re-fetches at send-time (design: `docs/[12] najdi/audits/appointment-reminder-design.md` §2–5).

For the reported symptom (**WhatsApp shows old appointment time after reschedule**), the most plausible explanations ranked:

1. **Reminder delivered before reschedule** — token was consumed; reschedule does not retroactively change an already-sent message. If the new slot is `< 24h` away, no replacement is armed (`reminder.skipped_less_than_24h`).

2. **Template contract gap (`{{2}}` is time-only)** — moving Tue 2:00 PM → Thu 2:00 PM produces identical `{{2}}`. Patients may describe this as “old time” when they mean “wrong day/context.”

3. **DB row not updated** — UI showed new slot (calendar/Livewire) but persistence failed or user edited a different row. Send path faithfully reads whatever is in `appointment_schedules.time`.

4. **Wrong delivery timing mistaken for wrong time** — if `resetAndReconcileAfterStartChange()` were skipped while DB time **did** update (hypothetical bypass), the job would fire at the **old** `remind_at` but still embed the **new** clock in `{{2}}` (§2.6c). This does not match “old time in body” unless paired with (3).

5. **Micro-race at fire time (U2)** — unconfirmed; would require job execution in the instant before `repository->update()` commits.

---

## Fix options (implementation gated — not executed here)

Ranked by risk / effort:

### Option A — Defense in depth: always derive `{{2}}` from `startAt()` (Low effort, low risk)

Use the same `date + time + timezone` composition as arming (`startAt()`, lines 403–408) instead of parsing `time` alone (`line 421`). Does not fix date-not-in-template but eliminates any hypothetical driver/format skew on the `time` column.

### Option B — Harden reschedule: cancel+requeue explicitly on every start change (Medium effort, medium risk)

Keep token invalidation but additionally attempt Redis delayed-job removal (or use unique job IDs per queue driver). Reduces orphaned jobs firing at wrong wall-clock (even though they no-op or send live time). Higher operational complexity; queue-driver-specific.

### Option C — Add date to template + variables (Product + medium effort)

Extend Twilio templates with `{{date}}` (new variable index), populate from `$appointment->date`, re-arm not required for content. Fixes user confusion on date moves. Requires Twilio template approval + env SID rollout — **same program as `{{4}}`/`{{5}}` location work but separate template change**.

### Option D — Observer / transactional reorder (Medium effort)

Wrap `AppointmentService::update()` in a transaction; call `resetAndReconcileAfterStartChange()` **before** persisting start fields, or use `afterCommit()` dispatch for arm. Closes U1/U2 race windows. Does not alone fix template date gap.

**Recommendation for Phase 2 implementation prompt:** Start with **Option A + D** (code-only, no Twilio change) if engineering wants a quick hardening pass; pursue **Option C** if product confirms date-only moves are in the bug reports. Option B only if ops logs show high volumes of stale-token job executions.

---

## Intersection with `{{4}}`/`{{5}}` location variable work

| Topic | Same code path? | Notes |
|-------|-----------------|-------|
| Variable binding | **Yes** — `buildReminderVariables()` | Single method for all vars |
| Template SID selection | **Yes** — `AppointmentReminderTemplateResolver` | Clinic vs private |
| Calendar drag location wipe | **Was** F1; **fixed** in current `Appointments.php:909–911` | Affects `{{4}}`/`{{5}}`, not `{{2}}` |
| Clinic location soft-delete fallback | **Yes** — `findForExecution()` without `withTrashed()` on `therapistLocation` | F6 in Sept 2026 flow review; location vars only |

Stale **time** and stale **location** share the send pipeline but have **different failure modes**: time comes from appointment row columns; location comes from `therapist_location_id` + related models with fallback logic.

---

## File index (critical paths)

| Concern | File:lines |
|---------|------------|
| Arm + dispatch | `AppointmentReminderService.php:45–155, 320–401` |
| Send + `{{2}}` | `AppointmentReminderService.php:186–261, 414–437` |
| Reset on reschedule | `AppointmentReminderService.php:162–173` |
| Update trigger | `AppointmentService.php:118–224, 461–464` |
| Create → arm | `AppointmentService.php:100–104` |
| Status → invalidate | `AppointmentService.php:294–381` |
| Job handle | `SendAppointmentReminderJob.php:51–88` |
| Repository / DB | `AppointmentReminderRepository.php:16–90` |
| Twilio send | `WhatsAppChannel.php:52–56` |
| Template SID | `AppointmentReminderTemplateResolver.php:27–44` |
| Form reschedule | `Appointments.php:1465–1480` |
| Calendar reschedule | `Appointments.php:875–916`, `appointments-calendar.js:191–255` |
| Bulk re-arm | `RearmTherapistUpcomingRemindersAction.php:18–38` |
| Feature tests | `tests/Feature/Domains/Appointments/AppointmentReminderTest.php` |

---

## Phase 1b — Incident Trace

**Trace date:** 2026-09-09  
**Status:** **Inconclusive — no specific incident identified.** Pattern-based queries run against available non-production data; no scenario (1–4) confirmed for the original bug report.

### Inputs from Najdi

**Not provided in this conversation.** To run Phase 1 single-incident trace, need at least one of:

| Input | Status |
|-------|--------|
| Patient / therapist name or appointment ID | **Missing** |
| Approximate WhatsApp receive date/time | **Missing** |
| Message `{{2}}` shown vs corrected appointment time | **Missing** |
| One-off vs recurring report | **Missing** |
| Production DB / LogBull access for this task | **Not granted** |

Proceeding with Phase 2 pattern-based checks only.

### Schema confirmation (vs prompt template)

The prompt’s `appointments` + join example does **not** match live schema. Verified against migrations and local DB:

| Prompt assumed | Actual |
|----------------|--------|
| `appointments` table + `appointment_schedules` join | **Single table:** `appointment_schedules` (`database/migrations/2026_04_29_000033_create_appointment_schedules_table.php`) |
| `s.date`, `s.time` on schedule | **`date` (`date`) + `time` (`time`) on `appointment_schedules`** |
| `reminder_job_id`, `reminder_sent_at` | Added by `database/migrations/2026_07_22_000001_add_reminder_state_to_appointment_schedules_table.php` |
| `therapist_id` → `therapist_profiles.id` (stale DB reference) | **FK → `users.id`** (live migration) |

Correct read-only row query:

```sql
SELECT id, therapist_id, patient_id, status, date, time, duration,
       reminder_job_id, reminder_sent_at, created_at, updated_at
FROM appointment_schedules
WHERE id = :id;
```

### Audit-log coverage gap (critical for incident trace)

`AppointmentService::update()` does **not** write audit rows for `date`/`time` changes — only `appointment.location_type.*` and `appointment.patient.changed` (`AppointmentService.php:92–98, 170–196`; also `appointment-flow-review-2026-09-03.md` F2).

**Implication:** Step “pull every update event with before/after date/time” from the prompt **is not possible** from `audit_logs` alone. Start-time history can only be inferred from:

- `reminder.*` audit rows that include `appointment_start` (e.g. `reminder.skipped_less_than_24h`, `reminder.skipped_fixed_time_passed`)
- `reminder.armed` rows with `remind_at` (delay target, not the formatted `{{2}}` value)
- `appointment_schedules.updated_at` (any column change — not time-specific)

`reminder.sent` audit rows store `appointment_id`, template SID, channel — **not** the `{{2}}` value sent (`AppointmentReminderService.php:246–259`).

### Data sources queried (read-only)

| Source | Target | Result |
|--------|--------|--------|
| PostgreSQL | `therapist_testing` | **0 appointments**, 0 reminder audits — empty DB |
| PostgreSQL | `therapist` (local dev) | **81 appointments**, **4** with `reminder_sent_at`, **25** `reminder.*` audit rows |
| PostgreSQL | `failed_jobs` | **0** `SendAppointmentReminderJob` failures |
| LogBull | `http://logbull:4005` (in-container) | **Unavailable** — `logbull` service not in running Compose stack (`app`, `nginx`, `postgres`, `queue`, `redis`, `scheduler` only) |
| LogBull | `http://localhost:4005` (host) | **Connection timeout** — no tunnel/service |
| LogBull disk | `./logbull-data/` | Directory exists (OpenSearch data from Jul/Sep 2026) but **no live API** to query without starting LogBull |

**Production data was not queried** — no explicit go-ahead in this conversation.

### Phase 2 pattern queries — results

#### P1 — Post-send reschedule proxy

Appointments where `reminder_sent_at IS NOT NULL` **and** row was updated after send:

```sql
-- therapist DB, 2026-09-09
SELECT id, reminder_sent_at, updated_at,
       (updated_at > reminder_sent_at + interval '1 second') AS updated_after_send
FROM appointment_schedules
WHERE reminder_sent_at IS NOT NULL;
```

| id | reminder_sent_at | updated_at | updated_after_send |
|----|------------------|------------|--------------------|
| 87 | 2026-09-03 23:39:04 | 2026-09-03 23:39:04 | **false** |
| 88 | 2026-09-03 22:11:02 | 2026-09-03 22:11:02 | **false** |
| 89 | 2026-09-03 22:11:01 | 2026-09-03 22:11:01 | **false** |
| 90 | 2026-09-03 23:39:03 | 2026-09-03 23:39:03 | **false** |

**Count matching “rescheduled after reminder sent” proxy: 0.**

#### P2 — Reminder audit events after `reminder.sent`

```sql
-- therapist DB: reminder.* rows for same entity_id AFTER reminder.sent timestamp
```

**Result: 0 rows** across all four sent appointments.

#### P3 — Multiple distinct `appointment_start` values before send

Appointments with `reminder.sent` and **>1 distinct** `appointment_start` in prior `reminder.*` audits:

**Result: 0 rows.**

#### P4 — Rapid token rotation (race signal)

≥3 `reminder.armed` within 10 minutes for one appointment:

**Result: 0 rows.**

#### P5 — All `trigger = reschedule` reminder audits

| appointment_id | Row exists? | DB date / time | reminder_sent_at | Audit timestamp | action | audited `appointment_start` |
|----------------|-------------|----------------|------------------|-----------------|--------|----------------------------|
| 80 | **Deleted** | — | — | 2026-08-30 23:39:40 | `reminder.armed` | — |
| 80 | — | — | — | 2026-08-30 23:39:41 | `reminder.skipped_less_than_24h` | `2026-08-30T23:45:00+03:00` |
| 86 | yes | 2026-09-01 / 10:00:00 | **null** | 2026-08-30 23:47:04 | `reminder.skipped_less_than_24h` | `2026-08-31T10:00:00+03:00` |
| 86 | yes | 2026-09-01 / 10:00:00 | **null** | 2026-08-31 22:24:02 | `reminder.skipped_less_than_24h` | `2026-09-01T10:00:00+03:00` |
| 9 | yes | 2026-09-01 / 14:30:00 | **null** | 2026-08-31 22:24:06 | `reminder.skipped_less_than_24h` | `2026-09-01T14:30:00+03:00` |

None of these reschedules produced a `reminder.sent` row. Appointment **86** is the closest **Scenario 2 illustration**: audited start moved **2026-08-31 10:00 → 2026-09-01 10:00** (date-only, clock unchanged) — current DB matches `2026-09-01 10:00:00`. No WhatsApp was sent (`reminder_sent_at` null).

---

### Reconstructed timelines — local dev sent appointments

Therapist: **Physio Demo** (`users.id = 4`, `reminder_mode = fixed_time`, `reminder_time = 23:39:00`).

#### Appointment 87 — patient Ali Ali (`patient_id 41`)

| Timestamp (Asia/Beirut) | Event | Details |
|-------------------------|-------|---------|
| 2026-09-03 14:39:50 | Row created | `date=2026-09-04`, `time=09:00:00` |
| 2026-09-03 14:39:51 | `reminder.armed` | `trigger=create`, `remind_at=2026-09-03T14:40:00+03:00` |
| 2026-09-03 14:41:19 | `reminder.armed` | `trigger=settings_rearm`, `remind_at=2026-09-03T14:43:00+03:00` |
| 2026-09-03 14:42:53 | `reminder.skipped_less_than_24h` | `trigger=settings_rearm`, `appointment_start=2026-09-04T09:00:00+03:00` |
| 2026-09-03 22:45:48–51 | skipped (fixed_time / <24h) | settings_rearm retries |
| 2026-09-03 23:38:09 | `reminder.armed` | `trigger=settings_rearm`, `remind_at=2026-09-03T23:39:00+03:00` |
| 2026-09-03 23:39:04 | **`reminder.sent`** | audit id **250**; `content_sid=HXaf357a2ff03bae92f5d0bdfcbf119e15` |

**Post-send:** no further row updates; no `trigger=reschedule` audits. Expected `{{2}}` at send: **`9:00 AM`** (from live `time=09:00:00`). **Scenario match: none** (no reschedule after send; no evidence of stale `{{2}}`).

#### Appointments 88 & 89 — patients Ahmad Khoury / Omar Nasr

Same pattern: created 2026-09-03 ~14:40, fixed-time skips, `settings_rearm` at 14:42:53 with `remind_at=2026-09-03T21:00:00+03:00`, sent at **22:11:01–02** (audit ids **237–238**). DB `time=21:00:00` unchanged since send. **No post-send reschedule.**

#### Appointment 90 — patient Ali Ali

Created 2026-09-03 23:37:35 (`time=12:00:00`, `<24h` skip on create), armed 23:38:10, sent 23:39:03 (audit id **249**). **No post-send reschedule.**

---

### Scenario verdict (for available data)

| Scenario | Definition | Verdict on available data |
|----------|------------|---------------------------|
| **1** | Reminder sent **before** reschedule | **No candidates** — zero appointments with `updated_at > reminder_sent_at` or post-send `reminder.*` audits |
| **2** | Date-only move; `{{2}}` unchanged | **Illustrative only** — appt **86** (date Aug 31 → Sep 1, time 10:00 unchanged); **no reminder was sent** |
| **3** | DB did not persist new time | **No evidence** — all four sent rows show `updated_at = reminder_sent_at`; no mismatch between audited `appointment_start` and current DB for sent appointments |
| **4** | Genuine bug (DB correct, reset ran, old `{{2}}` sent) | **Not observed** — no data path to confirm; would require production LogBull + `{{2}}` payload + pre-send reschedule audit |

**Overall:** Cannot determine which scenario applied to the **original bug report** without Najdi’s incident identifiers and/or production `audit_logs` + LogBull access. Local dev data contains **no reproduced stale-time incident**.

### Impact on Phase 2 fix recommendation

Because **Scenario 4 is not evidenced** in any queried data, the Phase 1 fix-option ranking (**A–D** in this document) **unchanged** — still hardening / template-date product work, not a confirmed hotfix for a reproduced stale-`{{2}}` bug.

If Najdi confirms the report was **Scenario 1** (reminder went out, then therapist rescheduled inside 24h), the fix is likely **product expectation** (optional second reminder / template date) rather than pipeline corruption.

### Next steps (requires Najdi)

1. Provide appointment ID (or patient + therapist + approx date) for Phase 1 single-incident trace on **production** (read-only) or a seeded repro DB.
2. Confirm WhatsApp receive time and the exact `{{2}}` string vs corrected slot.
3. Start LogBull (`logbull` Compose service or Fly proxy) and re-run step 4 from the prompt for that appointment ID and `LOGBULL_PROJECT_ID=1542d576-2e66-454e-95fc-46af536aa285` (local `.env` value — verify for prod).

---

## STOP GATE

Phase 1 + Phase 1b recon complete. **No implementation changes made.** Awaiting explicit approval before any Phase 2 fix prompt.
