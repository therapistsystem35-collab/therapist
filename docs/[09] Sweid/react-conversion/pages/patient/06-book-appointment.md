# Patient · Book appointment (portal booking)

| | |
|---|---|
| Tracker id | P6 |
| URL | `/patient-dashboard/book-appointment` |
| Page class | `app/Filament/Patient/Pages/BookAppointment.php` |
| Main view | `resources/views/filament/patient/pages/book-appointment.blade.php` |
| Spec status | ✅ reviewed |
| Inspected on | 2026-11-01, `play` @ 7ece837c |

All copy comes from `lang/{en,ar}/booking_portal.php` (+ some keys from `lang/*/booking.php`), so this page is **translated** — React must use the same keys (i18n).

---

## 1. Route and access

- **URL:** slug `book-appointment`; hidden from nav. Reached from the Home link "Book an appointment" (shown only when booking is enabled and a bookable therapist exists).
- **Guards:** `config('booking.enabled')` (`BOOKING_ENABLED`) else **404**; patient role else 403.
- **Ownership:** therapists/patients/locations offered come from `BookingPortalService::bookableTherapists($viewer)`; booking for a patient row and cancelling are checked inside the actions (`phones->ownsRequest`, `portal->holdsAppointment`).
- **Title:** `booking_portal.title` "Book appointment". Breadcrumbs: Home → Book appointment.

## 2. Source files

| Kind | File | Role |
|---|---|---|
| Page class | `app/Filament/Patient/Pages/BookAppointment.php` | form state + 3 actions |
| View | `resources/views/filament/patient/pages/book-appointment.blade.php` | page |
| Services | `App\Domains\Booking\Services\BookingPortalService` (`bookableTherapists`, `requestsFor`, `holdsAppointment`), `IAvailabilityService` (`availableDates`, `slotsForDate`), `IAppointmentClock::practiceZone`, `BookingPatientDate` (date/time labels, Levantine Arabic months), `BookingRateLimits` | |
| Actions | `CreateBookingRequestAction::executeForPortal`, `CancelBookingRequestByPatientAction::executeForPortal`, `CancelAppointmentByPatientAction::executeForPortal` | |
| Components | `x-filament::page` only (plain markup) | |
| CSS | `css/filament/Patient/Pages/book-appointment.css` (20 lines; most styling from panel CSS) | |

## 3. Layout structure

```
div.ba-page
├ a.pt-back-link "← {back}"   ("Back to your treatment") → Home
├ [no options] div.ba-card > p.ba-title {none_title} + p.ba-muted {none_lead}
├ [options] div.ba-card
│   h2.ba-title {heading} "Book an appointment"
│   therapist: >1 → label.ba-label "Therapist" + select#ba-therapist.ba-input   |  1 → p.ba-muted "With {name}"
│   patient (who): >1 rows → label "Who is it for?" + select#ba-patient (option "{name} (file {file})" or name)
│   [chosen file no] p.ba-muted[data-file-no] "File number: <span dir=ltr>{file}</span>"
│   location: >1 → label "Location" + select#ba-location  |  1 → p.ba-muted "At {name}"
│   label "Day" + (no days → p.ba-muted {no_days}) | select#ba-date (first option "Pick a day", then day labels "Wednesday 4 November")
│   [date and slots] p.ba-muted "{minutes} min · {zone}" + div.ba-slots > button.ba-slot[.ba-slot--on] × n (time labels)
│   [time chosen] label.ba-check > input[type=checkbox] + span {consent}
│                 button.ba-button "Confirm booking"
│   [outcome] div.ba-alert.ba-alert--{ok|warn|error} role=status {message}
└ [bookings] div.ba-card > h2.ba-title "Your bookings" > ul.ba-list > li.ba-row × n
      div: [date+time] strong "{Wed 4 Nov 2026, 10:00 AM}" · [dependent] span.ba-muted "For {name}" · span.ba-muted "· {therapist} · {location}"
           div.ba-status.ba-status--{state} {status text}  · [inside cutoff] div.ba-muted {starts_soon}
      div: [canCancelRequest] button.ba-link "Cancel request" · [canCancelAppointment] button.ba-link "Cancel appointment"
```
Status texts by `state`: pending "Waiting for the clinic" · confirmed "Confirmed" · passed "Passed" · rejected/expired "Not confirmed. Please book another time or contact the clinic." · voided "Not confirmed. The clinic is not accepting online bookings right now." · cancelled_by_patient "You cancelled this request" · appointment_cancelled "Cancelled" · clinic_cancelled `booking.manage.status_clinic_cancelled` · completed `booking.manage.status_completed` · reassigned `booking.manage.lead_reassigned` · else "Closed".

## 4. Interactive elements

| # | Trigger | Type | What changes | File:line | Livewire |
|---|---|---|---|---|---|
| I1 | Therapist select | select (live) | resets patient (first), location (first), date, time, outcome | :27 | `therapistId` → `updatedTherapistId` |
| I2 | Who select | select (live) | patient row; file number line updates | :38 | `patientId` |
| I3 | Location select | select (live) | clears date, time, outcome | :53 | `locationId` → `updatedLocationId` |
| I4 | Day select | select (live) | loads slots; clears time, outcome | :66 | `date` → `updatedDate` |
| I5 | Slot button | toggle group | selects time, new idempotency key, clears outcome | :78 | `chooseTime(start)` |
| I6 | Consent checkbox | checkbox (deferred) | | :85 | `consent` |
| I7 | "Confirm booking" | submit | books | :88 | `book()` (button disabled while loading) |
| I8 | "Cancel request" | confirm (native `wire:confirm` "Cancel this request?") | cancels pending request | :137 | `cancelRequest(id)` |
| I9 | "Cancel appointment" | confirm (native `wire:confirm` "Cancel this appointment? The clinic is told right away.") | cancels confirmed appointment | :140 | `cancelAppointment(id)` |

`wire:confirm` uses the browser's native `confirm()` dialog — React: same behavior with `window.confirm`, or a `ConfirmModal` if design decides (parity = native).

## 5. Data loaded

| Block | Source | When |
|---|---|---|
| options | `BookingPortalService::bookableTherapists(viewer)` → `[{therapist: User, patients: [{id, name, fileNo}], locations: [TherapistLocation]}]` | every render (mount picks first therapist) |
| days | `IAvailabilityService::availableDates(therapistId, locationId, Returning, today, today+90)` in the therapist's practice timezone (`IAppointmentClock::practiceZone`) | render (when therapist + location set) |
| slots | `slotsForDate(SlotQueryData(therapist, location, date, Returning))` → `{startTime, zoneLabel, durationMin}`; label via `BookingPatientDate::time` | when a valid day is selected |
| rate limit | `BookingRateLimits::attemptSlots(ipHash)` — when exceeded, schedule returns empty (no days shown) | render |
| my bookings | `BookingPortalService::requestsFor(viewer)` → `[{request: BookingRequest, view: ManageLinkView{date, time, therapist, location, state, insideCutoff, canCancelRequest, canCancelAppointment}, patientName}]` (own + dependents' appointments, then requests from the viewer's phone without an appointment yet) | render |

## 6. Actions and backend functions

| # | UI action | Method | DTO | Action | Side effects | Result in UI |
|---|---|---|---|---|---|---|
| A1 | Confirm booking | `book()` (no-op unless therapist, location, date, time set) | `CreateBookingRequestData{therapistId, therapistLocationId, date, startTime, patientType Returning, patientId, consent, idempotencyKey, ip, locale}` | `CreateBookingRequestAction::executeForPortal(data, viewer)`: validate input; viewer phone must parse (else INVALID_INPUT "Add a valid mobile number to your profile to book online."); rate limits (attempts per IP, created per IP/phone); DB transaction `decide()`: closed / link paused (`BookingLinkPaused` event) / blocked / replayed (same idempotency key) / limits (pending per phone, max upcoming per phone) → **direct confirm** (clinic auto-confirm settings: creates the appointment via `BookingConfirmation`) or **pending request** | booking notifications (Booking domain subscribers: therapist inbox, WhatsApp to patient) | outcome alert (see §8); on created/replayed: time, consent, key cleared; on slot unavailable: time cleared |
| A2 | Cancel request | `cancelRequest(int $requestId)` | — | `CancelBookingRequestByPatientAction::executeForPortal(id, viewer)`: owner by phone (else GONE) → transaction → after commit `BookingRequestCancelledByPatient` → `BookingNotificationSubscriber::requestCancelledByPatient` | | toast (see below) |
| A3 | Cancel appointment | `cancelAppointment(int $requestId)` | — | `CancelAppointmentByPatientAction::executeForPortal(id, viewer)`: viewer must hold the appointment (`holdsAppointment`) → transaction with row lock → after commit `AppointmentCancelledByPatient` → therapist notified | | toast |

**Cancel toasts** (`notifyCancel`): already cancelled by clinic → warning `booking.manage.notice_clinic_cancelled`; cancelled → success "Cancelled"; request expired → warning `booking.manage.lead_expired`; anything else → warning "This can no longer be cancelled here. Please contact the clinic."

## 7. Logic flows

**Flow 1 — book:** (therapist auto-selected) → pick who / location if several → pick day → pick slot → tick consent → Confirm → alert:
- CONFIRMED (ok) "Your appointment is confirmed. It is in the list below."
- PENDING (ok) "Request sent. The clinic will contact you to confirm."
- REPLAYED (ok) "This booking was already sent."
- SLOT_UNAVAILABLE (warn) "This time was just taken. Pick another time."
- BLOCKED (error) "Online booking is not available for this number. Please contact the clinic directly."
- PENDING_LIMIT (warn) "You already have a request waiting for this clinic. The clinic will contact you."
- UPCOMING_LIMIT (warn) "You have the most upcoming bookings allowed. To book more, please call the clinic."
- RATE_LIMITED (warn) "Too many attempts. Please wait a few minutes."
- INVALID_INPUT (error) first validation error, else "Please check your choices."
- anything else (error) "This clinic is not taking online bookings right now. Please call to book."
The booking then appears under "Your bookings".
**Flow 2 — cancel:** "Cancel request" / "Cancel appointment" → native confirm → toast → list refresh.

## 8. States

| State | When | What is shown |
|---|---|---|
| No bookable therapist | options empty | card "No clinic is taking online bookings for you right now." / "Your therapist may have turned online booking off. Please contact the clinic to book." |
| No days | no availability in 90 days (or slot rate limit hit) | "There are no online times in the next weeks. Please contact the clinic to book." |
| Slot chosen | | `.ba-slot--on`, consent + confirm visible |
| Outcome | after book | `.ba-alert--ok|warn|error` |
| Inside cutoff | appointment starts soon | "Starts soon. Please contact the clinic to change it." (cancel buttons hidden by `can*` flags) |
| No bookings | | bookings card hidden |
| Feature off | `BOOKING_ENABLED=false` | 404 |

## 9. Realtime and polling

None.

## 10. Rules and edge cases

- Always `BookingPatientType::Returning` and source `PatientPortal`; no Turnstile, no OTP (the viewer is logged in; phone comes from the user profile).
- Idempotency key regenerated on every slot choice → double-clicks replay instead of duplicating.
- Dates/times in the **therapist's practice timezone**; labels localized (Arabic uses Levantine month names).
- Horizon 90 days.
- File number is shown because returning patients use it on the public booking link too.
- Business rules for confirmation, limits and notifications live in `app/Domains/Booking` and are shared with the public booking flow (X2) and Physio booking settings (F3) — document deeper there.

## 11. React mapping

| Method | Path | Request | Response | Calls |
|---|---|---|---|---|
| GET | `/api/patient/booking/options` | — | `{ enabled, therapists: [{id, name, patients: [{id, name, fileNo}], locations: [{id, name}]}] }` | §5 options |
| GET | `/api/patient/booking/days` | `therapistId, locationId` | `{ days: [{date, label}] }` | availableDates |
| GET | `/api/patient/booking/slots` | `therapistId, locationId, date` | `{ zone, duration, slots: [{start, label}] }` | slotsForDate |
| POST | `/api/patient/booking` | `{therapistId, locationId, patientId, date, time, consent, idempotencyKey}` | `{ status, message }` | A1 |
| GET | `/api/patient/booking/mine` | — | `{ rows: [{requestId, when, forName, therapist, location, state, statusText, insideCutoff, canCancelRequest, canCancelAppointment}] }` | requestsFor |
| POST | `/api/patient/booking/requests/{id}/cancel` | — | `{ result, toast }` | A2 |
| POST | `/api/patient/booking/requests/{id}/cancel-appointment` | — | `{ result, toast }` | A3 |

Messages: return the translation key or translated text from the server so en/ar stay identical.
Components: `PageFrame`, toast. New: `BookingForm`, `SlotPicker`, `MyBookingsList`.
CSS imports: `Patient/Pages/book-appointment.css`.

## 12. Open questions

- None for parity. (Design note: page uses plain `ba-*` markup, not Pattern A modals.)
