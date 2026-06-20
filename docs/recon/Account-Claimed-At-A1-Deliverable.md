# Task A1 — `account_claimed_at` (claim on first login)

**Date:** 2026-06-20  
**Scope:** Add nullable `users.account_claimed_at`, stamp on first patient/guardian login, audit once. No authorization or identity-lock changes.

---

## Task 0 — Recon findings

### 1. Login entry point (single choke point)

All successful web logins flow through **Laravel Fortify** at `POST /login`:

| Step | File |
|------|------|
| Credential validation | `app/Providers/FortifyServiceProvider.php` → `Fortify::authenticateUsing()` |
| Post-auth redirect + side effects | `app/Core/Auth/Responses/LoginResponse.php` → `toResponse()` |
| 2FA completion | `app/Core/Auth/Responses/TwoFactorLoginResponse.php` → delegates to `LoginResponse::toResponse()` |

**Auth paths that produce a patient/guardian session:**

| Path | Status | Reaches `LoginResponse`? |
|------|--------|--------------------------|
| Email + password (`POST /login`) | Live | Yes |
| Phone + password (`POST /login`, same endpoint) | Live | Yes |
| Two-factor challenge (admin/therapist with 2FA) | Live | Yes (via `TwoFactorLoginResponse`) |
| OTP / SMS-code login | Not implemented | Columns exist on `users`; no route/handler |
| Magic link | Not present | — |
| Admin impersonation | Not present | — |
| `actingAs()` in tests | Test-only | Bypasses login (expected) |

**Conclusion:** One production choke point — `LoginResponse::toResponse()` after Fortify authenticates and `$request->user()` is resolved. Session is fully established before `toResponse()` runs.

### 2. Patient / guardian identification

- Role enum: `UserRole::Patient` (`users.role = 'patient'`).
- `User::isPatient()` → `$this->role === UserRole::Patient`.
- **Guardians are not a separate role.** Guardian-only users are `role = patient` with zero `patients` rows; they log in via phone and access the patient panel through `guardian_patients` links.
- Therapists: `UserRole::Therapist` / `isTherapist()`. Admins: `UserRole::Admin` / `isAdmin()`.
- Stamp condition: `$user->role === UserRole::Patient` (covers patients and guardians).

### 3. Migration & cast convention

- Pattern: `2026_MM_DD_NNNNNN_description.php` (e.g. `2026_06_20_000002_…`).
- Datetime casts on `User`: `'datetime'` string (not `immutable_datetime`) — see `activated_at`, `portal_enabled_at`, `last_login_at`.
- Casts declared in `User::casts()` method (Laravel 11+ style).

### 4. Strict schema / column-set tests

| File | Assertion | Update needed? |
|------|-----------|----------------|
| `tests/Unit/Domains/Patients/Actions/Patient/BloodTypeTest.php` | `users` contains `blood_type` only | No |
| Other `Schema::getColumnListing` usages | `patients`, `medication_history`, etc. — not full `users` set | No |

No full `users` column inventory test found.

### 5. Backfill decision

No backfill. Existing active patients remain `account_claimed_at = null` until their next login. `account_activated = true` does not imply claimed under the new model.

---

## Task 1 — Migration

**File:** `database/migrations/2026_06_20_000002_add_account_claimed_at_to_users_table.php`

- Adds nullable `timestamp('account_claimed_at')` after `portal_enabled_at`.
- **Model:** `app/Domains/Users/Models/User.php` — added to `$fillable` and `casts()` as `'datetime'`.

---

## Task 2 — Stamp on first login

**File:** `app/Core/Auth/Responses/LoginResponse.php`

New private method `claimAccountIfUnclaimed()`:

- Called in `toResponse()` when `$user->role === UserRole::Patient`, after `is_active` / device checks, before `activatePatientOnFirstLogin()`.
- Guarded update: `WHERE id = ? AND account_claimed_at IS NULL` — race-safe, idempotent.
- Audit via `IAuditLogService::log()` with action **`patient.account_claimed`**, actor = logging-in user.
- Wrapped in try/catch so claim failure never blocks redirect (matches `activatePatientOnFirstLogin` pattern).

**Not changed:** `account_activated`, identity-edit permissions, therapist profile UI, 2-hour phone window.

---

## Task 3 — Tests

**File:** `tests/Feature/Auth/AccountClaimedAtTest.php`

| Case | Result |
|------|--------|
| New patient → `account_claimed_at` null before login | Covered |
| First login stamps ~`now()` (`Carbon::setTestNow`) | Covered |
| Second login leaves timestamp unchanged | Covered |
| Therapist login → no stamp | Covered |
| Admin login → no stamp | Covered |
| Guardian-only first login → stamped | Covered |
| Audit `patient.account_claimed` written once | Covered |

**Schema tests:** none required updating.

**Full suite:** 1244 passed (8086 assertions), 0 failed — exit code 0.

---

## Choke-point confirmation

Exactly **one** production login choke point used: `LoginResponse::toResponse()`.  
`TwoFactorLoginResponse` reuses it; no duplicate stamp logic elsewhere.

---

## Related fields (unchanged)

| Field | Purpose |
|-------|---------|
| `account_activated` | Portal activation flip on first login (existing) |
| `is_active` | Access gate for all roles |
| `portal_enabled_at` | UI audit timestamp when admin enabled portal |
| `account_claimed_at` | **New** — first successful portal login (A1) |
