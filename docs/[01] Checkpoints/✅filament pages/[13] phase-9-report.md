# Phase 9 report — Policy sweep for domains touched (hardening)

**Date:** 2026-09-12  
**Status:** ✅ Complete  
**Plan:** `[01] phased-fat-pages-plan.md` Phase 9

---

## Executive Summary

Phase 9 closes the authorization hardening loop for all domains touched during the fat Filament pages refactoring (Phases 1 through 8). It guarantees that no fat-page domain relies solely on "panel middleware" for security, eliminates ad-hoc toast suppression of authorization failures, confirms that every mutation across all fat pages invokes `$this->authorize(...)`, and provides end-to-end cross-tenant IDOR (Insecure Direct Object Reference) protection test coverage.

---

## 1. Domain Policy Audit & AppServiceProvider Registration

Every domain touched across Phases 1–8 was verified to have its Policy class implemented and bound via `Gate::policy(...)` in `app/Providers/AppServiceProvider.php`:

| Domain | Model | Policy Class | AppServiceProvider Binding |
|--------|-------|--------------|-----------------------------|
| **Appointments** | `AppointmentSchedule` | `App\Domains\Appointments\Policies\AppointmentPolicy` | Registered |
| **Sessions** | `WorkoutSession` | `App\Domains\Sessions\Policies\WorkoutSessionPolicy` | Registered |
| **Injuries (Cases)** | `Injury` | `App\Domains\Injuries\Policies\InjuryPolicy` | Registered |
| **Finance** | `Transaction` | `App\Domains\Finance\Policies\TransactionPolicy` | Registered |
| **Finance** | `TransactionCategory` | `App\Domains\Finance\Policies\TransactionCategoryPolicy` | Registered |
| **Therapists** | `TherapistProfile` | `App\Domains\Therapists\Policies\TherapistProfilePolicy` | Registered |
| **Therapists** | `QuotaLimit` | `App\Domains\Therapists\Policies\QuotaLimitPolicy` | Registered |
| **Therapists** | `TherapistLocation` | `App\Domains\Therapists\Policies\TherapistLocationPolicy` | Registered |
| **Exports** | `PhysioExportRequest` | `App\Domains\Exports\Policies\PhysioExportRequestPolicy` | Registered |
| **Exports** | `TherapistExportRequest` | `App\Domains\Exports\Policies\TherapistExportRequestPolicy` | Registered |
| **Storage** | `FileUsage` | `App\Domains\Storage\Policies\FileUsagePolicy` | Registered |
| **Patients** | `Patient` | `App\Domains\Patients\Policies\PatientPolicy` | Registered |

All 41 unit policy tests across all domain directories run and pass cleanly (`tests/Unit/Domains/*/Policies/`).

---

## 2. Elimination of Ad-Hoc `notifyUnauthorized` in `IncomeStatement.php`

In `app/Filament/Physio/Pages/Finance/IncomeStatement.php`:
- **Problem:** When an unauthorized mutation was attempted on a transaction or custom category, the component caught `AuthorizationException` and called a private `$this->notifyUnauthorized()` helper, suppressing the exception with a warning toast rather than raising an HTTP 403 authorization failure.
- **Remediation:**
  - Removed all `catch (AuthorizationException) { $this->notifyUnauthorized(); }` blocks from `saveCategoryForm`, `deleteCustomCategory`, `submitEditTransactionFromClient`, and `deleteTransaction`.
  - Added explicit re-throw handlers (`catch (AuthorizationException $e) { throw $e; }`) before any generic `catch (Throwable $e)` so security rejections are never masked as generic save errors.
  - Deleted the private `notifyUnauthorized()` method entirely.
  - Added feature tests to `IncomeStatementPageTest.php` asserting that cross-tenant mutations on transactions and categories return HTTP 403 (`assertForbidden()`).

---

## 3. Fat Pages Write Mutation Authorization Verification

Every write mutation across all fat pages touched in earlier phases was verified to enforce `$this->authorize(...)` checks:

- **`PatientsList.php` & `Admin/Patients.php`:**
  - `create`: `$this->authorize('create', Patient::class)`
  - `update`: `$this->authorize('update', $patient)`
  - `link` / `unlink`: `$this->authorize('update', $patient)`
  - `forceDelete`: `$this->authorize('forceDelete', $patient)`
- **`ManagesPatientSubjectiveSections.php`:**
  - `saveSubjectiveSection`: `$this->authorize('update', $patient)`
- **`Appointments.php` & `ManagesAppointmentDetail.php`:**
  - `saveAppointment`: `$this->authorize('create', AppointmentSchedule::class)`
  - `completeAppointment`, `cancelAppointment`, `markNoShow`, `rescheduleToActive`: `$this->authorize('update', $appointment)`
  - `deleteAppointment`: `$this->authorize('delete', $appointment)`
  - `rescheduleFromCalendar`, `resizeFromCalendar`: `$this->authorize('update', $appointment)`
- **`TherapistDetails.php`:**
  - `assignPlan`: `$this->authorize('assignPlan', $profile)`
  - `saveQuotaLimit`: `$this->authorize('create', QuotaLimit::class)`
  - `deleteQuotaLimit`: `$this->authorize('delete', $quotaLimit)`
  - `saveTherapistProfile`: `$this->authorize('update', $profile)`
  - `generateActivationToken`: `$this->authorize('create', AccountActivationToken::class)`
  - `exportTherapistHistory`: `$this->authorize('create', TherapistExportRequest::class)`
- **`IncomeStatement.php`:**
  - `mount`: `$this->authorize('viewStatement', Transaction::class)`
  - `submitEditTransactionFromClient`: `$this->authorize('update', $transaction)`
  - `deleteTransaction`: `$this->authorize('delete', $transaction)`
  - `saveCategoryForm` (create): `$this->authorize('create', TransactionCategory::class)`
  - `saveCategoryForm` (update): `$this->authorize('update', $category)`
  - `deleteCustomCategory`: `$this->authorize('delete', $category)`
- **`PatientCaseDetail.php` & `CaseSessionPanel.php`:**
  - `mount`: `$this->authorize('view', $injury)`
  - `saveCase`: `$this->authorize('update', $injury)`
  - `closeCase`: `$this->authorize('close', $injury)`
  - `reopenCase`: `$this->authorize('reopen', $injury)`
  - `deleteCase`: `$this->authorize('delete', $injury)`
  - `createSession`: `$this->authorize('create', WorkoutSession::class)`
  - `saveSession`, `recordSessionPayment`: `$this->authorize('update', $session)`
  - `deleteSession`: `$this->authorize('delete', $session)`
- **`PatientMedicalHistory.php` & `ManagesPatientMedications.php`:**
  - `mount`: `$this->authorize('view', $patient)`
  - `saveMedications`, `saveSubjectiveSection`: `$this->authorize('update', $patient)`
  - `uploadDocument`: `$this->authorize('create', FileUsage::class)`
  - `deleteDocument`: `$this->authorize('delete', $fileUsage)`
- **`Settings.php`:**
  - `saveProfile`: `$this->authorize('updateProfile', $user)`
  - `saveSecurity`: `$this->authorize('updatePassword', $user)`
  - `saveLocation`: `$this->authorize('update', $profile)`
  - `saveReminderSettings`: `$this->authorize('update', $profile)`
  - `deleteLocation`, `setDefaultLocation`: `$this->authorize('update', $profile)`

---

## 4. Cross-Tenant IDOR Feature Test Suite

Created a dedicated feature test file at `tests/Feature/Security/CrossTenantIdorProtectionTest.php` with 7 comprehensive multi-assertion tests verifying that an intruding therapist cannot mutate or access records owned by another therapist:

1. **Appointments Protection:**
   - Intruding physio cannot complete, cancel, mark no-show, reschedule, or delete another therapist's appointment via `ManagesAppointmentDetail`.
   - Intruding physio cannot drag-reschedule or resize another therapist's appointment via `Appointments::rescheduleFromCalendar` or `resizeFromCalendar`.
2. **Finance Protection:**
   - Intruding physio cannot edit another therapist's transaction via `IncomeStatement::submitEditTransactionFromClient` (`assertForbidden()`).
   - Intruding physio cannot delete another therapist's transaction via `IncomeStatement::deleteTransaction` (`assertForbidden()`).
   - Intruding physio cannot update another therapist's custom category via `IncomeStatement::saveCategoryForm` (`assertForbidden()`).
   - Intruding physio cannot delete another therapist's custom category via `IncomeStatement::deleteCustomCategory` (`assertForbidden()`).
3. **Cases and Sessions Protection:**
   - Intruding physio cannot mount `PatientCaseDetail` or `CaseSessionPanel` for another therapist's patient/case (`assertForbidden()`).
   - Gate checks deny `view`, `update`, `close`, `reopen`, and `delete` on another therapist's injury case.
   - Gate checks deny `update` and `delete` on another therapist's workout session.
4. **Medical History Protection:**
   - Intruding physio cannot mount `PatientMedicalHistory` for another therapist's patient (`assertForbidden()`).
   - Gate checks deny `view` and `update` on another therapist's patient medical records.
5. **Settings & Locations Protection:**
   - Intruding physio cannot delete or update another therapist's clinic location.
   - Gate checks deny `update` on another therapist's profile and `updatePassword` on another user.

---

## 5. Verification & Test Results

| Test Suite | Tests | Assertions | Status |
|------------|-------|------------|--------|
| `tests/Unit/Domains/*/Policies/` (All Domain Policies) | 41 | 160 | ✅ PASS |
| `tests/Feature/Security/CrossTenantIdorProtectionTest.php` | 7 | 42 | ✅ PASS |
| `tests/Feature/Security/` (Full Security Suite) | 72 | 596 | ✅ PASS |
| `tests/Feature/Filament/Physio/IncomeStatementPageTest.php` | 47 | 165 | ✅ PASS |
| `tests/Feature/Filament/Physio/AppointmentsPageTest.php` | 171 | 519 | ✅ PASS |
| `tests/Feature/Filament/Physio/SettingsPageTest.php` | 20 | 117 | ✅ PASS |
| **Combined Phase 9 Verification Run** | **351** | **1557** | **✅ PASS** |

---

## 6. LOC Impact (Top 10 Fat Pages)

| File | Baseline (Phase 0) | Post-Phase 8 | Post-Phase 9 | Δ vs Phase 0 |
|------|--------------------|--------------|--------------|--------------|
| `Appointments.php` | 1896 | 1858 | 1858 | −38 |
| `TherapistDetails.php` | 1889 | 1647 | 1647 | −242 |
| `PatientMedicalHistory.php` | 1782 | 1665 | 1665 | −117 |
| `PatientsList.php` | 1597 | 1528 | 1528 | −69 |
| `Settings.php` | 1396 | 1387 | 1376 | −20 |
| `ManagesPatientSubjectiveSections.php` | 1382 | 1367 | 1368 | −14 |
| `PatientCaseDetail.php` | 1327 | 1246 | 1246 | −81 |
| `IncomeStatement.php` | 1206 | 1191 | 1178 | −28 |
| `Admin/Patients.php` | 1152 | 1048 | 1048 | −104 |
| `CaseSessionPanel.php` | 974 | 950 | 950 | −24 |
| **Sum (top 10)** | **14601** | **13887** | **13864** | **−737** |

---

## 7. Exit Criteria

- [x] Every domain in the audit table has a Policy folder/class registered in `AppServiceProvider`.
- [x] Fat pages touched in Phases 1–8 call authorize on writes.
- [x] IDOR Feature tests green (`CrossTenantIdorProtectionTest.php` & `IncomeStatementPageTest.php`).
