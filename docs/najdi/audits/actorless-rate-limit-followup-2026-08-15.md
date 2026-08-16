# Actorless Rate-Limit Follow-Up - 2026-08-15

## 1. Actorless / non-click activation send paths

- Scheduled patient resend path:
  - Trigger: `routes/console.php:70-74` schedules `App\Domains\PatientPortal\Jobs\ResendDuePatientActivationLinksJob` hourly as `resend-due-patient-activation-links`.
  - Job entry: `App\Domains\PatientPortal\Jobs\ResendDuePatientActivationLinksJob::handle()` at `app/Domains/PatientPortal/Jobs/ResendDuePatientActivationLinksJob.php:21-24`.
  - Action: `App\Domains\PatientPortal\Actions\ResendDuePatientActivationLinksAction::execute()` at `app/Domains/PatientPortal/Actions/ResendDuePatientActivationLinksAction.php:24-40`, then `resendIfDue()` at `app/Domains/PatientPortal/Actions/ResendDuePatientActivationLinksAction.php:43-89`.
  - Current actor handling: `resendIfDue()` does not call `auth()->id()`; it passes `actorUserId: (int) $patient->therapist_id` at `app/Domains/PatientPortal/Actions/ResendDuePatientActivationLinksAction.php:78-83`.
  - Current rate-limit call: `App\Domains\PatientPortal\Actions\SendPatientActivationAction::execute()` calls `AccountActivationService::assertActivationSendAllowed($targetUser, $data->actorUserId)` at `app/Domains/PatientPortal/Actions/SendPatientActivationAction.php:45-47`.
  - Current limiter branch: because `actorUserId` is a positive therapist id, `AccountActivationService::assertActivationSendAllowed()` uses sender key `portal-activation-sender:{actorUserId}` with `SENDER_WINDOW_SECONDS = 3600` at `app/Domains/PatientPortal/Services/AccountActivationService.php:192-199`, then target key `portal-activation:{targetUser.id}` with `TARGET_WINDOW_SECONDS = 900` at `app/Domains/PatientPortal/Services/AccountActivationService.php:201-208`.
  - WhatsApp dispatch after the check: `PatientPortalAccountCreated::dispatch($patientUser->fresh(), $data->actorUserId)` at `app/Domains/PatientPortal/Actions/SendPatientActivationAction.php:49-51`; `SendActivationMessageListener::handle()` issues the URL and sends through `SendPatientActivationMessageAction` at `app/Domains/PatientPortal/Listeners/SendActivationMessageListener.php:24-29`; `SendPatientActivationMessageAction::execute()` delegates to `NotificationDispatcher::sendActivationMessage()` at `app/Domains/Automation/Actions/SendPatientActivationMessageAction.php:14-17`; `NotificationDispatcher::sendActivationMessage()` calls the message channel at `app/Domains/Automation/Services/NotificationDispatcher.php:23-48`.
  - Before Phase 2: the scheduled job already had no `auth()->id()` at the call site and already passed `actorUserId: (int) $patient->therapist_id` into `SendPatientActivationData` at `HEAD:app/Domains/PatientPortal/Actions/ResendDuePatientActivationLinksAction.php:78-83`. However, `SendPatientActivationAction::execute()` ignored that actor for rate limiting and called `assertActivationSendAllowed($targetUser)` at `HEAD:app/Domains/PatientPortal/Actions/SendPatientActivationAction.php:45-47`, and `PatientPortalAccountCreated` carried only `patientUser` at `HEAD:app/Domains/PatientPortal/Events/PatientPortalAccountCreated.php:20-22`. The no-auth background characteristic was pre-existing; the current sender-aware service call/event actor propagation was introduced during Phase 2.

- Queued therapist account-created activation path:
  - Trigger: `App\Domains\Therapists\Services\TherapistService` dispatches `TherapistAccountCreated::dispatch($profile->user)` when no admin password is supplied at `app/Domains/Therapists/Services/TherapistService.php:181-184`.
  - Listener registration: `app/Providers/AppServiceProvider.php:351` registers `TherapistAccountCreated` to `SendTherapistActivationMessageListener`.
  - Event shape: `App\Domains\Therapists\Events\TherapistAccountCreated::__construct()` carries only `User $user` at `app/Domains/Therapists/Events/TherapistAccountCreated.php:11-15`.
  - Queued send: `App\Domains\Therapists\Listeners\SendTherapistActivationMessageListener::handle()` sends via `SendTherapistActivationMessageAction::execute($user)` at `app/Domains/Therapists/Listeners/SendTherapistActivationMessageListener.php:37-53`.
  - Current rate-limit check: none in this path. `SendTherapistActivationMessageAction::execute()` issues the activation URL at `app/Domains/Therapists/Actions/SendTherapistActivationMessageAction.php:34` and sends the WhatsApp at `app/Domains/Therapists/Actions/SendTherapistActivationMessageAction.php:46-51`.
  - Audit actor: success audit writes `actor_user_id = null` through `SendTherapistActivationMessageListener::handle()` at `app/Domains/Therapists/Listeners/SendTherapistActivationMessageListener.php:60-65`.
  - This is a pre-existing background/queued characteristic, not a new Phase 2 exemption in the files changed for patient manual activation.

- UI therapist resend null-actor rate-limit call, not actorless by trigger:
  - UI trigger: `App\Filament\Admin\Pages\Therapist\TherapistDetails::resendActivationLink()` passes `actorUserId: (int) auth()->id()` to `ResendTherapistActivationAction` at `app/Filament/Admin/Pages/Therapist/TherapistDetails.php:1202-1212`.
  - Service call: `App\Domains\Therapists\Actions\ResendTherapistActivationAction::execute()` calls `AccountActivationService::assertActivationSendAllowed($user)` without passing that actor at `app/Domains/Therapists/Actions/ResendTherapistActivationAction.php:46`.
  - Current limiter branch: this hits the null-actor branch at `app/Domains/PatientPortal/Services/AccountActivationService.php:175-190`, using `LEGACY_TARGET_WINDOW_SECONDS = 3600` from `app/Domains/PatientPortal/Services/AccountActivationService.php:39`.

## 2. Legacy constants

- Full-codebase search command used: `rg --hidden -n "MAX_SENDS_PER_HOUR|RATE_LIMIT_WINDOW_SECONDS" --glob '!.git/**' .`
- Remaining references:
  - `docs/najdi/audits/manual-activation-flow-recon-2026-08-15.md:96`
  - `docs/najdi/audits/manual-activation-flow-recon-2026-08-15.md:97`
  - `docs/najdi/audits/manual-activation-flow-recon-2026-08-15.md:120`
  - `docs/najdi/audits/manual-activation-flow-recon-2026-08-15.md:199`
  - `docs/[04] Main/TheraLink-Project-Flows.md:1709`
  - `docs/[04] Main/TheraLink-Patient-Account-and-Portal-Architecture.md:866`
  - `docs/[04] Main/TheraLink-Patient-Account-and-Portal-Architecture.md:958`
  - `docs/[04] Main/TheraLink-Patient-Account-and-Portal-Architecture.md:1663`
- Current PHP definitions: neither `MAX_SENDS_PER_HOUR` nor `RATE_LIMIT_WINDOW_SECONDS` is defined in `AccountActivationService`; current constants are `SENDER_WINDOW_SECONDS = 3600`, `LEGACY_TARGET_WINDOW_SECONDS = 3600`, and `TARGET_WINDOW_SECONDS = 900` at `app/Domains/PatientPortal/Services/AccountActivationService.php:37-41`.
- The old constant names did not move; they were removed from PHP and remain only in documentation references. Before Phase 2 they were defined in `AccountActivationService` at `HEAD:app/Domains/PatientPortal/Services/AccountActivationService.php:29-33`.
- The scheduled patient resend path now uses the new per-sender/per-patient fixed-window limits because `ResendDuePatientActivationLinksAction::resendIfDue()` passes `(int) $patient->therapist_id` at `app/Domains/PatientPortal/Actions/ResendDuePatientActivationLinksAction.php:78-83`, and `SendPatientActivationAction::execute()` passes that actor to `AccountActivationService::assertActivationSendAllowed()` at `app/Domains/PatientPortal/Actions/SendPatientActivationAction.php:45-47`.
- The old 1/hour behavior still exists under the renamed `LEGACY_TARGET_WINDOW_SECONDS = 3600` null-actor branch, enforced by `AccountActivationService::assertActivationSendAllowed()` at `app/Domains/PatientPortal/Services/AccountActivationService.php:175-190`. The confirmed current caller is `ResendTherapistActivationAction::execute()` at `app/Domains/Therapists/Actions/ResendTherapistActivationAction.php:46`; the queued therapist account-created path bypasses the rate-limit service entirely.
- Documentation of the design decision: no code comment, recon note, or commit message found documenting a deliberate decision to keep a null-actor 1/hour branch. The closest code signal is the name `LEGACY_TARGET_WINDOW_SECONDS` at `app/Domains/PatientPortal/Services/AccountActivationService.php:39`, but it does not state rationale. Based on the evidence above, the scheduled patient resend concern is resolved in current code; the remaining therapist null-actor/bypass behavior appears undocumented.
