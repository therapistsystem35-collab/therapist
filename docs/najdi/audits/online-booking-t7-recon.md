# Online Booking T7 Recon: Pending Sheet, Accept, Calendar

Date: 2026-10-04. Branch `booking-appointment`. Spec v1.2.1 sections 10 and 11 (accept transaction, reject), 5.4.2, 9.2, edges 3 to 11, 14, 16, 35, 36, 41, 47. Built on T6 (`BookingConfirmationService`, lock, `ReturningPatientMatcher`).

## Inputs

1. Pending `booking_requests` of the signed in therapist, live ones only (`expires_at` in the future).
2. `AvailabilityService` for conflicts and the accept re-check, `BookingConfirmationService` for the shared confirm, `PatientService::createForTherapist()` for patient resolution, `AppointmentService::create()` for the appointment.
3. The existing Appointments page (Filament page, FullCalendar island fed by `getCalendarEvents()`), the manual booking modal (`ManagesAppointmentBooking`), and the Booking settings tab.

## Design

1. **Policy.** `BookingRequestPolicy` allows viewAny to physio therapists, view and decide only on own requests, nothing else. create, update and delete stay false.
2. **Accept** (`AcceptBookingRequestAction`): one transaction. Therapist lock first, then `lockForUpdate` on the request, then: not pending is "already handled"; hold ended is "expired"; slot re-check ignoring the request's own hold (before any patient is created, so a full slot never creates a file or fires patient events); patient resolution (`BookingPatientResolver`, steps 4.1 to 4.5); the shared confirm. Any stop throws `BookingAcceptStopped`, which rolls back everything, so the request stays exactly as it was.
3. **Shared confirm gets its update branch.** `BookingConfirmationService::confirm()` with `existingRequestId` re-locks the row, re-checks the slot, creates the appointment (actor therapist, not system), marks the request accepted with `patient_id`, `appointment_schedule_id`, `decided_by`, `decided_at`, and writes `booking_request.accepted`.
4. **Patient resolution.** Returning with a file still reachable: use it. Deleted or unreachable: needs a choice. New patient on a phone with an owner: choose "Link to existing" (`createForTherapist` with the owner's user id, which creates or restores the link, user row untouched) or "Create as dependent" (patient with no phone, guardian fields set from the owner so the existing guardian mechanism links them, relationship required). No owner: user and patient from name and phone only, `is_clinic_patient` true, date of birth, gender and email left empty (confirmed: those `users` columns are nullable, `last_name` is not, so a single word name leaves it as an empty string). Plan limit: `PatientLimitExceededException` becomes the message "You've reached your plan's patient limit. Upgrade or reject this request." and nothing is created.
5. **Reject** (`RejectBookingRequestAction`): one request or many, one reason. Each request is its own transaction (lock, row lock, pending check, rejected, reason, audit). One that is not pending or not the therapist's is skipped and reported. Reasons: the three listed ones with fixed text, or "Other" with free text, trimmed to one line, 200 characters at most.
6. **Pending sheet.** New Livewire component `BookingRequestsSheet` (its own component so the calendar island does not re-render), with a trigger button and count badge in the Appointments toolbar. Rows come from `BookingRequestSheetService`. Conflicts are computed live (spec 10.5): location soft deleted or not offered, or the slot fails the engine. Accept is disabled on a conflict, reject stays. After accept or reject the component dispatches `appointments-updated` so the calendar refetches.
7. **Calendar.** `getCalendarEvents()` adds pending requests as placeholders: faded, dashed, `editable` false, no appointment id and no detail, a click opens the sheet. Appointments with `source = online_booking` get the class `appt-fc-event--online`, a quiet "Online" tag after the name (CSS), an `isOnlineBooked` flag in the detail payload and a "Source: Online booked" row in the detail modal. Legend entries added. The badge follows `source`, which `AppointmentRepository::update()` never changes, so it survives edits and drags.
8. **Manual booking warning.** `BookingCapacityProbeService` checks a manual clinic appointment against the location's capacity at every moment of the new interval (appointments plus live holds, buffer included, the edited appointment excluded). If one more would exceed it, `saveAppointmentFromClient()` and `submitEditAppointmentFromClient()` stop and the modal shows "Save anyway". Never a hard block. Silent when the flag is off, booking is off, or the location is not offered.
9. **Block over pending requests** (spec 5.4.2): the preview now carries request ids and a "Reject all with message" button saves the block and rejects those requests with "Time no longer available". The TODO(T7) is removed.

## Decisions

1. **Re-check mode in the availability engine.** Re-checking a request that already waited needs two exceptions to the engine: no minimum notice (the patient met it when asking, and the therapist's answering time must not close the slot) and no "booking enabled" switch (spec 18 and edge 11: requests made while booking was on stay actionable). Added as `SlotQueryData::$isRecheck`, default false, so every other caller is unchanged. Subscription lockout, location, hours, blocks, capacity and the daily cap still apply. Without this, the spec's accept re-check would refuse every request answered inside the notice window.
2. **Expired is not accepted.** A request whose hold ended (response window or slot start) answers "expired" and is left alone. The status flip belongs to the T10 expiry job. The sheet hides requests past `expires_at`.
3. **Another therapist's request** answers "already handled", the same as a missing id, so ids cannot be probed.
4. **`CreateNew` resolution** exists for a phone with no owner whose file is gone. With an owner, a deleted returning file is resolved like a new patient (link or dependent) and the therapist types the name.
5. **Notifications are T8.** Accept and reject send nothing. Intake mapping is T13.
6. **JS.** Two small edits in `appointments-calendar.js` (placeholder click opens the sheet, month agenda shows "Online booked"). No browser is available here and Vite output is not tracked, so the JS is checked by reading and by PHP tests of the data it consumes, not run.

## Risks

1. `PatientService::createForTherapist()` fires patient events inside the accept transaction. The slot check runs first so a full slot fires nothing, but a later stop (plan limit is thrown before the insert, so it fires nothing either) is the only path where events could fire before a rollback: none known.
2. The calendar CSS for the badge assumes FullCalendar's `.fc-event-title` element. Not visible to tests.
3. `createForTherapist` retries on deadlock by re-running its closure. Nested in our transaction a Postgres deadlock aborts the whole transaction instead, which fails the accept loudly and creates nothing.
