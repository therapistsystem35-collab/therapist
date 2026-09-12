# Phase 7 — Authorize sweep notes

**Date:** 2026-09-12  
**Plan:** `[01] phased-domain-structure-plan.md` Phase 7

## Fixed in this phase (High & Medium)

| Area | Methods | Authorize |
|------|---------|-----------|
| Physio booking | `ManagesPatientAppointmentBooking::saveBooking` | `create` AppointmentSchedule |
| Case detail Injury fields | `saveCaseNotes`, `saveCaseActivities`, `saveCaseDischargeSummary`, `savePainMap`, `closeCase` | `update` Injury |
| Session payment & notes | `CaseSessionPanel::saveSessionPayment`, `saveTreatment` | `update` WorkoutSession + `create` Transaction |
| Physio Settings | `setDefaultLocation`, `savePreviewLocationDetails`, reminder saves | `update` location / profile |
| Income Statement | `persistDisplayCurrency` | `update` TherapistProfile |
| Admin Therapists list | `submitNewTherapist`, `updateTherapist`, `setTherapistActive`, `confirmDeleteTherapist` | create/update/delete TherapistProfile |
| Admin TherapistDetails | `setTherapistActive`, `saveStorageQuota` | `update` TherapistProfile |
| Admin Patients list | `confirmDelete` (unlink), `confirmHardDelete` (forceDelete), `createNewPatient`, `createPatientDirectly` | `unlink`, `forceDelete`, `create` / `link` Patient |
| Admin PatientDetail | `mount`, `saveIdentity`, `setAccountActive`, `confirmRemoveGuardianRelationship` | `view`, `update` Patient |
| Patient portal Profile | `saveProfile`, `savePassword`, `confirmPhoneTransferAccess` | `update` Patient, `updatePassword` User |
| Physio PatientProfile | `deletePatient` | `unlink` Patient |
| Physio Templates | `mount`, `saveTemplate`, `performTemplateAction`, `deleteTemplate` | `viewAny`, `create`, `update`, `delete` Template |
| Admin Templates | `createTemplate` | `create` Template |
| Admin Notifications | `confirmBroadcastSend` | `broadcast` Notification |
| Assigned Templates / Fill | `assignSelectedTemplate`, `removeAssignedTemplate`, `saveFillTemplateAnswers` | `update` Injury / WorkoutSession |
| Patient Reports | `approveAccess`, `declineAccess`, `dismissCareTeamNotice` | `updateReportsAccess` Patient |
| Storage & Documents | `PatientMedicalHistory::uploadDocument`, `deleteDocument`, `ManagesCaseDocuments::deleteCaseDocument` | `create` / `delete` FileUsage |
| Admin Addons | `SubscriptionPlans::updateAddon` | `update` AddonCatalog |

## Policies redesigned / added

1. **`PatientPolicy`**
   - Redesigned to support Admin (`viewAny`, `view`, `create`, `link`, `update`, `unlink`, `delete`, `forceDelete`, `updateReportsAccess`), Physio (scoped to `therapist_id`), and Patient (scoped to `user_id` or active `GuardianPatient`).
2. **`TemplatePolicy`**
   - Redesigned to allow Physio to view active system / own custom templates, and create / update / delete own custom templates (Admin retains full CRUD).
3. **`UserPolicy`**
   - Added patient role support to `updatePassword` and `updateProfile` for self-updates.
4. **`AddonCatalogPolicy`**
   - Created admin-only policy for `AddonCatalog` model and registered in `AppServiceProvider`.

## Architecture & Unit Tests

- `tests/Unit/Architecture/DomainStructureGuardTest.php` (green)
- `tests/Unit/Architecture/CrossDomainImportTest.php` (green)
- `tests/Unit/Domains/Patients/Policies/PatientPolicyTest.php`
- `tests/Unit/Domains/Templates/Policies/TemplatePolicyTest.php`
- `tests/Unit/Domains/Subscriptions/Policies/AddonCatalogPolicyTest.php`
- `tests/Unit/Domains/Users/Policies/UserPolicyTest.php`
