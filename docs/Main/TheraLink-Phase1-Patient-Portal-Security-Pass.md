# TheraLink — Phase 1 Patient Portal Security Pass

> **Date:** Jun 19, 2026  
> **Scope:** Adversarial security review of Guardian + Patient Portal (Tasks 1–8, Corrections A–D, A7 fix)  
> **Verification:** Live code read + dedicated regression suite `tests/Feature/Domains/PatientPortal/PatientPortalSecurityPassTest.php`  
> **Full suite after fixes:** **1219 passed, 0 failed** (7987 assertions)

---

## 1. Guardian-only login (`/login` with SMS credentials)

### What was tested

Created the exact scenario: child patient with `users.phone = null`, new guardian-only user (zero `patients` rows), full patient-creation path with real SMS dispatch (mocked `ISmsChannel` only), then a real `POST /login` using the guardian phone + plaintext password captured from the SMS body.

Test: `PatientPortalSecurityPassTest` → `§1 guardian-only login via /login`.

### What was found

**Broken before this pass.**

The activation SMS is addressed to the guardian's phone (via `NotificationDispatcher::resolvePhone()` fallback), and the message body contains that phone plus the temporary password. However, login resolves the user by phone → the **guardian** `users` row — while the temporary password was hashed only onto the **child** `users` row during `PatientService::createForTherapist()`. The guardian row retained a random unusable `Str::password(40)` from `GuardianService::resolveOrCreateGuardian()`.

Result: guardian received valid-looking credentials that could not authenticate.

### Fix applied

`NotificationDispatcher::syncSmsRecipientCredentials()` — when the SMS recipient (matched by phone) is a different user than the child account and has **no own `patients` rows**, copy the temporary password to that guardian-only user before sending the SMS.

```php
// app/Domains/Automation/Services/NotificationDispatcher.php
private function syncSmsRecipientCredentials(User $patientUser, string $phone, string $plainTextPassword): void
{
    $recipient = $this->patientSearchService->userByNormalizedPhone($phone);

    if ($recipient === null || (int) $recipient->id === (int) $patientUser->id) {
        return;
    }

    if (Patient::query()->where('user_id', $recipient->id)->exists()) {
        return; // guardian who is also a direct patient — do not overwrite
    }

    $recipient->forceFill([
        'password' => Hash::make($plainTextPassword),
        'is_temporary_password' => true,
    ])->save();
}
```

Called from `sendActivationSms()` immediately before the SMS is sent.

### Test results after fix

| Case | Result |
|---|---|
| Guardian-only user + SMS password → `POST /login` | ✅ Redirects to `/patient-dashboard`, session authenticated as guardian |
| Guardian-only user after login → `GET /patient-dashboard` | ✅ 200 OK |

### Remaining acceptable gap

Guardian-only users still have **no self-serve password re-send/recovery path** if they lose the SMS (no `patients` row → admin `resendActivation` cannot target them). Documented future item — not fixed in this pass.

---

## 2. Ownership check inventory — every patient-portal entry point

### Patient panel pages audited

| File | Public methods accepting ID-like input | Ownership check | Status |
|---|---|---|---|
| `Dashboard.php` | `selectPatient(int $patientId)` | `visiblePatients->contains()` | ✅ Safe (pre-A7) |
| `Dashboard.php` | `nextAppointmentForPatient(int $patientId)` | `visiblePatients->contains()` | ✅ Fixed in A7 |
| `Reports.php` | `approveAccess(int $patientId)` | `PatientPortalService` → `userOwnsPatient()` → 403 | ✅ Safe |
| `Reports.php` | `declineAccess(int $patientId)` | Same | ✅ Safe |
| `Reports.php` | `pendingCountdown(Patient $patient)` | `IPatientPortalRepository::userOwnsPatient()` | ✅ Fixed in A7 |
| `ChangePassword.php` | `savePassword()` | Operates on `auth()->user()` only — re-verified | ✅ Safe |

Blade wiring: `resources/views/filament/patient/pages/change-password.blade.php` must call
`wire:submit.prevent="savePassword"` (not `changePassword`). Documented in
`TheraLink-Phase1-Patient-Portal-Architecture.md` §5 and §8.3.

No other pages exist under `app/Filament/Patient/Pages/`.

### Patient-portal route parameters

The patient panel (`PatientPanelProvider`) registers only discovered pages at `/patient-dashboard` with **no encrypted or plain `patients.id` route parameters**. All scoping is via Livewire component state + server-side ownership checks. `EncryptedId::decode()` is not used in the patient panel — N/A.

### Admin Patient Detail portal actions

| Action | Guard | Re-verified |
|---|---|---|
| `PatientPortalService::enablePortalAccess()` | `abort_unless($adminUser->role === Admin)` | ✅ 403 for non-admin (service test + security pass) |
| `PatientPortalService::resendActivation()` | Same + rate limit | ✅ 403 for non-admin |
| `PatientDetail` Livewire `enablePortalAccess()` | Delegates to service with `auth()->id()` | ✅ Admin-only via service |

Non-admin direct service calls throw `HttpException 403`. Confirmed.

### GuardianService exposure

`resolveOrCreateGuardian()` and `linkGuardianToPatient()` are **not referenced** from any patient-portal page (static source audit). They are only invoked from `PatientService::createForTherapist()` and `AdminCreatePatientAction::execute()` — both behind authenticated therapist/admin flows.

**Note for future hardening (not a patient-portal HTTP gap):** `IGuardianService` remains callable from PHP/console without an authorization wrapper. No web route exposes it today.

### Fix required in this section

None beyond the guardian login fix in §1 (same root cause).

---

## 3. Cross-guardian isolation

### What was tested

Two unrelated children (`patientA`, `patientB`), each with their own guardian (`guardianA`, `guardianB`). Guardian A's session attempted, with crafted IDs, to:

- Read appointments (`nextAppointmentForPatient`)
- Select dashboard scope (`selectPatient`)
- Read pending countdown (`pendingCountdown`)
- Approve/decline reports access (service layer — Livewire swallows 403)
- View dashboard HTML for the other child's name

Test: `PatientPortalSecurityPassTest` → `§3 cross-guardian isolation`.

### What was found

All checks passed. Guardian A cannot read or mutate Guardian B's data through any tested patient-portal path.

### Fix required

None.

---

## 4. Reports-access state machine — adversarial checks

### Direct approve/decline on invalid states

| Invocation | Expected | Result |
|---|---|---|
| `approveAccess` on `not_applicable` | No-op, status unchanged | ✅ |
| `approveAccess` on `approved` | No-op, status unchanged | ✅ |
| `declineAccess` on `declined` | No-op, status unchanged | ✅ |
| `approveReportsAccess` cross-guardian (service) | 403 | ✅ |
| `declineReportsAccess` cross-guardian (service) | 403 | ✅ |

### `pending_since` manipulation

Searched all patient-portal pages for writes to `pending_since`. **No client-reachable Livewire method mutates this column.** Only server paths set it: patient creation, first-login flip (`LoginResponse`), and the auto-decline job.

Adversarial test: approve a pending relationship via Livewire — `pending_since` timestamp unchanged (only `reports_access_status` moves to `approved`).

### Fix required

None.

---

## 5. Password & activation security re-check

### Plaintext password logging

Grepped all activation paths for `Log::`, `SystemError::create`, and `AuditLog::create` containing the plaintext password.

| Location | Plaintext in persisted log? |
|---|---|
| `NotificationDispatcher` → SMS body | In transit to Twilio only — not persisted |
| `SystemError` on SMS skip/failure | Message contains `user_id` or exception text — **never the password** |
| `AuditLog` (`patient.portal_sms_sent`, etc.) | **Never includes password** |
| `PatientPortalAccountCreated` event | In-memory only during dispatch |

Security-pass tests assert no `system_errors` or `audit_logs` row contains the captured plaintext password after a full guardian-child creation flow. ✅

### `is_temporary_password` client toggling

Only writable from:

- Server-side creation/resend paths (`PatientService`, `AdminCreatePatientAction`, `PatientPortalService::resendActivation`, new `syncSmsRecipientCredentials`)
- `ChangePassword::savePassword()` on successful password change (sets `false`)

No patient-portal Livewire property or method exposes a client-writable toggle. ✅

### Resend activation rate limit (3/hour)

Rate-limit key: `portal-activation:{user.id}` — keyed on the **patient user**, not the `patients.id`.

Test: three successful resends alternating between two `patients` rows for the same user → fourth call throws `ActivationRateLimitException`. Varying `patientId` does **not** bypass the limit. ✅

### Fix required

None.

---

## 6. Summary

### Full-suite result

**1219 passed · 0 failed · 7987 assertions**

New/updated test files:

- `tests/Feature/Domains/PatientPortal/PatientPortalSecurityPassTest.php` (new — 21 tests)
- `tests/Feature/Domains/PatientPortal/ActivationScaffoldingTest.php` (updated — guardian credential sync + constructor fix)

---

### Issues found and fixed

| # | Issue | Fix |
|---|---|---|
| 1 | **Guardian-only login broken** — SMS credentials targeted guardian phone but password was hashed on child user only | `NotificationDispatcher::syncSmsRecipientCredentials()` syncs temp password to guardian-only recipient |
| 2 | **`Dashboard::nextAppointmentForPatient()` ownership gap** (A7) | `visiblePatients->contains()` guard — fixed in prior pass, re-verified here |
| 3 | **`Reports::pendingCountdown()` ownership gap** (A7) | `userOwnsPatient()` guard — fixed in prior pass, re-verified here |
| 4 | **`ActivationScaffoldingTest` constructor drift** after `NotificationDispatcher` DI change | Tests updated to inject `IPatientSearchService` |
| 5 | **`change-password.blade.php` method mismatch** — form called `changePassword` but page defines `savePassword()` | Blade updated to `wire:submit.prevent="savePassword"` |

---

### Checked and confirmed safe

- `ChangePassword` operates only on `auth()->user()` — no ID parameter
- Patient panel has no URL route parameters requiring `EncryptedId` + ownership
- Admin portal actions enforce admin role at service layer (403 for non-admin)
- `GuardianService` not exposed via patient-portal HTTP/Livewire
- Cross-guardian isolation on Dashboard and Reports read/mutate paths
- Reports-access approve/decline no-ops on invalid states; cross-guardian blocked at service layer
- No client path to reset `pending_since`
- Plaintext activation password never persisted to `system_errors` or `audit_logs`
- `is_temporary_password` not client-togglable outside password change
- Resend activation rate limit keyed per user — not bypassable by varying `patients.id`

---

### Flagged for a future pass (not fixed — no patient-portal HTTP exposure today)

| Item | Notes |
|---|---|
| `IGuardianService::linkGuardianToPatient()` callable from PHP without auth wrapper | No web route; therapist/admin creation paths only today |
| Guardian-only password recovery / admin re-send | No `patients` row to anchor admin resend — documented deferred item |
| Livewire `approveAccess`/`declineAccess` swallows 403 | Service layer blocks the mutation; UI may not surface the error — UX gap, not a data leak |
