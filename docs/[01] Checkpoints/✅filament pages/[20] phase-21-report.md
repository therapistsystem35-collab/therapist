# Phase 21 Report — Absorb Appointment Booking Concern

**Date:** 2026-09-13  
**Reference:** `docs/[01] Checkpoints/filament pages/[01] phased-fat-pages-plan.md` (§ Phase 21)

---

## 1. Executive Summary

Phase 21 absorbed `ManagesAppointmentBooking` into the Appointment booking Modal package and detached the Phase 10 Pest dual-host from the Appointments page.

Prior to this phase:
- Concern lived at `app/Filament/Physio/Concerns/ManagesAppointmentBooking.php` (**792 LOC**)
- Runtime host was already `AppointmentBookingModal` (54 LOC shell)
- `Appointments` page still `use`d the Concern for Pest BC + two display helpers
- Blade used `@if(app()->runningUnitTests())` to include the form modal on the parent

Through Phase 21:
- Concern moved to `app/Filament/Physio/Livewire/Concerns/ManagesAppointmentBooking.php` (**765 LOC**, modal-only; dual-host guards removed)
- Old `app/Filament/Physio/Concerns/ManagesAppointmentBooking.php` **deleted**
- Pest booking cases migrated onto `AppointmentBookingModalTest.php`
- Page keeps calendar, filters, stats, drag/resize, detail, and `#[On('appointment-saved')]`
- Domain patient resolve already via `ResolveAppointmentPatientSelectionAction` (Phase 3) — **zero** `Patient::query()` / visit-number queries in the Concern

---

## 2. Component Architecture & Event Contract

### Structural Split

| Artifact | Responsibility | LOC (approx.) |
|---|---|---|
| `Pages/Appointments.php` | Calendar, filters, stats, drag/resize, detail, display-name helpers, `defaultTherapistLocationId` for Alpine drafts | 650 |
| `Livewire/Concerns/ManagesAppointmentBooking.php` | Form field state, picker, create/update mutations | 765 |
| `Livewire/AppointmentBookingModal.php` | Thin island + event handlers | 54 |

### Event Communication Contract

```
[Calendar Alpine / page]
       │
       ▼
  dispatch 'open-appointment-booking' | 'open-appointment-edit'
       │
       ▼
[AppointmentBookingModal #[On]] → openSlideover* / openEdit
       │
       ▼
  CreateAppointmentAction / AppointmentService / ResolveAppointmentPatientSelectionAction
       │
       ▼
  dispatch 'appointment-saved' + 'appointments-updated' + forgetCache
       │
       ▼
[Page #[On('appointment-saved')]] → invalidateCache()
```

### Blade

`resources/views/filament/physio/pages/appointments.blade.php` always mounts:

```blade
@livewire(\App\Filament\Physio\Livewire\AppointmentBookingModal::class, key('appointment-booking-modal'))
```

Pest `runningUnitTests()` bridge removed.

### Left alone

- `ManagesPatientAppointmentBooking` (patient-profile booking path)
- FullCalendar drag/resize on the Page

---

## 3. Test Verification

| Suite | Result |
|---|---|
| `AppointmentBookingModalTest.php` (standalone + migrated booking flows) | passed |
| `AppointmentsPageTest.php` (calendar / filters / stats / drag / detail) | passed |

**Total:** 182 passed (569 assertions) via `docker compose exec -T app ./vendor/bin/pest …`.

Deviations while migrating:
- Final `AppointmentService` mocks rewritten as integration asserts (service is `final`; Mockery cannot replace methods).
- Blade assert `patientPickerOptionsLocal` (page Alpine) → `appt-patient-picker` (modal markup).
- Cache-after-save “fresh count” test: modal forgets cache, then page mount reloads stats.

---

## 4. LOC Tracking Summary

| Metric | Pre-21 | Phase 21 Result | Net Δ |
|---|---|---|---|
| `Concerns/ManagesAppointmentBooking.php` (old path) | 792 | **deleted** | **−792** |
| `Livewire/Concerns/ManagesAppointmentBooking.php` | — | **765** | modal-owned |
| `AppointmentBookingModal.php` | 54 | **54** | 0 |
| `Appointments.php` | 608 | **650** | +42 (inlined display helpers + `defaultTherapistLocationId`) |

Exit criteria:
- [x] Concern absorbed into Modal package (old path deleted)
- [x] Create / reschedule / drag-reschedule smoke green
- [x] Zero business `Patient::query()` / visit-number queries in Concern
