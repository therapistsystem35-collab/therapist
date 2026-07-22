# Task: WhatsApp Appointment Reminder (24h Before) — Phase 1 Recon

> **Historical — superseded Jul 22, 2026.** This doc proposed a scan + console-command approach.
> The shipped implementation follows `appointment-reminder-design.md` (per-appointment delayed job).
> Current reference: `docs/[04] Main/TheraLink-Project-Flows.md` §6 and §13.

**Date:** 2026-07-21  
**Mode:** Phase 1 read-only — no application files edited for this feature.  
**Status:** STOP GATE — awaiting explicit go-ahead before Phase 2 implementation.

---

## 0. Executive summary

| Area | Current state | Phase 2 action |
|------|---------------|----------------|
| **Reminder delivery** | Not implemented. PRD lists “24h before appointment” as Phase 2 gap. | Periodic scan + WhatsApp via existing `IMessageChannel` / Twilio content template |
| **Appointment schema** | `appointment_schedules` has `patient_id` (nullable), `guest_patient_name`, separate `date`/`time`, `status`, `close_job_id`. **No** `reminder_sent_at`. | Add nullable `reminder_sent_at` timestamp |
| **Due-for-reminder query** | **None** in `AppointmentRepository` | New `dueForReminder()` method |
| **Phone resolution** | `NotificationDispatcher::resolvePhone()` — patient phone → oldest guardian → skip + LogBull warning | Reuse pattern (requires extracting or extending — method is **private** today) |
| **Scheduling pattern** | Close-at-end uses per-appointment delayed job; reports auto-decline uses 30‑min queued job scan | **Periodic console command** (task design) — not per-appointment dispatch |
| **Audit events** | `{domain}.{verb_past_tense}` e.g. `patient.portal_activation_sent` | Proposed: `appointment.reminder_sent` |
| **Twilio template** | Two WhatsApp templates wired (`activation`, `login_ready`); OTP + account_locked also exist | Add third config key + `.env.example` placeholder |

---

## 1. Reference patterns to mirror

### 1.1 Periodic scan — `AutoDeclineStalePendingReportsAccessJob`

| Item | Detail |
|------|--------|
| **Job** | `app/Domains/PatientPortal/Jobs/AutoDeclineStalePendingReportsAccessJob.php` |
| **Schedule** | `routes/console.php` lines 18–21: `Schedule::job(...)->everyThirtyMinutes()->name('...')->withoutOverlapping()` |
| **Scan logic** | Inline Eloquent query in `handle()` — no repository method |
| **Batch loop** | `foreach ($stale as $patient)` — one failure does not block others (each row is independent) |
| **Audit** | Inline `AuditLog::create()` with action `patient.reports_access_auto_declined` |

**Convention for this task:** The appointment reminder should follow the **scan + loop** shape, but the task spec prefers a **console command** (like `CheckSubscriptionExpiryCommand`) rather than a queued job. Schedule registration:

```php
Schedule::command('theralink:send-appointment-reminders')
    ->everyFifteenMinutes()   // proposed — see §8
    ->name('send-appointment-reminders')
    ->withoutOverlapping();
```

**Note:** `AutoDeclineStalePendingReportsAccessJob` uses `Schedule::job`; subscription expiry uses `Schedule::command`. Both use `withoutOverlapping()`. Appointment reminder → **`Schedule::command`** per task spec.

### 1.2 Per-entity dispatch — `CloseAppointmentAtEndTimeJob` (NOT appropriate here)

| Item | Detail |
|------|--------|
| **Job** | `app/Domains/Appointments/Jobs/CloseAppointmentAtEndTimeJob.php` |
| **Why per-appointment** | Must fire at **exact end time** (`date + time + duration`). Docblock: “One job is dispatched per appointment at creation / reschedule, with the queue's delay set to the appointment's end-of-window.” |
| **Supersession** | `close_job_id` UUID correlation — reschedule/cancel nulls or replaces token; stale jobs exit silently |
| **Precision** | Second-level timing matters for auto-complete |

**Why reminder differs:** A 24h reminder tolerates ±15 minutes. A periodic scan naturally covers:

- Normal case: appointment >24h away → picked up when window enters 24h
- Short-notice booking/reschedule (<24h) → next scan sends immediately
- No cancel/redispatch wiring on every reschedule path

Per-appointment delayed jobs would require the same `close_job_id`-style supersession for reminders — unnecessary complexity for this use case.

### 1.3 Notification channel — `NotificationDispatcher` + `WhatsAppChannel` / `IMessageChannel`

**Phone resolution** (`NotificationDispatcher::resolvePhone()` — private):

1. Patient's own `users.phone` (trimmed, non-empty)
2. First linked guardian (`guardian_patients` ordered by `created_at`) → guardian `users.phone`
3. `null` → LogBull `notification.skipped_no_phone` + return (never throws)

**Send path** (`sendActivationMessage`):

```php
$this->messageChannel->send(new MessageData(
    to: $phone,
    body: $body,
    variables: ActivationWhatsAppVariables::fromActivationUrl($activationUrl),
    contentSid: ActivationWhatsAppVariables::activationTemplateSid(),
));
```

**`WhatsAppChannel::send()`** (`app/Domains/Automation/Channels/WhatsAppChannel.php`):

- Prefixes `whatsapp:` on to/from numbers
- Sends via Twilio REST: `contentSid` + `contentVariables` (JSON-encoded `array<string,string>` with numeric string keys `'1'`, `'2'`, …)
- Missing SID → `MessageDeliveryException`
- Twilio failure → LogBull `whatsapp.send_failed` + rethrow `MessageDeliveryException`

**`SendLoginReadyMessageAction`** is the closest single-message precedent for a non-activation template:

- Resolves phone directly on user (no guardian fallback)
- Catches `MessageDeliveryException`, logs to LogBull, continues
- Audits via `AuditLogService` on success

**Test baseline:** `tests/TestCase.php` binds a no-op `IMessageChannel` globally; activation tests mock `IMessageChannel` or `INotificationDispatcher` explicitly.

**Phase 2 implication:** `resolvePhone()` is private on `NotificationDispatcher`. Options:

1. **Recommended:** Add public `resolvePhoneForUser(User $user): ?string` to `INotificationDispatcher` / `NotificationDispatcher` (or extract shared `PhoneResolver` service)
2. Duplicate guardian-fallback logic in `SendAppointmentReminderAction` (avoid)

---

## 2. Appointment schema & repository audit

### 2.1 Table: `appointment_schedules`

Source: `database/migrations/2026_04_29_000033_create_appointment_schedules_table.php`

| Column | Type | Notes |
|--------|------|-------|
| `id` | bigint PK | |
| `therapist_id` | FK → `users` | cascade delete |
| `patient_id` | FK → `patients`, **nullable** | null for walk-in/guest |
| `guest_patient_name` | varchar(150), nullable | Display name only — no phone |
| `injury_id` | FK → `injuries`, nullable | |
| `date` | date | Separate from time |
| `time` | time | Separate from date |
| `duration` | smallint, default 45 | minutes |
| `type` | string | `AppointmentType` enum |
| `status` | string, default `scheduled` | `AppointmentStatus` enum |
| `notes` | text, nullable | |
| `workout_session_id` | FK, nullable | |
| `close_job_id` | string, nullable | Auto-close job correlation |
| `timestamps` | | |

**Indexes:** `idx_appt_therapist_date`, `idx_appt_therapist_status`, `idx_appt_date_time_status`, `idx_appt_patient_id`

**Missing (confirmed):**

- No `reminder_sent_at` column
- No `reminder_job_id` or similar

### 2.2 Model: `AppointmentSchedule`

`app/Domains/Appointments/Models/AppointmentSchedule.php`

- `$fillable` does **not** include `close_job_id` (set via repository only)
- Helpers: `endTime()` combines `date + time + duration`; `isPast()` checks end time
- Relationships: `patient()`, `therapist()`, `injury()`

### 2.3 `AppointmentStatus` enum

`app/Domains/Appointments/Enums/AppointmentStatus.php`

| Case | DB value | Reminder eligible? |
|------|----------|-------------------|
| `Scheduled` | `scheduled` | **Yes** (only active status) |
| `Completed` | `completed` | No |
| `Cancelled` | `cancelled` | No |
| `Missed` | `missed` | No |

All statuses are non-terminal (reversible). Reminder scan must filter **`status = Scheduled` only**.

### 2.4 `AppointmentRepository` — existing methods

`app/Domains/Appointments/Repositories/AppointmentRepository.php` — calendar/stats CRUD only:

- `getForMonth`, `getForRange`, `getForDate`, `findForTherapist`
- `create`, `update`, `updateStatus`, `updateCloseJobId`, `delete`
- Week/day stat counters

**No** method for “appointments starting within N hours” or reminder state.

Interface: `app/Domains/Appointments/Interface/Repositories/IAppointmentRepository.php` — must add `dueForReminder()` signature + update `AppointmentInterfaceTest` reflection checks.

Bindings: `app/Providers/AppointmentServiceProvider.php` → `IAppointmentRepository` → `AppointmentRepository`.

---

## 3. Guest / walk-in exclusion

Walk-in appointments: `patient_id = null`, optional `guest_patient_name` (`AppointmentService::create()` allows this path).

**No resolvable phone:**

- Guest rows have no `patients` → no `users.phone`
- `guest_patient_name` is free text only — not a phone field
- `NotificationDispatcher` operates on `User`, not guest names

**Scan filter:** `whereNotNull('patient_id')` excludes all walk-ins at query level.

**If somehow a row has `patient_id` set but patient user has no phone and no guardian phone:** mirror `notification.skipped_no_phone` — LogBull warning, skip silently, continue batch.

No error, no audit row for skipped sends (consistent with activation skip behavior).

---

## 4. Config / Twilio template audit

### 4.1 `config/services.php` — Twilio block

```php
'twilio' => [
    'sid' => env('TWILIO_ACCOUNT_SID'),
    'token' => env('TWILIO_AUTH_TOKEN'),
    'from' => env('TWILIO_FROM_NUMBER'),
    'whatsapp_from' => env('TWILIO_WHATSAPP_FROM', 'whatsapp:+14155238886'),
    'whatsapp_activation_template' => env('TWILIO_WHATSAPP_ACTIVATION_TEMPLATE_SID'),
    'whatsapp_login_ready_template' => env('TWILIO_WHATSAPP_LOGIN_READY_TEMPLATE_SID', ''),
    'whatsapp_otp_template' => env('TWILIO_WHATSAPP_OTP_TEMPLATE_SID'),
    'whatsapp_account_locked_template' => env('TWILIO_WHATSAPP_ACCOUNT_LOCKED_TEMPLATE_SID', ''),
],
```

**Naming convention:** `whatsapp_{purpose}_template` config key ← `TWILIO_WHATSAPP_{PURPOSE}_TEMPLATE_SID` env var.

### 4.2 Proposed third template

| Layer | Key / value |
|-------|-------------|
| Config | `'whatsapp_appointment_reminder_template' => env('TWILIO_WHATSAPP_APPOINTMENT_REMINDER_TEMPLATE_SID', '')` |
| `.env.example` | `TWILIO_WHATSAPP_APPOINTMENT_REMINDER_TEMPLATE_SID=` with comment describing variables |
| Support class | `AppointmentReminderWhatsAppVariables` (mirror `ActivationWhatsAppVariables`) |

Existing `.env.example` lines 119–124 document activation + login_ready with inline comments about `{{1}}` usage.

### 4.3 Proposed template variables (for Twilio console — manual step)

| Twilio var | Content | Source in code |
|------------|---------|----------------|
| `{{1}}` | Patient first name | `patient.user.first_name` (fallback `'Patient'`) |
| `{{2}}` | Appointment date | `$appointment->date->format('D, M d')` (matches appointments UI) |
| `{{3}}` | Appointment time | `Carbon::parse($appointment->time)->format('g:i A')` (matches physio profile) |
| `{{4}}` | Therapist / clinic name | **No `clinic_name` in schema** — default to therapist display name: `trim(first_name + ' ' + last_name)` from `appointment.therapist`; fallback `'Your therapist'` |

`TherapistProfile` has `clinic_address` only — not a display name. Confirm at gate whether `{{4}}` should be therapist name vs. a future clinic-name field.

---

## 5. Audit event naming

**Convention:** `{entity}.{past_tense_verb}` or `{entity}.{noun}_{past_tense}`

| Existing action | Context |
|-----------------|---------|
| `patient.portal_activation_sent` | WhatsApp activation (listener) |
| `patient.portal_activation_resent` | Manual/resend activation |
| `therapist.activation_message_sent` | Therapist onboarding WhatsApp |
| `therapist.login_ready_message_sent` | Admin-set password login link |
| `patient.reports_access_auto_declined` | Cron auto-decline (inline AuditLog in job — legacy) |

**Proposed for this feature:** `appointment.reminder_sent`

- Entity: `AppointmentSchedule` (via `AuditLogService::log(..., $appointment)`)
- Actor: `null` (system/cron — same as auto-decline)
- `new_values` suggestion: `['appointment_id' => ..., 'patient_id' => ..., 'phone_masked' => ...]` — **never** raw phone in audit (follow activation/token rules)

Must use `AuditLogService` — **not** inline `AuditLog::create()`.

LogBull events (separate from audit):

- Skip no phone: `notification.skipped_no_phone` (existing key) or scoped `appointment.reminder_skipped_no_phone`
- Delivery failure: `appointment.reminder_delivery_failed` (mirror `patient.login_ready_message_failed`)

---

## 6. Proposed scan query logic

### 6.1 `AppointmentRepository::dueForReminder()`

**Eligibility (all required):**

1. `status = AppointmentStatus::Scheduled`
2. `patient_id IS NOT NULL`
3. `reminder_sent_at IS NULL`
4. Start datetime `(date + time) >= now()` — defensive: skip appointments whose start is already past but still `Scheduled` (auto-close may lag)
5. Start datetime `(date + time) <= now() + 24 hours`

**PostgreSQL expression:**

```sql
(date + time) >= :now
AND (date + time) <= :window_end
```

**Eloquent sketch:**

```php
public function dueForReminder(): Collection
{
    $now = now();
    $windowEnd = $now->copy()->addHours(24);

    return AppointmentSchedule::query()
        ->where('status', AppointmentStatus::Scheduled->value)
        ->whereNotNull('patient_id')
        ->whereNull('reminder_sent_at')
        ->whereRaw('(date + time) >= ?', [$now])
        ->whereRaw('(date + time) <= ?', [$windowEnd])
        ->with([
            'patient.user:id,first_name,last_name,phone',
            'therapist:id,first_name,last_name',
        ])
        ->orderBy('date')
        ->orderBy('time')
        ->get();
}
```

Existing index `idx_appt_date_time_status` supports `(date, time, status)` filtering.

### 6.2 Short-notice behavior

Appointment booked at T₀ for T₀ + 6h:

- First scan after booking: start is within 24h window → reminder sends immediately (not “24h before” literally, but “as soon as we're within the reminder window”)

### 6.3 Reschedule / cancel — marker interaction ⚠️ GATE QUESTION

Task text: *“A cancelled/rescheduled-to-a-different-time appointment is simply re-evaluated by the next scan against its current status/date-time.”*

With a **sticky** `reminder_sent_at`:

- **Cancel / Missed / Complete:** excluded by `status != Scheduled` ✓
- **Reschedule after reminder already sent:** row still has `reminder_sent_at` set → **would NOT re-send** for new time ✗

**Recommended Phase 2 addition (pending gate approval):** Clear `reminder_sent_at` when `date` or `time` changes in `AppointmentService::update()` / `AppointmentRepository::update()` (same hook that supersedes `close_job_id`).

Alternative: store `reminder_sent_for_start_at` and compare to current `(date + time)` — more precise but heavier.

Also consider `revertToScheduled()` from Completed when start is still in the future and old reminder was sent — likely needs same clear-on-schedule-change rule.

---

## 7. Proposed Phase 2 file manifest

| File | Action |
|------|--------|
| `database/migrations/2026_07_21_000001_add_reminder_sent_at_to_appointment_schedules_table.php` | Add nullable `reminder_sent_at` timestamp |
| `app/Domains/Appointments/Models/AppointmentSchedule.php` | Cast `reminder_sent_at`; optional `$fillable` if repository sets it |
| `app/Domains/Appointments/Interface/Repositories/IAppointmentRepository.php` | Add `dueForReminder(): Collection` |
| `app/Domains/Appointments/Repositories/AppointmentRepository.php` | Implement `dueForReminder()`, `markReminderSent(int $id): void` |
| `app/Domains/Appointments/Actions/SendAppointmentReminderAction.php` | Phone resolve, WhatsApp send, mark sent, audit |
| `app/Domains/Automation/Support/AppointmentReminderWhatsAppVariables.php` | Template SID + variable builder |
| `app/Console/Commands/SendAppointmentRemindersCommand.php` | Thin: `dueForReminder()` → loop action |
| `routes/console.php` | Schedule command |
| `config/services.php` | New template key |
| `.env.example` | Placeholder SID + comment |
| `tests/Feature/Domains/Appointments/SendAppointmentRemindersTest.php` | Feature tests (mock `IMessageChannel`) |
| `tests/Unit/Domains/Appointments/Repositories/AppointmentRepositoryTest.php` | Query edge cases (extend existing) |

**Optional / recommended:**

| File | Action |
|------|--------|
| `app/Domains/Automation/Interface/Services/INotificationDispatcher.php` | Add `resolvePhoneForUser(User): ?string` |
| `app/Domains/Automation/Services/NotificationDispatcher.php` | Extract public phone resolver |
| `app/Domains/Appointments/Services/AppointmentService.php` | Clear `reminder_sent_at` on date/time change |

**Not needed:**

- New ServiceProvider (use existing `AppointmentServiceProvider`)
- Per-appointment job class
- Changes to `CloseAppointmentAtEndTimeJob`

### 7.1 Command flow

```
SendAppointmentRemindersCommand::handle()
  → IAppointmentRepository::dueForReminder()
  → foreach appointment:
      → SendAppointmentReminderAction::execute($appointment)
           → resolve User via appointment.patient.user
           → resolvePhone (NotificationDispatcher pattern)
           → if null: LogBull warning, return
           → IMessageChannel::send(MessageData with template + vars)
           → on success: repository.markReminderSent($id)
           → AuditLogService::log('appointment.reminder_sent', ...)
           → on MessageDeliveryException: LogBull error, continue (no mark)
```

---

## 8. Gate decisions — proposed defaults

### 8.1 Scan frequency

**Proposed:** `everyFifteenMinutes()->withoutOverlapping()`

**Rationale:** Tighter than reports auto-decline (30 min). Same-day / short-notice appointments feel a late reminder more than a late auto-decline. Max lateness ≈ 15 min vs 30 min.

**Confirm or adjust?**

### 8.2 Twilio Content Template (manual)

Cursor cannot create/approve Twilio templates. Phase 2 wires config + code end-to-end; **real sends require** you to create the template in Twilio Console and set:

```env
TWILIO_WHATSAPP_APPOINTMENT_REMINDER_TEMPLATE_SID=HX...
```

**Proposed variables:**

| # | Content |
|---|---------|
| 1 | Patient first name |
| 2 | Appointment date (e.g. `Tue, Jul 22`) |
| 3 | Appointment time (e.g. `2:30 PM`) |
| 4 | Therapist display name (no clinic name field exists today) |

Example body copy for Twilio approval:

> Hi {{1}}, reminder: your appointment is on {{2}} at {{3}} with {{4}}.

**Confirm variables and copy?**

### 8.3 Reminder marker column

**Proposed:** nullable `reminder_sent_at` on `appointment_schedules` (same spirit as `injuries.report_generated_at` — single-row marker, not a log table).

**Plus (recommended):** clear `reminder_sent_at` when appointment `date` or `time` changes so reschedules re-enter the scan.

**Confirm marker-only vs. also clearing on reschedule?**

---

## 9. Test baseline (Docker PHP 8.4)

**Command:**

```bash
docker compose -f docker-compose.yml -f docker-compose.local.yml exec -T app php artisan test
```

**Environment:** PHP **8.4.22** (cli) in `app` container  
**Date run:** 2026-07-21  
**Duration:** ~294s

| Result | Count |
|--------|------:|
| **Passed** | 2083 |
| **Skipped** | 3 |
| **Failed** | 86 |
| **Assertions** | 12426 |

**Note:** Baseline is **not clean**. Failures are pre-existing and unrelated to this task. Phase 2 requires two consecutive clean runs of **new/changed tests** at minimum; full-suite baseline should be re-established separately.

**Failure categories (sample):**

| Category | Example files | Likely cause |
|----------|---------------|--------------|
| Public marketing copy | `HomepageTest`, `PoliciesPageTest` | UI/content drift |
| CSP / CDN assets | `CspAndAssetUrlFixesTest`, `CdnResourceIntegrityTest` | Script nonce / Tabler CDN changes |
| Postgres deadlocks | `PatientContactValidationTest`, repository tests | Parallel test contention on shared DB |
| Filament navigation | `PanelNavigationSearchIndexBuilderTest`, `PanelPageSearchTest` | Sidebar index drift |
| Appointments UI | `AppointmentsPageTest` (reschedule) | Feature/test mismatch |

Appointment-domain tests (`CloseAppointmentAtEndTimeJobTest`, most `AppointmentRepositoryTest`) **pass** in this run.

---

## 10. Related PRD / docs references

- `docs/[04] Main/TheraLink-PRD.md` — “Automated SMS/email reminder sent to patient 24 hours before appointment (Phase 2)”
- `docs/[04] Main/TheraLink-Project-Flows.md` — guest/walk-in booking, `close_job_id` auto-close pattern
- `docs/[08] Sweid/[02] Cron_jobs/decline-old-report-requests.md` — periodic scan documentation template

---

## 11. STOP — awaiting go-ahead

Phase 1 complete. **Do not implement** until explicit approval on:

1. Scan frequency (15 min proposed)
2. Twilio template variables + manual SID step
3. `reminder_sent_at` column + reschedule clear behavior
4. Therapist name vs clinic name for template variable 4
