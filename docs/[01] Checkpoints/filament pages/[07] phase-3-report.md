# Phase 3 report — Appointments calendar / stats / visit number

**Date:** 2026-09-12  
**Status:** ✅ Complete  
**Plan:** `[01] phased-fat-pages-plan.md` Phase 3

---

## What changed

### Domain (new)

| Piece | Path |
|-------|------|
| Policy | `app/Domains/Appointments/Policies/AppointmentPolicy.php` |
| Stats Action | `app/Domains/Appointments/Actions/GetTherapistAppointmentStatsAction.php` |
| Stats DTO | `app/Domains/Appointments/DTO/TherapistAppointmentStatsData.php` |
| Calendar query | `app/Domains/Appointments/Services/AppointmentCalendarQueryService.php` |
| Calendar DTO | `app/Domains/Appointments/DTO/TherapistCalendarRangeQueryData.php` |
| Resolve Action | `app/Domains/Appointments/Actions/ResolveAppointmentPatientSelectionAction.php` |
| Resolve DTOs | `ResolveAppointmentPatientSelectionData` / `ResolvedAppointmentPatientSelection` |

### Repository

- `IAppointmentRepository::visitNumberFor`
- `IAppointmentRepository::visitNumbersFor` (batch ≡ single)

### Page / Concern thinned

`Appointments.php`:

- Stats → `GetTherapistAppointmentStatsAction` (same cache key strings + 30s TTL)
- Calendar range → `AppointmentCalendarQueryService` (Page still maps `extendedProps`)
- Patient selection → `ResolveAppointmentPatientSelectionAction`
- Visit number → repository
- `invalidateCache` → `GetTherapistAppointmentStatsAction::forgetCache`
- Authorize create/update before Action; rethrow `AuthorizationException`

`ManagesAppointmentDetail`:

- Visit number + `loadDetailContext` load via repository (no `AppointmentSchedule::query()`)
- Authorize update/delete before detail mutations

### Wiring

- `Gate::policy(AppointmentSchedule::class, AppointmentPolicy::class)` in `AppServiceProvider`

---

## Behaviour freeze

| Concern | Freeze |
|---------|--------|
| Cache keys | `appt_today_count`, `appt_remaining_week`, `appt_missed_week`, `appt_this_week_count`, legacy `appt_week_*` |
| FullCalendar | Exclusive end parsing + `extendedProps` keys unchanged |
| Legacy grid | `getMonthGrid` / week/day helpers retained |
| Guest auto-link | Exact owned full-name match; ambiguous → ValidationException on `newPatient` |
| Writes | Still `CreateAppointmentAction` / `RescheduleAppointmentAction` |

---

## Tests

| Suite | Result |
|-------|--------|
| `AppointmentRepositoryTest` (incl. visit batch) | ✅ |
| `GetTherapistAppointmentStatsActionTest` | ✅ |
| `ResolveAppointmentPatientSelectionActionTest` | ✅ |
| `AppointmentsPageTest` | ✅ 171 passed |

---

## Exit criteria

- [x] Zero Page/Concern `AppointmentSchedule::query()` for visit numbers
- [x] Stats/calendar via Application/Repository
- [x] `AppointmentPolicy` registered + used on write paths
- [x] Pest green

**Next:** Phase 4 — TherapistDetails
