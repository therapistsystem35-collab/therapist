# Online Booking T9 Recon: Manage Link and Patient Cancel

Date: 2026-10-04. Spec v1.2.1 section 13, edges 23, 24, 38, 39, 9.2, 21.

## Inputs

1. The token the T6 submit made: 48 random characters, stored as sha256 in `booking_requests.manage_token_hash`, shown once on the done screen (T5) and in WhatsApp (T8).
2. `BookingRequest`, its appointment, `booking_settings.cancel_cutoff_hours`, the practice clock.
3. Existing cancel path `AppointmentService::cancel()` and the reminder claim mechanism in `AppointmentReminderRepository`.

## Design

1. **Routes** `/booking/{token}` (show), `/booking/{token}/cancel/{request|appointment}` (GET confirm step, POST cancel), outside the locale prefix, behind the same `BookingPublicPage` wrapper as the booking flow: flag 404, `?lang`, noindex, `Referrer-Policy: no-referrer`, no cache. No scripts at all on these pages. Per IP limit of 30 a minute, because the token is 288 random bits and the limit only stops hammering.
2. **State** (`BookingManageLinkService`, a read only service returning `ManageLinkView`): pending (cancel request offered), confirmed (cancel appointment offered before the cutoff, "contact the clinic" inside it), passed (after the appointment end, edge 24), rejected with the reason, expired, cancelled by patient, appointment cancelled (by either side), closed (void, or an accepted request whose appointment was hard deleted, edge 39), gone. Validity follows spec 13.3: until the appointment ends, or 7 days after a final status that is not an accepted appointment. Unknown, malformed and expired tokens all return the same 404 page.
3. **Cancel request** (`CancelBookingRequestByPatientAction`): therapist lock, row lock, pending to `cancelled_by_patient` (releases the hold), audit `booking_request.cancelled_by_patient`, event after commit. Idempotent. A request accepted meanwhile is not cancelled, the page says so.
4. **Cancel appointment** (`CancelAppointmentByPatientAction`): same locks, re-reads the state under the lock (the cutoff and "scheduled" are decided there, not by the page that was shown), then runs `AppointmentService::cancelByPatient()`: the steps of `cancel()` with the status event recording source `patient` and no actor id. Audit `appointment.cancelled_by_patient`. Idempotent. The therapist's email and in-app notice are T8: an `AppointmentCancelledByPatient` event is dispatched after commit for T8 to listen to (and `BookingRequestCancelledByPatient` for the in-app only notice of a cancelled request).
5. **Confirm step** before any cancel, as a separate page (works with no JavaScript).
6. **Reminder claim fix** (spec 13.8, edge 38): new `AppointmentReminderService::invalidateKeepingClaim()` calls the existing `clearJobIdUnlessClaimed()`. Both `AppointmentService::cancel()` (the therapist path) and `cancelByPatient()` use it. `invalidate()` itself is unchanged for its other callers.

## Decisions

1. `AppointmentStatusSource` gets a `Patient` case. The column is `varchar(20)` with no check constraint and nothing matches exhaustively on the enum, so no migration.
2. After the appointment ends the page shows only the "passed" message plus date, time, place and the clinic phone, no actions. It never goes to a 404 on its own, because the spec says it shows "This appointment has passed".
3. The 7 day window for a cancelled appointment counts from the appointment's `updated_at`.
4. The page never shows the patient's name, phone, intake or any other request.
5. Arabic text for the manage page is mine and needs a native read.

## Risks

1. A reminder already claimed by an in-flight send still goes out once even though the appointment was cancelled. That is the accepted trade off in the spec (no stuck or duplicate reminder).
2. T8 must listen to the two events. Until then a patient cancel is silent for the therapist, which is another reason the flag stays off.
