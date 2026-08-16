# Login-Ready Template Coverage Audit — `theralink_login_ready_v2`

**Date:** 2026-08-16  
**Phase:** Read-only recon — no code changes  
**Template:** `theralink_login_ready_v2` (SID `HX8a942f96c36ed177b2fcaaa541b084c0`)  
**Config key:** `services.twilio.whatsapp_login_ready_template` → `config/services.php:44`  
**Sender action:** `app/Core/Auth/Actions/SendLoginReadyMessageAction.php`

---

## Executive summary

Login-ready WhatsApp coverage is **implemented and wired for two of three creation surfaces**:

1. **Admin creates therapist** — password field present; supplied password routes to `SendLoginReadyMessageAction` with the login-ready template; audit `therapist.created_with_admin_password` fires.
2. **Admin creates patient** — password field present; supplied password routes to `SendLoginReadyMessageAction` with the login-ready template; audit `patient.created_with_admin_password` fires.
3. **Physio creates patient** — **no password field** on the form; **no admin-password path** in `PatientService::createForTherapist()`. This is a **product gap by design (today)**, not a wiring bug — Najdi must decide whether the physio panel should ever offer direct password provisioning.

`SendLoginReadyMessageAction` is a single shared class using one config key and one variable payload for all callers. It branches by role **only** for the post-send success audit event name.

---

## Coverage table

| Surface | UI file | Server path | Password field exists? | Routes to login-ready template when password supplied? | Branch file:line (token vs admin-password) | Audit event (admin-password path) | Test coverage |
|---|---|---|---|---|---|---|---|
| **1. Admin creates therapist** | `resources/views/filament/admin/TherapistPage/AddTherapist.blade.php` (`wire:model="createData.password"`, lines 206–311) | `Therapists::submitNewTherapist()` → `CreateTherapistAction` → `TherapistService::createTherapist()` | **Yes** — optional Password + Confirm fields under “Account access” | **Yes** — `SendLoginReadyMessageAction::execute($user)` at `TherapistService.php:180` | **`TherapistService.php:160–184`** — `if ($adminPassword !== '')` → hash + login-ready; **`else`** → `TherapistAccountCreated::dispatch()` (activation token path) | `therapist.created_with_admin_password` at `TherapistService.php:171–177` | `tests/Feature/Auth/UnifiedActivationLifecycleTest.php`: `creates therapist with admin password without activation token` (L147); `sends login-ready WhatsApp when therapist is created with admin password` (L161) — asserts `HX_LOGIN_READY_TEMPLATE` + variable `1` = `{APP_URL}/login`. **No test** asserts `therapist.created_with_admin_password` audit row. |
| **2. Admin creates patient** | `resources/views/filament/admin/pages/partials/add-patient-modal.blade.php` (`wire:model="addForm_password"`, lines 296–396) | `Patients::buildAdminCreatePatientData()` → `AdminCreatePatientAction::execute()` | **Yes** — optional Password + Confirm; hint at L393–396 | **Yes** — `SendLoginReadyMessageAction::execute($patientUser)` at `AdminCreatePatientAction.php:282` | **`AdminCreatePatientAction.php:265–283`** — gated on `$data->existingUserId === null && $auditContext !== null`; inner **`if ($adminPassword !== '')`** → hash + login-ready. **No `else` branch** — blank password does not call `SendLoginReadyMessageAction` (see doc discrepancies below). | `patient.created_with_admin_password` at `AdminCreatePatientAction.php:274–280` | `tests/Feature/Auth/UnifiedActivationLifecycleTest.php`: `creates patient with admin password without activation token` (L205); `sends login-ready WhatsApp when patient is created with admin password` (L221) — asserts `HX_LOGIN_READY_TEMPLATE` only (does not assert variable payload). **No test** asserts `patient.created_with_admin_password` audit row. |
| **3. Physio creates patient** | `resources/views/filament/physio/pages/partials/add-patient-modal.blade.php` (included from `resources/views/filament/physio/pages/patients.blade.php:491`; Livewire page `app/Filament/Physio/Pages/PatientsList.php`) | `CreatePatientAction::execute()` → `PatientService::createForTherapist()` | **No** — grep for `password` in physio modal returns zero matches; `CreatePatientData` DTO has no `password` property (`app/Domains/Patients/DTO/Patient/CreatePatientData.php`) | **No** — service always sets `'password' => Str::password(40)` on new users (`PatientService.php:107`); no `SendLoginReadyMessageAction` import or call anywhere in `PatientService.php` | **No admin-password branch exists.** Closest related logic: new-user creation at `PatientService.php:96–110` (random password only). Post-commit block ends at cache invalidation + `return $patient` (`PatientService.php:254–274`) with no messaging fork. | N/A — no `patient.created_with_admin_password` path | **None.** `tests/Feature/Domains/Patients/PatientCreationActivationMessageTest.php` covers physio path for **manual-only** activation (no WhatsApp at create) but does not and cannot exercise admin-password/login-ready flow. |

---

## Scenario details

### 1. Admin creates therapist

**Form → DTO → service**

- Blade: optional password at `AddTherapist.blade.php:206–311`.
- Page wires password into DTO via `CreateTherapistDTO::fromArray($this->createData)` in `app/Filament/Admin/Pages/Therapist/Therapists.php:376`.
- Success notification distinguishes paths at `Therapists.php:377–404` (activation hint when password blank).

**Admin-password path (confirmed)**

```160:184:app/Domains/Therapists/Services/TherapistService.php
            $adminPassword = trim((string) ($dto->password ?? ''));

            if ($adminPassword !== '') {
                // … hash password, stamp portal_enabled_at …
                $this->auditLogService->log(
                    'therapist.created_with_admin_password',
                    $user,
                    // …
                );
                app(SendLoginReadyMessageAction::class)->execute($user);
            } else {
                TherapistAccountCreated::dispatch($profile->user);
            }
```

**Login-ready send:** uses `config('services.twilio.whatsapp_login_ready_template')` inside `SendLoginReadyMessageAction.php:37`.

---

### 2. Admin creates patient

**Form → DTO → action**

- Blade: optional password at `add-patient-modal.blade.php:296–396`.
- Password passed via `Patients::buildAdminCreatePatientData()` → `AdminCreatePatientData::password` at `Patients.php:818`.
- Validation: `'addForm_password' => ['nullable', 'string', 'min:8', 'confirmed']` at `Patients.php:696`.

**Admin-password path (confirmed)**

```265:283:app/Domains/Patients/Actions/Admin/AdminCreatePatientAction.php
        if ($data->existingUserId === null && $auditContext !== null) {
            $adminPassword = trim((string) ($data->password ?? ''));

            if ($adminPassword !== '') {
                $patientUser->update([
                    'password' => Hash::make($adminPassword),
                    'portal_enabled_at' => now(),
                ]);

                $this->auditLogService->log(
                    'patient.created_with_admin_password',
                    $patientUser,
                    // …
                );

                app(SendLoginReadyMessageAction::class)->execute($patientUser);
            }
        }
```

**Note:** `IPatientPortalService` is injected at `AdminCreatePatientAction.php:41` but **never referenced** in the class body — consistent with removal of create-time activation auto-send (see discrepancies).

---

### 3. Physio creates patient — product gap (not a bug)

**Finding:** The physio Add Patient modal collects identity, contact, guardian, and practice-setting fields only. There is **no password input**, no wire model for password, and no server-side hook to accept one.

**Service behavior:** `PatientService::createForTherapist()` creates new patient users with a system-generated random password (`Str::password(40)`). It does **not** read an admin-supplied password, does **not** stamp `portal_enabled_at` on create, and does **not** invoke `SendLoginReadyMessageAction`.

**Implication:** Even if a password were injected into the DTO programmatically, `CreatePatientData` has no `password` field and the service has no branch to consume one. The physio surface is **token-path / manual-activation-only by construction**.

**Product question for Najdi:** Should therapists ever set a patient's initial password and trigger login-ready WhatsApp? Current code says **no**. That may be intentional (password sharing and portal provisioning are admin responsibilities).

---

## 4. `SendLoginReadyMessageAction` — role behavior

| Concern | Role-agnostic? | Detail |
|---|---|---|
| Class / entry point | **Yes** | Single final class; all callers use `app(SendLoginReadyMessageAction::class)->execute($user)`. |
| Template SID | **Yes** | `(string) config('services.twilio.whatsapp_login_ready_template')` at `SendLoginReadyMessageAction.php:37`. |
| Variable payload | **Yes** | `['1' => rtrim(config('app.url'), '/').'/login']` at `SendLoginReadyMessageAction.php:30–36`. |
| WhatsApp send | **Yes** | Same `IMessageChannel::send(MessageData(...))` regardless of caller. |
| Success audit | **Branches by role** | `match ($user->role)` at `SendLoginReadyMessageAction.php:52–56` → `therapist.login_ready_message_sent` or `patient.login_ready_message_sent`. Other roles: send proceeds but **no** success audit (`default => null`, L55–59). |
| Failure LogBull event | **Quirk** | Always logs `patient.login_ready_message_failed` at `SendLoginReadyMessageAction.php:41`, even for therapist sends. |

**Conclusion:** The action is role-agnostic for template selection and payload. Role affects **success audit action name only**.

---

## 5. Variable payload cross-check

All confirmed firing paths produce identical Twilio `contentVariables`:

```json
{"1": "{APP_URL}/login"}
```

Built at `SendLoginReadyMessageAction.php:30–36`:

```php
$loginUrl = rtrim((string) config('app.url'), '/').'/login';
// …
variables: ['1' => $loginUrl],
```

No role-specific URL, token, or extra variables. Feature test for therapist creation explicitly asserts this (`UnifiedActivationLifecycleTest.php:179–180`). Patient admin-password test asserts template SID only (L241), not the variable — but both paths call the same action method.

---

## 6. Test coverage summary

| Scenario | Feature test file | Test case name(s) | Gaps |
|---|---|---|---|
| Admin therapist + admin password | `tests/Feature/Auth/UnifiedActivationLifecycleTest.php` | `creates therapist with admin password without activation token`; `sends login-ready WhatsApp when therapist is created with admin password` | No audit assertion for `therapist.created_with_admin_password` or `therapist.login_ready_message_sent` |
| Admin patient + admin password | `tests/Feature/Auth/UnifiedActivationLifecycleTest.php` | `creates patient with admin password without activation token`; `sends login-ready WhatsApp when patient is created with admin password` | No variable `1` assertion; no audit assertion for `patient.created_with_admin_password` or `patient.login_ready_message_sent` |
| Physio patient + admin password | **Absent** | N/A — no password surface | Would require product decision + implementation before tests matter |

**Related but out-of-scope tests:** `tests/Feature/Domains/Patients/PatientCreationActivationMessageTest.php` confirms **manual-only** patient activation at create time (no WhatsApp, no token) for both `PatientService::createForTherapist` and `AdminCreatePatientAction` when password is **blank** — it does not cover the admin-password/login-ready branch.

**Therapist activation (token path) tests:** `tests/Feature/Domains/Therapists/TherapistActivationMessageTest.php` — token path only; no login-ready cases.

---

## Documentation vs code discrepancies

### `TheraLink-Patient-Account-and-Portal-Architecture.md` §20.1 (stale)

The flow diagram at L1290–1298 states:

- `[Therapist UI] PatientService::createForTherapist()` → `(after commit) PatientPortalService::sendActivationLink()` **[token path only]**
- `[Admin UI] AdminCreatePatientAction` → `(password blank) → sendActivationLink()`

**Actual code today:** Neither path auto-calls `sendActivationLink()` at create time. `PatientService.php` has zero references to `sendActivationLink` or `SendLoginReadyMessageAction`. `AdminCreatePatientAction.php` only calls `SendLoginReadyMessageAction` when password is non-empty; the blank-password branch has **no messaging call**.

This aligns with the later manual-activation recon (`docs/najdi/audits/manual-activation-flow-recon-2026-08-15.md`), which described removing create-time sends — and that removal appears **already applied** in code, while §20.1 was not updated.

**Still accurate in §20.1:** Admin-password branches for both patient (`AdminCreatePatientAction` → `SendLoginReadyMessageAction`, audit `patient.created_with_admin_password`) and therapist (`TherapistService::createTherapist` → `SendLoginReadyMessageAction`, audit `therapist.created_with_admin_password`).

### Same doc §765–773 “Token path — patient” (stale)

Claims create-time `PatientPortalService::sendActivationLink()` after commit when no admin password. **Code does not do this.**

### `TheraLink-PRD.md` §6.1 (accurate for login-ready scope)

Table at L724–727 correctly maps login-ready template to “Admin-password create” and points to `SendLoginReadyMessageAction`. Does not claim physio panel supports admin-password create.

### `TheraLink-PRD.md` §3.8 / patient onboarding bullet (partially stale)

L150: “blank password → activation token link” for admin patient create implies **automatic** activation WhatsApp at create. Code uses manual activation (UI resend / first-send from profile) — no create-time send.

### Admin patient modal UI copy (stale)

`add-patient-modal.blade.php:393–395`: “Leave blank to send an activation link.” **Code does not send** an activation link at create when blank; activation is manual-only post-create.

### Therapist create UI copy (still accurate)

`AddTherapist.blade.php:197`: activation link hint remains true — blank password still dispatches `TherapistAccountCreated` → queued activation listener.

---

## References (code map)

| Item | Location |
|---|---|
| Login-ready action | `app/Core/Auth/Actions/SendLoginReadyMessageAction.php` |
| Config key | `config/services.php:44` (`TWILIO_WHATSAPP_LOGIN_READY_TEMPLATE_SID`) |
| Therapist create branch | `app/Domains/Therapists/Services/TherapistService.php:160–184` |
| Admin patient create branch | `app/Domains/Patients/Actions/Admin/AdminCreatePatientAction.php:265–283` |
| Physio patient create (no login-ready) | `app/Domains/Patients/Services/PatientService.php:49–274` |
| Admin therapist form | `resources/views/filament/admin/TherapistPage/AddTherapist.blade.php` |
| Admin patient form | `resources/views/filament/admin/pages/partials/add-patient-modal.blade.php` |
| Physio patient form | `resources/views/filament/physio/pages/partials/add-patient-modal.blade.php` |
| Primary login-ready tests | `tests/Feature/Auth/UnifiedActivationLifecycleTest.php` |

---

## Stop gate

Recon complete. **No implementation.** Najdi review required before any changes — especially on whether scenario 3 (physio patient create) should remain password-less by design.
