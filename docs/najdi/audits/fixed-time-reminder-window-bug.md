# Fixed-time reminder batch — calendar-day vs rolling 24h window

> **Historical — superseded:** This audit describes an earlier appointment/subscription reminder state (template variable counts, send timing, and resend suppression may differ from today). For the current integrated behavior, see [`reminder-flow-final-verification.md`](./reminder-flow-final-verification.md) (2026-09-11).

**Audit date:** 2026-09-11  
**Status:** Phase 1 recon only — no code changes  
**Stop gate:** Review required before Phase 2 implementation  

---

## Executive summary

The daily fixed-time batch (`theralink:send-fixed-time-appointment-reminders`) loads candidates through `AppointmentReminderRepository::findTodaysUnsentScheduledForFixedTimeBatch()`, which filters with `whereDate('date', $now->toDateString())`. That only returns appointments whose **`date` column equals the batch run’s calendar day**. It does **not** implement a rolling “next 24 hours” window.

For therapists whose `reminder_time` is **late in the day** (e.g. 22:00), any linked scheduled appointment on **the next calendar day** with a **start time earlier than `reminder_time`** falls into a gap:

1. **Night before appointment day:** batch runs, but `whereDate` excludes tomorrow’s rows → no dispatch.  
2. **Appointment day at `reminder_time`:** `whereDate` matches, but the appointment start is often **already in the past** → out of product intent for a ~24h-ahead reminder (and under a correct rolling window, would not be selected anyway).

**Confirmed production case (reported):** appointment **295**, patient **75**, therapist on **FixedTime** with **`reminder_time` 22:00**. Created **2026-09-10 19:33** (Asia/Beirut) for **2026-09-11 12:00**. At **2026-09-10 22:00** the start was ~14 hours away (inside 24h), but the batch query required `date = 2026-09-10`. **`reminder_job_id`** and **`reminder_sent_at`** stayed null; no **`failed_jobs`** row (job never queued).

This is **systemic** for FixedTime, not one patient: whenever `appointment.date > batch_run_date` and `appointment.time < therapist.reminder_time`, the **only** batch run that can remind within ~24h before start is on **`date − 1`**, which the current query skips.

---

## Root cause (code)

### Primary defect — batch repository query

```81:94:app/Domains/Appointments/Repositories/AppointmentReminderRepository.php
    public function findTodaysUnsentScheduledForFixedTimeBatch(
        int $therapistUserId,
        Carbon $now,
    ): Collection {
        return AppointmentSchedule::query()
            ->where('therapist_id', $therapistUserId)
            ->whereDate('date', $now->toDateString())
            ->where('status', AppointmentStatus::Scheduled)
            ->whereNull('reminder_sent_at')
            ->whereNotNull('patient_id')
            ->orderBy('time')
            ->orderBy('id')
            ->get();
    }
```

- **Same-day assumption:** `$now->toDateString()` on the `date` column only.  
- **No use of `time`:** distance to start is never evaluated.  
- **Method name** (`findTodays…`) matches implementation but conflicts with a **24h-before-appointment** product expectation for late `reminder_time` values.

### Command wiring — no additional window logic

```65:66:app/Console/Commands/SendFixedTimeAppointmentRemindersCommand.php
            $appointments = $this->reminderRepository
                ->findTodaysUnsentScheduledForFixedTimeBatch($therapistUserId, $now);
```

- Scheduler: `routes/console.php` — `everyMinute()`, matches therapist `reminder_time` to current `H:i`.  
- Description still says “**same-day** WhatsApp appointment reminders” (`SendFixedTimeAppointmentRemindersCommand::$description`), which documents the bug as intended behavior.

### Service path after batch selection — no same-day filter

`queueForFixedTimeBatch()` only guards patient, status, and `reminder_sent_at`. It does **not** re-apply calendar-day or 24h window checks. Fixing the repository query is sufficient for **inclusion** at the right batch run; no Phase 2 change required here unless product adds extra guards (e.g. skip starts already in the past — naturally satisfied by a `now .. now+24h` lower bound).

---

## Coupled design (intentional deferral to batch — not the batch bug itself)

Fixed-time **`arm()`** deliberately does **not** arm tomorrow’s rows at create/reschedule; it clears the job and expects the daily batch.

```402:410:app/Domains/Appointments/Services/AppointmentReminderService.php
        $appointmentDate = $appointment->date->format('Y-m-d');
        $today = $now->toDateString();

        // Future calendar days are owned by the daily batch command on that day.
        if ($appointmentDate > $today) {
            $this->repository->clearJobId((int) $appointment->id);

            return;
        }
```

So for appointment 295 at create time:

- **`armFixedTime()`** → future calendar day → no job (correct **given** “batch owns delivery”).  
- **2026-09-10 22:00 batch** → repository excludes `date = 2026-09-11` (incorrect for rolling 24h).  
- **No fallback** from Relative mode (`start − 24h` delayed job is FixedTime-only bypass).

`RearmTherapistUpcomingRemindersAction` also **skips** `arm()` for `date > today` on FixedTime (lines 38–40), reinforcing batch ownership.

**Phase 2 scope (per ticket):** change **repository batch query only**; leave `armFixedTime()` / `queueForFixedTimeBatch()` guards as-is. After the fix, the **2026-09-10 22:00** run should select appointment 295 without needing `arm()` changes.

---

## Other same-day assumptions (related, out of Phase 2 scope unless expanded)

| Location | Same-day / calendar assumption | Used by batch? |
|----------|-------------------------------|----------------|
| `findTodaysUnsentScheduledForFixedTimeBatch()` | `whereDate('date', today)` | **Yes — bug** |
| `armFixedTime()` | `appointmentDate > today` → defer to batch | No (create/reschedule) |
| `findUpcomingUnsentScheduledForTherapist()` | `date > today` OR same-day `time > now` | No (rearm / upcoming scan — **correct future semantics**) |
| `SendFixedTimeAppointmentRemindersCommand` description | “same-day” | Documentation only |
| `docs/najdi/audits/reminder-health-check-command.md` Check 3 SQL | `a.date = :today` for gap detection | Audit command (would under-count **tomorrow-morning** holes until appointment day) |

Relative mode **`arm()`** uses true 24h logic (`$startAt->lt($now->copy()->addHours(24))` skip) — unrelated to this bug.

---

## Tests that encode current (buggy) behavior

`tests/Feature/Console/SendFixedTimeAppointmentRemindersCommandTest.php`:

- **`excludes walk-ins already-sent and future-dated appointments from the batch query`** — creates tomorrow’s appointment at `2026-07-23 10:00:00` with batch “now” `2026-07-22 10:00:00` and **expects it not queued**. That is exactly the failure mode for appointment 295’s class (tomorrow + morning time + evening batch clock).

`tests/Feature/Domains/Appointments/AppointmentReminderTest.php`:

- **`does not arm a delayed job for a future-dated fixed-time appointment`** — confirms create path relies on batch for future `date` (consistent with deferral above).

Phase 2 should **add** a test mirroring appointment 295 (tomorrow date, start before `reminder_time`, frozen “now” at previous evening batch) and **adjust** the “excludes future-dated” test to distinguish “**> 24h away**” vs “**within next 24h**”.

---

## Historical cases — production census

### Agent access

- **SSH** to production (`root@186.240.156.156`) from this environment: **`Permission denied (publickey)`** (non-interactive).  
- **Local** `myproject-postgres-1`: no fixed-time therapists, no appointment 295 — demo DB, not production.

Run the following on the VPS (same pattern as `fixed-time-daily-batch-redesign.md` §1.3):

```bash
docker exec -i therapist-postgres-1 psql -U therapist -d therapist -P pager=off <<'EOSQL'
\echo === CONFIRM_APPOINTMENT_295 ===
SELECT a.id, a.therapist_id, a.patient_id,
       a.date::text, a.time::text, a.status,
       a.reminder_job_id, a.reminder_sent_at,
       a.created_at AT TIME ZONE 'Asia/Beirut' AS created_beirut,
       tp.reminder_mode, tp.reminder_time::text
FROM appointment_schedules a
JOIN therapist_profiles tp ON tp.user_id = a.therapist_id
WHERE a.id = 295;

\echo === ROLLING_WINDOW_MISS_CANDIDATES ===
-- Rows matching: fixed_time, linked, never sent, start time < reminder_time,
-- and start falls in (prior_day at reminder_time, prior_day at reminder_time + 24h].
-- Optional: require created_at before appointment day to exclude retroactive data issues.
SELECT
  a.id AS appointment_id,
  a.therapist_id,
  a.patient_id,
  a.date::text AS appt_date,
  a.time::text AS appt_time,
  a.status,
  a.reminder_job_id IS NOT NULL AS had_job,
  a.reminder_sent_at,
  (a.created_at AT TIME ZONE 'Asia/Beirut')::text AS created_beirut,
  tp.reminder_time::text,
  ((a.date - 1) + tp.reminder_time)::text AS missed_batch_moment,
  (a.date + a.time)::text AS start_local,
  ((a.date + a.time) < (NOW() AT TIME ZONE 'Asia/Beirut')) AS start_passed
FROM appointment_schedules a
JOIN therapist_profiles tp
  ON tp.user_id = a.therapist_id
 AND tp.reminder_mode = 'fixed_time'
 AND tp.reminder_time IS NOT NULL
WHERE a.patient_id IS NOT NULL
  AND a.reminder_sent_at IS NULL
  AND a.time::time < tp.reminder_time::time
  AND (a.date + a.time) > ((a.date - 1) + tp.reminder_time)
  AND (a.date + a.time) <= ((a.date - 1) + tp.reminder_time) + interval '24 hours'
ORDER BY a.date DESC, a.id DESC;

\echo === COUNT_BY_STATUS (same predicate) ===
SELECT a.status, COUNT(*)
FROM appointment_schedules a
JOIN therapist_profiles tp
  ON tp.user_id = a.therapist_id
 AND tp.reminder_mode = 'fixed_time'
 AND tp.reminder_time IS NOT NULL
WHERE a.patient_id IS NOT NULL
  AND a.reminder_sent_at IS NULL
  AND a.time::time < tp.reminder_time::time
  AND (a.date + a.time) > ((a.date - 1) + tp.reminder_time)
  AND (a.date + a.time) <= ((a.date - 1) + tp.reminder_time) + interval '24 hours'
GROUP BY a.status
ORDER BY a.status;
EOSQL
```

**Interpretation:**

- Every row is an appointment where **the batch on `(date − 1)` at `reminder_time`** was the last chance to remind **~24h before start** under a rolling window, but **`whereDate(date, batch_day)`** excluded it.  
- **`start_passed = true`** and **`reminder_sent_at IS NULL`** → strong evidence of a **sent miss** (appointment 295 class).  
- **`status != scheduled`** on past rows → may still be misses if status moved to completed/cancelled after the silent skip.

Paste query output into this doc under **§ Production census results** after review.

---

## Timeline reconstruction — appointment 295 (reported)

| Event | Asia/Beirut | Batch query `date = ?` | In current query? | In intended 24h window? |
|-------|-------------|------------------------|-------------------|-------------------------|
| Created | 2026-09-10 19:33 | — | — | Start 2026-09-11 12:00 |
| `armFixedTime` on create | 2026-09-10 19:33 | — | N/A (defers future day) | — |
| Fixed-time batch | 2026-09-10 22:00 | 2026-09-10 | **No** (`date` is 2026-09-11) | **Yes** (~14h to start) |
| Fixed-time batch | 2026-09-11 22:00 | 2026-09-11 | **Yes** (same calendar day) | **No** (start ~10h ago) |

Under Phase 2 repository semantics (`start_at > now AND start_at <= now + 24 hours`), only the **2026-09-10 22:00** run should queue the reminder.

---

## Phase 2 implementation notes (for approval — not implemented)

1. **Replace** `whereDate('date', …)` in `findTodaysUnsentScheduledForFixedTimeBatch()` with a **single timestamp comparison** on PostgreSQL, e.g. `(date + time)` cast against `$now` and `$now->copy()->addHours(24)` in app timezone (mirror `AppointmentReminderService::startAt()` composition — avoid mixed `timestamptz` / naive SQL pitfalls documented in `reminder-health-check-command.md` §5.2).  
2. **Keep** `status`, `reminder_sent_at`, `patient_id` predicates unchanged.  
3. **Do not** change Relative mode or `armFixedTime()` / `queueForFixedTimeBatch()` unless review expands scope.  
4. **Tests:** reproduce appointment 295 scenario; run full Pest suite **twice** with stable counts.  
5. **Follow-up (optional):** rename method / update command description; align Check 3 audit SQL if product wants gap detection for this class **before** appointment day.

---

## Production census results

_Pending paste from VPS SQL above._

| Metric | Value |
|--------|-------|
| Appointment 295 row | _pending_ |
| Total pattern rows (`reminder_sent_at` null) | _pending_ |
| Subset with `start_passed` and still `scheduled` | _pending_ |

---

## Sign-off

| Phase | Action |
|-------|--------|
| **Phase 1** | This document — **complete pending prod SQL paste** |
| **Phase 2** | Repository rolling window + Pest — **blocked on approval** |
