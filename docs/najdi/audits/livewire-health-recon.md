# Livewire Component Health Audit

Date: 2026-07-21  
Mode: read-only recon; this report is the only created file. No application files were edited and no tests were run.

## Scope and method

The scan covered 62 first-party Livewire/Filament classes: 17 Admin pages plus four Admin Livewire tables, 28 Physio pages/tables, five Patient pages, the shared notifications base, the public `Home` page, and six Volt settings components. Their Blade views and first-party page scripts were also scanned. Filament/vendor internals and explicitly orphaned scripts were excluded.

`wire:model` uses were classified using Livewire 3 semantics: `.live` sends updates while editing, `.blur` sends on blur/change, and an unmodified `wire:model` is deferred until the next action. Git churn below means commits touching the file during the 90 days ending 2026-07-21.

## Executive result

- **Medium:** six Physio patient pages hydrate Eloquent models and/or Eloquent collections as public component state. Together they expose `Patient` (21 recent commits), `MedicalHistory` (7), `SurgicalHistory` (4), `PatientDocument` (3), `Template` (3), `PreviousRehabilation` (2), and `FormEntry` (2) to snapshot re-query behavior. Livewire serializes model class/ID, not the model's full attribute shape, so ordinary cast/attribute changes alone do **not** substantiate the suspected root cause.
- **High:** `PatientAssessments::$selectedTemplateId` is neither locked nor tenant-scoped when resolved. `selectTemplate()` calls the global `findWithFields()` lookup and `submitAssessment()` trusts the hydrated ID.
- **Medium:** record and route references without `#[Locked]` are widespread. Most mutation methods subsequently use a policy, tenant repository, or `findOwned*()` guard, so these are not all exploitable; they remain avoidable tamper/desynchronization surfaces.
- **Medium:** three duplicate patient-validation families have drifted from existing shared request rules. The most active shared request changed 11 times in 90 days.
- **Medium:** five components perform persistence directly. No `AuditLog::create()` was found.
- **Medium/Low:** 84 of 356 bindings are `.live`; 29 of those have no dependent UI or update hook and are round-trip reduction candidates.
- **Low:** all chart canvases are ignored correctly. Billing and three standalone page scripts still rely on global navigation/document listeners; established chart pages already use `@script` and `$wire.on()`.
- **Pass:** every non-Admin mount that accepts or decodes patient/case/session/appointment ownership scope performs an ownership check. Admin mount omissions are expected and only documented.

No repository evidence conclusively attributes a past incident to one exact property. The report therefore distinguishes deterministic risky mechanisms and confirmed authorization gaps from deviations that are preventative hardening.

## Summary table

| File path | Category | Severity | Finding |
|---|---:|---|---|
| `app/Filament/Physio/Patients/Pages/PatientAssessments.php:48-59` | 1 | Medium | Public `Patient`, three Eloquent `Collection`s, and `?FormEntry` cross the Livewire snapshot boundary; assignments occur at 95-98, 114-134, and 141-150. |
| `app/Filament/Physio/Patients/Pages/PatientSurgicalHistory.php:50-52` | 1 | Medium | Public `Patient` and `Collection` are assigned at 94-98 and 112-115. |
| `app/Filament/Physio/Patients/Pages/PatientRehabilitation.php:60-62` | 1 | Medium | Public `Patient` and `Collection` are hydrated component state; mount/load assignments begin at 104 and 122. |
| `app/Filament/Physio/Patients/Pages/PatientMedicalHistory.php:55-57` | 1 | Medium | Public `Patient` and `Collection` are assigned during mount/load at 105-125. |
| `app/Filament/Physio/Patients/Pages/PatientFiles.php:70-78` | 1 | Medium | Public `Patient`, Eloquent `Collection`, and broadly typed upload state are hydrated; assignments occur at 109-117 and 185-188. `TemporaryUploadedFile` itself is supported, but `mixed` removes useful shape protection. |
| `app/Filament/Physio/Patients/Pages/PatientTemplates.php:34-51` | 1 | Medium | Public Eloquent `Collection` and `?Template` are assigned at 58-69 and 173-182. |
| `app/Filament/Physio/Pages/ExerciseDetails.php:55` | 1 | Low | `$uploadImage` has no type and may hold a Livewire upload object. Supported synth state, but it is the only untyped public property found. |
| `app/Filament/Physio/Patients/Pages/PatientAssessments.php:65,176-206` | 1 | High | `$selectedTemplateId` is unlocked; arbitrary IDs resolve via unscoped `findWithFields()` and are trusted when creating an entry. |
| `app/Filament/Patient/Pages/Profile.php:44,130-134,235` | 1 | Medium | `$selectedPatientId` is unlocked. The computed lookup restricts it to `visiblePatients`, limiting impact, but the identity scope remains client-writable. |
| `app/Filament/Physio/Pages/Appointments.php:123,129,177` | 1 | Medium | Toolbar patient, form patient, and detail appointment IDs are unlocked. Create/detail paths re-scope at 1228 and 1288-1295, reducing security impact. |
| `app/Filament/Physio/Pages/ExerciseDetails.php:45` | 1 | Medium | Route-derived `$exerciseId` is unlocked. Update/delete policies run in `HandlesPhysioExerciseWrite.php:35-43,83-91`. |
| `app/Filament/Physio/Patients/Pages/PatientSurgicalHistory.php:31,66,78` | 1 | Medium | Encrypted patient route state and edit/delete record IDs are unlocked; mutations use `findOwnedRecord()` at 215 and 260. |
| `app/Filament/Physio/Patients/Pages/PatientRehabilitation.php:41,76,88` | 1 | Medium | Encrypted patient route state and edit/delete record IDs are unlocked; mutations use `findOwnedRecord()` at 213 and 258. |
| `app/Filament/Physio/Patients/Pages/PatientMedicalHistory.php:36,71,81` | 1 | Medium | Encrypted patient route state and edit/delete record IDs are unlocked; mutations use `findOwnedRecord()` at 249 and 311. |
| `app/Filament/Physio/Patients/Pages/PatientFiles.php:56,80-82` | 1 | Medium | Encrypted patient route state and document edit/delete IDs are unlocked; edit uses `findOwnedDocument()` at 325 and delete is service-scoped. |
| `app/Filament/Physio/Patients/Pages/PatientTemplates.php:47` | 1 | Medium | `$deletingTemplateId` is unlocked; `findOwnedTemplate()` at 211 prevents cross-owner deletion. |
| `app/Filament/Physio/Patients/Pages/PatientProfile.php:72`; `PatientCases.php:35`; `PatientCaseDetail.php:50-52`; `PatientSessionDetail.php:43-47`; `PatientFolder.php:22,26`; `PatientAssessments.php:29` | 1 | Medium | Encrypted route/reference state is public but unlocked. Raw patient/case/session IDs in the newer pages are correctly locked. |
| `app/Filament/Admin/Pages/ExerciseDetails.php:44`; `Exercises.php:81`; `Templates.php:56`; `SubscriptionPlans.php:67`; `PlanDetails.php:42,48`; `PatientDetail.php:54`; `Storage/StoragePage.php:39`; `Therapist/TherapistDetails.php:61,171` | 1 | Medium | Admin record targets are public and unlocked. Admin authorization reduces tenant risk, but stale/tampered targets can still alter editing state. |
| `app/Filament/Admin/Livewire/TherapistValidityDaysTable.php:21`; `TherapistSubscriptionHistoryTable.php:21`; `TherapistQuotaLimitsTable.php:21` | 1 | Medium | Each child table accepts an unlocked therapist-user scope ID. Parent Admin context is trusted but the child snapshot can be modified. |
| `app/Filament/Patient/Pages/Profile.php:318-320` | 2 | Medium | Password persistence is an inline `User::update()` instead of an Action/Service. |
| `app/Filament/Patient/Pages/Reports.php:347-350` | 2 | Medium | Care-team notice acknowledgement directly updates `Patient` from the page. |
| `resources/views/livewire/settings/password.blade.php:19-31` | 2 | Medium | Volt component validates and directly updates the authenticated user password. |
| `resources/views/livewire/settings/profile.blade.php:39-65` | 2 | Medium | Volt component owns validation, dirty detection, fill, and save rather than delegating. |
| `resources/views/livewire/settings/delete-user-form.blade.php:13-21` | 2 | High | Account deletion/logout is a multi-step destructive business flow implemented directly in the component. |
| `app/Filament/Physio/Pages/PatientsList.php:747-843,1060-1110` | 2 | Medium | Search sufficiency, scoring, result caps, ownership tagging, and fallback behavior form substantial business/query orchestration inside the page. Writes do delegate to `CreatePatientAction`. |
| `app/Filament/Physio/Pages/Appointments.php:1305-1403` | 2 | Low | Visit ordinal and “last session” rules are direct Eloquent presentation queries. No mutation is involved, but the ordinal definition is domain-like and page-owned. |
| `app/Filament/Physio/Pages/PatientsList.php:1129-1151` and `app/Domains/Patients/Requests/StorePhysioPatientRequest.php:30-62` | 3 | High | Duplicate create-patient validation has already drifted: page permits nullable phone/guardian substitution while the request requires phone; the request has no current component consumer. |
| `app/Filament/Admin/Pages/Patients.php:650-675` and `app/Domains/Patients/Requests/StorePhysioPatientRequest.php:30-62` | 3 | High | Admin repeats the same identity rules with a third field map and adds password/guardian rules locally. |
| `app/Filament/Patient/Pages/Profile.php:415-432` and `app/Domains/Patients/Requests/UpdatePhysioPatientProfileRequest.php:14,100-148` | 3 | Medium | Portal profile duplicates identity rules and restricts phones to Lebanon while the shared request uses general E.164; only contact subrules are reused at page line 254. |
| `app/Filament/Physio/Patients/Pages/PatientProfile.php:740,784-1132,1543-1547`; `PatientCases.php:246-370`; `ManagesPhysicalExamination.php:107,149`; `PatientMedicalHistory.php:163-262` | 3 | Low | Good central-rule reuse, but the referenced rule classes changed 2-11 times in 90 days; these are high-value regression-test boundaries. |
| `resources/views/filament/physio/pages/analysis.blade.php:63-65`; `admin/pages/analytics.blade.php:58,65`; `physio/pages/finance/income-statement.blade.php:347-349` | 4 | Medium | Six date fields are `.live` even though each page has an explicit `applyFilters()` (`Analysis.php:98`, `Admin/Analytics.php:84`, `IncomeStatement.php:186`). |
| `resources/views/filament/physio/patients/partials/physical-examination-card.blade.php:72-242` | 4 | Medium | Eleven form fields are `.live`/debounced but have no `updated*` hook or dependent UI; saving occurs via `savePhysicalExamination()` at concern line 98. |
| `resources/views/filament/physio/patients/folders/medical-history.blade.php:50-308` | 4 | Medium | Eight text areas are `.live.debounce.200ms` with no update hook or dependent rendering. |
| `resources/views/filament/admin/pages/settings.blade.php:92,216,230`; `admin/pages/partials/admin-exercise-form-fields.blade.php:252` | 4 | Low | Four booleans are `.live` but are submitted explicitly and do not control dependent UI. |
| `resources/views/filament/physio/pages/billing.blade.php:190-340` | 5 | Medium | Uses `@script`, but rebuilds charts through a global `livewire:navigated` listener at 337 rather than a component `$wire.on()` event. |
| `public/js/filament/filament/patients.js:129-134`; `edit-template.js:381-386`; `exercises.js:267` | 5 | Medium | Active page scripts bootstrap/rebind through `DOMContentLoaded`/`livewire:navigated`, outside component-scoped `@script` lifecycle. |
| `resources/views/filament/admin/pages/templates.blade.php:144-149`; `subscription-plans.blade.php:155-160`; `plan-details.blade.php:270-275` | 5 | Low | `x-init` installs document-level morph/navigation listeners without teardown. Functional today, but less lifecycle-safe than component events. |
| `resources/views/filament/physio/pages/analysis.blade.php:168-327`; `finance/income-statement.blade.php:559,582`; `admin/pages/analytics.blade.php:156-192`; `physio/pages/billing.blade.php:51-98` | 5 | Pass | Every chart canvas is itself ignored or enclosed by a `wire:ignore` wrapper. No missing chart ignore was found. |
| `app/Core/Support/Traits/AuthorizesPhysioPatientAccess.php:20-31`; all Physio patient-page mounts listed below | 6 | Pass | The shared guard performs the requested patient/therapist `exists()` ownership check before record loading. |
| `app/Filament/Patient/Pages/CaseDetail.php:34-57`; `TherapistDetail.php:30-47` | 6 | Pass | Patient-panel route IDs are locked and checked through `IPatientPortalRepository::userOwnsPatient()`. |

### Category 1 details

No public DTO, Service, Repository, or Action instance was found. Those dependencies are method-injected or stored in protected/private properties and therefore do not enter Livewire snapshots. Public arrays are numerous but primitive/array-shaped; no array was observed being assigned a DTO/service/model instance.

User-selectable foreign keys such as `exerciseForm_exercise_id` (`PatientSessionDetail.php:97,121`), plan selectors, and filter IDs are intentionally client-writable inputs. They should not simply be locked; their consuming action must validate and scope them. They are separated from server-owned route/edit/delete targets above.

The established safer pattern already exists in the same area: `PatientCaseDetail.php:170-182` and `PatientSessionDetail.php:180-194` retain locked scalar IDs and expose models through computed accessors, explicitly keeping models out of the snapshot.

### Category 2 details

No inline `AuditLog::create()` was found. `LogsFilterApplyDebug.php:32-33,150-159` uses the DB facade only to enable/read/flush Laravel's query log; it is observability code, not a raw business query or mutation.

Most substantive writes correctly delegate to Actions/Services. Examples include appointment create/reschedule at `Appointments.php:1198-1254`, exercise update/delete at `HandlesPhysioExerciseWrite.php:35-119`, and clinical-history writes in their corresponding Actions.

### Category 3 details

- Traditional Livewire `$rules`: **0**.
- Attribute validation: **1** — `resources/views/livewire/settings/two-factor.blade.php:30` uses `#[Validate]` for the six-digit code.
- Other components use method-local `$this->validate()`, `validateOnly()`, or protected rule builders. This is not inherently wrong; drift exists where a parallel Request class represents the same input but is not reused.

Recent shared-rule dependencies:

| Shared rule class | 90-day changes | Component references |
|---|---:|---|
| `UpdatePhysioPatientProfileRequest.php` | 11 | `PatientProfile.php:784-1132,1543-1547`; portal `Profile.php:254`; Admin `Patients.php:657,670`; Admin `PatientDetail.php:217`; `PatientsList.php:1132,1144` |
| `StorePhysioPatientRequest.php` | 6 | No component calls `rules()`; duplicated by `PatientsList.php:1129` and Admin `Patients.php:650` |
| `SavePhysicalAssessmentRequest.php` | 3 | `ManagesPhysicalExamination.php:107,149` |
| `StoreCaseRequest.php` | 2 | `PatientProfile.php:729,740`; `PatientCases.php:246,370` |
| `UpdateCaseRequest.php` | 2 | `PatientCases.php:270,302,321` |
| `StoreMedicalHistoryRecordRequest.php` / `UpdateMedicalHistoryRecordRequest.php` | 2 each | `PatientMedicalHistory.php:163-191,260-262,401-427` |

## Why bugs recur

Livewire serializes public properties into a client-visible snapshot after one request and reconstructs them before the next. Crucially, this repository's Livewire implementation does **not** serialize a full Eloquent object's attributes: `vendor/livewire/livewire/src/Features/SupportModels/ModelSynth.php:20-59` stores class/morph alias and key, then re-queries with `firstOrFail()`; `EloquentCollectionSynth.php:20-74` stores model class plus keys and batch re-queries them. Therefore an ordinary change to a model cast, fillable list, accessor, or added property is not by itself a credible explanation for hydration failure. Deleted rows can make a model hydrate fail, collection members can disappear, a renamed/removed class or changed morph map can break restoration, and eager-loaded relations are not preserved—but “model shape changed” is too broad.

The six legacy pages still couple request-to-request state to model existence and restoration: `PatientSurgicalHistory::$patient/$records`, `PatientFiles::$patient/$documents`, and five object properties on `PatientAssessments`. This deserves simplification, especially because `Patient.php` changed 21 times in 90 days and is exposed by five components, but the stronger recurring-bug evidence points to unlocked editing IDs and duplicated validation rather than normal Eloquent attribute changes. `PatientCaseDetail` and `PatientSessionDetail` already use the clearer locked-ID/computed-fetch pattern.

Editing-state failures have a second route: unlocked IDs. A stale or modified `PatientMedicalHistory::$editingId`, `PatientFiles::$editingDocumentId`, or `Appointments::$detailApptId` can disagree with the form fields rendered in the prior snapshot. Most methods repair the security side by calling `findOwned*()`, a policy, or a scoped repository, but the UI can still edit/validate the wrong state or fail unexpectedly. `PatientAssessments::$selectedTemplateId` is worse: its resolver is global, so this is both state desynchronization and a confirmed authorization gap.

Validation drift creates the same class-shape problem at a different boundary. `StorePhysioPatientRequest` changed six times, yet both patient-list components carry independent rule maps; the shared class now requires a phone while both pages support guardian-only contact. A future change to the Request, DTO, or Action can therefore leave the Livewire form accepting a payload the domain path rejects—or rejecting a payload the domain path supports.

### Confirmed bug-causing mechanisms / gaps

- Public Eloquent models and collections are confirmed in six current components, but Livewire's model synthesizers make them supported state. The narrower restoration risks above are confirmed; historical incident attribution and the proposed “class shape changed” cause are not.
- The codebase itself documents the adopted corrective pattern at `PatientCaseDetail.php:170-174`: models are re-fetched so “the wire snapshot never carries the model itself.” The six legacy pages do not follow it.
- `PatientAssessments.php:176-206` plus `TemplateRepository.php:55-60` is a confirmed unscoped ID path. An arbitrary template ID can be read and then trusted for entry creation.
- Three patient-identity validation maps are demonstrably different from the existing shared rules, not merely formatted differently.

### Best-practice deviations without a demonstrated incident

- Missing `#[Locked]` where downstream policy/ownership checks already prevent cross-tenant mutation.
- Direct account/profile persistence in components.
- Excess `.live` traffic and global SPA lifecycle listeners.
- Admin target IDs without locks; Admin mounts intentionally do not perform therapist-ownership checks.
- Presentation-only Eloquent reads for appointment visit context.

## Ranked fix list

Ranking combines 90-day class/rule churn, number of exposed components, and security impact.

1. **Replace public `Patient` state with locked scalar IDs + computed/server re-fetches** in Assessments, Surgical History, Rehabilitation, Medical History, and Files. Churn/exposure score: `21 commits × 5 components = 105`.
2. **Scope and lock the assessment template selection path** (`PatientAssessments.php:65,176-206`). `Template` changed three times and is exposed by two component properties, but the authorization impact moves this ahead of collection cleanup.
3. **Replace public Eloquent collections/models with computed arrays or server-side queries**, ordered by contained-model churn: Medical History (`7×1`), Surgical History (`4×1`), Files (`3×1`), Templates (`3×1`), Rehabilitation (`2×1`), Assessments/FormEntry (`2×1`).
4. **Consolidate patient identity validation around shared, field-map-aware rules.** `UpdatePhysioPatientProfileRequest` changed 11 times and touches five component families; `StorePhysioPatientRequest` changed six times while zero components consume its rules directly.
5. **Lock server-owned route/edit/delete IDs**, prioritizing patient-scoped pages, then appointment/exercise targets, then Admin child tables. Keep intentionally selectable foreign keys unlocked and validate them at the action boundary.
6. **Move destructive/direct persistence into Actions/Services**, first account deletion, then password/profile updates and report-notice acknowledgement.
7. **Downgrade the 29 unnecessary `.live` bindings**: physical examination (11), medical-history text (8), explicit-filter date fields (6), and settings/exercise booleans (4). Prefer `.blur` for validation feedback and deferred for submit-only fields.
8. **Normalize SPA initialization**, first Billing charts, then the active Patients/Edit Template/Exercises scripts; use component-scoped `@script` plus `$wire.on()` with teardown where needed.

## Mount-time ownership matrix

All relevant non-Admin mounts passed:

- Legacy Physio patient routes call `authorizePatientOwnership()` after decryption: `PatientAssessments.php:80-98`, `PatientSurgicalHistory.php:80-98`, `PatientRehabilitation.php:90-108`, `PatientMedicalHistory.php:91-109`, `PatientFiles.php:95-113`, and `PatientFolder.php:44-53`.
- Newer routes additionally validate nesting: `PatientCaseDetail.php:133-161` checks patient then case; `PatientSessionDetail.php:155-194` checks patient, case, then session; `PatientProfile.php:239-253` and `PatientCases.php:109-128` check patient ownership.
- The concrete guard is `AuthorizesPhysioPatientAccess.php:20-31`: `Patient::query()->where('id', $patientId)->where('therapist_id', auth()->id())->exists()` followed by `abort_unless(..., 403)`.
- Patient-panel routes use portal ownership rather than therapist ownership: `CaseDetail.php:34-57` and `TherapistDetail.php:30-47`.
- No appointment ID is received by `Appointments::mount()` (`Appointments.php:104-112`); detail/edit IDs enter later and use therapist-scoped repositories.
- Admin route mounts (`PatientDetail.php:91`, `PlanDetails.php:108`, `ExerciseDetails.php:68`, `TherapistDetails.php:233`) omit therapist ownership as expected. They were noted, not flagged under category 6.

## Complete `wire:model` inventory

Totals: **356** bindings — **84 live**, **102 blur**, **170 deferred**. Lines and bound properties follow; dynamic partial bindings are listed exactly as rendered in source.

- `resources/views/filament/admin/TherapistPage/AddTherapist.blade.php`
  - deferred: 28 `createData.email`, 57 `createData.first_name`, 78 `createData.last_name`, 99 `createData.middle_name`, 143 `createData.date_of_birth`, 167 `createData.type`, 187 `createData.license_nb`, 206 `createData.clinic_address`, 259 `createData.password`, 306 `createData.password_confirmation`, 352 `createData.plan_id`
- `resources/views/filament/admin/TherapistPage/EditTherapist.blade.php`
  - blur: 31 `editData.first_name`, 51 `editData.last_name`, 71 `editData.middle_name`, 90 `editData.email`, 143 `editData.date_of_birth`, 169 `editData.type`, 192 `editData.license_nb`, 211 `editData.clinic_address`
  - deferred: 14 `editData.therapist_id`, 237 `editData.password`, 252 `editData.password_confirmation`
- `resources/views/filament/admin/TherapistPage/partials/add-manual-days-subscription-modal.blade.php`
  - blur: 30 `manualDaysData.days`, 47 `manualDaysData.notes`
- `resources/views/filament/admin/TherapistPage/partials/add-quota-limit-modal.blade.php`
  - live: 37 `quotaLimitData.type`
  - blur: 59 `quotaLimitData.nb`, 76 `quotaLimitData.note`
- `resources/views/filament/admin/TherapistPage/therapists.blade.php`
  - live: 123 `draftSearch`, 130 `draftStatus`, 139 `draftPlanId`, 149 `draftEndingWithin`
- `resources/views/filament/admin/livewire/admin-payments-table.blade.php`
  - live: 23 `paymentSearch`, 29 `paymentStatusFilter`, 41 `paymentPlanFilter`, 51 `paymentOrderFilter`
- `resources/views/filament/admin/livewire/therapist-subscription-history-table.blade.php`
  - live: 8 `subscriptionSearch`, 15 `subscriptionStatusFilter`
- `resources/views/filament/admin/pages/analytics.blade.php`
  - live: 58 `dateFrom`, 65 `dateTo`
- `resources/views/filament/admin/pages/partials/add-patient-modal.blade.php`
  - deferred: 39 `addForm_firstName`, 57 `addForm_lastName`, 77 `addForm_middleName`, 95 `addForm_dob`, 111 `addForm_gender`, 132 `addForm_email`, 174 `addForm_password`, 222 `addForm_password_confirmation`, 279 `addForm_guardianFirstName`, 298 `addForm_guardianLastName`, 338 `addForm_guardianRelationship`
- `resources/views/filament/admin/pages/partials/admin-exercise-form-fields.blade.php`
  - live: 173/184/200 `{{ $createrField }}`, 252 `{{ $wirePrefix }}.is_active`
  - blur: 40 `{{ $wirePrefix }}.name`, 60 `.desc`, 78 `.instructions`, 93 `.target_munscle`, 111 `.body_area`, 129 `.difficulety_klevel`, 151 `.equipment_needed`, 225 `.creater_therapist_user_id`
- `resources/views/filament/admin/pages/partials/create-template-modal.blade.php`
  - live: 29/39 `createData.owner_type`
  - blur: 59 `createData.therapist_user_id`, 102 `createData.name`, 122 `createData.desc`, 142 `createData.type`, 163 `createData.level`
- `resources/views/filament/admin/pages/partials/discount-form-fields.blade.php`
  - live: 25 `{{ $wirePrefix }}.discount_type`
  - blur: 52 `{{ $wirePrefix }}.discount_value`, 73 `.expiry_date`, 104 `.is_active`
- `resources/views/filament/admin/pages/partials/subscription-plan-billing-period-toggles.blade.php`
  - live: 30 `{{ $wirePrefix }}.{{ $field['name'] }}`
- `resources/views/filament/admin/pages/partials/subscription-plan-extra-days-fields.blade.php`
  - blur: 47 `{{ $wirePrefix }}.duration_days`
- `resources/views/filament/admin/pages/partials/subscription-plan-form-fields.blade.php`
  - blur: 39 `{{ $wirePrefix }}.name`, 61 `.price`, 91 `{{ $wirePrefix }}.{{ $field['name'] }}`, 127 `.desc`, 142 `.is_active`
- `resources/views/filament/admin/pages/patient-detail.blade.php`
  - live: 160 `editNationality`
  - deferred: 121 `editFirstName`, 126 `editLastName`, 131 `editMiddleName`, 136 `editDob`, 141 `editGender`, 150 `editEmail`, 172 `editNationalityOther`, 182 `editBloodType`, 194 `editAddress`, 218 `editPassword`, 230 `editPasswordConfirmation`
- `resources/views/filament/admin/pages/patients.blade.php`
  - live: 188 `draftSearch`, 200 `draftTherapistSearch`, 214 `draftCaseStatusFilter`, 227 `draftAccountStatusFilter`
  - deferred: 565 `deleteConfirmText`
- `resources/views/filament/admin/pages/plan-details.blade.php`
  - live: 452 `discountTypeFilter`, 461 `discountStatusFilter`
- `resources/views/filament/admin/pages/settings.blade.php`
  - live: 92 `formGeneral.maintenance_mode`, 216 `formNotifications.payment_reminder`, 230 `formNotifications.expiry_reminders`
  - blur: 130 `formPassword.password`, 165 `formPassword.confirm_password`
- `resources/views/filament/admin/pages/storage.blade.php`
  - live: 127 `search`
- `resources/views/filament/admin/pages/subscription-plans.blade.php`
  - live: 199 `statusFilter`, 210 `billingPeriodFilter`
- `resources/views/filament/patient/pages/profile.blade.php`
  - live: 200 `nationality`
  - deferred: 111 `firstName`, 123 `lastName`, 135 `middleName`, 147 `dateOfBirth`, 158 `gender`, 188 `email`, 216 `bloodType`, 233 `nationalityOther`, 249 `address`, 311 `currentPassword`, 338 `newPassword`, 365 `newPasswordConfirmation`
- `resources/views/filament/physio/livewire/subscription-history-table.blade.php`
  - live: 20 `subscriptionRecordTypeFilter`, 28 `subscriptionOrderFilter`, 35 `subscriptionDateFilter`
- `resources/views/filament/physio/livewire/therapist-payments-table.blade.php`
  - live: 5 `paymentStatusFilter`, 16 `paymentOrderFilter`, 23 `paymentPerPage`
- `resources/views/filament/physio/pages/analysis.blade.php`
  - live: 63 `dateFrom`, 65 `dateTo`
- `resources/views/filament/physio/pages/appointments.blade.php`
  - live: 233 `toolbarPatientSearch`, 298 `statusFilter`
- `resources/views/filament/physio/pages/finance/income-statement.blade.php`
  - live: 347 `dateFrom`, 349 `dateTo`, 457 `createData.type`, 472 `createData.transactionCategoryId`
  - blur: 491 `createData.description`, 528 `createData.transactionDate`
- `resources/views/filament/physio/pages/finance/partials/category-form-modal.blade.php`
  - blur: 26 `categoryFormData.type`, 55 `categoryFormData.name`
- `resources/views/filament/physio/pages/partials/add-patient-modal.blade.php`
  - blur: 53 `addForm_firstName`, 70 `addForm_lastName`, 89 `addForm_middleName`, 106 `addForm_dob`, 121 `addForm_gender`, 141 `addForm_email`, 177 `addForm_guardianFirstName`, 196 `addForm_guardianLastName`, 235 `addForm_guardianRelationship`
- `resources/views/filament/physio/pages/partials/appointment-form-modal.blade.php`
  - live: 93 `newPatient`
  - blur: 191 `newDate`, 211 `newTimeHour`, 225 `newTimeMinute`, 273 `newDuration`, 326 `newNotes`
- `resources/views/filament/physio/pages/partials/create-exercise-modal.blade.php`
  - blur: 28 `createData.name`, 41 `.desc`, 53 `.target_munscle`, 70 `.equipment_needed`, 82 `.body_area`, 98 `.difficulety_klevel`, 115 `.instructions`, 125 `.is_active`
- `resources/views/filament/physio/pages/partials/exercise-details-edit-modal.blade.php`
  - blur: 23 `editData.name`, 35 `.desc`, 46 `.target_munscle`, 63 `.equipment_needed`, 74 `.body_area`, 90 `.difficulety_klevel`, 107 `.instructions`, 115 `.is_active`
- `resources/views/filament/physio/pages/partials/exercise-upload-image-modal.blade.php`
  - deferred: 26 `uploadImage`
- `resources/views/filament/physio/pages/patients.blade.php`
  - live: 204 `draftSearch`, 223 `draftCaseStatusFilter`, 236 `draftAccountStatusFilter`
- `resources/views/filament/physio/pages/settings.blade.php`
  - blur: 156 `formProfile.first_name`, 171 `.middle_name`, 190 `.last_name`, 208 `.email`, 244 `.gender`, 280 `formCurrency`, 414 `formSecurity.current_password`, 431 `.new_password`, 448 `.confirm_password`
- `resources/views/filament/physio/partials/assessments/fill-form-modal.blade.php`
  - deferred: 31/34/37/40/50/54/59 `formAnswers.{{ $field['id'] }}`
- `resources/views/filament/physio/patients/_portal-identity-fields.blade.php`
  - live: 162 `profileForm_nationality`
  - deferred: 111 `profileForm_first_name`, 128 `_last_name`, 145 `_middle_name`, 170 `_nationality_other`, 189 `_gender`, 210 `form_blood_type`, 232 `profileForm_date_of_birth`, 255 `_email`, 293 `_address`
- `resources/views/filament/physio/patients/cases/detail.blade.php`
  - deferred: 227 `caseEdit_injury_type`, 231 `_cause`, 235 `_diagnose`, 239 `_notes`, 408 `caseUploadFile`, 421 `caseUploadCategory`, 631 `sessionForm_date`, 640 `_duration`, 644 `_pain_before`, 651 `_pain_after`, 655 `_progression`, 661 `_notes`, 715 `deleteConfirmText`
- `resources/views/filament/physio/patients/cases/index.blade.php`
  - live: 68 `search`, 78 `perPage`
- `resources/views/filament/physio/patients/folders/documents.blade.php`
  - deferred: 58 `uploadFile`, 65 `uploadCategory`, 129/231 `editFileName`, 138/235 `editCategory`
- `resources/views/filament/physio/patients/folders/medical-history.blade.php`
  - live: 50 `editForm_chronic_disease`, 61/224 `editForm_notes`, 134 `form_chronic_disease`, 145/308 `form_notes`, 213 `editForm_allergies`, 297 `form_allergies`
  - blur: 140/303 `form_since`
  - deferred: 56/219 `editForm_since`
- `resources/views/filament/physio/patients/folders/rehabilitation.blade.php`
  - deferred: 51 `editForm_condition`, 55 `_treatment_type`, 59 `_duration`, 63 `_clinic`, 67 `_notes`, 141 `form_condition`, 145 `_treatment_type`, 149 `_duration`, 153 `_clinic`, 157 `_notes`
- `resources/views/filament/physio/patients/folders/surgical-history.blade.php`
  - deferred: 51 `editForm_surgery_name`, 55 `_surgery_date`, 59 `_hospital`, 62 `_surgeon`, 65 `_notes`, 138 `form_surgery_name`, 142 `_surgery_date`, 146 `_hospital`, 149 `_surgeon`, 152 `_notes`
- `resources/views/filament/physio/patients/partials/booking-appointment-form-modal.blade.php`
  - blur: 54 `bookingDate`, 70 `bookingTime`, 86 `bookingDuration`, 135 `bookingNotes`
- `resources/views/filament/physio/patients/partials/case-form-fields.blade.php`
  - live: 89 `caseForm.status`
  - blur: 10 `caseForm.title`, 22 `.body_area`, 37 `.severity`, 53 `.injury_type`, 65 `.injury_date`, 76 `.cause`, 104 `.end_date`, 116 `.diagnose`, 128 `.notes`
- `resources/views/filament/physio/patients/partials/close-case-modal.blade.php`
  - blur: 33 `closeCaseForm_end_date`
- `resources/views/filament/physio/patients/partials/physical-examination-card.blade.php`
  - live: 72 `examInspection`, 80 `examPalpation`, 108 `romData.{{ $key }}.left`, 117 `.right`, 145 `strengthData.{{ $key }}.left`, 154 `.right`, 205 `examPainLevel`, 218 `examMedicationsForProblem`, 226 `examFunctionalLimitations`, 234 `examSensoryMotorReflexes`, 242 `examErgoGait`
- `resources/views/filament/physio/patients/patient-templates.blade.php`
  - live: 164 `newTemplate_fields.{{ $index }}.type`
  - deferred: 119 `newTemplate_name`, 130 `newTemplate_level`, 143 `newTemplate_desc`, 156 `newTemplate_fields.{{ $index }}.label`, 176 `.required`, 191 `.options.{{ $optionIndex }}`
- `resources/views/filament/physio/patients/profile.blade.php`
  - deferred: 557 `profileForm_emergency_contact_name`, 562 `_relation`, 657 `_profession`, 661 `_educational_level`, 671 `_marital_status`, 681 `_nb_children`, 685 `_mother_name`, 689 `_father_name`, 693 `_first_visit_date`, 697 `_workplace`, 777 `_insurance_provider`, 782 `_insurance_holder_name`, 858 `_reffered_by`, 863 `_referred_date`, 872 `_note`, 878 `_pmh`, 884 `_family_history`, 890 `_general_health_status`, 898 `_diagnosis`, 950 `_activities_personal`, 955 `_activities_work`, 960 `_activities_devices`, 1003 `medEditForm_name`, 1007 `_start_date`, 1011 `_end_date`, 1015 `_dosage`, 1019 `_frequency`, 1096 `medForm_name`, 1100 `_start_date`, 1104 `_end_date`, 1108 `_dosage`, 1112 `_frequency`, 1156 `profileForm_clinical_note`
- `resources/views/filament/physio/patients/sessions/detail.blade.php`
  - live: 282 `exercisePerPage`
  - deferred: 177 `sessionEdit_date`, 190 `_duration`, 201 `_pain_before`, 212 `_pain_after`, 223 `_progression`, 233 `_notes`, 315 `exerciseEditForm_exercise_id`, 331 `_sets`, 337 `_reps`, 343 `_weight`, 349 `_duration_seconds`, 355 `_notes`, 599 `deleteSessionConfirmText`
- `resources/views/filament/physio/patients/sessions/partials/add-session-exercise-modal.blade.php`
  - blur: 30 `exerciseForm_exercise_id`, 50 `_sets`, 66 `_reps`, 82 `_duration_seconds`, 99 `_weight`, 114 `_equipment`, 129 `_notes`
- `resources/views/filament/shared/adjust-storage-quota-modal.blade.php`
  - deferred: 238 `{{ $inputProperty }}`
- `resources/views/filament/shared/notification-inbox.blade.php`
  - live: 65 `fromDate`, 70 `toDate`
- `resources/views/filament/shared/pages/notifications.blade.php`
  - live: 227 `selectAll`
- `resources/views/filament/shared/pages/partials/notification-item.blade.php`
  - live: 34 `selectedIds`
- `resources/views/filament/shared/pages/partials/notifications-toolbar.blade.php`
  - live: 68 `customFrom`, 77 `customTo`
- `resources/views/livewire/settings/delete-user-form.blade.php`
  - deferred: 47 `password`
- `resources/views/livewire/settings/password.blade.php`
  - deferred: 47 `current_password`, 54 `password`, 61 `password_confirmation`
- `resources/views/livewire/settings/profile.blade.php`
  - deferred: 96 `first_name`, 98 `middle_name`, 100 `last_name`, 103 `email`
- `resources/views/livewire/settings/two-factor.blade.php`
  - deferred: 249 `showModal`, 282 `code`

## Stop gate

Recon is complete. No fixes, staging, commits, or test commands were performed. Awaiting a separately scoped fix approval.
