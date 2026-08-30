# Referral & Assessment Recon

**Date:** 2026-08-29  
**Scope:** Read-only recon for the Physio patient case-detail "Referral & Background" section, its modal wiring, the separate Activities flow, and Chronic Medication storage. No app code, migrations, or tests were changed in this pass. This document is the only file written.

## Worktree note

`git status --short` was already dirty before this pass, with unrelated edits in `app/`, `resources/`, and `tests/`. This recon did not modify those files.

## 1. Current implementation

### Section shell and collapsed cards

- The collapsible section header is hardcoded as `Referral & Background` in [resources/views/filament/physio/patients/cases/detail.blade.php](/home/user/myproject/resources/views/filament/physio/patients/cases/detail.blade.php:672). It is **not** stored as the uppercase literal `REFERRAL & BACKGROUND` in source.
- The chevron button label is also hardcoded as `Toggle Referral and Background` in [resources/views/filament/physio/patients/cases/detail.blade.php](/home/user/myproject/resources/views/filament/physio/patients/cases/detail.blade.php:683).
- The two collapsed-view cards are hardcoded as `Referral` and `Activities` in [resources/views/filament/physio/patients/cases/detail.blade.php](/home/user/myproject/resources/views/filament/physio/patients/cases/detail.blade.php:701) and [resources/views/filament/physio/patients/cases/detail.blade.php](/home/user/myproject/resources/views/filament/physio/patients/cases/detail.blade.php:730).
- The empty-state strings are hardcoded as `No referral details` and `No activities details` in [app/Filament/Physio/Patients/Pages/PatientCaseDetail.php](/home/user/myproject/app/Filament/Physio/Patients/Pages/PatientCaseDetail.php:972) and [resources/views/filament/physio/patients/cases/detail.blade.php](/home/user/myproject/resources/views/filament/physio/patients/cases/detail.blade.php:754).

### Referral modal

- The edit icon on the Referral card opens `openEditCaseReferralModal()` in [resources/views/filament/physio/patients/cases/detail.blade.php](/home/user/myproject/resources/views/filament/physio/patients/cases/detail.blade.php:707), which calls Livewire method `openEditCaseReferral()` in [app/Filament/Physio/Patients/Pages/PatientCaseDetail.php](/home/user/myproject/app/Filament/Physio/Patients/Pages/PatientCaseDetail.php:773).
- That method populates the modal from the **patient** record, not from the case/injury record, via `fillCaseReferralFieldsFromPatient()` in [app/Filament/Physio/Patients/Pages/PatientCaseDetail.php](/home/user/myproject/app/Filament/Physio/Patients/Pages/PatientCaseDetail.php:781) and [app/Filament/Physio/Patients/Pages/PatientCaseDetail.php](/home/user/myproject/app/Filament/Physio/Patients/Pages/PatientCaseDetail.php:995).
- The live modal partial is [resources/views/filament/physio/patients/partials/edit-case-referral-modal.blade.php](/home/user/myproject/resources/views/filament/physio/patients/partials/edit-case-referral-modal.blade.php:1).
- Its modal title is hardcoded as `Edit Referral` in [resources/views/filament/physio/patients/partials/edit-case-referral-modal.blade.php](/home/user/myproject/resources/views/filament/physio/patients/partials/edit-case-referral-modal.blade.php:2).
- Its two group headers are hardcoded as `Referral` and `Reason for referral` in [resources/views/filament/physio/patients/partials/edit-case-referral-modal.blade.php](/home/user/myproject/resources/views/filament/physio/patients/partials/edit-case-referral-modal.blade.php:26) and [resources/views/filament/physio/patients/partials/edit-case-referral-modal.blade.php](/home/user/myproject/resources/views/filament/physio/patients/partials/edit-case-referral-modal.blade.php:61).

### Activities modal

- The edit icon on the Activities card opens `openEditCaseActivitiesModal()` in [resources/views/filament/physio/patients/cases/detail.blade.php](/home/user/myproject/resources/views/filament/physio/patients/cases/detail.blade.php:736), which calls Livewire method `openEditCaseActivities()` in [app/Filament/Physio/Patients/Pages/PatientCaseDetail.php](/home/user/myproject/app/Filament/Physio/Patients/Pages/PatientCaseDetail.php:832).
- That method populates the modal from the **injury/case** record via `fillCaseActivitiesFields()` in [app/Filament/Physio/Patients/Pages/PatientCaseDetail.php](/home/user/myproject/app/Filament/Physio/Patients/Pages/PatientCaseDetail.php:840) and [app/Filament/Physio/Patients/Pages/PatientCaseDetail.php](/home/user/myproject/app/Filament/Physio/Patients/Pages/PatientCaseDetail.php:1006).
- The live modal partial is [resources/views/filament/physio/patients/partials/edit-case-activities-modal.blade.php](/home/user/myproject/resources/views/filament/physio/patients/partials/edit-case-activities-modal.blade.php:1).
- Its modal title is hardcoded as `Edit Activities` in [resources/views/filament/physio/patients/partials/edit-case-activities-modal.blade.php](/home/user/myproject/resources/views/filament/physio/patients/partials/edit-case-activities-modal.blade.php:2).
- Its section header is hardcoded as `Activities` in [resources/views/filament/physio/patients/partials/edit-case-activities-modal.blade.php](/home/user/myproject/resources/views/filament/physio/patients/partials/edit-case-activities-modal.blade.php:26).

### Hardcoded vs. config/lang

- Repo-wide search for `Referral & Background`, `Edit Referral`, `Reason for referral`, `Activities`, and `Comments` in `lang`, `config`, `app`, and `resources` found these labels only in Blade/PHP source, not in a translation or config file. Search command used: `rg -n "Referral & Background|Edit Referral|Reason for referral|Activities|Comments" lang config app resources`.

### Legacy/unused older modal

- There is a separate older combined partial at [resources/views/filament/physio/patients/partials/edit-case-referral-background-modal.blade.php](/home/user/myproject/resources/views/filament/physio/patients/partials/edit-case-referral-background-modal.blade.php:1) with title `Edit Referral & Background`, but the current case-detail page uses the split `edit-case-referral-modal` plus `edit-case-activities-modal` partials instead.

## 2. Field-to-column map

| UI field | Livewire property | Actual table.column today | Encrypted? | Evidence |
| --- | --- | --- | --- | --- |
| Referred by Dr. | `caseReferralEdit_reffered_by` | `patients.reffered_by` | No cast found | Modal input in [edit-case-referral-modal.blade.php](/home/user/myproject/resources/views/filament/physio/patients/partials/edit-case-referral-modal.blade.php:34); populated from patient in [PatientCaseDetail.php](/home/user/myproject/app/Filament/Physio/Patients/Pages/PatientCaseDetail.php:997); saved to patient attrs in [PatientCaseDetail.php](/home/user/myproject/app/Filament/Physio/Patients/Pages/PatientCaseDetail.php:816); column declared in [create_patients_table.php](/home/user/myproject/database/migrations/2026_04_29_000002_create_patients_table.php:38); no `reffered_by` encrypted cast in [Patient.php](/home/user/myproject/app/Domains/Patients/Models/Patient.php:65). |
| Date of referral | `caseReferralEdit_referred_date` | `patients.referred_date` | No, date cast only | Modal input in [edit-case-referral-modal.blade.php](/home/user/myproject/resources/views/filament/physio/patients/partials/edit-case-referral-modal.blade.php:49); populated in [PatientCaseDetail.php](/home/user/myproject/app/Filament/Physio/Patients/Pages/PatientCaseDetail.php:998); saved in [PatientCaseDetail.php](/home/user/myproject/app/Filament/Physio/Patients/Pages/PatientCaseDetail.php:817); column in [create_patients_table.php](/home/user/myproject/database/migrations/2026_04_29_000002_create_patients_table.php:39); cast as `date` in [Patient.php](/home/user/myproject/app/Domains/Patients/Models/Patient.php:68). |
| Chief Complaint | `caseReferralEdit_note` | `patients.note` | Yes | Modal input in [edit-case-referral-modal.blade.php](/home/user/myproject/resources/views/filament/physio/patients/partials/edit-case-referral-modal.blade.php:69); populated in [PatientCaseDetail.php](/home/user/myproject/app/Filament/Physio/Patients/Pages/PatientCaseDetail.php:999); saved in [PatientCaseDetail.php](/home/user/myproject/app/Filament/Physio/Patients/Pages/PatientCaseDetail.php:818); column in [create_patients_table.php](/home/user/myproject/database/migrations/2026_04_29_000002_create_patients_table.php:42); encrypted cast in [Patient.php](/home/user/myproject/app/Domains/Patients/Models/Patient.php:76). |
| Past Medical History | `caseReferralEdit_pmh` | `patients.pmh` | Yes | Modal input in [edit-case-referral-modal.blade.php](/home/user/myproject/resources/views/filament/physio/patients/partials/edit-case-referral-modal.blade.php:83); populated in [PatientCaseDetail.php](/home/user/myproject/app/Filament/Physio/Patients/Pages/PatientCaseDetail.php:1000); saved in [PatientCaseDetail.php](/home/user/myproject/app/Filament/Physio/Patients/Pages/PatientCaseDetail.php:819); column in [create_patients_table.php](/home/user/myproject/database/migrations/2026_04_29_000002_create_patients_table.php:28); encrypted cast in [Patient.php](/home/user/myproject/app/Domains/Patients/Models/Patient.php:77). |
| FH — Family history | `caseReferralEdit_family_history` | `patients.family_history` | Yes | Modal input in [edit-case-referral-modal.blade.php](/home/user/myproject/resources/views/filament/physio/patients/partials/edit-case-referral-modal.blade.php:97); populated in [PatientCaseDetail.php](/home/user/myproject/app/Filament/Physio/Patients/Pages/PatientCaseDetail.php:1001); saved in [PatientCaseDetail.php](/home/user/myproject/app/Filament/Physio/Patients/Pages/PatientCaseDetail.php:820); column in [create_patients_table.php](/home/user/myproject/database/migrations/2026_04_29_000002_create_patients_table.php:29); encrypted cast in [Patient.php](/home/user/myproject/app/Domains/Patients/Models/Patient.php:78). |
| General Health Status | `caseReferralEdit_general_health_status` | `patients.general_health_status` | No cast found | Modal input in [edit-case-referral-modal.blade.php](/home/user/myproject/resources/views/filament/physio/patients/partials/edit-case-referral-modal.blade.php:111); populated in [PatientCaseDetail.php](/home/user/myproject/app/Filament/Physio/Patients/Pages/PatientCaseDetail.php:1002); saved in [PatientCaseDetail.php](/home/user/myproject/app/Filament/Physio/Patients/Pages/PatientCaseDetail.php:821); column in [create_patients_table.php](/home/user/myproject/database/migrations/2026_04_29_000002_create_patients_table.php:30); no `general_health_status` encrypted cast in [Patient.php](/home/user/myproject/app/Domains/Patients/Models/Patient.php:65). |
| Referral Diagnosis | `caseReferralEdit_diagnosis` | `patients.diagnosis` | Yes | Modal input in [edit-case-referral-modal.blade.php](/home/user/myproject/resources/views/filament/physio/patients/partials/edit-case-referral-modal.blade.php:125); populated in [PatientCaseDetail.php](/home/user/myproject/app/Filament/Physio/Patients/Pages/PatientCaseDetail.php:1003); saved in [PatientCaseDetail.php](/home/user/myproject/app/Filament/Physio/Patients/Pages/PatientCaseDetail.php:822); column in [create_patients_table.php](/home/user/myproject/database/migrations/2026_04_29_000002_create_patients_table.php:40); encrypted cast in [Patient.php](/home/user/myproject/app/Domains/Patients/Models/Patient.php:74). |

### Notes on undocumented fields

- The four fields the brief flagged as "missing from docs" are **implemented** today on `patients`: `note`, `pmh`, `family_history`, and `general_health_status` in [create_patients_table.php](/home/user/myproject/database/migrations/2026_04_29_000002_create_patients_table.php:28).
- None of the Step 2 fields are placeholders in the current case-detail Referral modal; each has a real backing patient column and a save path.

### Important drift: injuries also gained parallel referral/background columns

- In August 2026, `injuries` gained additive columns `referred_by_dr`, `date_of_referral`, `chief_complaint`, `past_medical_history`, `general_health_status`, `activities_personal`, `activities_work`, and `activities_devices` in [add_referral_background_columns_to_injuries_table.php](/home/user/myproject/database/migrations/2026_08_20_120000_add_referral_background_columns_to_injuries_table.php:13).
- The current case-detail Referral modal **does not write** to those injury referral columns. `saveCaseReferral()` explicitly saves only patient attributes in [PatientCaseDetail.php](/home/user/myproject/app/Filament/Physio/Patients/Pages/PatientCaseDetail.php:813).
- This is covered by tests asserting patient writes and no injury referral-column mutation in [tests/Feature/Filament/Physio/PatientCaseDetailReferralSaveTest.php](/home/user/myproject/tests/Feature/Filament/Physio/PatientCaseDetailReferralSaveTest.php:28).

## 3. Activities finding

### Current case-detail Activities card

- The collapsed Activities card display is built from `Injury` fields `activities_personal`, `activities_work`, and `activities_devices` in [resources/views/filament/physio/patients/cases/detail.blade.php](/home/user/myproject/resources/views/filament/physio/patients/cases/detail.blade.php:533).
- The Activities modal writes those same `injuries` columns through `UpdateCaseReferralBackgroundAction` in [app/Filament/Physio/Patients/Pages/PatientCaseDetail.php](/home/user/myproject/app/Filament/Physio/Patients/Pages/PatientCaseDetail.php:867) and [app/Domains/Injuries/Services/InjuryService.php](/home/user/myproject/app/Domains/Injuries/Services/InjuryService.php:145).
- `Injury` casts `activities_personal`, `activities_work`, and `activities_devices` as encrypted in [app/Domains/Injuries/Models/Injury.php](/home/user/myproject/app/Domains/Injuries/Models/Injury.php:66).

### Is Activities the same model as Referral?

- **No.** On the current case-detail page, Referral is patient-scoped while Activities is case-scoped.
- Referral card content comes from `combinedReferralDisplay()`, which reads from `Patient` in [app/Filament/Physio/Patients/Pages/PatientCaseDetail.php](/home/user/myproject/app/Filament/Physio/Patients/Pages/PatientCaseDetail.php:968).
- Activities card content comes from `$case->activities_*` in [resources/views/filament/physio/patients/cases/detail.blade.php](/home/user/myproject/resources/views/filament/physio/patients/cases/detail.blade.php:533).

### Is there an edit modal?

- **Yes.** Activities is not dead placeholder UI on the case-detail page.
- The modal is [resources/views/filament/physio/patients/partials/edit-case-activities-modal.blade.php](/home/user/myproject/resources/views/filament/physio/patients/partials/edit-case-activities-modal.blade.php:1), opened from the card in [cases/detail.blade.php](/home/user/myproject/resources/views/filament/physio/patients/cases/detail.blade.php:736), and saved by `saveCaseActivities()` in [PatientCaseDetail.php](/home/user/myproject/app/Filament/Physio/Patients/Pages/PatientCaseDetail.php:852).

### Legacy patient-level Activities still exists elsewhere

- Separately from the case-detail UI, the older Subjective Info flow still loads and saves `patients.activities_personal`, `patients.activities_work`, and `patients.activities_devices` in [app/Filament/Physio/Patients/Concerns/ManagesPatientSubjectiveSections.php](/home/user/myproject/app/Filament/Physio/Patients/Concerns/ManagesPatientSubjectiveSections.php:190) and [app/Filament/Physio/Patients/Concerns/ManagesPatientSubjectiveSections.php](/home/user/myproject/app/Filament/Physio/Patients/Concerns/ManagesPatientSubjectiveSections.php:933).
- The split is also asserted in tests: case-detail activity edits update injuries while leaving legacy patient activity columns unchanged in [tests/Feature/Filament/Physio/PatientCaseDetailReferralSaveTest.php](/home/user/myproject/tests/Feature/Filament/Physio/PatientCaseDetailReferralSaveTest.php:71).

## 4. Chronic Medication schema

### Real table/model

- Chronic Medication is backed by the `medication_history` table created in [database/migrations/2026_04_29_000007_create_medication_history_table.php](/home/user/myproject/database/migrations/2026_04_29_000007_create_medication_history_table.php:13).
- The Eloquent model is [app/Domains/Patients/Models/MedicationHistory.php](/home/user/myproject/app/Domains/Patients/Models/MedicationHistory.php:10), with `protected $table = 'medication_history'` at [MedicationHistory.php](/home/user/myproject/app/Domains/Patients/Models/MedicationHistory.php:20).
- The patient relationship is separate from referral data and keyed only by `user_id` in [MedicationHistory.php](/home/user/myproject/app/Domains/Patients/Models/MedicationHistory.php:46).

### Actual columns

| UI concept | Actual storage | Encrypted? | Evidence |
| --- | --- | --- | --- |
| Chronic Medication (name) | `medication_history.medicationm_name` | Yes | Column in [create_medication_history_table.php](/home/user/myproject/database/migrations/2026_04_29_000007_create_medication_history_table.php:16); fillable in [MedicationHistory.php](/home/user/myproject/app/Domains/Patients/Models/MedicationHistory.php:24); encrypted cast in [MedicationHistory.php](/home/user/myproject/app/Domains/Patients/Models/MedicationHistory.php:36). |
| Start Date | `medication_history.start_date` | No, date cast only | Column in [create_medication_history_table.php](/home/user/myproject/database/migrations/2026_04_29_000007_create_medication_history_table.php:19); cast in [MedicationHistory.php](/home/user/myproject/app/Domains/Patients/Models/MedicationHistory.php:34). |
| End Date | `medication_history.end_date` | No, date cast only | Column in [create_medication_history_table.php](/home/user/myproject/database/migrations/2026_04_29_000007_create_medication_history_table.php:20); cast in [MedicationHistory.php](/home/user/myproject/app/Domains/Patients/Models/MedicationHistory.php:35). |
| Dose / Freq. | `medication_history.dosage` plus `medication_history.frequency` | `dosage` yes; `frequency` no cast found | UI shows dosage and appends frequency in [medications-section.blade.php](/home/user/myproject/resources/views/filament/physio/patients/partials/medications-section.blade.php:91); schema columns in [create_medication_history_table.php](/home/user/myproject/database/migrations/2026_04_29_000007_create_medication_history_table.php:17) and [create_medication_history_table.php](/home/user/myproject/database/migrations/2026_04_29_000007_create_medication_history_table.php:18); create/update service writes both in [MedicationService.php](/home/user/myproject/app/Domains/Patients/Services/MedicationService.php:30) and [MedicationService.php](/home/user/myproject/app/Domains/Patients/Services/MedicationService.php:44). |
| Comments | **No backing column found** | N/A | Header exists in [medications-section.blade.php](/home/user/myproject/resources/views/filament/physio/patients/partials/medications-section.blade.php:21), but read rows render a hardcoded em dash in [medications-section.blade.php](/home/user/myproject/resources/views/filament/physio/patients/partials/medications-section.blade.php:97). The input under that header is bound to `medForm_frequency` / `medEditForm_frequency` in [medications-section.blade.php](/home/user/myproject/resources/views/filament/physio/patients/partials/medications-section.blade.php:47) and [medications-section.blade.php](/home/user/myproject/resources/views/filament/physio/patients/partials/medications-section.blade.php:136), which persists to `frequency`, not to a comments field, via [ManagesPatientMedications.php](/home/user/myproject/app/Filament/Physio/Patients/Concerns/ManagesPatientMedications.php:142) and [MedicationService.php](/home/user/myproject/app/Domains/Patients/Services/MedicationService.php:30). |

### Separate from referral today?

- **Yes.** `medication_history` is entirely separate from referral data today.
- Referral card/modal saves only `patients` columns in [PatientCaseDetail.php](/home/user/myproject/app/Filament/Physio/Patients/Pages/PatientCaseDetail.php:813).
- Case-detail Activities modal saves only `injuries` columns in [PatientCaseDetail.php](/home/user/myproject/app/Filament/Physio/Patients/Pages/PatientCaseDetail.php:867).
- `medication_history` is counted independently in repository cleanup/reporting code in [app/Domains/Patients/Repositories/PatientRepository.php](/home/user/myproject/app/Domains/Patients/Repositories/PatientRepository.php:929).

## 5. Additive options for a new referral-context medication field

These are recon options only. No preference chosen.

### Option A: single nullable text column on `patients`

- Add one nullable text column such as `referral_medication` alongside `general_health_status` and the other patient-scoped referral fields.
- Tradeoff: least-friction implementation because the current Referral modal already saves to `patients`, but the data stays unstructured and cannot support per-medication rows cleanly.

### Option B: new dedicated patient-linked referral-medications table

- Add a small additive table keyed by patient identity, for example `patient_referral_medications` with columns like `patient_id` or `user_id`, `medication_name`, `dose`, `notes`, and timestamps.
- Tradeoff: more UI and migration work now, but it preserves the product requirement that referral-context medication stay fully separate from `medication_history` while supporting structured entries later.

## 6. Open questions / drift worth flagging before Phase 2

- The brief assumes the case-detail Referral block is the authoritative place to extend. That is true for the current case-detail UX, but there is still older patient-level activities data and save logic under Subjective Info on `patients`, plus newer injury-level activity columns on `injuries`. Any Phase 2 work should decide whether legacy patient activities remain supported or should eventually be retired.
- `injuries` now also has referral/background-style columns from the additive migration on 2026-08-20, but the current case-detail Referral modal intentionally ignores them. That means there are two potential homes for some semantically similar data, even though the active UI currently treats Referral as patient-scoped.
- `General Health Status` on `patients` is **not encrypted** today, while the newer injury-level `general_health_status` is encrypted on the `Injury` model. If Phase 2 adds another referral-context medication field near this area, it is worth deciding intentionally whether that new field should be encrypted.
- The Chronic Medication table’s `Comments` header is misleading today: there is no comments column, and the visible read row never displays stored free text there. The only adjacent real field is `frequency`.

## 7. Verification notes

- Every Step 2 field above was traced to a concrete modal binding, save path, model/migration column, and cast status.
- No Step 2 field was "not found."
- Step 4 confirms the real `medication_history` columns are `id`, `user_id`, `medicationm_name`, `dosage`, `frequency`, `start_date`, `end_date`, `created_at`, and `updated_at` from [create_medication_history_table.php](/home/user/myproject/database/migrations/2026_04_29_000007_create_medication_history_table.php:13).
- `git status` could not be "zero changes" because the worktree was already dirty before the pass. This recon added only this audit document.
