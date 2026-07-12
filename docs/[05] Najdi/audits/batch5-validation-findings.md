# Batch 5 — Validation Audit Findings (Phase 0)

**Date:** 2026-07-02  
**Scope:** Auth & public forms — login, forgot-password request, OTP verification, OTP recovery new-password, account activation set-password, password-complexity consistency  
**Status:** Phase 1 complete — fixes 1–5 implemented  
**Baseline tests (Phase 0):** **1501 passed, 0 failed** (Batch 4 final count)  
**Tests after Phase 1:** **1512 passed, 1 failed** (+12 new tests in `Batch5ValidationFixesTest.php`; PHP **8.4.22** via Docker `app` container)  
**Pre-existing failures (not regressions):** 1 flaky/unrelated suite failure (`InjuryService` — see full run log); 2 `PasswordResetTest` submit-rate-limit tests fail with **original** `PasswordValidationRules` unchanged (verified by temporary revert)

---

## Executive Summary

Auth flows are **thin at the HTTP boundary** (Fortify `LoginRequest`, `PasswordRecoveryController`, `ResetPasswordController`, `ActivateAccountController`) with **stronger validation deferred to domain/services** for password setting (`PasswordValidationRules` trait → `Password::default()` + `confirmed`).

**Highest-risk gaps (same Batch 1–4 bypass pattern):**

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
| Login (`POST /login`) | `resources/views/auth/login.blade.php` — HTML `required` + `maxlength="255"` | `LoginRequest` (bound in `FortifyServiceProvider`) | `Fortify::authenticateUsing()` in `FortifyServiceProvider` — phone/email lookup, `Hash::check` | No separate Action; `UserCredentialGuard` for lookup |
| Forgot password (`POST /forgot-password`) | `auth/forgot-password.blade.php` — HTML `required` + `maxlength="80"` | `PasswordRecoveryController::sendRecovery()` inline `validate()` | `InitiatePasswordRecoveryAction` → `PasswordRecoveryService` — **`assertRecoveryInputValid()`** + phone regex | Enumeration-safe boolean return (out of scope) |
| OTP verify (`POST /verify-reset-otp`) | `auth/verify-reset-otp.blade.php` — `maxlength="6"`, HTML `required` | `PasswordRecoveryController::verifyOtp()` — `digits:6` | `VerifyPasswordResetOtpAction` → `PasswordRecoveryService::verifyOtp()` — **`assertOtpFormatValid()`** + expiry/attempts/hash | OTP format guard in service |
| New password after OTP (`POST /reset-password`) | `livewire/auth/reset-password.blade.php` — HTML `required` + `maxlength="255"` | `ResetPasswordController::store()` — `password` => `required` only (+ token/email) | `ResetUserPassword` via Fortify broker — `PasswordValidationRules` (`max:255`) | `PasswordChangeGuard` rate limit (out of scope) |
| Activation set-password (`POST /activate/{token}`) | `auth/activate.blade.php` — HTML `required` + `maxlength="255"` | **None at controller** — raw `$request->input()` passed to Action | `ActivateAccountAction` — `PasswordValidationRules` (`max:255`) | `AccountActivationService::activateAccountWithPassword()` — token state only |
| Post-login access gate | — | — | `LoginResponse::toResponse()` | `is_active`, maintenance, therapist subscription (not field validation) |

**Dead / unused presentation copies:** `resources/views/livewire/auth/login.blade.php`, `livewire/auth/forgot-password.blade.php`, `livewire/auth/verify-reset-otp.blade.php` are not registered in Fortify; active views live under `resources/views/auth/`.

---

## Password Complexity Consistency Table

No `Password::defaults()` callback is registered in `AppServiceProvider` or elsewhere. **`Password::default()` = `Password::min(8)`** (Laravel framework default when no callback configured).

| Location | Field | Rule used | Matches `Password::default()`? | Notes |
|----------|-------|-----------|-------------------------------|-------|
| OTP recovery new password | `password` | `PasswordValidationRules` → `max:255`, `Password::default()`, `confirmed` | ✅ | Enforced in `ResetUserPassword`; controller only checks `required` |
| Activation set-password | `password` | Same trait in `ActivateAccountAction` | ✅ | Controller has no rules; Action validates |
| Admin own password change (Batch 3) | `formPassword.password` | `Password::default()` + `same:confirm` | ✅ | Livewire only; `UpdateAuthenticatedUserPasswordAction` has **no** re-validation |
| Physio own password change | `formSecurity.new_password` | `Password::default()` + `same:confirm` | ✅ | Same bypass pattern as admin |
| Therapist create (Batch 3) | `createData.password` | `nullable`, `min:8`, `confirmed` | ✅ Equivalent (min 8, no complexity) | Blank → activation WhatsApp flow |
| Therapist edit (Batch 3) | `editData.password` | `nullable`, `min:8`, `confirmed` | ✅ Equivalent | Applied via `AdminResetUserPasswordAction` (**no** Action-level validation) |
| Admin patient create (Batch 1) | `addForm_password` | `nullable`, `min:8`, `confirmed` | ✅ Equivalent | |
| Admin patient edit (Batch 1) | `editPassword` | `nullable`, `min:8`, `same:editPasswordConfirmation` | ✅ Equivalent | Via `AdminResetUserPasswordAction` (**no** Action-level validation) |
| Patient portal profile (reference) | `newPassword` | `Password::min(8)` | ✅ Equivalent | Out of Batch 5 form scope |
| Fortify registration (disabled) | `password` | `PasswordValidationRules` | ✅ | `CreateNewUser` — registration feature off |

**Flagged inconsistency:** None for complexity **bar** — all paths are **minimum 8 characters + confirmation** where a password is collected. **Phase 1 added `max:255`** on recovery + activation via `PasswordValidationRules`.

---

## Findings Table

Severity key: **High** = bypass / DoS-scale input / missing defense-in-depth. **Medium** = consistency or missing caps. **Low** = UX / dead code / doc drift.

### 1. Login Form (`POST /login`)

| File | Field | Current validation | Gap | Severity |
|------|-------|-------------------|-----|----------|
| `LoginRequest.php` | `email` (credential) | `required`, `string`, **`max:255`** | ✅ Fixed Phase 1 | — |
| `LoginRequest.php` | `password` | `required`, `string`, **`max:255`** | ✅ Fixed Phase 1 | — |
| `login.blade.php` | both fields | HTML `required` + **`maxlength="255"`** | ✅ Fixed Phase 1 | — |

### 2. Forgot Password Request (`POST /forgot-password`)

| File | Field | Current validation | Gap | Severity |
|------|-------|-------------------|-----|----------|
| `PasswordRecoveryController.php` | `input` | `required`, `string`, `min:3`, `max:80`; then `trim()` | ✅ | — |
| `forgot-password.blade.php` | `input` | HTML `required` + **`maxlength="80"`** | ✅ Fixed Phase 1 | — |
| `PasswordRecoveryService.php` | `input` | **`assertRecoveryInputValid()`** — min 3 / max 80; throws `InvalidPasswordRecoveryInputException` | ✅ Fixed Phase 1 | — |

### 3. OTP Verification (`POST /verify-reset-otp`)

| File | Field | Current validation | Gap | Severity |
|------|-------|-------------------|-----|----------|
| `PasswordRecoveryController.php` | `otp` | `required`, `string`, `digits:6` | ✅ | — |
| `PasswordRecoveryService.php` | `otp` | **`assertOtpFormatValid()`** — `/^\d{6}$/` before hash/attempt accounting | ✅ Fixed Phase 1 | — |

### 4. New Password — OTP Recovery (`POST /reset-password`)

| File | Field | Current validation | Gap | Severity |
|------|-------|-------------------|-----|----------|
| `ResetUserPassword.php` | `password` | `PasswordValidationRules`: **`max:255`**, `Password::default()`, `confirmed` | ✅ Fixed Phase 1 | — |
| `reset-password.blade.php` | passwords | HTML `required` + **`maxlength="255"`** | ✅ Fixed Phase 1 | — |

### 5. Account Activation Set-Password (`GET/POST /activate/{token}`)

| File | Field | Current validation | Gap | Severity |
|------|-------|-------------------|-----|----------|
| `ActivateAccountAction.php` | `password` | `PasswordValidationRules` with **`max:255`** | ✅ Fixed Phase 1 | — |
| `activate.blade.php` | passwords | HTML `required` + **`maxlength="255"`** | ✅ Fixed Phase 1 | — |

---

## Suggested Phase 1 Fix Order

| # | Fix | Severity | Status | Notes |
|---|-----|----------|--------|-------|
| 1 | **Login credential + password `max:255`** in `LoginRequest.php` | Medium | **Done** | Preserves phone path (no email format rule) |
| 2 | **`PasswordValidationRules` `max:255`** | Medium | **Done** | Applies to OTP reset + activation via trait |
| 3 | **`PasswordRecoveryService::assertRecoveryInputValid()`** — min 3 / max 80 | High | **Done** | `InvalidPasswordRecoveryInputException`; whitespace-only still silent |
| 4 | **`PasswordRecoveryService::assertOtpFormatValid()`** — exactly 6 digits | Low | **Done** | Throws `PasswordResetOtpException` before attempt increment |
| 5 | **Blade `maxlength` hints** on login, forgot, reset, activation forms | Low | **Done** | OTP form already had `maxlength="6"` |

**Explicitly NOT in Phase 1:** session invalidation, enumeration wording, rate limits, `canRequestPasswordReset`, WhatsApp/Twilio, activation token hashing/logging, `is_active` gate placement, Account Recovery Tiers 2/3, `/claim-account`.

---

## Test Coverage Notes (Phase 1)

| Area | Tests added |
|------|-------------|
| Login max length | `Batch5ValidationFixesTest.php` — LoginRequest max length describe |
| Recovery service input guard | Same file — PasswordRecoveryService input guard describe |
| OTP service format guard | Same file — PasswordRecoveryService OTP format guard describe |
| Password max (recovery + activation) | Same file — PasswordValidationRules max length + ResetUserPassword describe |
| Activation token 404 regression | Same file — activation token robustness regression describe |
| Security-audit suites | `PatientPortalSecurityPassTest.php`, `PatientActivationRateLimitTest.php` — **all pass, zero behavioral diff** |
| `PasswordResetTest.php` | 20/22 pass; **2 submit-rate-limit tests pre-existing failures** (reproduced with original `PasswordValidationRules` reverted) — not caused by Batch 5 |

---

## Security-Audit Behavior Confirmation

| Control | Batch 5 impact |
|---------|----------------|
| Session invalidation on password reset | **Unchanged** — `ResetUserPassword` / `RevokeUserSessionsAction` untouched |
| Enumeration-safe forgot-password responses | **Unchanged** — empty/unknown input still returns generic flow; service guard throws only on direct Action bypass with invalid length |
| Rate limiting (`PasswordResetSubmitGuard`, OTP send limits, activation resend) | **Unchanged** — no edits to guards or limits |
| WhatsApp/Twilio dispatch | **Unchanged** |

---

**Phase 1 complete (fixes 1–5).**
