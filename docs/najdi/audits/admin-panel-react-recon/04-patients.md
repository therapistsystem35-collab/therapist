READ-ONLY RECON: admin Patients list, Patient Detail, Notifications/Broadcast. Nothing edited, no tests run. Runtime behaviour is code-read only; items marked UNVERIFIED were not exercised.

## 0. Path legend (full paths)
- MAIN = origin/main:
- PLAY = origin/play:
- BR = (repo root) (branch work/from-play)

Short refs used below:
- Filament list: MAIN/app/Filament/Admin/Pages/Patients.php; MAIN/resources/views/filament/admin/pages/patients.blade.php (blade)
- Filament add modal: MAIN/resources/views/filament/admin/pages/partials/add-patient-modal.blade.php; Concerns in MAIN/app/Filament/Admin/Concerns/ (ManagesAdminPatientCreate, ManagesAdminPatientSearch, ManagesAdminPatientFormState, ManagesAdminPatientDelete, ManagesAdminPatientModal); Livewire MAIN/app/Filament/Admin/Livewire/AdminPatientModal.php; modals blade MAIN/resources/views/filament/admin/livewire/admin-patient-modal.blade.php
- Filament detail: MAIN/app/Filament/Admin/Pages/PatientDetail.php; MAIN/resources/views/filament/admin/pages/patient-detail.blade.php; partials MAIN/resources/views/filament/shared/patient-portal-activation-section.blade.php and MAIN/resources/views/filament/shared/patient-guardian-details-section.blade.php; trait MAIN/app/Filament/Concerns/ManagesPatientPortalActivation.php
- React list: BR/resources/js/spa/pages/admin/Patients.tsx; React detail: BR/resources/js/spa/pages/admin/PatientDetail.tsx; API client BR/resources/js/spa/lib/api/admin/patients.ts
- API: BR/app/Http/Controllers/Api/Admin/AdminPatientController.php; routes BR/routes/api.php (admin block 132-270; patient routes 169-181; broadcast 148-151); resources BR/app/Http/Resources/Admin/Patients/*.php
- Export: BR/app/Http/Controllers/Exports/AdminExportController.php (patients() at 53-68); MAIN/app/Domains/Patients/Exports/AdminPatientsExport.php; MAIN/app/Domains/Exports/Actions/GenerateAdminExportAction.php
- Notifications: MAIN/app/Filament/Admin/Pages/Notifications.php; MAIN/app/Filament/Shared/Pages/BaseNotificationsPage.php; MAIN/resources/views/filament/shared/pages/notifications.blade.php; partials in MAIN/resources/views/filament/shared/pages/partials/ and MAIN/resources/views/filament/admin/pages/partials/broadcast-notification-modal.blade.php
- React notifications: BR/resources/js/spa/pages/shared/NotificationsPage.tsx (router BR/resources/js/spa/router.tsx:126 maps /admin-dashboard/notifications to it); BR/resources/js/spa/pages/admin/BroadcastModal.tsx; BR/resources/js/spa/lib/api/admin/broadcast.ts; BR/app/Http/Controllers/Api/Admin/AdminBroadcastController.php
- Services: MAIN/app/Domains/Patients/Services/AdminPatientService.php; BR/app/Domains/Patients/Services/AdminPatientService.php (branch copy DIFFERS, see 5)
- Lang: BR/lang/en/admin.php (patients 1069-1143, patient_detail 1008-1068, broadcast_modal 507-550); BR/lang/en/portal.php (notifications strings)

## 1. Headline findings
1. The branch's AdminPatientService is not the main version. Its updateIdentity() throws RuntimeException for duplicate email/phone (BR service:160-169), writes one 'patient.identity_updated' audit row per save even with no change (BR service:188-192), and has no transaction. Main uses PatientContactUniquenessService (ValidationException), PatientIdentityAuditService (per-field 'patient.identity_field_updated'), and returns early when nothing changed (MAIN service:161-207). Filament and React both sit on the branch service.
2. "Therapist identity edit access" exists on main only. Admin switch "Can edit patient identity" (therapist_profiles.can_edit_patient_identity) on Therapist Details > Profile tab (MAIN/app/Filament/Admin/Livewire/AdminTherapistProfileTab.php:43-131; MAIN/resources/views/filament/admin/TherapistPage/partials/therapist-patient-identity-section.blade.php:29-46). Branch has no such column or concept (grep of BR/app and BR/resources/js: no match). Admin's own PatientDetail is unaffected: admin always gets all fields (MAIN/app/Domains/Patients/Services/PatientIdentityService.php:212-215).
3. React add-patient form omits password, guardian block, practice-setting checkboxes and the phone-duplicate check, and hard-codes is_clinic_patient=true.
4. React auto-applies filters on change; Filament needs Apply/Enter.
5. React activation sends only the stored phone; no editable phone, no guardian-phone flow, different already-activated message.
6. Filament guardian edit accepts free-text relationship; API enforces the list (BR AdminPatientRules.php:131-139).
7. React unlink/hard-delete dialogs lack Filament's blocked dialog, guardian-of-others notice, relationship-count note, and the toast body.

## 2. PATIENTS LIST

### a. Meta
- Class: Pages/Patients.php (PatientsPage in React). Blade: patients.blade.php. CSS: MAIN/public/css/filament/Admin/Pages/patients.css (cache-busted by filemtime).
- Slug: patients (Filament default). No record id. Nav group "People", sort 11, icon heroicon-o-heart (Patients.php:29-37). No nav badge.
- Page heading: "Patients" with subtitle "Manage patient accounts across the platform." (blade:150-153). React uses the same keys.

### b. Data inventory (list row = users with ≥1 patient record; order users.id ASC: AdminPatientRepository::listWithFilters:31)
| Label | Source | Type | Format | Empty |
|---|---|---|---|---|
| Stats Total/Active/Open/Closed (+ Disabled not shown) | AdminPatientService::stats → repo countByStatus; cache 'admin:patients:stats' TTL 60s (service:42,93-95) | int | number_format | 0 |
| Patient avatar | User::initials() | string | 2 letters uppercase, '?' fallback | '—' |
| Patient name | first + last (no middle) (blade:370) | string | — | '—' |
| Sub: file no | first patient file_no | string | — | '—' |
| Therapist name | first patient's therapist first+last (blade:363-371) | string | link to TherapistDetails, target=_blank (encrypt() id) | '—' |
| Therapist type | therapistProfile.type.value | string | — | '—' |
| "+N more" | count(patients)-1 when >1 | int | href …#assigned-therapists | hidden |
| Email | users.email | string | raw | '—' |
| Phone | users.phone, else first active guardian's phone | E.164 display via @phoneDisplay | "Guardian" span if guardian phone used | '—' |
| Case badge | users has active injury (withExists 'has_open_case') | Open(warning) / Closed(neutral) | — | — |
| Account badge | users.is_active | Active(success) / Disabled(neutral) | — | — |

### c. Table
- Columns in order: Patient | Assigned therapist | Contact | Status | actions (blade:343-502).
- Sortable: none. Default order: users.id ASC. No search by sort.
- Search: `search` (NameSearchService tiers on users first/last; email LIKE; phone LIKE; middle name excluded) and `therapist_search` (therapist first/last/full, email, phone). Placeholders: "Name, email, or phone..." and "Name, phone, or email..." (blade:260,272). Debounce 300ms on draft inputs only (blade:261); NOT applied until Apply or Enter (blade:262,274).
- Filters: case_status all|open|closed (labels "All cases/Open/Closed", blade:289-291); account_status all|active|disabled ("All accounts/Active/Disabled", blade:302-304). No counts. Apply/Clear buttons (blade:308-332).
- Pagination: 25/page, numbered (x-ui.pagination-numbered, blade:603-609), label "patients".
- Row click: whole row navigates to details, keyboard Enter/Space (blade:380-388).
- Row actions (desktop): View (eye) → detail; Edit (pencil) → detail?edit=identity; Unlink (trash) → AdminPatientModal confirm; Permanently delete (x-circle). Mobile cards (blade:509-592): View, Unlink ("Unlink"), "Delete permanently". No bulk actions.
- Empty: title "No patients found." description "Try adjusting your search or filters." (blade:595-599).
- Stat meta lines (blade:204,217,231,246): "All patients on the platform", "Can log in to the portal", "At least one active injury", "No active injuries".

### d. Add-patient modal (x-form-modal dialog-id admin-ap, blade:1-9)
Title "Add patient"; title-help "Search needs any 1 field. Create patient needs the fields marked with * (plus phone or a complete guardian set). Assign a therapist before creating." (blade:2-3).
Fields in order:
| Field | Type | Default | Rule (server) | Message |
|---|---|---|---|---|
| Phone (country input; placeholder "81 234 567 or leave blank to search by name") | PhoneCountryInput | '' | optional on create (phone required=false); search min:4 | "Enter at least 4 digits of phone number to search." |
| First name* | text max 100 | '' | required (rules) | from StorePhysioPatientRules messages |
| Middle name | text max 100 | '' | optional | — |
| Last name* | text max 100 | '' | required | — |
| Date of birth* | date, min 1900-01-01, max yesterday | '' | required, before:today, after:1900-01-01 (StorePhysioPatientRules:103) | "Date of birth is required." / "Date of birth must be in the past." / "Date of birth must be after 1900-01-01." |
| Gender* | select "— Select —", Male/Female | '' (empty) | required, in:male,female | "Gender is required." / "Gender must be either male or female." |
| Email | email max 255 | '' | optional | — |
| Practice setting* | checkboxes Clinic patient / Private patient | both off | at least one | "Select at least one practice setting: Clinic patient or Private patient." (PatientPracticeSettingGuard::requiredMessage) |
| Therapist* | combobox (full active list; Alpine filter over name/email/phone/type) | none | Filament: required only when phone or guardian contact present (ManagesAdminPatientCreate:187-207) | "Select a therapist to assign this patient." |
| Password | input (+ generate key icon, show/hide) | '' | nullable, min 8 | "Password must be at least 8 characters." / "Password confirmation does not match." |
| Confirm password | input | '' | confirmed | — |
| Has a guardian (toggle) → guardian first/last/phone/relationship (all four required together) | — | off | required when toggled | "Guardian relationship" select: mother, father, legal guardian, grandparent, sibling, other |

Hint under password: "Leave blank to send an activation link. If set, you must share the password with the patient directly — they will receive a login link instead. Use the key icon to generate one." (blade:397-400).

Search state machine (ManagesAdminPatientSearch:29-74; blade footers 651-729):
- idle: buttons "Cancel", "+ Create patient" (direct create, skips search), "Search".
- results: heading "{n} patient(s) found — select the correct one"; per-row Select/Selected; "None of these — create new patient"; footer "← Search again" + "Create patient" (only if existing selected).
- notfound: text "No patient found with this information."; summary block "Patient will be created with this information" (Name, Phone, Date of birth, Gender, Email); footer "← Search again" + "Create new patient".
- toomany: DEAD (see section 2i).
- Identity fields are disabled once an existing person is selected (blade:38,59,80,100,116,140,325,332,373).
- Search requires ≥1 field: "Fill in at least 1 field (phone, name, date of birth, or email) to search." (AdminPatientService:244-246).
- Phone duplicate (checkPhoneDuplicate, ManagesAdminPatientCreate:260-274; action CheckPatientPhoneDuplicateAction:85-119, Admin audience): direct create on therapist already linked → "A patient with this phone number is already assigned to the selected therapist."; non-direct create when phone exists → "A patient with this phone number already exists. Search again and select them from the results." (resets search state).
- Duplicate existing-user selection without therapist: "Select an existing patient or choose to create a new one." (ManagesAdminPatientCreate:32, addError on addForm_firstName).

### e. Actions
| Action | Livewire method | Validation | Writes / service | Audit (names) | Toast | Notes |
|---|---|---|---|---|---|---|
| Search | searchPatient | phone min:4 msg; rate limit; practice flag | AdminPatientService::searchUsersForCreate (read) | — | "Too many searches" warn (60/min shared bucket) | |
| Create new / link | createNewPatient / createPatientDirectly | StorePhysioPatientRules (requireDobGender true, phone optional, guardian optional, password, practice) + messages | AdminCreatePatientAction (Action) | patient.created; patient.reports_access_auto_approved; patient.guardian_linked; patient.created_with_admin_password (if password) | "Patient created" (success 3s) | Dispatches SendLoginReadyWhatsAppJob (after commit) when admin password set; notifies therapist (PatientCreated) and reports-access request |
| Contact missing | (action throws PatientContactRequiredException) | — | — | — | Toast "Contact details required" + inline phone error "Add the patient's phone number, or check Guardian and fill in their contact details." | |
| Limit | — | — | — | — | Toast "Patient limit reached" (danger, body = exception msg) | |
| Unlink | confirmDelete | DELETE typed; authorize unlink | UnlinkPatientFromTherapistAction (asAdmin) | patient.unlinked | "Patient unlinked" + body "The patient was removed from this therapist relationship." | Blocked → modal "Cannot unlink patient" with reasons |
| Hard delete | confirmHardDelete | DELETE typed; guardian ack if guardian of others; authorize forceDelete | AdminPatientService::hardDeletePatient → HardDeletePatientAction | patient.hard_deleted | "Patient permanently deleted" + body | Failure toast "Cannot delete patient" + message |
| Active toggle (detail only) | togglePatientActive | authorize update | PatientService deactivate/reactivate | patient.deactivated / patient.reactivated | "Patient account enabled/disabled" | Not on list |

Confirm modals: Unlink title "Unlink from therapist"; body "You are about to remove {name} from {therapist}'s patient list. Their user account and clinical history are preserved unless this was their last therapist link." Relationship note if >1. Input "Type DELETE to confirm." Buttons Cancel / "Unlink from therapist" / busy "Unlinking…" (admin-patient-modal.blade.php:58-115). Blocked modal title "Cannot unlink patient" subtitle "This patient stays on the therapist list", reasons list, hint "To remove this patient's access, disable their account instead. The therapist's records remain intact.", button "Understood" (blade:117-153). Hard-delete modal title "Permanently delete patient account", body "You are about to permanently delete {name}'s entire account — every therapist relationship, not just this one. This cannot be undone.", summary lines (blade:155-295, see section 2 'lines' from toSummaryLines), guardian ack checkbox text "I understand this will remove their guardian access for these dependents." and sentence "This person is also a guardian for N other patient(s)…", button "Permanently delete" / busy "Deleting…".

### f. States (exact)
Empty "No patients found." / "Try adjusting your search or filters."; Export note "Exporting filtered results" (blade:174); Add modal states as above; stats text as above.

### g. Live behaviour
- wire:model.live.debounce.300ms on search/therapist drafts (blade:261,273); select wire:model.live on draft selects (287,300); Apply copies drafts to applied (Patients.php:102-159). Enter key → applyFilters (blade:262,274).
- Patients.php: on apply/clear, resetPage; if page past end, resets to 1 (Patients.php:264-268).
- Loading overlay on applyFilters,clearFilters,gotoPage (blade:339).
- Alpine: createModalOpen, body scroll lock via dataset flags (blade:137-148).
- Livewire listener admin-patient-directory-changed → resetPage (Patients.php:91-95).
- AdminPatientModal mounted lazily (B1) on first open (Patients.php:69-70,97-100).

### h. Files / export
- Export button "Export Excel" → POST exports/patients (blade:157-167; route MAIN routes panels.php:43). Note: it is XLSX, not CSV.
- Export class: AdminPatientsExport (MAIN/app/Domains/Patients/Exports/AdminPatientsExport.php). File name `theralink-patients-YYYY-MM-DD.xlsx` (line 27). Columns (lines 56-69): Patient Name | File No | Email | Phone | Date of Birth | Age | Gender | Assigned Therapist(s) | Discipline(s) | Case Status | Account Status | Registered On. Date formats 'M d, Y'. Gender raw lowercase. Row order users.id DESC (repo:43) — opposite of on-screen ASC.
- Row cap: AdminExportLimits::MAX_ROWS = 10,000 (MAIN/app/Domains/Exports/Support/AdminExportLimits.php:12).
- Storage: R2 via R2PathBuilder; retention SharedExportLifecycle::RETENTION_HOURS = 48 (SharedExportLifecycle.php:18,66); download signed URL 5 minutes (ExportDownloadUrlEngine.php:44-46); expired rows purged by ExpireExportsEngine (line 30-31). Temp file: tempnam then unlinked (AdminPatientsExport:28-42).
- Ready notice is an export_ready notification; detail modal opens download directly (BaseNotificationsPage:245-258).
- Toast "Export queued" / "We will notify you when your file is ready." (both panels).

### i. Logic inside Filament classes (move to Actions/Services)
- Patients.php applyFilters: rate limit, draft/applied state machine, wildcard normalisation, debug logging (lines 102-159).
- Patients.php getViewData: builds filter DTO, stats, empty-page reset (248-316).
- ManagesAdminPatientCreate: decides link vs create, builds the AdminCreatePatientData with fallbacks dateOfBirth '1990-01-01' and gender 'male' (lines 220-258). Fallback reachable on link path with no DOB (effect UNVERIFIED). Therapist required only when contact present (187-207); API always requires therapist_id (BR AdminPatientRules.php:81).
- Phone duplicate checks are only in Filament (ManagesAdminPatientCreate:260-274). API store does not call CheckPatientPhoneDuplicateAction (BR AdminPatientController:126-172; grep finds it only in PhysioPatientsController).
- Filament sends rate-limit toast from the page (Patients.php:348-362) and the concern (ManagesAdminPatientSearch:117-131): duplicated code.
- ManagesAdminPatientFormState::assertAddFormPracticeSettingSelected (116-131) duplicates Action guard.

### j. Dead items (main)
- Patients.php:238-246 disableAccountComingSoon / enableAccountComingSoon: no caller.
- Patients.php:73,176,331-342 therapistSuggestions: computed on every apply, never rendered (blade has no reference). Wasted query.
- add-patient-modal.blade.php:568-581 and 676 'toomany' state: AdminPatientService::searchUsersForCreate returns only results|notfound (service:342-349,466-473), so unreachable. The "More than 20 patients match" copy never shows; results are silently truncated to 20.
- AdminPatientService::count() + TOTAL_COUNT_CACHE_KEY (service:68-84): no caller found.
- ManagesAdminPatientFormState: 'Select an existing patient…' message reachable only in edge.

### k. Endpoint status (list/search/create)
| Screen/action | Endpoint | Status | Same service as Filament? | Gaps |
|---|---|---|---|---|
| List + stats + phone_countries | GET /admin/patients (routes:171) | exists | yes (AdminPatientService::list + stats) | none for table |
| Add-modal therapist list | GET /admin/patients/therapists?q (routes:169) | exists but DIFFERENT source | no: uses suggestTherapistsForAdminFilter (limit 8, term-based) instead of activeTherapistsForPatientAssignCombobox (full list) | React shows nothing until 2+ chars (Patients.tsx:325 via patients.ts:143-149) |
| Search | POST /admin/patients/search (routes:170) | exists | yes | 429 shows only as "Search failed" (form toast) |
| Create | POST /admin/patients (routes:172) | exists | yes (AdminCreatePatientAction) | React never sends password, guardian, practice flags (Patients.tsx:79-90 hard-codes clinic=true); no phone-duplicate pre-check; duplicate phone on create likely unhandled 500 (UNVERIFIED; unique index on users.phone implied by PatientUniqueConstraint) |
| Unlink | POST /admin/patients/{patient}/unlink | exists | yes | 422 keyed 'confirm' shown as toast only |
| Deletion summary | GET /admin/patients/{patient}/deletion | exists | yes | — |
| Hard delete | DELETE /admin/patients/{patient} | exists | yes | — |
| Password returned? | — | NO. AdminPatientDetailResource, AdminPatientRowResource, AdminPatientSearchResource carry no password field (BR Resources/Admin/Patients/*.php). Password is write-only in AdminPatientIdentityRules::api | — | — |

## 3. PATIENT DETAIL

### a. Meta
- Class: Pages/PatientDetail.php. Blade: patient-detail.blade.php. CSS: MAIN/public/css/filament/Admin/Pages/patient-detail.css.
- Slug: patient-detail; hidden from nav (PatientDetail.php:49-51). Icon heart, group People.
- Id: EncryptedId of the patient RECORD id (not user) in ?patient=; edit=identity deep-links to edit mode (PatientDetail.php:115-133). React: same query params (PatientDetail.tsx:45-46).
- Title "Patient details"; breadcrumb Patients / Details (PatientDetail.php:138-158). React title = patient name; breadcrumb Patients / {name} (PatientDetail.tsx:52-55).

### b. Data inventory
| Label | Source | Type | Format | Empty |
|---|---|---|---|---|
| Header title | first+last (PatientDetail.php:475-477) | string | — | '—' |
| Header subtitle | file_no + ' · ' + discipline (blade:55-57) | string | — | — |
| Status badge | is_active | Active/Disabled | — | — |
| Full name (DL) | first + middle + last | string | — | '—' |
| Middle name | users.middle_name | string | — | '—' |
| Date of birth | users.date_of_birth | string | 'M d, Y' (blade:268 via PatientDetail.php:517) | '—' |
| Age | dob->age | int | "{n} years" (blade:273-275) | '—' |
| Gender | users.gender | Male/Female | label map (PatientDetail.php:487-491) | '—' |
| Phone | users.phone | display | @phoneDisplay | '—' |
| Email | users.email | string | — | '—' |
| Nationality | NationalityPreset::displayFor | string | — | '—' |
| Blood type | users.blood_type | string | raw | '—' (only null→'—') |
| Password | filled(users.password) | masked | "Set · hidden" or "Not set" (edit blade:200-204; DL via x-admin-masked-password-field) | — |
| Address | users.address | string | raw | '—' |
| Account status | is_active | Active/Disabled | — | '—' |
| Account type | constant 'Patient' | — | — | — |
| Portal access | PortalAccessBadge: Active / "Awaiting first login" / "Activation pending" / "Not activated" (blade:425-433) | badge | — | — |
| Created by | contextPatient.therapist first+last | string | — | — (hidden) |
| Created on | record created_at | 'M d, Y' | — | '—' |
| Last login | users.last_login_at | 'M j, Y · g:i A' | — | '—' |
| Assigned therapist(s) | ALL user->patients (blade:331-386): "Dr. {name}", type, plan name, "File no", "First visit" 'M d, Y' | — | — | "No therapist assigned yet." |
| Guardians | active guardianLinks (blade:314-324) | list | name, relationship (ucfirst), phone, email or "No contact on file" | card hidden |

### c. Identity edit form (blade:124-249)
Order: First name*, Last name* (name casing), Middle name (full width), Date of birth (date), Gender (— Select —, Male, Female), Email (full), Phone (full, country input), Nationality (full, preset select), Blood type (select), Address (full, textarea rows 3, placeholder "Town · District · Street · Building · Floor"); Password block (New password, Confirm password; placeholders "Leave blank to keep current" / "Set a password" / "Repeat new password"; note "Leave blank to keep the current password. The new password is not sent automatically — share it with the patient directly."). Buttons Cancel / Save (busy "Saving…").
Validation (PatientDetail.php:239-260): PersonNameRules; DOB nullable date before:today after:1900-01-01; gender in male,female; email max 255; phone PhoneNumberRules; nationality NationalityHelper; blood type BloodType::values; address max 500; password min 8; confirmation same/required_with. Messages: "First name must start with a letter and may only contain letters, digits, spaces, apostrophes, hyphens, and periods." (and Last/Middle), "Password must be at least 8 characters.", "Password confirmation does not match.", "Please confirm the new password."
Duplicate email/phone: Filament main catches ValidationException and maps to editEmail/editPhone (PatientDetail.php:280-288). Play copy catches RuntimeException strings (see section 6).
Toasts: "Patient updated. Share the new password with the user directly." (password set) or "Patient identity updated" (success 3s).

### d. Other actions
| Action | Method | Writes / service | Audit | Toast / text |
|---|---|---|---|---|
| Identity save | saveIdentity | AdminPatientService::updateIdentity (direct, "Tracked boundary debt" comment at 266-267) + AdminResetUserPasswordAction if password | main: patient.identity_field_updated per changed field (basis admin); branch: patient.identity_updated once; password reset: patient.password_reset_by_admin (AdminResetUserPasswordAction:44-45) | see above |
| Active toggle | togglePatientActive → setAccountActive | PatientService deactivate/reactivate via service | patient.deactivated/reactivated | "Patient account enabled"/"disabled" (no confirm) |
| Guardian edit | openEditGuardianModal / saveGuardianContact | UpdateGuardianContactAction | patient.guardian_phone_updated (if phone changed) | "Guardian contact updated" |
| Guardian remove | openRemoveGuardianModal / confirmRemoveGuardianRelationship | RemoveGuardianRelationshipAction | patient.guardian_relationship_removed | "Guardian relationship removed" |
| Send activation | sendActivationLink (override) | PatientPortalService::sendActivationLink → AccountActivationService::sendPatientActivation | patient.portal_activation_resent (only on resend) | "Activation link sent" + body "The patient will receive a WhatsApp message with a link to set their password." |
| Resend from menu | resendActivationLinkFromMenu | same | same | DEAD (no blade caller) |

Guardian modal (blade:489-532): title "Edit guardian contact", subtitle "Update the guardian contact used for portal access and WhatsApp messages."; fields First name, Last name, Phone, Relationship (FREE TEXT input, max 100); notes "This guardian is linked to N active patients. Contact changes apply to all of them." / "This guardian has activated their account. Changing this phone also changes their login phone."; buttons Cancel / Save (busy Saving…).
Remove guardian confirm (blade:457-488): title "Remove guardian?", subtitle "This guardian will lose portal access to this patient. Clinical records are not affected.", buttons Cancel / "Remove guardian" (busy "Removing…").
Activation section (patient-portal-activation-section.blade.php:9-104): heading "Send portal activation link" / "Portal activation pending" / "Activate guardian portal access"; description variants; phone input labelled "{recipientLabel} phone" (editable, bound activationSendPhone); button "Send activation link" (busy "Sending…"); footer "Last sent {diffForHumans}."; note "This patient has no phone on file — the activation link is sent to their guardian."; rate-limit error text. Toasts: "This patient has already logged in." (warning) when already claimed; "Activation send limit reached" / "Patient activation limit reached" (rate limits).
Filament guardian-phone flow (PatientDetail.php:396-421): if the typed phone differs from context phone and the link is guardian-based, it first saves the guardian contact then sends. API has no equivalent.

### e. States / text
Edit/View states as above. Therapist empty: "No therapist assigned yet." / "Once the patient is linked to a therapist, the assignment will appear here." (blade:388-393). Guardian callout: "No phone on file for the patient or guardian — add a number to send portal activation WhatsApp." Guardian card text "Guardian managed", "Linked guardian", "This patient is managed by a guardian. Portal activation WhatsApp goes to the guardian's phone when on file, until the patient has their own number." (guardian-details-section:24-28).
"View in therapist panel" button (new tab) in header when therapist profile exists (blade:88-102).

### f. Live behaviour
Alpine: removeGuardianModalOpen, editGuardianModalOpen via @entangle; body scroll lock (blade:23-50); wire:click on toggles; x-name-capitalize on name fields; busy states via saveIdentitySubmitting etc.

### g. Files
None on this page.

### h. Logic inside Filament page (to move)
- saveIdentity (225-304): phone normalisation, name casing, nationality normalisation, validation, password reset orchestration.
- sendActivationLink guardian-phone override (391-421).
- getViewData (464-539): display strings (name, dob 'M d, Y', age, gender label, last login format, created-by name, portal badge mapping). API AdminPatientDetailResource duplicates most but uses DisplayDate::FORMAT 'M j, Y' (BR DisplayDate.php:10).
- setAccountActive (541-560) authorizes and writes.

### i. Dead items (main)
- PatientDetail.php:169-181 disableAccount / enableAccount / confirmDisableAccount: no blade caller (blade uses togglePatientActive).
- PatientDetail.php:95 editNationalityOther: set/reset only, never rendered.
- ManagesPatientPortalActivation.php:83-144 resendActivationLinkFromMenu; :180-189 getPortalActivationCompleteProperty: no caller in MAIN/resources/views.

### j. Endpoint status (detail)
| Screen/action | Endpoint | Status | Same service? | Gaps |
|---|---|---|---|---|
| Detail load | GET /admin/patients/{patient} (routes:179) | exists | yes (find, listGuardianLinks, portal badge/context) | No account card fields: account_type, portal badge label (only code 'badge'), created_by, "Created on" uses 'M j, Y' (DisplayDate.php:10); no first_visit/file_no per relationship; therapist is ONE (context record); no plan name; age "36 yrs" (PatientHeaderResource.php:53) |
| Identity update | PUT /admin/patients/{patient} (routes:180) | exists | same service (BR AdminPatientService::updateIdentity) + same password action | audit/transaction differences (1); nationality free text in React; duplicates map to email/phone correctly (controller:215-222) |
| Active | PATCH /active (routes:176) | exists | yes | — |
| Activation | POST /activation (routes:175) | exists | yes | React sends stored phone only; error 'This account has already been activated.' (controller:291,301) vs Filament toast "This patient has already logged in." |
| Guardian update | PUT /patients/{p}/guardians/{g} (routes:177) | exists | yes (UpdateGuardianContactAction) | API enforces relationship list ('Please select a valid guardian relationship.', AdminPatientRules:147-148); Filament accepts free text |
| Guardian remove | DELETE /guardians/{g} (routes:178) | exists | yes | — |
| Deletion summary | GET /deletion | exists | yes | React prints lines only; guardian sentence and summary counts not used |
| Unlink | POST /unlink | exists | yes | no blocked modal; reasons only in message |

Password fields: no endpoint returns a password or hash (AdminPatientDetailResource:77-88 edit block has no password).

## 4. NOTIFICATIONS PAGE + BROADCAST

### a. Meta
- Admin Notifications: class Pages/Notifications.php (extends BaseNotificationsPage). Slug 'notifications' (getSlug, Notifications.php:60-63). Nav group "System", sort 34, icon heroicon-o-bell (Notifications.php:25-29). Badge: getNavigationBadge returns null (BaseNotificationsPage:432-440), so no badge. Blade: filament/shared/pages/notifications.blade.php; broadcast partial filament/admin/pages/partials/broadcast-notification-modal.blade.php. CSS: public/css/filament/shared/notifications.css and form-modal.css.
- React: /admin-dashboard/notifications → pages/shared/NotificationsPage.tsx (router.tsx:126); admin-only subtitle + Broadcast button (NotificationsPage.tsx:213,225-228,232).

### b. Data inventory (inbox)
Rows from NotificationService::listForUser (Filament) / inboxPage via /me/notifications (React; MeNotificationsController PER_PAGE 50 line 25). Counts: countsByTab (tabs total/unread/system/activity; date range scoped), globalUnread: unreadCount. Security alerts pinned when type=security and unread. Grouping TODAY / THIS WEEK / EARLIER (BaseNotificationsPage:404-430). Search min 2 chars (BaseNotificationsPage:176-181). Date label: today time 'g:i A', this year 'M j', else 'M j, Y'. Detail subtitle 'M d, Y · g:i A' (NotificationDetailResource:35). Empty: "No notifications yet" / "Notifications will appear here when there is activity on your account."

### c. Table (inbox)
- Filter panel: Type (All/Unread/System/Activity with count pills), Period (Today/This Week/This Month/All Time/Custom with date inputs), Clear range, "No notifications in this period." (shared blade partials/notifications-controls.blade.php:83-163).
- Search: placeholder "Search notifications…", debounce 300ms, clear button (controls:27-48).
- Select all row "Select all {n} notifications" / "All {n} selected".
- Actions: Mark read (disabled w/o selection), Delete (with selection), Cancel, Mark all as read (when unread>0).
- Pagination: 50/page, footer, label "notifications".
- Dead: BaseNotificationsPage::nextPage/prevPage (97-105): pagination uses gotoPage; notifications-stats.blade.php and notifications-toolbar.blade.php are not included by notifications.blade.php, so getActivityStatMetaProperty (157-163) is dead.

### d. Detail modal (partials/notification-detail-modal.blade.php)
Title = notification title; subtitle = created at; body = NotificationPresenter::body or "No additional message provided."; export expired warning "This download link has expired. Please request a new export."; Close; Download (target _blank) if actionUrl and not expired. React identical texts via keys (NotificationsPage.tsx:404-437). Export-ready opens download directly (both).

### e. Broadcast (Notifications.php:40-373; partial 1-329)
Header button "Broadcast" (megaphone). Modal "Broadcast notification" / "Send an in-app notification to the selected audience."
Audience radios (labels): All Users, All Therapists, Therapists on plan, All Patients, Specific User. Note under All Patients: "Guardians who also have a patient role may see this notification twice (once as their own account, once via a linked ward). This is expected."
Plan picker: label "Subscription plan", placeholder "Select a plan…", hint "Targets active therapists whose current subscription matches the selected plan."
Specific users: label "Search by name or phone" (required asterisk when none), placeholder "Name, phone, or email", chips "Name · role", suggestions "role · phone|email", empty "No matching active users.", section header "Specific users".
Message: Title* (max 200, placeholder "Notification title"), Message* (max 5000, textarea, placeholder "Write the notification body…").
Recipients preview: "Select at least one user to preview" / "Select a plan to preview" / "1 recipient" / "{n} recipients".
Buttons: Cancel; "Send notification" (specific) or "Review & send" (bulk).
Confirm (bulk): title "Send broadcast?", subtitle "This cannot be undone. Recipients will see this in their in-app inbox."; body "Send <title> to N recipients?" (or "N therapists on the <plan> plan"); buttons Cancel / "Send broadcast" (busy "Sending…").
Validation (Notifications.php:329-373; BroadcastNotificationRules:86-118): audience required "Choose an audience."; title required "Enter a title." (max 200); message required "Enter a message." (max 5000); users "Select at least one user."; plan required "Select a subscription plan."; plan exists "Selected plan is invalid.".
Toasts: "Broadcast queued" body "Sending to 1 recipient." or "Sending to {n} recipients."; errors "Broadcast not allowed" (authorization) and "Broadcast failed" (invalid arg).
Audit: admin.broadcast_notification_sent (BroadcastNotificationAction:98-99); queued job BroadcastNotificationsJob.

### f. States (both)
Empty inbox text above; "No notifications in this period."; "Type at least 2 characters to search"; "All N unread notifications will be marked as read." / "This will mark all N unread notification(s) as read. This cannot be undone."; "Delete notifications?" / "This action cannot be undone." (delete confirm body "Are you sure you want to permanently delete N notification(s)?").

### g. Live behaviour
Filament: wire:model.live.debounce.300ms on search and user search; Echo notification-inbox-updated refresh (BaseNotificationsPage:276-281); sidebar refresh event. React: useDebouncedValue for search and user search; useRefreshOnInboxUpdate.

### h. Files
Export downloads through notification action (ExportReadyDownloadGate) for both.

### i. Logic in Filament
Notifications.php: broadcast preview recomputed in page (refreshBroadcastRecipientPreview 181-216), validation rules in page (329-373), chip state; BroadcastNotificationAction is the Action (good).

### j. Dead items
BaseNotificationsPage::nextPage/prevPage (97-105), getActivityStatMetaProperty (157-163), notifications-stats.blade.php, notifications-toolbar.blade.php.

### k. Endpoint status (broadcast)
| Action | Endpoint | Status | Same service? | Gaps |
|---|---|---|---|---|
| Meta / plans | GET /admin/notifications/broadcast (routes:148) | exists | yes (SubscriptionPlanRepository::listAll(isActive)) | — |
| Recipient search | GET …/broadcast/users (routes:149) | exists | yes | — |
| Preview count | POST …/broadcast/preview (routes:150) | exists | yes | no existence check on plan (count 0) |
| Send | POST …/broadcast (routes:151) | exists | yes (BroadcastNotificationAction) | AuthorizationException → 'audience' 422 (controller:106-107) |
Shared inbox: /me/notifications (routes:126-130), /me/notifications/{id} (show: openForUser), /me/notifications/read, /read-all, DELETE, unread-count; export via /{panel}/notifications/{id}/export-download (routes:117-119). Same NotificationService as Filament.

### l. Parity gaps (notifications/broadcast)
1. Success toast: Filament "Broadcast queued" + body "Sending to N recipients." (Notifications.php:278-284). React: title only (broadcast.ts:63 success key). GAP.
2. Hard-coded English in BroadcastModal.tsx: validation "Enter a title." / "Enter a message." / "Select at least one user." / "Select a subscription plan." (lines 103-106); placeholder "Name, phone, or email" (204); "therapist"/"therapists", "recipient"/"recipients", "${count} recipients" (232-236, 260-263). Filament uses lang keys where the text has a key; "Select a plan" key exists (lang admin.php:512) but the Filament placeholder is "Select a plan…".
3. Placeholders: Title "Notification title" (Filament) vs "e.g. Scheduled maintenance tonight" (React key title_placeholder). Message "Write the notification body…" vs "Write the message recipients will receive".
4. Suggestions empty: "No matching active users." (Filament) vs "No users match." (React; lang key). Empty term: React "Type a name, phone, or email." (no Filament equivalent).
5. Suggestion row meta: Filament "role · phone_display" or email; React title "name · role" with meta phone_display or email (BroadcastModal.tsx:202). Visual differs.
6. Recipients label: Filament "Recipients" (no colon); React "Recipients:" (lang key recipients).
7. Plan picker placeholder "Select a plan…" (Filament) vs "Select a plan" (React).
8. Broadcast failure: Filament "Broadcast not allowed" for auth; React always "Broadcast failed".
9. Tab counts: Filament shows count pills; React appends count into label text (NotificationsPage.tsx:250-251) for non-patient panels.
10. Row: React adds "Currently viewing." note (NotificationsPage.tsx:470) — not in Filament.
11. Header subtitle, pinned security, detail modal, export handling, date labels, grouping, "Select all" wording, delete/mark-all copy: match.

### m. Readability (NotificationsPage.tsx, BroadcastModal.tsx)
- NotificationsPage.tsx 476 lines: Tailwind arbitrary-value strings for Filament pixel parity (COMPACT, TINTED, SEARCH_GROUP at lines 44-50), data-pt hooks, useEffect DOM mutation to set data-pt (lines 107-110), admin/patient/physio branching inline; detail modal inline in page.
- BroadcastModal.tsx: local validation duplicates server messages as English literals (101-114); AUDIENCES uses getters for i18n; exports useBroadcastForm and BroadcastModal used from the page; confirm copy has English 'therapist'/'recipient'.

## 5. Therapist identity edit access (cross-cut; relevant to PatientDetail)
- Main: therapist_profiles.can_edit_patient_identity (MAIN/app/Domains/Therapists/Models/TherapistProfile.php:56). Admin switch on Therapist Details > Profile tab: help "Lets this therapist edit name, date of birth, gender, nationality and contact details for patients only they follow."; toggles "Allow patient identity edits" / "Lock patient identity" (identity-section blade:33-44); toasts "Patient identity editing allowed" / "Patient identity locked" (AdminTherapistProfileTab.php:129-131); audit therapist.patient_identity_permission_updated (ActivityPresenterRegistry:122).
- Main enforcement (PatientIdentityService.php:238-268): a therapist can fill blank identity fields for linked patients; with the switch on AND patient not followed by another therapist, can edit all shared fields; otherwise locked with reason "Already set — only the patient or an admin can change this." (210-221). Patient edits everything for self/guardian; admin everything.
- Branch: none of this exists. Therapist rule = blank-fill only (BR PatientIdentityService.php:238-279 has no switch). React has no toggle (grep for identity permission in BR/resources/js: no match). Branch audit name for shared updates is 'patient.identity_field_updated' (BR PatientIdentityService.php:106).
- Impact on the admin PatientDetail: none for admin access (admin is never blocked in either). The missing piece is the therapist-side permission and the admin toggle that sits on Therapist Details.

## 6. Main vs play PatientDetail.php: the difference
Only one functional difference (everything else identical after comparing both files in full):
- MAIN saveIdentity() error handling: catches Illuminate\Validation\ValidationException from AdminPatientService::updateIdentity and maps 'email'→editEmail, 'phone'→editPhone (MAIN PatientDetail.php:280-288; import line 31).
- PLAY copy: catches RuntimeException and string-matches 'Email already in use by another account.' / 'Phone already in use by another account.' (PLAY PatientDetail.php:279-293).
- Why: each copy matches its own AdminPatientService. Main's service throws ValidationException via PatientContactUniquenessService (BR/app/Domains/Patients/Services/PatientContactUniquenessService.php:24-37 is the same class). Branch/play service throws RuntimeException via UserCredentialGuard (BR service:160-169).
- Not therapist identity access: neither PatientDetail file contains a therapist-permission check (grep).

## 7. Other code facts used
- Patient detail API show: AdminPatientController::show:174-186; update:188-232 (maps RuntimeException via PatientUniqueConstraint::identityField to email/phone 422); activation:283-305; deletion:259; destroy:267-281 (guardian_ack message: "Confirm that this person is a guardian of other patients.").
- Deletion lines are server-built (PatientHardDeleteSummary::toSummaryLines BR: "N cases", "N sessions", "N documents", "N exercise attachments used in sessions (not deleted — shared library content)", "N appointments", "N form entries", "full medical history", "N reminders", "N notifications").
- Rate limit: AdminPatientSearchRateLimiter 60/min per admin, shared by list filters and add search (BR Support/AdminPatientSearchRateLimiter.php:16-18). API returns 429 "Please wait a moment before searching again." (controller:55,71,106).

## 8. Parity gaps (LIST and DETAIL, prioritised)
P0 functional:
1. Add-patient: no password/confirm, no generate button, no guardian block, no practice-setting checkboxes (React hard-codes clinic=true, Patients.tsx:88-89), no direct "+ Create patient" path, no "Search again" footer, no "None of these — create new patient" radio label (React uses "Create a new patient"), therapist list only after 2 typed chars (patients.ts:146) vs full active list in Filament, phone is plain Input (Patients.tsx:359) not country input, gender preselected 'male' (Patients.tsx:71) vs empty required in Filament.
2. Duplicate phone on create: Filament blocks with two messages; React relies on server, which has no check (UNVERIFIED: likely 500).
3. Activation: React sends stored phone (PatientDetail.tsx:82); no phone field, no guardian-phone sync flow, button hidden when phone empty (patients.ts:221), success toast without body (patients.ts:223), already-activated message differs.
4. Guardian relationship: Filament free text vs API list. React uses select (PatientDetail.tsx:171-175).
5. Unlink: Filament blocked dialog + reasons; React toast only. Title "Unlink patient?" vs "Unlink from therapist"; button "Unlink" vs "Unlink from therapist"; body missing preservation sentence and relationship-count note.
6. Hard delete: title "Permanently delete patient?" vs "Permanently delete patient account"; body "Delete {name} and the records listed below." vs Filament entire-account sentence; no "This will permanently delete, across N therapist relationships:" header; no empty-state line "No clinical records…"; guardian checkbox text differs and guardian-of-others sentence missing (Patients.tsx:308-316); button "Delete account" vs "Permanently delete"; success title "Patient deleted" vs "Patient permanently deleted" (patients.ts:204 key patient_deleted), no body.
7. Filters: no Apply; React auto-applies (Patients.tsx:221-246); no visible labels for search/therapist (Filament "Search patients", "Therapist").
8. Search/filter 429: React silent (list keeps previous data); Filament toast "Too many searches".
9. Pagination: React cursor prev/next (Patients.tsx:263, mode cursor) vs numbered.
10. Empty state: React description "Add a patient to get started." when unfiltered; Filament always "Try adjusting your search or filters." Title "No patients found" (no period).
11. Stat meta lines absent.
12. Whole-row click absent (Patients.tsx has no onRowClick).
13. Therapist link opens same tab (PanelLink) vs new tab.
14. Mobile card: React meta "therapist · case_status" vs Filament therapist/type/email/phone; Filament mobile has no Edit.
15. Contact: "· Guardian" (React) vs separate "Guardian" label (Filament).
16. Detail header: React title includes middle name (PatientHeaderResource.fullName); Filament title first+last. React header lacks discipline subtitle.
17. Detail: Account card missing (Account type, Portal access badge, Created by, Created on, Last login in right column). Password row missing in read-only DL.
18. Detail: therapist card shows one therapist; no "Dr." prefix, no plan name, no File no / First visit per relationship; "+N more" anchor lands on single card.
19. Detail: "View in therapist panel" header button absent.
20. Detail: Age "36 yrs" (PatientHeaderResource.php:53) vs "36 years".
21. Dates: React 'M j, Y' (DisplayDate.php:10) vs Filament 'M d, Y' (e.g., "Jan 05, 2026" vs "Jan 5, 2026").
22. Active toggle label: Filament static "Account active" with toggle; React label flips "Account disabled".
23. Identity form: nationality free text (PatientDetail.tsx:235) vs preset select; address single-line Input (246) vs textarea; order differs (email/phone/address in separate Contact section); Save label "Save changes" vs "Save"; no password status "Set · hidden"/"Not set" or placeholders/note.
24. Guardian card: no guardian email shown; Filament shows "Linked guardian" card only when guardians exist; React shows "—" card.
25. Guardian edit modal: subtitle and notes missing; Save label "Save changes" vs "Save"; relationship select vs free text (see 4).
26. Remove guardian confirm: body "Remove this guardian relationship?" vs "This guardian will lose portal access to this patient. Clinical records are not affected."; button "Remove" vs "Remove guardian".
27. Activation success toast body missing; "Last sent" meta missing; rate-limit text missing.

## 9. Readability (React)
- Patients.tsx (405 lines) mixes list and AddPatientModal state machine (lookup state in form fields, AddPatientFields:49-61). English literals in AddPatientModal (submitLabel/busyLabel 334-335; "Search", "Link patient", "Create patient", "Searching…", "Saving…").
- PatientDetail.tsx IdentityForm resets fields when row identity changes (lines 210-216): an in-progress edit is wiped if the detail refetches with changed data (UNVERIFIED in practice).
- knownRelationship/relationshipOptions helper (198-208) is clear.

## 10. Dead items summary (main)
- Patients.php:73,176,331-342 therapistSuggestions (computed, unused); :238-246 coming-soon toggles (unused).
- AdminPatientService::count + TOTAL_COUNT_CACHE_KEY (no caller).
- add-patient-modal.blade.php 'toomany' branches (unreachable).
- PatientDetail.php:169-181 disable/enable/confirmDisable (unused); :95 editNationalityOther (unused display).
- ManagesPatientPortalActivation.php: resendActivationLinkFromMenu (83-144), getPortalActivationCompleteProperty (180-189) (no caller).
- BaseNotificationsPage nextPage/prevPage (97-105), getActivityStatMetaProperty (157-163); notifications-stats.blade.php; notifications-toolbar.blade.php.

## 11. UNVERIFIED / caveats
- No runtime execution; no tests run.
- React duplicate-phone create result (likely 500): UNVERIFIED.
- Activation silent no-op: AccountActivationService::sendPatientActivation returns void early when already completed or when WhatsApp reminders are disabled (MAIN/app/Domains/PatientPortal/Services/AccountActivationService.php:302-308 in the copy read; branch copy at BR same path not re-checked), while PatientPortalService::sendActivationLink returns true regardless (BR PatientPortalService.php:352-358): UI shows "Activation link sent" even when nothing was sent. Both panels. Code-read only.
- Nationality free text acceptance by NationalityHelper::validationRule: UNVERIFIED.
- Fallback DOB '1990-01-01' on link path: effect UNVERIFIED.
- PhoneDisplayFormatter vs @phoneDisplay equivalence: UNVERIFIED.
- Filament Patients page therapist-search and debug logger: not analysed beyond the page.
- Main AdminPatientService::updateIdentity audit and transaction behaviour is from code read only.
- Branch copy of PatientPortalService was not diffed line-by-line against main.