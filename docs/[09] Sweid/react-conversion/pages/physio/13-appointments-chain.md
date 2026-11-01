# F13 — Appointments chain

Live Filament page stays `patients/appointments`. React preview: `/next/physio-dashboard/patients/appointments?patient_id=`.

`GET /api/physio/patients/{patient}/appointments` returns the timeline, per-day counts, calendar seed, clinic locations, duration presets, and a detail object for each visit. `{patient}` and each appointment id are EncryptedIds. Another therapist is 403. Detail fields come from `AppointmentDetailPayload`.

`POST` the same path books through `CreateAppointmentAction`. Field names stay `bookingDate`, `bookingTimeHour`, `bookingTimeMinute`, `bookingTimePeriod`, `bookingDuration`, `bookingType`, `bookingLocationType`, `bookingTherapistLocationId`, and `bookingNotes`.

`DELETE .../appointments/{appointment}` removes that visit through `AppointmentService::delete` after the therapist and patient checks.

The page shows the month filter, legend, timeline, booking modal, detail overlay, and delete confirm. Day-session fees and the last-session row stay on the Filament detail overlay.

CSS: `patientDetails.css`, `appointments.css`, `patientAppointmentsChain.css`, `modal-overlay.css`, plus the PatientAppointmentsChain registry bundle.
