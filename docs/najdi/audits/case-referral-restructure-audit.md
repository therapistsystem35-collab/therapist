# Case Referral Restructure Audit

Date: 2026-08-20
Scope: Phase 1 recon only for moving Referral/Activities to case details and Insurance to Overview.

## Executive Summary

Current storage does not match the requested domain split.

- The `subjective-info` page stores all target fields on the patient record via `patients` table columns and the patient profile update action/service path.
- The `patients/case` page currently only edits case data from the `injuries` table plus session-related records.
- The proposed move is not currently a pure UI relocation for Referral, Reason for Referral, or Activities. Those fields are patient-scoped in persistence today.
- Insurance already matches the requested patient-level scope in persistence and can likely move to Overview as a UI relocation only.
- Diagnosis is already duplicated in storage and UI today:
  - referral diagnosis: `patients.diagnosis`
  - case diagnosis: `injuries.diagnose`

## Current UI Implementation

### Source Page: `subjective-info`

Page class:
- `app/Filament/Physio/Patients/Pages/PatientSubjectiveInfo.php`

Main Blade:
- `resources/views/filament/physio/patients/folders/subjective-info.blade.php`

Save logic trait:
- `app/Filament/Physio/Patients/Concerns/ManagesPatientSubjectiveSections.php`

Validation rules:
- `app/Domains/Patients/Requests/UpdatePhysioPatientProfileRequest.php`

Relevant sections in Blade:

- Clinical Intake tab, Activities block:
  - `resources/views/filament/physio/patients/folders/subjective-info.blade.php:385`
- Insurance section:
  - `resources/views/filament/physio/patients/folders/subjective-info.blade.php:493`
- Referral section:
  - `resources/views/filament/physio/patients/folders/subjective-info.blade.php:517`
- Reason for referral subsection:
  - `resources/views/filament/physio/patients/folders/subjective-info.blade.php:534`

Current submit methods:

- Overview:
  - `saveOverviewDetails()` in `app/Filament/Physio/Patients/Concerns/ManagesPatientSubjectiveSections.php:501`
- Clinical Intake:
  - `saveClinicalIntakeDetails()` in `app/Filament/Physio/Patients/Concerns/ManagesPatientSubjectiveSections.php:769`
- Insurance & Referral:
  - `saveInsuranceReferralDetails()` in `app/Filament/Physio/Patients/Concerns/ManagesPatientSubjectiveSections.php:815`

### Destination Page: `patients/case`

Page class:
- `app/Filament/Physio/Patients/Pages/PatientCaseDetail.php`

Main Blade:
- `resources/views/filament/physio/patients/cases/detail.blade.php`

Current layout:

- top summary grid / pain map row:
  - `resources/views/filament/physio/patients/cases/detail.blade.php:259`
- notes/discharge card row:
  - `resources/views/filament/physio/patients/cases/detail.blade.php:309`
- separate collapsible discharge summary card:
  - `resources/views/filament/physio/patients/partials/discharge-summary-card.blade.php:1`
- sessions collapsible section:
  - `resources/views/filament/physio/patients/cases/detail.blade.php:382`

Current case edit path:

- page invokes `UpdateCaseAction`
  - `app/Filament/Physio/Patients/Pages/PatientCaseDetail.php:557`
- action delegates to `InjuryService`
  - `app/Domains/Injuries/Actions/UpdateCaseAction.php:17`
- service persists via repository
  - `app/Domains/Injuries/Services/InjuryService.php:91`
  - `app/Domains/Injuries/Repositories/InjuryRepository.php:59`

### Destination Area: Overview tab

Overview tab lives in:
- `resources/views/filament/physio/patients/folders/subjective-info.blade.php:213`

Emergency Contact currently lives inside:
- `resources/views/filament/physio/patients/_portal-identity-fields.blade.php:217`

Overview save method:
- `app/Filament/Physio/Patients/Concerns/ManagesPatientSubjectiveSections.php:501`

## Field-to-Table / Column Mapping

### Activities

| UI field | Livewire property | Current table.column | Current save method |
|---|---|---|---|
| Personal Activities | `profileForm_activities_personal` | `patients.activities_personal` | `saveClinicalIntakeDetails()` |
| Occupational / Work Activities | `profileForm_activities_work` | `patients.activities_work` | `saveClinicalIntakeDetails()` |
| Assistive / Adaptive Devices | `profileForm_activities_devices` | `patients.activities_devices` | `saveClinicalIntakeDetails()` |

Evidence:
- Blade bindings at `resources/views/filament/physio/patients/folders/subjective-info.blade.php:390`
- fill/save in `app/Filament/Physio/Patients/Concerns/ManagesPatientSubjectiveSections.php:190`, `:797`
- rules in `app/Domains/Patients/Requests/UpdatePhysioPatientProfileRequest.php:231`

### Insurance

| UI field | Livewire property | Current table.column | Current save method |
|---|---|---|---|
| Insurance Provider | `profileForm_insurance_provider` | `patients.insurance_provider` | `saveInsuranceReferralDetails()` |
| Holder Name | `profileForm_insurance_holder_name` | `patients.insurance_holder_name` | `saveInsuranceReferralDetails()` |
| Insurance Tel. | `profileForm_insurance_phone` | `patients.insurance_phone` | `saveInsuranceReferralDetails()` |

Evidence:
- Blade bindings at `resources/views/filament/physio/patients/folders/subjective-info.blade.php:499`
- fill/save in `app/Filament/Physio/Patients/Concerns/ManagesPatientSubjectiveSections.php:187`, `:832`
- rules in `app/Domains/Patients/Requests/UpdatePhysioPatientProfileRequest.php:206`

### Referral

| UI field | Livewire property | Current table.column | Current save method |
|---|---|---|---|
| Referred by Dr. | `profileForm_reffered_by` | `patients.reffered_by` | `saveInsuranceReferralDetails()` |
| Date of referral | `profileForm_referred_date` | `patients.referred_date` | `saveInsuranceReferralDetails()` |

Evidence:
- Blade bindings at `resources/views/filament/physio/patients/folders/subjective-info.blade.php:522`
- fill/save in `app/Filament/Physio/Patients/Concerns/ManagesPatientSubjectiveSections.php:143`, `:836`
- rules in `app/Domains/Patients/Requests/UpdatePhysioPatientProfileRequest.php:190`

### Reason for Referral

| UI field | Livewire property | Current table.column | Current save method |
|---|---|---|---|
| CC — Chief Complaint | `profileForm_note` | `patients.note` | `saveInsuranceReferralDetails()` |
| PMH — Past Medical History | `profileForm_pmh` | `patients.pmh` | `saveInsuranceReferralDetails()` |
| FH — Family History | `profileForm_family_history` | `patients.family_history` | `saveInsuranceReferralDetails()` |
| GHS — General Health Status | `profileForm_general_health_status` | `patients.general_health_status` | `saveInsuranceReferralDetails()` |
| Diagnosis | `profileForm_diagnosis` | `patients.diagnosis` | `saveInsuranceReferralDetails()` |

Evidence:
- Blade bindings at `resources/views/filament/physio/patients/folders/subjective-info.blade.php:537`
- fill/save in `app/Filament/Physio/Patients/Concerns/ManagesPatientSubjectiveSections.php:145`, `:838`
- rules in `app/Domains/Patients/Requests/UpdatePhysioPatientProfileRequest.php:190`

## DDD / Read-Write Path

### Subjective Info path

For all fields being moved, current persistence path is:

1. Blade binds to Livewire public properties in:
   - `resources/views/filament/physio/patients/folders/subjective-info.blade.php`
2. `PatientSubjectiveInfo` page uses:
   - `app/Filament/Physio/Patients/Pages/PatientSubjectiveInfo.php`
3. Save methods live in trait:
   - `app/Filament/Physio/Patients/Concerns/ManagesPatientSubjectiveSections.php`
4. Section writes call:
   - `UpdatePatientProfileDetailsAction::executeAttributes()`
   - `app/Domains/Patients/Actions/Patient/UpdatePatientProfileDetailsAction.php:30`
5. Action delegates to:
   - `PatientService::updateProfileAttributes()`
   - `app/Domains/Patients/Services/PatientService.php:388`
6. Service delegates to:
   - `PatientRepository::updateProfileDetails()`
   - `app/Domains/Patients/Repositories/PatientRepository.php:717`
7. Repository updates:
   - `App\Domains\Patients\Models\Patient`

Important guardrail:
- `persistProfileSection()` filters section writes through `PatientProfileSectionAttributes::onlyAllowed()`
  - `app/Filament/Physio/Patients/Concerns/ManagesPatientSubjectiveSections.php:1002`
  - `app/Domains/Patients/Support/PatientProfileSectionAttributes.php:13`

### Case page path

Current case page writes are separate and case-scoped:

1. Blade:
   - `resources/views/filament/physio/patients/cases/detail.blade.php`
2. Page:
   - `app/Filament/Physio/Patients/Pages/PatientCaseDetail.php`
3. Update action:
   - `app/Domains/Injuries/Actions/UpdateCaseAction.php`
4. Service:
   - `app/Domains/Injuries/Services/InjuryService.php`
5. Repository:
   - `app/Domains/Injuries/Repositories/InjuryRepository.php`
6. Model:
   - `app/Domains/Injuries/Models/Injury.php`

## Schema / Migration Findings

Patient fields are defined on `patients`:
- `database/migrations/2026_04_29_000002_create_patients_table.php`

Relevant columns:
- `insurance_provider`
- `insurance_holder_name`
- `insurance_phone`
- `pmh`
- `family_history`
- `general_health_status`
- `activities_personal`
- `activities_work`
- `activities_devices`
- `reffered_by`
- `referred_date`
- `diagnosis`
- `note`
- `clinical_note`

Case diagnosis is defined on `injuries`:
- `database/migrations/2026_04_29_000013_create_injuries_table.php`
- relevant column: `diagnose`

Encryption/casts:
- patient referral/insurance/activity text is encrypted on `Patient`
  - `app/Domains/Patients/Models/Patient.php:64`
- case diagnosis is encrypted on `Injury`
  - `app/Domains/Injuries/Models/Injury.php:46`

No migration was found that case-scopes referral/activity fields. Today they are patient-scoped in schema, not just in UI.

Intentional typo columns noted and untouched:
- `reffered_by`
- `diagnose`
- `family_tel`

The other typo columns listed in the prompt were not part of this recon path and were not touched.

## Diagnosis Duplication Finding

Current duplication is real and uses two different columns.

### Usage A: Reason for Referral diagnosis

- UI location:
  - `resources/views/filament/physio/patients/folders/subjective-info.blade.php:558`
- data source:
  - `patients.diagnosis`
- fill/save:
  - `app/Filament/Physio/Patients/Concerns/ManagesPatientSubjectiveSections.php:145`
  - `app/Filament/Physio/Patients/Concerns/ManagesPatientSubjectiveSections.php:838`

### Usage B: Case summary diagnosis

- UI location:
  - `resources/views/filament/physio/patients/cases/detail.blade.php:272`
- data source:
  - `injuries.diagnose`
- case edit modal binding:
  - `resources/views/filament/physio/patients/partials/edit-case-modal.blade.php:129`
- save path:
  - `app/Filament/Physio/Patients/Pages/PatientCaseDetail.php:522`
  - `app/Domains/Injuries/Services/InjuryService.php:112`

### Downstream export/report usage

- patient record export includes patient-level diagnosis, PMH, FH, GHS, insurance, activities
  - `resources/views/exports/patient-record.blade.php:250`
  - `resources/views/exports/patient-record.blade.php:295`
- case report includes case-level diagnosis and patient-level referred by
  - `resources/views/exports/patient-case-report.blade.php:139`
  - `resources/views/exports/patient-case-report.blade.php:151`
- therapist export payload includes both:
  - patient referral diagnosis at `app/Domains/Exports/Actions/GenerateTherapistExportAction.php:257`
  - case diagnosis at `app/Domains/Exports/Actions/GenerateTherapistExportAction.php:295`

### Options to review

1. Keep both
   - patient-level referral diagnosis remains separate from case diagnosis
   - lowest migration risk
   - maintains current exports without remapping
2. Merge into case diagnosis
   - requires deciding what happens to existing `patients.diagnosis` data
   - not a UI-only move
3. Keep both but rename the case-page subsection field label to `Referral Diagnosis`
   - clarifies distinction without changing persistence

## Family History Placement Finding

I did not find any separate case-scoped `family_history` field or table.

Current references found are all patient-level:

- patient model / schema:
  - `database/migrations/2026_04_29_000002_create_patients_table.php:29`
  - `app/Domains/Patients/Models/Patient.php:56`
- subjective-info referral form:
  - `resources/views/filament/physio/patients/folders/subjective-info.blade.php:548`
- save path:
  - `app/Filament/Physio/Patients/Concerns/ManagesPatientSubjectiveSections.php:149`
  - `app/Filament/Physio/Patients/Concerns/ManagesPatientSubjectiveSections.php:841`
- exports:
  - `resources/views/exports/patient-record.blade.php:321`
  - `app/Domains/Exports/Actions/GenerateTherapistExportAction.php:262`
- tests:
  - `tests/Feature/Filament/Physio/PatientProfileSectionSaveTest.php:174`

I did not find any other patient-page section outside subjective-info using `family_history` as a standalone editable patient-level field.

### Options to review

1. Keep as patient-level
   - consistent with current schema, model, export payloads, and test coverage
2. Move to case-level
   - would require new case-scoped persistence, migration/backfill strategy, and export/report decisions

## UX / UI Consistency Check

### Case Details conventions found

Existing case page patterns support the proposed section structure.

- Summary facts use the `pcd-*` case detail design system:
  - `resources/views/filament/physio/patients/cases/detail.blade.php:260`
- Notes and Discharge Summary use card blocks with header label + pencil/eye icon buttons:
  - `resources/views/filament/physio/patients/cases/detail.blade.php:314`
  - `resources/views/filament/physio/patients/cases/detail.blade.php:342`
- Collapsible section pattern already exists for:
  - Discharge summary: `resources/views/filament/physio/patients/partials/discharge-summary-card.blade.php:2`
  - Sessions: `resources/views/filament/physio/patients/cases/detail.blade.php:382`

Conclusion:
- A new `Referral & Background` section can match existing case-page card, toggle, section-heading, and icon-button conventions.
- Collapsed-by-default would fit the existing collapsible affordance used by Sessions and Discharge Summary.

### Label casing and helper text conventions

Current conventions are mixed by page.

- `subjective-info` commonly uses sentence case labels and helper text like:
  - `Fill when clinically relevant`
  - `Provider and policy details when available`
- case page uses:
  - uppercase micro-label styling via CSS for block labels
  - sentence case visible text such as `Discharge summary`, `Case type`, `Body area`

Conclusion:
- Reusing case-page label/section style is feasible.
- If helper text is added, it should follow existing short, plain, clinically-oriented phrasing rather than introduce a new tone.

### Icon-button pattern

Confirmed existing reuse pattern:

- pencil and eye buttons on case notes/discharge blocks:
  - `resources/views/filament/physio/patients/cases/detail.blade.php:319`
  - `resources/views/filament/physio/patients/cases/detail.blade.php:329`
  - `resources/views/filament/physio/patients/cases/detail.blade.php:347`
  - `resources/views/filament/physio/patients/cases/detail.blade.php:357`

Conclusion:
- New Referral / Reason for Referral / Activities subsections should follow this same pencil + eye icon-button pattern if they are rendered as read-first content blocks.

### Touch target sizing and color contrast

Current shared icon button style:
- `public/css/filament/Physio/Patient/patientCaseDetail.css:1175`

Findings:
- `.pcd-case-block__view` is `28px x 28px`
- color is `#64748b` on white, hover `#1a6b9e` on `#eef5fa`

Assessment:
- color contrast appears visually acceptable for iconography in normal state
- touch target size is below the commonly recommended 44px minimum for touch controls

This is an existing pattern, not introduced by this task, but it is relevant if the same buttons are reused for the new section.

### Responsive/CSS convention check

Findings:

- shared case-detail CSS is scoped and uses raw `@media`
  - e.g. `public/css/filament/Physio/Patient/patientCaseDetail.css:24`
- design-system classes are consistently prefixed (`pcd-*`)
  - shared include at `resources/views/filament/physio/styles.blade.php:8`

However:
- the case-detail Blade markup itself uses Tailwind responsive utilities such as:
  - `text-xl! md:text-2xl!`
  - `mx-4 md:mx-0`
  - `w-full! md:w-auto!`
  - `min-h-[44px] md:min-h-0`
- examples in:
  - `resources/views/filament/physio/patients/cases/detail.blade.php:101`
  - `resources/views/filament/physio/patients/cases/detail.blade.php:630`
  - `resources/views/filament/physio/patients/cases/detail.blade.php:814`

Conclusion:
- CSS files follow the raw `@media` convention.
- The case-detail Blade is not fully free of Tailwind responsive utilities today.

## Tests / Existing Coverage Relevant to Move

Current feature coverage exists for patient-section saves, including the target fields:
- `tests/Feature/Filament/Physio/PatientProfileSectionSaveTest.php:155`

That test currently asserts:
- insurance saves through patient profile section path
- referral saves through patient profile section path
- family history saves through patient profile section path
- activities remain patient profile fields

This means Phase 2 will need test updates if persistence or save endpoints change.

## Risk Assessment for Phase 2

### Low-risk UI move

- Insurance to Overview
  - current persistence is already patient-level
  - can likely reuse `saveOverviewDetails()` or a nearby patient-section save path

### Not low-risk / not UI-only as currently modeled

- Referral
- Reason for Referral
- Activities

Reason:
- all currently persist to `patients` columns, not `injuries`
- moving them onto the case page without schema/service changes would display patient-scoped data as if it were case-scoped

## Recommendation Boundary for Phase 2

Before implementation, explicit decisions are needed on:

1. Diagnosis
   - keep both
   - merge
   - relabel one as referral diagnosis
2. Family History
   - keep patient-level
   - move to case-level
3. Data model for Referral / Reason for Referral / Activities
   - leave on `patients` and only change UI placement
   - or introduce case-scoped storage on `injuries` or related case tables

Given current schema, presenting those patient columns inside `patients/case` would create a mismatch between UI meaning and storage semantics.

## Stop Point

Phase 1 recon is complete.

No implementation work has been performed beyond this audit file.
