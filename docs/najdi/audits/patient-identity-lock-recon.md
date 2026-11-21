# Patient identity lock with admin toggle: Phase 1 recon

Date: 2026-11-04. Branch `work/from-play` @ `70e94e0b9`. Read only: no code, data or env changed. DB checks were `SELECT`s on the dev DB.

## 0. Things the brief assumes that are no longer true

| Brief says | Reality |
|---|---|
| Today therapists can change identity; the lock is new | **Therapists are already locked.** On the only Physio identity write path, a therapist can **fill a blank** shared field but cannot change one that has a value (`PatientIdentityService::therapistCanUpdateFields`, `app/Domains/Patients/Services/PatientIdentityService.php:255-282`). This already covers all 10 shared fields, **contact included** (phone, email, address). The UI shows filled fields with a lock icon. So with the toggle OFF, behaviour is what you described as the goal. The real change is the **toggle ON** path, plus the admin UI, the audit fix and the gaps in section 2. |
| Contact fields "stay as they are today" | Today means contact is **also fill-blank only** for therapists (phone has one guardian-handoff exception). I keep it that way: the toggle unlocks identity only. |
| Your default empty-field rule | Already implemented and tested (`UpdateSharedPatientIdentityActionTest.php:99`, `:121`, `:216`). |
| Identity is per patient | Identity lives on the **shared `users` row**. One user can have a `patients` row for each therapist, and the patient sees the same row in their portal. An unlocked therapist who renames a patient renames them for every therapist and for the patient. Locally no user has more than one live file (`0` rows); prod is unknown. **Decision needed** (section 9). |
| `updateUserIdentity()` is the admin path | It's the repository method. The path is `AdminPatientController::update` → `AdminPatientService::updateIdentity` → `AdminPatientRepository::updateUserIdentity`. It **bypasses** the shared identity action. |

**Environment:** `vendor/laravel/sanctum` is present again and Pest boots. The earlier blocker is gone.

## 1. Identity fields

| Field | Table.column | Encrypted | Written by | Notes |
|---|---|---|---|---|
| First name | `users.first_name` | no | create, shared action, admin | `NOT NULL` |
| Middle name | `users.middle_name` | no | same | nullable |
| Last name | `users.last_name` | no | same | `NOT NULL`, but `''` is allowed and happens (booking, one-word names) |
| Date of birth | `users.date_of_birth` | no | same | `date`, cast `'date'` (`User.php:94`) |
| Gender | `users.gender` | no | same | free `varchar`, **no CHECK** |
| Nationality | `users.nationality` | no | same | |
| Blood type | `users.blood_type` | no | same | clinical, not identity |
| Address | `users.address` | **yes** (`User.php:95`) | same | contact |
| Phone / email | `users.phone` / `users.email` | no | same | contact, out of scope |
| File number | `patients.file_no` | no | create only | per therapist file, `NOT NULL` |

The `patients` table holds no identity: `mother_name` and `father_name` are demographic, and the encrypted columns there (`Patient.php:82-94`) are clinical, emergency contact or insurance.

**File number:**
- It's **auto-generated** at create: `PatientFileNoRepository::generateFileNo()` (`app/Domains/Patients/Repositories/PatientFileNoRepository.php:27-48`), `P-0001`, `P-0002`… under a Postgres advisory lock. Called from `PatientService.php:156` and `AdminCreatePatientAction.php:168`.
- **Nobody can edit it today** through a live route. It's still on the write allow-list (`PatientProfileSectionAttributes::ALLOWED`, `app/Domains/Patients/Support/PatientProfileSectionAttributes.php:95`), and the dead `PatientService::updateProfileDetails` writes it (`PatientService.php:360`), but no controller passes it. There's a dead rule for it too (`UpdatePhysioPatientProfileRules.php:120`).

**Proposed lock list:** `first_name`, `middle_name`, `last_name`, `date_of_birth`, `gender`, `nationality`. Plus `file_no`, which stays non-editable by everyone; I'd remove it from `ALLOWED` so nothing can write it.
- `blood_type` and `address` stay with the "as today" group (fill-blank only), next to phone and email. **Confirm nationality** belongs in the lock (section 9).

## 2. Every write path

| # | Panel / source | Entry | Fields written | Shared action? | Guard today |
|---|---|---|---|---|---|
| 1 | Physio, Subjective Info → Overview | `PUT /api/physio/patients/{p}/subjective/overview` (`routes/api.php:329`) → `PhysioSubjectiveInfoController::updateOverview` (`app/Http/Controllers/Api/Physio/PhysioSubjectiveInfoController.php:53`) → `SavePatientPortalIdentityWithHandoffAction` (`app/Domains/Patients/Actions/Patient/SavePatientPortalIdentityWithHandoffAction.php:38`) → `UpdateSharedPatientIdentityAction` → `PatientIdentityService::updateSharedIdentity` (`:41`) | all 10 shared fields + emergency/insurance on `patients` | **yes** | Controller pre-check: 403 per changed field (`:252`); service re-checks (`:226-282`) |
| 2 | Physio, Subjective Info → Demographic | `PUT …/subjective/clinical` (`:330`) → `updateClinical` (`:116`) | `patients` demographic only | n/a | no identity |
| 3 | Physio, case detail referral/activities | `PhysioCaseDetailController::updateReferral` (`:117`) etc. → `executeAttributes` | `patients` clinical only | n/a | no identity |
| 4 | Physio, medical history, documents, cases, profile page, appointments | `PhysioMedicalHistoryController`, `PhysioPatientProfileController` | none on `users` | n/a | none needed |
| 5 | Physio, add patient (new) | `POST /api/physio/patients` (`:315`) → `PhysioPatientsController::created` (`app/Http/Controllers/Api/Physio/PhysioPatientsController.php:264`) → `CreatePatientAction` → `PatientService::createForTherapist` (`PatientService.php:62`, user insert `:114-125`) | names, DOB, gender, phone, email on a **new** user; `file_no` | no (create) | `requireDobGender: false`, so DOB and gender can be blank |
| 6 | Physio, link existing user | `POST /api/physio/patients/link` (`:316`) → `PhysioPatientsController::link` (`:171`) | **none**: existing user reused untouched (`PatientService.php:109-110`). The `'Existing'`, `'1990-01-01'` and `'male'` defaults at `:194-198` only fill the DTO | n/a | none needed |
| 7 | Admin, patient edit | `PUT /api/admin/patients/{p}` (`:161`) → `AdminPatientController::update` (`app/Http/Controllers/Api/Admin/AdminPatientController.php:329`) → `AdminPatientService::updateIdentity` (`app/Domains/Patients/Services/AdminPatientService.php:153`) → `AdminPatientRepository::updateUserIdentity` (`app/Domains/Patients/Repositories/AdminPatientRepository.php:88`) | all 10 fields; a blank input **clears** the column | **no**, separate path | `Gate update`; audit has no field list (`:188`) |
| 8 | Admin, add patient | `POST /api/admin/patients` (`:153`) → `AdminCreatePatientAction` (`app/Domains/Patients/Actions/Admin/AdminCreatePatientAction.php:105-111`) | new user + `file_no` | no (create) | |
| 9 | Admin, guardian contact | `PUT /api/admin/patients/{p}/guardians/{g}` → `AdminPatientRepository::updateGuardianContact` (`:123`) | the **guardian's** user `first_name`, `last_name`, `phone` | no | admin only |
| 10 | Patient panel, own or ward profile | `PUT /api/patient/profile/{p}` (`routes/api.php:411`) → `PatientProfileController::update` (`app/Http/Controllers/Api/Patient/PatientProfileController.php:48`) → `UpdateSharedPatientIdentityAction` as `Patient` (`:96`) | all 10 | **yes** | **Yes, patients can change their own identity** (and a guardian their ward's). Rules require names, DOB and gender (`UpdatePhysioPatientProfileRules.php:89-111`) |
| 11 | Patient panel, guardian transfer | `POST /api/patient/profile/{p}/transfer-access` → `TransferGuardianPortalAccessAction` (`app/Domains/Patients/Actions/TransferGuardianPortalAccessAction.php:60`) | `phone` | **yes** | |
| 12 | Online booking, accept | `PhysioCalendarController::acceptRequest` → `BookingPatientResolver::resolve` (`app/Domains/Booking/Services/BookingPatientResolver.php:56`) → `createPerson` (`:175`) / `createDependent` (`:194`) / link (`:159`) → `PatientService::createForTherapist` | **create only**: first and last name from the typed full name, phone. DOB, gender, middle name and email are `''`. Never updates an existing user | no (create) | |
| 13 | Guardian creation | `GuardianService::resolveOrCreateGuardian` (`app/Domains/Patients/Services/GuardianService.php:22`) | new guardian user only; an existing phone owner is reused untouched | no (create) | |
| 14 | Imports / console | none. No command in `app/Console/Commands`, job or listener writes these columns. The only importers are blog and exercise library | | | |
| 15 | Seeders | `database/seeders/*` write users directly (dev and demo only) | | bypass by design | out of scope |

**Dead code** (no callers in `app/`, `routes/` or `resources/`, tests only):
- `UpdatePatientProfileDetailsAction::execute` (`app/Domains/Patients/Actions/Patient/UpdatePatientProfileDetailsAction.php:18`) and `PatientService::updateProfileDetails` (`PatientService.php:349-459`). This is an **unguarded** write of names, DOB, gender, phone and `file_no`. Tests: `UpdatePatientProfileDetailsActionTest`, `PatientPracticeSettingTest:93,108`, `PatientEmailEditTest`. It's the most dangerous dead path, so I'd delete it.
- `PatientIdentityService::therapistIdentityFieldLockNotice` (`:210`) and the public `isSharedIdentityFieldBlank` (`:126`): 0 external callers.
- `UpdatePhysioPatientProfileRules`: `userIdentityRules`, `identityRules`, `personalRules`, `clinicalSocialRules`, `referralRules`, `insuranceReferralRules`, `diagnosisFamilyHistoryRules`, `activitiesRules`, `clinicalNoteRules` have 0 refs; `patientInfoRules` and `rules` are test-only (`Batch1ValidationFixesTest.php:50`).

**Gaps found on live paths:**
1. **Overview save doesn't validate identity values.** `updateOverview` validates contact, insurance, nationality, address and blood type (`:63-67`), but **not** first, middle or last name, DOB, gender, phone or email. On a blank fill a therapist can store `gender = "xyz"` (no CHECK), a non-name string, or send a bad DOB (500 from Postgres). With the toggle ON this becomes "change any name to anything". Phase 2 must add rules (the dead `personalRules` has the right ones).
2. **Partial save.** `SavePatientPortalIdentityWithHandoffAction` writes the `patients` attributes (`:66`) **before** the identity write (`:75`), with no transaction around both. A 403 or 422 from the service (race, or phone/email taken) leaves emergency and insurance changes saved. The controller pre-check (`:252`) hides this in the normal case.
3. **Admin bypass.** The admin path has its own write, its own uniqueness checks and an audit with no detail. That's 2 identity writers to keep in sync.

## 3. Admin therapist details page

- **SPA:** `resources/js/spa/pages/admin/TherapistDetails.tsx` (route `resources/js/spa/router.tsx:83`, `/admin-dashboard/therapist-details?…`). The header has the `Switch` for Active (`:198`) using `PATCH /active`. The tabs are Profile, Subscription, Quota and Activity. `ProfilePanel` (`:255`) is a `Card` + `DescriptionList`.
- **API:**
  - `GET /api/admin/therapists/{therapist}` → `AdminTherapistController::show` (`app/Http/Controllers/Api/Admin/AdminTherapistController.php:231`). The payload comes from `detailPayload` (`:389`) on `TherapistAdminDetailService`.
  - The update endpoints are `PUT` (`:248`, edit modal) and `PATCH …/active` (`:289` → `TherapistService::toggleTherapistStatus`, `app/Domains/Therapists/Services/TherapistService.php:104`, audited `therapist.reactivated|suspended`).
  - Authorization is `Gate::authorize('update', $profile)` on `TherapistProfile`.
- **Existing per-therapist flags:** `therapist_profiles.default_library_enabled boolean NOT NULL DEFAULT true`. It's read and written through `IExerciseVisibilityRepository` (`app/Domains/Exercises/Repositories/ExerciseVisibilityRepository.php:23-33`). Other therapist settings (`timezone`, `reminder_mode`, `panel_theme`, `max_patients`) also live on `therapist_profiles`. `users` only has account-level state (`is_active`, `blocked_at`…).
- **Recommendation:** `therapist_profiles.can_edit_patient_identity boolean NOT NULL DEFAULT false`. It's therapist specific and sits next to the precedent. The read in the policy is `$user->therapistProfile?->can_edit_patient_identity`, and the relation is already used by `isPhysioTherapist()` (`User.php:154-161`).
- **Toggle UI:** a new `Card` "Patient identity" in the Profile tab, holding a `Switch` labelled "Can edit patient identity" and one line of helper text. It saves on change through its own `PATCH /api/admin/therapists/{therapist}/patient-identity`, the same pattern as the Active switch.

## 4. Authorization today

- **`PatientPolicy`** (`app/Domains/Patients/Policies/PatientPolicy.php`, auto-discovered):
  - `view` and `update` (`:18`, `:57`): admin is always allowed; a physio when `patient.therapist_id = user.id`; a patient for self or as an active guardian.
  - No identity ability.
- **Physio resolvers:** `PhysioSubjectiveInfoController::patient` (`:157-168`) chains three checks:
  - `PhysioCaseSessionGuard::authorizePatientOwnership`;
  - `PatientService::findForTherapist` (404 if not theirs);
  - `can('update')`.
- **Identity check today:** it isn't in the policy. It's in `PatientIdentityService::assertActorAuthorized` (`:226`) by role:
  - admin: always;
  - patient: self or guardian;
  - therapist: linked (`therapistLinkedToUser`, any live `patients` row) **and** every changed field blank.
  - The controller repeats the field check (`:252`) and builds the `editable` list for the SPA (`:353-356`).
- **Recommendation:**
  - Add `PatientPolicy::updateIdentity(User $user, Patient $patient): bool`:
    - admin → true;
    - physio → `patient.therapist_id === user.id && therapistProfile.can_edit_patient_identity`;
    - otherwise false.
  - Patient self and guardian edits keep their current rule. They are not therapist access and the brief doesn't change them.
  - The per-field part stays in the service: "may this actor change this field". It calls `Gate::forUser($actor)->allows('updateIdentity', $patient)` for locked fields and falls back to the blank-fill rule when that is false. One method then answers both the write check and the `editable` list, so the UI can't drift from the server.
  - Passing the **Patient** (file), not the User, matters: the toggle is "their patients", so ownership is checked on the file the therapist opened, not "any file of this user".

## 5. Audit

- **How it's stored:** `AuditLogService::log` (`app/Core/Audit/Services/AuditLogService.php:17`) → `audit_logs.old_values` / `new_values`, Postgres `json`, model cast `'array'` (`app/Core/Audit/Models/AuditLog.php:32-33`). **Not encrypted.**
- **System Activity display:** `ActivityPresenterRegistry` shows only allow-listed keys per action prefix (`app/Core/Audit/Presentation/ActivityPresenterRegistry.php:34-62`). `patient.identity_*` has no allowlist, so the screen shows only the headline "X updated Y's profile" (`:177`).
- **Leak today:**
  - `PatientIdentityService::updateSharedIdentity` writes **one row per changed field with the raw old and new value** (`:104-119`). That includes `address`, which is encrypted at rest in `users`. The value is plain in `audit_logs`, and names and DOB also end up in it.
  - Locally there are 0 such rows.
  - Separately, outside this feature: `patient.hard_deleted` stores first and last name, phone and email in plain text (`app/Domains/Patients/Actions/Admin/HardDeletePatientAction.php:86-95`).
- **Proposed safe approach:**
  - Identity changes: a `patient.identity_field_updated` row per changed field, as now, but with **no values**:
    - `old_values = null`;
    - `new_values = {field, actor_role, basis}`, where `basis` ∈ `blank_fill | therapist_unlocked | admin | patient | guardian`.
  - Applied in the one service, so every path (therapist, admin, patient) stops storing values. Admin's `patient.identity_updated` (no detail) goes away when admin moves onto the shared action.
  - Allowlist `patient.identity_field_updated` → `['field', 'actor_role']` so System Activity shows which field changed, never the value.
  - Toggle change: `therapist.patient_identity_permission_updated` on the `TherapistProfile`, with old and new `{can_edit_patient_identity: bool}`. A boolean isn't sensitive, so it gets an allowlist entry and a label.
  - Existing audit rows stay as they are (rule 3).
  - If you want history of *what* changed, the alternative is encrypting the values in the payload (`Crypt::encryptString`) behind a developer-only view. That's more code and still a copy of the PII. I don't recommend it.

## 6. Creation and empty fields

- **Creation isn't affected by the toggle.**
  - Paths 5, 8, 12 and 13 insert a new user through `PatientRepository::createPatientUser` (`PatientRepository.php:138`), never through the identity action.
  - Linking an existing user (path 6, booking link) never touches the user row.
  - Phase 2 keeps it that way and adds a test.
- **Booking-created patients arrive with blank identity:** `createPerson` and `createDependent` set DOB and gender to `''` (stored `NULL`), middle name `NULL`, and last name `''` when the requester typed one word (`BookingPatientResolver.php:173-191`). Physio create also allows blank DOB and gender.
  - Dev data, 53 patient users: 6 with no DOB, 6 with no gender, 3 with a blank last name, 53 with no nationality, 3 claimed.
- **Your default rule already works with the current forms:**
  - The overview payload's `editable` list (`:353`) marks blank fields as editable, and the SPA renders an input for those and `LockedValue` (read-only + lock icon, `resources/js/spa/components/common/LockedValue.tsx`) for the rest (`SubjectiveInfoPage.tsx:228-293`).
  - `fieldIsBlank` (`PatientIdentityService.php:284`) treats `NULL` and `''` as blank, so the booking `''` last name is fillable.
  - Two caveats:
    - A field the therapist fills once is then locked to them. That's intended.
    - Gap 1 in section 2 (no validation on the fill).
- **Claimed accounts:** today the blank-fill rule applies whether or not the patient has claimed the account (`:135` test). The toggle ON question in section 9 matters most here: a claimed patient manages their own name in the portal.

## 7. Tests

| File | Tests | Covers |
|---|---|---|
| `tests/Unit/Domains/Patients/Policies/PatientPolicyTest.php` | 3 | admin, physio own only, patient own |
| `tests/Unit/Domains/Patients/Actions/UpdateSharedPatientIdentityActionTest.php` | 22 | blank fill, set-field block, mixed rejects whole call, claimed, unlinked therapist, admin, patient, guardian, audit rows **with values** (`:322`, `:346`) |
| `tests/Unit/Domains/Patients/Actions/Patient/SavePatientPortalIdentityWithHandoffActionTest.php` | 3 | handoff |
| `tests/Feature/Api/PhysioSubjectiveInfoTest.php` | 4 | guest, other therapist, clinical + emergency save, validation. **No identity save test** |
| `tests/Feature/Api/AdminPatientsTest.php` | 5 | list, show + toggle, create validation. **No identity update test** |
| `tests/Feature/Api/AdminTherapistsTest.php` | 5 | list, show + active toggle, create validation |
| `tests/Feature/Api/PatientProfileTest.php` | 11 | patient portal profile |
| `tests/Feature/Domains/Patients/PhaseEGuardianLifecycleTest.php` | 9 | guardian lifecycle |
| `tests/Feature/Domains/PatientPortal/GuardianPortalAccessTransferTest.php` | 5 | transfer |

There's no Vitest test for `SubjectiveInfoPage` or `TherapistDetails`.

**Current results:** those 9 files → **67 passed, 0 failed** (run file by file with `artisan test`).

**Full suite:** not run. Your standing preference is no full-suite baseline before the work. Listed size: **Unit 2,405 + Feature 2,719 = 5,124** (`pest --list-tests`, datasets expanded). I'll run the full suite twice at the end of Phase 2 as the brief asks. Say if you want a baseline run now as well.

## 8. Phase 2 plan (after approval)

1. **Migration:** `therapist_profiles.can_edit_patient_identity boolean NOT NULL DEFAULT false`. No backfill. Cast on `TherapistProfile`.
2. **Policy:** `PatientPolicy::updateIdentity` as in section 4.
3. **Field split:** in `PatientIdentityService`:
   - `LOCKED_IDENTITY_FIELDS` (the section 1 list);
   - `CONTACT_FIELDS` (phone, email, address, blood_type);
   - the existing `SHARED_IDENTITY_FIELDS` becomes their union.
   - A therapist may change a locked field when `updateIdentity` allows it, else blank-fill only. Contact keeps today's rule.
4. **One write path:**
   - Rename `UpdateSharedPatientIdentityAction` → `UpdatePatientIdentityAction`. Its callers: Physio overview, patient profile, guardian transfer, the handoff action, and **admin**.
   - The action takes the `Patient` (file) and the actor. It checks first and throws 403 "Identity is locked. Ask admin to change it." before any write.
   - It wraps the handoff action's `patients` attributes + identity in one transaction, so a 403 changes nothing.
   - Admin moves onto it, keeping "blank clears the field". That needs a "submitted as empty" marker on the DTO instead of `null` meaning "not sent".
   - Add the missing validation rules on the overview endpoint (names, DOB, gender, email).
   - Interface per the Booking convention: `app/Domains/Patients/Interface/IPatientIdentityRepository.php` (find user, save fields, uniqueness), bound in `PatientsServiceProvider`. The service stops calling `User::query()` directly.
5. **Admin toggle:** `PATCH /api/admin/therapists/{therapist}/patient-identity` → `SetTherapistPatientIdentityPermissionAction` → `TherapistService` → `ITherapistIdentityPermissionRepository`, with audit. `can_edit_patient_identity` goes in `detailPayload`. A `Card` + `Switch` + helper text goes in the Profile tab.
6. **Physio UI:**
   - The overview payload keeps the per-field `editable` list and adds `identity_locked: bool`.
   - When locked, the Identity card shows the one-line notice with a lock icon. Locked values render as plain read-only text with the lock icon.
   - The existing `LockedValue` is a `readOnly` input, which reads as a greyed field, so I'd add a text variant of it rather than a new component.
7. **Audit:** values removed, `basis` added, allowlists and labels per section 5.
8. **Cleanup in the feature:**
   - delete `UpdatePatientProfileDetailsAction::execute` + `PatientService::updateProfileDetails` and their tests;
   - delete `therapistIdentityFieldLockNotice`;
   - delete the dead rule methods;
   - remove `file_no` from `ALLOWED`;
   - drop the controller's duplicate per-field 403 loop (`:252`), since the action owns it.
9. **Tests:**
   - Pest, per path in section 2: toggle off → 403 + nothing written (identity and the same request's `patients` fields), blank fill still allowed; toggle on → own patient yes, other therapist's no; admin always; create and link unaffected; non-identity saves when locked; audit rows have no values; toggle audit.
   - Update the 2 audit tests that assert values.
   - Vitest: locked notice / editable logic, toggle helper.
   - playwright-verify: locked and unlocked overview, admin toggle. Screenshots deleted after.
   - Full suite twice at the end.

## 9. Decisions I need from you

1. **Shared identity:** with the toggle ON, an edit changes the patient's name everywhere: other therapists, the patient's portal. OK? Or should ON apply only when the therapist is the patient's **only** therapist?
2. **Claimed accounts:** with the toggle ON, may the therapist change the identity of a patient who has claimed their portal account (and edits it themselves)? Recommendation: **yes, admin granted it**, and the change is audited.
3. **Lock list:** names, DOB, gender, nationality (+ `file_no` never editable). Is nationality in? Blood type and address stay with contact (fill-blank only)?
4. **403 scope:** if one request changes a locked field **and** an emergency or insurance field, should the whole request be rejected (nothing saved; my recommendation) or should the non-identity part save? The SPA never sends a locked change, so this only affects crafted requests.
5. **Audit:** field names only, no values (recommended), or encrypted values?
6. **Admin path:** move admin's patient edit onto the single action (recommended, per "all identity writes go through one action"), keeping admin's ability to clear fields?
