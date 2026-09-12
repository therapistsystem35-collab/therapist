# Phase 7 — Authorize sweep notes

**Date:** 2026-09-12  
**Plan:** `[01] phased-domain-structure-plan.md` Phase 7

## Fixed in this phase (High)

| Area | Methods | Authorize |
|------|---------|-----------|
| Physio booking | `ManagesPatientAppointmentBooking::saveBooking` | `create` AppointmentSchedule |
| Case detail Injury fields | `saveCaseNotes`, `saveCaseActivities`, `saveCaseDischargeSummary`, `savePainMap` | `update` Injury |
| Session payment | `CaseSessionPanel::saveSessionPayment` | `update` WorkoutSession + `create` Transaction |
| Physio Settings | `setDefaultLocation`, `savePreviewLocationDetails`, reminder saves | `update` location / profile |
| Income Statement | `persistDisplayCurrency` | `update` TherapistProfile |
| Admin Therapists list | `submitNewTherapist`, `updateTherapist`, `setTherapistActive`, `confirmDeleteTherapist` | create/update/delete TherapistProfile |
| Admin TherapistDetails | `setTherapistActive`, `saveStorageQuota` | `update` TherapistProfile |

`TherapistProfilePolicy` gained Admin `create` / `delete`.

## Ticketed / deferred (rationale)

| Gap | Why deferred |
|-----|----------------|
| Admin `Patients` / `PatientDetail` writes | `PatientPolicy` is Physio-only today; Admin allow must be an explicit Policy design change (separate PR) |
| Patient portal `Profile` mutations | Ownership via `abort_unless`; PatientPolicy Physio-scoped — same Policy redesign |
| Remaining Medium UI-only paths | Covered by Locked IDs / service ownership; sweep again in Phase 8 if needed |

## Architecture Pest

`tests/Unit/Architecture/DomainStructureGuardTest.php`:

- no `DTOs/` folders
- no `*Request.php` under Domains `Requests/` / `Validation/`
- every domain with `Models/` has `Policies/`
