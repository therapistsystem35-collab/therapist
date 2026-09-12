# Reminder timing modes — Phase 2 report

> **Historical — superseded:** This audit describes an earlier appointment/subscription reminder state (template variable counts, send timing, and resend suppression may differ from today). For the current integrated behavior, see [`reminder-flow-final-verification.md`](./reminder-flow-final-verification.md) (2026-09-11).

**Date:** 2026-09-03  
**Status:** Implementation complete. **Not committed. Not pushed. Not deployed to VPS.**

---

## What shipped (code only)

Therapists can choose **relative** (start − 24h, unchanged) or **fixed daily time** (previous calendar day at `reminder_time`, `Asia/Beirut`). Existing appointment lifecycle hooks are unchanged. Retroactive rearm runs after a successful timing save. `SendAppointmentReminderJob` is globally rate-limited at 25/sec.

---

## Decisions implemented

| # | Result |
|---|---|
| Enum + columns | `ReminderMode::Relative` / `FixedTime`; `therapist_profiles.reminder_mode` default `relative`; `reminder_time` nullable |
| Relative formula | Unchanged: `$startAt->copy()->subHours(24)` and skip `$startAt < now+24h` |
| Fixed formula | `(date − 1 day)` at `reminder_time` in `config('app.timezone')` |
| Skip missing time | `clearJobId` + `reminder.skipped_fixed_time_missing` |
| Skip if past | `clearJobId` + `reminder.skipped_fixed_time_passed` (`remind_at` + `appointment_start`) |
| Never resend | `reminder_sent_at !== null` still returns before any mode branch |
| Profile load | `User::query()->with('therapistProfile')->find(...)`; missing profile → relative |
| Rearm | `invalidate` then `arm(..., 'settings_rearm')` — **never** `resetState()` |
| Settings validation | `required` mode; `required_if` time when `fixed_time` |
| Migration | Additive only; did not touch `appointment_schedules` |
| Rate limit | `RateLimiter::for('appointment-reminders')` → `Limit::perSecond(25)->by('twilio-whatsapp')` |

---

## Files

- `database/migrations/2026_09_03_140000_add_reminder_timing_to_therapist_profiles_table.php`
- `app/Domains/Therapists/Enums/ReminderMode.php`
- `app/Domains/Therapists/Models/TherapistProfile.php`
- `app/Domains/Appointments/Services/AppointmentReminderService.php`
- `app/Domains/Therapists/DTO/UpdateTherapistReminderTimingData.php`
- `app/Domains/Therapists/Interface/Repositories/ITherapistRepository.php` + `TherapistRepository`
- `app/Domains/Therapists/Actions/UpdateTherapistReminderTimingAction.php`
- `app/Domains/Appointments/Interface/Repositories/IAppointmentReminderRepository.php` + `AppointmentReminderRepository` (`findUpcomingUnsentScheduledForTherapist` — SQL `start > now()`)
- `app/Domains/Appointments/Actions/RearmTherapistUpcomingRemindersAction.php`
- `app/Filament/Physio/Pages/Settings.php`
- `resources/views/filament/physio/pages/settings.blade.php`
- `public/css/filament/Physio/Pages/settings.css`
- `app/Domains/Appointments/Jobs/SendAppointmentReminderJob.php`
- `app/Providers/AppServiceProvider.php`
- `app/Domains/System_Loggings/Support/ActivityLabels.php`
- `app/Domains/System_Loggings/Services/ActivityDescriptionResolver.php`
- `tests/Feature/Domains/Appointments/AppointmentReminderTest.php`

`send()`, template SIDs, `{{1}}`–`{{5}}`, and `resetState()` semantics were not changed.

---

## Verification — Pest (`AppointmentReminderTest`)

35 passed (183 assertions), including:

- Relative regression: `remind_at` still `start − 24h` even if `reminder_time` is stored
- Fixed-time: previous day + `reminder_time`
- Missing time / skip-if-past audits; relative 24h skip **not** applied to fixed-time
- Settings `fixed_time` with empty time: validation error; no persist; no audit; no job
- Rearm scoped to this therapist / future / unsent / non-walk-in
- Already-sent `reminder_job_id` + `reminder_sent_at` unchanged
- Other therapists’ job IDs unchanged
- Job `middleware()` is `RateLimited` named `appointment-reminders`

---

## Verification — two consecutive full Pest runs

Command: `docker compose -f docker-compose.yml -f docker-compose.local.yml exec -T app php artisan test`

| Run | Passed | Assertions | Skipped | Risky | Failed | Duration |
|---|---|---|---|---|---|---|
| 1 | **3254** | **18250** | **3** | **1** | 0 | 520.42s |
| 2 | **3254** | **18250** | **3** | **1** | 0 | 534.92s |

Counts match. The one risky test is pre-existing (`OTP and activation paths remain ungated` → “it still sends manual…”) and is not from this change.

---

## Verification — migration dry-run (local Docker `therapist`, not VPS)

`--pretend` SQL (only these two statements):

```sql
alter table "therapist_profiles" add column "reminder_mode" varchar(255) not null default 'relative';
alter table "therapist_profiles" add column "reminder_time" time(0) without time zone null;
```

Then the same migration was applied **locally** (`therapist` DB) to confirm row counts. **Not production.**

| Metric | Before | After |
|---|---|---|
| `therapist_profiles` count | 19 | 19 |
| `appointment_schedules` count | 77 | 77 |
| `armed_unsent_scheduled` | 0 | 0 |
| `reminder_job_id` + `reminder_sent_at` checksum | `a7d3ca85a4245150ea5346284bcaddb5` | `a7d3ca85a4245150ea5346284bcaddb5` |
| `reminder_mode` | (column missing) | all 19 = `relative` |
| `reminder_time` | — | all 19 `NULL` |

Appointment reminder tokens were byte-for-byte unchanged by the migration.

Testing-DB Pest case (`it does not mutate appointment reminder tokens when the timing migration is already applied`) also passed: `migrate --force` with the migration already applied left checksums identical.

---

## Production baseline (not run)

Do **not** treat local `armed_unsent_scheduled = 0` as production. Before VPS deploy, run on production/replica:

```sql
SELECT COUNT(*) AS armed_unsent_scheduled
FROM appointment_schedules
WHERE reminder_sent_at IS NULL
  AND reminder_job_id IS NOT NULL
  AND status = 'scheduled';

SELECT therapist_id, COUNT(*) AS n
FROM appointment_schedules
WHERE reminder_sent_at IS NULL
  AND reminder_job_id IS NOT NULL
  AND status = 'scheduled'
GROUP BY therapist_id
ORDER BY n DESC;
```

Save the result, deploy, migrate, re-run, and report the numeric diff.

---

## VPS migrate (manual — do not assume deploy ran it)

From `/root/therapist`, **exec** against the running `app` container (standing deploy convention):

```bash
docker compose --env-file .env.production \
  -f docker-compose.prod.yml \
  -f docker-compose.traefik.yml \
  exec -T app php artisan migrate --force --no-interaction
```

Confirm `2026_09_03_140000_add_reminder_timing_to_therapist_profiles_table` is the only new migration before running.

---

## UI

Settings → Appointment tab (automation / Basic+ only): **24 hours before** vs **Fixed daily time**, time picker when fixed, **Save reminder timing**, Filament toast, no confirm modal.

---

## Stop gate

No git add/commit/push. No VPS deploy. Production baseline query not executed from this environment.
