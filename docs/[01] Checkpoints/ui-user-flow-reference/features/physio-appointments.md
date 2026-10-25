# Physio appointments

FullCalendar scheduling. Inline Livewire validation in `ManagesAppointmentBooking` (no dedicated `*Rules` class). Closed-case **not** enforced on calendar create (always `injuryId: null`). Subscription hard lock hides nav and denies `canAccess`.

### Feature: Appointments

#### Purpose

Browse calendar; book/edit; complete/miss/cancel/revert; delete; drag/resize reschedule.

#### Access and navigation

| Item | Value |
|---|---|
| Path | `/physio-dashboard/appointments` |
| Nav | Clinical · **Appointments** · sort 20 |
| Trait | `RequiresActiveTherapistSubscription` (+ booking modal) |
| Policy | owning physio `therapist_id` |

#### UI structure

Stats Today / Remaining / Missed. **Add Appointment**; patient search; Status/Location filters; Month|Week|Day; PDF export. FullCalendar; Pattern A booking modal; detail `dc-*` modal; delete confirm. Shell header hidden on this page.

#### User operations

##### Book

- Entry: **Add Appointment** or dateClick. Modal **New appointment**. Fields: Patient* (search ≥2 / walk-in `Use "{name}" as walk-in (no profile)`); Date*; Time*; Duration* 1–480; Location Clinic/Private; Type Initial/Follow-up/Re-assessment/Discharge; Notes max 5000.
- Buttons: **Cancel** | **Save appointment** / **Saving…**.
- Custom validation: clinic location required when reminders on — `Add a clinic location in Settings > Appointment before booking a clinic appointment.`; ambiguous name; walk-in max 150; private cannot have clinic location; `Duration must be between 1 and 480 minutes.`
- `CreateAppointmentAction` → `Appointment saved. {timezone caption}`. Auto-link toast when matched.

##### Edit

- Detail **Edit** → **Edit appointment** · **Save changes** → `AppointmentService::update` → `Appointment updated.` Patient reassignment allowed. Dead catch prepared for `Cannot edit a closed appointment.` (**Unverified** throw site).

##### Complete / Miss / Cancel / Scheduled

| Idle | Busy | Success |
|---|---|---|
| **✓ Complete** | Completing… | `Appointment completed.` |
| **Missed** | Updating… | `Appointment marked as no-show.` |
| **Cancel** | Cancelling… | `Appointment cancelled.` |
| **Scheduled** | Updating… | `Appointment set to scheduled.` (blocked if end past) |

Illegal transition: `Cannot transition appointment from {from} to {to}.`

##### Delete

- Confirm **Delete appointment** / **Deleting…** → `Appointment deleted.`

##### Drag / resize

- Drop → `rescheduleFromCalendar` → `Appointment rescheduled.`
- Resize → `resizeFromCalendar` → `Appointment updated.`
- Invalid date/time → toast + JS revert. Client does not lock by status (`eventAllow` always true).

##### Book from a patient record

- Profile / appointments chain chip **Book now** → `ManagesPatientAppointmentBooking::openBookingPanel()` → Pattern A **New appointment**, submit `saveBooking()`.
- Patient is the locked page patient (no walk-in / guest). Same field rules on `booking*` properties. Defaults: today, 09:00, 45 min, Follow-up, Clinic.
- `authorize('create')` → `CreateAppointmentAction`. Success toast **Appointment booked successfully.**
- Detail actions on the chain (complete / miss / cancel / delete) reuse `ManagesAppointmentDetail` the same way as the calendar page.
- Route: `/physio-dashboard/patients/appointments?patient_id={EncryptedId}` (`PatientAppointmentsChain`).

##### Filters / export

- Status All/Scheduled/Completed/Cancelled/Missed; Location All/Clinic/Private; patient search; PDF day/week/month export titles (`filament.physio.exports.appointments.day|week|month`).

#### States

Statuses scheduled/completed/cancelled/missed (no terminal). Types initial/followup/reassessment/discharge. Defaults: today, 9:00 AM, 45 min, Follow-up, Clinic.

#### Related features

Patient appointments chain; Settings practice locations; reminders; My Income (session fees are separate from appointment status); auto-close job.

#### Code references

- `Appointments.php`, `ManagesAppointmentDetail`, `AppointmentBookingModal`, `ManagesAppointmentBooking`, `ManagesPatientAppointmentBooking`, `PatientAppointmentsChain`
- `AppointmentService`, `CreateAppointmentAction`, `AppointmentFieldGuard`, `AppointmentPolicy`
- Views: `appointments.blade.php`, booking/detail modals; `appointments-calendar.js`
