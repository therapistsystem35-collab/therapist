# Shared Identity Migration — Deliverable

**Date:** 2026-06-19  
**Scope:** Migrate `nationality`, `blood_type`, `address` from `patients` → `users`; delete Track B sync layer; replace Task 3 `account_activated` lock with creation-time + phone grace rules.

---

## Task 1 — Recon findings

### Creation flow
- `PatientService::createForTherapist()` and `AdminCreatePatientAction` write identity to **`users`** via `createPatientUser()` (name, DOB, gender, phone, email).
- **`nationality` / `blood_type` / `address` were never collected at creation** — patient rows were created with those fields `null`.
- Creation does **not** go through `UpdateSharedPatientIdentityAction` (initial write, not update). No routing change required.

### `patients.created_at` anchor
- Set by Eloquent on `createPatientRecord()` insert — reliable for the 2-hour phone grace window.
- `patient_therapist_visits` pivot insert (admin path only) happens **after** the patients row; does not affect `patients.created_at`.

### Read/write site audit (complete list updated)

| Site | Change |
|------|--------|
| `PatientIdentityService` | Extended to 10 fields; sync methods **deleted** |
| `UpdateSharedPatientIdentityData` | +3 fields |
| `UpdatePatientPortalContactAction` / DTO | **Deleted** |
| `Patient` model | Removed 3 columns from fillable/casts |
| `User` model | +3 fillable, `address` encrypted cast |
| `PatientService::updateProfileDetails` | Removed 3 keys from patients write |
| `UpdatePatientProfileDetailsData` | Removed 3 properties |
| `AdminPatientService::updateIdentity` | Writes all 3 to `users` |
| `AdminPatientRepository` | Removed `updatePatientNationality` |
| `PatientDetail.php` | Reads nationality from `user` |
| `Profile.php` (patient portal) | Single 10-field shared action |
| `PatientProfile.php` (physio) | `savePhone()` only; creation lock |
| `profile.blade.php` (physio) | Read-only identity + phone grace UI |
| `patient-detail.blade.php` | Uses `$patient['nationality']` from user |
| `exports/patient-record.blade.php` | `$patient->user?->…` |
| `exports/case-report.blade.php` | `$patient->user?->…` |
| `PatientFactory` | Fields moved to nested `User` factory |
| `AnalyticsTestSeeder` | Fields on `users` create |
| `EncryptExistingPatientData` | `address` on `User` not `Patient` |

---

## Task 2 — Migrations

1. `2026_06_19_000001_add_portal_contact_fields_to_users_table.php` — add columns
2. `2026_06_19_000002_backfill_portal_contact_from_patients_to_users.php` — first-non-empty per `user_id` (DISTINCT ON for PostgreSQL)
3. `2026_06_19_000003_drop_portal_contact_columns_from_patients_table.php` — drop from `patients`

Mirrors `2026_05_22_000001` + `2026_05_22_000002` pattern.

---

## Task 4 — Authorization (as implemented)

```
patient/guardian → always allowed
admin            → always allowed
therapist        → linked via patients table AND:
                     • 9 non-phone fields → 403 (post-creation; creation uses direct user write)
                     • phone → allowed only if now() <= patients.created_at + 2 hours
                       (scoped to therapistPatientRecordId)
```

`UpdateSharedPatientIdentityAction::execute()` accepts optional `$therapistPatientRecordId` for phone grace scoping.

**UI:** Physio profile — 9 fields always read-only; phone inline edit only within grace; emergency contact unchanged.

---

## Task 5 — Tests

- `UpdateSharedPatientIdentityActionTest` — 17 tests including grace window + per-relationship independence
- `BloodTypeTest` / `PatientEncryptionTest` — updated for `users` storage
- `PatientProfilePageTest` (patient + physio) — sync tests removed; grace/lock tests added
- `ActivationScaffoldingTest` — notice copy updated

**Full suite:** 1252 passed, 0 failed (8069 assertions) after final fix.

---

## Deviations

1. **Add Patient form still has no nationality/blood/address fields** — pre-existing; therapists cannot set these at creation via UI. Only patient portal and admin can populate post-creation. Extending Add Patient form is out of scope.
2. **Admin PatientDetail** edits nationality on `users` but does not yet expose blood type / address inputs — admin can set via `AdminUpdatePatientIdentityData` if fields are added to the form later.
3. **Email therapist exception removed** — email is in the 9 locked fields; therapists cannot set email post-creation (was previously allowed when null pre-activation).

---

## Deleted (Track B — no fallback)

- `app/Domains/Patients/Actions/UpdatePatientPortalContactAction.php`
- `app/Domains/Patients/DTO/Patient/UpdatePatientPortalContactData.php`
- `PatientIdentityService::updatePortalContact()`
- `PatientIdentityService::canonicalPortalContactForUser()`
- Multi-row sync tests in patient/physio feature suites
