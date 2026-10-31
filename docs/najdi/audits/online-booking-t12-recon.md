# Online Booking T12 Recon: Patient Portal Booking

Date: 2026-10-04. Spec v1.2.1 section 8, 2 rule 10, 11.2.2, edge 34.

## Inputs

1. The signed in patient (`users` row, role patient) and the files they can see: their own `patients` rows plus dependents they are an active guardian of, the same reachability as `ReturningPatientMatcher`.
2. `CreateBookingRequestAction` (T6), the availability engine, the manage link state service (T9), the patient panel (Filament, navigation off, pages linked from the reports page).

## Design

1. **Page.** `Filament\Patient\Pages\BookAppointment` (slug `book-appointment`, 404 while the flag is off, 403 for anyone who is not a patient), linked from the reports page when the patient has a bookable therapist. One page, no steps: therapist (only when there is more than one), patient (only when the viewer has more than one file with that therapist), location (only when more than one), day, time, consent, confirm. Preselects the only choices.
2. **Listing** (`BookingPortalService::bookableTherapists()`): visible, non deleted files grouped by therapist, kept only when `BookingOpenGate` says the therapist is taking bookings and at least one offered location exists (edge 34: a therapist who disabled booking is not listed).
3. **Booking** goes through the same transaction as the public flow: `CreateBookingRequestAction::executeForPortal($data, $viewer)`. It skips the bot check and the OTP (the viewer is signed in) and builds the verified phone from the viewer's own profile phone. The patient type is always returning, the patient must pass the matcher for that phone, and everything else is shared code: therapist lock, open gate, location, blocklist and strikes, idempotency, pending and upcoming limits, link pause, slot check, direct confirm or pending fallback, audit, notifications. Source is stored as `patient_portal`. Nothing is written twice.
4. **My bookings** (`requestsFor()`): requests with the viewer's phone hash (so a request made on the public link with the same number shows too), newest first, with the manage link states from T9 and its 7 day window. Cancel request and cancel appointment call the T9 Actions through new `executeForPortal($requestId, $viewer)` methods that first check the request belongs to the viewer's phone (`BookingPhoneService::ownsRequest()`), then run the same locked, idempotent, cutoff checked code (`cancel()` was split out of `execute($token)`).

## Decisions

1. **Phone.** The portal books with the viewer's profile phone. A viewer with no valid mobile number in an allowed country gets a message to add one, and nothing is created.
2. **Dependents** are booked with the guardian's phone, which is the phone that reaches the file (spec 2 rule 10 and the guardian rules of the matcher).
3. **Consent** is required here too, with the same cancellation policy wording, because the spec's review step carries it for every booking.
4. **No manage token is shown** in the portal: the patient already has the list and the cancel buttons. The WhatsApp message still carries the link (T8).
5. **Rate limits**: the submit limit of 5 an hour per IP and the slot listing limit apply here as well.

## Risks

1. The slot listing limit is consumed on each render of the page, so a very chatty session can hit it and see an empty schedule for a minute. The same limit protects the public page.
2. The page shows plain English only. The patient panel has no Arabic yet, so none is added here.
