# Patient identity lock with admin toggle: Phase 1 recon on dev (Filament)

Date: 2026-11-04. Branch `dev` @ `96d9fbd22`, read only. No code, data or env changed. The only side effect: I created an empty test DB and dropped it again (see section 10). DB checks were `SELECT`s on the dev DB `therapist`.

Context: `docs/najdi/audits/patient-identity-lock-recon.md` (React branch). Section numbers below follow the brief.

## 0. Headline differences from the React recon

| React recon said | On dev |
|---|---|
| Physio identity save goes through `PhysioSubjectiveInfoController` (API) | It goes through Livewire: `SubjectiveOverviewSection` → `ManagesSubjectiveOverview` + `SupportsSubjectivePortalIdentity` (`app/Filament/Physio/Patients/Concerns/`). No API controller is involved. |
| Overview save does not validate names, DOB, gender, phone or email | **Dev validates them**, but only for fields that are editable and changing (`SupportsSubjectivePortalIdentity.php:211-267`). The rules match the create form. |
| Admin edit is `AdminPatientController` → `AdminPatientService` | It is `PatientDetail::saveIdentity` (Filament) → `AdminPatientService::updateIdentity`. Same service, same "no field list" audit. |
| Online booking creates patients (`BookingPatientResolver`) | **There is no online booking on dev.** `app/Domains/Booking` doesn't exist. |
| Locked values use React `LockedValue` | Blade renders a greyed `readonly` `<input>` plus a lock icon (`_portal-identity-fields.blade.php:24-29`, repeated per field). The approved behaviour bans greyed inputs, so this has to change. |
| Phone has a guardian handoff exception | Same on dev, and it conflicts with the approved OFF rule. Decision D1. |

## 1. Existing partial work (uncommitted, from the stopped session)

Created 11:40–11:41 today. Every hunk in these files is identity work: I checked each diff, and none mixes in WhatsApp changes.

| File | What it does | Matches approved behaviour? | Verdict |
|---|---|---|---|
| `database/migrations/2026_11_04_000001_add_can_edit_patient_identity_to_therapist_profiles_table.php` | `therapist_profiles.can_edit_patient_identity boolean NOT NULL DEFAULT false`, with a reversible `down()` | Yes. OFF by default for everyone, no backfill | **Keep.** **Not run locally:** `migrate:status` shows `Pending` and the column is absent from the dev DB. |
| `app/Domains/Therapists/Interface/ITherapistIdentityPermissionRepository.php` | `canEditPatientIdentity(id)`, `setCanEditPatientIdentity(id, bool)` | Yes | **Keep.** A flat `Interface/IXRepository.php` is exactly the Booking convention (`work/from-play:app/Domains/Booking/Interface/*`). |
| `app/Domains/Therapists/Repositories/TherapistIdentityPermissionRepository.php` | Reads the column; writes it with `forceFill`, not mass assignment | Yes | **Keep.** |
| `app/Domains/Therapists/Providers/TherapistsServiceProvider.php` (M) | Binds the interface in `register()` | Yes (one binding per interface, as in Booking) | **Keep.** |
| `app/Domains/Therapists/DTO/SetTherapistPatientIdentityPermissionData.php` | `therapistProfileId`, `enabled`, `actorUserId` | Yes | **Keep.** |
| `app/Domains/Therapists/Actions/SetTherapistPatientIdentityPermissionAction.php` | Delegates to `TherapistService::setPatientIdentityPermission` | Yes | **Keep.** It has no authorization of its own, so the Filament caller must `authorize('update', $profile)`, as `setTherapistActive` does. |
| `app/Domains/Therapists/Services/TherapistService.php` (M, `:106-129`) | Writes the switch only when the value changes; audits `therapist.patient_identity_permission_updated` with old/new `{can_edit_patient_identity: bool}` | Yes (boolean logged, no PII) | **Keep, small redo:** wrap the write and the audit in one `DB::transaction`. The action has no catalog entry, label, headline or allowlist yet (section 6). |
| `app/Domains/Therapists/Models/TherapistProfile.php` (M) | `'can_edit_patient_identity' => 'boolean'` cast. Not in `$fillable` | Yes | **Keep.** |
| `app/Domains/Therapists/DTO/TherapistAdminDetailData.php` (M) + `Services/TherapistAdminDetailService.php` (M, `:153`) | Adds `canEditPatientIdentity` to the admin detail DTO | Yes | **Keep.** No Livewire component reads it yet. |

**Not started:** the Filament switch UI, everything on the Patients side (sole-therapist rule, notices, 403, audit basis, value removal), presentation entries, and tests.

## 2. Admin therapist details page

- **Page:** `App\Filament\Admin\Pages\Therapist\TherapistDetails` (`app/Filament/Admin/Pages/Therapist/TherapistDetails.php`, slug `therapist-details`), view `resources/views/filament/admin/TherapistPage/therapist-details.blade.php`.
  - Tabs are Alpine/Livewire (`:333-360`): Profile, Subscription, Quota and Activity.
  - The Profile panel mounts the Livewire island `App\Filament\Admin\Livewire\AdminTherapistProfileTab` (`therapist-details.blade.php:374`). Its view is `resources/views/filament/admin/livewire/admin-therapist-profile-tab.blade.php`, which includes `partials/therapist-information-section.blade.php` (an `<article class="therapist-details__section-card">` holding a k/v grid).
- **How Active saves today:** the switch sits in the page header (`therapist-details.blade.php:306-317`) and uses `<x-therapist-active-toggle>`. Alpine `toggleAccountActive()` (`:87`) updates optimistically, then calls `setTherapistActive(id, bool)` on the Profile island (`ManagesAdminTherapistProfile.php:184-210`). That method:
  1. checks `therapistId` matches;
  2. calls `authorize('update', $profile)`;
  3. calls `TherapistService::toggleTherapistStatus` (audits `therapist.reactivated|suspended`);
  4. sends a Filament toast and dispatches `therapist-updated`.
  If the call fails, Alpine reverts the switch.
- **Where the new switch goes:** a new partial `partials/therapist-patient-identity-section.blade.php`, included in the Profile island after the Information card. It's a `therapist-details__section-card` titled "Patient identity", holding:
  - the label "Can edit patient identity";
  - the approved helper text;
  - `<x-therapist-active-toggle wire-target="setPatientIdentityPermission" activate-label="Allow patient identity edits" deactivate-label="Lock patient identity">`. The component already takes these props, so it's reused and needs no new toggle CSS.
- **How it saves:** `AdminTherapistProfileTab::setPatientIdentityPermission(bool $enabled)` mirrors `setTherapistActive`:
  1. checks `therapistId`;
  2. calls `authorize('update', $profile)`;
  3. calls `SetTherapistPatientIdentityPermissionAction` with `actorUserId = auth()->id()`;
  4. sets the public `bool $canEditPatientIdentity` (loaded from the DTO in `loadTherapist`);
  5. sends a toast.
  It saves on change, with no Save button. The method is called with `wire:click` straight from the island, so no header Alpine is needed. Any extra styling goes in a scoped `<style>` in that partial, using `therapist-details__identity-*` classes.

## 3. Every identity/contact write path on dev

Fields = the 10 shared fields on `users` (`PatientIdentityService::SHARED_IDENTITY_FIELDS`, `app/Domains/Patients/Services/PatientIdentityService.php:23-34`). `address` is `encrypted` (`User.php:98`).

| # | Path | Entry (file:line) | Fields written | Action / service | Guard today |
|---|---|---|---|---|---|
| 1 | Physio, Subjective → Overview "save all" | `ManagesSubjectiveOverview::saveOverviewDetails` → `executeOverviewSave` (`app/Filament/Physio/Patients/Concerns/ManagesSubjectiveOverview.php:290`, `:295`), host `app/Filament/Physio/Patients/Livewire/SubjectiveOverviewSection.php` | the 10 shared fields + `patients` emergency/family_tel/insurance | `SavePatientPortalIdentityWithHandoffAction` (`:357`) → `UpdateSharedPatientIdentityAction` → `PatientIdentityService::updateSharedIdentity` (`:41`) | `authorize('update')` (`:302`) → `assertNoLockedPortalIdentitySubmission` 403 (`SupportsSubjectivePortalIdentity.php:149-173`), **only if at least one field is editable** (`:319`) → service re-check `assertActorAuthorized` (`PatientIdentityService.php:226`) |
| 2 | Physio, Overview identity-only save (`savePortalIdentity` / `savePhone`) | `ManagesSubjectiveOverview.php:277-285`, `:407` | the 10 shared fields | same action, mode `IdentityOnly` | same; this path always runs the assert (`:425`) |
| 3 | Physio, contact/insurance section saves | `savePatientContact` (`:487`), `saveInsurance` (`:514`) | `patients` only | `UpdatePatientProfileDetailsAction::executeAttributes` | no identity |
| 4 | Physio, other subjective sections, case pages | `PersistsSubjectiveProfileSection.php:54`, `ManagesPatientCaseFieldModals.php:252` | `patients` only, fixed key lists | `executeAttributes` | no identity |
| 5 | Physio, add patient (new user) | `ManagesAddPatientCreate.php:148`, `:220` → `CreatePatientAction` → `PatientService::createForTherapist` (`PatientService.php:53`, user insert `:103-114`) | names, DOB, gender, phone, email on a **new** user; `file_no` | create | `StorePhysioPatientRules` with `requireDobGender: false` (`ManagesAddPatientCreate.php:316`) |
| 6 | Physio, link existing user | `ManagesAddPatientCreate.php:66-86` → same service with `existingUserId` | **none**: the user is reused untouched (`PatientService.php:99-100`). The `'Existing'`/`'1990-01-01'`/`'male'` defaults only fill the DTO | create | n/a |
| 7 | Admin, patient identity edit | `PatientDetail::saveIdentity` (`app/Filament/Admin/Pages/PatientDetail.php:224`) → `AdminPatientService::updateIdentity` (`app/Domains/Patients/Services/AdminPatientService.php:153`) → `AdminPatientRepository::updateUserIdentity` (`:88`) | all 10. A blank input **clears** the column | separate path; doesn't use the shared service | `authorize('update', $patient)` (`:234`); validation `:238-258` |
| 8 | Admin, guardian contact | `PatientDetail::saveGuardianContact` (`:349`) → `UpdateGuardianContactAction` → `AdminPatientService::updateGuardianContact` (`:198`) → repo `:123` | the **guardian's** user `first_name`, `last_name`, `phone` | admin only | not patient identity; out of scope |
| 9 | Admin, add patient | `ManagesAdminPatientCreate` → `AdminCreatePatientAction` (`app/Domains/Patients/Actions/Admin/AdminCreatePatientAction.php:99-111`) | new user + `file_no`; link reuses the user untouched; `:295` writes password only | create | `requireDobGender: true` |
| 10 | Patient panel, own or ward profile | `App\Filament\Patient\Pages\Profile::saveProfile` (`app/Filament/Patient/Pages/Profile.php:273`) → `UpdateSharedPatientIdentityAction` as `UserRole::Patient` (`:326`) | all 10 | shared | `authorize('update')` + `patientPortalIdentityRules` (`:288`); service allows self or active guardian |
| 11 | Patient panel, guardian transfer | `Profile::confirmPhoneTransferAccess` (`:224`) → `TransferGuardianPortalAccessAction` (`app/Domains/Patients/Actions/TransferGuardianPortalAccessAction.php:59-66`) | `phone` | shared, role `Patient` (the actor is the guardian), inside `DB::transaction` | `validateActivationPhone` |
| 12 | Guardian creation | `GuardianService::resolveOrCreateGuardian` (`app/Domains/Patients/Services/GuardianService.php:22`, insert `:40`) | new guardian user only; an existing phone owner is reused untouched | create | |
| 13 | Online booking | **does not exist on dev** | | | |
| 14 | Imports / console | none. `BackfillNameMetaphoneCommand` writes only `name_metaphone`; `ExpiryQaAccountProvisioner` writes therapist QA users; no job or listener writes patient identity | | | |

## 4. Current rule on dev

- **Server:** `PatientIdentityService::therapistCanUpdateFields` (`PatientIdentityService.php:255-279`). The therapist must be linked: a live `patients` row with `therapist_id = actor` (`:329`). Every changed field must also be blank (`fieldIsBlank`, `:281`; `NULL` or `''`, and DOB only `NULL`).
  - **Exception:** `phone` can change even when filled if the user is unclaimed and has an active guardian link (`:269`, `:311-318`). See D1.
- **How the Physio form knows what's editable:** `SupportsSubjectivePortalIdentity::canTherapistEditIdentityField($field)` (`:21-34`) → `PatientIdentityService::canTherapistEditIdentityField` (`:135-150`). It applies the same blank rule plus the phone exception. The blade calls it per field (`_portal-identity-fields.blade.php:17` and the rest; `partials/subjective/overview-body.blade.php:30`). It decides:
  - which fields render as inputs or locked;
  - which go into the save payload (`portalFieldPayload`, `:123`);
  - which get validated (`:243`);
  - which trigger the 403 (`:169`).
  It's one method, so the UI and the pre-check can't drift. The service is the second, independent check.
- **Section notice today** (`:58-85`, shown at `overview-body.blade.php:63`): "Already set — only the patient or an admin can change this." or "Filled fields are locked. Blank fields below can still be edited." Both get replaced by the approved texts.
- The admin branch at `:23` is unreachable: `canAccessPanel('physio')` requires a physio therapist (`User.php:170`).

## 5. Shared users

- **Ownership:** `patients.user_id` + `patients.therapist_id`, with a unique `(user_id, therapist_id)` pair. `Patient` uses `SoftDeletes` (`Patient.php:22`), and unlinking soft-deletes the row (`PatientService.php` uses `findOrRestoreTherapistLink`).
- **Detection:** `Patient::query()->where('user_id', $u)->where('therapist_id', '!=', $t)->exists()`. The default scope already excludes soft-deleted rows, which matches the existing `therapistLinkedToUser` (`:329`). Put it behind a new `IPatientIdentityAccessRepository` (`app/Domains/Patients/Interface/`, empty today) with two methods:
  - `therapistFollowsUser(t, u)`;
  - `userFollowedByAnotherTherapist(u, t)`.
- **Dev data:** 0 users have live rows under more than one therapist.
- **Open edge (D2):** a patients row that is live but `is_active = false` (deactivated), or one whose therapist account is suspended.

## 6. Audit on dev

- **Write:** `PatientIdentityService::updateSharedIdentity` writes one `patient.identity_field_updated` row per changed field, on the `User`.
  - Both `old_values` and `new_values` carry **`value` in plain text** (`:104-119`). `audit_logs.*_values` is `json` cast to `array` (`AuditLog.php:30-31`), not encrypted, so `address` is copied out of its encrypted column in clear.
  - `actor_role` is stored, but there's no basis.
- **Admin path:** `patient.identity_updated` with no field list at all (`AdminPatientService.php:188`). It's written even when nothing changed.
- **System Activity:** `ActivityPresenterRegistry` shows only the headline "X updated Y's profile." for both actions (`:117`). There's no allowlist under `DETAIL_ALLOWLISTS` (`:24-38`), so values never reach the screen today. Labels: `ActivityLabels.php:55-56`. Catalog: `AuditActionCatalog.php:70-71`.
  - `ActivityDescriptionResolver` reads values but has no callers.
- **Dev data:** 0 rows of either action. Nothing to leave alone, but Phase 2 won't touch old rows anyway.
- **Out of scope, report only:** `patient.hard_deleted` stores first/last name, phone and email in plain text (`HardDeletePatientAction.php:86-95`).

## 7. Validation gaps and transactions

**Validation.** Every live path validates its identity inputs before the service:
- Physio: `userIdentityRules`, `personalRules`, `portalPatientIdentityRules` and the email rule, for changing fields only (`SupportsSubjectivePortalIdentity.php:211-267`):
  - names: `PersonNameRules`;
  - DOB: `date`, `before:today`, `after:1900-01-01`;
  - gender: `in:male,female`;
  - phone: `PhoneNumberRules`, the same rules as create;
  - email: `email:rfc` + unique;
  - nationality: `NationalityHelper`;
  - blood type: `BloodType::values()`;
  - address: max 500.
- Admin: `PatientDetail.php:238-258`. Patient panel: `Profile.php:288`. Transfer: `validateActivationPhone`.

The service itself validates nothing, so a future caller could still 500 on a bad DOB. Two real gaps:

1. **No 403 when nothing is editable.** When every field is filled, `hasEditablePortalIdentityFields` is false. `executeOverviewSave` then skips the assert and the identity payload entirely (`ManagesSubjectiveOverview.php:319`), so a crafted Livewire change to a locked field is silently dropped while the `patients` fields save. The approved rule is 403 with nothing saved.
2. **Partial save.** `SavePatientPortalIdentityWithHandoffAction` writes the `patients` attributes (`:66`) **before** identity (`:75`), with no transaction. Phone uniqueness is checked only in the service (`assertPhoneUnique`, `:463`), not in Livewire. So a therapist who fills a blank phone that belongs to another account, in the same save as an insurance change, gets a 422 on phone, but the insurance change is already saved. A service-level 403 in a race does the same.

Smaller: the admin path resets the password (`PatientDetail.php:295-298`) outside the identity write. That isn't identity, so it's left as is.

## 8. Dead code that can write identity or file_no

- `UpdatePatientProfileDetailsAction::execute` (`app/Domains/Patients/Actions/Patient/UpdatePatientProfileDetailsAction.php:18`) → `PatientService::updateProfileDetails` (`PatientService.php:278-388`).
  - It's an **unguarded** write of `file_no` (`:289`), first, middle and last name, phone, DOB and gender (`:345-385`); email only when blank.
  - It has no caller in `app/`, `resources/` or `routes/`. Only tests use it: `UpdatePatientProfileDetailsActionTest`, `PatientPracticeSettingTest:93,108`, `PatientEmailEditTest`.
  - `executeAttributes` in the same class is live and stays.
- `file_no` is still in `PatientProfileSectionAttributes::ALLOWED` (`app/Domains/Patients/Support/PatientProfileSectionAttributes.php:95`). No live caller passes it today (all section saves use fixed key lists), but it is the open door.
- `PatientIdentityService::isSharedIdentityFieldBlank` (`:126`): public, used only inside the class.
- Unlike the React branch, `therapistIdentityFieldLockNotice` is **live** on dev (used by the Filament concern at `:36`, `:69`). It is replaced, not just deleted.

## 9. Overlap with the other session (report only, nothing touched)

The other session is active right now. Its files changed up to 12:54 today:
- WhatsApp Reminders admin page: `app/Filament/Admin/Pages/WhatsAppReminders.php`, its blades and CSS, `WhatsAppReminderAdminService`;
- appointments chain: `app/Filament/Physio/Patients/Pages/PatientAppointmentsChain.php`, `folders/appointments-chain.blade.php`, `patientAppointmentsChain.css`, untracked `Api/Physio/PhysioAppointmentsChainController.php`;
- reminder log domain files, `AppointmentsServiceProvider`, `AppServiceProvider`, `AdminStyleRegistry` (+ test), `routes/console.php`.

A parallel test run of theirs was also live on `therapist_testing_test_1..4`.

Files this feature must touch, all **not** in the other session's set:
- `app/Filament/Physio/Patients/Concerns/ManagesSubjectiveOverview.php` and `SupportsSubjectivePortalIdentity.php`;
- `resources/views/filament/physio/patients/_portal-identity-fields.blade.php` and `partials/subjective/overview-body.blade.php`;
- `app/Filament/Admin/Livewire/AdminTherapistProfileTab.php`, its blade, and a new partial;
- the Patients domain files in sections 3–8;
- `app/Core/Audit/{Presentation/ActivityPresenterRegistry.php, Support/ActivityLabels.php, Support/AuditActionCatalog.php}`;
- the Therapists partial-work files.

The two shared hot spots, `AppServiceProvider` and `AdminStyleRegistry`, are **not needed**: bindings go in `PatientsServiceProvider` and `TherapistsServiceProvider`, and styles are scoped `<style>`. Under `app/Filament/Physio/Patients` I touch only the two Concerns above, never `Pages/PatientAppointmentsChain.php`.

## 10. Tests

**Test DB:** `therapist_testing_identity_lock` cannot be used.
- `tests/Support/assert-test-database.php:12` requires a name ending in `_test` or `_testing`.
- `tests/TestCase.php:90-100` then allows only `therapist_testing`, `therapist_testing_iso` and their `_test_N` tokens.
- I created the DB, hit the first guard, then tried `therapist_testing_identity_lock_test` and hit the second. I dropped both, so nothing is left behind.
- I didn't edit the guards. I ran serially on the base `therapist_testing`, which was idle. The other session's parallel run was on `_test_1..4`, separate databases.

`docker exec -e PEST_DB_DATABASE=therapist_testing myproject-app-1 php artisan test <file>`, one file at a time:

| File | Result |
|---|---|
| `tests/Unit/Domains/Patients/Actions/UpdateSharedPatientIdentityActionTest.php` | 22 passed |
| `tests/Unit/Domains/Patients/Actions/Patient/SavePatientPortalIdentityWithHandoffActionTest.php` | 3 passed |
| `tests/Unit/Domains/Patients/Actions/Patient/UpdatePatientProfileDetailsActionTest.php` | 3 passed (dead path) |
| `tests/Unit/Domains/Patients/Actions/Patient/PatientPracticeSettingTest.php` | 4 passed |
| `tests/Unit/Domains/Patients/Actions/Patient/PatientEmailEditTest.php` | 5 passed (dead path) |
| `tests/Unit/Domains/Patients/Policies/PatientPolicyTest.php` | 3 passed |
| `tests/Feature/Filament/Physio/PatientProfileSectionSaveTest.php` | 10 passed |
| `tests/Feature/Filament/Physio/PatientProfilePageTest.php` | 14 passed |
| `tests/Feature/Filament/Physio/SubjectiveSectionIslandsMountTest.php` | 1 passed |
| `tests/Feature/Filament/Admin/AdminPatientDetailPageTest.php` | 10 passed |
| `tests/Feature/Filament/Admin/TherapistDetailsToggleTest.php` | 3 passed |
| `tests/Feature/Filament/Admin/TherapistDetailsEditTest.php` | 3 passed |
| `tests/Feature/Filament/Admin/AdminTherapistTabsMountTest.php` | 1 passed |
| `tests/Feature/Filament/Admin/SystemActivityPageTest.php` | 3 passed |
| `tests/Feature/Filament/Patient/PatientProfilePageTest.php` | 12 passed |
| `tests/Feature/Domains/PatientPortal/GuardianPortalAccessTransferTest.php` | 5 passed |
| `tests/Feature/Domains/Patients/PhaseEGuardianLifecycleTest.php` | 15 passed |
| `tests/Feature/Domains/Patients/Batch1ValidationFixesTest.php` | 13 passed |
| **Total** | **130 passed, 0 failed** |

Tests that assert audit **values** and must change in Phase 2:
- `UpdateSharedPatientIdentityActionTest.php:322-381`;
- `tests/Feature/Filament/Patient/PatientProfilePageTest.php:75-110` (asserts `field`, so it may only need the `value` part dropped).

Nothing tests the switch or `can_edit_patient_identity` yet.

## 11. Phase 2 plan

1. **Partial work:** keep everything in section 1. Wrap `setPatientIdentityPermission` in a transaction. The migration runs only through `artisan test` (RefreshDatabase). I don't run `migrate` on the dev DB; you run it there when you're ready.
2. **Domain rule** (`app/Domains/Patients`), with no Filament or Eloquent access from the rule itself:
   - **Repository:** `Interface/IPatientIdentityAccessRepository.php` + `Repositories/PatientIdentityAccessRepository.php`, bound in `PatientsServiceProvider`, holding the two queries from section 5.
   - **Field lists:** in `PatientIdentityService`, `IDENTITY_FIELDS` (first, middle and last name, DOB, gender, nationality) and `CONTACT_FIELDS` (phone, email, address, blood type). `SHARED_IDENTITY_FIELDS` stays as their union.
   - **Single rule:** `PatientIdentityService::editableFieldsFor(Patient $file, User $actor): PatientIdentityAccess`, a DTO holding the editable fields, a `lockReason` (`none|locked|shared`) and a per-field `basis`. It is the one source for:
     - which fields render as inputs or locked;
     - the save payload;
     - validation;
     - the 403;
     - the service re-check.
     Rules by role:
     - admin: all;
     - therapist: if the switch is ON (`ITherapistIdentityPermissionRepository`) and the therapist follows this file and no other therapist follows the user, all fields; otherwise blank fields only;
     - patient and guardian: unchanged.
   - **Permission check:** `PatientPolicy::updateIdentity` is **not** added. Per-field rights need the field and its value, so they live in the service. `authorize('update')` stays the gate on the file.
3. **Whole-request 403** (fixes gaps 1 and 2 in section 7):
   - the assert runs on every overview save, even when nothing is editable;
   - `SavePatientPortalIdentityWithHandoffAction` wraps the `patients` attributes and the identity write in one `DB::transaction`;
   - the handoff activation is sent after commit;
   - the service throws 403 "Identity is locked. Ask admin to change it." before any write;
   - a phone or email 422 rolls back the `patients` attributes too.
4. **Validation:** dev already validates the changing fields. With the switch ON, every field becomes "editable", so the same rules apply. No new rules are needed; tests are added for the ON path.
5. **Audit:**
   - `patient.identity_field_updated` rows get `old_values = null` and `new_values = {field, actor_role, basis}`, never a value;
   - `basis` is one of `blank_fill`, `therapist_unlocked`, `admin`, `patient`, `guardian`. `guardian` applies when the actor is a patient-role user other than the target;
   - one small writer class does this for both the shared service and `AdminPatientService::updateIdentity`. Admin keeps its own write and its "blank clears" behaviour, but now logs a row per changed field (basis `admin`) and stops writing `patient.identity_updated`. This is less churn than moving admin onto the shared DTO, whose `null` means "not sent". Tell me if you'd rather have one write path;
   - presentation:
     - catalog, label and headline for `therapist.patient_identity_permission_updated`;
     - `DETAIL_ALLOWLISTS`: `'patient.identity_field_updated' => ['field', 'actor_role', 'basis']` and `'therapist.patient_identity_' => ['can_edit_patient_identity']`.
   - Old rows are untouched.
6. **Physio UI:**
   - the `_portal-identity-fields` locked branch renders plain text plus the lock icon, not a `readonly` input;
   - `overview-body` shows exactly one notice: "Identity is locked. Ask admin to change it." when `lockReason = locked`, or "This patient is also followed by another practitioner. Ask admin to change identity." when `lockReason = shared`;
   - new rules go in a scoped `<style>` with `si-identity-*` classes, raw `@media`/`@container`. `patientSubjectiveInfo.css` isn't extended.
7. **Admin UI:** section 2: partial, Livewire method and toggle component reuse.
8. **Cleanup:**
   - delete `UpdatePatientProfileDetailsAction::execute`, `PatientService::updateProfileDetails`, and the tests that only cover them. `PatientPracticeSettingTest:93,108` gets moved onto `executeAttributes`;
   - remove `file_no` from `ALLOWED`;
   - replace `therapistIdentityFieldLockNotice` with `lockReason`;
   - drop the unreachable admin branch in the Physio concern.
9. **Config:** none needed. The OFF default is the column default, and the notices are fixed copy. If you want the copy in `config/patients.php`, say so.
10. **Tests:**
    - **Pest:**
      - switch OFF: blank fill OK; filled field → 403 with nothing saved, including insurance in the same request;
      - switch ON: sole therapist edits every field; shared → blank fill only;
      - another therapist's file → 403; a soft-deleted other row doesn't count as shared;
      - admin always; patient and guardian unchanged;
      - create and link unaffected by the switch;
      - phone/email taken → 422 with nothing saved;
      - audit rows carry no values and the right basis;
      - switch audit; switch requires admin;
      - System Activity shows field and basis, not values.
    - **jsdom/Alpine** harness for the admin switch markup.
    - **playwright-verify** (after sourcing `env.sh`): locked, unlocked and shared overview, plus the admin switch. Screenshots gitignored and deleted afterwards.
    - Feature tests run scoped as I go; the full suite runs at the end with `--exclude-testsuite=Browser`.

## 12. Decisions that are new because of dev

- **D1. Guardian handoff phone exception.** Today a therapist can change a **filled** phone when the patient is unclaimed and has an active guardian (`PatientIdentityService.php:269`). That contradicts "switch OFF: every field fill-blank only". **Recommendation:** drop the exception. A filled phone is locked when OFF, and the ON rule covers it when the therapist is the only one. The handoff confirmation modal still works for the blank-phone case, which is the one it was built for (`requiresGuardianHandoffConfirmation` requires a blank phone).
- **D2. What counts as "another therapist's live row".** **Recommendation:** any patients row with `deleted_at IS NULL`, even if it's deactivated (`is_active = false`) or that therapist's account is suspended. Both can come back, so the patient is still shared.
- **D3. Test DB.** `therapist_testing_identity_lock` is blocked by the repo's two test-DB guards. Options:
  - (a) keep using the base `therapist_testing`, serially, as I did here (recommended, no infra change);
  - (b) you allow me to add `therapist_testing_identity_lock` to the guard allowlists, which is a test-infra change shared with the other session.
- **D4. Admin path.** Keep `AdminPatientService` as its own writer and give it per-field audit (recommended, section 11.5), or move admin onto the shared action now.

**STOP: waiting for your approval before Phase 2.**
