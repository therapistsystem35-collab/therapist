# Therapist timezone flow — Phase 1 Recon

**Date:** 2026-09-12  
**Scope:** Find every place the system assumes a single global timezone, and list what would need to change to support one IANA timezone per therapist (default `Asia/Beirut`).  
**Mode:** Read-only — no schema changes, no code changes, no migrations, no tests.  
**Stop gate:** Wait for review before any implementation phase is scoped.

Verified against current code, live local PostgreSQL (`information_schema`), and the running Docker `app` / `scheduler` containers. Prior docs (appointment-reminder, subscription, backup audits) were treated as stale until re-checked.

---

## Executive summary

| Area | Finding |
|------|---------|
| **App timezone** | Hardcoded `'timezone' => 'Asia/Beirut'` in `config/app.php`. **Not** read from `APP_TIMEZONE`. `env('APP_TIMEZONE')` is `NULL` in the running app container. |
| **Per-therapist TZ** | **None.** Zero columns named timezone / locale / country / region anywhere in `public`. |
| **DB awareness** | **0** `timestamptz` columns. Appointment wall-clock is a naive `date` + `time without time zone`. All Laravel `timestamp()` columns are `timestamp(0) without time zone`. |
| **Reminder "start − 24h"** | Computed in `AppointmentReminderSendInstantResolver::resolve()` after both `$now` and `$startAt` are forced into `config('app.timezone')`. Delayed job does **not** re-derive send time at execution. |
| **Close / past-vs-future** | `AppointmentSchedule::endTime()` / `isPast()` parse `date + time` with Carbon's **default** timezone (Laravel boot sets that to `Asia/Beirut`). Same single-zone assumption. |
| **UI "today"** | Dashboard, Appointments stat cards, calendar pin, daily briefing, patient next-visit, and appointment-chain past/today/upcoming all use `Carbon::now()` / `now()` / `today()` in app TZ. |
| **FullCalendar** | No `timeZone` option. Events are ISO-8601 with the Beirut offset; FullCalendar defaults to the **browser** zone. Already wrong for a therapist whose laptop is not `Asia/Beirut`. |
| **Settings home** | Physio Settings tabs: **Profile / Appointment / Security**. No timezone field. Closest storage pattern is `therapist_profiles` preferences (currency, `reminder_mode` / `reminder_time`). |

---

## 1. Current timezone configuration

### Confirmed value

| Source | Value | How confirmed |
|--------|-------|----------------|
| `config/app.php` line 94 | **`'Asia/Beirut'`** (literal, not `env()`) | File read |
| `APP_TIMEZONE` in `.env` / `.env.example` / `env/.env.example` | **Absent** | Grep |
| Running app container after Laravel boot | `config('app.timezone') = Asia/Beirut`; `date_default_timezone_get() = Asia/Beirut`; `now() = 2026-09-12T20:36:13+03:00` | `php artisan tinker` in `app` |
| `env('APP_TIMEZONE')` in that container | `NULL` | Same tinker call |

Laravel's `Application` boot calls `date_default_timezone_set(config('app.timezone'))`. After boot, bare `now()`, `Carbon::now()`, `Carbon::parse(...)`, and `->isPast()` / `->isToday()` all use **Asia/Beirut**.

### PHP / OS clocks (not the same thing as the app TZ)

| Clock | This environment | Notes |
|-------|------------------|-------|
| WSL host `timedatectl` | **Asia/Beirut** (EEST, +0300) | Dev machine only |
| Host PHP CLI **without** Laravel (`php -r`) | **UTC** (`date.timezone=UTC`) | Host PHP is 8.3; cannot run artisan |
| Docker `app` and `scheduler` OS | **Etc/UTC**; `TZ` unset; `/etc/localtime` → UTC | Confirmed in both containers |
| Docker PHP **before** Laravel boot | **UTC** (`php.ini` / `date_default_timezone_get()`) | Same containers |
| Docker PHP **after** Laravel boot | **Asia/Beirut** | App container tinker |
| `Dockerfile` / `Dockerfile.prod` / compose files | No `TZ=` / timezone ENV | Grep |

`Schedule::dailyAt('06:00')` / `'08:00'` / `'01:00'` etc. in `routes/console.php` have **no** `->timezone(...)` overrides. Laravel interprets those clock times in `config('app.timezone')` (`Asia/Beirut`), not the container's UTC OS clock.

### Production VPS — **unconfirmed**

No SSH / production `.env` access in this pass. What **is** confirmed from repo + local Docker (same images the VPS deploy uses):

- Application code will boot as **Asia/Beirut** regardless of host OS, because `config/app.php` is hardcoded.
- Official images do **not** set container `TZ`. If production runs these images, the **OS/PHP-ini** clock is UTC and Laravel then overrides to Beirut — same as local Docker.
- Host VPS `timedatectl` remains **unconfirmed**.

### Per-request / per-model timezone override

**None found.** Grep across `app/` for `date_default_timezone_set`, `Config::set('app.timezone'`, `config(['app.timezone'` (production code), and model-level `->setTimezone(` found:

| Hit | Role |
|-----|------|
| `AppointmentReminderService`, `AppointmentReminderSendInstantResolver`, `AppointmentReminderWindow`, `AppointmentReminderRepository`, `SendFixedTimeAppointmentRemindersCommand` | Force **app** TZ, not a therapist TZ |
| `GetDailyBriefingAction`, `DailyBriefingSeenStore`, Settings reminder preview | Same — `config('app.timezone')` |
| `SystemErrors`, `system-activity.blade.php`, contact-form mail | Admin/ops display in app TZ |
| `DeviceDetectionService` + login hidden `timezone` | Browser TZ hashed into device fingerprint only — **not** used for scheduling |
| Tests | Many pin `config(['app.timezone' => 'Asia/Beirut'])` |

`SendAppointmentReminderJob` and `CloseAppointmentAtEndTimeJob` contain **no** Carbon / timezone calls.

---

## 2. Date / time column inventory

Live PostgreSQL (`information_schema`, local Docker DB `therapist`, 2026-09-12).

**Global fact:** `timestamp with time zone` column count = **0**. No `dateTimeTz()` / `timestampTz()` migrations exist.

### Business-logic columns (not housekeeping `created_at` / `updated_at` / `deleted_at`)

| Table | Column | PG type | TZ-aware? | Relevance |
|-------|--------|---------|-----------|-----------|
| `appointment_schedules` | `date` | `date` | No | Appointment calendar day (naive) |
| `appointment_schedules` | `time` | `time without time zone` | No | Appointment clock (naive). Eloquent does **not** cast it; stored/read as string `HH:MM:SS` |
| `appointment_schedules` | `reminder_sent_at` | `timestamp(0) without time zone` | No | Send receipt; compared as instant via Laravel datetime cast |
| `appointment_schedules` | `reminder_job_id` | `varchar` | n/a | Correlation token for delayed reminder job |
| `appointment_schedules` | `close_job_id` | `varchar` | n/a | Correlation token for delayed auto-close job |
| `therapist_profiles` | `subscription_ends_at` | `timestamp(0) without time zone` | No | Plan end / lockout / expiry alerts |
| `therapist_profiles` | `reminder_time` | `time without time zone` | No | Fixed-time reminder clock (therapist-chosen HH:MM, interpreted in **app** TZ today) |
| `therapist_profiles` | `plan_expiry_popup_acknowledged_at` | `timestamp(0) without time zone` | No | Ack stamp |
| `therapist_profiles` | `referral_gift_granted_at` | `timestamp(0) without time zone` | No | Gift stamp |
| `therapist_profiles` | `referral_gift_popup_acknowledged_at` | `timestamp(0) without time zone` | No | Ack stamp |
| `account_activation_tokens` | `expires_at` | `timestamp(0) without time zone` | No | 48h relative from `now()` |
| `account_activation_tokens` | `consumed_at` | `timestamp(0) without time zone` | No | Consume stamp |
| `users` | `otp_expires_at` | `timestamp(0) without time zone` | No | Password-reset OTP, 10 minutes from `now()` |
| `users` | `date_of_birth` | `date` | No | Identity (calendar date) |
| `users` | `locked_until` | `timestamp(0) without time zone` | No | Auth lockout instant |
| `users` | `blocked_at` / `last_login_at` / `last_seen_at` / `portal_enabled_at` / `account_claimed_at` | `timestamp(0) without time zone` | No | Auth / portal stamps |
| `patients` | `pending_since` | `timestamp(0) without time zone` | No | Reports-access stale timer |
| `patients` | `referred_date` / `first_visit_date` | `date` | No | Clinical calendar dates |
| `workout_sessions` | `session_date` | `date` | No | Session day; follow-up “30 days” math |
| `injuries` | `injury_date` / `end_date` / `date_of_referral` | `date` | No | Case calendar dates |
| `therapist_addons` | `started_at` / `current_period_ends_at` / `cancelled_at` / `expiry_popup_acknowledged_at` | `timestamp(0) without time zone` | No | Add-on window |
| `subscription_expiry_whatsapp_deliveries` | `captured_subscription_ends_at` / `sent_at` / `failed_at` | `timestamp(0) without time zone` | No | Expiry WA pipeline |
| `subscriptions` | `cancelled_at` | `timestamp(0) without time zone` | No | Cancel stamp |
| `add_validity_days` | `from_date` / `to_date` | `timestamp(0) without time zone` | No | Manual / grace extensions |
| `discount_subscription_plans` | `expiry_date` | `date` | No | Promo calendar date vs `Carbon::today()` |
| `therapist_export_requests` / `physio_export_requests` | `requested_at` / `generated_at` / `expires_at` / `export_started_at` | `timestamp(0) without time zone` | No | Relative retention hours |
| `therapist_leads` | `follow_up_date` | `date` | No | Admin CRM; `whereDate < now()->toDateString()` |
| `transactions` | `transaction_date` | `date` | No | Finance day |
| `medical_history` | `since` | `date` | No | Clinical |
| `medication_history` | `start_date` / `end_date` | `date` | No | Clinical |
| `surgical_history` | `surgery_date` | `date` | No | Clinical |
| `reminders` | `remind_at` | `timestamp(0) without time zone` | No | Table + model exist; **no app callers** found (legacy / unused) |
| `monthly_neglected_cases_report_deliveries` | `report_month` | `date` | No | Month key in app TZ |
| `contact_submissions` | `submitted_at` / `viewed_at` | `timestamp(0) without time zone` | No | Displayed in app TZ in mail / admin |
| `form_entries` | `assigned_at` / `filled_at` | `timestamp(0) without time zone` | No | Assignment stamps |
| `payments` / `addon_payments` | `paid_at` / `failed_at` | `timestamp(0) without time zone` | No | Payment stamps |

Housekeeping `created_at` / `updated_at` / `deleted_at` on every table are also `timestamp(0) without time zone`. Laravel datetime casts interpret them in `Asia/Beirut`.

### Location / locale fields that could hint at a therapist’s zone

**Checked. Nothing is used for time calculations.**

| Field | Exists? | Used for TZ? |
|-------|---------|--------------|
| `therapist_profiles.timezone` | **No** | — |
| `users.timezone` | **No** | — |
| `therapist_locations` country / TZ | **No** — only `name`, `address` (free text), `phone`, `maps_url`, `is_default` | Address is reminder copy only |
| `therapist_profiles.clinic_address` | Yes (legacy string, still fillable) | Not used for TZ |
| `users.nationality` | Yes, nullable | Patient identity + therapist user row; **not** on Physio Settings Profile form |
| `users.address` | Yes, encrypted | Not on Physio Settings Profile form |
| Phone country picker on Settings | UI only (E.164), not a location | No |
| Login `timezone` hidden field | Browser IANA string → device fingerprint hash | **Not** stored as a scheduling preference |

**Conclusion:** a new `therapist_profiles.timezone` column would be a green-field field. Nationality / clinic address / location address are too free-form to infer an IANA zone.

---

## 3. Appointment reminder pipeline (full trace)

### Modes

Stored on `therapist_profiles`:

- `reminder_mode` (`relative` default / `fixed_time`)
- `reminder_time` (`time without time zone`, required only for fixed-time)

Both clocks are interpreted in **`config('app.timezone')`** today.

### Relative mode — “start − 24h”

1. **Create / restore / reschedule** → `AppointmentService` → `AppointmentReminderService::arm()`.
2. `$now = now(config('app.timezone'))`.
3. `$startAt = startAt($appointment)` = `Carbon::parse($date.' '.$time, config('app.timezone'))`.
4. `AppointmentReminderSendInstantResolver::resolve($startAt, Relative, $now)`:
   - Re-forces both instants into `config('app.timezone')`.
   - If start ≤ now → `null` (no reminder).
   - If start is &lt; 10 minutes away → send **now**.
   - If `start − 24 hours` is still in the future → delay until that instant.
   - Else → send in **10 minutes** (fallback).
5. `dispatchDelayedReminder()` → `SendAppointmentReminderJob::dispatch(...)->afterCommit()->delay($sendAt)` and persist `reminder_job_id`.
6. Queue delay is an **absolute unix instant** derived from that Carbon. The job `handle()` only calls `SendAppointmentReminderAction` — it does **not** recompute “24h before start” or compare `now()` to the appointment clock. If the worker is late, it still sends (subject to status / claim / already-sent guards).
7. On success, `reminder_sent_at` is set with bare `now()` (app TZ after boot).

### Fixed-time mode

1. `arm()` sees `ReminderMode::FixedTime` → `armFixedTime()`.
2. Future calendar days (`appointment.date > $now->toDateString()` in app TZ) are **left for the scheduler**; job id cleared.
3. Past days, or same day with start already ≤ now → skip + audit `reminder.skipped_fixed_time_passed`.
4. Same day, before `today + reminder_time` in app TZ → leave for the batch command.
5. Same day, after that cutoff → immediate/fallback via the same resolver ladder.
6. `theralink:send-fixed-time-appointment-reminders` runs **every minute**. `$now = now(config('app.timezone'))`; matches `reminder_time` to `$now->format('H:i')`; loads unsent rows whose naive `date + time` falls in `($localNow, $localNow + 24h]` via `AppointmentReminderRepository::findUnsentScheduledForFixedTimeBatch()`.
7. `queueForFixedTimeBatch()` dispatches `SendAppointmentReminderJob` delayed to the resolver instant.

### Reschedule / settings rearm

- `resetAndReconcileAfterStartChange()` parses old/new start in **app TZ**, then `AppointmentReminderWindow::sameWindow(...)` (relative = same calendar day in that TZ; fixed-time = same batch anchor). Same window + already sent → suppress resend.
- Changing reminder mode/time already calls `RearmTherapistUpcomingRemindersAction` (`findUpcomingUnsentScheduledForTherapist` uses app-TZ “now” vs `date`/`time`). A future timezone-field save should reuse this path.

### `SendAppointmentReminderJob`

No DateTime calls. Relies entirely on queue delay + `send()` guards (`Scheduled`, patient present, `reminder_job_id` match, not yet sent).

---

## 4. Close job and past / future clock

### `CloseAppointmentAtEndTimeJob`

`handle()` does **not** compare end time to now. It loads the row, checks `Scheduled` + `close_job_id` match, then sets `Completed`. Timing is entirely in the **delay** minted at dispatch.

### Dispatch — `AppointmentService::scheduleAutoClose()`

```
$endTime = $appointment->endTime();
$delay = $endTime->isPast() ? now() : $endTime;
CloseAppointmentAtEndTimeJob::dispatch(...)->delay($delay);
```

### `AppointmentSchedule::endTime()` / `isPast()`

```php
$start = Carbon::parse($this->date->format('Y-m-d') . ' ' . $this->time);
return $start->addMinutes($this->duration);
// isPast() => endTime()->isPast()
```

**No explicit timezone argument.** After Laravel boot this is Asia/Beirut. Comment still mentions retired `AutoCloseAppointmentsJob`.

### `AppointmentScheduleStatusResolver::afterScheduleChange()`

`return $endTime->isPast() ? Completed : Scheduled` (unless Cancelled/Missed). Called from `AppointmentService::create()` and `update()` with `$appointment->endTime()`. Same assumption.

### `AppointmentService::revertToScheduled()`

Rejects revert when `$appointment->isPast()`.

---

## 5. Every “start − 24h” / “is this in the past” / “is this today” site

Classification key:

- **Need TZ** = must use the owning therapist’s IANA zone for wall-clock “today” / “start” / “end”.
- **Out of scope** = global/admin clock, or a relative duration from an instant (timezone-agnostic).
- **Product decision** = works as a relative instant today, but “calendar day” language may need a call.

### Must become therapist-timezone-aware

| # | File::method | What it computes | Class |
|---|--------------|------------------|-------|
| 1 | `AppointmentReminderService::startAt()` | Parse `date + time` in app TZ | Need TZ |
| 2 | `AppointmentReminderService::arm()` | `$now = now(app TZ)`; feeds resolver | Need TZ |
| 3 | `AppointmentReminderService::armFixedTime()` | Today vs appointment date; today’s `reminder_time` cutoff | Need TZ |
| 4 | `AppointmentReminderService::resetAndReconcileAfterStartChange()` | Parse old/new start in app TZ; same-window | Need TZ |
| 5 | `AppointmentReminderService::queueForFixedTimeBatch()` | `$now` + start in app TZ | Need TZ |
| 6 | `AppointmentReminderSendInstantResolver::resolve()` | Forces app TZ; `start − 24h`; 10-min ladders | Need TZ |
| 7 | `AppointmentReminderWindow::sameWindow()` / `fixedTimeBatchAnchorKey()` | Day / batch key in passed TZ (today always app TZ) | Need TZ |
| 8 | `AppointmentReminderRepository::findUpcomingUnsentScheduledForTherapist()` | Upcoming = `date/time` &gt; app-TZ now | Need TZ |
| 9 | `AppointmentReminderRepository::findUnsentScheduledForFixedTimeBatch()` | Naive `date+time` window in app TZ | Need TZ |
| 10 | `SendFixedTimeAppointmentRemindersCommand::handle()` | Match `reminder_time` to app-TZ `H:i` | Need TZ |
| 11 | `AppointmentSchedule::endTime()` / `isPast()` | Parse + `isPast()` in default TZ | Need TZ |
| 12 | `AppointmentService::scheduleAutoClose()` | Delay until `endTime()` | Need TZ (inherits if #11 fixed) |
| 13 | `AppointmentScheduleStatusResolver::afterScheduleChange()` | `endTime->isPast()` | Need TZ (inherits) |
| 14 | `AppointmentService::revertToScheduled()` | `isPast()` guard | Need TZ (inherits) |
| 15 | `AppointmentDetailPayload::fromModel()` | `canRevertToScheduled => !isPast()` | Need TZ (inherits) |
| 16 | `Appointments::mount()` / `goToday()` | Pin calendar to `Carbon::now()` Y-M-D | Need TZ |
| 17 | `Appointments::getTodayCount()` | `Carbon::now()->format('Y-m-d')` | Need TZ |
| 18 | `Appointments::getRemainingWeekCount()` | Today → Saturday in app TZ | Need TZ |
| 19 | `Appointments::getMissedWeekCount()` | Sun–Sat week in app TZ | Need TZ |
| 20 | `Appointments::mapAppointmentToCalendarEvent()` | `Carbon::parse(date+' '+time)` → `toIso8601String()` (Beirut offset) | Need TZ |
| 21 | `Appointments::getMonthGrid()` / `getWeekColumnsWithPositions()` | Legacy `isToday` via `Carbon::now()` | Need TZ if revived |
| 22 | `Dashboard::getTodayAppointmentCountProperty()` | Same cache key / `Carbon::now()` date | Need TZ |
| 23 | `Dashboard::getRemainingWeekCountProperty()` | Same | Need TZ |
| 24 | `Dashboard::getMissedWeekCountProperty()` | Same | Need TZ |
| 25 | `Dashboard::getTodayScheduleProperty()` | `getForDate(..., Carbon::now() date)` | Need TZ |
| 26 | `Dashboard::getNextTodayAppointmentProperty()` | `Carbon::now()->format('H:i:s')` vs stored `time` | Need TZ |
| 27 | `AppointmentRepository::countThisWeekCached()` | Sun–Sat via `Carbon::now()` | Need TZ |
| 28 | `GetDailyBriefingAction::execute()` | Today / week / month / date label via `Carbon::now(app TZ)` | Need TZ |
| 29 | `DailyBriefingSeenStore` | Cache key + TTL = app-TZ calendar day | Need TZ |
| 30 | `PatientRepository::listForTherapist()` `next_appointment_at` | Upcoming if `date/time` ≥ `now()` app TZ | Need TZ |
| 31 | `TherapistLocationRepository::hasFutureAppointments()` | `date >= today()` app TZ | Need TZ |
| 32 | `appointments-chain.blade.php` | `$today = now()->toDateString()`; past/today/upcoming CSS | Need TZ |
| 33 | `ManagesPatientAppointmentBooking::openBookingPanel()` | Default date `now()->format('Y-m-d')` | Need TZ |
| 34 | `Settings::getViewData()` reminder preview | Sample start `now(app TZ)->addDay()->setTime(14, 30)` | Need TZ (preview only) |
| 35 | `resources/js/filament/appointments-calendar.js` | `nowIndicator: true`; no `timeZone`; drop/resize uses `Date#getHours()` (browser local) | Need TZ |
| 36 | `PhysioExportController::appointmentsDay/Week/Month()` | Fallback year/month/day = `now()` if request omits them | Need TZ (fallback) |

### Correctly out of scope (or relative-duration only)

| File::method | Why |
|--------------|-----|
| `SendAppointmentReminderJob::handle()` | No clock math; fires when queue delay elapses |
| `CloseAppointmentAtEndTimeJob::handle()` | No clock math; delay already encodes the instant |
| `AccountActivationService` (`EXPIRY_HOURS = 48`) | `now()->addHours(48)` — relative duration |
| `AccountActivationToken::isExpired()` | `expires_at->isPast()` vs that instant |
| `PasswordRecoveryService` (`OTP_EXPIRY_MINUTES = 10`) | `now()->addMinutes(10)` — relative |
| `AutoDeclineStalePendingReportsAccessJob` | **`STALE_AFTER_DAYS = 7`** (not 24h). `pending_since < now()->subDays(7)` — relative duration |
| `Reports::pendingCountdown()` | Remaining time until `pending_since + 7 days` — relative |
| Export `expires_at` (`addHours` / `addMinutes`) | Relative retention |
| `UploadGuard` reservation TTL | Relative seconds |
| Login lockout `locked_until` | Relative / instant |
| `DeviceDetectionService` timezone | Fingerprint only |
| Admin `SystemErrors` / system-activity / contact mail | Operator UI in **company** TZ — keep `Asia/Beirut` |
| `therapist_leads.follow_up_date` overdue | Admin CRM vs app “today” |
| `WAITING_LIST_HIDE_FROM` / `config/waiting_list.php` | Public marketing cutoff in app TZ |
| `clean-livewire-tmp` `subHours(24)` | File mtime vs unix timestamp |
| Backup / storage reconcile / export clean `dailyAt(...)` | Ops jobs on the **global** scheduler |

### Product decision — subscription / add-on / neglected-cases (not appointment wall-clock)

These are therapist-scoped **business** dates but are scheduled and evaluated on the **global** Beirut day. Changing them is **not** required to fix Canada-vs-Lebanon appointment reminders. Flagging because “expiry today” for a Vancouver therapist is still a Beirut calendar day.

| File::method | What | Recommendation |
|--------------|------|----------------|
| `routes/console.php` `dailyAt('06:00')` grace / `'08:00'` expiry / `'07:00'` add-ons / monthly `09:00` neglected cases | One cron for all therapists | **Keep global** unless product wants local-morning emails |
| `SubscriptionExpiryGraceService::process()` | `whereDate(subscription_ends_at, today() or tomorrow)` | Out of scope unless billing day should follow therapist TZ |
| `SubscriptionExpiryNotificationWindow` | `isToday()` / `isPast()` / `daysUntilExpiry` from `now()->startOfDay()` | Same |
| `CheckSubscriptionExpiryCommand` | Uses that window; duplicate guard `created_at >= today()` | Same |
| `SendSubscriptionExpiryWhatsAppCommand` | `$now`; ends in &lt; 24h **and** `whereDate(..., tomorrow)` | Mix of relative 24h + Beirut calendar tomorrow |
| `TherapistSubscriptionGuard` | `endsAt->isPast()` / `now()->gt(graceEndsAt)` | Instant comparisons — timezone-agnostic **if** `subscription_ends_at` stays an absolute instant |
| `SubscriptionDurationCalculator` | `addDays` from `now()` | Relative days from an instant |
| `ProcessAddonExpiryCommand` | `Carbon::today()` (app TZ) | Same as subscription — global day |
| `SendMonthlyNeglectedCasesReportCommand` | `CarbonImmutable::today(app TZ)->startOfMonth()` | Report month in Beirut |
| `PatientRepository` pending follow-ups | `Carbon::today()->subDays(30)` vs `session_date` | Clinical “30 days” — usually calendar days in therapist TZ **if** sessions are booked in that TZ |
| `TherapistFieldGuard::assertDateOfBirth()` | `CarbonImmutable::today()` | Admin create; Beirut “today” is fine |

**User-stated 24h AutoDecline:** code is **7 days**, not 24 hours. Docs that say 24h are stale.

---

## 6. UI surfaces that display or compare appointment times as “now”

### FullCalendar (month / week / day)

| Concern | Current behavior |
|---------|------------------|
| Server “today” | `Appointments::mount()` / `goToday()` set `currentYear/Month/Day` from `Carbon::now()` (Beirut). |
| `initialDate` | `getCalendarAnchorDate()` → `Y-m-d` of that pin. |
| Event instants | `mapAppointmentToCalendarEvent()`: `Carbon::parse(date + HH:MM)` (default TZ = Beirut) → `toIso8601String()` (e.g. `…+03:00`). |
| Client “now” indicator | `nowIndicator: true`. FullCalendar **default `timeZone` is `'local'`** (browser). **No `timeZone` is set** in `appointments-calendar.js`. |
| Date click | `info.dateStr.slice(0, 10)` → open create modal. |
| Drag / resize persist | `formatDropDateTime()` uses `getFullYear/Month/Date/Hours/Minutes()` — **browser local wall clock** written back as naive `Y-m-d` + `H:i`. |

**Already broken** for a therapist whose browser is not Asia/Beirut: a stored `14:00` is shown as a converted instant, and a no-op drag can persist the converted local clock.

### Dashboard

- Stat cards share cache keys with Appointments (`therapist:{id}:appt_today_count`, `appt_remaining_week`, `appt_missed_week`) — all Beirut “today” / Sun–Sat.
- “Today’s schedule” = `getForDate(..., Carbon::now() date)`.
- “Next appointment today” = first Scheduled row with `time >= Carbon::now() H:i:s`.
- Greeting does **not** use time-of-day.

### Appointment detail modal

- **No countdown / overdue timer** in the overlay.
- Overdue-ish behavior is only `canRevertToScheduled` from `!isPast()` (Beirut end clock).
- Times shown as stored clock (`g:i A` via `Carbon::parse($timeHHMM)` — time-only, no date TZ).

### Booking modals

| Surface | Time capture | Persist |
|---------|--------------|---------|
| Calendar slide-over (`Appointments::saveAppointment`) | AM/PM fields → `compose` 24h `H:i` → `time` + `:00` | Naive string. Default date = calendar anchor (Beirut-pinned on first load), not browser today. |
| Patient profile inline (`ManagesPatientAppointmentBooking`) | Same AM/PM → `bookingTime` | Naive. Default date = `now()->toDateString()` (Beirut). |

Neither modal converts from browser TZ. They store whatever the therapist typed. That is correct **if** the stored values mean “wall clock in the therapist’s zone.” Today the **jobs and calendar ISO feed** then reinterpret that wall clock as Beirut.

### PDF exports (day / week / month)

- Buttons pass the **calendar anchor** `year/month/day` (`appointments.blade.php` → `PhysioExportController`).
- Actions query by that `Y-m-d` range; they do not recompute “today” except the controller fallback `now()->year/month/day`.
- Week PDF snaps the passed date to Sunday via `startOfWeek(Carbon::SUNDAY)` in app TZ (date-only, so DST is irrelevant).
- Titles are the requested range, not “generated as of now” for the appointment list. Filename uses the range date.

### Other therapist surfaces

- Patient list “Next visit” (`patients-list-mobile-card.blade.php`): formats `next_appointment_at` (SQL `CONCAT(date,' ',time)` filtered by Beirut now).
- Patient appointment chain: past / today / upcoming vs `now()->toDateString()`.
- Daily briefing widget: same today/week/month as dashboard, explicitly `Carbon::now(config('app.timezone'))`.
- Patient portal: **no appointment list / countdown**. Reports countdown is the 7-day access timer, not appointments.

---

## 7. Other automations (appointment-only vs system-wide)

| Automation | Relative vs wall-clock | In scope for per-therapist TZ? |
|------------|------------------------|--------------------------------|
| Appointment reminder (relative + fixed-time) | Wall-clock in app TZ | **Yes — primary** |
| Auto-close at end + status flip | Wall-clock in app TZ | **Yes** |
| Dashboard / calendar / briefing / next visit | Wall-clock “today” | **Yes** |
| Subscription 7d / 1d / expired + daily 08:00 | Calendar day + instants in app TZ; one global cron | **No** (admin/billing day) unless product says otherwise |
| Grace command daily 06:00 | `whereDate(..., today/tomorrow)` Beirut | **No** (same) |
| Subscription WA &lt;24h + `isTomorrow()` | Relative 24h **and** Beirut tomorrow | **No** by default |
| Add-on expiry daily 07:00 | `Carbon::today()` | **No** by default |
| Monthly neglected-cases 09:00 on 1st | Report month in Beirut | **No** by default |
| Activation 48h | Relative | **No** |
| Password OTP 10 min | Relative | **No** |
| Auto-decline reports access | Relative **7 days** | **No** |
| Device fingerprint TZ | Not scheduling | **No** |

This is **not** appointment-only for therapist-facing “what day is it,” but the **minimum correct fix** for “Canada therapist, wrong reminder” is the appointment + physio “today” cluster. Subscription crons can stay global.

---

## 8. Physio Settings surface (where a timezone field would go)

**Page:** `app/Filament/Physio/Pages/Settings.php`  
**View:** `resources/views/filament/physio/pages/settings.blade.php`  
**Tabs:** `profile` · `appointment` · `security` (`$activeTab`, `?section=` query).

### Profile tab (current)

- Card **Profile**: first / middle / last name, gender, email, phone.
- Save: `saveProfile()` → validate `profileRules()` on the Page → `UpdateAuthenticatedUserProfileAction` + `UpdateAuthenticatedUserProfileDTO` → writes **`users`**.
- Rail **Currency**: LBP rate → `saveCurrency()` → `UpdateTherapistCurrencyAction` + `UpdateTherapistCurrencyData` → writes **`therapist_profiles`**.
- Rail **Storage**: read-only stats.

### Appointment tab (current)

- Clinic locations CRUD (Actions + `TherapistLocationData`).
- Reminder display name + **24h vs fixed daily time** (`formReminderMode`, `formReminderTime`).
- Save: `saveReminderTiming()` / `saveReminderSettings()` → Page validation (`regex` 24h `HH:MM`) → `UpdateTherapistReminderTimingAction` + readonly DTO → `therapist_profiles` → **`RearmTherapistUpcomingRemindersAction`**.

### Natural home for timezone

- **Recommended UI:** Profile tab, new **Preferences** card on the rail next to Currency (same “account preference on `therapist_profiles`” pattern). Matches “Profile tab” from the product screenshot.
- **Alternative:** Appointment tab, above reminder timing — closer to the 24h/fixed-time copy, but timezone also drives dashboard “today,” not only reminders.
- **Do not** put it on `users` (shared with patients) or infer it from phone country.

### Storage / validation convention to copy

Follow **currency / reminder timing**, not profile name fields:

1. `public string $formTimezone = 'Asia/Beirut';` on the Page.
2. Hydrate in `mount()` from `therapistProfile`.
3. Validate on the Page: `required`, `string`, `in:` PHP `timezone_identifiers_list()` (or a curated subset).
4. Readonly DTO + `UpdateTherapistTimezoneAction::execute()`.
5. Persist `therapist_profiles.timezone`.
6. Audit `therapist.timezone_updated`.
7. On change: rearm unsent reminders **and** reschedule `close_job_id` delays (reminder timing already rearms reminders only).

---

## 9. Proposed schema change (**proposal only — not applied**)

```text
therapist_profiles.timezone
  type: string (IANA identifier, e.g. Asia/Beirut, America/Toronto)
  nullable: no
  default: 'Asia/Beirut'
  index: not required for v1 (lookups are by user_id)
```

- Do **not** convert `appointment_schedules.date` / `time` to `timestamptz` in v1. Keep naive wall-clock; interpret in the therapist’s zone at read/arm time. That matches how therapists type AM/PM today.
- Do **not** add timezone to `users` or `therapist_locations` unless product later wants per-clinic zones (see open questions).
- Existing rows: default `'Asia/Beirut'` = current behavior (no silent shift for Lebanon therapists).

---

## 10. Files / methods that would need to use the new column

Rough size: **small** = localized swap of `config('app.timezone')` / `now()`; **medium** = several call sites + tests; **large** = pipeline + JS + many tests.

### Shared primitive (do this first)

| Item | Scope | Notes |
|------|-------|-------|
| New helper e.g. `TherapistTimezone::of(User\|int): string` (profile TZ or `Asia/Beirut`) | small | Single read path; never scatter `config('app.timezone')` leftovers |
| Eager-load `therapist.therapistProfile` wherever start/end/today is computed | small | Avoid N+1 |

### Schema + settings

| Item | Scope |
|------|-------|
| Migration + `TherapistProfile` fillable/cast + factory | small |
| `UpdateTherapistTimezoneData` + `UpdateTherapistTimezoneAction` + audit | small |
| `Settings.php` + `settings.blade.php` + validation + tests | medium |
| On TZ change: rearm reminders **and** reschedule close jobs | medium |

### Reminder / close / status (core)

| Item | Scope |
|------|-------|
| `AppointmentReminderService` (`startAt`, `arm`, `armFixedTime`, reset/reconcile, `queueForFixedTimeBatch`) | large |
| `AppointmentReminderSendInstantResolver` | medium |
| `AppointmentReminderWindow` (already takes `$timezone` — pass therapist TZ) | small |
| `AppointmentReminderRepository` upcoming + fixed-time batch queries | medium |
| `SendFixedTimeAppointmentRemindersCommand` (match `H:i` per therapist TZ, not one global minute) | **large** — today’s every-minute command assumes one zone; a Canada therapist’s 09:00 is not Beirut 09:00. Likely: keep every-minute cron, compare each profile’s `reminder_time` to **that therapist’s** local `H:i`. |
| `AppointmentSchedule::endTime()` / `isPast()` | medium — needs TZ argument or loaded therapist profile (model helper with app-TZ fallback is the current bug) |
| `AppointmentService::scheduleAutoClose` / create / update / revert | small if `endTime()` is correct |
| `AppointmentScheduleStatusResolver` | small (inherits) |
| `AppointmentDetailPayload` | small (inherits) |
| Feature/unit reminder + close + status tests (many pin `Asia/Beirut`) | large |

`SendAppointmentReminderJob` / `CloseAppointmentAtEndTimeJob` themselves: **no change** if delays are minted correctly.

### Physio “today” UI

| Item | Scope |
|------|-------|
| `Appointments` mount / goToday / stat cards / `mapAppointmentToCalendarEvent` | medium |
| `Dashboard` today / week / next-up | medium |
| `AppointmentRepository::countThisWeekCached` | small |
| `GetDailyBriefingAction` + `DailyBriefingSeenStore` | medium |
| `PatientRepository` next-appointment subquery | medium |
| `TherapistLocationRepository::hasFutureAppointments` | small |
| `appointments-chain.blade.php` `$today` | small |
| `ManagesPatientAppointmentBooking` default date | small |
| Settings reminder preview sample | small |
| `PhysioExportController` `now()` fallback | small |
| `appointments-calendar.js`: set `timeZone` to therapist IANA; emit naive or zone-qualified strings; drop/resize must persist **that** zone’s wall clock, not `Date#getHours()` in browser local | **large** |
| Calendar + dashboard + briefing feature tests | large |

### Leave on `config('app.timezone')`

Admin Errors / system activity / contact mail timestamps; public waitlist cutoff; subscription/add-on/ops schedulers (unless product expands scope).

---

## 11. Open questions (need a product decision)

1. **Already-booked appointments when a therapist switches off Asia/Beirut**  
   Stored `date`/`time` stay naive. If they meant “2:00 PM Lebanon” and now set `America/Toronto`, the same `14:00` becomes 2:00 PM Toronto (reminders and close jobs move by the offset).  
   **Options:** (a) treat existing rows as wall-clock in the **new** zone (simple, may surprise); (b) freeze historical rows as Beirut instants and convert; (c) only apply the new zone to appointments created after the change.

2. **Queued `reminder_job_id` / `close_job_id` on timezone save**  
   Reminder timing already rearms **unsent** reminders. Close jobs are **not** rescheduled when reminder settings change. A TZ change must decide: rearm reminders only, or also rewrite close-job delays. Recommendation: **both**, for unsent / still-Scheduled rows. Sent reminders (`reminder_sent_at` set) stay suppressed via same-window rules — those rules must use the **new** TZ or an explicit “don’t resend on TZ change” policy.

3. **One timezone per therapist vs per clinic location**  
   A therapist with a Beirut clinic and a Toronto clinic cannot be correct with a single zone. v1 proposal is **one zone on `therapist_profiles`**. Confirm that is acceptable.

4. **Browser TZ vs saved TZ**  
   FullCalendar already follows the **laptop** zone. After v1, should the calendar follow the **saved** IANA zone (recommended — matches reminders) or the browser? If saved ≠ laptop, the now-indicator and typed AM/PM can still disagree unless the UI labels the zone.

5. **Subscription / grace / add-on “today”**  
   Keep Beirut billing day (recommended) or move to therapist TZ? Affects 06:00/08:00 meaning and `whereDate(..., today())`.

6. **Pending follow-up “30 days”**  
   Uses `Carbon::today()` vs `session_date`. If sessions are therapist-local dates, this should follow therapist TZ; low urgency vs reminders.

7. **Admin viewing a therapist’s calendar**  
   There is no admin appointment calendar today. When/if added: show therapist zone or admin Beirut?

8. **Patient-facing times**  
   No patient appointment UI now. WhatsApp templates print the naive date (`M j, Y`) and time (`g:i A`) with **no zone abbreviation**. A Canada clinic’s “2:00 PM” may need `2:00 PM EDT` so the patient does not assume Beirut.

9. **Fixed-time command scale**  
   Every-minute global match on Beirut `H:i` will miss or mistime non-Beirut therapists. Confirm product wants fixed-time to mean “this clock in **my** zone” (almost certainly yes).

10. **DST**  
    `Asia/Beirut` and `America/Toronto` both observe DST. Naive `date+time` + IANA zone handles this if Carbon gets the zone at parse time. Do not store a fixed UTC offset.

11. **`reminders.remind_at` table**  
    Unused by application code. Ignore for this project unless something still writes it (none found).

---

## 12. Suggested implementation order (not scoped — sizing only)

1. Helper + column + Settings field (default Beirut) — **small/medium**, no behavior change if unused.  
2. `AppointmentSchedule::endTime()` + reminder `startAt()` + resolver/window/repo/command — **large**, fixes the Canada reminder bug.  
3. Close-job delay + status resolver inherit step 2 — **small**.  
4. Physio today/week/next-visit/briefing — **medium**.  
5. FullCalendar `timeZone` + drag/resize persist — **large**, also fixes today’s browser-offset bug.  
6. Tests across reminder matrix, close job, calendar drop, dashboard cards — **large**.

---

## Confirmation checklist

| Item | Status |
|------|--------|
| `config('app.timezone')` value | **Confirmed** `Asia/Beirut`, hardcoded |
| `APP_TIMEZONE` env | **Confirmed absent** / `NULL` |
| Docker app/scheduler OS clock | **Confirmed UTC** |
| Laravel after boot | **Confirmed Asia/Beirut (+03:00 on 2026-09-12)** |
| Production VPS host `timedatectl` | **Unconfirmed** |
| Live PG: no `timestamptz`; naive appointment `date`/`time` | **Confirmed** |
| No existing therapist TZ / locale column | **Confirmed** |
| Reminder “−24h” path | **Confirmed** in resolver + service |
| Job execution does not re-derive send/close time | **Confirmed** |
| Status resolver / `isPast()` | **Confirmed** single default TZ |
| FullCalendar browser-local + ISO Beirut offset | **Confirmed** |
| Settings tabs + reminder/currency save pattern | **Confirmed** |
| AutoDecline threshold | **Confirmed 7 days**, not 24h |
| Activation 48h / OTP 10 min | **Confirmed** relative |
| Patient portal appointments | **Confirmed none** |
| Per-request TZ override | **Confirmed none** |
