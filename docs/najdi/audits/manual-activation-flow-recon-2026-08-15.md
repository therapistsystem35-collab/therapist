# Manual-Only Patient Activation Flow Recon — 2026-08-15

## Stop Gate

Phase 1 only. No implementation edits were made. Do not proceed to Phase 2 without explicit sign-off from Najdi.

## 1. Creation-Time Send Coupling

### Physio patient creation

- `app/Domains/Patients/Services/PatientService.php:254-264`
- After the DB transaction and after audit/link notifications, `PatientService::createForTherapist()` checks `existingUserId === null && $auditContext !== null`, resolves a creation phone, then calls:
  - `$this->patientPortalService->sendActivationLink((int) $patient->id, $activationPhone, (int) $data->therapistUserId)`

This is a clean post-commit removal for the WhatsApp/token flow. The surrounding blocks should be preserved:

- `patient.created` audit at `PatientService.php:220-230`
- reports-access auto-approve/request handling at `PatientService.php:232-244`
- patient-therapist link notification at `PatientService.php:247-252`
- cache invalidation at `PatientService.php:266-284`

No `portal_enabled_at` stamping is entangled at this call site; that currently happens inside `SendPatientActivationAction`.

### Admin patient creation

- `app/Domains/Patients/Actions/Admin/AdminCreatePatientAction.php:265-294`
- For a brand-new patient user, the action has two branches:
  - Admin-password branch at `268-282`: hashes the supplied password, sets `portal_enabled_at`, writes `patient.created_with_admin_password`, then calls `SendLoginReadyMessageAction`.
  - Token-path branch at `283-292`: resolves a creation phone and calls `$this->patientPortalService->sendActivationLink(...)`.

Only the token-path branch should lose the auto-send call. The admin-password path is explicitly separate and should remain untouched.

## 2. First Send vs Resend Gating

### `User` gating

- `app/Domains/Users/Models/User.php:190-205`
- `hasPendingActivationToken()` returns true when an `account_activation_tokens` row exists for the user with `consumed_at IS NULL`.
- `canReceiveActivationResend()` returns false for claimed accounts, otherwise returns `hasPendingActivationToken()`.

This means a fresh patient with no token row cannot pass current “resend” gating.

### Context building

- `app/Domains/PatientPortal/Services/PatientPortalActivationService.php:21-91`
- Hidden states today:
  - no linked patient user or completed activation: `showSection: false` at `28-37`
  - admin-password provisioning: `showSection: false` at `41-50`
  - patient with no guardian: `showSection: false` at `52-64`
- Visible B2 section today is effectively guardian-oriented only: `showSection: true` at `80-90`.

Badge state:

- `resolvePortalAccessBadge()` returns `AwaitingFirstLogin` for admin-password users or consumed tokens, `ActivationPending` when pending token or last sent exists, otherwise `NotActivated` at `110-133`.

### Can `SendPatientActivationAction` be a true first send?

Yes. `app/Domains/PatientPortal/Actions/SendPatientActivationAction.php:28-62` does not require a pre-existing token.

Flow:

- validates phone
- loads patient/user
- returns if already completed
- records activation phone
- resolves target user
- claims current rate-limit slot
- marks `portal_enabled_at`
- checks `hadPriorActivationSend()`
- dispatches `PatientPortalAccountCreated`

The listener creates the token and sends WhatsApp:

- `app/Domains/PatientPortal/Listeners/SendActivationMessageListener.php:24-37`
- calls `issueActivationUrl()` then `SendPatientActivationMessageAction::execute()`
- writes `patient.portal_activation_sent` via `IAuditLogService`

Important audit nuance: first-send writes `patient.portal_activation_sent` from the listener, but the `actor_user_id` is not passed into that event/listener today. Resends write `patient.portal_activation_resent` with actor metadata in `SendPatientActivationAction.php:53-61`.

### UI places to update/map

- Admin detail badge + shared B2 partial include:
  - `resources/views/filament/admin/pages/patient-detail.blade.php:413-438`
  - account data flags are prepared in `app/Filament/Admin/Pages/PatientDetail.php:358-403`
- Physio subjective info B2 badge:
  - `resources/views/filament/physio/patients/folders/subjective-info.blade.php:137-171`
- Shared activation partial:
  - `resources/views/filament/shared/patient-portal-activation-section.blade.php:9-93`
- Physio 3-dot resend menu:
  - `resources/views/filament/physio/patients/profile.blade.php:174-177`
  - gated by `ManagesPatientPortalActivation::getCanResendPortalActivationProperty()` at `app/Filament/Concerns/ManagesPatientPortalActivation.php:194-207`

## 3. Rate Limiting

- `app/Domains/PatientPortal/Services/AccountActivationService.php:29-33`
  - `MAX_SENDS_PER_HOUR = 1`
  - `RATE_LIMIT_WINDOW_SECONDS = 3600`
  - message: `Activation link already sent recently. Please wait before resending.`
- Enforcement at `AccountActivationService.php:163-171`:
  - key: `portal-activation:{targetUser.id}`
  - mechanism: `Cache::add($key, true, 3600)`
  - throws `ActivationRateLimitException` if the key already exists
- Release path: `releaseActivationSendSlot()` at `178-181` forgets the same key.

Runtime cache in `.env` uses Redis (`CACHE_STORE=redis`), while `.env.testing` uses array cache. So production can support another key/limiter via the same cache mechanism, but the current implementation is a one-slot mutex, not a rolling counter. A “3 sends per 15 minutes” target limit and “30 sends per hour” sender limit need counter/window semantics rather than only `Cache::add`.

Sender identity is available at Livewire/manual call sites as `auth()->id()`:

- Admin/physio B2 `sendActivationLink()` passes `(int) auth()->id()` at `app/Filament/Concerns/ManagesPatientPortalActivation.php:50-54`
- Physio 3-dot `resendActivationLinkFromMenu()` passes `(int) auth()->id()` at `109-113`
- Admin create currently passes `(int) (auth()->id() ?? 0)` at `AdminCreatePatientAction.php:287-291`
- Physio create uses `CreatePatientData::$therapistUserId` at `PatientService.php:258-262`

Exception surfacing:

- `sendActivationLink()` catches `ActivationRateLimitException`, sets `portalActivationRateLimitError`, and sends warning toast at `ManagesPatientPortalActivation.php:70-72`.
- `resendActivationLinkFromMenu()` does the same at `129-131`.
- Toast title/body are static in `notifyActivationRateLimitExceeded()` at `151-158`, so Phase 2 should update this if the sender-vs-patient message must be visible in the toast, not only inline.

Existing constant dependency note: `rg` found `MAX_SENDS_PER_HOUR` only in `AccountActivationService.php`. `SendPatientActivationAction::RATE_LIMIT_MESSAGE` is a deprecated alias to `AccountActivationService::RATE_LIMIT_MESSAGE`.

## 4. AdminSetting / System Settings

### Model and singleton

- `app/Domains/Settings/Models/AdminSetting.php:16-21`
  - fillable: `maintenance_mode`, `plans_purchase_enabled`, `payment_reminder`, `expiry_reminders`
- casts are all boolean at `23-30`.
- Defaults live in `app/Domains/Settings/Support/AdminSettingDefaults.php:16-24`.
- Singleton pattern is explicit:
  - `app/Domains/Settings/Repositories/AdminSettingRepository.php:12-26`
  - `find(1)`, else `new AdminSetting`, `$setting->id = 1`, fill defaults, save.
  - No `firstOrCreate` in this path.

### Settings page

- `app/Filament/Admin/Pages/SystemSettings.php`
- Current settings forms are boolean only:
  - general form at `61-65`
  - notifications form at `67-71`
  - mount hydration at `91-99`
  - validation attributes at `141-146`
  - general boolean validation at `294-300`
  - notification boolean validation at `305-310`

I did not find current `session_timeout` or `max_upload_size` fields in this branch. The two new numeric fields will need a new migration, model fillable/casts, defaults, DTO/action plumbing, page properties/hydration/validation, and Blade inputs.

## 5. Test Coverage Baseline

Pre-check:

- `docker top myproject-app-1 | grep artisan` was run before the baseline.
- It returned no output and exit code 1, so no matching artisan process was observed.
- Full-suite command used both times: `docker exec myproject-app-1 php artisan test --colors=never`
- No `--parallel` flag was used.

Full-suite baseline:

- Run 1: `5 failed, 3 skipped, 2817 passed (15804 assertions)`, duration `540.67s`
- Run 2: `5 failed, 3 skipped, 2817 passed (15804 assertions)`, duration `557.89s`

Repeated full-suite failures:

- `tests/Feature/Contact/ContactFormTest.php:44`
  - missing `Let’s talk about your practice.`
- `tests/Feature/Public/AboutPageTest.php:10`
  - missing `Important care should not depend on scattered paper and disconnected tools.`
- `tests/Feature/Public/PoliciesPageTest.php:13`
  - missing `Frankfurt, Germany`
- `tests/Feature/Public/PoliciesPageTest.php:32`
  - missing `DRAFT`
- `tests/Feature/Public/PoliciesPageTest.php:50`
  - missing `Fly.io`

Activation-specific files observed passing in both full-suite runs:

- `tests/Feature/Domains/PatientPortal/ActivationScaffoldingTest.php`
- `tests/Feature/Domains/PatientPortal/PatientActivationConfirmTest.php`
- `tests/Feature/Domains/PatientPortal/PatientActivationLinkTest.php`
- `tests/Feature/Domains/PatientPortal/PatientActivationRateLimitTest.php`
- `tests/Feature/Domains/PatientPortal/PatientActivationResendTest.php`
- `tests/Feature/Domains/PatientPortal/PatientPortalSecurityPassTest.php`
- `tests/Feature/Domains/PatientPortal/ResendDuePatientActivationLinksTest.php`
- `tests/Feature/Domains/Patients/PatientCreationActivationMessageTest.php`

Current tests still assert the old auto-send behavior, notably:

- `tests/Feature/Domains/Patients/PatientCreationActivationMessageTest.php`
- `tests/Feature/Domains/PatientPortal/PatientActivationConfirmTest.php` “Auto-send activation on patient creation”
- `tests/Feature/Auth/UnifiedActivationLifecycleTest.php` “issues activation token when patient is created without admin password”
- `tests/Feature/Domains/Subscriptions/AutomationFeatureGatingTest.php` “OTP and activation paths remain ungated”

## Implementation Notes for Phase 2

- Removing auto-send is likely two scoped removals: `PatientService::createForTherapist()` and the token-path branch of `AdminCreatePatientAction`.
- First-send UI needs `PatientPortalActivationService::buildContext()` to expose a visible “not yet invited” patient state, not just guardian state.
- `getCanResendPortalActivationProperty()` must not be reused as the only first-send gate because it requires `canReceiveActivationResend()`.
- `SendPatientActivationAction` can already create first-send tokens, but rate limiting and audit actor metadata need design attention.
- Current rate limiting is not a rolling counter. Replacing `MAX_SENDS_PER_HOUR = 1` with configurable per-sender and per-target limits needs a service-level API change and interface update.

## Stop Gate Reminder

Phase 2 must not begin until Najdi explicitly signs off on this recon.
