# WhatsApp Kill-Switch Verification Recon

Date: 2026-08-23

Scope: Phase 1 recon only. No tests were run, no settings were changed, and no Twilio/live sends were attempted.

Note: the implementation currently names the admin toggle `whatsapp_reminders_enabled`; the prompt calls it `whatsapp_enabled`. The service API is `IAdminSettingService::areWhatsAppRemindersEnabled()`.

## Summary

No unintended ungated production WhatsApp send path was found for the requested gated sends. The gate is not implemented in `WhatsAppChannel`; it lives in each caller/service before `IMessageChannel::send(...)`.

The two expected exceptions, password reset OTP and account lockout, intentionally bypass the admin toggle and call `IMessageChannel` directly.

One additional gated WhatsApp path exists outside the prompt list: subscription-expiry WhatsApp alerts. It also checks `areWhatsAppRemindersEnabled()` before sending.

## Send Path Table

| Send path | Entry point / trigger | Actual WhatsApp call | Toggle check? | Exception? | Notes |
|---|---|---:|---|---|---|
| Login-ready activation, therapist created with admin password | `TherapistService` calls `SendLoginReadyMessageAction::execute($user)` | `SendLoginReadyMessageAction`, lines 55-60 | Yes, action-level, lines 32-49 | No | Logs `therapist.login_ready_message_skipped_whatsapp_disabled` and returns before send. |
| Login-ready activation, patient created with admin password | `AdminCreatePatientAction` calls `SendLoginReadyMessageAction::execute($patientUser)` | `SendLoginReadyMessageAction`, lines 55-60 | Yes, same action-level check, lines 32-49 | No | Logs `patient.login_ready_message_skipped_whatsapp_disabled` and returns before send. |
| Patient portal activation through `SendPatientActivationAction` | `SendPatientActivationAction::execute(...)` dispatches `PatientPortalAccountCreated` | Listener/action/dispatcher chain | Yes, wrapper-level, line 45; then action-level and dispatcher-level checks | No | Early return means no phone record/token/event when disabled. |
| Patient portal activation listener | `SendActivationMessageListener` calls `SendPatientActivationMessageAction::execute(...)` | `NotificationDispatcher::sendActivationMessage(...)` | Yes, `SendPatientActivationMessageAction` lines 23-34 and `NotificationDispatcher` lines 42-53 | No | Duplicate check protects both listener path and direct dispatcher use. |
| Direct patient activation dispatcher use | `NotificationDispatcher::sendActivationMessage(...)` | `NotificationDispatcher`, lines 58-63 | Yes, dispatcher-level, lines 42-53 | No | Logs `notification.skipped_whatsapp_reminders_disabled` and returns `false`. |
| Therapist activation on account creation | `SendTherapistActivationMessageListener` calls `SendTherapistActivationMessageAction::execute(...)` | `SendTherapistActivationMessageAction`, lines 52-57 | Yes, action-level, lines 36-38 | No | Listener logs `therapist.activation_message_skipped_whatsapp_disabled` when action returns false. |
| Therapist activation resend | `ResendTherapistActivationAction` calls `SendTherapistActivationMessageAction::execute(...)` | Same therapist action | Yes, action-level, lines 36-38 | No | Resend action releases activation slot and logs skipped audit when false. |
| Appointment reminder delivery | `SendAppointmentReminderJob` -> `SendAppointmentReminderAction` -> `AppointmentReminderService::send(...)` | `AppointmentReminderService`, lines 218-225 | Yes, service-level, lines 200-212 | No | Logs `reminder.skipped_whatsapp_reminders_disabled`; does not mark sent. |
| Subscription-expiry WhatsApp alert | `theralink:send-subscription-expiry-whatsapp` queues job; job calls `SubscriptionExpiryWhatsAppSenderService::sendIfStillDue(...)` | `SubscriptionExpiryWhatsAppSenderService`, lines 85-89 | Yes, sender-service level, lines 72-77 | No | Extra discovered path. Marks delivery skipped and audits when disabled. Command itself may queue; send service gates before actual channel call. |
| Password reset OTP over WhatsApp | `DispatchPasswordResetOtpJob` with channel `whatsapp` | `DispatchPasswordResetOtpJob`, lines 61-65 | No | Yes, deliberate | No `IAdminSettingService` dependency; sends `services.twilio.whatsapp_otp_template` regardless of toggle. |
| Account lockout over WhatsApp | `NotifyAccountLockoutAction` -> `DispatchAccountLockoutNotificationJob` with `deliveryChannel=whatsapp` | `DispatchAccountLockoutNotificationJob`, lines 55-60 | No | Yes, deliberate | No `IAdminSettingService` dependency; sends `services.twilio.whatsapp_account_locked_template` regardless of toggle. |
| Shared Twilio channel | Any caller using `IMessageChannel` / `WhatsAppChannel` | `WhatsAppChannel`, lines 44-48 | No | N/A | Channel is a generic transport and does not enforce business kill-switch policy. Current safety depends on caller-level gates. |

## Implementation Details

- Admin setting storage: `admin_settings.whatsapp_reminders_enabled`, default `true`.
- Service API: `AdminSettingService::areWhatsAppRemindersEnabled()` returns the boolean setting.
- UI label in Admin System Settings maps `formGeneral.whatsapp_reminders_enabled` to "whatsapp reminders and activation messages".
- `WhatsAppChannel` normalizes `whatsapp:` prefixes and calls Twilio `messages->create(...)`; it does not read admin settings.

## Existing Test Coverage

Dedicated gated-path test file:

- `tests/Feature/Auth/WhatsAppKillSwitchGatedPathsTest.php`
  - Sets `whatsapp_reminders_enabled=false` in `beforeEach`.
  - Covers patient login-ready off: `IMessageChannel::send` not called.
  - Covers therapist login-ready off: `IMessageChannel::send` not called.
  - Covers therapist activation listener off: `IMessageChannel::send` not called.
  - Covers therapist activation resend off: `IMessageChannel::send` not called.
  - Covers direct `NotificationDispatcher::sendActivationMessage` off: `IMessageChannel::send` not called and LogBull skip logged.

Exception test file:

- `tests/Feature/Auth/WhatsAppKillSwitchUnaffectedPathsTest.php`
  - Sets `whatsapp_reminders_enabled=false`.
  - Confirms password reset OTP still calls `IMessageChannel::send` once.
  - Confirms account lockout dispatches `DispatchAccountLockoutNotificationJob` and job still calls `IMessageChannel::send` once.

Other related tests:

- `tests/Feature/Domains/Appointments/AppointmentReminderTest.php`
  - Covers reminder delivery when `whatsapp_reminders_enabled=false`: channel attempts stay zero, no `reminder.sent`, skip audit exists.
  - Nearby positive reminder tests cover normal sending and content SID selection.
- `tests/Feature/Console/SendSubscriptionExpiryWhatsAppCommandTest.php`
  - Covers subscription-expiry WhatsApp when `whatsapp_reminders_enabled=false`: no channel send, delivery marked skipped, skip audit exists.
  - Other tests cover successful subscription-expiry sending.
- `tests/Feature/Auth/UnifiedActivationLifecycleTest.php`
  - Positive coverage that login-ready and activation messages send when enabled/default.
- `tests/Feature/Domains/Therapists/TherapistActivationMessageTest.php`
  - Positive coverage that therapist activation action/listener sends when eligible.
- `tests/Feature/Filament/Admin/SystemSettingsPageTest.php`
  - Covers Admin Settings toggle persistence/validation for `whatsapp_reminders_enabled`.

## Coverage Gaps / Follow-Up Candidates

- No dedicated kill-switch test was found for `SendPatientActivationAction::execute(...)` with the toggle off. The lower-level `NotificationDispatcher` off behavior is covered, but the wrapper action's early return before phone recording/token issuance/event dispatch is not directly asserted in the dedicated kill-switch suite.
- Dedicated `WhatsAppKillSwitchGatedPathsTest` currently focuses on toggle-off assertions. Toggle-on "resumes sending" coverage exists in other test files, but not as paired on/off assertions for every gated path in one verification suite.
- Appointment reminders and subscription-expiry alerts have off tests and positive send tests, but they are outside the dedicated auth kill-switch test file.

## Gaps Found

No actual production WhatsApp send path was found missing the intended toggle check, excluding the two deliberate auth exceptions.

Stop gate: wait for Najdi review before any Phase 2 test execution or new coverage work.
