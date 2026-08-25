# Guardian Transition Revocation Recon

Date: 2026-08-25
Scope: Phase 1 read-only recon for guardian access revocation and forced logout when a guardian-managed patient claims their own portal account.

## Current Guardian Data Model

- Guardian access is modeled with a dedicated `guardian_patients` table, not a flag on `patients`.
- Schema: `guardian_user_id`, `patient_id`, `relationship`, timestamps, and a unique key on `(guardian_user_id, patient_id)` in `database/migrations/2026_06_18_000001_create_guardian_patients_table.php:13`.
- Eloquent model: `App\Domains\Patients\Models\GuardianPatient` with `patient()` and `guardianUser()` relations in `app/Domains/Patients/Models/GuardianPatient.php:12`.
- The model does not use `SoftDeletes`, and the table has no `deleted_at`. Current revocation paths hard-delete rows.

Guardian auth shape:

- The guardian is a separate `users` row with `role = patient`, not the child patient's auth identity.
- The patient portal profile page lists patient rows visible to the authenticated user by combining own records (`patients.user_id = auth()->id()`) plus linked records from `guardian_patients.guardian_user_id = auth()->id()` in `app/Filament/Patient/Pages/Profile.php:97`.
- The guardian selects/switches between visible patient rows via `selectedPatientId`; editing a child is detected when the selected patient user's id differs from `auth()->id()` in `app/Filament/Patient/Pages/Profile.php:151`.

Important consequence: revocation must remove the guardian-patient link and revoke the guardian user's active sessions. It should not treat the guardian as the same auth identity as the child patient.

## Patient Panel Auth And Session Architecture

- The app uses the default `web` guard. `config/auth.php:16` sets default guard to `web`; `config/auth.php:38` defines the single session-backed guard using the `users` provider.
- The Patient Filament panel does not define a separate guard. It uses standard session middleware and `AuthenticateSession`, then `FilamentRedirectToLogin` and `EnsureUserIsPatient` auth middleware in `app/Providers/Filament/PatientPanelProvider.php:54`.
- Session driver defaults to `database` via `config/session.php:21`; the table is `sessions` via `config/session.php:89`.
- Redis is supported as a session driver. Because Redis sessions do not normally populate the `sessions` table, `IndexAuthenticatedSessionForRevocationListener` creates a shadow `sessions` row on `Illuminate\Auth\Events\Login` only when `session.driver = redis`; see `app/Core/Auth/Listeners/IndexAuthenticatedSessionForRevocationListener.php:11` and the event registration in `app/Providers/AppServiceProvider.php:381`.

## Existing Forced Session Invalidation Pattern

Primary precedent is `App\Core\Auth\Actions\RevokeUserSessionsAction`:

- `execute(User $user, ?string $exceptSessionId = null, bool $rotateRememberToken = false)` plucks session ids for the user, calls the active session handler's `destroy()` for each id, clears linked device fingerprints, deletes shadow/persisted rows, and optionally rotates `remember_token` in `app/Core/Auth/Actions/RevokeUserSessionsAction.php:20`.
- `executeForSession()` revokes one owned session and is used by device/session management paths.

Existing callers include:

- Guardian phone-transfer flow: `TransferGuardianPortalAccessAction` revokes the guardian user's sessions immediately after deleting the link, with `rotateRememberToken: true`, in `app/Domains/Patients/Actions/TransferGuardianPortalAccessAction.php:92`.
- First-login patient claim flow: `LoginResponse::claimPortalAccountOnFirstLogin()` calls `revokeGuardianSessionsOnPatientClaim()` before `endGuardianAccessOnChildClaim()` in `app/Core/Auth/Responses/LoginResponse.php:195`.
- Password reset/admin reset/device revoke/therapist deactivation also reuse the same action.

The existing test precedent is strong:

- `tests/Feature/Domains/PatientPortal/GuardianPortalAccessTransferTest.php` covers DB-session revocation on transfer confirmation, revocation of a guardian session created after transfer when the child claims the account, and Redis session-store destruction through the indexed shadow row.

## Existing Guardian-To-Normal Transition Code

There are two related phases already implemented:

1. Guardian, logged into the patient portal, edits a child profile and confirms moving access to the child's own phone:
   - UI entry point: `Profile::confirmPhoneTransferAccess()` in `app/Filament/Patient/Pages/Profile.php:233`.
   - Action: `App\Domains\Patients\Actions\TransferGuardianPortalAccessAction`.
   - This action validates/saves the child phone, hard-deletes the `guardian_patients` link, deletes pending activation tokens that belonged to the guardian user, revokes the guardian user's sessions, audits `patient.guardian_portal_access_transferred`, then sends an activation link if the child account has not completed activation. See `app/Domains/Patients/Actions/TransferGuardianPortalAccessAction.php:70`.

2. Patient activates and first logs in on their own account:
   - Password set happens in `AccountActivationService::activateAccountWithPassword()` in `app/Domains/PatientPortal/Services/AccountActivationService.php:269`; it sets the password and consumes the activation token.
   - The "account flips to normal" marker is first successful login: `LoginResponse::claimPortalAccountOnFirstLogin()` stamps `users.account_claimed_at` once, audits `patient.account_claimed` and `patient.portal_activated`, notifies therapists, revokes guardian sessions, deletes remaining guardian links, and promotes reports access. See `app/Core/Auth/Responses/LoginResponse.php:155`.

Current gap against the requested Phase 2 shape:

- The first-login logic lives as private methods on `LoginResponse`, not in a dedicated domain action such as `RevokeGuardianAccessAction`.
- Remaining guardian links are hard-deleted in `endGuardianAccessOnChildClaim()` (`GuardianPatient::query()->whereIn(...)->delete()`), not soft-revoked. Since `guardian_patients` has no `deleted_at`, historical relation data survives only in audit rows, not in the relation table.
- `revokeGuardianSessionsOnPatientClaim()` also searches historical `patient.guardian_portal_access_transferred` audit rows to revoke guardians whose link was already deleted during phone transfer. That is a compensating pattern caused by hard deletion.
- The whole first-claim side-effect block is wrapped in a broad `catch (\Throwable)` and intentionally never blocks login. That is product-friendly, but for this security-sensitive requirement it is worth deciding whether guardian revocation failure should fail closed or at least be surfaced to logging/monitoring.

## Audit Logging

Existing current events:

- `patient.guardian_portal_access_transferred` in `TransferGuardianPortalAccessAction`, routed through `IAuditLogService`.
- `patient.account_claimed` and `patient.portal_activated` in `LoginResponse::claimPortalAccountOnFirstLogin()`, routed through `IAuditLogService`.
- `patient.guardian_access_ended_on_claim` in `LoginResponse::endGuardianAccessOnChildClaim()`, routed through `IAuditLogService`.

Known legacy exception:

- `AutoDeclineStalePendingReportsAccessJob` still writes `AuditLog::create()` inline for `patient.reports_access_auto_declined`. That is precedent to be aware of, but not a good pattern to copy.

## Notification Touchpoint

I found no existing guardian notification when access is ended. Current user-visible feedback is only the active guardian's in-app toast after phone-transfer confirmation:

- `Profile::confirmPhoneTransferAccess()` sends a Filament success notification titled `Access transferred` after the action returns.

The reports-access pending/expiry precedent does not notify the patient/guardian on auto-decline:

- `AutoDeclineStalePendingReportsAccessJob` flips stale `pending` rows to `declined` after 7 days and writes an audit row, but does not create an in-app notification or send WhatsApp/email.

WhatsApp kill-switch:

- `IAdminSettingService::areWhatsAppRemindersEnabled()` currently gates activation sends (`SendPatientActivationAction`, `SendPatientActivationMessageAction`, and `NotificationDispatcher`), therapist activation/login-ready messages, appointment reminders, and subscription-expiry WhatsApp.
- Tests/docs distinguish OTP and activation as auth-critical or ungated for plan feature gating, but the global admin setting named "whatsapp reminders and activation messages" still gates activation at code level.
- If a new guardian revocation message is added, it should be explicitly classified. My recommendation is to defer guardian notification unless Najdi confirms copy/channel, because it is not required for access revocation itself and there is no current template/config key. If added as WhatsApp, decide whether it is transactional/security and bypasses the reminder switch, or operational/reminder-like and respects it.

## Proposed Integration Point

Best target after approval:

- Extract the current first-login guardian cleanup from `LoginResponse` into a domain action, e.g. `App\Domains\Patients\Actions\RevokeGuardianAccessOnPatientClaimAction` or `App\Domains\PatientPortal\Actions\RevokeGuardianAccessAction`.
- Invoke it from `LoginResponse::claimPortalAccountOnFirstLogin()` immediately after the patient `account_claimed_at` update and patient activation audits, before reports-access promotion.
- The action should:
  - locate all `patients.id` rows for the claimed patient user,
  - gather active guardian links and, if needed during migration, historical transferred guardians,
  - revoke guardian sessions through `RevokeUserSessionsAction`,
  - soft-revoke the links instead of hard-deleting once schema/model support exists,
  - audit through `IAuditLogService`.

If the requirement is interpreted strictly as "must revoke immediately or login must fail," the current broad catch in `LoginResponse::claimPortalAccountOnFirstLogin()` needs revisiting.

## Open Questions For Najdi

1. Should `guardian_patients` gain `deleted_at` soft deletes, or a more explicit lifecycle such as `revoked_at`, `revoked_by_user_id`, `revocation_reason`?
2. Should historical guardian links remain queryable only by admins/audits, or should they appear anywhere in patient/therapist UI as ended access?
3. Should guardian revocation failure block the patient's first login, or should login succeed while emitting a high-severity system log/alert?
4. Should guardian notification be in scope for Phase 2? If yes, which channel: in-app only, WhatsApp, email, or none until a template exists?
5. If WhatsApp notification is in scope, should it respect `areWhatsAppRemindersEnabled()` or bypass it as a transactional/security message?
6. Should the implementation preserve the existing immediate phone-transfer revocation behavior, then make first-login revocation an idempotent cleanup, or should revocation happen only at first login per the newly stated rule?

## Phase 2 Decisions

- Use explicit lifecycle columns: `revoked_at`, `revoked_by_user_id`, and `revocation_reason`; do not use `deleted_at`.
- Keep historical/revoked links visible only to admin/audit contexts. Patient and therapist access checks must ignore revoked rows.
- First-login guardian revocation failures must not block patient login, but must be logged loudly to LogBull with redacted context.
- Guardian notification is out of scope. Follow-up: decide whether any future guardian access-ended notification should exist, and if so whether it is in-app, WhatsApp, email, and whether it bypasses the WhatsApp reminders kill switch as a security/transactional message.
- Keep both triggers: guardian phone-transfer revokes immediately with `phone_transfer`; first-login claim revokes any still-active guardian links with `account_claimed` and is idempotent when transfer already revoked the link.
