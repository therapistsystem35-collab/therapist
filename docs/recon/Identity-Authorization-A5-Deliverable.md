# Task A5 — Therapist identity rule → blank-only (drop claim gate)

**Date:** 2026-06-20  
**Status:** Complete

---

## Summary

Removed the incorrect A2 claim gate from therapist identity authorization. Therapists may now fill any **blank** shared identity field for a linked patient, regardless of `account_claimed_at`. Set fields remain permanently locked to patient/admin. `account_claimed_at` and all other consumers (login stamp, reports-access, portal badges, audit) are **unchanged**.

---

## Task 0 — Recon findings

### 1. Claim check locations removed (A2 additions)

**`PatientIdentityService`**

| Method | Removed code |
|--------|--------------|
| `canTherapistEditIdentityField()` | `if ($user->account_claimed_at !== null) return false;` |
| `therapistCanUpdateFields()` | Same early-return before per-field blank loop |
| `therapistIdentityFieldLockNotice()` | Branch returning *"This patient has claimed their account…"* |

**`PatientProfile::getPortalIdentitySectionLockNoticeProperty()`**

- Removed entire `$user->account_claimed_at !== null` branch that surfaced the claimed-account section lock.

**`_portal-identity-fields.blade.php`**

- Removed `$accountClaimed` variable and warning callout for claimed accounts.

### 2. A3 UI references to claim status (updated)

| Location | Before | After |
|----------|--------|-------|
| Subtitle | "Blank fields can be filled until the patient claims their account." | "Blank fields can be filled in. Once a field is set, only the patient or an admin can change it." |
| Section callout | Claimed warning OR partial-lock info mentioning claim | Dynamic `$sectionLockNotice` only — no claim copy |
| Per-field editability | `canTherapistEditIdentityField()` (was claim + blank) | Blank-only via service |

`assertNoLockedPortalIdentitySubmission()` unchanged — re-checks `canTherapistEditIdentityField()` against current DB state on submit.

### 3. Cross-check: other `account_claimed_at` consumers (unaffected)

| Consumer | Still uses claim? |
|----------|-------------------|
| `LoginResponse::claimPortalAccountOnFirstLogin()` | Yes |
| `PatientPortalService` enable/resend guards | Yes (`hasClaimedAccount()`) |
| `PatientService` / `AdminCreatePatientAction` reports-access initial status | Yes |
| Admin `PatientDetail` / physio profile portal **badge** | Yes |
| `PatientIdentityService` therapist auth | **No** (removed) |

No helper conflates claim status with field lock outside the identity service path — removal was straightforward.

---

## Task 1 — Corrected authorization logic

```
patient / guardian → always allowed (unchanged)
admin              → always allowed (unchanged)
therapist          → linked to patient AND field is blank (per field, independent)
                   → set field → denied permanently for that field
other              → denied
```

**`therapistCanUpdateFields()`** — linkage check + `isSharedIdentityFieldBlank()` per changed field. No claim condition.

**`canTherapistEditIdentityField()`** — `fieldIsBlank()` only (field must be in `SHARED_IDENTITY_FIELDS`).

**`therapistIdentityFieldLockNotice()`** — returns *"Already set…"* when field has a value; `null` when editable.

---

## Task 2 — UI changes

- Removed claimed-account warning banner from portal identity section.
- Section notice is now contextual:
  - All fields set → *"Already set — only the patient or an admin can change this."*
  - Mixed set/blank → *"Filled fields are locked. Blank fields below can still be edited."*
- Edit button appears whenever any blank field exists, including on claimed accounts.

---

## Task 3 — Tests

### Removed (incorrect behavior)

| File | Test |
|------|------|
| `UpdateSharedPatientIdentityActionTest.php` | `blocks a therapist from editing any field once the account is claimed` |
| `PatientProfilePageTest.php` | `renders read-only with claimed notice once when account is claimed` |

### Added (corrected behavior)

| File | Test |
|------|------|
| `UpdateSharedPatientIdentityActionTest.php` | `allows a therapist to fill a blank field on a claimed account` |
| `UpdateSharedPatientIdentityActionTest.php` | `blocks a therapist from editing a set field on a claimed account` |
| `PatientProfilePageTest.php` | `renders editable inputs for blank fields on a claimed account` |
| `PatientProfilePageTest.php` | `renders read-only with already-set notice when field has a value on a claimed account` |
| `PatientProfilePageTest.php` | `allows saving a blank phone on a claimed account` |

### Kept (unchanged semantics)

- Therapist + blank + unclaimed → success
- Therapist + set field → 403 (claimed or not)
- Patient / guardian / admin always allowed
- Race guard → 403 when field became set after render
- Emergency contact / social fields unaffected by claim status

### Grep gate (identity path only)

Zero matches for `account_claimed`, `hasClaimedAccount`, or `claimed` in:

- `PatientIdentityService.php`
- `PatientProfile.php` (identity section)
- `_portal-identity-fields.blade.php`

Legitimate `account_claimed_at` references remain in login, portal, reports-access, and badge code paths.

### Test results

```bash
docker compose exec app php artisan test
```

**1244 tests passed** (3 net new tests vs pre-A5 count of 1241).

Targeted identity files: **40 passed** including the five corrected/added cases above.

---

## Files changed

| File | Change |
|------|--------|
| `app/Domains/Patients/Services/PatientIdentityService.php` | Drop claim gate; blank-only therapist rule |
| `app/Filament/Physio/Patients/Pages/PatientProfile.php` | Section lock notice without claim branch |
| `resources/views/filament/physio/patients/_portal-identity-fields.blade.php` | Remove claimed banner; update copy |
| `tests/Unit/Domains/Patients/Actions/UpdateSharedPatientIdentityActionTest.php` | Replace/add claimed-account cases |
| `tests/Feature/Filament/Physio/PatientProfilePageTest.php` | Replace/add claimed-account UI cases |
