# Fixed-time reminder gap — Phase 1 Recon

> **Historical — superseded:** This audit describes an earlier appointment/subscription reminder state (template variable counts, send timing, and resend suppression may differ from today). For the current integrated behavior, see [`reminder-flow-final-verification.md`](./reminder-flow-final-verification.md) (2026-09-11).

**Audit date:** 2026-09-09  
**Status:** Recon only — no code changes, no commits  
**Stop gate:** Review required before Phase 2 implementation  
**Scope:** `AppointmentReminderService::armFixedTime()` skip-if-past branch; all re-arm call sites; production skip volume; `AppointmentReminderTest` coverage; queue/channel safety of an immediate-send fallback.

---

## Executive summary

The production miss (appointment **253**, therapist **18**, created 2026-09-09 16:02 Beirut for 2026-09-10 18:30, `reminder_time` 10:45) is exactly the `remindAt->lt($now)` branch in `armFixedTime()`. That branch **clears `reminder_job_id` and returns**. There is no later scan, no retry, no therapist-facing notice. The patient never gets a WhatsApp.

**The same dead-end is inherited by every re-arm path.** `resetAndReconcileAfterStartChange()`, `reconcileAfterRestore()`, and `RearmTherapistUpcomingRemindersAction` all call `arm()`, which is the only entry into `armFixedTime()`. There is **no duplicated skip logic** to patch elsewhere. Fixing the one branch covers create, reschedule, restore, confirm, and settings rearm.

**Proposed Phase 2 (unchanged from the prompt, with two implementation notes):** replace skip-if-past with an immediate delayed-job dispatch (`SendAppointmentReminderJob`, same correlation-token pattern as today and as `CloseAppointmentAtEndTimeJob`), persist `reminder_job_id`, and audit `reminder.armed_immediate_fixed_time_fallback`. Do **not** introduce a polling job. Do **not** change relative mode.

**Product expansion vs original design:** the Sep 3 timing-modes recon *intentionally* treated skip-if-past as correct (including all same-day bookings, because `remindAt` is always yesterday). Replacing the branch sends immediately for **every** still-future appointment whose computed `remindAt` has passed — next-day-after-cutoff **and** same-day. That matches “whatever advance notice is still possible.” The existing Pest case at `AppointmentReminderTest` lines 1023–1044 currently **asserts the skip** and must be rewritten, not left as a regression guard.

---

## 1. Current behavior

### 1.1 Formula

`remindAt = (appointment.date − 1 calendar day) at therapist.reminder_time` in `config('app.timezone')` (`Asia/Beirut`). Appointment clock time is **not** part of `remindAt`.

```356:377:app/Domains/Appointments/Services/AppointmentReminderService.php
        $remindAt = Carbon::parse(
            $appointment->date->copy()->subDay()->format('Y-m-d').' '.$time,
            (string) config('app.timezone'),
        );

        if ($remindAt->lt($now)) {
            $this->repository->clearJobId((int) $appointment->id);
            $this->auditLogService->log(
                'reminder.skipped_fixed_time_passed',
                $appointment,
                $actorId,
                [],
                [
                    'appointment_id' => (int) $appointment->id,
                    'trigger' => $trigger,
                    'remind_at' => $remindAt->toIso8601String(),
                    'appointment_start' => $startAt->toIso8601String(),
                ],
            );

            return;
        }
```

If `remindAt` is still ahead: mint UUID → `setJobId` → `SendAppointmentReminderJob::dispatch(...)->delay($remindAt)` → audit `reminder.armed`.

### 1.2 When `remindAt` is already past

| Appointment date vs now | `remindAt` | Today’s outcome |
|---|---|---|
| **Tomorrow**, booking **after** today’s `reminder_time` | Today at `reminder_time` (already past) | **Skip forever** — production 253 |
| **Tomorrow**, booking **before** today’s `reminder_time` | Today at `reminder_time` (still ahead) | Armed for the batch — **keep this** |
| **Today** (any clock, after midnight) | Yesterday at `reminder_time` (always past) | **Skip forever** — every same-day linked booking |
| **≥2 calendar days out** | Still in the future | Armed for that future morning — **keep this** |

Relative mode never enters this method (`arm()` returns into the `start − 24h` branch). Walk-in / feature-gate / lockout / already-sent guards sit **above** the mode branch and are out of scope.

Production 253 is **not** a “less than 24 hours to start” miss: start was ~26.5 hours away. Fixed-time is calendar-day based, not a strict 24h window. Immediate fallback must **not** re-introduce a 24h remaining gate or 253 would still be dropped.

### 1.3 Confirmed production row (Najdi VPS session, 2026-09-09)

| Field | Value |
|---|---|
| `appointment_schedules.id` | 253 |
| `therapist_id` | 18 |
| `patient_id` | 12 |
| `date` / `time` | 2026-09-10 / 18:30:00 |
| `status` | scheduled |
| `reminder_job_id` | **null** |
| `reminder_sent_at` | **null** |
| Audit | `reminder.skipped_fixed_time_passed` at 2026-09-09 16:02:17 |
| Payload | `trigger=create`, `remind_at=2026-09-09T10:45:00+03:00`, `appointment_start=2026-09-10T18:30:00+03:00` |

Same-day Sep 10 relative-mode bookings (therapist **46**, ids 249–251) correctly hit `reminder.skipped_less_than_24h` — different mode, leave alone.

---

## 2. Call sites — the gap is inherited, not duplicated

`armFixedTime()` is private. The only caller is `arm()` when `reminderMode($therapist) === ReminderMode::FixedTime` (lines 105–108).

| Entry | File | Trigger string | Reaches `armFixedTime()` skip? |
|---|---|---|---|
| Create | `AppointmentService::create()` line **104** | `create` | **Yes** (253) |
| Date/time **or patient** change | `AppointmentService::update()` lines **235–239** → `resetAndReconcileAfterStartChange()` | `reschedule` | **Yes — same branch** |
| Confirm → Scheduled | `AppointmentService::confirm()` line **313** → `reconcileAfterRestore()` | `restore` | **Yes — same branch** |
| Revert to Scheduled | `AppointmentService::revertToScheduled()` line **385** → `reconcileAfterRestore()` | `restore` | **Yes — same branch** |
| Timing settings save | `UpdateTherapistReminderTimingAction` → `RearmTherapistUpcomingRemindersAction` line **37** | `settings_rearm` | **Yes — same branch** |
| Complete / cancel / no-show / delete | `invalidate()` only | — | No arm |

`resetAndReconcileAfterStartChange()` (lines 162–173):

```162:173:app/Domains/Appointments/Services/AppointmentReminderService.php
    public function resetAndReconcileAfterStartChange(
        int $appointmentId,
        ?int $actorId = null,
    ): void {
        $this->repository->resetState($appointmentId);

        $appointment = $this->repository->findForExecution($appointmentId);

        if ($appointment !== null && $appointment->status === AppointmentStatus::Scheduled) {
            $this->arm($appointment, 'reschedule', $actorId);
        }
    }
```

If a fixed-time therapist reschedules (or restores) an appointment onto **tomorrow after today’s cutoff**, or onto **today**, `arm()` hits the same `remindAt->lt($now)` return. Example: move a next-week slot to tomorrow 18:30 at 16:00 with `reminder_time` 10:45 → skip, `reminder_job_id` null, patient silent.

**Phase 2 implication:** do **not** add a second fallback inside `resetAndReconcileAfterStartChange()`. One change in `armFixedTime()` covers all triggers. `resetState()` already nulls `reminder_sent_at` on start change, so a previously skipped row can be armed on the fallback path after a later reschedule.

`reconcileAfterRestore()` does **not** call `resetState()`. If `reminder_sent_at` is already set, `arm()` still no-ops (never-resend). Keep that.

---

## 3. Production scope

### 3.1 Access from this agent

New SSH `root@186.240.156.156` from this workspace: **`Permission denied (publickey)`** (same as prior Najdi audits). Counts below are from Najdi’s already-open VPS session (`docker compose --env-file .env.production -f docker-compose.prod.yml -f docker-compose.traefik.yml exec postgres psql …`) plus the 253 incident payload. **Therapist-mode census and 30-day skip histogram were not re-run as SELECT from this agent.**

Paste these read-only queries on the VPS (already at `~/therapist`) to complete the census. No writes.

```bash
docker compose --env-file .env.production -f docker-compose.prod.yml -f docker-compose.traefik.yml exec postgres psql -U therapist -d therapist -P pager=off
```

```sql
-- How many therapists are on fixed_time
SELECT reminder_mode, COUNT(*) AS profile_count
FROM therapist_profiles
GROUP BY reminder_mode
ORDER BY reminder_mode;

SELECT user_id AS therapist_user_id, reminder_time
FROM therapist_profiles
WHERE reminder_mode = 'fixed_time'
ORDER BY user_id;

-- skipped_fixed_time_passed last 30 days, Beirut calendar day
-- created_at is stored as Asia/Beirut wall clock (naive); do not use CURRENT_DATE (UTC on this Postgres)
SELECT created_at::date AS day_beirut, COUNT(*) AS skip_count
FROM audit_logs
WHERE action = 'reminder.skipped_fixed_time_passed'
  AND created_at >= (NOW() AT TIME ZONE 'Asia/Beirut' - INTERVAL '30 days')
GROUP BY 1
ORDER BY 1;

SELECT COUNT(*) AS total_all_time
FROM audit_logs
WHERE action = 'reminder.skipped_fixed_time_passed';

SELECT COALESCE(new_values->>'trigger', '(null)') AS trigger, COUNT(*) AS skip_count
FROM audit_logs
WHERE action = 'reminder.skipped_fixed_time_passed'
GROUP BY 1
ORDER BY 2 DESC;

-- same-day vs next-day vs other (sizes the same-day expansion)
SELECT
  CASE
    WHEN (new_values->>'appointment_start')::timestamptz::date = created_at::date
      THEN 'same_day_as_audit'
    WHEN (new_values->>'appointment_start')::timestamptz::date = created_at::date + 1
      THEN 'next_calendar_day'
    ELSE 'other'
  END AS start_vs_audit_day,
  COUNT(*) AS skip_count
FROM audit_logs
WHERE action = 'reminder.skipped_fixed_time_passed'
GROUP BY 1
ORDER BY 1;
```

### 3.2 What the live session already showed (2026-09-09)

Postgres `NOW()` on the VPS was `2026-09-09 20:07:03+00` (23:07 Beirut).

| Query | Result |
|---|---|
| `reminder.*` where `created_at::date = CURRENT_DATE` | `reminder.armed` **34**, `reminder.skipped_fixed_time_passed` **2**, `reminder.skipped_less_than_24h` **5** |
| Sep 10 scheduled rows | therapist **18**: walk-ins 215/216 (no patient, never armed) + **253** (skip-if-past); therapist **46**: 249–251 relative `<24h` skips |
| `reminder_sent_at::date = CURRENT_DATE` | **0 rows** at the time of the query |

Known fixed-time therapist from the incident: **user_id 18**, `reminder_time = 10:45:00`. At least one other skip fired the same Beirut day (count = 2); the second `entity_id` was not dumped.

Feature has been live only since the timing-modes deploy (code landed 2026-09-03). A 30-day histogram will mostly be **this calendar week**, not a long tail.

---

## 4. Test coverage (`AppointmentReminderTest`)

The file is **42** `it(...)` cases (original “14 cases” design doc is stale). `Queue::fake()` + `Carbon::setTestNow(2026-07-22 10:00 Asia/Beirut)` in `beforeEach`.

**Fixed-time fixture already exists:** `reminderTherapist()` then `$profile->forceFill(['reminder_mode' => ReminderMode::FixedTime, 'reminder_time' => '...'])->save()`. Reuse it. Do not invent a second factory.

| Case | Lines | What it actually covers |
|---|---|---|
| Arms previous calendar day at `reminder_time` | 980–1003 | Happy path, **2 days out**, `remindAt` still future → `reminder.armed` |
| Missing `reminder_time` | 1005–1021 | `reminder.skipped_fixed_time_missing` — leave alone |
| **“computed target is already past”** | **1023–1044** | **Same-day** slot (22 Jul 15:00, now 10:00, `reminder_time` 09:00 → `remindAt` = **21 Jul 09:00**). Asserts **skip**, no job. **Not** the 253 next-day-after-cutoff shape. **Must be rewritten** in Phase 2. |
| Relative 24h skip not applied to still-future fixed target | 1046–1066 | Next-day **before** evening cutoff (now 12:00, `reminder_time` 20:00) — **keep** as the “booked with lead time” regression |
| Relative mode ignores stored `reminder_time` | 960–978 | Relative regression — **keep** |
| Settings rearm / already-sent / validation | 1068–1183 | Timing save — not the skip-if-past branch |

**Not covered today:**

1. Next-day appointment, now **after** today’s `reminder_time` (the 253 shape).
2. Next-day appointment, now **before** today’s `reminder_time` (partially covered by 1046 only with an evening cutoff).
3. Reschedule/restore into the past-`remindAt` window (`trigger=reschedule` / `restore`).
4. Immediate dispatch delay / `reminder.armed_immediate_fixed_time_fallback` (action does not exist yet).
5. Same-day future slot under the new fallback (today’s test 1023 is the inverse).

Do **not** touch `PatientProfilePageTest` line 368.

---

## 5. Proposed fix (confirm for Phase 2)

**Where:** only the `if ($remindAt->lt($now))` body in `armFixedTime()`. Keep the delayed `->delay($remindAt)` + `reminder.armed` path when `remindAt` is still ahead.

**What:**

1. Mint UUID, `setJobId`, dispatch `SendAppointmentReminderJob` (do not call `IMessageChannel` from the service).
2. Delay: follow `AppointmentService::scheduleAutoClose()` for past-due work — `->delay(now())` — **plus** `->afterCommit()`.
3. Audit `reminder.armed_immediate_fixed_time_fallback` via `IAuditLogService` with `appointment_id`, `remind_at` = `now()->toIso8601String()`, `trigger`. Include `appointment_start` (already on the skip event; useful for Najdi). Do **not** reuse `reminder.armed`.
4. `forceFill` `reminder_job_id` on the in-memory model (same as the normal arm path).
5. Wrap dispatch in the existing try/catch that `clearJobIdIfMatches` on failure.

### 5.1 Why `afterCommit()` + `delay(now())`, not bare `dispatch()`

- `config/queue.php` has **`after_commit => false`** on redis (production driver).
- `create()` arms **inside** `DB::transaction`. An immediate job can run before commit. `send()` then sees missing row or `reminder_job_id` mismatch and **returns without throwing** → queue success, **no retry**, token later lands, reminder never sent. That would recreate a silent drop.
- `CloseAppointmentAtEndTimeJob` already uses `->delay($endTime->isPast() ? now() : $endTime)` inside the same transaction. Auto-close can survive a premature no-op (therapist completes manually). WhatsApp cannot.
- `PendingDispatch::afterCommit()` waits for the open transaction, then queues. If there is no transaction (reschedule/restore/settings_rearm), Laravel dispatches immediately. `delay(now())` is a non-zero queue delay the Redis driver accepts; `$tries = 3` / `backoff [60, 300]` are **handle-time** and still apply.
- A few extra seconds (`now()->addSeconds(5)`) is optional belt-and-suspenders; `afterCommit()` is the correctness requirement. Prefer not to add a magic 5s unless Najdi wants it.

Do **not** switch the whole arm path to `afterCommit()` unless Najdi asks — hours-later delays are already safe.

### 5.2 Channel / job safety

| Concern | Finding |
|---|---|
| `IMessageChannel` / `WhatsAppChannel` at delay 0 | **Safe.** Channel runs inside `send()` when the worker handles the job, not at dispatch. No delay API. |
| `$tries = 3` / backoff 60 then 300 | **Still apply.** Set on the job class; `handle()` releases on failure regardless of initial delay. |
| `RateLimited('appointment-reminders')` 25/sec | **Still apply.** One immediate job is well under the cap. |
| `send()` past start | No start-time guard. If status is still `Scheduled`, Twilio would fire. `create()` already flips past-end rows to Completed before `arm()`, and `revertToScheduled()` rejects past windows. Recommend still **not** dispatching if `$startAt->lte($now)` — keep a skip (existing `skipped_fixed_time_passed` or a tighter name). Narrow, defensive, no architecture change. |
| Double send | Unchanged: `reminder_sent_at` blocks re-arm; `resetState()` on start change still allows a new reminder after a move. |

### 5.3 Edge cases for Najdi to confirm

| # | Case | Recommendation |
|---|---|---|
| E1 | Next-day after cutoff (253) | Immediate fallback. **Required.** |
| E2 | Same-day still-future slot | Immediate fallback (replacing today’s skip). **Recommended** — same branch; patient still needs notice. Original Sep 3 design skipped these. |
| E3 | `startAt` already past | Do not send. Unlikely to reach `armFixedTime()` (`status !== Scheduled`). |
| E4 | ≥2 days out | Unchanged delayed `remindAt`. |
| E5 | Relative mode | Unchanged. |
| E6 | Settings rearm after cutoff for unsent tomorrow/today | Same fallback (`trigger=settings_rearm`). Already-sent rows still skipped by `reminder_sent_at`. |
| E7 | Activity UI | `ActivityLabels` has **no** `reminder.*` keys; `Str::headline` will show a readable fallback. Optional one-line label in Phase 2; not required for the send path. |

No migration. No Filament/Livewire logic. No polling job.

---

## 6. Phase 2 test plan (when approved)

Stay in `tests/Feature/Domains/Appointments/AppointmentReminderTest.php` (existing helpers + `Queue::fake()`).

1. **Fixed-time, after cutoff, appointment tomorrow** → job pushed with delay ≈ `now()`, `reminder_job_id` set, `reminder.armed_immediate_fixed_time_fallback` logged, `reminder.armed` count 0, `reminder.skipped_fixed_time_passed` count 0. Mirror 253 (`reminder_time` 10:45, now 16:00, start next day 18:30).
2. **Fixed-time, before cutoff, appointment tomorrow** → delay equals today’s `reminder_time`, `reminder.armed`. Keep/adjust the existing evening-cutoff case (1046).
3. **Fixed-time, ≥2 days out** → existing 980 case unchanged.
4. **Relative therapist** → existing 150 / 182 / 960 cases remain the regression guard.
5. **Rewrite 1023** from “skip when past” to either (a) same-day future → immediate fallback, or (b) `startAt` in the past → still skip, if E3 is kept.
6. Optional but cheap: `update()` reschedule into tomorrow-after-cutoff → `trigger=reschedule` on the fallback audit (proves the inherited path without a second production bug).

Pest: Docker app container, **no `--parallel`**, two consecutive full runs, `docker top myproject-app-1 | grep artisan` first. No commit, no stage.

---

## STOP GATE

Phase 1 complete. **No implementation changes made.**

Awaiting Najdi on:

1. Approve immediate-send fallback in `armFixedTime()` only (no change to `resetAndReconcileAfterStartChange()` beyond inheriting `arm()`).
2. Confirm E2 (same-day future → also fallback) vs keep skip for same-day only.
3. Confirm `afterCommit()` + `delay(now())` (recommended) vs a few-seconds delay.
4. Paste the §3.1 SQL on the open VPS session if the 30-day histogram / `fixed_time` census should be in the Phase 2 report.
