# Phase 4 — Panel parity matrix (Admin / Physio / Patient)

**Date:** 2026-10-31  
**Cutover scope:** panels only. Public marketing stays Blade (Batch **J**).  
**Companion:** [3-conversion-steps-outline.md](./3-conversion-steps-outline.md) Phase 4 · [5-phase1-frontend-inventory.md](./5-phase1-frontend-inventory.md).

### Legend

| Status | Meaning |
|--------|---------|
| **React** | SPA route under `/app` + JSON API owner |
| **Filament** | Still production UI; deliberate stay until a later batch/cutover |
| **Partial** | React covers main path; deeper tabs/modals still Filament |
| **Drop** | Intentionally not in cutover set (document why) |

EncryptedId ≠ authorization. SPA controllers must `Gate::authorize` (or shared resolve concern) before Actions.

---

## Admin (`/admin-dashboard` → `/app/admin/…`)

| Filament surface | React owner | API | Status | Notes |
|------------------|-------------|-----|--------|-------|
| Dashboard | `AdminHomePage` | `GET /api/admin/home` | **React** | |
| Therapists list + create | `TherapistsListPage` | list/store | **React** | Detail linked |
| Patients list + create | `AdminPatientsListPage` | list/store | **React** | Detail linked |
| Analytics + CSV | `AdminAnalyticsPage` | analytics + export | **React** | |
| Notifications | `NotificationsPage` | `/api/notifications` | **React** | Broadcast via `AdminOpsPage` |
| Settings (profile + security) | `AdminSettingsPage` | me profile + password/2FA/devices | **React** | |
| Therapist details | `TherapistDetailPage` | `/api/admin/therapists/{id}` | **React** | Edit / status / delete |
| Patient detail | `PatientDetailPage` | `/api/admin/patients/{id}` | **React** | Edit / unlink / hard-delete |
| Platform settings / Admins / Plans / Expenses / Leads / Contacts / Storage / AI / Activity / Errors / Blog / Broadcast | `AdminOpsPage` | `/api/admin/ops/*` | **React** | Wave 3 list + key writes; Whish/seeds deeper CRUD may extend later |

---

## Physio (`/physio-dashboard` → `/app/physio/…`)

| Filament surface | React owner | API | Status | Notes |
|------------------|-------------|-----|--------|-------|
| Dashboard | `PhysioHomePage` | home | **React** | |
| Patients list + create | `PatientsListPage` | patients + pin/link | **React** | Pin / link-existing |
| Patient cases list/create | `PatientCasesPage` | cases | **React** | |
| Case workspace | `CaseOverviewPage` | case + AI brief | **React** | `CaseAgentBriefPanel` |
| Session workspace | `SessionWorkspacePage` | notes/exercises/templates/fill | **React** | |
| Medical history | `MedicalHistoryPage` | medical-history CRUD | **React** | |
| Pain map | modal on case | pain-map GET/PUT | **React** | |
| SurveyJS fill | `SurveyFillModal` | form-entries | **React** | Designer assets via templates page |
| Appointments calendar | `AppointmentsPage` | calendar + writes | **React** | |
| Patient appointments chain | `PatientAppointmentsPage` | patient appointments | **React** | |
| Analytics | `AnalyticsPage` | analytics + exports | **React** | |
| Income statement | `IncomeStatementPage` | income + categories | **React** | Category CRUD |
| Subscription status | `PhysioSubscriptionPage` | status + history | **React** | Billing history |
| Settings | `PhysioSettingsPage` | practice + locations + reminders + security | **React** | 2FA Fortify + devices + password |
| Notifications | `NotificationsPage` | notifications | **React** | |
| Exercises library | `ExercisesLibraryPage` | `/api/physio/exercises` | **React** | Pin/unpin |
| Templates designer | `TemplatesLibraryPage` | `/api/physio/templates` | **React** | List + SurveyJS ensure |
| Patient profile page | `PatientProfilePage` | `/api/physio/patients/{id}/profile` | **React** | |
| Subjective intake | `PatientProfilePage` | same profile PATCH | **React** | PMH / family / clinical fields |

---

## Patient (`/patient-dashboard` → `/app/patient/…`)

| Filament surface | React owner | API | Status | Notes |
|------------------|-------------|-----|--------|-------|
| Home / reports access | `PatientHomePage` | home + reports-access | **React** | PDF downloads stay export GETs |
| Therapist detail | `PatientTherapistPage` | therapist show | **React** | |
| Case detail + exercises | `PatientCasePage` | case + session exercises | **React** | |
| Notifications | `NotificationsPage` | notifications | **React** | |
| Settings / profile | `PatientSettingsPage` | portal + security | **React** | Guardian transfer / reminders / 2FA / devices |

---

## Hardening checklist (this pass)

1. ✅ Parity matrix (this file) — React vs Filament vs Partial for cutover set.
2. ✅ Explicit `Gate::authorize` on previously middleware-only SPA reads (admin analytics/home/plans, locations, subscription, pickers, export payloads, orphan form-entry context).
3. ✅ Architecture guard: `SpaApiAuthorizePresenceGuardTest`.
4. ✅ Perf pass (first slice): `AppointmentClock::practiceZone` request memo; drop unused `formEntries.template` on case list; bulk hidden-template ids in SPA picker; `listForPatient` appointments + session form-entries soft caps.
5. ✅ Big-bang route flip (gated): `SpaPanelCutover` + `RedirectFilamentPanelHomeToSpa` + subscription lockout allowlist for `/app/physio/subscription`. Enable with `SPA_PANEL_CUTOVER` (local default on). Staging smoke next; production stays off until green.
6. ✅ Phase 5 wipe: Filament/Livewire panels removed; SPA-only entry. Former Partial/Filament-only surfaces need new SPA batches (not Filament restore).

---

## Deliberate non-goals before flip

- Do **not** remove Filament panel providers yet.
- Do **not** block on Batch **J** public port.
- Do **not** treat **Partial** rows as blockers if Filament remains available for the leftover tabs until a dedicated batch.
