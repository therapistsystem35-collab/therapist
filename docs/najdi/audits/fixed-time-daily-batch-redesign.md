# Fixed-time → same-day daily batch — Phase 1 Recon

> **Historical — superseded:** This audit describes an earlier appointment/subscription reminder state (template variable counts, send timing, and resend suppression may differ from today). For the current integrated behavior, see [`reminder-flow-final-verification.md`](./reminder-flow-final-verification.md) (2026-09-11).

**Audit date:** 2026-09-10  
**Status:** Recon only — no code changes, no commits  
**Stop gate:** Review required before Phase 2 implementation  
**Related:** `reminder-timing-modes-phase2-report.md` (shipped date−1 formula), `fixed-time-reminder-gap-recon.md` (skip-if-past / immediate fallback)

---

## Executive summary

**Product intent vs code (and UI):** Intended fixed-time behavior is a **recurring daily batch** — at the therapist’s `reminder_time`, send WhatsApp for **every linked scheduled appointment on that same calendar day**. Live code does the opposite shape: `armFixedTime()` computes `remindAt = (appointment.date − 1 day) at reminder_time` and dispatches a **per-appointment delayed** `SendAppointmentReminderJob`. Settings copy still says “the day before the appointment,” matching the Sep 3 formula, not the intended same-day batch.

**Architecture call:** Follow `theralink:check-subscription-expiry` / `theralink:send-subscription-expiry-whatsapp` — one scheduled command that **scans and acts**. A **single** `everyMinute()` command can serve all `fixed_time` therapists by matching `reminder_time` to current `HH:MM` in `Asia/Beirut`. Per-therapist cron is unnecessary.

**Relative mode:** Untouched. `arm()` keeps the `start − 24h` delayed-job path when mode ≠ `fixed_time`.

**Production census (partial):** New SSH from this agent is `Permission denied (publickey)`. Live open VPS session (`root@srv1889327:~/therapist`) already confirmed **Ghenwa Haris = `user_id` 18**, `reminder_mode = fixed_time`, `reminder_time = 09:00:00` (was `10:45:00` at appointment **253** create). Full mode distribution and armed-job list were **not** re-selected successfully from this agent (TTY injection into the open session left it in a stuck heredoc — Najdi may need Ctrl-C). Paste §1.3 SQL on that session to complete the affected-therapist list and live job inventory before Phase 2.

---

## 1. Production census

### 1.1 Confirmed from live VPS session (2026-09-10)

| Fact | Value |
|---|---|
| Ghenwa (`email ILIKE '%ghenwaharis%'`) | `user_id` **18**, `reminder_mode` **`fixed_time`**, `reminder_time` **`09:00:00`** |
| Appointment **253** audits | `reminder.skipped_fixed_time_passed` at create (2026-09-09 16:02, `remind_at` still **10:45**) and again on `settings_rearm` (23:38, `remind_at` **09:00** after she changed the clock) |
| Immediate fallback on VPS? | **Not observed.** Workspace has `reminder.armed_immediate_fixed_time_fallback` (Sep 9 gap Phase 2). Prod 253 rearm still logged **skip**, so VPS is still on skip-or-delay date−1 (or fallback not deployed). |

### 1.2 Armed delayed jobs under the **wrong** formula

Under current `armFixedTime()`, any fixed_time appointment with `remindAt` still ahead gets `reminder_job_id` + a Redis delayed job targeting **yesterday-relative-to-appointment-date**. Those are **live jobs** that must be **invalidated** (clear `reminder_job_id`) when switching to batch — not abandoned in Redis only. Orphaned jobs already no-op when the token is cleared (`send()` requires `reminder_job_id === $jobId`).

Rows currently **skipped** (`reminder_job_id` null, `reminder_sent_at` null) — including Ghenwa’s after-cutoff / same-day misses — are **not** armed jobs; they need a **catch-up / backfill policy** (§8), not cancellation.

### 1.3 Paste-ready SQL (complete the census)

From `~/therapist` on the open VPS session (read-only):

```bash
docker exec -i therapist-postgres-1 psql -U therapist -d therapist -P pager=off <<'EOSQL'
\echo === REMINDER_MODE_COUNTS ===
SELECT reminder_mode, COUNT(*) AS profile_count
FROM therapist_profiles
GROUP BY reminder_mode
ORDER BY reminder_mode;

\echo === FIXED_TIME_THERAPISTS ===
SELECT tp.user_id AS therapist_user_id,
       tp.reminder_time::text AS reminder_time
FROM therapist_profiles tp
WHERE tp.reminder_mode = 'fixed_time'
ORDER BY tp.user_id;

\echo === ARMED_UNSENT_FOR_FIXED_TIME ===
SELECT a.id AS appointment_id,
       a.therapist_id,
       a.date::text AS appt_date,
       a.time::text AS appt_time,
       (a.patient_id IS NOT NULL) AS linked,
       a.reminder_job_id
FROM appointment_schedules a
JOIN therapist_profiles tp
  ON tp.user_id = a.therapist_id AND tp.reminder_mode = 'fixed_time'
WHERE a.status = 'scheduled'
  AND a.reminder_job_id IS NOT NULL
  AND a.reminder_sent_at IS NULL
ORDER BY a.therapist_id, a.date, a.time;

\echo === GHENWA_UPCOMING_SCHEDULED ===
SELECT a.id, a.date::text, a.time::text, a.patient_id,
       a.reminder_job_id IS NOT NULL AS has_job,
       a.reminder_sent_at IS NOT NULL AS sent
FROM appointment_schedules a
WHERE a.therapist_id = 18
  AND a.status = 'scheduled'
  AND a.date >= (NOW() AT TIME ZONE 'Asia/Beirut')::date
ORDER BY a.date, a.time;

\echo === SKIP / FALLBACK AUDITS ===
SELECT action, COUNT(*) AS n
FROM audit_logs
WHERE action IN (
  'reminder.skipped_fixed_time_passed',
  'reminder.skipped_fixed_time_missing',
  'reminder.skipped_fixed_time_too_soon',
  'reminder.armed_immediate_fixed_time_fallback'
)
GROUP BY action
ORDER BY action;

\echo === REMINDER_TIME_COLUMN ===
SELECT column_name, data_type, datetime_precision
FROM information_schema.columns
WHERE table_name = 'therapist_profiles' AND column_name = 'reminder_time';
EOSQL
```

### 1.4 Affected therapists (known so far)

| therapist_user_id | reminder_time | Notes |
|---|---|---|
| **18** (Ghenwa) | **09:00:00** | Confirmed prod. Primary incident therapist. |

**Complete list:** pending §1.3. Local Docker is **not** production (`fixed_time` = demo user 4 only).

---

## 2. Current vs intended behavior

| | Current (`armFixedTime`) | Intended (daily batch) |
|---|---|---|
| When | Once at booking / rearm | Every day at `reminder_time` |
| Who | One appointment | All same-day linked scheduled appts for that therapist |
| Target clock | `(date − 1) + reminder_time` | **Today** at `reminder_time` for appts with `date = today` |
| Mechanism | `SendAppointmentReminderJob::delay($remindAt)` | Scheduled command → queue/send per row |
| Late book after cutoff | Skip (prod) or immediate fallback (workspace) | Batch already ran → **late-book policy** (§6) |

Settings confirm modal (`settings.blade.php` ~1095–1096) still describes day-before; Phase 2 must update copy to same-day batch.

Workspace `armFixedTime()` also has `MIN_LEAD_MINUTES_FOR_FALLBACK` (60), `ARM_GRACE_MINUTES` (10), audits `skipped_fixed_time_too_soon` / `armed_immediate_fixed_time_fallback`. Those exist to paper over date−1 gaps; under same-day batch most of that branch goes away (fallback only for late same-day bookings if adopted).

---

## 3. Architecture precedent — single scheduled command

| Command | Cadence | Pattern |
|---|---|---|
| `theralink:check-subscription-expiry` | `dailyAt('08:00')` | Load candidates → act |
| `theralink:send-subscription-expiry-whatsapp` | `hourly` + `withoutOverlapping` + `onOneServer` | Scan → dedupe insert → dispatch job |

**Recommendation:** one new command, e.g. `theralink:send-fixed-time-appointment-reminders`, registered in `routes/console.php`:

```php
Schedule::command('theralink:send-fixed-time-appointment-reminders')
    ->everyMinute()
    ->name('send-fixed-time-appointment-reminders')
    ->withoutOverlapping()
    ->onOneServer();
```

**Why not per-therapist cron:** `reminder_time` varies (minute resolution). Dynamic per-user schedules are awkward in Laravel’s static `routes/console.php`. Matching `HH:MM` inside an every-minute command is the same “scan and filter” pattern as the hourly WhatsApp expiry command, just finer grain.

**Why one command for all therapists:** `therapist_profiles` is tiny. Filter `reminder_mode = fixed_time` AND minute match, then load today’s appointments per matching therapist (or one join query). No need for N schedules.

---

## 4. Schedule granularity & DB load

| Check | Result |
|---|---|
| Column type | Postgres `time without time zone`, **precision 0** (`HH:MM:SS`) — confirmed local; phase2 report shows same on migrate |
| Settings normalize | `UpdateTherapistReminderTimingAction` stores `H:i:s` (seconds usually `:00`) |
| Laravel scheduler | Minute resolution — `everyMinute()` is the right floor |

**Match rule (Beirut):** compare **hour+minute only**, ignore seconds drift:

- App: `now(config('app.timezone'))->format('H:i')`
- SQL: `to_char(reminder_time, 'HH24:MI') = to_char((NOW() AT TIME ZONE 'Asia/Beirut'), 'HH24:MI')`  
  or bind a single `H:i:00` and match `reminder_time` equal / truncated.

**Load at scale:**  
1. Index-friendly filter on small `therapist_profiles` (`reminder_mode`, optionally expression on time).  
2. Appointment query only for therapists whose minute matched (almost always 0–few rows per tick).  
3. Predicates: `date = today`, `status = scheduled`, `patient_id IS NOT NULL`, `reminder_sent_at IS NULL`, optionally `time > now()` so past slots in the day are skipped.  

`withoutOverlapping()` prevents double-send if a run exceeds 60s. `reminder_sent_at` + job token remain the durable idempotency keys (§5).

---

## 5. Never-resend & walk-in in a batch

Same guards as `arm()` today — push into the batch query / service:

| Guard | How it applies in batch |
|---|---|
| Walk-in | `patient_id IS NOT NULL` (exclude null) |
| Status | `status = 'scheduled'` only |
| Never resend | `reminder_sent_at IS NULL` |
| Overlap / double dispatch | Mint `reminder_job_id` before dispatch; `markSentIfCurrent` / `send()` no-op on mismatch or already-sent; `withoutOverlapping` on the command |
| Feature / lockout / kill switch | Reuse existing checks inside send path (`hasAutomation`, subscription lockout, WhatsApp reminders admin toggle) — prefer dispatching `SendAppointmentReminderJob` so `send()` stays the single delivery gate |

Cancelled / completed / missed / deleted rows never match `status = scheduled` (delete removes the row). **No reliance on leftover delayed jobs** for correctness under batch.

---

## 6. Decision: same-day booking **after** today’s fixed time

Example: Ghenwa books at 16:00 for a patient later **today**; `reminder_time` is 09:00; batch already ran.

| Option | Pros | Cons |
|---|---|---|
| **A. Immediate fallback** (recommended) | Patient still notified; mirrors workspace gap fix; therapist doesn’t silently miss | Sends “late” vs chosen clock |
| **B. Accept miss** | Pure batch semantics | Silent gap unless therapist UI surfaces it |

**Recommendation: A.** On `arm()` for `fixed_time` when `date = today` and `now > reminder_time` (and start still far enough), dispatch immediate/grace-delayed `SendAppointmentReminderJob` (reuse `armed_immediate_fixed_time_fallback` + existing 60m floor / 10m grace if still desired). Future days: **do not arm a delayed job** — leave for tomorrow’s / that day’s batch.

If start is within the floor window or already past: skip with audit (`skipped_fixed_time_too_soon` / `skipped_fixed_time_passed`) — no spam.

**Do not** only “surface to therapist” without a send path unless product explicitly accepts silent patient miss.

---

## 7. Lifecycle hooks under batch

`AppointmentService` call sites (Sep 3 recon; lines may have drifted slightly):

| Trigger | Call | Under batch |
|---|---|---|
| Create | `arm(..., 'create')` | **Change:** fixed_time → no date−1 delay; optional late same-day fallback only |
| Reschedule / patient change | `resetAndReconcileAfterStartChange` | **Change:** same — clear old token; don’t schedule date−1 job |
| Confirm / revert → Scheduled | `reconcileAfterRestore` | Same as arm |
| Complete / cancel / no-show / delete | `invalidate` | **Keep** — clears any transitional job token; cancel/no-show/complete flip status so batch excludes them even without invalidate |
| Settings timing save | `RearmTherapistUpcomingRemindersAction` | **Change** — see §8 |

**Cancelled appointment tomorrow:** status ≠ `scheduled` → absent from batch query. **No hook change required** for exclusion correctness; invalidate remains cheap hygiene.

Relative therapists: lifecycle unchanged.

---

## 8. What gets replaced vs reused

| Piece | Fate |
|---|---|
| `armFixedTime()` date−1 delayed dispatch | **Replace / gut** — stop arming future-day delayed jobs |
| Late same-day / after-cutoff branch (fallback / skip / too_soon) | **Reuse idea** for late bookings only (§6); drop “yesterday target” math |
| `skipped_fixed_time_missing` | **Reuse** — command + settings still skip therapists with null time |
| `skipped_fixed_time_passed` | **Narrow** — only start-already-past (or drop if query excludes past starts) |
| `skipped_fixed_time_too_soon` | **Reuse** if keeping 60m floor on late-book fallback |
| `armed_immediate_fixed_time_fallback` | **Reuse** for late same-day (and optionally late-book before tomorrow’s batch if product wants) |
| `SendAppointmentReminderJob` + `send()` | **Reuse** as delivery unit (rate limit, tries, audits) |
| `reminder_sent_at` / `reminder_job_id` correlation | **Reuse** |
| Relative `arm()` branch | **Unchanged** |
| `RearmTherapistUpcomingRemindersAction` | **Rewrite behavior for fixed_time:** invalidate existing delayed tokens for that therapist’s unsent rows; **do not** re-`armFixedTime` delays. Relative: keep invalidate + `arm`. Optionally no-op rearm when only switching clock within fixed_time (batch uses live profile time). |
| Settings UI copy | **Update** — day-before → same-day daily batch |
| Pest fixed-time date−1 cases | **Rewrite** for batch + late fallback |

---

## 9. Proposed command design (not implemented)

**Signature:** `theralink:send-fixed-time-appointment-reminders`

**Handle (sketch):**

1. `$now = now(config('app.timezone'))`; `$hhmm = $now->format('H:i')`; `$today = $now->toDateString()`.
2. Load `TherapistProfile` where `reminder_mode = fixed_time` and `reminder_time` minute-matches `$hhmm` (and time not null).
3. For each therapist (eager-load / join appointments):
   - Skip if !`hasAutomation` or subscription lockout (or let job/`send()` handle — prefer consistent with arm).
   - Select `appointment_schedules` where `therapist_id`, `date = $today`, `status = scheduled`, `patient_id IS NOT NULL`, `reminder_sent_at IS NULL`, and start still useful (`time` + duration or `time > now` / start > now).
4. For each row: mint UUID → `setJobId` → `SendAppointmentReminderJob::dispatch(...)->afterCommit()->delay(now())` (or small grace). Audit e.g. `reminder.batch_armed` / rely on existing `reminder.sent`.
5. Console summary: therapists matched, appointments queued, skips.

**Repository:** new method e.g. `findTodaysUnsentScheduledForFixedTimeBatch(int $therapistUserId, Carbon $now): Collection` — SQL only, no business logic beyond predicates.

**Idempotency:** second run same minute blocked by `withoutOverlapping`; if overlap slips through, `reminder_sent_at` / token mismatch prevents double WhatsApp.

---

## 10. Migration / cutover / Ghenwa backfill

No schema migration required for the batch model (`reminder_mode` / `reminder_time` stay).

**Deploy cutover steps (proposed):**

1. Deploy command + schedule + `arm()` fixed_time changes.
2. **Invalidate** all armed unsent jobs for `fixed_time` therapists (`UPDATE … SET reminder_job_id = NULL WHERE …`). Confirm §1.3 list first.
3. **Do not** re-arm delayed jobs for those rows.
4. **Catch-up for Ghenwa (and peers):** one-shot artisan option or deploy-time pass: for each fixed_time therapist, today’s linked scheduled unsent future appts with `now > reminder_time` → same immediate fallback path as §6. That recovers currently-skipped rows (253-class and same-day) that still have a future start.
5. Update Settings copy in the same release.
6. Verify next Beirut morning: at 09:00 for user 18, command queues her day’s linked appointments; relative therapists unaffected.

**Backfill is not** “invent reminder_job_id for date−1.” It is **cancel wrong delayed jobs** + **optional immediate send for still-future unsent same-day rows after cutoff**.

---

## 11. Relative mode — confirmation

```105:113:app/Domains/Appointments/Services/AppointmentReminderService.php
        if ($this->reminderMode($therapist) === ReminderMode::FixedTime) {
            $this->armFixedTime($appointment, $trigger, $actorId, $now, $startAt, $therapist);

            return;
        }
```

Everything after that branch (24h skip + `start − 24h` delay) is relative-only. Redesign scopes to the fixed_time branch + new command + rearm/settings copy. **No change** to relative formula, skip, or job class.

---

## 12. Scope summary

| Change | Keep / reuse |
|---|---|
| New every-minute scheduled command | `SendAppointmentReminderJob`, `send()`, rate limit |
| Gut date−1 arming in `armFixedTime()` | Walk-in / sent / status guards |
| Late-book immediate fallback (decision A) | `reminder_job_id` / `reminder_sent_at` |
| Adjust `RearmTherapistUpcomingRemindersAction` for fixed_time | Relative rearm path |
| Settings UI copy + Pest rewrites | Feature gate, lockout, WhatsApp kill switch in send |
| Cutover invalidate + optional catch-up | Cancel/complete/no-show/delete status exclusion |

---

## STOP GATE

Phase 1 complete. **No implementation changes made.**

Awaiting Najdi:

1. Paste §1.3 SQL results → finalize affected-therapist table and armed-job cancel list.  
2. Confirm §6 **Option A** (immediate fallback after cutoff) vs B.  
3. Confirm Settings copy rewrite to same-day batch in the same Phase 2.  
4. Approve command name / `everyMinute` + `withoutOverlapping` + `onOneServer`.
