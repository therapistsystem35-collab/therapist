# Patient Profile — Send Activation Link Action Recon (Phase 1)

**Date:** 2026-08-19  
**Scope:** Physio panel Patient Profile (`physio-dashboard/patients/profile`) — expose manual portal activation send  
**Status:** Read-only recon — **STOP GATE** (await explicit Phase 2 approval from Najdi)

---

## Executive summary

The Physio Patient Profile page **already has a resend path** in the ⋮ overflow menu, but **no first-send action**. That is the core gap.

| What exists today | What's missing |
|---|---|
| ⋮ **Resend activation link** — visible only when `canResendPortalActivation` (pending unconsumed token + phone) | **Send activation link** — for patients who have never received a link (no pending token) |
| Backend send flow fully wired via `ManagesPatientPortalActivation::sendActivationLink()` → `PatientPortalService::sendActivationLink()` → `SendPatientActivationAction` | Header action exposing first-send from the profile page |
| Admin `PatientDetail` renders inline B2 section (`patient-portal-activation-section`) with first-send button | Physio profile deliberately omits that section (confirmed by tests) |

**Root cause:** Visibility gating uses `User::canReceiveActivationResend()`, which requires an existing pending activation token. Fresh patients with a phone but no prior send never qualify for the menu item.

**Recommendation:** Add a **Send activation link** header/overflow action for first-send eligibility, reuse existing `sendActivationLink()` (not a parallel mechanism), gate with a new computed property derived from `PatientPortalActivationService::buildContext()`, and wrap in `<x-confirm-modal>` (Physio pattern — not Filament `requiresConfirmation()`).

---

## 1. Patient Profile page — structure and header actions

### Files

| Role | Path |
|------|------|
| Livewire page class | `app/Filament/Physio/Patients/Pages/PatientProfile.php` |
| Blade view | `resources/views/filament/physio/patients/profile.blade.php` |
| Route | Filament auto-discovery — slug `patients/profile` → `/physio-dashboard/patients/profile?patient_id={encrypted}` |
| Panel registration | `app/Providers/Filament/PhysioPanelProvider.php` (discoverPages for `Filament/Physio/Patients/Pages`) |

**Important:** This page does **not** use Filament `getHeaderActions()`. Header actions are custom Blade + Alpine, not Filament `Action` objects.

### Traits powering portal activation

```26:34:app/Filament/Physio/Patients/Pages/PatientProfile.php
class PatientProfile extends Page
{
    use AuthorizesPhysioPatientAccess;
    use BuildsPhysioPatientBreadcrumbs;
    use DecryptsRouteIds;
    use ManagesPatientAppointmentBooking;
    use ManagesPatientCasesList;
    use ManagesPatientPortalActivation;
    use NotifiesWithFilament;
```

Patient resolution and authorization for sends:

```90:98:app/Filament/Physio/Patients/Pages/PatientProfile.php
    protected function resolvePatientForPortalActivation(): ?Patient
    {
        return $this->patient;
    }

    protected function authorizePortalActivationSend(Patient $patient): void
    {
        $this->authorize('update', $patient);
    }
```

### Current header action bar

Defined in Blade (lines 147–188), not a PHP actions array:

| UI control | Location | Trigger | Backend |
|------------|----------|---------|---------|
| **Schedule** | Primary button L148–150 | Alpine `openBookingModal()` → `$wire.openBookingPanel()` | `ManagesPatientAppointmentBooking::openBookingPanel()` |
| **Appointment chain** | ⋮ dropdown L171–173 | Navigation link | — |
| **Export record** | ⋮ dropdown L174–176 | Alpine `openExportModal()` | Export modal partial |
| **Resend activation link** | ⋮ dropdown L177–180 | `$wire.resendActivationLinkFromMenu()` | `ManagesPatientPortalActivation::resendActivationLinkFromMenu()` |
| **Remove from list** | ⋮ dropdown L183–185 | Alpine delete modal → `$wire.deletePatient('DELETE')` | `UnlinkPatientFromTherapistAction` |

```177:180:resources/views/filament/physio/patients/profile.blade.php
                            @if ($this->canResendPortalActivation)
                            <button type="button" class="pp-dropdown-item" x-on:click="open = false; $wire.resendActivationLinkFromMenu()">
                                <x-physio.icon name="send" class="pp-icon pp-icon--sm" aria-hidden="true" /> Resend activation link
                            </button>
                            @endif
```

**Neither a primary header button nor a first-send menu item exists today.**

---

## 2. Existing activation send/resend actions — full map

### Shared trait (Admin + Physio)

`app/Filament/Concerns/ManagesPatientPortalActivation.php`

| Method | Lines | Purpose |
|--------|-------|---------|
| `sendActivationLink()` | 32–78 | **First send** — uses `$this->activationSendPhone`, shows success/rate-limit toasts |
| `resendActivationLinkFromMenu()` | 80–140 | **Resend** — resolves phone from `portalActivationContext` or `activationSendPhone` |
| `getCanResendPortalActivationProperty()` | 198–211 | Resend menu visibility gate |
| `getPortalActivationContextProperty()` | 165–174 | Delegates to `PatientPortalService::activationContext()` |

Both methods delegate to the same service call:

```49:54:app/Filament/Concerns/ManagesPatientPortalActivation.php
            $sent = $this->patientPortalService->sendActivationLink(
                (int) $patient->id,
                trim($this->activationSendPhone),
                (int) auth()->id(),
            );
```

### Domain send chain (reuse this — do not duplicate)

```
ManagesPatientPortalActivation::sendActivationLink()
  └─ PatientPortalService::sendActivationLink()          [app/Domains/PatientPortal/Services/PatientPortalService.php:122-142]
       └─ SendPatientActivationAction::execute()          [app/Domains/PatientPortal/Actions/SendPatientActivationAction.php:28-61]
            ├─ AccountActivationService::assertActivationSendAllowed($targetUser, $actorUserId)
            ├─ AccountActivationService::markPortalEnabled()
            └─ PatientPortalAccountCreated event
                 └─ SendActivationMessageListener::handle() [app/Domains/PatientPortal/Listeners/SendActivationMessageListener.php:24-43]
                      ├─ AccountActivationService::issueActivationUrl()
                      ├─ SendPatientActivationMessageAction::execute()
                      │    └─ NotificationDispatcher::sendActivationMessage()
                      └─ AuditLogService::log('patient.portal_activation_sent', ...)
```

Resend audit (when prior send existed) is written in the action, not the listener:

```53:60:app/Domains/PatientPortal/Actions/SendPatientActivationAction.php
        if ($hadPriorSend) {
            $this->auditLogService->log(
                'patient.portal_activation_resent',
                $patient,
                $data->actorUserId,
                [],
                ['patient_id' => $data->patientId, 'actor_user_id' => $data->actorUserId],
            );
        }
```

### Where activation is invoked today

| Entry point | Panel | First send? | File |
|-------------|-------|-------------|------|
| Inline B2 section `wire:click="sendActivationLink"` | Admin | Yes | `resources/views/filament/shared/patient-portal-activation-section.blade.php:73-81` included from `resources/views/filament/admin/pages/patient-detail.blade.php` |
| ⋮ **Resend activation link** | Physio | Resend only | `resources/views/filament/physio/patients/profile.blade.php:177-180` |
| Phone save handoff `maybeDispatchHandoffActivation()` | Physio Subjective Info | First send (guardian-linked patients only) | `app/Filament/Physio/Patients/Concerns/ManagesPatientSubjectiveSections.php:666-693` |
| Scheduled hourly job | System | Resend | `app/Domains/PatientPortal/Jobs/ResendDuePatientActivationLinksJob.php` |
| Admin therapist resend | Admin | Therapist (separate flow) | `ResendTherapistActivationAction` via `TherapistDetails::resendActivationLink()` |

**No class named `PortalInvitation` or `SendActivationLink` exists** — send is a trait method, not a standalone Action class.

### Physio profile intentionally omits B2 inline section

Test assertion:

```260:267:tests/Feature/Domains/PatientPortal/PatientActivationConfirmTest.php
    it('does not render inline activation section on physio profile', function (): void {
        ...
            ->assertDontSee('id="patient-portal-activation"');
    });
```

When portal is pending, only the resend menu label appears (not first-send):

```584:600:tests/Feature/Domains/PatientPortal/ActivationScaffoldingTest.php
    it('does not show inline activation controls on therapist profile when portal is not yet active', function (): void {
        ...
            ->assertDontSee('Send activation link')
            ->assertSee('Resend activation link')
```

---

## 3. Eligibility conditions

### Resend gate (current — ⋮ menu)

```198:211:app/Filament/Concerns/ManagesPatientPortalActivation.php
    public function getCanResendPortalActivationProperty(): bool
    {
        ...
        return trim((string) ($targetUser->phone ?? '')) !== ''
            && $targetUser->canReceiveActivationResend();
    }
```

```198:205:app/Domains/Users/Models/User.php
    public function canReceiveActivationResend(): bool
    {
        if ($this->hasClaimedAccount()) {
            return false;
        }

        return $this->hasPendingActivationToken();
    }
```

**Requires:** non-empty phone on activation target + unconsumed pending token + account not claimed.

### First-send context (`PatientPortalActivationService::buildContext`)

`app/Domains/PatientPortal/Services/PatientPortalActivationService.php:21-93`

| Condition | `showSection` | Notes |
|-----------|---------------|-------|
| No linked user OR activation completed (claimed or consumed token) | `false` | L28-37 |
| Admin-password provisioning (`wasProvisionedWithAdminPassword()`) | `false` | L41-50 — uses login-ready WhatsApp, not activation |
| Normal patient (no guardian link) | `true` | L52-64 — phone from patient user |
| Guardian-linked patient | `true` | L67-92 — may use guardian phone when patient has none |

`hasPriorSend` flag (L63, L88): `hasPendingActivationToken() || lastActivationSentAt !== null`

### Recommended first-send visibility (Phase 2 proposal)

Add computed property e.g. `getCanSendPortalActivationProperty()`:

```
showSection === true
AND NOT activationTargetHasClaimedAccount
AND trim(phone) !== ''   // from portalActivationContext
AND NOT canReceiveActivationResend()   // mutually exclusive with resend menu item
```

**Mutual exclusivity:** Resend requires pending token; first-send targets patients without one. Both should never appear simultaneously under normal state.

**Edge case — expired token:** If a prior send occurred but the 48h token expired (`lastSentAt` set, no pending token), neither menu item appears today. Phase 2 should treat this as **first-send eligible** (call `sendActivationLink()` — action creates a fresh token). Consider extending visibility to:

```
showSection && !claimed && phone !== '' && !canReceiveActivationResend()
```

This naturally covers expired-token patients. **Needs Najdi confirmation** (see Open Questions).

### Patient type / guardian rules

| Scenario | Send target | Phone source |
|----------|-------------|--------------|
| Normal patient with phone | Patient user | `$patientUser->phone` |
| Guardian-linked, patient has phone | Patient user | Patient phone (guardian is not activation proxy unless patient phone blank) |
| Guardian-linked, patient has no phone | Guardian user | `resolveActivationPhoneUser()` → guardian phone; `usesGuardianPhone: true` |

Handoff on Subjective Info save only auto-sends for guardian-linked patients:

```204:211:app/Domains/Patients/Services/PatientIdentityService.php
    public function shouldSendHandoffActivation(User $user): bool
    {
        if ($user->hasClaimedAccount()) {
            return false;
        }

        return $this->userHasGuardianLink($user);
    }
```

Normal patients without guardian **never** get automatic send on phone save — manual send from profile is especially important for them.

### Claimed account guard

Both send and resend check before dispatch:

```43:47:app/Filament/Concerns/ManagesPatientPortalActivation.php
        if ($this->patientPortalService->activationTargetHasClaimedAccount((int) $patient->id)) {
            $this->notifyActivationTargetAlreadyLoggedIn();
            return;
        }
```

Toast: *"This patient has already logged in."*

---

## 4. "Inactive" badge — do not conflate with portal status

### Profile page badge = **case status**, not portal

```44:53:resources/views/filament/physio/patients/partials/patient-info-summary.blade.php
                @if ($patient->is_active)
                    <span class="pp-badge-active">… Active</span>
                @else
                    <span class="pp-badge-inactive">… Inactive</span>
                @endif
```

Computed from open injury cases:

```196:206:app/Domains/Patients/Models/Patient.php
    public function getIsActiveAttribute(): bool
    {
        return $this->injuries()->where('status', 'active')->exists();
    }
```

**"Inactive" on the profile ≠ portal not activated.** Portal status is not shown on the profile page at all.

### Portal status badges (Subjective Info only)

`resources/views/filament/physio/patients/folders/subjective-info.blade.php:161-179`

Uses `PortalAccessBadge` enum: **Portal active**, **Awaiting first login**, **Activation pending**, **Portal not activated**.

Patients list uses `TherapistPortalStatus`: **Active** / **Not activated** (`app/Domains/PatientPortal/Enums/TherapistPortalStatus.php`).

**Phase 2 UI refresh note:** Profile has no portal badge to refresh after send. Subjective Info page does. Consider whether to add a subtle portal-status chip to the profile header, or accept that therapists see success toast only. **Open question for Najdi.**

---

## 5. AccountActivationService — send mechanics

**Path:** `app/Domains/PatientPortal/Services/AccountActivationService.php`  
**Interface:** `app/Domains/PatientPortal/Interface/Services/IAccountActivationService.php`

This service handles token lifecycle, phone routing, and rate limiting. It does **not** send WhatsApp directly.

### Key methods for this task

| Method | Lines | Role |
|--------|-------|------|
| `issueActivationUrl(User $patientUser): string` | 114 | Creates/refreshes token, returns signed activation URL |
| `assertActivationSendAllowed(User $targetUser, ?int $actorUserId = null): void` | 175–209 | Rate limit enforcement — throws `ActivationRateLimitException` |
| `resolveActivationTargetUser(User $patientUser): User` | 51 | Guardian proxy resolution |
| `resolveActivationPhoneUser(User $patientUser): ?User` | 82 | Phone destination user |
| `recordActivationPhone(User, string $phone): User` | 156 | Persists phone before send |
| `markPortalEnabled(User $patientUser): void` | 246 | Sets `portal_enabled_at` |
| `hadPriorActivationSend(User $patientUser): bool` | 253 | Distinguishes first send vs resend audit |

### Rate limit constants

```30:45:app/Domains/PatientPortal/Services/AccountActivationService.php
    public const string SENDER_RATE_LIMIT_MESSAGE = 'You have sent the maximum number of activation links for this hour. Please wait before sending more.';
    public const string PATIENT_RATE_LIMIT_MESSAGE = 'This patient has received the maximum number of activation links for now. Please wait before sending another.';
    private const int SENDER_WINDOW_SECONDS = 3600;
    private const int TARGET_WINDOW_SECONDS = 900;
    private const int EXPIRY_HOURS = 48;
```

Admin-configurable thresholds (defaults 30/hour sender, 3/15min patient):

- `app/Domains/Settings/Support/AdminSettingDefaults.php:23-24`
- `database/migrations/2026_08_15_000001_add_activation_send_limits_to_admin_settings_table.php`

### Rate limit enforcement (lines 175–209)

When `$actorUserId > 0` (therapist-initiated sends pass `(int) auth()->id()`):

| Limit | Cache key | Window | Threshold |
|-------|-----------|--------|-----------|
| Per sender | `portal-activation-sender:{actorUserId}:{windowStart}` | 3600s | `> activation_sends_per_therapist_per_hour` (default 30) |
| Per patient/target | `portal-activation:{targetUser.id}:{windowStart}` | 900s | `> activation_sends_per_patient_per_15min` (default 3) |

Exception types: `ActivationRateLimitException::sender()` / `::patient()`  
(`app/Domains/Automation/Exceptions/ActivationRateLimitException.php`)

UI surfaces these via `notifyActivationRateLimitExceeded()` in the trait (L151–163).

### Therapist-initiated **patient** sends — rate limits ARE enforced

Physio/admin patient sends pass `auth()->id()` as `actorUserId` → dual 30/3 limits apply. **No bypass on this path.**

### Known rate-limit gaps (separate follow-up — do NOT fix in this task)

| Flow | Gap |
|------|-----|
| Therapist auto-create listener | `SendTherapistActivationMessageListener` — no `assertActivationSendAllowed()` call |
| Admin therapist resend | `ResendTherapistActivationAction` L46 — calls `assertActivationSendAllowed($user)` **without** `$data->actorUserId` → legacy 1/hour per target only |
| Delivery failure rollback | `releaseActivationSendSlot()` clears target keys only, not sender key |

Documented in `docs/najdi/audits/whatsapp-full-flow-audit.md` and `docs/najdi/audits/actorless-rate-limit-followup-2026-08-15.md`.

---

## 6. Audit logging pattern

All writes go through `IAuditLogService::log()` — never inline `AuditLog::create()`.

| Action name | Written from | When | `new_values` |
|-------------|--------------|------|--------------|
| `patient.portal_activation_sent` | `SendActivationMessageListener.php:36-42` | First send (after WhatsApp dispatch) | `patient_id`, `actor_user_id` |
| `patient.portal_activation_resent` | `SendPatientActivationAction.php:53-60` | Resend when `hadPriorActivationSend()` | `patient_id`, `actor_user_id` |

**Phase 2:** No new audit action name needed — reusing `sendActivationLink()` automatically follows this pattern. Do not add inline audit calls in the Filament page.

**Known nuance:** First-send audit is in the listener triggered by the event; resend audit is in the action before the event. Actor ID propagates via `PatientPortalAccountCreated` event's `$actorUserId`.

Activity labels: `app/Domains/System_Loggings/Support/ActivityLabels.php:48` (`patient.portal_activation_sent`).

---

## 7. Confirmation modal pattern (Physio)

**Finding:** Zero `requiresConfirmation()` usage under `app/`. Physio uses Pattern A modals per `.cursor/rules/theralink-form-modal-pattern.mdc`.

**Component:** `resources/views/components/confirm-modal.blade.php`

**Reference implementation on same page:** `resources/views/filament/physio/patients/partials/delete-patient-confirm-modal.blade.php`

**Current activation sends have no confirmation** — neither Admin B2 section nor Physio resend menu. Phase 2 should add confirmation for WhatsApp quota protection.

**Recommended pattern:**

1. Add Alpine state `activationConfirmModalOpen` / `activationConfirmSubmitting` to profile root `x-data` (L28–99).
2. Add partial e.g. `activation-link-confirm-modal.blade.php` using `<x-confirm-modal>`.
3. Menu/button opens modal; confirm calls `$wire.sendActivationLink()` (first send) or keep separate confirm for resend.
4. Subtitle should mention WhatsApp delivery and 48h link expiry.

---

## 8. Twilio template — critical distinction

### Two separate template config keys

| Config key | Env var | Consumer | URL in `{{1}}` |
|------------|---------|----------|----------------|
| `services.twilio.whatsapp_activation_template` | `TWILIO_WHATSAPP_ACTIVATION_TEMPLATE_SID` | `NotificationDispatcher::sendActivationMessage()` via `ActivationWhatsAppVariables::activationTemplateSid()` | **Activation URL** (signed token link) |
| `services.twilio.whatsapp_login_ready_template` | `TWILIO_WHATSAPP_LOGIN_READY_TEMPLATE_SID` | `SendLoginReadyMessageAction` | **`/login`** (admin-password provisioning) |

Activation send path:

```42:48:app/Domains/Automation/Services/NotificationDispatcher.php
            $this->messageChannel->send(new MessageData(
                to: $phone,
                body: $body,
                variables: ActivationWhatsAppVariables::fromActivationUrl($activationUrl),
                contentSid: ActivationWhatsAppVariables::activationTemplateSid(),
            ));
```

Login-ready path:

```33:38:app/Core/Auth/Actions/SendLoginReadyMessageAction.php
            $this->messageChannel->send(new MessageData(
                ...
                variables: ['1' => $loginUrl],
                contentSid: (string) config('services.twilio.whatsapp_login_ready_template'),
            ));
```

### Local `.env` state (observed 2026-08-19)

| Env var | Present? | Value |
|---------|----------|-------|
| `TWILIO_WHATSAPP_LOGIN_READY_TEMPLATE_SID` | Yes | `HX8a942f96c36ed177b2fcaaa541b084c0` (`theralink_login_ready_v2`) |
| `TWILIO_WHATSAPP_ACTIVATION_TEMPLATE_SID` | **No** | — (activation sends would get empty SID at runtime) |

Cross-reference: `docs/najdi/audits/whatsapp-template-sid-audit.md` (same date).

### Najdi's instruction to "connect to `TWILIO_WHATSAPP_LOGIN_READY_TEMPLATE_SID`"

**This template is NOT wired to the activation send path today.** Connecting the profile action to `AccountActivationService` / `NotificationDispatcher` will use `TWILIO_WHATSAPP_ACTIVATION_TEMPLATE_SID`, not login-ready.

**Options for Najdi to decide before Phase 2:**

1. **Recommended:** Set `TWILIO_WHATSAPP_ACTIVATION_TEMPLATE_SID` to the correct Twilio activation template SID (may or may not be the same physical template as login-ready — dashboard shows `theralink_login_ready_v2` vs unverified `theralink_user_activation`).
2. **Reuse login-ready SID for activation:** Add `TWILIO_WHATSAPP_ACTIVATION_TEMPLATE_SID=HX8a942f96c36ed177b2fcaaa541b084c0` in `.env` only — no code change if template body accepts an activation URL in `{{1}}`. **Risk:** template copy may say "log in" rather than "activate account."
3. **Code change to point activation at login-ready config:** Would violate separation of concerns and mix admin-password vs token flows — **not recommended** without explicit architecture decision.

**Phase 2 env-only step (if Najdi approves option 2):** Add missing `TWILIO_WHATSAPP_ACTIVATION_TEMPLATE_SID=HX8a942f96c36ed177b2fcaaa541b084c0` — no PHP changes needed for template wiring.

---

## 9. Phase 2 implementation sketch (pending approval)

### Scope

1. **New computed property** `getCanSendPortalActivationProperty()` on `ManagesPatientPortalActivation` (or PatientProfile if page-specific).
2. **Profile header/overflow UI:**
   - **Option A (recommended):** Add **Send activation link** to ⋮ menu when `canSendPortalActivation`; keep **Resend** when `canResendPortalActivation`.
   - **Option B:** Promote **Send activation link** to primary header button next to Schedule (higher visibility, more clutter).
3. **Confirmation modal** before any WhatsApp send from profile (first send and optionally resend).
4. **Wire to existing** `sendActivationLink()` — phone pre-filled via `syncActivationSendPhoneFromPatient()` (already called in `mount()` L87).
5. **Rate-limit UX:** Already handled by trait — verify toast titles/bodies remain clear.
6. **Env:** Add `TWILIO_WHATSAPP_ACTIVATION_TEMPLATE_SID` if Najdi confirms template SID (see §8).
7. **Tests:** Extend `PatientActivationConfirmTest` / `PatientActivationResendTest`:
   - First-send menu visible for eligible patient (phone, no token, not claimed)
   - Hidden when claimed / admin-password / no phone
   - Successful send → mock `INotificationDispatcher`, assert `patient.portal_activation_sent` audit
   - Rate-limited send → correct notification, no false-positive audit
   - Resend vs send mutual exclusivity
8. **Run full Pest suite twice** in Docker `app` container; report pass/fail/skip counts.

### Out of scope (per task rules)

- Changing 48h expiry, guardian logic, therapist-linking acceptance
- Fixing therapist rate-limit bypass gaps
- Adding inline B2 section to Physio profile (unless Najdi prefers that over menu action)
- Commits / pushes

---

## 10. Existing test inventory

| File | Relevance |
|------|-----------|
| `tests/Feature/Domains/PatientPortal/PatientActivationResendTest.php` | Physio ⋮ resend menu — mock dispatcher, claimed guard, menu render |
| `tests/Feature/Domains/PatientPortal/PatientActivationConfirmTest.php` | B2 context, admin send, physio profile lacks inline section, overflow resend |
| `tests/Feature/Domains/PatientPortal/ActivationScaffoldingTest.php` | End-to-end, rate limits, profile resend-only assertion L584-600 |
| `tests/Feature/Domains/PatientPortal/PatientActivationRateLimitTest.php` | 30/3 limits, Livewire inline error |
| `tests/Feature/Domains/PatientPortal/PatientActivationLinkTest.php` | Manual send WhatsApp, token lifecycle |
| `tests/Feature/Domains/Patients/PatientCreationActivationMessageTest.php` | No auto-send at creation (manual-only design) |

No dedicated `AccountActivationServiceTest.php` — service tested via integration tests.

---

## 11. Open questions for Najdi (Phase 2 blockers)

1. **Template SID:** Should Phase 2 set `TWILIO_WHATSAPP_ACTIVATION_TEMPLATE_SID=HX8a942f96c36ed177b2fcaaa541b084c0` (reuse login-ready template for activation URLs), or is there a separate approved activation template SID?
2. **Action placement:** ⋮ menu only (Option A) vs primary header button next to Schedule (Option B)?
3. **Expired token patients:** Confirm that patients with `lastSentAt` but no pending token should see **Send activation link** (not hidden entirely).
4. **Confirmation on resend:** Add confirm modal to existing resend path too, or only first-send?
5. **Portal status on profile:** Add a portal badge to the profile header after send, or rely on toast + Subjective Info badge?
6. **Guardian phone-only patients:** First-send from profile uses guardian phone automatically (via existing `portalActivationContext.phone`) — confirm no extra UI needed to display/edit phone before send.

---

## Stop gate

**Phase 1 complete. No code, config, migration, or env changes were made.**

Await Najdi's review of this document and explicit Phase 2 approval before implementation.
