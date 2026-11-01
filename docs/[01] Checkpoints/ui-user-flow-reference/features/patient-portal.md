# Patient portal

Panel `/patient-dashboard`. Ownership: `patients.user_id === viewer` or active guardian. Path params EncryptedId. Reports access must be **Approved** for therapist/case pages.

### Feature: Patient home

#### Purpose

Care team cards; approve/decline therapist reports access; open therapist treatment.

#### Access and navigation

| Item | Value |
|---|---|
| Path | `/patient-dashboard/` |
| Nav | **Home** (mobile label **Treatment**) |
| Class | `Reports` |

#### UI structure

Header **Your treatment**. Stats Therapists / With active care / Files. Section **Your care team**. Guardian banner. Approve/Decline have **no** confirm modal (Pattern A departure).

#### User operations

##### Approve / Decline reports access

- Buttons **Approve** · **Decline**; expired → disabled **Expired**. Countdown from `pending_since` + **7 days**.
- `authorize('updateReportsAccess')` → service approve/decline. Toasts **Reports access approved** / **Reports access declined** (decline body: Reports from this therapist will not appear…).
- Auto-decline job every 30 min. Mount may promote `not_applicable` → `pending`.
- Approved CTAs: **View treatment** / **View past record** → TherapistDetail EncryptedId.
- Care-team notice **Got it** dismiss.

#### States

Tags: Access approved / Pending approval / Waiting for therapist / Access declined. Empty **No reports yet** / card **No records yet**.

#### Related features

Therapist detail; Profile; activation.

#### Code references

- `Reports.php`, `PatientPortalService`, `AutoDeclineStalePendingReportsAccessAction`

---

### Feature: Patient therapist detail

#### Purpose

Treatment cases for one approved therapist relationship.

#### Access and navigation

| Item | Value |
|---|---|
| Path | `/patient-dashboard/therapist/{encryptedPatientId}` |
| Nav | Hidden (Home stays active) |
| Gate | Own + `reports_access_status === Approved` else 403 |

#### UI structure

Header; Active/Inactive; **Contact therapist**; **Active treatment** / **Past treatment**; CTA **View sessions & progress**. Back **← Back to your treatment**.

#### User operations

##### Open case

- **View sessions & progress** → CaseDetail EncryptedId injury. Empty **No cases yet**. No FormRequest validation.

#### States

Access approved badge.

#### Related features

Case detail; Home.

#### Code references

- `TherapistDetail.php`, `PatientPortalRepository`

---

### Feature: Patient case detail

#### Purpose

Sessions, pain progression, PDFs, exercise modal for an approved case.

#### Access and navigation

| Item | Value |
|---|---|
| Path | `/patient-dashboard/case/{encryptedInjuryId}` |
| Caps | Max 100 newest sessions |

#### UI structure

Summary; **Pain progression**; **Download case report** (closed only); session table Date/Duration/Exercises/Payment/Actions; **Paid**/**Not paid**; **View report** / **Download PDF** / **Exercises**.

#### User operations

##### Download / view reports

- Session: EncryptedId → `filament.patient.report.session.view` / `exports.session`.
- Case PDF: EncryptedId injury → `filament.patient.exports.case` (UI closed-only; server requires `status === closed`).
- Inline case view route exists; not linked from Blade (**documented unused link**).
- Exercise docs via temporary patient URL.

#### States

Session exercises modal open/close.

#### Related features

PDF throttle routes; Home.

#### Code references

- `CaseDetail.php`, Patient panel export/view routes

---

### Feature: Patient profile

#### Purpose

Identity, password, reminders, guardian phone transfer, theme.

#### Access and navigation

| Item | Value |
|---|---|
| Path | `/patient-dashboard/profile` |
| Nav | **Profile** |

#### UI structure

Full-page `wire:submit` forms (not Pattern A modals). Identity selector for guardian. `PatientThemeSelector` island.

#### User operations

##### Save identity / password / reminders / transfer

- Identity: `UpdatePhysioPatientProfileRules` / `UpdateSharedPatientIdentityAction` — PersonName; DOB required before today after 1900-01-01; gender male|female; phone required/optional if guardian; email unique; nationality; blood; address max 500. **Save changes**.
- Password (own only): `Password::min(8)` + current match → **Update password**.
- Reminders: `SetPatientAppointmentRemindersAction`.
- Guardian transfer: phone `/^\+961[0-9]{6,10}$/` → modal **Transfer portal login?** / **Confirm transfer** → **Access transferred**.

#### States

Whose profile selector; optional phone when guardian.

#### Related features

Home; authentication.

#### Code references

- `Profile.php`, identity/password Actions, `TransferGuardianPortalAccessAction`

---

### Feature: Patient notifications

#### Purpose

Patient inbox (shared page). No broadcast header.

#### Access and navigation

| Item | Value |
|---|---|
| Path | `/patient-dashboard/notifications` |
| Nav | **Notifications** |

#### UI structure

Same Pattern E inbox as other panels; subtitle **Your notifications and activity updates.**

#### User operations

##### Inbox

- Mark read / mark all / bulk delete / detail. Scoped to auth user.

#### States

Search ignored under 2 characters.

#### Related features

Shared BaseNotificationsPage.

#### Code references

- `Patient/Pages/Notifications.php`

---

### Feature: Patient PDF routes

#### Purpose

Authenticated PDF view/download endpoints throttled `pdf-exports` **10/min/user**.

#### Access and navigation

Registered on Patient panel provider under `/patient-dashboard`. Names `filament.patient.*`.

#### UI structure

Not Filament pages — HTTP routes. EncryptedId path params.

#### User operations

##### View / download

| Path pattern | Purpose |
|---|---|
| `/view/case/{injuryId}` | Case report HTML view |
| `/view/session/{sessionId}` | Session report view |
| `/exports/case/{injuryId}` | Case PDF download (closed) |
| `/exports/session/{sessionId}` | Session PDF download |

Handlers use portal services + ownership/Approved checks. Exact controller class names beyond provider closures **Unverified** if thin wrappers exist.

#### States

Throttle 429 when exceeded.

#### Related features

Case detail buttons.

#### Code references

- `PatientPanelProvider` route registrations
- `PatientReportViewService` / export Actions as wired
