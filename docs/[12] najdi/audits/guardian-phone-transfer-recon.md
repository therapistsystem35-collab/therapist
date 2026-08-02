# Guardian Access Transfer — Phone Save, Confirmation & Session Invalidation Recon

Date: 2026-07-21  
Mode: Phase 1 read-only — no application files edited, no tests run.  
Scope: Patient-panel “Guardian access” panel, phone field save path, activation lifecycle, session revocation patterns.

---

## 0. Executive summary

| Area | Current state | Gap vs required behavior |
|------|---------------|---------------------------|
| **Patient Profile “Save changes”** | Saves phone immediately via `UpdateSharedPatientIdentityAction`; no confirmation | Missing confirm-before-persist modal when guardian adds/changes managed-profile phone |
| **“End my access to this profile”** | Has `<x-confirm-modal>` + phone re-entry; runs `EndGuardianPortalAccessAction` | Partially meets confirm requirement, but **separate** from Save path; copy differs from spec |
| **Physio Patient Profile** | Therapist phone handoff has confirm modal; **no** guardian-access panel | Out of scope for guardian self-transfer; useful as UI/pattern reference only |
| **Activation on transfer** | `EndGuardianPortalAccessAction` → `SendPatientActivationAction` → WhatsApp | **Not** triggered by guardian `saveProfile()` phone-only save |
| **Old-number lockout** | Phone lives on child `users` row; guardian logs in as separate `users` row | Guardian phone never authenticated “as” child account; lockout = end `guardian_patients` access + kill guardian sessions |
| **Session invalidation on activation** | `RevokeUserSessionsAction` exists; **not** called on activation or guardian transfer | Guardian sessions survive transfer and child activation |
| **`logoutOtherDevices()`** | **Not used anywhere** in codebase | Unsuitable anyway — requires current password; cross-account transfer needs `RevokeUserSessionsAction` |

**Primary assumption to approve before Phase 2:** The feature applies to the **patient-facing** Profile page (`app/Filament/Patient/Pages/Profile.php`) when a guardian edits a **managed child profile** (`isEditingAsGuardian === true`). The physio-facing profile has therapist handoff confirmation but no guardian self-removal UI.

---

## 1. UI components — exact locations

### 1.1 Patient panel (guardian self-transfer) — **in scope**

| Piece | Path |
|-------|------|
| Livewire page | `app/Filament/Patient/Pages/Profile.php` |
| Blade view | `resources/views/filament/patient/pages/profile.blade.php` |
| Scoped CSS | `public/css/filament/Patient/Pages/profile.css` |
| Feature tests | `tests/Feature/Filament/Patient/PatientProfilePageTest.php` |
| Guardian lifecycle tests | `tests/Feature/Domains/Patients/PhaseEGuardianLifecycleTest.php` (standalone guardian removal describe-block) |

**Guardian access panel** (bottom danger zone) renders when `$isGuardian && $this->currentGuardianLink` (`profile.blade.php:410–431`):

- Copy instructs guardian to enter patient phone in the identity form above.
- **“End my access to this profile”** opens confirm modal (`x-on:click` → `openRemoveGuardianModal()`).
- Button disabled until `canEndGuardianAccess` — valid Lebanon E.164 in `$this->phone` (`Profile.php:198–207`).

**Identity form “Save changes”** (`profile.blade.php:104–271`):

- `wire:submit.prevent="saveProfile"`.
- Phone input uses `data-lebanon-phone` + `data-wire-model="phone"` (not plain `wire:model`; synced via page JS).
- Phone labeled optional when `$isGuardian`.

**Existing confirm modal** for end-access (`profile.blade.php:435–484`):

- Component: `<x-confirm-modal>` (`resources/views/components/confirm-modal.blade.php`).
- Alpine: `@entangle('showRemoveGuardianModal')`, `removeGuardianSubmitting` lock.
- Requires **re-typing** patient phone in `endGuardianConfirmPhone` before confirm.
- Livewire methods: `openRemoveGuardianModal`, `cancelRemoveGuardianAccess`, `confirmRemoveGuardianAccess`.

There is **no** physio-style handoff confirm on `saveProfile`.

### 1.2 Physio patient profile — **reference only (not guardian self-transfer)**

| Piece | Path |
|-------|------|
| Livewire page | `app/Filament/Physio/Patients/Pages/PatientProfile.php` |
| Handoff modal partial | `resources/views/filament/physio/patients/partials/guardian-handoff-confirm-modal.blade.php` |
| Tests | `tests/Feature/Domains/Patients/PhaseEGuardianLifecycleTest.php` (therapist handoff describe-block) |

Therapist adding a phone to a guardian-managed child (blank → filled) intercepts `savePortalIdentity()` and shows `showGuardianHandoffConfirmModal` before persist. **Guardian relationship is kept**; only portal login routing changes until child claims.

No “Guardian access” / “End my access” panel exists on the physio profile.

### 1.3 Admin patient detail

Admin can remove guardian relationships via `PatientDetail` (`RemoveGuardianRelationshipAction`) — separate admin workflow, not guardian phone transfer.

---

## 2. Save-path trace

### 2.1 Patient Profile — `saveProfile()` (identity form)

```
profile.blade.php form submit
  → Profile::saveProfile()                          [app/Filament/Patient/Pages/Profile.php:286–345]
    → PhoneE164Normalizer on $this->phone
    → validate(profileValidationRules + patientPortalContactRules)
    → buildChangedIdentityData()                    [only changed fields]
    → UpdateSharedPatientIdentityAction::execute()  [app/Domains/Patients/Actions/UpdateSharedPatientIdentityAction.php]
      → PatientIdentityService::updateSharedIdentity [app/Domains/Patients/Services/PatientIdentityService.php:44–127]
        → assertActorAuthorized (guardian OK via patientActorAuthorized)
        → assertPhoneUnique (userByNormalizedPhone dedup — no duplicate users row)
        → users row update + audit patient.identity_field_updated per field
    → refreshIdentityFormFromDb()
    → Filament success toast "Profile updated successfully."
```

**Observations:**

- **No confirmation gate** for phone (or any field) when guardian edits managed profile.
- **No activation dispatch** on phone save.
- **No `guardian_patients` deletion** on phone save.
- Guardian authorization: `PatientIdentityService::patientActorAuthorized()` allows actor when `guardian_patients.guardian_user_id = actor` and `patients.user_id = target user` (`PatientIdentityService.php:263–274`).

**Test evidence:** `PatientProfilePageTest` allows guardian to save child identity and to save without phone (`phone: '+961'` rejected by validation, `phone: null` OK). No test covers guardian adding a **complete** phone via `saveProfile`.

### 2.2 Patient Profile — “End my access” path

```
"End my access" button
  → Profile::openRemoveGuardianModal()               [Profile.php:209–217]
  → confirm modal + endGuardianConfirmPhone re-entry
  → Profile::confirmRemoveGuardianAccess()           [Profile.php:225–273]
    → validates endGuardianConfirmPhone matches $this->phone
    → EndGuardianPortalAccessAction::execute()       [app/Domains/Patients/Actions/EndGuardianPortalAccessAction.php]
```

**`EndGuardianPortalAccessAction` sequence:**

1. Authorize: actor is patient role + owns `guardian_patients` row.
2. `validateActivationPhone($patientPhone)`.
3. **DB transaction:**
   - If patient `users.phone` ≠ submitted phone → `UpdateSharedPatientIdentityAction` (phone only).
   - Audit `patient.guardian_portal_access_ended_by_guardian` on **Patient** entity (not User).
   - **Delete** `guardian_patients` row.
4. Post-commit: if activation was previously on guardian (`patientUser.phone` was blank before), delete unconsumed `account_activation_tokens` for **guardian** `user_id`.
5. If `PatientPortalActivationService::hasCompletedActivation()` → return (no send).
6. Else `SendPatientActivationAction` → WhatsApp (rate-limit swallowed if exceeded).

**This path does NOT call `RevokeUserSessionsAction`.**

### 2.3 Physio — therapist phone handoff (parallel pattern)

```
PatientProfile::savePortalIdentity()
  → executePortalIdentitySave(skipHandoffConfirm: false)
    → if IPatientIdentityService::requiresGuardianHandoffConfirmation($user, $phone)
         → showGuardianHandoffConfirmModal = true; return (no write)
    → UpdateSharedPatientIdentityAction
    → maybeDispatchHandoffActivation → SendPatientActivationAction
```

`requiresGuardianHandoffConfirmation`: unclaimed account + blank phone + guardian link + non-empty submitted phone (`PatientIdentityService.php:155–170`).

**Difference from guardian self-transfer:** therapist handoff **keeps** guardian link; `EndGuardianPortalAccessAction` **removes** it immediately.

### 2.4 Shared identity / phone dedup

| Concern | Handler |
|---------|---------|
| Phone uniqueness | `PatientIdentityService::assertPhoneUnique()` → `IPatientSearchService::userByNormalizedPhone()` — rejects if another `users.id` holds same normalized phone |
| Guardian user creation dedup | `GuardianService::resolveOrCreateGuardian()` — reuses existing user by phone, does not create duplicate row |
| Activation phone record | `AccountActivationService::recordActivationPhone()` — writes phone to patient or guardian destination user |
| Audit on identity field change | `patient.identity_field_updated` via `IAuditLogService` (not inline `AuditLog::create`) |

Phone dedup is **per `users` row**, not “reuse row on transfer.” Transfer assigns phone to **child’s** `users` row; conflict if another account already owns that number.

### 2.5 Activation pipeline (after transfer confirm)

```
SendPatientActivationAction::execute()
  → recordActivationPhone()
  → resolveActivationTargetUser()     [patient row if phone set; else guardian]
  → assertActivationSendAllowed()     [Redis key portal-activation:{targetUser.id}, 1/hour]
  → markPortalEnabled()
  → PatientPortalAccountCreated::dispatch()
    → SendActivationMessageListener
      → AccountActivationService::issueActivationUrl()   [48h token on target user]
      → SendPatientActivationMessageAction → NotificationDispatcher → WhatsApp
      → audit patient.portal_activation_sent
```

Token consumption / password set:

```
POST /activate/{token}
  → ActivateAccountController::store()
  → ActivateAccountAction::execute()
  → AccountActivationService::activateAccountWithPassword()
      [password write + token consumed_at stamp; account_claimed_at still null]
  → redirect /login
```

First **login** after activation:

```
LoginResponse::claimPortalAccountOnFirstLogin()     [app/Core/Auth/Responses/LoginResponse.php:148–195]
  → UPDATE users SET account_claimed_at = now() WHERE id = user AND account_claimed_at IS NULL
  → patient-only side effects:
      → audit patient.account_claimed, patient.portal_activated
      → endGuardianAccessOnChildClaim() — delete remaining guardian_patients + audit patient.guardian_access_ended_on_claim
      → promoteNotApplicableReportsAccessForPortalViewer()
```

**Hook points for `account_claimed_at` / token finalization:**

| Event | Location | Notes |
|-------|----------|-------|
| Token consumed | `AccountActivationService::activateAccountWithPassword()` line 239 | Password set; `account_claimed_at` **not** set here |
| Account claimed | `LoginResponse::claimPortalAccountOnFirstLogin()` | First successful login for any role |
| Guardian link cleanup on claim | `LoginResponse::endGuardianAccessOnChildClaim()` | Redundant if `EndGuardianPortalAccessAction` already deleted link |

---

## 3. Session invalidation — existing patterns

### 3.1 `RevokeUserSessionsAction` (canonical pattern)

**File:** `app/Core/Auth/Actions/RevokeUserSessionsAction.php`

- Deletes rows from PostgreSQL `sessions` where `user_id` matches.
- Clears `device_fingerprints.session_id` for removed sessions.
- Optional `rotateRememberToken: true`.
- Returns count of deleted session rows.

**Call sites:**

| Trigger | File |
|---------|------|
| Password reset (self-serve) | `app/Core/Auth/Services/ResetUserPassword.php` |
| Admin password reset | `app/Core/Auth/Actions/AdminResetUserPasswordAction.php` |
| Patient deactivation | `app/Domains/Patients/Services/PatientService.php:368–374` |
| Therapist deactivation | `app/Domains/Therapists/Services/TherapistService.php` |
| Logout (all sessions) | `app/Providers/AppServiceProvider.php:295–304` (Logout event listener) |

**Not called from:** `EndGuardianPortalAccessAction`, `ActivateAccountAction`, `AccountActivationService::activateAccountWithPassword()`, `LoginResponse`.

### 3.2 `PasswordResetSubmitGuard`

**File:** `app/Core/Auth/Support/PasswordResetSubmitGuard.php`  
Rate-limits reset **submit** (5 / 15 min per email+IP). Unrelated to session kill; documented in Project Flows §1 / §15. Session kill on reset is in `ResetUserPassword`, not the guard.

### 3.3 `Auth::logoutOtherDevices()`

**Not used anywhere** under `app/`. Requires knowing the current password — poor fit for token-based activation or guardian→patient transfer. **Recommend `RevokeUserSessionsAction` instead.**

### 3.4 Per-request session invalidate (middleware)

Several middleware paths call `$request->session()->invalidate()` on auth failure (inactive user, wrong role, soft-deleted user):

- `EnsureUserIsPatient.php:37`
- `FilamentRedirectToLogin.php`
- `LoginResponse.php` (failed role routing)

These only affect **the current request’s** session cookie, not all sessions for a user.

### 3.5 Session store configuration

| Environment | `SESSION_DRIVER` | Source |
|-------------|------------------|--------|
| Production Docker | `redis` | `docker-compose.local.yml` |
| Tests (default) | `array` | `tests/Pest.php`, `phpunit.xml` |
| Session revocation tests | `database` (explicit override) | `PasswordResetTest.php:382`, `AdminDeactivateAccountSessionRevocationTest.php` |

**Important tension:** `RevokeUserSessionsAction` operates on the **`sessions` PostgreSQL table** (`database/migrations/2026_05_04_131500_create_sessions_table.php`). With `SESSION_DRIVER=redis`, live session payloads live in Redis keys, **not** necessarily in that table. Tests that prove revocation work force `database` driver and insert synthetic rows.

**Phase 4 must confirm:** either production also persists session IDs to `sessions.user_id` (currently no custom handler found), or revocation logic must be extended to invalidate Redis session keys. As of this recon, **no dual-write / custom session handler** exists in `bootstrap/` or providers.

---

## 4. Current vs required behavior — gap matrix

### 4.1 Confirmation before persist

| Path | Confirm today? | Persists phone? | Removes guardian link? | Sends activation? |
|------|----------------|-----------------|------------------------|-------------------|
| Guardian `saveProfile()` phone change | **No** | Yes (immediate) | **No** | **No** |
| Guardian “End my access” | **Yes** (modal + phone re-type) | Yes (in action) | **Yes** | **Yes** |
| Therapist physio handoff | **Yes** | Yes (after confirm) | **No** (by design) | **Yes** |

**Required:** Confirm before persist when guardian changes phone on managed profile via Save **or** equivalent transfer CTA.

### 4.2 Old-number / old-session access

- **Login model:** Each phone maps to one `users` row (`LoginAttemptService` resolves by email or phone). Guardian phone (+96178111111) and child phone (+96171234567) are **different users**. “Old phone loses access to **this profile**” means losing **guardian-managed visibility**, not losing guardian’s own login.
- After `EndGuardianPortalAccessAction`, `guardian_patients` row is gone → `Profile::visiblePatients()` / `Reports::visiblePatients()` exclude child on **next computed refresh**.
- **Gap:** Guardian **session** remains valid; stale Livewire tab may show cached UI until next round-trip. No forced logout.

### 4.3 Session kill on new-number activation

**Required:** When child completes `/activate/{token}` + first login, guardian’s **other-tab sessions** must fail on next request.

**Current:** No revocation of guardian OR patient sessions at activation or first login.

**Identity note for Phase 4:** Task text says “sessions tied to this `users` row” (patient). Pre-claim patient may have **zero** sessions. Sessions that matter for the edge case are on the **guardian `users` row**. Implementation likely needs:

1. Revoke **guardian** sessions when transfer completes **or** when child claims (product decision — recommend **on claim** to match task wording “when the new number completes activation … sets password → logs in”).
2. Optionally revoke **patient** sessions on activation (likely none pre-claim).

Capture `guardian_user_id` **before** deleting `guardian_patients` in `EndGuardianPortalAccessAction` if revocation is deferred to claim time (link already deleted at transfer).

---

## 5. Confirmation modal patterns (reuse for Phase 2)

### 5.1 Standard component

`resources/views/components/confirm-modal.blade.php` — `tm-overlay` / `tm-modal--confirm` shell, Alpine `alpine-show`, optional `lock-when`, footer slot for Cancel / Confirm buttons.

Documented in `docs/[08] Sweid/[04] Forms/[4.4] forms_inventory_by_pattern.md` and loading pattern docs.

### 5.2 Closest existing implementations

| Use case | Pattern |
|----------|---------|
| **Patient end guardian access** | `profile.blade.php` — `@entangle('showRemoveGuardianModal')`, `removeGuardianSubmitting`, `$wire.confirmRemoveGuardianAccess()` |
| **Physio therapist handoff** | `guardian-handoff-confirm-modal.blade.php` — `@entangle('showGuardianHandoffConfirmModal')`, `confirmGuardianHandoffSave()` |
| Settings save confirm | `<x-settings-save-confirm-modal>` wrapper |

**Recommended for Phase 2:** Extend patient Profile page using the same `@entangle` + `<x-confirm-modal>` + `*Submitting` lock pattern already on the page (lines 17–35, 435–484). Either:

- **Unify** Save-phone-transfer with existing end-access modal (one modal, two entry points), or
- Add `showPhoneTransferConfirmModal` parallel to physio handoff, intercepting `saveProfile()` when `isEditingAsGuardian && phone changed from blank → valid E.164`.

Copy per spec (adjust tone only):

> Are you sure you want to add this phone number? This will move portal login to +[new number] and you will no longer be able to log in with +[old number].

Display `[old number]` = authenticated guardian’s phone (`auth()->user()->phone`). Display `[new number]` = normalized `$this->phone`.

---

## 6. Proposed hook points (for approval before Phases 2–4)

### Phase 2 — Confirmation modal

| Hook | Location | Notes |
|------|----------|-------|
| Intercept save | `Profile::saveProfile()` before `UpdateSharedPatientIdentityAction` | Detect guardian + phone field change that constitutes transfer (blank→filled or number change while guardian-managed) |
| Intercept end-access | `Profile::confirmRemoveGuardianAccess()` | Already confirmed; align copy with spec; consider whether phone re-type remains necessary |
| UI | `profile.blade.php` | Reuse `<x-confirm-modal>`; add `@entangle` flag e.g. `showPhoneTransferConfirmModal` |

**Service-layer rule (avoid Livewire business logic):** Add method on `IPatientIdentityService` e.g. `requiresGuardianPhoneTransferConfirmation(User $targetUser, int $actorUserId, ?string $oldPhone, ?string $newPhone): bool` mirroring physio’s `requiresGuardianHandoffConfirmation` but for **patient-actor** self-transfer.

### Phase 3 — Persist + activation + audit

| Hook | Location | Notes |
|------|----------|-------|
| Domain action | Extend `EndGuardianPortalAccessAction` **or** new `TransferGuardianPortalAccessAction` | Single entry for confirm path; call from both Save confirm and End-access confirm |
| Phone persist | `UpdateSharedPatientIdentityAction` (existing) | Dedup via `assertPhoneUnique` |
| Activation | `SendPatientActivationAction` + listener chain (existing) | No plaintext password |
| Audit | `IAuditLogService` | New action e.g. `patient.guardian_phone_transfer_initiated` with `LogRedactor::maskPhone()` for old/new values in audit payload |

### Phase 4 — Session invalidation

| Hook | Location | Notes |
|------|----------|-------|
| **Primary (recommended)** | `LoginResponse::claimPortalAccountOnFirstLogin()` after `$affected === 1` for patient role | Revoke sessions for guardian user IDs linked to this patient (query audit or pass through from prior transfer) |
| **Alternate / additional** | `EndGuardianPortalAccessAction` post-commit | Immediate guardian session kill on transfer (stricter; matches “lose access immediately” on confirm) |
| **Activation-only** | `ActivateAccountAction` or `activateAccountWithPassword()` | Weaker — guardian still has portal access until first login if link not yet deleted |

**Recommended:** Revoke **guardian** sessions in `EndGuardianPortalAccessAction` (immediate, on confirm) **and** on patient first login (belt-and-suspenders for any remaining guardian sessions). Use:

```php
app(RevokeUserSessionsAction::class)->execute($guardianUser, rotateRememberToken: true);
```

Audit e.g. `user.sessions_revoked_on_guardian_transfer` with `revoked_session_count`.

**Redis driver caveat:** Validate in Docker PHP 8.4 container with production-like `SESSION_DRIVER=redis` whether DB-table deletion is sufficient; extend action if not.

---

## 7. Test patterns to follow (Phase 4–5)

| File | Relevant patterns |
|------|-------------------|
| `tests/Feature/Domains/Patients/PhaseEGuardianLifecycleTest.php` | Guardian transfer, activation URL capture, `confirmRemoveGuardianAccess`, visiblePatients drop |
| `tests/Feature/Domains/PatientPortal/PatientActivationLinkTest.php` | Activation token lifecycle |
| `tests/Feature/Domains/PatientPortal/PatientPortalSecurityPassTest.php` | Patient portal security scenarios |
| `tests/Feature/Auth/PasswordResetTest.php` | Session revocation test pattern (`config(['session.driver' => 'database'])`, insert session rows, assert redirect after cookie reuse) |
| `tests/Feature/Auth/AdminDeactivateAccountSessionRevocationTest.php` | Same session revocation pattern |

New tests should live under `tests/Feature/Domains/PatientPortal/` per task spec.

---

## 8. Open assumptions — explicit approval needed

1. **Which profile page:** Patient panel only (`app/Filament/Patient/Pages/Profile.php`). Physio profile is therapist handoff, not guardian self-removal.
2. **Save vs End-access unification:** Today these are **different code paths**. Phase 2 likely needs Save to trigger the same domain transfer as End-access when phone is added/changed on a guardian-managed unclaimed child.
3. **“Old phone” in copy:** Guardian’s own login phone (`auth()->user()->phone`), not child’s (child phone was blank).
4. **When guardian link is removed:** Already immediate in `EndGuardianPortalAccessAction`; **not** on `saveProfile` today.
5. **Session target user for revocation:** Guardian `users.id`, not patient `users.id` (patient may never have had sessions before claim).
6. **`logoutOtherDevices()`:** Does not apply; use `RevokeUserSessionsAction`.
7. **Redis vs database sessions:** Production uses Redis; revocation helper targets DB table — **verify or extend** before Phase 4 sign-off.
8. **Phone re-type in end-access modal:** Existing UX requires confirming phone twice. Task spec shows simpler Cancel/Confirm copy — decide whether to keep re-type or replace with single confirm showing old/new numbers.

---

## 9. File index (quick reference)

```
app/Filament/Patient/Pages/Profile.php
resources/views/filament/patient/pages/profile.blade.php
resources/views/components/confirm-modal.blade.php
app/Domains/Patients/Actions/EndGuardianPortalAccessAction.php
app/Domains/Patients/Actions/UpdateSharedPatientIdentityAction.php
app/Domains/Patients/Services/PatientIdentityService.php
app/Domains/PatientPortal/Actions/SendPatientActivationAction.php
app/Domains/PatientPortal/Actions/ActivateAccountAction.php
app/Domains/PatientPortal/Services/AccountActivationService.php
app/Domains/PatientPortal/Listeners/SendActivationMessageListener.php
app/Http/Controllers/Auth/ActivateAccountController.php
app/Core/Auth/Responses/LoginResponse.php
app/Core/Auth/Actions/RevokeUserSessionsAction.php
app/Core/Auth/Services/ResetUserPassword.php
app/Core/Auth/Models/Session.php
config/session.php
tests/Feature/Domains/Patients/PhaseEGuardianLifecycleTest.php
tests/Feature/Filament/Patient/PatientProfilePageTest.php
tests/Feature/Auth/PasswordResetTest.php
```

---

**STOP — Phase 1 complete. Awaiting approval before Phase 2.**
