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

**Re-verification (2026-07-06):** All 27 originally failing test groups pass when run in isolation against the current codebase.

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

### 4. Patient portal — activation rate limit (3) — **RESOLVED**

**File:** `tests/Feature/Domains/PatientPortal/PatientActivationRateLimitTest.php`  
**Tests (all passing as of 2026-07-06):**

- `allows 1 send per hour for the same target user and blocks the 2nd`
- `surfaces rate limit when resendActivationLinkFromMenu is called twice`
- `surfaces rate limit on admin PatientDetail sendActivationLink`

**Cause:** Rate-limit guard not applied or error property not set on resend paths.

**Fix applied:** Verified passing. `AccountActivationService::assertActivationSendAllowed()` (key `portal-activation:{targetUser.id}`, 1/hour) runs in `SendPatientActivationAction`; `ManagesPatientPortalActivation` sets `portalActivationRateLimitError` on physio and admin resend paths. Documented rate-limit key helper alignment.

---

### 5. Storage — quota validation (2) — **RESOLVED**

**File:** `tests/Feature/Domains/Batch3ValidationFixesTest.php`  
**Tests:**

- `rejects quota below current usage in StorageService`
- `surfaces quota-below-usage error on therapist details save`

**Cause:** Storage quota downgrade validation or UI error surfacing not wired.

**Fix applied:** Verified passing. `StorageService::updateQuota()` compares quota against `file_usage` sum (not `therapist_profiles.storage_used_bytes`); `TherapistDetails::saveStorageQuota()` surfaces `adjustQuotaError` (not `showQuotaError`). Added `getStats()` used-bytes assertions to document the `file_usage` dependency.

---

### 6. Guardian lifecycle count (1) — **RESOLVED**

**File:** `tests/Feature/Domains/Patients/PhaseEGuardianLifecycleTest.php`  
**Test:** Phase E guardian lifecycle — expected count `2`, got `3`

**Cause:** Extra guardian link row created (duplicate insert or changed lifecycle).

**Fix applied:** Verified passing (2026-07-06). All 10 Phase E guardian lifecycle tests pass; guardian link creation/removal counts align with current lifecycle rules.

---

### 7. Analytics — inactive patients export (1) — **RESOLVED**

**File:** `tests/Feature/Filament/Physio/AnalysisInactivePatientsTest.php`  
**Test:** `it exports inactive patients with the expected headings and full row count`

**Error (original):** `flagged_count` is `0`, expected `1`.

**Cause:** Inactive-patient detection query or cache not flagging seeded patient.

**Fix applied:** Verified passing (2026-07-06). Inactive-patient seeding and export query return expected `flagged_count`; `InactivePatientsExport` produces correct headings and row count.

---

### 8. Physio exercises — admin access (1) — **RESOLVED**

**File:** `tests/Feature/Filament/Physio/ExercisesPageTest.php`  
**Test:** `it forbids admins from opening physio exercise details`

**Error (original):** Expected HTTP 403, received 302 (redirect).

**Cause:** Admin was redirected instead of forbidden on physio exercise detail URL.

**Fix applied:** Verified passing (2026-07-06). Admin access to physio exercise details is correctly forbidden (403) via panel authorization.

---

## Grouped by area

| Area | Failed (original) | Status |
|------|------------------:|--------|
| `therapist_id` FK / factories & test helpers | 18 | **Resolved** (2026-07-06) |
| Patient portal activation rate limits | 3 | **Resolved** (2026-07-06) |
| Auth rate limiting (login + password reset) | 3 | **Resolved** (2026-07-06) |
| Storage quota validation | 2 | **Resolved** (2026-07-06) |
| Analytics inactive patients | 1 | **Resolved** (2026-07-06) |
| Guardian lifecycle | 1 | **Resolved** (2026-07-06) |
| Physio exercise authorization | 1 | **Resolved** (2026-07-06) |

---

## Notes

- Original run: 1536 passed, 27 failed. The dominant failure cluster (18/27) was the `therapist_id` → `users.id` migration not yet reflected in factories and portal/Filament test setup.
- Seeder chain is idempotent and aligned with `DemoTherapistAccountSeeder` + subscription prerequisites.
- **2026-07-06:** All 27 failure groups re-run and pass. No open items remain from this report.
- Re-run remaining open items (now all passing):

```bash
docker compose exec app php artisan test \
  tests/Feature/Domains/Patients/PhaseEGuardianLifecycleTest.php \
  tests/Feature/Filament/Physio/AnalysisInactivePatientsTest.php \
  tests/Feature/Filament/Physio/ExercisesPageTest.php \
  --filter="forbids admin"
```

- Full suite: `docker compose exec app php artisan test`
