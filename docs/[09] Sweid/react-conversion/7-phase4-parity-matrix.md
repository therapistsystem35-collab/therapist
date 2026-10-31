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
| Therapists list + create | `TherapistsListPage` | list/store | **Partial** | Detail/edit/delete Filament |
| Patients list + create | `AdminPatientsListPage` | list/store | **Partial** | Detail/unlink Filament |
| Analytics + CSV | `AdminAnalyticsPage` | analytics + export | **React** | |
| Notifications | `NotificationsPage` | `/api/notifications` | **React** | Broadcast still Filament |
| Settings (profile slice) | `AdminSettingsPage` | `/api/me/profile` | **Partial** | Platform toggles / backup Filament |
| Therapist details | — | — | **Filament** | Post–cutover batch |
| Patient detail | — | — | **Filament** | |
| Admins / Exercises / Templates / Plans / Billing / Expenses / Whish / Leads / Contacts / Storage / AI / Activity / Errors / Seeds / Blog | — | — | **Filament** | Out of A–I cutover set |

---

## Physio (`/physio-dashboard` → `/app/physio/…`)

| Filament surface | React owner | API | Status | Notes |
|------------------|-------------|-----|--------|-------|
| Dashboard | `PhysioHomePage` | home | **React** | |
| Patients list + create | `PatientsListPage` | patients | **Partial** | Pin / link-existing Filament |
| Patient cases list/create | `PatientCasesPage` | cases | **React** | |
| Case workspace | `CaseOverviewPage` | case/sessions/docs/payments/templates | **React** | AI brief / subjective Filament |
| Session workspace | `SessionWorkspacePage` | notes/exercises/templates/fill | **React** | |
| Medical history | `MedicalHistoryPage` | medical-history CRUD | **React** | |
| Pain map | modal on case | pain-map GET/PUT | **React** | |
| SurveyJS fill | `SurveyFillModal` | form-entries | **React** | Template designer Filament |
| Appointments calendar | `AppointmentsPage` | calendar + writes | **React** | |
| Patient appointments chain | `PatientAppointmentsPage` | patient appointments | **React** | |
| Analytics | `AnalyticsPage` | analytics + exports | **React** | |
| Income statement | `IncomeStatementPage` | income + PDF | **Partial** | Category CRUD Filament |
| Subscription status | `PhysioSubscriptionPage` | subscription status | **Partial** | Billing history Filament |
| Settings (profile/tz/currency) | `PhysioSettingsPage` | practice + me | **Partial** | Security/2FA/reminders/locations/categories Filament |
| Notifications | `NotificationsPage` | notifications | **React** | |
| Exercises library | — | `/physio-api/exercises` (legacy) | **Filament** | Later batch |
| Templates designer | — | — | **Filament** | |
| Patient profile page | — | — | **Filament** | Profile fields via case modals partially |
| Subjective intake | — | — | **Filament** | |

---

## Patient (`/patient-dashboard` → `/app/patient/…`)

| Filament surface | React owner | API | Status | Notes |
|------------------|-------------|-----|--------|-------|
| Home / reports access | `PatientHomePage` | home + reports-access | **React** | PDF downloads stay export GETs |
| Therapist detail | `PatientTherapistPage` | therapist show | **React** | |
| Case detail + exercises | `PatientCasePage` | case + session exercises | **React** | |
| Notifications | `NotificationsPage` | notifications | **React** | |
| Settings / profile | `PatientSettingsPage` | me profile | **Partial** | Guardian transfer / reminders Filament |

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
