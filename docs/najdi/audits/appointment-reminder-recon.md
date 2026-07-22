# Appointment Reminder (24h Before) — Phase 1 Recon

> **Historical — superseded Jul 22, 2026.** Feature is implemented. Current reference:
> `docs/[04] Main/TheraLink-Project-Flows.md` §6 and §13; design spec:
> `docs/najdi/audits/appointment-reminder-design.md`.

**Recon date:** 2026-07-22  
**Scope:** Read-only application/schema review plus a read-only aggregate of the local development database. No implementation code, migrations, jobs, templates, or outbound calls were created.

## Executive finding

**At recon time, the 24-hour appointment reminder automation was not implemented.** It has since
been shipped (WhatsApp, per-appointment delayed job). The findings below are preserved for
context only.

The old statement that it is gated on patient accounts is no longer accurate: patient portal accounts, WhatsApp activation, email delivery infrastructure, and a patient notification inbox now exist. What remains is feature-specific product policy and application work: trigger lifecycle, recipient/contact resolution, channel selection, idempotency/delivery state, a Twilio appointment template, notification routing, settings policy, and failure/audit behavior.

There are two artifacts whose names can look like an implementation but are not one:

- `database/seeders/DemoClinicalSeeder.php` inserts a static therapist-facing demo notification with type `appointment_reminder`. It has no timing or delivery automation.
- `app/Domains/Notifications/Models/Reminder.php` and the generic `reminders` table exist, but no application code creates or processes those rows. They have no appointment relationship.

`docs/najdi/audits/task-appointment-reminder-recon.md` is also a prior speculative design document, not runtime code.

## 1. Negative implementation check

The following scopes were searched for appointment reminder/notification behavior:

- `app/Domains/Appointments/`
- `app/Domains/Notifications/`
- `app/Console/`
- `routes/console.php`
- configuration, migrations, seeders, tests, and documentation

Results:

- No `AppointmentReminder*` class exists anywhere in application code. The only `AppointmentReminder` strings are proposed class names in the prior audit document.
- No appointment reminder command, scheduled task, queued reminder job, due-reminder repository query, reminder dispatch action/service, sent marker, or appointment-specific notification event/type exists.
- `routes/console.php` schedules subscription/storage commands and patient-portal maintenance jobs only. There is no appointment reminder schedule.
- This Laravel application has no `app/Console/Kernel.php`; scheduling is correctly registered in `routes/console.php`.
- No appointment Twilio template configuration key or environment-example entry exists.
- No literal Twilio Content SID value is stored in the reviewed code. Existing template slots are activation, login-ready, password-reset OTP, and account-lockout. None is appointment-related. Secret-bearing `.env` values were not inspected or printed.

Therefore the PRD/project-flow status remains correct as **not implemented**, but its “requires patient accounts” explanation is stale.

## 2. Existing automation patterns

### Scheduled sweep: `CheckSubscriptionExpiryCommand`

Current flow:

`routes/console.php` → daily at 08:00 → `CheckSubscriptionExpiryCommand` → query eligible therapist profiles → create in-app notification rows.

Relevant behavior:

- It is a daily polling/sweep command.
- It respects the singleton/global `AdminSetting.expiry_reminders` flag.
- It performs day-scoped duplicate checks.
- It delivers in-app only.
- Contrary to the summary in the task context, the command currently writes through `Notification::query()` directly; it does **not** call `NotificationService`. That direct-model write must not be copied into future work because the required DDD path is Actions → Services → Repositories.

Appointment-specific advantages of a sweep:

- Cancellation and most pre-reminder reschedules naturally fall out of a fresh query for currently scheduled appointments.
- Scheduler recovery can catch overdue unsent reminders if the due window is deliberately wider than one interval.
- It avoids retaining one delayed queue payload per future appointment.

Appointment-specific disadvantages of a sweep:

- Delivery is only as precise as its cadence/window; a daily command is insufficient for “24 hours before.”
- It requires an indexed due query and durable idempotency/delivery state to avoid duplicates.
- Rescheduling after a reminder was already sent still requires an explicit product rule and likely state reset; polling does not eliminate that case.
- Scheduler downtime and timezone/window boundaries need explicit catch-up semantics.

### Per-appointment delayed dispatch: `CloseAppointmentAtEndTimeJob`

Current flow:

`CreateAppointmentAction` / `RescheduleAppointmentAction` → `AppointmentService` → dispatch one delayed `CloseAppointmentAtEndTimeJob` → store its UUID in `appointment_schedules.close_job_id`.

Relevant behavior:

- Creation and schedule edits mint and persist a new correlation token.
- An obsolete delayed job exits if its token no longer matches.
- Cancellation/no-show clears the token; deletion makes the eventual job find no row.
- The close job has `$tries = 1` and intentionally accepts failure because the therapist can complete an appointment manually.
- The job itself reads and writes `AppointmentSchedule` directly. Future reminder delivery must borrow only its trigger/supersession lifecycle and still use the required Actions → Services → Repositories path.

Appointment-specific advantages:

- It represents the actual domain event precisely: one job for one appointment at `start_at - 24 hours`.
- It avoids repeated table scans and gives near-exact timing while the queue is healthy.
- The repository already has creation, edit, cancellation, no-show, revert-to-scheduled, and deletion lifecycle points where a reminder token can be armed or invalidated.
- The correlation-token approach already solves obsolete queued work without queue-driver-specific deletion.

Appointment-specific disadvantages:

- Every creation/reschedule/status reversal must correctly arm, invalidate, or replace reminder work.
- Booking or rescheduling less than 24 hours before the start needs a policy: send immediately, skip, or use another threshold.
- Rescheduling after the original reminder was delivered needs a policy: send a replacement reminder or suppress it.
- A queue outage can make a job run late; the job needs a maximum-lateness rule.
- External delivery failure is not equivalent to auto-close failure. The close job’s `$tries = 1` policy should not be inherited without a deliberate decision about retries, duplicate safety, and provider error classes.

### Recommendation

**Use per-appointment delayed dispatch, following the `CloseAppointmentAtEndTimeJob` correlation-token lifecycle.**

This better matches an exact trigger attached to a single appointment, and the difficult reschedule/cancel mechanics already have a proven local pattern. The future design must add idempotent delivery state and route execution through Appointment Actions → Services → Repositories. A small scheduled reconciliation/catch-up sweep could later be considered as operational defense, but it should not be the primary trigger unless Najdi prefers polling simplicity over timing precision.

## 3. Delivery channels available now

### WhatsApp

The reusable infrastructure exists:

`MessageData` → `IMessageChannel` → `WhatsAppChannel` → Twilio `messages->create()` with `contentSid` and JSON `contentVariables`.

The patient activation call chain is:

`SendPatientActivationAction` → `PatientPortalAccountCreated` → `SendActivationMessageListener` → `SendPatientActivationMessageAction` → `INotificationDispatcher` / `NotificationDispatcher` → `IMessageChannel` / `WhatsAppChannel`.

Password-reset OTP uses the same `IMessageChannel`/`MessageData`/`WhatsAppChannel` transport from `DispatchPasswordResetOtpJob`, but it does not go through `NotificationDispatcher`.

An appointment reminder can therefore reuse the existing WhatsApp transport pattern without new transport infrastructure. It still requires:

- a new approved Twilio Content Template and SID;
- an appointment-specific configuration slot and documented variables;
- application-side recipient/variable construction and failure policy.

**External dependency:** creating and approving that content template/SID is a Twilio Console action. Cursor/code cannot create it, and no Twilio call was made during recon.

### Email

Email transport is available and the supplied context confirms Mailtrap works for forgot-password delivery.

- Forgot-password email is `App\Notifications\Auth\ResetPasswordNotification`, a Laravel Notification returning `MailMessage`; it is not a `Mailable`.
- `AccountLockedNotification` is another mail Notification.
- The only application `Mailable` found is `App\Domains\Contact\Mail\ContactFormReceived`, which is specific to contact-form submissions and is not reusable as appointment-reminder content.

No appointment email class/template exists. Email needs no new provider infrastructure, but it does require a new appointment-specific Notification/MailMessage or Mailable and recipient rules. `users.email` is nullable, so it cannot be assumed as a universal fallback.

### In-app

The patient panel **does have a notifications inbox now**:

- `App\Filament\Patient\Pages\Notifications` is auto-discovered by `PatientPanelProvider` at `/patient-dashboard/notifications`.
- It extends `BaseNotificationsPage`, reads through `INotificationService`, supports unread counts, filters, read state, and deletion, and is covered by patient-page tests.
- `NotificationRepository` can display rows addressed through `user_id` or `to_user_id`.

The generation/routing side is not patient-ready:

- `PatientRecipientResolver::resolve()` still returns `null` with a “Phase 2” comment.
- Current clinical routing returns only `therapist` recipients.
- There is no appointment reminder notification enum/event/message builder.

So the inbox/display infrastructure is available, but an appointment event cannot reach it through `NotificationService` today. Guardian-managed in-app reminders also need an explicit target-user rule.

## 4. Contactability and exclusions

### Current local snapshot

A read-only aggregate was run against the local development database on 2026-07-22. “Upcoming” meant `status = scheduled` and appointment start later than database `NOW()`.

| Measure | Count |
|---|---:|
| Upcoming appointments | 2 |
| Linked patient appointments | 2 |
| Walk-ins/guests | 0 |
| Direct nonblank patient phone | 2 |
| Guardian phone fallback required | 0 |
| No phone path | 0 |
| Linked patients with email | 2 |
| Linked patients with claimed portal account | 1 |

This is a local-development snapshot, not proof about production data. It also proves only that a nonblank phone is stored—not that the phone is verified.

### What the model guarantees

- New user creation requires either a patient phone or a complete guardian set (guardian first name, last name, phone, and relationship).
- Activation phone validation requires E.164-like syntax, but `users` has no `phone_verified_at` or equivalent confirmation field. Therefore the application cannot assert that every stored number is confirmed/reachable.
- `users.phone` and `users.email` are nullable at schema level.
- Linking an existing user deliberately skips the new-user contact invariant and assumes stored contact exists. Legacy/manual/imported data can therefore be non-contactable.
- Existing activation routing uses the patient’s own phone first, then the oldest linked guardian phone across relationships for the same patient user. That behavior is reusable in concept but is activation-oriented and private to `NotificationDispatcher`; appointment-specific guardian semantics remain undecided.

### Explicit exclusions

- **Walk-ins/guests:** `appointment_schedules.patient_id` is nullable and `guest_patient_name` is only a name. There is no user, phone, email, or in-app recipient. These appointments have no reminder path and should be explicitly excluded, not treated as failures/bugs.
- **No usable destination:** linked patients with neither a nonblank patient phone nor an eligible guardian phone must be skipped for WhatsApp. Missing email independently excludes email delivery.
- **Unverified/stale contacts:** the system can validate formatting, not ownership, confirmation, opt-in, or current reachability. Provider failure and stale-number handling require policy.
- **Guardian-managed ambiguity:** multiple guardians, guardian removal/transfer, a child later receiving their own phone, and whether the reminder should target the guardian linked to this exact `patients` row versus the oldest guardian across all relationships must be decided before implementation.

An unclaimed portal account should not automatically exclude WhatsApp/email if a usable contact destination exists. It does affect whether an in-app reminder is useful/reachable and needs a channel policy.

### Reports-access status

`reports_access_status` does **not** block appointment creation, lookup, editing, or status changes in the Appointment domain. Appointment ownership checks use `patient_id`/`therapist_id`; they do not inspect report-sharing consent. The patient portal architecture also explicitly defines `declined` as blocking reports visibility only, not appointments or therapist contact.

Therefore appointment reminder eligibility should remain independent of `not_applicable`, `pending`, `approved`, or `declined`. This is clear in current code and documentation, not an unresolved gate.

## 5. Settings gate

There is no appointment-reminder flag and no per-therapist notification preference.

`admin_settings` is a singleton/global row with only:

- `maintenance_mode`
- `payment_reminder`
- `expiry_reminders`

`payment_reminder` is semantically unrelated and should not be repurposed. `expiry_reminders` is a global subscription setting, not a therapist preference. Whether appointment reminders are mandatory, globally controlled, or opt-in/out per therapist is an open product decision; no default is assumed here.

## 6. Pieces that a later design must account for

This is a dependency map, not an implementation proposal:

- appointment lifecycle trigger and supersession for create, date/time edit, cancel, no-show, revert-to-scheduled, and delete;
- durable idempotency/delivery state, including post-send reschedules;
- recipient resolver for direct patients and guardian-managed patients;
- channel policy and fallbacks across WhatsApp, email, and in-app;
- Twilio appointment Content Template/SID and variable contract (external dependency);
- patient-capable in-app notification type/event/message/routing;
- late-job, short-notice booking, retries, provider failures, and duplicate-delivery policy;
- global or per-therapist settings decision;
- audit policy through `AuditLogService` only, with no inline `AuditLog::create()`;
- DDD execution path through Actions → Services → Repositories.

## 7. Open questions for Najdi

1. Which channels are required: WhatsApp only, WhatsApp + in-app, email fallback, or all selected channels independently?
2. Is an appointment reminder mandatory, controlled by one global admin flag, or opt-in/out per therapist?
3. For an appointment booked or moved to less than 24 hours away, should the reminder send immediately, send at a smaller threshold, or be skipped?
4. If an appointment is rescheduled after its reminder was sent, should a replacement reminder be sent? If so, is there a minimum time/date change or cooldown?
5. How late may a delayed job run after queue downtime before it must skip rather than send a misleading reminder?
6. What retry policy is acceptable for Twilio/email failures, and which failures are retryable? `$tries = 1` is intentional for auto-close but is not automatically appropriate here.
7. For guardian-managed patients, should delivery use the guardian linked to the appointment’s exact patient relationship, the current activation behavior (patient phone, then oldest guardian across relationships), or another designated primary contact?
8. Should in-app delivery target the child/patient user, the guardian portal user, or both? How should an unclaimed account affect in-app delivery?
9. Is a stored, syntactically valid phone sufficient, or is phone verification/WhatsApp consent required before reminders can be sent?
10. What minimal audit events are required for sent, skipped-no-contact, superseded, and terminal delivery failure? Any audit trail must use `AuditLogService`.
11. Should a reconciliation sweep exist as a safety net for missed/delayed per-appointment jobs, or is queue observability sufficient?

## Stop gate

No implementation code, migration, job, Twilio call, template SID, test run, commit, or intentional typo-column change was made. Await explicit approval before Phase 2 design or Phase 3 implementation.
