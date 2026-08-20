# WhatsApp Kill-Switch Activation/Login Recon Delta

Date: Thursday, August 20, 2026

This note records only the delta from the original WhatsApp reminder kill-switch recon and the later Phase 2 implementation. It does not repeat the earlier reminder-path findings.

## 1. Re-confirmed call sites

The three call sites named in the request are still the correct business-logic entry points for this phase:

1. `app/Core/Auth/Actions/SendLoginReadyMessageAction.php`
2. `app/Domains/Therapists/Actions/SendTherapistActivationMessageAction.php`
3. `app/Domains/Automation/Services/NotificationDispatcher.php::sendActivationMessage()`

## 2. Current layering status

### Login-ready

- File: `app/Core/Auth/Actions/SendLoginReadyMessageAction.php`
- Status: already in the Action layer; no extraction needed.
- Current behavior:
  - Resolves the user phone.
  - Sends `services.twilio.whatsapp_login_ready_template` through `IMessageChannel`.
  - On delivery failure, logs to LogBull and returns cleanly.
  - On success, writes an audit row:
    - `therapist.login_ready_message_sent`
    - `patient.login_ready_message_sent`
- Trigger points currently found:
  - `app/Domains/Patients/Actions/Admin/AdminCreatePatientAction.php`
  - `app/Domains/Therapists/Services/TherapistService.php`

### Therapist activation

- File: `app/Domains/Therapists/Actions/SendTherapistActivationMessageAction.php`
- Status: already in the Action layer; no extraction needed.
- Current behavior:
  - Requires a phone or throws `RuntimeException`.
  - Issues the activation URL through `IAccountActivationService`.
  - Sends via `IMessageChannel` using `ActivationWhatsAppVariables::activationTemplateSid()`.
- Important surrounding flow:
  - Automatic send path is queued through `app/Domains/Therapists/Listeners/SendTherapistActivationMessageListener.php`.
  - Manual resend path goes through `app/Domains/Therapists/Actions/ResendTherapistActivationAction.php`, which also delegates to this same action.
- Audit behavior today lives outside the action:
  - Listener logs `therapist.activation_message_sent` after a successful send.
  - Resend action logs `therapist.activation_message_sent` / `therapist.activation_message_resent` after a successful send.
- Consequence for Phase 2:
  - Gating can be added in `SendTherapistActivationMessageAction`, but skip auditing must be thought through carefully because the success audits are currently emitted by callers, not by the action itself.

### Patient activation

- File: `app/Domains/Automation/Services/NotificationDispatcher.php`
- Method: `sendActivationMessage(User $patient, string $activationUrl): void`
- Status: already in the Service layer; no extraction needed for the WhatsApp send itself.
- Current behavior:
  - Resolves the activation destination phone from the patient or first linked guardian.
  - Sends via `IMessageChannel` using `ActivationWhatsAppVariables::activationTemplateSid()`.
  - If no phone exists, logs `notification.skipped_no_phone` to LogBull and returns cleanly.
  - If delivery fails, logs `notification.delivery_failed` to LogBull and swallows the exception.
- Trigger chain:
  - `app/Domains/Automation/Actions/SendPatientActivationMessageAction.php` is a thin wrapper that delegates directly to `NotificationDispatcher::sendActivationMessage()`.
  - Patient portal activation listener usage is still present in `app/Domains/PatientPortal/Listeners/SendActivationMessageListener.php`.

## 3. Scope check on `NotificationDispatcher::sendActivationMessage()`

I re-checked repository usage of `sendActivationMessage()`.

- Production code usage found:
  - `app/Domains/Automation/Actions/SendPatientActivationMessageAction.php`
- Additional references are tests only.

I did not find any production use of `NotificationDispatcher::sendActivationMessage()` for non-activation notifications. Based on current code, it remains patient-activation-specific and is a safe single gate point for that path.

## 4. Existing tests affected by this scope change

Current Phase 2 test coverage still treats these as unaffected when `whatsapp_reminders_enabled = false`:

- `tests/Feature/Auth/WhatsAppReminderKillSwitchUnaffectedPathsTest.php`
  - login-ready currently expected to still send
  - therapist activation currently expected to still send
  - patient activation currently expected to still send

That file will need to be split or rewritten in the next phase so that:

- OTP and account lockout remain in the unaffected bucket.
- login-ready, therapist activation, and patient activation move into the gated bucket.

## 5. Implementation note for Phase 2

Because therapist activation success audits currently happen in the listener and resend action, while patient activation success auditing is also outside `NotificationDispatcher`, Phase 2 should confirm that a gated early return does not accidentally allow caller-side "sent" audits to keep firing. The current layering is good enough for gating, but the skip path needs caller-aware verification.
