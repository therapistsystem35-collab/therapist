# [02] Artisan Test Report — 2026-07-04

**Command:** `docker compose exec app php artisan test`  
**Run ended:** 2026-07-04 13:55 UTC  
**Duration:** 215s (~3.6 min)  
**Exit code:** 1 (27 failures)

**Context:** `PatientSeeder` refactored to match the demo seeder chain (`SubscriptionPlanSeeder` → `DemoTherapistAccountSeeder` → `PatientSeeder`) and the `therapist_id` → `users.id` ownership model from [`docs/sweid/database/[03] 2026-07-02-therapist-id-fk-audit.md`](../database/[03]%202026-07-02-therapist-id-fk-audit.md).

## Summary

| Result | Count |
|--------|------:|
| Passed | 1536 |
| Failed | 27 |
| Assertions | 9116 |

---

## Seeder changes (this session)

| File | Change |
|------|--------|
| `database/seeders/PatientSeeder.php` | Resolves demo therapist via `DemoTherapistAccountSeeder::DEMO_THERAPIST_EMAIL` and stores `users.id` in `patients.therapist_id`; adds `DEMO_PATIENT_EMAIL` constant; keeps demo cases, documents, and notifications |
| `database/seeders/DatabaseSeeder.php` | Calls `SubscriptionPlanSeeder` and `DemoTherapistAccountSeeder` before `PatientSeeder` (replaces inline therapist/profile creation) |
| `database/seeders/DemoTherapistAccountSeeder.php` | New — seeds `physio@example.com`, profile, and starter subscription |
| `database/seeders/SubscriptionPlanSeeder.php` | New — seeds default subscription plans |

---

## Failures (27)

### 1. `patients.therapist_id` FK — factories/tests still use profile IDs (18) — **RESOLVED**

**Error:** `SQLSTATE[23503]: Foreign key violation … Key (therapist_id)=(…) is not present in table "users"`

**Affected tests (all passing as of 2026-07-06):**

| File | Area |
|------|------|
| `tests/Unit/Domains/Therapists/Actions/CheckTherapistDeletableActionTest.php` | Therapists |
| `tests/Feature/Domains/PatientPortal/PatientActivationConfirmTest.php` | Patient portal (multiple) |
| `tests/Feature/Domains/PatientPortal/PatientActivationRateLimitTest.php` | Patient portal (multiple) |
| `tests/Feature/Domains/PatientPortal/PhaseDReportsAccessAndNotificationTest.php` | Patient portal (multiple) |
| `tests/Feature/Filament/Admin/AdminPatientsPageTest.php` | Admin Filament |
| `tests/Feature/Filament/Patient/PatientDashboardTest.php` | Patient Filament |

**Cause:** Test helpers and/or `PatientFactory` assigned `therapist_id` from `therapist_profiles.id` instead of `users.id` after the FK migration.

**Fix applied:** `PatientFactory` now uses `TherapistProfile::factory()->create()->user_id`; test helpers (`makePatient`, `makeB2Patient`, `dashboardPatient`, `rateLimitPatientSetup`, etc.) pass `$profile->user_id`; docblock added to `makePatient()`; regression test added in `MigratePatientsTherapistIdToUsersTest.php`.

---

### 2. Auth — login lockout message (1) — **RESOLVED**

**File:** `tests/Feature/Auth/LoginLockoutTest.php`  
**Test:** `it throttles credential spraying by IP across non-existent emails`

**Error:** Throttle message string mismatch on repeated failed logins.

**Cause:** Lockout copy or rate-limiter key changed; test expectation not updated.

**Fix applied:** Verified passing (2026-07-06). IP spray limiter in `FortifyServiceProvider` (`login-ip:{ip}`, 10/min) returns `trans('auth.throttle')` on the 11th attempt. Hardened test with `assertSessionDoesntHaveErrors('email')` to confirm throttle path vs generic auth failure.

---

### 3. Auth — password reset rate limit (2) — **RESOLVED**

**File:** `tests/Feature/Auth/PasswordResetTest.php`  
**Tests:**

- `submit password reset is throttled after five attempts within fifteen minutes`
- `submit rate limit response is identical for valid and invalid tokens when bucket exhausted`

**Error:** Response errors array does not contain `'Too many reset attempts. Please wait before trying again.'`

**Cause:** Password-reset throttle not firing or message key changed.

**Fix applied:** Verified passing (2026-07-06). `PasswordResetSubmitGuard` + `ResetPasswordController` return `$errors['email']` with `RATE_LIMIT_MESSAGE` on the 6th submit. Extracted `passwordResetMismatchPayload()` and `exhaustPasswordResetSubmitLimit()` helpers to reduce duplication.

---

### 4. Patient portal — activation rate limit (3)

**File:** `tests/Feature/Domains/PatientPortal/PatientActivationRateLimitTest.php`  
**Tests:**

- `ActivationRateLimitException` not thrown on second send within window
- `portalActivationRateLimitError` empty instead of `'Activation link already sent recently. Please wait before resending.'` (physio menu + admin detail)

**Cause:** Rate-limit guard not applied or error property not set on resend paths.

---

### 5. Storage — quota validation (2)

**File:** `tests/Feature/Domains/Batch3ValidationFixesTest.php`  
**Tests:**

- `QuotaBelowCurrentUsageException` not thrown when lowering quota below current usage
- Livewire assertion `assertSet('showQuotaError', true)` failed

**Cause:** Storage quota downgrade validation or UI error surfacing not wired.

---

### 6. Guardian lifecycle count (1)

**File:** `tests/Feature/Domains/Patients/PhaseEGuardianLifecycleTest.php`  
**Test:** Phase E guardian lifecycle — expected count `2`, got `3`

**Cause:** Extra guardian link row created (duplicate insert or changed lifecycle).

---

### 7. Analytics — inactive patients export (1)

**File:** `tests/Feature/Filament/Physio/AnalysisInactivePatientsTest.php:158`  
**Test:** `it exports inactive patients with the expected headings and full row count`

**Error:** `flagged_count` is `0`, expected `1`.

**Cause:** Inactive-patient detection query or cache not flagging seeded patient.

---

### 8. Physio exercises — admin access (1)

**File:** `tests/Feature/Filament/Physio/ExercisesPageTest.php:419`  
**Test:** `it forbids admin from viewing physio exercise details`

**Error:** Expected HTTP 403, received 302 (redirect).

**Cause:** Admin is redirected instead of forbidden on physio exercise detail URL.

---

## Grouped by area

| Area | Failed | Likely fix |
|------|-------:|------------|
| `therapist_id` FK / factories & test helpers | 18 | Use `users.id` everywhere for `patients.therapist_id` |
| Patient portal activation rate limits | 3 | Wire `ActivationRateLimitException` and UI error property |
| Auth rate limiting (login + password reset) | 3 | Align throttle messages and limiter keys with tests |
| Storage quota validation | 2 | Enforce `QuotaBelowCurrentUsageException` + Livewire error state |
| Analytics inactive patients | 1 | Fix inactive-patient query / widget cache |
| Guardian lifecycle | 1 | Review duplicate guardian link creation |
| Physio exercise authorization | 1 | Return 403 for admin on physio exercise detail |

---

## Notes

- 1536 tests passed; the dominant failure cluster (18/27) is the `therapist_id` → `users.id` migration not yet reflected in factories and portal/Filament test setup.
- Seeder chain is now idempotent and aligned with `DemoTherapistAccountSeeder` + subscription prerequisites.
- Re-run: `docker compose exec app php artisan test`
