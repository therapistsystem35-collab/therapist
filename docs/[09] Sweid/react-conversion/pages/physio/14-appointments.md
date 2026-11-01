# F14 — Appointments calendar

Live Filament page stays `appointments`. React preview: `/next/physio-dashboard/appointments`. `?date=Y-m-d` opens that day. `?booking_requests=1` opens the requests sheet.

`GET /api/physio/calendar` returns the FullCalendar feed from `AppointmentCalendarFeed` (the same feed the Filament page uses), plus stats, labels, practice-zone now, clinic locations, and duration presets. Appointment and request ids in the feed are EncryptedIds. Filters: `status`, `location`, `source`, `patient` (EncryptedId), `guest`.

`POST /api/physio/calendar/appointments` books through `CreateAppointmentAction`. Field names stay `newDate`, `newTimeHour`, `newTimeMinute`, `newTimePeriod`, `newDuration`, `newType`, `newLocationType`, `newTherapistLocationId`, `newNotes`, plus `selectedPatientId` or `newPatient`. A clinic capacity warning returns `{needs_confirm: true, capacity}` until `confirm_capacity` is true.

`POST .../appointments/{appointment}/move` reschedules or resizes through `AppointmentService::update`, with the same capacity warning. `DELETE` removes the visit.

`GET /api/physio/calendar/patients?q=` searches the therapist's patients and walk-in names.

`GET /api/physio/booking-requests` is 404 when booking is off. Otherwise it returns the sheet rows. Accept and reject call `AcceptBookingRequestAction` and `RejectBookingRequestAction`. `book_file` choice values carry an EncryptedId.

CSS: `appointments-fullcalendar.css`, `appointments.css`, `booking-requests.css`, plus the Appointments registry bundle.

Known gaps: the month and week agenda lists, the legend dialog body, and editing an existing visit in the booking modal stay on the Filament page. Drag, resize, create, detail, delete, and the requests sheet are on the preview.
