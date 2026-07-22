# Missing-Email Behavior Audit — Phase 1 Recon

Date: 2026-07-22  
Scope: read-only code recon; no application behavior changed; no verification tests run yet.

## Executive summary

The codebase has **five distinct email-delivery paths** (three Mailable classes, two Laravel Notification mail channels). A full-repo search found **no other** `Mail::to()` / `Mail::send()` callers or `extends Mailable` classes beyond those listed below.

Several scheduled/queued background processes deliver **WhatsApp/SMS only** (appointment reminders, patient activation resends, therapist activation, subscription expiry). They resolve **phone**, not email, and are documented separately because they are not in scope for missing-*email* verification — but they were included in the ShouldQueue/Mail search so the email list is exhaustive.

**STOP-GATE flags (discuss before Phase 2 tests):**

1. **Case-closed report email** queues the job *before* the recipient email is known; the skip happens inside the queue worker. This is graceful (skip + audit) but means a no-email recipient still consumes a queue run and briefly holds a delivery token.
2. **Account lockout (email channel)** has **no log or audit** when the user has **neither email nor phone** — `NotifyAccountLockoutAction` returns silently.
3. **Monthly neglected-cases report** logs a warning for missing therapist email but does **not** write an audit event (unlike successful sends).
4. **Contact form** recipient is `config('contact.to_email')`, not a user record. Submitter email is form-validated (required). A blank configured `to_email` would still attempt `Mail::to('')` with no guard — operational/config concern, not a “user has no email on file” case.

No path was found that **throws or crashes the whole batch** solely because one recipient lacks email. Batch processes catch per-recipient failures and continue.

---

## Complete inventory — email-sending paths

| # | Process | Entry point | Mailable / Notification | Scheduled / triggered |
|---|---------|-------------|-------------------------|------------------------|
| 1 | Case-closed patient report | `QueuePatientCaseReportEmailAction` → `SendPatientCaseReportEmailJob` → `SendPatientCaseReportEmailAction` | `PatientCaseReportMail` | On case close / reports-access approval (`InjuryService`, `PatientPortalService`) |
| 2 | Monthly neglected cases report | `SendMonthlyNeglectedCasesReportCommand` → `MonthlyNeglectedCasesReportService` → `LaravelMonthlyNeglectedCasesMailer` | `MonthlyNeglectedCasesReportMail` | `Schedule::command('theralink:send-monthly-neglected-cases-report')` monthly |
| 3 | Contact form notification | `ContactSubmissionService::submit()` | `ContactFormReceived` | Synchronous HTTP POST (not queued) |
| 4 | Account lockout notification | `NotifyAccountLockoutAction` → `DispatchAccountLockoutNotificationJob` → `$user->notify(AccountLockedNotification)` | `AccountLockedNotification` (`toMail`) | On login lockout (`LoginAttemptService` → `NotifyAccountLockoutAction`), job `afterResponse` |
| 5 | Password-reset OTP (email channel) | `PasswordRecoveryService::initiateEmailRecovery()` → `DispatchPasswordResetOtpJob` → `$user->notify(ResetPasswordNotification)` | `ResetPasswordNotification` (`toMail`) | User-initiated forgot-password, job `afterResponse` |

### Confirmed non-email background delivery (for completeness)

| Process | Channel | Missing-contact behavior |
|---------|---------|--------------------------|
| `SendAppointmentReminderJob` | WhatsApp (`IMessageChannel`) | Skip in worker; audit `reminder.skipped_no_contact` |
| `ResendDuePatientActivationLinksJob` | WhatsApp via `SendPatientActivationAction` | Per-patient `return false` when phone blank; no email involved |
| `SendTherapistActivationMessageListener` | WhatsApp | Early return if phone blank **before** send; catch logs `therapist.activation_message_failed` |
| `SendSubscriptionExpiryWhatsAppJob` | WhatsApp | Out of email scope |
| `DispatchAccountLockoutNotificationJob` (whatsapp channel) | WhatsApp | Early return if phone blank inside job; no audit |
| `DispatchPasswordResetOtpJob` (whatsapp channel) | WhatsApp | Early return if phone blank inside job |

---

## Per-process missing-email behavior

### Summary table

| Process | Queued or sync | Email check location | Missing-email result | Logged / audited as | Affects other recipients? |
|---------|----------------|----------------------|----------------------|---------------------|---------------------------|
| **1. Case-closed patient report** | **Queued** (`SendPatientCaseReportEmailJob`, `ShouldQueue`, `afterCommit`) | **Inside worker**: `SendPatientCaseReportEmailAction` after `PatientCaseReportEmailRecipientResolver::resolve()` — lines 59–64 (`null` email or blank after trim in resolver) | **(b)** Job *is* dispatched from `QueuePatientCaseReportEmailAction` without an email pre-check; worker skips silently, clears delivery token | **Both**: `Log::info('patient.case_report_email_skipped', …)` and audit `patient.case_report_email_skipped` with `reason: no_email` (also `invalid_email` for malformed addresses) | **No** — one injury / one job; no batch |
| **2. Monthly neglected cases report** | **Sync** (scheduled Artisan command, inline `Mail::send` in loop) | **Before send**, in `MonthlyNeglectedCasesReportService::processTherapist()` — `trim((string) $user->email) === ''` (line 88), after confirming therapist has qualifying cases | **(b)** Never calls mailer; increments `without_email` counter; `return` | **Logged only**: `Log::warning('monthly_neglected_cases_report.missing_email', …)` — **no audit event** for skip | **No** — early `return` per therapist; loop continues (`chunkById` + per-therapist try/catch for other failures) |
| **3. Contact form** | **Sync** (`Mail::to(...)->send()` in service, no `ShouldQueue`) | **N/A for user-on-file** — mail goes to `config('contact.to_email')`; submitter email is a required validated field used as Reply-To only | Submitter without email is **rejected at validation** before service runs. Blank `contact.to_email` would still attempt send (no code guard) | Mail failure: `Log::error('contact.mail_delivery_failed', …)` — no missing-email skip path | **N/A** — single submission |
| **4. Account lockout (email)** | **Queued** (`DispatchAccountLockoutNotificationJob` `afterResponse`; notification also `ShouldQueue`) | **Before dispatch**: `NotifyAccountLockoutAction::resolveChannel()` — uses email only if `filled($user->email)`; falls back to WhatsApp if phone filled; **`null` if both missing** | **(b)** No job dispatched when no email **and** no phone. If email present, job runs `$user->notify(AccountLockedNotification)` with **no second blank-email check** in job | **No skip log/audit** when both email and phone missing. On successful delivery: `Log::debug('Auth: account lockout notification dispatched', …)` + audit `user.account_lockout_notified`. On transport failure: `Log::error('Auth: account lockout notification failed', …)` / optional `account.lockout_notification_failed` on logbull | **No** — one user per lockout event |
| **5. Password reset OTP (email)** | **Queued** (`DispatchPasswordResetOtpJob` `afterResponse`; notification not `ShouldQueue`) | **Before dispatch**: `PasswordRecoveryService::initiateEmailRecovery()` → `userHasNoDeliverableEmail()` (`trim(email) === ''`) → `skipRecoveryWithoutDeliverableEmail()` | **(b)** Never dispatches job; returns generic `true` (same UX as unknown email). OTP fields are **not** written when skip happens before rate-limit/OTP generation | **Audit only**: `password_recovery.no_email_on_file` — no dedicated log line for skip | **No** — single user per request |

---

## Detailed notes by process

### 1. Case-closed patient report email

**Flow**

1. `QueuePatientCaseReportEmailAction::execute()` validates closed case, approved reports access, claims delivery token, dispatches `SendPatientCaseReportEmailJob` — **does not resolve or check recipient email**.
2. Worker calls `SendPatientCaseReportEmailAction::execute()`.
3. `PatientCaseReportEmailRecipientResolver` uses portal activation target resolution (`IAccountActivationService::resolveActivationTargetUser`); trims target email; returns `email: null` when blank.
4. Missing/null email → `skip()` clears token, logs, audits with `reason: no_email`.

**Invalid email** is a separate skip path (`filter_var` → `invalid_email`).

**Existing test (Phase 2 — confirm/re-run):** `tests/Feature/Domains/PatientPortal/CaseClosedReportEmailTest.php` — `it('skips a missing recipient email without failing and audits the reason')` uses `Mail::assertNothingSent()` and asserts audit `no_email`.

---

### 2. Monthly neglected cases report

**Flow**

1. Command runs synchronously; service chunks active, non-blocked therapists.
2. For each therapist with qualifying cases, checks `users.email` before export/mail.
3. Missing email → warning log, increment counter, skip (no delivery row claimed).

**Existing tests (Phase 2 — confirm/re-run):**

- `it('skips and logs a qualifying therapist without an email address')` — `Mail::assertNothingSent()`, `Log::warning('monthly_neglected_cases_report.missing_email')`.
- `it('continues to later therapists when one report delivery fails')` — batch isolation for **mail failures**, not specifically missing-email + valid peer in same run (Phase 2 should add or confirm combined scenario).

---

### 3. Contact form

**Confirmed not background/queued** — `ContactFormTest` asserts `Mail::assertNothingQueued()`.

Persistence-first: `ContactSubmissionService` creates DB record then sends mail synchronously. Mail exceptions are caught and logged; submission is retained.

**Missing-email semantics:** The “recipient” is the configured ops inbox, not `users.email`. Submitter email is required by `ContactSubmissionRequest`. This path does not implement a “user on file has no email” skip.

---

### 4. Account lockout notification (email channel)

**Channel selection** (`NotifyAccountLockoutAction`):

- Email if `filled($user->email)`
- Else WhatsApp if `filled($user->phone)`
- Else `null` → **silent no-op** (no job, no log, no audit)

When email channel is chosen, the job calls `$user->notify(new AccountLockedNotification)` without re-validating email. Laravel mail channel would fail if email were cleared between dispatch and handle (edge case).

**Existing tests:** WhatsApp fallback when `email => null` (`AccountLockoutNotificationTest`). **No test** for neither-email-nor-phone silent skip.

---

### 5. Password reset OTP (email channel)

**Guard** in `initiateEmailRecovery()` before OTP generation or job dispatch:

```php
if ($this->userHasNoDeliverableEmail($user)) {
    return $this->skipRecoveryWithoutDeliverableEmail($user);
}
```

Audits `password_recovery.no_email_on_file`; does not fall back to WhatsApp when user typed an email-shaped input (explicit test: no WhatsApp fallback).

**Existing tests:**

- Unit: `PasswordRecoveryNoEmailTest` — audits via reflection on private skip method.
- Feature: `PasswordResetTest` — generic response, `Notification::assertNothingSent()` for related scenarios; full end-to-end with a real user whose `email` is null initiating **by email address** is thin (user cannot self-identify by email if none on file).

---

## Phase 2 test plan (pending approval)

| Process | Proposed action |
|---------|-----------------|
| Case-closed report | Re-run existing missing-email test; optionally add explicit job dispatch + worker assertion |
| Monthly neglected cases | Re-run existing skip test; add/confirm batch test: therapist A no email + therapist B has email → B receives mail, A does not |
| Contact form | Document N/A or config-blank edge case only; no user-on-file scenario |
| Account lockout | **New test**: user with `email => null`, `phone => null` → no job dispatched, no mail; optionally user with email → mail sent |
| Password reset (email) | **New feature test**: user exists with null/blank email, initiate recovery with that user's known phone vs email input; assert no notification, audit `password_recovery.no_email_on_file` when email path would apply |

Run filter (after approval):

```bash
php artisan test --filter='missing recipient email|without an email address|no_email_on_file|lockout|PasswordReset'
# plus targeted paths as needed
```

---

## STOP GATE

Phase 1 recon is complete. **Await explicit approval before Phase 2** (writing/running verification tests).

Please confirm:

1. The five email paths above are the correct exhaustive list.
2. Flagged behaviors (queue-then-skip for case reports; silent lockout when no email/phone; monthly skip logged-but-not-audited) are acceptable as-is for verification-only testing, or should be treated as bugs.
