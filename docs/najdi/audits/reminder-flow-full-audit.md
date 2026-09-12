# Reminder flow full audit (Phase 1 recon)

> **Historical — superseded:** This audit describes an earlier appointment/subscription reminder state (template variable counts, send timing, and resend suppression may differ from today). For the current integrated behavior, see [`reminder-flow-final-verification.md`](./reminder-flow-final-verification.md) (2026-09-11).

**Date:** 2026-09-11  
**Scope:** Read-only trace of appointment WhatsApp reminders, subscription expiry notifications (in-app + WhatsApp), orphaned settings, and cross-cutting queue/state behavior.  
**Goal:** Correctness, timing, and silent-failure paths. No fix proposals.

---

## Known fixes — regression check

| ID | Issue | Status |
|----|--------|--------|
| F1 | Calendar drag missing `therapistLocationId` on reschedule | **No regression.** `Appointments::persistCalendarReschedule()` passes `therapistLocationId` from the existing row (`app/Filament/Physio/Pages/Appointments.php:921-923`) into `UpdateAppointmentData` → `RescheduleAppointmentAction`. |
| F6 | `findForExecution` missing `withTrashed` on `therapistLocation` | **No regression.** `AppointmentReminderRepository::findForExecution()` eager-loads `therapistLocation` with `withTrashed()` (`app/Domains/Appointments/Repositories/AppointmentReminderRepository.php:23`). |
| Fixed-time batch window | `whereDate(date, today)` excluding tomorrow starts within 24h | **No regression.** Batch uses `findUnsentScheduledForFixedTimeBatch()` with rolling `(date + time)` between `now` and `now + 24h` (`AppointmentReminderRepository.php:91-94`). Covered by `SendFixedTimeAppointmentRemindersCommandTest` “tomorrow-dated appointment… evening batch” case. |
| `sanitizeReminderVariables` | Newline/tab stripping for Twilio | **No regression.** All template variables go through `sanitizeReminderVariables()` for both clinic and private paths (`AppointmentReminderService.php:608-620, 629-649`). Keys `1`–`5` are sanitized; empty values get fallbacks. |
| Subscription “7 days” hardcode | Title/body must use actual days until expiry | **No regression.** `CheckSubscriptionExpiryCommand::buildMessages()` uses `SubscriptionExpiryNotificationWindow::daysUntilExpiry($endsAt)` for `subscription_expiry_7d` (`CheckSubscriptionExpiryCommand.php:150-156`). Test: `CheckSubscriptionExpiryCommandTest` “uses the actual remaining day count…”. |

---

## 1. Appointment reminder (`SendAppointmentReminderJob`, `AppointmentReminderService`)

### Lifecycle summary (reference)

| Event | Entry | Reminder behavior |
|-------|--------|-------------------|
| Create | `AppointmentService::create()` → `arm(..., 'create')` | Relative: delayed job at `start − 24h` (grace floor). Fixed: future days cleared for batch; same-day may immediate fallback after `reminder_time`. |
| Update (date/time/patient) | `resetAndReconcileAfterStartChange()` | Usually `resetState()` then `arm(..., 'reschedule')`. Same calendar day + already sent + time-only change → suppress (`reminder.resend_suppressed_same_day`). |
| Drag/resize | `persistCalendarReschedule()` → same update path | Same as update when start key changes. |
| Confirm / revert to scheduled | `reconcileAfterRestore()` | `arm()` only if `reminder_sent_at` null. |
| Complete / cancel / missed | `invalidate()` | Clears `reminder_job_id` only. |
| Delete | `invalidate()` then row delete | Stale queue jobs no-op (`findForExecution` null or token mismatch). |
| Fixed-time daily batch | `SendFixedTimeAppointmentRemindersCommand` → `queueForFixedTimeBatch()` | Immediate delayed job (+5s). |
| Send | `SendAppointmentReminderJob` → `send()` | Token + status guards; WhatsApp; `markSentIfCurrent()`. |

**Writes to `reminder_job_id` / `reminder_sent_at`:** `AppointmentReminderRepository` (`setJobId`, `clearJobId`, `clearJobIdIfMatches`, `resetState`, `markSentIfCurrent`) and in-memory `forceFill` on the service after arm/send. No other application write paths found.

---

### Finding 1.1 — WhatsApp sent but `reminder_sent_at` stays null when `markSentIfCurrent` loses the race

- **File:** `app/Domains/Appointments/Services/AppointmentReminderService.php:309-318`
- **Description:** Twilio send runs before the conditional DB update; if `markSentIfCurrent()` returns false, `send()` returns without throwing and the queue job completes successfully.
- **Reproduction:** Two workers (or a concurrent status/`reminder_job_id` change) cause `markSentIfCurrent` to update 0 rows after `messageChannel->send()` already succeeded. Row keeps `reminder_sent_at` null and often keeps `reminder_job_id`. Fixed-time batch or reschedule can arm again → second WhatsApp for the same appointment.
- **Severity:** user-facing wrong notification (duplicate WhatsApp)

---

### Finding 1.2 — Permanent delivery failure leaves `reminder_job_id` set (“armed but dead”)

- **File:** `app/Domains/Appointments/Services/AppointmentReminderService.php:345-376` (and `SendAppointmentReminderJob.php:71-87`)
- **Description:** After three failed attempts, `recordFinalFailure()` writes `reminder.failed_final` audit only; it never clears `reminder_job_id` or sets `reminder_sent_at`.
- **Reproduction:** Configure invalid template SID or force Twilio rejection; run job through three attempts. Audit exists, `failed_jobs` row exists, but appointment still shows non-null `reminder_job_id` and null `reminder_sent_at`. No automatic re-arm; operators may assume a job is still queued.
- **Severity:** silent no-send (masked as armed)

---

### Finding 1.3 — Global WhatsApp kill switch skips send but leaves job token; queue job succeeds

- **File:** `app/Domains/Appointments/Services/AppointmentReminderService.php:291-304`
- **Description:** When `areWhatsAppRemindersEnabled()` is false, `send()` logs `reminder.skipped_whatsapp_reminders_disabled` and returns without clearing `reminder_job_id` or throwing.
- **Reproduction:** Arm appointment, disable `whatsapp_reminders_enabled`, let delayed job run. No WhatsApp, no `reminder_sent_at`, `reminder_job_id` unchanged, job removed from queue as success. Re-enabling switch does not replay unless something calls `arm()` again.
- **Severity:** silent no-send

---

### Finding 1.4 — Fixed-time same-day bookings inside 60-minute lead floor never get a reminder

- **File:** `app/Domains/Appointments/Services/AppointmentReminderService.php:474-492` (`armFixedTime`, `MIN_LEAD_MINUTES_FOR_FALLBACK = 60`)
- **Description:** After therapist `reminder_time` on the appointment day, if fewer than 60 minutes remain until start, arming clears the job and audits `reminder.skipped_fixed_time_too_soon` with no fallback send.
- **Reproduction:** Fixed-time therapist with `reminder_time` 09:00; at 10:00 create appointment for 10:30 same day. Batch for 09:00 already ran; fallback path refuses (30 minutes remaining). No WhatsApp.
- **Severity:** silent no-send

---

### Finding 1.5 — `queueForFixedTimeBatch` does not skip rows that already have a pending `reminder_job_id`

- **File:** `app/Domains/Appointments/Services/AppointmentReminderService.php:224-261`
- **Description:** Batch queuing always mints a new UUID and overwrites `reminder_job_id`, dispatching another delayed job without invalidating the previous queue payload.
- **Reproduction:** Same appointment queued twice in quick succession (e.g. manual re-run of batch logic or future code path calling `queueForFixedTimeBatch` while a +5s job is still pending). First job may still send; second job uses new token—usually one send wins, but orphaned Redis jobs and confusing ops state. Lower probability while `withoutOverlapping` guards the minute command.
- **Severity:** silent no-send / cosmetic (ops confusion; duplicate risk coupled with 1.1)

---

### Finding 1.6 — Relative-mode create inside 24 hours: intentional skip, no audit on arm from `<24h` path only when relative

- **File:** `app/Domains/Appointments/Services/AppointmentReminderService.php:115-129`
- **Description:** Not a bug if product-intended: relative arming clears job and emits `reminder.skipped_less_than_24h`. Document for completeness—late-created appointments never get WhatsApp.
- **Reproduction:** Create linked patient appointment starting in 12 hours with relative mode.
- **Severity:** silent no-send (by design)

---

### Finding 1.7 — Retry after successful Twilio call can duplicate WhatsApp (theoretical)

- **File:** `app/Domains/Appointments/Services/AppointmentReminderService.php:309-314`, `app/Domains/Automation/Channels/WhatsAppChannel.php:52-56`
- **Description:** Send is not idempotent; retries re-enter `send()` while `reminder_sent_at` is still null. Same `jobId` retries are safe only if Twilio throws before accept; if process dies after Twilio accepts but before `markSentIfCurrent`, retry sends again.
- **Reproduction:** Kill worker after Twilio `messages->create` succeeds, before DB update; queue retry delivers second template message.
- **Severity:** user-facing wrong notification

---

### Finding 1.8 — `CloseAppointmentAtEndTimeJob` does not invalidate reminders (low risk)

- **File:** `app/Domains/Appointments/Jobs/CloseAppointmentAtEndTimeJob.php:52-71`
- **Description:** Auto-complete at end time does not call `invalidate()`. `send()` requires `Scheduled`, so a reminder firing after auto-complete is suppressed.
- **Reproduction:** Rare overlap if reminder delay extends past appointment end while status still `Scheduled` (e.g. mis-armed relative delay)—patient could get reminder for a session that already auto-completed.
- **Severity:** user-facing wrong notification (edge)

---

### Confirmed behaviors (not raised as bugs)

- **Reschedule** invalidates via `resetState()` when start/patient rules require it; old delayed jobs no-op on token mismatch (`send()` lines 268-273).
- **Cancel / delete / terminal status** clear `reminder_job_id` via `invalidate()`; delete before send is safe.
- **Walk-ins** excluded at arm, batch query (`whereNotNull('patient_id')`), batch queue, and send.
- **Recipient order:** patient phone (E.164 validated) then first active guardian with valid phone; missing/invalid → `reminder.skipped_no_contact` and `clearJobIdIfMatches`.
- **Templates:** clinic → 5 variables + `whatsapp_appointment_reminder_template`; private → 4 variables + private SID (`AppointmentReminderTemplateResolver.php:29-37`). Variable `2` is time-only from row (reload via `findForExecution` on send).
- **Sticky `reminder_sent_at`:** `arm()` returns early when set; batch and send guard on null; same-day reschedule suppression preserves sent marker. Replay test: duplicate `send()` same `jobId` after success sends once (`AppointmentReminderTest` “marks success so replay cannot duplicate”).
- **Retries:** `$tries = 3`, backoff `[60, 300]` (`SendAppointmentReminderJob.php:26-44`); final failure audits + `$this->fail()` → `failed_jobs`.
- **F1 / location on drag:** preserved (see regression table).

---

## 2. Subscription expiry warning (daily 08:00) and WhatsApp (hourly)

### Confirmed behaviors

- **`expiry_reminders` gate:** Both `CheckSubscriptionExpiryCommand` (`:39-42`) and `SendSubscriptionExpiryWhatsAppCommand` (`:35-38`) skip when false.
- **Hourly WhatsApp plan gate:** `hasAutomation($therapistUserId)` on command (`SendSubscriptionExpiryWhatsAppCommand.php:64-66`) and re-validated in sender service window checks.
- **7d copy:** Uses dynamic day count (regression clean).
- **WhatsApp dedupe:** `subscription_expiry_whatsapp_deliveries` + `insertOrIgnore` on `(therapist_profile_id, captured_subscription_ends_at)`; job re-checks `endsAt->equalTo($capturedEndsAt)` (`SubscriptionExpiryWhatsAppSenderService.php:55-58`).
- **Grace vs WhatsApp:** If `subscription_ends_at` changes after queue insert, send path marks `SKIPPED` (stale capture)—no false WhatsApp from old end date.

---

### Finding 2.1 — In-app `subscription_expiry_7d` fires on every daily run while 2–7 days remain, not once at the 7-day mark

- **File:** `app/Domains/Subscriptions/Support/SubscriptionExpiryNotificationWindow.php:25-30`, `CheckSubscriptionExpiryCommand.php:190-211`
- **Description:** `resolveNotificationType()` returns `subscription_expiry_7d` for any `daysUntilExpiry` from 7 down to 2. De-dupe is only `type` + `created_at >= today()` per recipient, so each calendar day in that window creates another notification.
- **Reproduction:** Set `subscription_ends_at` to today+7; run command daily for a week. Therapist receives up to six separate `subscription_expiry_7d` notifications (counts 7,6,5,4,3,2) before `subscription_expiry_1d`.
- **Severity:** user-facing wrong notification (noise / not “one 7-day warning”)

---

### Finding 2.2 — On expiry calendar day, in-app type is `subscription_expired` even if `subscription_ends_at` is later that day

- **File:** `app/Domains/Subscriptions/Support/SubscriptionExpiryNotificationWindow.php:19-20`
- **Description:** `isToday()` on `endsAt` maps to `TYPE_EXPIRED` before the 1-day branch. Morning run on expiry date shows “Subscription Expired” while access may still be valid until end-of-day timestamp.
- **Reproduction:** `subscription_ends_at = today 23:59`; run `theralink:check-subscription-expiry` at 08:00. Therapist gets expired messaging though subscription has not passed by clock.
- **Severity:** user-facing wrong notification

---

### Finding 2.3 — After 06:00 grace extends end date, 08:00 check can emit misleading “7-day” in-app warning

- **File:** `GrantSubscriptionExpiryGraceCommand` schedule 06:00 vs `CheckSubscriptionExpiryCommand` 08:00; `SubscriptionExpiryNotificationWindow.php:29-30`
- **Description:** Grace adds 3 days to `subscription_ends_at`. Same-day 08:00 run sees e.g. 3 days remaining → still `subscription_expiry_7d` with title “Expiring in 3 Days” right after “we added grace” messaging from 06:00.
- **Reproduction:** Profile with expiry tomorrow; run grace command then expiry check same day. Therapist gets grace notification then a generic 7d-window renewal nag with 3 days left.
- **Severity:** user-facing wrong notification

---

### Finding 2.4 — Same run cannot emit both 7d and 1d types (OK)

- **File:** `SubscriptionExpiryNotificationWindow.php:17-31`
- **Description:** Branches are mutually exclusive per profile per run (`<=1` → 1d, `<=7` → 7d, else null). Schedule slip does not double-type on one execution.
- **Severity:** N/A (negative finding — no bug)

---

## 3. Orphaned `payment_reminder` AdminSetting

### Finding 3.1 — Setting is storage + admin UI only; no consumer in application code

- **Files:** `app/Domains/Settings/Models/AdminSetting.php:21`, `app/Filament/Admin/Pages/SystemSettings.php`, `app/Domains/Settings/DTO/UpdateNotificationSettingsDTO.php`; **no** references under `app/Console`, `app/Domains/*/Jobs`, or reminder/subscription commands.
- **Description:** `payment_reminder` is persisted and editable (UI “Coming soon”) but no command, job, or service reads it to trigger payment reminders.
- **Reproduction:** Toggle off in System Settings; no observable change anywhere except DB/UI state.
- **Severity:** cosmetic (orphaned config; not partial wiring)

---

## 4. Cross-cutting

### Grep coverage: `reminder_job_id`, `reminder_sent_at`, `Reminder` model

| Location | Role |
|----------|------|
| `AppointmentReminderRepository` | All authoritative DB updates |
| `AppointmentReminderService` | Arm/send orchestration + in-memory sync |
| `AppointmentService` | Lifecycle hooks (create/update/status/delete) |
| `AppointmentSchedule` model | Casts |
| Migrations | Column definitions |
| Tests / docs | — |

**`App\Domains\Notifications\Models\Reminder`:** Legacy/user reminder table (`user_id`, `remind_at`, etc.). **Not** wired to appointment WhatsApp automation. Only relation: `User::reminders()`.

---

### Queue jobs (reminder-adjacent and scheduled messaging)

| Job | `$tries` | Failure path | Notes |
|-----|----------|--------------|--------|
| `SendAppointmentReminderJob` | 3 | `reminder.failed_final` audit + Log + `failed_jobs` via `$this->fail()` | Skips throw on kill switch / guards → success with stuck token (1.3) |
| `SendSubscriptionExpiryWhatsAppJob` | 1 | Caught in `handle()` → delivery `FAILED` + LogBull; **no** rethrow | **No `failed_jobs` row** on send failure |
| `CloseAppointmentAtEndTimeJob` | 1 | Silent return | Acceptable for auto-close; not a notification |

Other `ShouldQueue` jobs in repo (exports, CSP, password OTP, broadcast, case report email, auto-decline reports) are outside appointment/subscription reminder scope.

---

### Finding 4.1 — `SendSubscriptionExpiryWhatsAppJob` swallows exceptions (no `failed_jobs`)

- **File:** `app/Domains/Subscriptions/Jobs/SendSubscriptionExpiryWhatsAppJob.php:31-40`
- **Description:** `handle()` catches all `Throwable`, marks delivery failed best-effort, logs, and does not rethrow—Laravel treats the job as successful.
- **Reproduction:** Force Twilio failure after delivery row claimed. Delivery status `failed`, LogBull event, but no entry in `failed_jobs` for operator dashboards that rely on it.
- **Severity:** silent no-send (partial visibility via delivery table)

---

### Sep 2026 activation-resend rework / Jul 2026 `location_type` migration — side effects on reminders

- **Activation resend:** Patient/therapist activation uses `areWhatsAppRemindersEnabled()` on separate actions (`SendPatientActivationAction`, `SendTherapistActivationMessageAction`, `NotificationDispatcher`). No shared state with `reminder_job_id` / `reminder_sent_at`. Scheduled `ResendDuePatientActivationLinksJob` **not present** in current `app/` tree—no hourly activation job intersecting appointment reminders.
- **`location_type` (2026-07-27):** Reminder send path resolves template by `$appointment->location_type` at send time (`AppointmentReminderService.php:306-307`). Reschedule without start change does not re-arm; template updates apply on next send for unsent rows—correct. Clinic vars `4`/`5` use `therapist_location_id` or default location (`resolveClinicLocation`).

No regression found linking those projects to broken reminder dispatch beyond items listed above.

---

## Appendix — Fixed-time timezone / batch edges (verified against current code)

| Scenario | Expected with current code |
|----------|----------------------------|
| Tomorrow start &lt; 24h, batch at evening `reminder_time` | Included via rolling window (`SendFixedTimeAppointmentRemindersCommandTest` 2026-09-10 22:00 case) |
| Tomorrow start &gt; 24h out | Excluded from batch |
| Today start already past `reminder_time` | `armFixedTime` immediate fallback if ≥60 min to start |
| Today start &lt; 60 min after `reminder_time` | Skipped (`skipped_fixed_time_too_soon`) |
| Future calendar day on create | `armFixedTime` clears job; batch owns later day |
| DST (Asia/Beirut) | All scheduling uses `config('app.timezone')` Carbon parsing; no separate DST table—standard Carbon/Lebanon rules apply; no additional bug identified in static review |

---

*End of Phase 1 audit. Fixes intentionally omitted.*
