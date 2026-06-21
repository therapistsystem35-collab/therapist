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

---

## Failures (10)

### 1. Patient Portal — SmsChannel exception type

**File:** `tests/Feature/Domains/PatientPortal/ActivationScaffoldingTest.php:172`  
**Test:** `SmsChannel → it logs SystemError and throws SmsDeliveryException on TwilioException`

**Error:** Expected `SmsDeliveryException`, got generic `Error`.

**Cause:** Twilio failure path does not throw the expected domain exception.

---

### 2. Patient Portal — Admin activation UI copy (ActivationScaffoldingTest)

**File:** `tests/Feature/Domains/PatientPortal/ActivationScaffoldingTest.php:487`  
**Test:** `Admin PatientDetail — portal activation section (B2) → it shows activation section for patients without legacy resend controls`

**Error:** Page HTML does not contain `"Activate patient portal access"`.

**Cause:** Admin `PatientDetail` activation section label/copy missing or changed.

---

### 3. Patient Portal — Admin activation UI copy (PatientActivationConfirmTest)

**File:** `tests/Feature/Domains/PatientPortal/PatientActivationConfirmTest.php:237`  
**Test:** `B2 — admin PatientDetail activation section → it renders activation section with send button and no legacy resend controls`

**Error:** Same as #2 — missing `"Activate patient portal access"`.

**Cause:** Same UI/copy mismatch on admin patient detail page.

---

### 4. Patient Portal — Rate limit on physio resend

**File:** `tests/Feature/Domains/PatientPortal/PatientActivationRateLimitTest.php:163`  
**Test:** `Activation resend UI — rate limit surfacing → it surfaces rate limit when resendActivationLinkFromMenu is called twice`

**Error:** `portalActivationRateLimitError` is `''` instead of  
`'Activation link already sent recently. Please wait before resending.'`

**Cause:** Rate-limit message not set on second `resendActivationLinkFromMenu` call.

---

### 5. Patient Portal — Rate limit on admin send

**File:** `tests/Feature/Domains/PatientPortal/PatientActivationRateLimitTest.php:183`  
**Test:** `Activation resend UI — rate limit surfacing → it surfaces rate limit on admin PatientDetail sendActivationLink`

**Error:** Same as #4 — empty string instead of rate-limit message.

**Cause:** Rate-limit message not set on second `sendActivationLink` call.

---

### 6. Patient Portal — Resend does not enable portal

**File:** `tests/Feature/Domains/PatientPortal/PatientActivationResendTest.php:41`  
**Test:** `Physio 3-dot menu — resend activation link → it sends activation SMS when account is unclaimed`

**Error:** `portal_enabled_at` is `null` after resend (expected timestamp).

**Cause:** `resendActivationLinkFromMenu` does not persist portal activation state.

---

### 7. Analytics — Excel export class missing

**File:** `tests/Feature/Filament/Physio/AnalysisInactivePatientsTest.php:121`  
**Test:** `it exports inactive patients with the expected headings and full row count`

**Error:** `Interface "Maatwebsite\Excel\Concerns\FromCollection" not found`  
**Location:** `app/Domains/Analytics/Exports/InactivePatientsExport.php:17`

**Cause:** `maatwebsite/excel` package not installed or not autoloaded in the test container.

---

### 8. Analytics — Excel export class missing (duplicate)

**File:** `tests/Feature/Filament/Physio/AnalysisInactivePatientsTest.php:161`  
**Test:** `it exports inactive patients from live data independent of the widget`

**Error:** Same as #7.

**Cause:** Same missing Excel dependency.

---

### 9. Physio PatientProfile — Soft deletes on users

**File:** `tests/Feature/Filament/Physio/PatientProfilePageTest.php:193`  
**Test:** `Physio PatientProfile — portal identity field locks → it renders an editable input for a blank field on an unclaimed account`

**Error:** `SQLSTATE[42703]: Undefined column: column users.deleted_at does not exist`

**Cause:** Code or model expects `SoftDeletes` on `users`, but the column is missing in the test DB schema.

---

### 10. Physio Settings — Password rate limit

**File:** `tests/Feature/Filament/Physio/SettingsPageTest.php:138`  
**Test:** `it rate limits therapist password change attempts to two per hour`

**Error:** `Hash::check('second-new-password', $user->password)` returned `false` (expected `true`).

**Cause:** Second password change within the rate-limit window was blocked or not applied; third attempt behavior untested as assertion failed early.

---

## Grouped by area

| Area | Failed | Likely fix |
|------|-------:|------------|
| Patient portal activation UI / resend / rate limits | 6 | Align admin/physio activation copy, rate-limit property, `portal_enabled_at` on resend |
| Analytics Excel export | 2 | Install `maatwebsite/excel` or guard export when package absent |
| User schema (soft deletes) | 1 | Add `deleted_at` migration to `users` or remove soft-delete scope |
| Physio settings rate limit | 1 | Review password-change rate limiter vs. test expectations |

---

## Notes

- 1303 tests passed; failures are isolated to patient portal activation, inactive-patient export, user soft deletes, and physio password rate limiting.
- Re-run: `docker compose exec app php artisan test`
