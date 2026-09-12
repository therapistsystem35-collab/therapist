# Reminder timing modes (relative vs fixed daily time) — Phase 1 Recon

> **Historical — superseded:** This audit describes an earlier appointment/subscription reminder state (template variable counts, send timing, and resend suppression may differ from today). For the current integrated behavior, see [`reminder-flow-final-verification.md`](./reminder-flow-final-verification.md) (2026-09-11).

**Date:** 2026-09-03  
**Status:** Recon only — no code changes, no commits  
**Stop gate:** Review required before Phase 2 implementation

---

## Executive summary

All arm / invalidate / reset+re-arm / restore logic lives in **one class**: `AppointmentReminderService`. `AppointmentService` only invokes that interface. Target time is currently hardcoded in `arm()` as `$startAt->copy()->subHours(24)` after a skip-if-start-within-24h check. Phase 2 should branch **only inside `arm()`** so create, reschedule, restore, and the new retroactive rearm all inherit the formula.

**Stale-job correlation:** delayed jobs carry a UUID `jobId`. Send no-ops unless `appointment.reminder_job_id === $jobId`. Invalidation is `UPDATE reminder_job_id = NULL` (not deleting Redis jobs). Retroactive rearm must reuse **`clearJobId` / `invalidate`**, **not** `resetState()` (that also nulls `reminder_sent_at`).

**Already-sent:** `arm()` returns immediately if `reminder_sent_at !== null` (does not clear job id). Keep that as the hard never-resend gate for both modes and for settings rearm.

**Profile at arm time:** `findForExecution()` already eager-loads `therapist.therapistProfile` (send path). **`arm()` does not.** It loads `User::query()->find(therapist_id)` without the profile. Phase 2 must `with('therapistProfile')` (or load profile by `user_id`) before reading `reminder_mode` / `reminder_time`.

**Queue:** production/local compose use **Redis**. **No job in this repo uses `Illuminate\Queue\Middleware\RateLimited`.** HTTP `RateLimiter::for()` exists (login, contact, waiting-list). Production `CACHE_STORE=redis` — suitable for the job limiter.

**Timezone:** single app TZ **`Asia/Beirut`**. No per-therapist timezone column. Compute `(appointment.date − 1 day) at reminder_time` in `config('app.timezone')`, same as `startAt()`.

**Production baseline (item 8):** not queried from this environment. Exact SQL is in §8 for VPS/replica.

---

## 1. Reminder service — exact methods

| Role | File | Method | Lines |
|---|---|---|---|
| Interface | `app/Domains/Appointments/Interface/Services/IAppointmentReminderService.php` | `arm`, `invalidate`, `resetAndReconcileAfterStartChange`, `reconcileAfterRestore`, `send`, `recordFinalFailure` | 12–36 |
| Implementation | `app/Domains/Appointments/Services/AppointmentReminderService.php` | same | 44–175 |
| Persistence | `app/Domains/Appointments/Repositories/AppointmentReminderRepository.php` | `setJobId`, `clearJobId`, `clearJobIdIfMatches`, `resetState`, `markSentIfCurrent` | 23–66 |
| Job | `app/Domains/Appointments/Jobs/SendAppointmentReminderJob.php` | `handle` → `SendAppointmentReminderAction` | 42–49 |

### 1.1 `arm()` — target timestamp lives here (only)

```44:146:app/Domains/Appointments/Services/AppointmentReminderService.php
    public function arm(...): void
    {
        // feature gate → skipped_feature_gate
        // subscription lockout → skipped_subscription_lockout
        // patient_id null → clearJobId, return (walk-in)
        // status !== Scheduled → clearJobId, return
        // reminder_sent_at !== null → return (never re-arm sent)
        $now = now(config('app.timezone'));
        $startAt = $this->startAt($appointment);
        if ($startAt->lt($now->copy()->addHours(24))) {
            clearJobId + audit reminder.skipped_less_than_24h
            return
        }
        $jobId = Str::uuid();
        $remindAt = $startAt->copy()->subHours(24);
        setJobId; dispatch SendAppointmentReminderJob->delay($remindAt);
        audit reminder.armed { appointment_id, remind_at, trigger }
    }
```

**Phase 2 branch point:** after the already-sent / walk-in / status guards:

| Mode | Skip-if-past | `$remindAt` |
|---|---|---|
| `relative` (default / missing) | existing `$startAt < now+24h` | `$startAt->subHours(24)` — **do not change this formula** |
| `fixed_time` | computed target `< now` → new audit, `clearJobId`, no dispatch | `(date − 1 day)` at `reminder_time` in `Asia/Beirut` |

If `reminder_mode = fixed_time` and `reminder_time` is null: Settings must require the time on save. `arm()` should still skip with a dedicated audit (recommend `reminder.skipped_fixed_time_missing`) rather than inventing a clock time.

Relative skip (`< 24h to start`) must **not** apply to `fixed_time`. A 6h-away appointment at 09:00 with `reminder_time` 20:00 yesterday is already past → skip-if-past. A 6h-away appointment with `reminder_time` still ahead today would still be in the past if target is **date−1**. Target is always **the calendar day before `appointment.date`**, not “today at reminder_time”.

`startAt()`:

```304:310:app/Domains/Appointments/Services/AppointmentReminderService.php
        return Carbon::parse(
            $appointment->date->format('Y-m-d').' '.(string) $appointment->time,
            (string) config('app.timezone'),
        );
```

### 1.2 `invalidate()`

```148:151:app/Domains/Appointments/Services/AppointmentReminderService.php
    public function invalidate(int $appointmentId): void
    {
        $this->repository->clearJobId($appointmentId);
    }
```

`clearJobId`: `UPDATE appointment_schedules SET reminder_job_id = NULL WHERE id = ?`. Does **not** touch `reminder_sent_at`. **This is what retroactive rearm should use** before `arm()`.

### 1.3 `resetAndReconcileAfterStartChange()` (reschedule / patient change)

```153:164:app/Domains/Appointments/Services/AppointmentReminderService.php
        $this->repository->resetState($appointmentId);
        $appointment = $this->repository->findForExecution($appointmentId);
        if ($appointment !== null && $appointment->status === AppointmentStatus::Scheduled) {
            $this->arm($appointment, 'reschedule', $actorId);
        }
```

`resetState` sets **both** `reminder_job_id` and **`reminder_sent_at` to null**. That is correct for date/time change (patient may need a new reminder). **Forbidden for settings-change rearm** — would allow a second WhatsApp after a successful send.

### 1.4 `reconcileAfterRestore()`

```166:175:app/Domains/Appointments/Services/AppointmentReminderService.php
        $appointment = $this->repository->findForExecution($appointmentId);
        if ($appointment !== null) {
            $this->arm($appointment, 'restore', $actorId);
        }
```

Does not call `resetState`. `arm()` then no-ops if already sent.

### 1.5 Send-time job correlation (must not change)

```181:187:app/Domains/Appointments/Services/AppointmentReminderService.php
        if ($appointment === null
            || $appointment->status !== AppointmentStatus::Scheduled
            || $appointment->patient_id === null
            || $appointment->reminder_job_id !== $jobId
            || $appointment->reminder_sent_at !== null) {
            return;
        }
```

A delayed job whose UUID was overwritten or cleared becomes a silent no-op. **Do not change `send()`.**

---

## 2. `AppointmentService` call sites (complete)

File: `app/Domains/Appointments/Services/AppointmentService.php`

| Trigger | Method | Line | Reminder call | `arm()` `$trigger` |
|---|---|---|---|---|
| Create | `create()` | **104** | `arm($appointment, 'create', $data->therapistId)` | `create` |
| Date/time **or patient** change | `update()` | **216–220** | `resetAndReconcileAfterStartChange($updated->id, $therapistId)` | `reschedule` |
| Confirm → Scheduled | `confirm()` | **294** | `reconcileAfterRestore($id, $therapistId)` | `restore` |
| Complete | `complete()` | **305** | `invalidate($id)` | — |
| Cancel | `cancel()` | **320** | `invalidate($id)` | — |
| Missed | `markNoShow()` | **335** | `invalidate($id)` | — |
| Revert to Scheduled | `revertToScheduled()` | **366** | `reconcileAfterRestore($id, $therapistId)` | `restore` |
| Delete | `delete()` | **380** | `invalidate($id)` | — |

`update()` only re-arms when `patientChanged` **or** `scheduleStartKey` (date+time) changed. Duration/type/location-only edits do **not** re-arm. Phase 2 does not need extra `update()` call sites if the formula lives in `arm()`.

Restore-to-scheduled is **two** methods: `confirm()` and `revertToScheduled()`.

---

## 3. Stale `reminder_job_id` invalidation (reuse for rearm)

1. **Writer:** `setJobId` / `clearJobId` / `clearJobIdIfMatches` / `resetState` on `appointment_schedules`.
2. **Worker:** `SendAppointmentReminderJob` payload is `(appointmentId, jobId)`.
3. **Guard:** `send()` requires `reminder_job_id === $jobId`.

Invalidate = null the column. Redis still holds the delayed job; it fires and exits. Retroactive rearm:

```
for each matching row:
  invalidate(id)           // clearJobId only
  arm(fresh row, 'settings_rearm', actorId)
```

`arm()` then: skip if sent / walk-in / not scheduled / skip-if-past; else new UUID + `delay($remindAt)`.

**Do not** `resetState()` in this loop.

---

## 4. `therapist.therapistProfile` at arm time

| Path | Eager load |
|---|---|
| `findForExecution()` (send, reschedule fetch, restore fetch) | **Yes:** `therapist.therapistProfile`, `patient.user`, `therapistLocation` |
| `arm()` therapist lookup | **No:** `User::query()->find((int) $appointment->therapist_id)` (line 65) |
| `create()` in-memory `$appointment` | Fresh insert; `therapist` relation typically **not** loaded |

Display-name send path was fixed via `findForExecution()`. **Arm still needs an explicit profile load** for `reminder_mode` / `reminder_time`. Recommend one query: `User::query()->with('therapistProfile')->find(...)`. Default missing profile to **relative** (matches migration default).

---

## 5. Queue and rate limiting

| Item | Value |
|---|---|
| `config/queue.php` default | `env('QUEUE_CONNECTION', 'database')` |
| Compose local/prod | `QUEUE_CONNECTION=redis` (`.env.production.example`, `docker-compose.prod.yml`) |
| Tests | `sync` (`tests/Pest.php`) |
| `CACHE_STORE` production | `redis` (`.env.production.example`) — `RateLimiter` / job `RateLimited` use cache |
| Jobs using `Illuminate\Queue\Middleware\RateLimited` | **None** (first in this codebase) |
| HTTP `RateLimiter::for()` | `FortifyServiceProvider` (login, 2FA), `ContactServiceProvider`, `WaitingListServiceProvider` |
| `AppServiceProvider` job limiter | **Not present** — register here or a small `AppointmentServiceProvider` next to existing appointment bindings |

**Phase 2 recommendation:**

```php
// SendAppointmentReminderJob
public function middleware(): array
{
    return [new RateLimited('appointment-reminders')];
}

// AppServiceProvider::boot
RateLimiter::for('appointment-reminders', function (): Limit {
    return Limit::perSecond(25)->by('twilio-whatsapp');
});
```

Global `by()` key = one shared Twilio sender. Target **25/sec** (band 20–30, under 80 MPS). Tests use `sync` — middleware still present; do not assert Redis wait in Pest. Smoke: `middleware()` returns `RateLimited` named `appointment-reminders`.

`RateLimited` **releases** the job back to the queue when the limit is hit; it does not drop sends.

---

## 6. Timezone

| Concept | Finding |
|---|---|
| App timezone | **`Asia/Beirut`** (`config/app.php` line 94, not env-overridable in that file) |
| Per-therapist TZ | **None** on `therapist_profiles` / `users` |
| Appointment start | `startAt()` concatenates `date` + `time` in `config('app.timezone')` |

Fixed-time target:

```php
Carbon::parse(
    $appointment->date->copy()->subDay()->format('Y-m-d').' '.$reminderTime,
    (string) config('app.timezone'),
);
```

`reminder_time` column: Laravel `time` → `H:i:s`. Compare skip-if-past with `now(config('app.timezone'))` like the 24h skip.

---

## 7. Audit pattern — `reminder.skipped_less_than_24h`

Call site `AppointmentReminderService::arm()` lines 102–116:

```php
$this->auditLogService->log(
    'reminder.skipped_less_than_24h',
    $appointment,
    $actorId,
    [],
    [
        'appointment_id' => (int) $appointment->id,
        'trigger' => $trigger,
        'appointment_start' => $startAt->toIso8601String(),
    ],
);
```

Convention: `reminder.<verb_or_skip_reason>`, entity = appointment, `oldValues` `[]`, `newValues` include `appointment_id` + `trigger` + ISO timestamps.

**Phase 2 new events (match that shape):**

| Action | Suggested name | Extra payload |
|---|---|---|
| Fixed target already past | `reminder.skipped_fixed_time_passed` | `appointment_id`, `trigger`, `remind_at`, `appointment_start` |
| Settings rearm dispatched | existing `reminder.armed` | `trigger` = `'settings_rearm'`, `remind_at` |
| Optional: missing time | `reminder.skipped_fixed_time_missing` | `appointment_id`, `trigger` |

`ActivityLabels` / `ActivityDescriptionResolver` currently have **no** `reminder.*` keys; existing reminder audits still persist. Optional Phase 2: add labels for the new skip (and existing ones) — not required for functional parity.

---

## 8. Production baseline query (read-only)

**Not executed here** (no production DB from this workspace). Run on VPS/replica **before deploy** and again after:

```sql
SELECT COUNT(*) AS armed_unsent_scheduled
FROM appointment_schedules
WHERE reminder_sent_at IS NULL
  AND reminder_job_id IS NOT NULL
  AND status = 'scheduled';
```

Optional breakdown:

```sql
SELECT therapist_id, COUNT(*) AS n
FROM appointment_schedules
WHERE reminder_sent_at IS NULL
  AND reminder_job_id IS NOT NULL
  AND status = 'scheduled'
GROUP BY therapist_id
ORDER BY n DESC;
```

**Migration must not change these counts.** After a therapist saves timing, only **that** therapist’s matching rows may get **new** UUIDs; global COUNT may stay equal if every row is re-armed, or drop only for that therapist’s skip-if-past rows (expected, not a migration effect).

---

## 9. Settings UI precedent

| Item | Path |
|---|---|
| Page | `app/Filament/Physio/Pages/Settings.php` |
| Appointment tab Blade | `resources/views/filament/physio/pages/settings.blade.php` (`x-show="activeTab === 'appointment'"`) |
| Direct-submit + toast | `saveReminderDisplayName()` — `wire:click`, Filament `Notification`, no confirm modal |

Place mode selector + conditional time picker on the Appointment tab (reminder preview card or its own compact card). Gate behind `appointmentRemindersEnabled()` (same automation feature as preview) so Starter does not see controls they cannot use.

Validation: `reminder_mode` in `relative|fixed_time`; `reminder_time` `required_if:mode,fixed_time`, `date_format:H:i` (or `H:i:s`).

---

## 10. Phase 2 file scope (confirmed)

### Must touch

| File | Change |
|---|---|
| `database/migrations/*_add_reminder_timing_to_therapist_profiles_table.php` | `reminder_mode` string/enum default `relative`; `reminder_time` nullable `time` |
| `app/Domains/Therapists/Enums/ReminderMode.php` | **New** |
| `app/Domains/Therapists/Models/TherapistProfile.php` | fillable + cast |
| `AppointmentReminderService::arm()` | formula branch + skip-if-past; load profile |
| `app/Domains/Therapists/DTO/UpdateTherapistReminderTimingData.php` | **New** |
| `ITherapistRepository` + `TherapistRepository` | dedicated persist method (mirror `updateReminderDisplayName`) |
| `app/Domains/Therapists/Actions/UpdateTherapistReminderTimingAction.php` | persist profile columns + audit |
| `app/Domains/Appointments/Actions/RearmTherapistUpcomingRemindersAction.php` | **New** — query Decision 6, invalidate + `arm(..., 'settings_rearm')` |
| `Settings.php` + `settings.blade.php` | UI + thin save → timing action → rearm action |
| `SendAppointmentReminderJob` | `middleware()` |
| `AppServiceProvider::boot()` | `RateLimiter::for('appointment-reminders')` — `AppointmentServiceProvider` has `register()` only, no `boot()` |
| `tests/Feature/Domains/Appointments/AppointmentReminderTest.php` | cases from verification list |

### Must not touch

- `send()`, template SIDs, `{{1}}`–`{{5}}`
- Migration of `appointment_schedules`
- `resetState()` semantics (except do not call it from rearm)

### VPS migrate (do not assume deploy ran it)

`docs/Deployment/process.md` currently documents auto-migrate on `main` deploy; the standing operational rule is still to **confirm the schema** and keep a manual fallback. This workspace has `docker-compose.prod.yml` only (no `docker-compose.traefik.yml`). From `/root/therapist`:

```bash
docker compose --env-file .env.production -f docker-compose.prod.yml \
  run --rm app php artisan migrate --force --no-interaction
```

---

## 11. Retroactive rearm query (Decision 6)

```php
AppointmentSchedule::query()
    ->where('therapist_id', $therapistUserId)
    ->where('status', AppointmentStatus::Scheduled)
    ->whereNull('reminder_sent_at')
    ->whereNotNull('patient_id')
    ->get()
    ->filter(fn (AppointmentSchedule $a) => $this->startAt($a)->gt(now(config('app.timezone'))));
```

Prefer pushing `start > now()` into SQL (`date`/`time` vs `now()` in `Asia/Beirut`) to avoid loading all scheduled unsent rows. Walk-ins excluded by `patient_id IS NOT NULL`. Other therapists excluded by `therapist_id`. Already-sent excluded by `reminder_sent_at IS NULL`. Then `invalidate` + `arm` (sent rows never enter the query).

---

## 12. Verification notes for implementer

- Relative regression: `remind_at` ISO equals `start − 24h`; same skip as today.
- Fixed-time: `remind_at` = previous calendar day + `reminder_time`.
- Skip-if-past: no `jobs` / recording channel message; `reminder_job_id` null; `reminder.skipped_fixed_time_passed` exists.
- Rearm scoped; other therapists’ `reminder_job_id` unchanged (byte compare).
- Already-sent: `reminder_job_id` and `reminder_sent_at` unchanged after mode flip.
- Job `middleware()` contains `RateLimited`.
- Migration: `therapist_profiles` count unchanged; appointment reminder columns unchanged (hash or checksum).

---

**STOP — Phase 1 complete. Awaiting review before Phase 2.**
