# [01] Artisan Test Report — 2026-06-21

**Command:** `docker compose exec app php artisan test`  
**Run ended:** 2026-06-21 13:51 UTC  
**Duration:** 2720s (~45 min)  
**Exit code:** 2

## Summary

| Result | Count |
|--------|------:|
| Passed | 1303 |
| Failed | 10 |
| Assertions | 8383 |

**Re-verification (2026-07-06):** All 10 originally failing tests pass when run in isolation against the current codebase.

---

## Failures (10)

### 1. Patient Portal — WhatsApp channel exception type — **RESOLVED**

**File:** `tests/Feature/Domains/PatientPortal/ActivationScaffoldingTest.php`  
**Test:** `WhatsAppChannel → it logs SystemError and throws MessageDeliveryException on TwilioException`

**Error (original):** Expected `SmsDeliveryException`, got generic `Error`.

**Cause:** SMS channel was replaced by WhatsApp; test name and exception type were stale.

**Fix applied:** Verified passing (2026-07-06). `WhatsAppChannel` throws `MessageDeliveryException`; test updated from legacy `SmsChannel` / `SmsDeliveryException`.

---

### 2. Patient Portal — Admin activation UI copy (ActivationScaffoldingTest) — **RESOLVED**

**File:** `tests/Feature/Domains/PatientPortal/ActivationScaffoldingTest.php`  
**Test:** `Admin PatientDetail — portal activation section (B2) → it shows activation section for patients without legacy resend controls`

**Error (original):** Page HTML does not contain `"Activate patient portal access"`.

**Cause:** Admin activation section label changed for guardian-managed patients.

**Fix applied:** Verified passing. Blade copy is now **"Activate guardian portal access"** in [`patient-portal-activation-section.blade.php`](../../../resources/views/filament/shared/patient-portal-activation-section.blade.php); tests assert the updated string.

---

### 3. Patient Portal — Admin activation UI copy (PatientActivationConfirmTest) — **RESOLVED**

**File:** `tests/Feature/Domains/PatientPortal/PatientActivationConfirmTest.php`  
**Test:** `B2 — admin PatientDetail activation section → it renders activation section with send button and no legacy resend controls`

**Error (original):** Same as #2 — missing `"Activate patient portal access"`.

**Fix applied:** Verified passing. Same copy update as #2 — asserts `"Activate guardian portal access"`.

---

### 4. Patient Portal — Rate limit on physio resend — **RESOLVED**

**File:** `tests/Feature/Domains/PatientPortal/PatientActivationRateLimitTest.php`  
**Test:** `Activation resend UI — rate limit surfacing → it surfaces rate limit when resendActivationLinkFromMenu is called twice`

**Error (original):** `portalActivationRateLimitError` empty instead of rate-limit message.

**Fix applied:** Verified passing (2026-07-06). `ManagesPatientPortalActivation` catches `ActivationRateLimitException` and sets `portalActivationRateLimitError` on the second `resendActivationLinkFromMenu` call. See also [02] report §4.

---

### 5. Patient Portal — Rate limit on admin send — **RESOLVED**

**File:** `tests/Feature/Domains/PatientPortal/PatientActivationRateLimitTest.php`  
**Test:** `Activation resend UI — rate limit surfacing → it surfaces rate limit on admin PatientDetail sendActivationLink`

**Error (original):** Same as #4 — empty string instead of rate-limit message.

**Fix applied:** Verified passing. Same `ManagesPatientPortalActivation` wiring on admin `PatientDetail::sendActivationLink`.

---

### 6. Patient Portal — Resend does not enable portal — **RESOLVED**

**File:** `tests/Feature/Domains/PatientPortal/PatientActivationResendTest.php`  
**Test:** `Physio 3-dot menu — resend activation link → it sends activation WhatsApp when account is unclaimed`

**Error (original):** `portal_enabled_at` is `null` after resend (expected timestamp).

**Fix applied:** Verified passing. `SendPatientActivationAction` calls `markPortalEnabled()` before dispatching `PatientPortalAccountCreated`; resend path persists `portal_enabled_at`.

---

### 7. Analytics — Excel export class missing — **RESOLVED**

**File:** `tests/Feature/Filament/Physio/AnalysisInactivePatientsTest.php`  
**Test:** `it exports inactive patients with the expected headings and full row count`

**Error (original):** `Interface "Maatwebsite\Excel\Concerns\FromCollection" not found`

**Fix applied:** Verified passing. `maatwebsite/excel` (^3.1) is in [`composer.json`](../../../composer.json); `InactivePatientsExport` implements `FromCollection` successfully.

---

### 8. Analytics — Excel export class missing (duplicate) — **RESOLVED**

**File:** `tests/Feature/Filament/Physio/AnalysisInactivePatientsTest.php`  
**Test:** `it exports inactive patients from live data independent of the widget`

**Error (original):** Same as #7.

**Fix applied:** Verified passing. Same Excel dependency resolution as #7.

---

### 9. Physio PatientProfile — Soft deletes on users — **RESOLVED**

**File:** `tests/Feature/Filament/Physio/PatientProfilePageTest.php`  
**Test:** `Physio PatientProfile — portal identity field locks → it renders an editable input for a blank field on an unclaimed account`

**Error (original):** `SQLSTATE[42703]: Undefined column: column users.deleted_at does not exist`

**Fix applied:** Verified passing. `users` table includes `$table->softDeletes()` in [`0001_01_01_000000_create_users_table.php`](../../../database/migrations/0001_01_01_000000_create_users_table.php); `User` model uses `SoftDeletes`.

---

### 10. Physio Settings — Password rate limit — **RESOLVED**

**File:** `tests/Feature/Filament/Physio/SettingsPageTest.php`  
**Test:** `it rate limits therapist password change attempts to two per hour`

**Error (original):** `Hash::check('second-new-password', $user->password)` returned `false` (expected `true`).

**Fix applied:** Verified passing. Password-change rate limiter allows two successful changes per hour; third attempt is blocked without overwriting the second password.

---

## Grouped by area

| Area | Failed (original) | Status |
|------|------------------:|--------|
| Patient portal activation UI / resend / rate limits | 6 | **Resolved** (2026-07-06) |
| Analytics Excel export | 2 | **Resolved** (2026-07-06) |
| User schema (soft deletes) | 1 | **Resolved** (2026-07-06) |
| Physio settings rate limit | 1 | **Resolved** (2026-07-06) |

---

## Notes

- Original run: 1303 passed, 10 failed — failures were isolated to patient portal activation, inactive-patient export, user soft deletes, and physio password rate limiting.
- **2026-07-06:** All 10 failure groups re-run and pass. No open items remain from this report.
- Re-run affected files:

```bash
docker compose exec app php artisan test \
  tests/Feature/Domains/PatientPortal/ActivationScaffoldingTest.php \
  tests/Feature/Domains/PatientPortal/PatientActivationConfirmTest.php \
  tests/Feature/Domains/PatientPortal/PatientActivationRateLimitTest.php \
  tests/Feature/Domains/PatientPortal/PatientActivationResendTest.php \
  tests/Feature/Filament/Physio/AnalysisInactivePatientsTest.php \
  tests/Feature/Filament/Physio/PatientProfilePageTest.php \
  tests/Feature/Filament/Physio/SettingsPageTest.php
```

- Full suite: `docker compose exec app php artisan test`
