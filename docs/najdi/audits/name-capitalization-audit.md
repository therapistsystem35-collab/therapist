# Name Capitalization Audit

Date: 2026-08-26

Scope: Phase 1 read-only audit for personal-name inputs that should later get shared client-side capitalization and Action-layer server-side normalization. Per follow-up scope, Exercise "Name" and Template "Name" are also normalized with the same title-casing behavior. Medication names, finance category names, case titles/causes, workplaces, insurance providers, and relationship labels remain excluded.

## Summary

- The affected UI is mostly custom Blade + Livewire/Alpine, not Filament `TextInput::make()` schemas.
- I did not find an existing shared `x-form-input` wrapper used by these name fields. Existing shared components include `x-form-modal`, `x-form-field-error`, `x-phone-country-input`, `x-nationality-select`, and lower-level `components/ui/form/*`.
- `resources/js/app.js` is currently empty. Existing custom global Alpine behaviors are shipped mostly through public JS files such as `public/js/shared/flag-searchable-select.js`, plus page-local `x-data` blocks.
- Server persistence for several thin Actions currently delegates unchanged DTOs to Services. Phase 3 will need to normalize inside the Action layer before delegation, which likely means rebuilding DTOs or otherwise preparing normalized data inside the Action method.
- Patient profile section saves for `mother_name`, `father_name`, and `reffered_by` route through `UpdatePatientProfileDetailsAction::executeAttributes()` when called from the Physio patient profile concern, rather than a dedicated `UpdatePatientProfileAction` method.

## Field Inventory

| Area | View file | Fields | Rendering | Current model binding | Persisting path |
| --- | --- | --- | --- | --- | --- |
| Admin therapist create | `resources/views/filament/admin/TherapistPage/AddTherapist.blade.php:25` | `first_name`, `middle_name`, `last_name` | Custom Blade inputs inside `x-form-modal`; Livewire inputs with existing therapist-create Alpine validator callbacks | `wire:model="createData.first_name"`, `createData.middle_name`, `createData.last_name` | `app/Filament/Admin/Pages/Therapist/Therapists.php` builds `CreateTherapistDTO`; `app/Domains/Therapists/Actions/CreateTherapistAction.php` delegates to `TherapistService::createTherapist()`; service writes `users.first_name/middle_name/last_name` |
| Admin therapist edit | `resources/views/filament/admin/TherapistPage/EditTherapist.blade.php:25` | `first_name`, `middle_name`, `last_name` | Custom Blade inputs inside `x-form-modal`; Livewire blur bindings | `wire:model.blur="editData.first_name"`, `editData.middle_name`, `editData.last_name` | `app/Filament/Admin/Pages/Therapist/Therapists.php` and `app/Filament/Admin/Pages/Therapist/TherapistDetails.php` build `UpdateTherapistDTO`; `app/Domains/Therapists/Actions/UpdateTherapistAction.php` delegates to `TherapistService::updateTherapist()`; service updates user identity fields |
| Admin create admin | `resources/views/filament/admin/pages/partials/create-admin-modal.blade.php:19` | `first_name`, `middle_name`, `last_name` | Custom Blade inputs inside `x-form-modal`; Livewire blur bindings | `wire:model.blur="createData.first_name"`, `createData.middle_name`, `createData.last_name` | `app/Filament/Admin/Pages/Admins.php` builds `CreateAdminUserData`; `app/Domains/Users/Actions/CreateAdminUserAction.php` writes `users.first_name/middle_name/last_name` |
| Admin edit admin | `resources/views/filament/admin/pages/partials/admin-edit-form-fields-alpine.blade.php:8` | `first_name`, `middle_name`, `last_name` | Custom Blade partial using Alpine draft state | `x-model="editDraft.first_name"`, `editDraft.middle_name`, `editDraft.last_name`; submitted by page Alpine/Livewire flow | `app/Filament/Admin/Pages/Admins.php` builds `UpdateAdminUserData`; `app/Domains/Users/Actions/UpdateAdminUserAction.php` force-fills user identity fields |
| Admin add patient modal | `resources/views/filament/admin/pages/partials/add-patient-modal.blade.php:27` | patient `first_name`, `middle_name`, `last_name`; guardian `guardian_first_name`, `guardian_last_name` | Custom Blade inputs inside `x-form-modal`; Livewire bindings; search/create modal | `wire:model="addForm_firstName"`, `addForm_middleName`, `addForm_lastName`; guardian equivalents | `app/Filament/Admin/Pages/Patients.php` builds `AdminCreatePatientData`; `app/Domains/Patients/Actions/Admin/AdminCreatePatientAction.php` writes new patient `users.*` directly and delegates guardian creation to `GuardianService` |
| Admin patient detail edit | `resources/views/filament/admin/pages/patient-detail.blade.php:123` | patient `first_name`, `middle_name`, `last_name` | Custom Blade inputs in detail page edit state | `wire:model="editFirstName"`, `editMiddleName`, `editLastName` | `app/Filament/Admin/Pages/PatientDetail.php` builds `AdminUpdatePatientIdentityData`; currently calls `AdminPatientService::updateIdentity()` directly, which updates via repository. No Action wrapper found for this update path |
| Physio add patient modal | `resources/views/filament/physio/pages/partials/add-patient-modal.blade.php:51` | patient `first_name`, `middle_name`, `last_name`; guardian `guardian_first_name`, `guardian_last_name` | Custom Blade inputs inside `x-form-modal`; Livewire blur bindings | `wire:model.blur="addForm_firstName"`, `addForm_middleName`, `addForm_lastName`; guardian equivalents | `app/Filament/Physio/Pages/PatientsList.php` builds `CreatePatientData`; `app/Domains/Patients/Actions/Patient/CreatePatientAction.php` delegates to `PatientService::createForTherapist()`; service writes new patient `users.*` and delegates guardian creation to `GuardianService` |
| Physio appointment booking walk-in | `resources/views/filament/physio/pages/partials/appointment-form-modal.blade.php:106` | walk-in patient display name | Custom Blade input with inline picker Alpine component | `wire:model.live.debounce.300ms="newPatient"` plus local `draft` | `app/Filament/Physio/Pages/Appointments.php` builds `CreateAppointmentData` with `guestPatientName`; `app/Domains/Appointments/Actions/CreateAppointmentAction.php` delegates to `AppointmentService::create()`; service trims and writes `appointment_schedules.guest_patient_name` |
| Physio patient profile identity | `resources/views/filament/physio/patients/_portal-identity-fields.blade.php:21` | patient `first_name`, `middle_name`, `last_name` | Custom Blade inputs; only rendered if `canTherapistEditIdentityField()` allows edit | `wire:model="profileForm_first_name"`, `profileForm_middle_name`, `profileForm_last_name` | `app/Filament/Physio/Patients/Concerns/ManagesPatientSubjectiveSections.php` builds `UpdateSharedPatientIdentityData`; `app/Domains/Patients/Actions/UpdateSharedPatientIdentityAction.php` delegates to `PatientIdentityService::updateSharedIdentity()` |
| Physio patient profile emergency/insurance names | `resources/views/filament/physio/patients/_portal-identity-fields.blade.php:226` | `emergency_contact_name`, `insurance_holder_name` | Custom Blade inputs | `wire:model="profileForm_emergency_contact_name"`, `profileForm_insurance_holder_name` | Same concern persists section attributes via `UpdatePatientProfileDetailsAction::executeAttributes()` for overview saves, and/or `UpdatePatientProfileDetailsAction::execute()` for full profile saves |
| Physio patient profile social/background | `resources/views/filament/physio/patients/folders/subjective-info.blade.php:495` | `mother_name`, `father_name` | Custom Blade inputs in Subjective Info social/background section | `wire:model="profileForm_mother_name"`, `profileForm_father_name` | `ManagesPatientSubjectiveSections::savePatientInfo()` / `saveClinicalIntakeDetails()` call `UpdatePatientProfileDetailsAction::executeAttributes()`; full profile DTO path is `UpdatePatientProfileDetailsAction::execute()` |
| Physio patient profile referral | `resources/views/filament/physio/patients/partials/edit-case-referral-modal.blade.php:29` | patient-level `reffered_by` (intentional typo column) | Custom Blade input in modal, `wire:ignore` form | `wire:model.blur="caseReferralEdit_reffered_by"` | `ManagesPatientSubjectiveSections::saveCaseReferral()` persists `reffered_by` through `UpdatePatientProfileDetailsAction::executeAttributes()` |
| Physio case referral background | `resources/views/filament/physio/patients/partials/edit-case-referral-background-modal.blade.php:29` | case-level `referred_by_dr` | Custom Blade input in modal, `wire:ignore` form | `wire:model.blur="caseReferralEdit_referred_by_dr"` | `PatientCaseDetail` builds `UpdateCaseReferralBackgroundData`; `InjuryService` persists `injuries.referred_by_dr`. This is doctor/person name but not part of patient profile storage |
| Patient-facing profile | `resources/views/filament/patient/pages/profile.blade.php:138` | patient `firstName`, `middleName`, `lastName` | Custom Blade inputs in patient panel profile form | `wire:model="firstName"`, `wire:model="middleName"`, `wire:model="lastName"` | `app/Filament/Patient/Pages/Profile.php` builds `UpdateSharedPatientIdentityData`; `app/Domains/Patients/Actions/UpdateSharedPatientIdentityAction.php` delegates to `PatientIdentityService::updateSharedIdentity()` |
| Physio settings profile | `resources/views/filament/physio/pages/settings.blade.php:188` | therapist `first_name`, `middle_name`, `last_name` | Custom Blade inputs in settings page | `wire:model.blur="formProfile.first_name"`, `formProfile.middle_name`, `formProfile.last_name` | `app/Filament/Physio/Pages/Settings.php` likely uses `UpdateAuthenticatedUserProfileAction`; Action writes `users.first_name/middle_name/last_name` |

## Persisting Actions To Normalize In Phase 3

- `app/Domains/Therapists/Actions/CreateTherapistAction.php` for therapist first/middle/last name.
- `app/Domains/Therapists/Actions/UpdateTherapistAction.php` for therapist first/middle/last name.
- `app/Domains/Users/Actions/CreateAdminUserAction.php` for admin first/middle/last name.
- `app/Domains/Users/Actions/UpdateAdminUserAction.php` for admin first/middle/last name.
- `app/Domains/Users/Actions/UpdateAuthenticatedUserProfileAction.php` for authenticated therapist profile first/middle/last name.
- `app/Domains/Patients/Actions/Admin/AdminCreatePatientAction.php` for Admin-created patient first/middle/last name and guardian first/last name.
- `app/Domains/Patients/Actions/Patient/CreatePatientAction.php` for Physio-created patient first/middle/last name and guardian first/last name. Note: service also has an existing-user link branch that intentionally reuses existing user identity untouched.
- `app/Domains/Patients/Actions/UpdateSharedPatientIdentityAction.php` for patient identity edits from Physio and Patient panels.
- `app/Domains/Patients/Actions/Patient/UpdatePatientProfileDetailsAction.php` for `mother_name`, `father_name`, `reffered_by`, `emergency_contact_name`, and `insurance_holder_name` through both DTO and `executeAttributes()` paths.
- `app/Domains/Appointments/Actions/CreateAppointmentAction.php` for walk-in `guestPatientName`.

## Action Boundary Gaps / Questions For Approval

- `AdminPatientService::updateIdentity()` is called directly from `app/Filament/Admin/Pages/PatientDetail.php` for Admin patient detail edits. Approved decision: normalize at the `PatientDetail.php` call site right before invoking the service. Do not add a new Action wrapper in this task; track that as architecture debt for a future boundary cleanup.
- `GuardianService::resolveOrCreateGuardian()` creates guardian users and receives first/last names from both Admin and Physio patient create flows. Because the final decision says normalize at Actions, the two create Actions should normalize guardian names before this service is called; adding normalization inside `GuardianService` would be defense-in-depth but would violate the stated boundary unless approved.
- `caseReferralEdit_referred_by_dr` is a case-level doctor/person name. It is adjacent to PRD "referred-by/doctor name" wording but not the patient-level `patients.reffered_by` field. Please confirm whether Phase 2/3 should include this case-level `injuries.referred_by_dr` field.
- `emergency_contact_name` and `insurance_holder_name` are personal names found in the same patient profile forms. They were not listed in the prompt examples, but they are profile personal-name fields. Please confirm whether to include them.
- Guardian first/last names are personal names and persisted. They were not in the example list but are part of patient create flows. Please confirm whether to include them.

## Arabic / Locale Notes

- I did not find separate `*_ar` personal-name storage fields for these forms.
- The existing name validation uses Unicode letters via `App\Domains\Users\Support\PersonNameRules`, so Arabic script is currently allowed in first/middle/last fields.
- Phase 2 and Phase 3 helper behavior should no-op gracefully for text with no Latin letters and should only uppercase lowercase Latin letters after a boundary. This avoids touching Arabic-script values and preserves existing storage/comparison semantics.

## Explicit Exclusions Found During Grep

- Exercise name fields: create/edit exercise views and `CreateExerciseAction` / `UpdateExerciseAction`.
- Template name fields: Admin and Physio template builder views and Template domain actions.
- Medication name fields: `medForm_name`, `medEditForm_name`.
- Finance category name fields.
- Case title/cause/body-area fields and system catalog/typeahead values.
- Contact/waiting-list public names were not in the requested panel/profile scope and were not audited as Phase 1 targets.
