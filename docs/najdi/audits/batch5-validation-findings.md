# Batch 5 — Validation Audit Findings (Phase 0)

**Date:** 2026-07-02  
**Scope:** Auth & public forms — login, forgot-password request, OTP verification, OTP recovery new-password, account activation set-password, password-complexity consistency  
**Status:** Phase 0 complete — awaiting sign-off before Phase 1  
**Baseline tests (Phase 0):** **1501 passed, 0 failed** (Batch 4 final count; not re-run in this session — PHP 8.4 required by `composer.json`)

---

## Executive Summary

Auth flows are **thin at the HTTP boundary** (Fortify `LoginRequest`, `PasswordRecoveryController`, `ResetPasswordController`, `ActivateAccountController`) with **stronger validation deferred to domain/services** for password setting (`PasswordValidationRules` trait → `Password::default()` + `confirmed`).

**Highest-risk gaps:**

1. **Login credential field has no length cap** — `LoginRequest` allows unbounded strings on the email path; forgot-password caps at 80 chars. Asymmetric DoS / consistency gap.
2. **Login password field has no max length** — only `required|string`; very long passwords reach `Hash::check()` (bcrypt truncates at 72 bytes but still parses input).
3. **New-password flows lack max-length cap** — `PasswordValidationRules` uses `Password::default()` (min 8 only) with no `max:` anywhere; multi-KB passwords pass validation.
4. **Forgot-password input validation not enforced at service layer** — `InitiatePasswordRecoveryAction` → `PasswordRecoveryService::initiateRecovery()` accepts any string; only the controller applies `min:3|max:80` (same bypass pattern as Batches 1–4).
5. **OTP verification format not enforced at service layer** — controller `digits:6` is sufficient for the HTTP entry point; direct `VerifyPasswordResetOtpAction` calls skip format validation (handled gracefully via `Hash::check`, not a crash).
6. **Password complexity is effectively `min:8` everywhere** — no app-wide `Password::defaults()` callback configured; `Password::default()` resolves to `Password::min(8)` with no letters/mixed-case/symbol requirements. Admin/therapist/patient admin-provision paths use explicit `min:8` — **consistent in practice**, but **not** a stricter unified rule object.

**Confirmed intentional / out of scope (do not fix in Batch 5):**

- Enumeration-safe forgot-password responses, session invalidation on reset, `PasswordResetSubmitGuard`, activation send rate limits, `canRequestPasswordReset()` role gating, WhatsApp/Twilio dispatch.
- Phone digit-only fallback scan in `UserCredentialGuard::findAuthenticatableByPhone()` — intentional.
- `users.is_active` enforced **after** successful credential verification in `LoginResponse` (and panel middleware), not in `Fortify::authenticateUsing()` — inactive accounts fail login at redirect, not at validation layer.
- OTP business constants (verified in code): **6 digits**, **10-minute expiry** (`OTP_EXPIRY_MINUTES = 10`), **5 max attempts** (`OTP_MAX_ATTEMPTS = 5`), **3 sends/hour** rate limit on OTP dispatch.
- Activation tokens: **48h expiry**, SHA-256 hashed; route constraint `[A-Za-z0-9]+`; invalid/unknown tokens → **404** (clean, no stack trace).

---

## Validation Layer Map

| Area | Presentation | Request / Rules | Action / Service | Domain guard |
|------|-------------|-----------------|------------------|--------------|
| Login (`POST /login`) | `resources/views/auth/login.blade.php` — HTML `required` only | `LoginRequest` (bound in `FortifyServiceProvider`) | `Fortify::authenticateUsing()` in `FortifyServiceProvider` — phone/email lookup, `Hash::check` | No separate Action; `UserCredentialGuard` for lookup |
| Forgot password (`POST /forgot-password`) | `auth/forgot-password.blade.php` — HTML `required` only | `PasswordRecoveryController::sendRecovery()` inline `validate()` | `InitiatePasswordRecoveryAction` → `PasswordRecoveryService` — phone regex + trim; **no length rules** | Enumeration-safe boolean return (out of scope) |
| OTP verify (`POST /verify-reset-otp`) | `auth/verify-reset-otp.blade.php` — `maxlength="6"`, HTML `required` | `PasswordRecoveryController::verifyOtp()` — `digits:6` | `VerifyPasswordResetOtpAction` → `PasswordRecoveryService::verifyOtp()` — expiry/attempts/hash | No format guard in service |
| New password after OTP (`POST /reset-password`) | `livewire/auth/reset-password.blade.php` — HTML `required` only | `ResetPasswordController::store()` — `password` => `required` only (+ token/email) | `ResetUserPassword` via Fortify broker — `PasswordValidationRules` | `PasswordChangeGuard` rate limit (out of scope) |
| Activation set-password (`POST /activate/{token}`) | `auth/activate.blade.php` — HTML `required` only | **None at controller** — raw `$request->input()` passed to Action | `ActivateAccountAction` — `PasswordValidationRules` in Action | `AccountActivationService::activateAccountWithPassword()` — token state only |
| Post-login access gate | — | — | `LoginResponse::toResponse()` | `is_active`, maintenance, therapist subscription (not field validation) |

**Dead / unused presentation copies:** `resources/views/livewire/auth/login.blade.php`, `livewire/auth/forgot-password.blade.php`, `livewire/auth/verify-reset-otp.blade.php` are not registered in Fortify; active views live under `resources/views/auth/`.

---

## Password Complexity Consistency Table

No `Password::defaults()` callback is registered in `AppServiceProvider` or elsewhere. **`Password::default()` = `Password::min(8)`** (Laravel framework default when no callback configured).

| Location | Field | Rule used | Matches `Password::default()`? | Notes |
|----------|-------|-----------|-------------------------------|-------|
| OTP recovery new password | `password` | `PasswordValidationRules` → `Password::default()`, `confirmed` | ✅ | Enforced in `ResetUserPassword`; controller only checks `required` |
| Activation set-password | `password` | Same trait in `ActivateAccountAction` | ✅ | Controller has no rules; Action validates |
| Admin own password change (Batch 3) | `formPassword.password` | `Password::default()` + `same:confirm` | ✅ | Livewire only; `UpdateAuthenticatedUserPasswordAction` has **no** re-validation |
| Physio own password change | `formSecurity.new_password` | `Password::default()` + `same:confirm` | ✅ | Same bypass pattern as admin |
| Therapist create (Batch 3) | `createData.password` | `nullable`, `min:8`, `confirmed` | ✅ Equivalent (min 8, no complexity) | Blank → activation WhatsApp flow |
| Therapist edit (Batch 3) | `editData.password` | `nullable`, `min:8`, `confirmed` | ✅ Equivalent | Applied via `AdminResetUserPasswordAction` (**no** Action-level validation) |
| Admin patient create (Batch 1) | `addForm_password` | `nullable`, `min:8`, `confirmed` | ✅ Equivalent | |
| Admin patient edit (Batch 1) | `editPassword` | `nullable`, `min:8`, `same:editPasswordConfirmation` | ✅ Equivalent | Via `AdminResetUserPasswordAction` (**no** Action-level validation) |
| Patient portal profile (reference) | `newPassword` | `Password::min(8)` | ✅ Equivalent | Out of Batch 5 form scope |
| Fortify registration (disabled) | `password` | `PasswordValidationRules` | ✅ | `CreateNewUser` — registration feature off |

**Flagged inconsistency:** None for complexity **bar** — all paths are **minimum 8 characters + confirmation** where a password is collected. **Gap:** no shared max-length cap anywhere; admin/therapist/patient admin-reset Actions accept any length if Livewire is bypassed.

---

## Findings Table

Severity key: **High** = bypass / DoS-scale input / missing defense-in-depth. **Medium** = consistency or missing caps. **Low** = UX / dead code / doc drift.

### 1. Login Form (`POST /login`)

| File | Field | Current validation | Gap | Severity |
|------|-------|-------------------|-----|----------|
| `LoginRequest.php` | `email` (credential) | `required`, `string`; email rule **deliberately omitted** for phone support | **No `max` length** — unbounded input on email lookup path; forgot-password caps at 80 | **Medium** |
| `LoginRequest.php` | `email` (credential) | `required`, `string` | **No `min`** — whitespace-only (`"   "`) passes `required`, trim → empty lookup → failed login (not field error) | Low |
| `login.blade.php` | `email` | HTML `required` only | No `maxlength` client hint | Low |
| `FortifyServiceProvider.php` | credential routing | `trim()` + phone regex `/^\+?[\d\s\-]{7,20}$/` at auth time (not validation) | Phone path bounded by regex (7–20); **non-phone path unbounded** | **Medium** |
| `LoginRequest.php` | `password` | `required`, `string` | **No max length** — absurd-length password reaches `Hash::check()` | **Medium** |
| `login.blade.php` | `password` | HTML `required` only | No `maxlength` | Low |
| `FortifyServiceProvider.php` | post-auth gates | Maintenance + therapist subscription in `authenticateUsing`; `is_active` **not** checked here | `is_active` enforced in `LoginResponse` after successful auth — **documented behavior**, not a validation gap | — |
| `LoginResponse.php` | `is_active` | Logs out + error if `!$user->is_active` | Confirmed: **only access gate** for portal entry after credentials verify | — |

### 2. Forgot Password Request (`POST /forgot-password`)

| File | Field | Current validation | Gap | Severity |
|------|-------|-------------------|-----|----------|
| `PasswordRecoveryController.php` | `input` | `required`, `string`, `min:3`, `max:80`; then `trim()` | ✅ Reasonable bounds at HTTP layer | — |
| `forgot-password.blade.php` | `input` | HTML `required` only | No `maxlength="80"` client hint | Low |
| `PasswordRecoveryService.php` | `input` | `trim()`; empty → silent `true`; phone via `PHONE_PATTERN` (same regex as login) | **No `min:3` / `max:80`** — direct `InitiatePasswordRecoveryAction` bypass | **High** (bypass) |
| `PasswordRecoveryService.php` | phone vs email | Duplicated `PHONE_PATTERN` constant (not shared with `FortifyServiceProvider`) | Logic aligned today; **not a shared helper** — drift risk | Low |
| Login vs forgot | credential field | Login: no min/max; Forgot: `min:3`, `max:80` | **Asymmetric bounds** on the same semantic field | **Medium** |

### 3. OTP Verification (`POST /verify-reset-otp`)

| File | Field | Current validation | Gap | Severity |
|------|-------|-------------------|-----|----------|
| `PasswordRecoveryController.php` | `otp` | `required`, `string`, `digits:6` | ✅ Exactly 6 numeric digits; non-numeric → validation error (no crash) | — |
| `verify-reset-otp.blade.php` | `otp` | `maxlength="6"`, `inputmode="numeric"`, HTML `required` | ✅ | — |
| `PasswordRecoveryService.php` | OTP constants | 6-digit generation `random_int(100000, 999999)`; expiry **10 min**; max attempts **5** | Confirmed in code | — |
| `PasswordRecoveryService.php` | `otp` (verify) | `Hash::check`; increments `otp_attempts`; clears on expiry/over-limit | **No `digits:6` guard** if `VerifyPasswordResetOtpAction` called directly — fails safely with "Invalid code." | Low (bypass) |
| `PasswordRecoveryController.php` | `otp` whitespace | `digits:6` rejects `"123456 "` / `" 123456"` | ✅ | — |

### 4. New Password — OTP Recovery (`POST /reset-password`)

| File | Field | Current validation | Gap | Severity |
|------|-------|-------------------|-----|----------|
| `ResetPasswordController.php` | `password` | `required` only (pre-check before broker) | Thin controller by design | — |
| `ResetPasswordController.php` | `email`, `token` | `required`, `email` / `required` | ✅ | — |
| `ResetUserPassword.php` | `password` | `PasswordValidationRules`: `required`, `string`, `Password::default()`, `confirmed` | **No max length**; complexity = min 8 only | **Medium** |
| `reset-password.blade.php` | `password`, `password_confirmation` | HTML `required` only | No complexity hint or max length | Low |
| `PasswordResetTest.php` | weak password | Test uses `'password'` (8 chars) — passes | Confirms min-8-only bar; no test for `<8` rejection at this layer | — |

### 5. Account Activation Set-Password (`GET/POST /activate/{token}`)

| File | Field | Current validation | Gap | Severity |
|------|-------|-------------------|-----|----------|
| `web.php` | `{token}` route param | `where('token', '[A-Za-z0-9]+')` | Tokens with special chars / spaces → **404** (no route match) | — |
| `ActivateAccountController.php` | `{token}` (GET) | `inspectToken()` → Invalid → `abort(404)` | ✅ Clean failure for unknown/malformed routable tokens | — |
| `ActivateAccountController.php` | `{token}` (POST) | Same inspect before Action; Invalid → `abort(404)` | ✅ No exception leak on bad token | — |
| `ActivateAccountController.php` | `password`, `password_confirmation` | **No controller validation** — passed raw to Action | Validation only in `ActivateAccountAction` | Low (Action covers) |
| `ActivateAccountAction.php` | `password` | `PasswordValidationRules` | **No max length** | **Medium** |
| `activate.blade.php` | passwords | HTML `required` only | No `@error` on confirmation field; errors shown via generic `$errors->first()` | Low |
| `AccountActivationService.php` | token | 48h expiry, SHA-256 hash, consumed state | Security-audited — **not in scope** | — |
| Tests | weak password on activation | No dedicated test for `<8` or mismatch rejection | Coverage gap (validation exists in Action) | Low |

### 6. Domain-Layer Bypass Summary

| Entry point | Bypass validation gap | Severity |
|-------------|----------------------|----------|
| `InitiatePasswordRecoveryAction::execute()` | Skips `min:3|max:80` on input | **High** |
| `VerifyPasswordResetOtpAction::execute()` | Skips `digits:6` (graceful invalid OTP handling) | Low |
| `ActivateAccountAction::execute()` | ✅ Validates via `PasswordValidationRules` | — |
| `ResetUserPassword::reset()` | ✅ Validates via `PasswordValidationRules` | — |
| `AdminResetUserPasswordAction::execute()` | No password rules (Batch 1/3 admin edit — related but outside Batch 5 form list) | Note only |
| Direct `Auth::attempt()` / Fortify internals | Outside Batch 5 scope | — |

---

## Cross-Cutting Checks

| Check | Finding |
|-------|---------|
| Login accepts email OR phone in one field? | ✅ `Fortify::authenticateUsing()` — phone regex then `UserCredentialGuard` lookup |
| Forgot uses same detection? | ✅ Same `PHONE_PATTERN` in `PasswordRecoveryService` (duplicated, not imported) |
| OTP 6-digit / expiry / max attempts? | ✅ 6 digits; **10 min** expiry; **5** attempts (then OTP cleared) |
| `is_active` only access gate? | ✅ Enforced in `LoginResponse` + Filament middleware; **not** in credential validation or `authenticateUsing` |
| Activation malformed token? | ✅ Route regex + `inspectToken` → 404; no uncaught exception observed |
| Password complexity same everywhere? | ✅ Effective bar is **min 8 + confirmed**; no stricter `mixedCase/numbers/symbols` anywhere |
| Max password length anywhere? | ❌ Not found — gap across recovery, activation, and `PasswordValidationRules` |
| Security-audit tests touched? | Phase 0 only — no code changes; enumeration/session/rate-limit tests must remain unchanged in Phase 1 |

---

## Requires Migration (Do Not Fix in Phase 1)

| Item | Reason |
|------|--------|
| None identified | All gaps addressable via validation rules / guards without schema changes |

---

## Deferred — Product Decision Needed

| Item | Notes |
|------|-------|
| **Stricter password complexity** | Product may want mixed case + numbers (e.g. tests use `SecurePass1!` but validation does not require it). Batch 5 scope is consistency audit — today everything is min-8-only by design. |
| **Login whitespace-only credential UX** | Could add `min:1` after trim or custom rule for clearer field error vs generic failed login. |
| **Shared credential validation helper** | Login + forgot could share one rule set for min/max/format — optional refactor. |
| **Dead Livewire auth view duplicates** | `livewire/auth/login`, `forgot-password`, `verify-reset-otp` unused — cleanup optional, not validation. |

---

## Suggested Phase 1 Fix Order (Pending Sign-Off)

| # | Fix | Severity | Notes |
|---|-----|----------|-------|
| 1 | **Login credential + password max length** in `LoginRequest` (e.g. align credential `max:80` with forgot-password; password `max:255` or bcrypt-safe `max:72`) | **Medium** | Do not add email format rule; preserve phone path |
| 2 | **`PasswordValidationRules` max length** (+ any shared guard used by recovery + activation) | **Medium** | Applies to OTP reset + activation; single trait change |
| 3 | **`PasswordRecoveryService` input guard** — enforce `min:3`, `max:80` (and trim) at service entry | **High** (bypass) | Mirror controller rules; do not change enumeration-safe responses |
| 4 | **`VerifyPasswordResetOtpAction` / service OTP format guard** — assert exactly 6 digits before hash work | Low | Optional defense-in-depth |
| 5 | **Blade `maxlength` hints** on login credential, forgot input, password fields | Low | Client hints only |
| 6 | **Align login credential `min:3`** with forgot-password (optional) | Low | Product call — whitespace-only handling |

**Explicitly NOT in Phase 1:** session invalidation, enumeration wording, rate limits, `canRequestPasswordReset`, WhatsApp/Twilio, activation token hashing/logging, `is_active` gate placement, Account Recovery Tiers 2/3, `/claim-account`.

---

## Test Coverage Notes (Planned Phase 1)

| Area | Tests to add in `Batch5ValidationFixesTest.php` (proposed) |
|------|-----------------------------------------------------------|
| Login credential/password max rejected | POST `/login` with oversized fields → 422 |
| Forgot service bypass | Direct `InitiatePasswordRecoveryAction` with 81+ char input → exception or silent reject per fix design |
| OTP format | Non-numeric / 5-digit POST → validation error (regression) |
| Recovery + activation weak password | `<8` chars → validation error; mismatch → confirmed error |
| Recovery + activation max password | Over-cap rejected |
| Activation invalid token | GET/POST `/activate/notvalidtoken` → 404 (regression) |
| Security-audit regression suite | Re-run `PasswordResetTest`, `PatientPortalSecurityPassTest`, `PatientActivationRateLimitTest`, session-invalidation tests — **zero behavioral diff** |

---

**Phase 0 complete. Awaiting explicit go-ahead before Phase 1 implementation.**
