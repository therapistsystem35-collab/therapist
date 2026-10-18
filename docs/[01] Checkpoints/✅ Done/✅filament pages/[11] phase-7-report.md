# Phase 7 report — Medical history thin-down (P3)

**Date:** 2026-09-12  
**Status:** ✅ Complete  
**Plan:** `[01] phased-fat-pages-plan.md` Phase 7

---

## What changed

### Domain & Application (new)

| Piece | Path | Purpose |
|-------|------|---------|
| Pagination Helper | `app/Domains/Patients/Support/SectionPaginationHelper.php` | Centralized pagination calculations (`lastPage`, `effectivePage`, `rowOffset`, `clampPage`) across medical history sections. |
| Rehab Rule Bag | `app/Domains/Patients/Requests/RehabilitationRecordRules.php` | Centralized store/update rules, field length constants, and validation messages for previous rehabilitation records. |
| Surgical Rule Bag | `app/Domains/Patients/Requests/SurgicalHistoryRecordRules.php` | Centralized store/update rules, field length constants, and validation messages for surgical history records. |
| Medication Rule Bag | `app/Domains/Patients/Requests/MedicationHistoryRecordRules.php` | Centralized store/update rules, field length constants, and validation messages for patient medications. |
| Document Rule Bag | `app/Domains/Patients/Requests/PatientDocumentRecordRules.php` | Centralized upload/edit rules, category whitelist, file size / mime rules, and validation messages for patient documents. |
| Sleep Pattern Rule Bag | `app/Domains/Patients/Requests/PatientSleepPatternRules.php` | Centralized length constants, validation rules, and error messages for patient sleep pattern notes. |

### Presentation thinned

- **`PatientMedicalHistory.php`**:
  - Computed pagination properties (`getChronicLastPageProperty`, `getAllergyLastPageProperty`, `getRehabLastPageProperty`, `getSurgicalLastPageProperty`, `getDocumentsLastPageProperty`, `getEffectiveChronicPageProperty`, `getEffectiveAllergyPageProperty`, `getEffectiveRehabPageProperty`, `getEffectiveSurgicalPageProperty`, `getEffectiveDocumentsPageProperty`, `getChronicRowOffsetProperty`, `getAllergyRowOffsetProperty`, `getRehabRowOffsetProperty`, `getSurgicalRowOffsetProperty`) delegate directly to `SectionPaginationHelper`.
  - `gotoChronicPage`, `gotoAllergyPage`, `gotoRehabPage`, `gotoSurgicalPage`, and `gotoDocumentsPage` clamp target page numbers using `SectionPaginationHelper::clampPage(...)`.
  - `saveSleepPattern` validates using `PatientSleepPatternRules::rules()` and `messages()`.
  - `saveRehab` and `updateRehab` validate via `RehabilitationRecordRules::storeRules()` and `updateRules()`.
  - `saveSurgical` and `updateSurgical` validate via `SurgicalHistoryRecordRules::storeRules()` and `updateRules()`.
  - `uploadDocument` and `saveDocumentEdit` validate via `PatientDocumentRecordRules::uploadRules()` and `editRules()`.
  - Removed duplicate private rule builders: `rehabStoreRules()`, `rehabUpdateRules()`, `rehabValidationMessages()`, `surgicalStoreRules()`, `surgicalUpdateRules()`, `surgicalValidationMessages()`.
  - Replaced hard-coded integer constants with aliases referencing the canonical rule bag constants to preserve full backward compatibility with any Blade view template access.

- **`ManagesPatientMedications.php`**:
  - Pagination properties (`getMedicationLastPageProperty`, `getEffectiveMedicationPageProperty`, `getMedicationRowOffsetProperty`) and `gotoMedicationPage` delegate to `SectionPaginationHelper`.
  - `saveMedication` and `updateMedication` validate via `MedicationHistoryRecordRules::storeRules()` and `updateRules()`.
  - Class constants point to `MedicationHistoryRecordRules` constants.

### Authorization verified on every mutation

Every single mutation retains `$this->authorize(...)` before execution:
- Chronic condition: `saveChronicCondition`, `update`, `delete` → `$this->authorize('update', $this->patient)`
- Allergy: `saveAllergy`, `update`, `delete` → `$this->authorize('update', $this->patient)`
- Sleep pattern: `saveSleepPattern` → `$this->authorize('update', $this->patient)`
- Rehabilitation: `saveRehab`, `updateRehab`, `deleteRehab` → `$this->authorize('update', $this->patient)`
- Surgical history: `saveSurgical`, `updateSurgical`, `deleteSurgical` → `$this->authorize('update', $this->patient)`
- Documents: `uploadDocument` (`$this->authorize('update', $this->patient)` & `$this->authorize('create', FileUsage::class)`), `saveDocumentEdit`, `deleteDocument`
- Medications: `saveMedication`, `updateMedication`, `deleteMedication` → `$this->authorize('update', $this->patient)`

---

## Behaviour freeze

| Concern | Freeze |
|---------|--------|
| Focus after save UX | Inline form reset, tab selection, and focus dispatches preserved verbatim |
| Document signed URL | Document signed URL download flow and storage quota assertions intact |
| Inline add-form lifecycle | Add/cancel/edit states, tab switching cleanup, and draft clearing untouched |

---

## Tests

| Suite | Result |
|-------|--------|
| `tests/Unit/Domains/Patients/Support/SectionPaginationHelperTest.php` | ✅ 4 passed |
| `tests/Unit/Domains/Patients/Requests/PatientMedicalHistoryRulesTest.php` | ✅ 5 passed |
| `tests/Unit/Domains/Patients/Actions/Medication/` | ✅ 13 passed |
| `tests/Unit/Domains/Patients/Repositories/MedicationRepositoryTest.php` | ✅ 5 passed |
| `tests/Feature/Filament/Physio/PatientMedicalHistoryClinicalSectionsTest.php` | ✅ 23 passed |
| `tests/Feature/Filament/Physio/PatientMedicalHistoryDocumentsTest.php` | ✅ 11 passed |
| `tests/Feature/Filament/Physio/PatientMedicalHistorySleepPatternTest.php` | ✅ 6 passed |
| `tests/Feature/Filament/Physio/PatientMedicalHistoryQueryCountTest.php` | ✅ 1 passed |
| **Combined Phase 7 test run** | **✅ 68 passed (314 assertions)** |

---

## LOC impact

| File | Baseline (Phase 0) | Post-Phase 6 | Post-Phase 7 | Δ vs Phase 0 |
|------|--------------------|--------------|--------------|--------------|
| `PatientMedicalHistory.php` | 1782 | 1789 | 1665 | −117 |
| `ManagesPatientMedications.php` | 407 | 407 | 379 | −28 |
| **Top 10 total** | **14601** | **14038** | **13914** | **−687** |

---

## Exit criteria

- [x] No new domain rules added to the Page.
- [x] Validation not redefined in incompatible ways between sections.
- [x] Pest green; add/edit/delete one item per major section smoke.
