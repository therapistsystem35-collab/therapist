# Batch 1 — Validation Audit Findings (Phase 0)

**Date:** 2026-07-02  
**Scope:** Quick Add modal, Patient Profile sections, Clinical history tables, Guardian fields  
**Status:** Phase 1 complete — validation fixes implemented and tested  
**Baseline tests (Phase 0):** 1441 passed, 0 failed  
**After Phase 1:** **1455 passed, 0 failed** (+14 new tests in `Batch1ValidationFixesTest.php` and updated `PatientsListPageTest.php`)

---

## Executive Summary

Validation is layered across Blade HTML hints, Livewire `$this->validate()` calls, static Request classes (`UpdatePhysioPatientProfileRequest`, `StoreMedicalHistoryRecordRequest`), and domain Services/Actions. There are **no Filament Form schemas** for these flows — all UI is Pattern A (Livewire properties + Blade `wire:model`).

**Highest-risk gaps:**

1. **Physio Quick Add** — DOB and gender are optional at Livewire level with silent defaults (`1990-01-01`, `male`), contradicting PRD Step 1 mandatory fields.
2. **Physio Quick Add** — email uniqueness is not checked at form level (only at repository via `RuntimeException`).
3. **Portal identity save** — email has no form-level rules (format, max, unique) on `savePortalIdentity()`; service layer checks uniqueness only after submit.
4. **Phone format split** — profile patient phone requires Lebanon-only `+961…` regex, while Quick Add / guardian / family tel use international E.164; duplicate detection uses digit-only normalization — formats can diverge.
5. **Medication CRUD** — no `start_date <= end_date` rule; no domain-layer guard in Action/Service.
6. **Referral date** — no `before:today` / not-in-future rule.
7. **Clinical history tables** — UI validation exists but Actions/Services are passthrough (bypass if called directly).

**Typo-column cross-check:** All validation keys correctly use `reffered_by` and map to `medicationm_name` via DTO property `medicationName`. No rules reference corrected spellings (`referred_by`, `medication_name`) that would silently no-op.

**Out of scope (confirmed):** Physio Code field is not implemented anywhere in code (PRD-only). File No is correctly read-only in UI and auto-generated at creation.

---

## Validation Layer Map

| Area | Presentation | Request / Rules | DTO | Action | Service guard |
|------|-------------|-----------------|-----|--------|---------------|
| Quick Add (Physio) | `PatientsList.php` + `add-patient-modal.blade.php` | `addPatientCreationValidationRules()` inline | `CreatePatientData` | `CreatePatientAction` | `PatientService::assertPatientContactPresent()` |
| Quick Add (Admin) | `Patients.php` + admin modal | `adminPatientCreationValidationRules()` inline | `AdminCreatePatientData` | `AdminCreatePatientAction` | `assertPatientContactPresent()` |
| Profile — Identity / Personal | `PatientProfile.php` + `profile.blade.php`, `_portal-identity-fields.blade.php` | `UpdatePhysioPatientProfileRequest` | `UpdateSharedPatientIdentityData`, `UpdatePatientProfileDetailsData` | `UpdateSharedPatientIdentityAction`, `UpdatePatientProfileDetailsAction` | `PatientIdentityService` (phone/email unique, field locks) |
| Profile — Medication | `PatientProfile.php` inline `$this->validate()` | None (inline only) | `CreateMedicationData`, `UpdateMedicationData` | `Create/Update/DeleteMedicationAction` | None |
| Medical History | `PatientMedicalHistory.php` | `Store/UpdateMedicalHistoryRecordRequest` | `Create/UpdateMedicalHistoryData` | CRUD Actions | None |
| Surgical History | `PatientSurgicalHistory.php` | Inline only | `Create/UpdateSurgicalHistoryData` | CRUD Actions | None |
| Previous Rehab | `PatientRehabilitation.php` | Inline only | `Create/UpdateRehabilitationData` | CRUD Actions | None |
| Admin identity edit | `PatientDetail.php` | Inline `$this->validate()` | `AdminUpdatePatientIdentityData` | via `AdminPatientService` | `UserCredentialGuard`, phone/email reservation |

---

## Findings Table

Severity key: **High** = missing required / uniqueness / length caps risking bad data or encrypted-column bloat. **Medium** = business-rule or consistency gaps. **Low** = minor / UX / doc drift.

### 1. Quick Add Modal — Step 1 Patient Creation

| File | Field | Current validation | Gap | Severity |
|------|-------|-------------------|-----|----------|
| `app/Filament/Physio/Pages/PatientsList.php` | `addForm_firstName` | Livewire: `required`, `max:100`. Blade: `maxlength="100"`. DTO: non-null string. DB: NOT NULL. | None | — |
| `app/Filament/Physio/Pages/PatientsList.php` | `addForm_lastName` | Same as first name. | None | — |
| `app/Filament/Physio/Pages/PatientsList.php` | `addForm_middleName` | Livewire: `nullable`, `max:100`. | None | — |
| `app/Filament/Physio/Pages/PatientsList.php` | `addForm_dob` | Livewire: **`nullable`**, `date`, `before:today`, `after:1900-01-01`. Blade: `min="1900-01-01"`, `max="{{ now()->subDay() }}"`. Default `'1990-01-01'` if blank in `buildCreatePatientData()`. | **PRD Step 1 marks DOB required.** Physio path allows blank → silent default. Admin path correctly requires it. | **High** |
| `app/Filament/Physio/Pages/PatientsList.php` | `addForm_gender` | Livewire: **`nullable`**, `in:male,female`. Default `'male'` if blank. Blade: select with empty option. | **PRD Step 1 marks gender required.** Physio allows blank → silent default. | **High** |
| `app/Filament/Physio/Pages/PatientsList.php` | `addForm_phone` | Livewire: `nullable`, E.164 regex `/^\+[1-9]\d{6,14}$/`. Duplicate check via `checkPhoneDuplicate()` → `userByNormalizedPhone()`. Service: phone OR complete guardian required. | PRD lists phone as Step 1 required; architecture doc explicitly allows guardian substitute. **Intentional deviation from PRD, not from architecture.** No normalization applied before regex (user must type `+` format). | Medium |
| `app/Filament/Physio/Pages/PatientsList.php` | `addForm_email` | Livewire: `nullable`, `email`, `max:255`. | **No `unique` rule** at form level. `PatientRepository::createPatientUser()` throws `RuntimeException` on conflict — not mapped to `addForm_email` field error. Admin path uses `UserCredentialGuard::uniqueEmailRule()`. | **High** |
| `app/Filament/Admin/Pages/Patients.php` | `addForm_dob` | Livewire: `required`, `date`, `before:today`, `after:1900-01-01`. | None | — |
| `app/Filament/Admin/Pages/Patients.php` | `addForm_gender` | Livewire: `required`, `in:male,female,Male,Female`. Stored lowercased in action. | Accepts capitalized values while physio profile uses lowercase only — inconsistency. | Low |
| `app/Filament/Admin/Pages/Patients.php` | `addForm_email` | Livewire: `nullable`, `email`, `max:255`, `UserCredentialGuard::uniqueEmailRule()`. Repository backup. | None | — |
| `app/Filament/Admin/Pages/Patients.php` | `addForm_password` | Livewire: `nullable`, `min:8`, `confirmed`. | None | — |
| `app/Filament/Admin/Pages/Patients.php` | `addTherapistProfileId` | `required`, `integer`, `min:1` when contact present (`validateTherapistSelectedIfContactPresent()`). Action hard-throws if ≤ 0. | None | — |
| `app/Domains/Patients/Services/PatientService.php` | Contact rule | `assertPatientContactPresent()`: phone non-blank OR all 4 guardian fields non-blank. | Enforced at service only; surfaced as generic `addForm_phone` error after Livewire validation passes. | Medium |
| `app/Domains/Patients/DTO/Patient/CreatePatientData.php` | All fields | Typed constructor; no validation logic. | DTO does not validate — relies on upstream. Expected for DTO pattern. | — |

### 2. Guardian Fields (Quick Add)

| File | Field | Current validation | Gap | Severity |
|------|-------|-------------------|-----|----------|
| `PatientsList.php` / `Patients.php` | `addForm_hasGuardian` | Checkbox toggles section; uncheck clears all 4 fields. | None | — |
| `PatientsList.php` / `Patients.php` | `addForm_guardianFirstName` | When checkbox checked: `required`, `max:100`. | None when checked. | — |
| `PatientsList.php` / `Patients.php` | `addForm_guardianLastName` | When checked: `required`, `max:100`. | None when checked. | — |
| `PatientsList.php` / `Patients.php` | `addForm_guardianPhone` | When checked: `required`, E.164 regex. Dedup via `GuardianService` → `userByNormalizedPhone()`. | None when checked. | — |
| `PatientsList.php` / `Patients.php` | `addForm_guardianRelationship` | When checked: `required`, `Rule::in(mother,father,legal guardian,grandparent,sibling,other)`. | None when checked. | — |
| `PatientService.php` / `AdminCreatePatientAction.php` | All four guardian fields | `hasCompleteGuardianSet()`: all 4 must be non-blank for contact substitute. Partial → `PatientContactRequiredException`. | **All-four-or-none** enforced service-side. When checkbox unchecked, partial guardian input is ignored (not validated). User gets late phone-field error, not guardian-field feedback. | Medium |
| `PatientProfile.php` | Guardian fields | **Display-only** via `patient-guardian-details-section.blade.php`. No Step 2 edit path. | Out of creation scope for edit; no profile validation needed. Documented. | — |

### 3. Patient Profile — Identity Section

| File | Field | Current validation | Gap | Severity |
|------|-------|-------------------|-----|----------|
| `UpdatePhysioPatientProfileRequest.php` | `profileForm.first_name` | `required`, `max:100`. Filtered by `canTherapistEditIdentityField()` on save. | None | — |
| `UpdatePhysioPatientProfileRequest.php` | `profileForm.middle_name` | `nullable`, `max:100`. | None | — |
| `UpdatePhysioPatientProfileRequest.php` | `profileForm.last_name` | `required`, `max:100`. | None | — |
| `UpdatePhysioPatientProfileRequest.php` | `profileForm.file_no` | `required`, `max:100`, `unique:patients,file_no` (in `identityRules()` / `patientInfoRules()`). | UI is **read-only** (header badge only). Validation runs on social save via `patientInfoRules()` but field is synced from DB — not user-editable. Correct per architecture. | — |
| — | Physio Code | Not implemented. | PRD lists field; no column, form, or validation. **Requires product decision**, not validation patch. | Low |
| `PatientProfile.php` | Portal identity save | `portalIdentityValidationRules()` filters editable fields from `userIdentityRules()` + `portalPatientIdentityRules()`. | None for implemented fields. | — |

### 4. Patient Profile — Personal Info

| File | Field | Current validation | Gap | Severity |
|------|-------|-------------------|-----|----------|
| `UpdatePhysioPatientProfileRequest.php` | `profileForm.date_of_birth` | `required`, `date`, `before:today`, `after:1900-01-01`. | None on profile path. | — |
| `UpdatePhysioPatientProfileRequest.php` | `profileForm.gender` | `required`, `in:male,female`. | None | — |
| `UpdatePhysioPatientProfileRequest.php` | `profileForm.phone` | `required` (or `nullable` if guardian-linked), **`regex:/^\+961[0-9]{6,10}$/`**. Service: `assertPhoneUnique()` via `userByNormalizedPhone()`. | **Mismatch:** Quick Add uses international E.164; profile requires Lebanon-only. Normalization strips non-digits for dedup but input regex differs. Same number could pass one surface and fail another. | **High** |
| `PatientProfile.php` | `profileForm.email` | Portal save: **no form rules** in `portalIdentityValidationRules()` (email not in `userIdentityRules()`). Service: `assertEmailUnique()` throws `ValidationException` mapped to `profileForm.email`. Therapist lock: set-if-null via `canTherapistEditIdentityField()`. | **Missing form-level `email`, `max:255`, `unique` rules** on portal identity path. Invalid format may reach service. Uniqueness feedback is post-submit only. | **High** |
| `UpdatePhysioPatientProfileRequest.php` | `profileForm.nationality` | `nullable`, `Rule::in(NationalityPreset::formSelectValues())`. | None | — |
| `UpdatePhysioPatientProfileRequest.php` | `profileForm.nationality_other` | `nullable`, `max:255`, `required_if:profileForm.nationality,Other`. | None | — |
| `UpdatePhysioPatientProfileRequest.php` | `profileForm.address` | `nullable`, `max:500`. Stored on `users.address` (plain text, not encrypted). | None | — |
| `UpdatePhysioPatientProfileRequest.php` | `profileForm.profession` | `nullable`, `max:255`. | None | — |
| `UpdatePhysioPatientProfileRequest.php` | `profileForm.marital_status` | `nullable`, `Rule::in(single,married,divorced,widowed)`. | None | — |
| `UpdatePhysioPatientProfileRequest.php` | `profileForm.educational_level` | `nullable`, `string`, `max:255`. UI select: Primary/Secondary/University/Postgraduate. | **No enum whitelist** — arbitrary string accepted if wire-model bypassed. | Medium |
| `UpdatePhysioPatientProfileRequest.php` | `profileForm.mother_name` | `nullable`, `max:255`. | None | — |
| `UpdatePhysioPatientProfileRequest.php` | `profileForm.father_name` | `nullable`, `max:255`. | None | — |
| `UpdatePhysioPatientProfileRequest.php` | `profileForm.nb_children` | `nullable`, `integer`, `min:0`, `max:50`. Blade: `type="number" min="0"`. | None | — |
| `UpdatePhysioPatientProfileRequest.php` | `profileForm.first_visit_date` | `nullable`, `date`. | No `before:today` — future dates allowed. | Low |
| `UpdatePhysioPatientProfileRequest.php` | `profileForm.family_tel` | `nullable`, E.164 regex. Encrypted TEXT column. | Max length effectively bounded by regex (~16 chars). None | — |
| `PatientProfile.php` | Social save (`savePatientInfo`) | Calls full `patientInfoRules()` including identity + portal fields. | Section saves social fields only but validates entire `patientInfoRules()` bundle — coupling / false failures if form state stale. | Medium |
| `app/Filament/Admin/Pages/PatientDetail.php` | Admin identity fields | Inline validate: names `max:100`, DOB `before:today` (no `after:1900-01-01`), gender `in:Male,Female`, phone E.164, email format only. | Email/phone uniqueness at service (`RuntimeException`, not field-mapped). DOB min bound missing. | Medium |

### 5. Patient Profile — Referral & Diagnosis

| File | Field | Current validation | Gap | Severity |
|------|-------|-------------------|-----|----------|
| `UpdatePhysioPatientProfileRequest.php` | `profileForm.reffered_by` | `nullable`, `max:255`. Typo column name used correctly. | None | — |
| `UpdatePhysioPatientProfileRequest.php` | `profileForm.referred_date` | `nullable`, `date`. | **No `before:today`** — future referral dates allowed. | Medium |
| `UpdatePhysioPatientProfileRequest.php` | `profileForm.diagnosis` | `nullable`, `max:5000`. Plain TEXT (not encrypted). | None for length. | — |
| `UpdatePhysioPatientProfileRequest.php` | `profileForm.note` (chief complaint) | `nullable`, `max:5000`. Bundled in referral section. | None | — |

### 6. Patient Profile — Medication / Antecedents

| File | Field | Current validation | Gap | Severity |
|------|-------|-------------------|-----|----------|
| `PatientProfile.php` | `medForm_name` / `medEditForm_name` | Livewire: `required`, `max:255`. Maps to DB `medicationm_name` (encrypted TEXT). | None for length. | — |
| `PatientProfile.php` | `medForm_dosage` / `medEditForm_dosage` | `nullable`, `max:255`. Encrypted. | None | — |
| `PatientProfile.php` | `medForm_frequency` / `medEditForm_frequency` | `nullable`, `max:255`. Plain string column. | None | — |
| `PatientProfile.php` | `medForm_start_date` / `medEditForm_start_date` | `nullable`, `date`. | None alone. | — |
| `PatientProfile.php` | `medForm_end_date` / `medEditForm_end_date` | `nullable`, `date`. | **No `after_or_equal:start_date`** when both present. No domain guard in `MedicationService` / Actions. | **High** |
| `CreateMedicationAction.php` / `MedicationService.php` | All medication fields | Passthrough only. | **No domain-layer validation** — direct Action calls bypass Livewire rules. | Medium |

### 7. Patient Profile — Clinical Note

| File | Field | Current validation | Gap | Severity |
|------|-------|-------------------|-----|----------|
| `UpdatePhysioPatientProfileRequest.php` | `profileForm.clinical_note` | `nullable`, `max:5000`. Plain TEXT. | None | — |

### 8. Clinical History — MedicalHistory

| File | Field | Current validation | Gap | Severity |
|------|-------|-------------------|-----|----------|
| `StoreMedicalHistoryRecordRequest.php` | `form_chronic_disease` | `required`, `max:500`. Encrypted. | None | — |
| `StoreMedicalHistoryRecordRequest.php` | `form_allergies` | `required`, `max:500`. **Not encrypted** in model. | Encryption gap (security), not validation length. | Low |
| `StoreMedicalHistoryRecordRequest.php` | `form_since` | `nullable`, `date`. | No future-date bound. | Low |
| `StoreMedicalHistoryRecordRequest.php` | `form_notes` | `nullable`, `max:2000`. Encrypted. | None | — |
| `CreateMedicalHistoryAction.php` / `MedicalHistoryService.php` | All fields | Passthrough. | **No domain guard** — empty chronic+allergy row possible via direct service call. | Medium |

### 9. Clinical History — SurgicalHistory

| File | Field | Current validation | Gap | Severity |
|------|-------|-------------------|-----|----------|
| `PatientSurgicalHistory.php` | `form_surgery_name` | `required`, `max:255`. Encrypted. DB NOT NULL. | None | — |
| `PatientSurgicalHistory.php` | `form_surgery_date` | `nullable`, `date`. | No future-date bound. | Low |
| `PatientSurgicalHistory.php` | `form_hospital` | `nullable`, `max:255`. Encrypted. | None | — |
| `PatientSurgicalHistory.php` | `form_surgeon` | `nullable`, `max:255`. Encrypted. | None | — |
| `PatientSurgicalHistory.php` | `form_notes` | `nullable`, `max:2000`. Encrypted. | None | — |
| — | Request class | Inline validation only. | No dedicated Request class (unlike MedicalHistory). Inconsistent pattern. | Low |
| `CreateSurgicalHistoryAction.php` | All fields | Passthrough. | No domain guard. | Medium |

### 10. Clinical History — PreviousRehabilation

| File | Field | Current validation | Gap | Severity |
|------|-------|-------------------|-----|----------|
| `PatientRehabilitation.php` | `form_condition` | `required`, `max:255`. Encrypted. DB NOT NULL. Typo table name preserved. | None | — |
| `PatientRehabilitation.php` | `form_treatment_type` | `nullable`, `max:255`. | None | — |
| `PatientRehabilitation.php` | `form_duration` | `nullable`, `max:100`. | None | — |
| `PatientRehabilitation.php` | `form_clinic` | `nullable`, `max:255`. Encrypted. | None | — |
| `PatientRehabilitation.php` | `form_notes` | `nullable`, `max:2000`. Encrypted. | None | — |
| `CreateRehabilitationAction.php` | All fields | Passthrough. | No domain guard. | Medium |

---

## Typo Column Cross-Check

| Known typo column | Used in validation keys? | Used in DTO/service mapping? | Wrong spelling in rules? |
|-------------------|-------------------------|------------------------------|--------------------------|
| `reffered_by` | ✅ `profileForm.reffered_by` | ✅ `UpdatePatientProfileDetailsData.refferedBy` | ❌ No `referred_by` in rules |
| `medicationm_name` | N/A (Livewire uses `medForm_name`) | ✅ `MedicationService` maps `medicationName` → `medicationm_name` | ❌ No `medication_name` in rules |
| `eequipment` | N/A (out of batch scope — cases/sessions) | — | — |
| `target_munscle` | N/A (out of scope) | — | — |
| `difficulety_klevel` | N/A (out of scope) | — | — |
| `alchohol_use` | N/A — column dropped from `medical_history` | — | — |
| `diagnose` | N/A in batch — used on `injuries` table (cases), not patient profile `diagnosis` | — | — |
| `family_tel` | ✅ `profileForm.family_tel` | ✅ DTO + model | ❌ No wrong spelling |

---

## Phone Normalization vs Input Validation

`PatientSearchService::normalizePhone()` strips all non-digits (`preg_replace('/\D+/', '', $phone)`). Used by:

- `userByNormalizedPhone()` — duplicate detection (Quick Add, guardian dedup, identity phone unique)
- Search matching

**Input regexes at save time:**

| Surface | Regex / rule |
|---------|-------------|
| Quick Add phone / guardian phone | `/^\+[1-9]\d{6,14}$/` |
| Profile patient phone | `/^\+961[0-9]{6,10}$/` |
| Profile family_tel / work_phone | `/^\+[1-9]\d{6,14}$/` |
| Admin identity phone | `/^\+[1-9]\d{6,14}$/` |

**Gap:** Normalization accepts any digit string ≥ 4 chars for matching, but save-time regexes differ. A number stored as `+96171110001` normalizes to `96171110001`; input without `+` would fail regex but might match in search. No shared normalization is applied before regex validation on Quick Add (guardian/phone) or profile saves (except optional `normalizeOptionalInternationalPhone()` on some profile fields).

---

## Email Uniqueness & Set-If-Null

| Path | Form-level unique | Service-level unique | Therapist overwrite blocked |
|------|------------------|---------------------|----------------------------|
| Admin Quick Add | ✅ `UserCredentialGuard::uniqueEmailRule()` | ✅ Repository | N/A (new user) |
| Physio Quick Add | ❌ | ✅ Repository (`RuntimeException`) | N/A |
| Profile portal identity | ❌ | ✅ `PatientIdentityService::assertEmailUnique()` | ✅ `therapistCanUpdateFields()` + `canTherapistEditIdentityField()` |
| Profile social save | ❌ (email not in rules when `emailEditableForUserId` null) | ✅ `PatientService::updateProfileDetails()` set-if-null | ✅ |
| Admin PatientDetail | ❌ | ✅ `AdminPatientService` (`RuntimeException`) | Admin can overwrite |

---

## Encrypted TEXT Field Length Caps

All in-scope encrypted fields have UI max-length rules today:

| Column | Max in validation | Encrypted |
|--------|------------------|-----------|
| `family_tel` | Regex-bound (~16 chars) | ✅ |
| `medicationm_name` | 255 | ✅ |
| `dosage` | 255 | ✅ |
| `chronic_disease` | 500 | ✅ |
| `notes` (medical_history) | 2000 | ✅ |
| `surgery_name` | 255 | ✅ |
| `hospital` | 255 | ✅ |
| `surgeon` | 255 | ✅ |
| `condition` (previous_rehabilation) | 255 | ✅ |
| `clinic` | 255 | ✅ |
| `notes` (surgical/rehab) | 2000 | ✅ |

No encrypted-column bloat gap found for in-scope fields. DB columns are `text` but UI caps are stricter.

---

## Requires Migration (Do Not Fix in Phase 1)

| Item | Reason |
|------|--------|
| Physio Code field | No column exists — product/schema decision needed |
| DB CHECK constraints (e.g. medication date ordering, medical_history chronic XOR allergy) | User stop condition: no schema changes |
| `medical_history.allergies` encryption | Security improvement, not validation-only |

---

## Suggested Phase 1 Fix Order (Pending Sign-Off)

| # | Fix | Status | Test coverage |
|---|-----|--------|---------------|
| 1 | Physio Quick Add — require DOB (remove silent default) | ✅ Done | `Batch1ValidationFixesTest` — rejects blank DOB; `PatientsListPageTest` — requires dob/gender |
| 2 | Physio Quick Add — require gender (remove silent default) | ✅ Done | `Batch1ValidationFixesTest` — rejects blank gender |
| 3 | Physio Quick Add — email uniqueness + RuntimeException mapping | ✅ Done | `Batch1ValidationFixesTest` — rejects duplicate email |
| 4 | Portal identity — email form rules | ✅ Done | `Batch1ValidationFixesTest` — portal duplicate email rejected |
| 5 | Phone format alignment (E.164 + normalize-before-validate) | ✅ Done | `Batch1ValidationFixesTest` — phone normalization; `PhoneE164Normalizer` + public `IPatientSearchService::normalizePhone()` |
| 6 | Medication date ordering (Livewire + MedicationService) | ✅ Done | `Batch1ValidationFixesTest` — Livewire + direct service |
| 7 | Referral date not in future | ✅ Done | `Batch1ValidationFixesTest` — future referral rejected |
| 8 | Guardian stale-field purge when checkbox unchecked | ✅ Done | `Batch1ValidationFixesTest` — clears stale guardian fields |
| 9 | Domain guards — clinical history Actions/Services | ✅ Done | `Batch1ValidationFixesTest` — blank chronic_disease rejected |
| 10 | `educational_level` enum whitelist | ✅ Done | `Batch1ValidationFixesTest` — invalid level rejected |
| 11 | Low-priority cleanup (admin DOB min, first_visit_date, gender casing) | ✅ Done | `Batch1ValidationFixesTest` — first_visit_date; `PatientDetail.php` DOB/gender; `Patients.php` gender |

---

## Phase 1 Implementation Notes

- **Phone normalization:** `PhoneE164Normalizer` formats input to `+{digits}` using `IPatientSearchService::normalizePhone()` (method made public; body unchanged). Applied in Quick Add (physio + admin), profile saves, and admin identity edit.
- **Medication exception:** `MedicationEndDateBeforeStartDateException` thrown from `MedicationService`.
- **Clinical history exception:** `ClinicalHistoryRequiredFieldException` thrown from `MedicalHistoryService`, `SurgicalHistoryService`, `RehabilitationService`.
- **Excluded (unchanged):** Physio Code, DB CHECK constraints, `allergies` encryption.

---

## Test Coverage Notes (Phase 0)

Existing tests touching validation:

- `tests/Unit/Domains/Patients/PatientContactValidationTest.php` — guardian/phone creation rules (service layer)
- `tests/Feature/Filament/Physio/PatientProfilePageTest.php` — profile saves, medication
- `tests/Feature/Filament/Admin/AdminPatientsPageTest.php` — guardian capture on admin create
- `tests/Feature/Domains/Patients/AddPatientSearchMatchingTest.php` — phone normalization matching

**Missing:** Livewire-level validation tests for medication date ordering, referral date bounds, physio Quick Add required DOB/gender, portal identity email rules, clinical history invalid input rejection.

---

**Phase 1 complete. All 11 fix items implemented; 1455/1455 tests passing.**
