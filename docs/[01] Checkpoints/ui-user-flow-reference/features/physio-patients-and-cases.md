# Physio patients and cases

Clinical caseload under `/physio-dashboard`. Query params `patient_id` / `case_id` / `session_id` use `EncryptedId` (decode ≠ authorization). Closed cases: `GuardsClosedPhysioCase` / `CaseMutationGuard` — default message “This case is closed. Reopen the case to make changes.” `RequiresActiveTherapistSubscription` is on Dashboard + Patients list only; nested patient pages do not use that trait (hard-lock deep-link behavior **Unverified**).

### Feature: Physio dashboard

#### Purpose

Home: greeting, today’s schedule preview, pending follow-ups, metrics, quick links, recent patients.

#### Access and navigation

| Item | Value |
|---|---|
| Path | `/physio-dashboard` |
| Nav | Clinical · **Dashboard** · sort 10 |
| Trait | `RequiresActiveTherapistSubscription` |
| Authz | `viewAny` Patient |

#### UI structure

Hero greeting; panels Today's schedule, Pending follow-ups, Key metrics, Quick actions, Recent patients.

#### User operations

##### Navigate only

- Links: **View all**, **View case**, **View**, **Add patient**, **Schedule appointment**, **Notifications**, **Add your first patient**. No forms/mutations.
- Processing: `GetTherapistAppointmentStatsAction`, patient list/metrics repos.

#### States

Empty schedule/follow-ups/patients; “Next appointment today” / “No upcoming…”.

#### Related features

Patients list, Appointments, Profile, Case detail.

#### Code references

- `app/Filament/Physio/Pages/Dashboard.php`
- `resources/views/filament/physio/pages/dashboard.blade.php`

---

### Feature: Patients list

#### Purpose

Therapist caseload: cursor list, filters, pin/reorder, add patient.

#### Access and navigation

| Item | Value |
|---|---|
| Path | `/physio-dashboard/patients` |
| Nav | Clinical · **Patients** · sort 15 |
| Trait | `RequiresActiveTherapistSubscription` |
| Params | Filters `q`, `case`, `account`, `practice`; pins use EncryptedId |

#### UI structure

Deferred filters (**Apply** / **Clear**). Search applies at 2+ chars. Cursor Prev/Next (20). Nested Pattern A `PhysioPatientModal`.

#### User operations

##### Filter / pin

- **Apply** / **Clear**; pin **Pin patient** / **Unpin patient** (max 10 → “Maximum 10 pinned patients”); reorder via Actions `PinPatientAction` / `UnpinPatientAction` / `ReorderPinnedPatientsAction`.

##### Add patient

- Buttons: **Add patient** · **Search** · **Add** · **None of these — create new patient** · **+ Create patient** / **Create new patient** · **← Search again**.
- **Processing:** `CreatePatientAction` (`ManagesAddPatientCreate`); link vs create authz.
- **Results:** redirect Profile `?patient_id={encrypted}`.
- Exact Rules class names on create path partially **Unverified** in this pass (Action confirmed).

#### States

Empty vs filtered empty; caseload/open/closed stats.

#### Related features

Patient profile.

#### Code references

- `PatientsList.php`, `ManagesAddPatient*`, `add-patient-modal.blade.php`

---

### Feature: Patient profile

#### Purpose

Patient hub: folders, cases, schedule, export, reminders, activation, unlink.

#### Access and navigation

| Item | Value |
|---|---|
| Path | `/physio-dashboard/patients/profile?patient_id=` EncryptedId |
| Nav | Hidden |
| Authz | ownership + `view` |

#### UI structure

Breadcrumbs, header, overflow menu, folder cards (Subjective / Health Profile), `#section-cases`. Pattern A modals for case/reminders/activation/unlink/booking/export.

#### User operations

##### Cases / schedule / reminders / activation / unlink

- **New case** → `CreateCaseAction` + `StoreCaseRules`; edit `UpdateCaseRules` / `InjuryService::updateCase`. Closed edit blocked with closed-case message.
- **Turn off/on appointment reminders** → `SetPatientAppointmentRemindersAction`.
- **Send/Resend activation link** → `ManagesPatientPortalActivation`.
- **Remove from list** type `DELETE` → `UnlinkPatientFromTherapistAction`; blocked modal if clinical data or claimed portal (no hard delete).
- **Schedule** / **Save appointment**; **Export record**; **Appointment chain**.

#### States

Reminders off badge; reminders locked by patient/guardian; unlink blocked reasons.

#### Related features

Subjective, Medical history, Case detail, Appointments.

#### Code references

- `PatientProfile.php`, `ManagesPatientCasesList`, profile Blade

---

### Feature: Subjective info

#### Purpose

Patient intake Overview + Clinical tabs (identity, insurance, social, referral, activities, notes).

#### Access and navigation

| Item | Value |
|---|---|
| Path | `patients/subjective-info?patient_id=` |
| Nav | Hidden |

#### UI structure

Tabs; Livewire `SubjectiveOverviewSection` / `SubjectiveClinicalIntakeSection` (clinical B1 lazy). Pattern A save shells + guardian handoff confirm (exact idle label **Unverified**).

#### User operations

##### Save sections

- **Save changes** via `UpdatePhysioPatientProfileRules` section bags + `UpdatePatientProfileDetailsAction` / `SavePatientPortalIdentityWithHandoffAction`.
- Toasts: “Patient info saved…”, “Clinical intake saved…”, “Referral & diagnosis saved.”, “Activities saved.”, “Clinical note saved.”
- Not closed-case guarded (patient-level).

#### States

`loadedTabs` overview/clinical; portal field locks.

#### Related features

Profile folders.

#### Code references

- `PatientSubjectiveInfo.php`, `ManagesSubjectiveOverview|ClinicalIntake`

---

### Feature: Cases

#### Purpose

Create/list/edit cases on Profile; case detail is the clinical workspace. Legacy `patients/cases` redirects to Profile `#section-cases`.

#### Access and navigation

| Item | Value |
|---|---|
| Detail | `patients/case?patient_id=&case_id=` (+ optional `session_id`, `action=assign`) |
| Nav | Hidden |

#### UI structure

Profile cases list; detail: header actions, case info, assessment, pain map, sessions carousel, documents, case brief.

#### User operations

##### Create / edit / close / reopen / delete

- List: **New case** / **Save changes** — `StoreCaseRules` / `UpdateCaseRules` → `CreateCaseAction` / `InjuryService::updateCase`.
- Detail: **Close Case** (end date required, on/after injury date) / **Reopen Case** / **Delete Case** (type DELETE → `DeleteCaseAction`).
- Field edits **Save changes** / **Save summary**; **Add session**, **Upload doc**, **Case brief**, **Export case**.
- Closed: mutations denied; banner **Reopen Case**.

#### States

Statuses active/on_hold/closed; `autoOpenAssign`.

#### Related features

Sessions, payment, pain map, templates, brief, documents.

#### Code references

- `PatientCaseDetail.php`, `ManagesPatientCasesList`, `ManagesPatientCaseFieldModals`

---

### Feature: Sessions

#### Purpose

Log/select/edit/delete treatment sessions on a case. Legacy session URL redirects into case + selection.

#### Access and navigation

| Item | Value |
|---|---|
| Host | Case detail + `CaseSessionPanel` Livewire |
| Legacy | `patients/session` → redirect |

#### UI structure

Log modal; session panel (cache max 1). Exercises/treatment/payment child modals.

#### User operations

##### Add / edit / delete session

- **Add session** → “Log Session” · **Save session**; **Edit Session** · **Save changes**; **Delete Session** (type DELETE).
- Validation: `SessionFormRules` (`sessionDateRules`, `sharedSessionFieldRules`).
- Processing: `SessionService` create/update/delete (no dedicated CreateSessionAction in Filament path).
- Closed: `assertCaseOpenForMutation('Cannot add sessions…')`.
- Toasts: “Session added/updated/deleted successfully.”
- Also: **Add Payment**; **Add exercise** / **Save** / **Remove**; **Save treatment**.

#### States

Unpaid/paid badge; empty “No sessions yet”.

#### Related features

Session payment; assigned templates; pain chart.

#### Code references

- `CaseSessionPanel.php`, session modals, `SessionFormRules`, `SessionService`

---

### Feature: Session payment

#### Purpose

Record USD session-fee transaction for the visit date.

#### Access and navigation

| Item | Value |
|---|---|
| Host | `SessionPaymentModal` from session panel |

#### UI structure

Pattern A “Add Payment” / “Log a session fee…”.

#### User operations

##### Save payment

- Toolbar **Add Payment** → **Save payment**.
- Validation (inline, not `*Rules`): `amount` required/numeric/min:0.01; `transactionDate` required|date.
- `RecordSessionPaymentAction` → “Payment recorded successfully.” Closed-case guarded before open/save.

#### States

Paid: $X (N payments) vs “Not paid yet”; default date = session date.

#### Related features

My Income; patient portal paid flag.

#### Code references

- `SessionPaymentModal.php`, `RecordsSessionPayment.php`

---

### Feature: Pain map

#### Purpose

Mark body-chart pain points on the case; persist replace-set.

#### Access and navigation

On `PatientCaseDetail` only (Pattern A modal; body B1 deferred).

#### UI structure

Thumbnail “Pain map” / “Not yet assessed”; editor Undo / Clear all / Save.

#### User operations

##### Save pain map

- Open editor → canvas `addPoint` → **Save** (busy “Saving…”).
- `SavePainMapAction` → “Pain map saved.” Closed: `assertCaseOpenForMutation('Cannot modify the pain map…')`.
- Point validation inside Action/service (**Unverified** beyond `PainMapCannotBeSavedException`).

#### States

Point count; deferred body mount.

#### Related features

Case Info column.

#### Code references

- `PatientCaseDetail` pain methods, `SavePainMapAction`, `pain-map-modal.blade.php`

---

### Feature: Assigned templates

#### Purpose

Assign/fill/view/remove FormEntry templates for case and/or session.

#### Access and navigation

Case trait on detail; session Livewire `SessionAssignedTemplates`. Optional `?action=assign`.

#### UI structure

“Assessment templates”; assign/remove/fill Pattern A modals.

#### User operations

##### Assign / fill / remove

- **Assign template** · **Assign**; row **Fill** / **View** / **Delete**; confirm **Remove template**.
- `FormEntryService::assignToCase|assignToSession|deleteResponse`. Fill via `ManagesTemplateFillModal` / answer queue (**Unverified** exact Rules class names).
- Toasts: “Template assigned.” / “Assignment removed.” Closed-case guarded on assign/remove/open.

#### States

Not yet filled / Filled; physical exam completion gate for diagnosis hint.

#### Related features

Physio templates designer; case brief.

#### Code references

- `ManagesAssignedTemplates`, `ManagesTemplateFillModal`, `SessionAssignedTemplates.php`

---

### Feature: Case brief

#### Purpose

AI case agent brief — queue generate, EN/AR sections, diff, history.

#### Access and navigation

Button **Case brief** when `canUseCaseBrief`. Livewire `CaseAgentBriefSheet`. Domain `app/Core/AgenticAi`.

#### UI structure

Sheet tabs brief/diff/history; Pattern A history remove.

#### User operations

##### Generate / history

- Idle **Start** / **Regenerate** / **Try again** → `QueueCaseAgentBriefAction`. Closed: “This case is closed.”
- History **Remove from history**. Limit/not-enabled errors from usage repository / exceptions.
- Compare: `CompareCaseAgentBriefAction`.

#### States

idle/pending/ready/failed; `atLimit` → history tab.

#### Related features

Admin AI brief limits / AI usage.

#### Code references

- `CaseAgentBriefSheet.php`, `Core/AgenticAi/*`

---

### Feature: Documents

#### Purpose

Upload/download/delete injury (case) files.

#### Access and navigation

Case section + `PatientCaseDocuments` (`patients/case-documents`); `?action=upload` auto-open if open.

#### UI structure

List + Pattern A upload; empty “No documents yet”.

#### User operations

##### Upload / delete

- **Upload doc** → file required, mimes pdf/jpg/jpeg/png/webp, max **20480** KB (inline Livewire, not `*Rules`) → `UploadInjuryDocumentFileAction` → “Document uploaded successfully.”
- Delete confirm → `DeleteInjuryDocumentAction`. Closed-case guarded.

#### States

`showDocumentUpload`, `autoOpenUpload`.

#### Related features

Patient-level documents under Medical history (different Actions).

#### Code references

- `ManagesCaseDocuments.php`, `PatientCaseDocuments.php`

---

### Feature: Medical history

#### Purpose

Health Profile: chronic, allergies, rehab, surgical, meds, patient documents, sleep pattern. Patient-level (not closed-case guarded).

#### Access and navigation

| Item | Value |
|---|---|
| Path | `patients/medical-history?patient_id=` |
| Note | Page still has public Eloquent `$patient` (exception to Locked-ID pattern) |

#### UI structure

Tabs Chronic / Allergies / Rehabilitation / Surgical / Chronic medication / Documents; B1 Livewire islands.

#### User operations

##### Tab CRUD / documents / sleep

- **Save** / **Delete** / **Cancel** via `StoreMedicalHistoryRecordRules` / `UpdateMedicalHistoryRecordRules` + `MedicalHistoryService`.
- Documents: `PatientDocumentRecordRules` + Upload/Update/Delete PatientDocument Actions.
- Sleep: `PatientSleepPatternRules` → `PatientService::updateSleepPattern` → “Sleep pattern saved.”

#### States

`loadedTabs` / counts; empty per tab.

#### Related features

Profile folder; case documents separate.

#### Code references

- `PatientMedicalHistory.php`, MH section Livewire, `folders/medical-history.blade.php`
