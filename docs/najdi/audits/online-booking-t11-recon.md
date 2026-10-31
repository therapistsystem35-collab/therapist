# Online Booking T11 Recon: Strikes and Blocklist

Date: 2026-10-04. Spec v1.2.1 section 14, 7.2.8, 15.3, edges 22 and 40.

## Inputs

1. `AppointmentRepository::updateStatus()`, the single place every appointment status write goes through (create, complete, cancel, missed, revert, auto close).
2. `booking_strikes` (unique on the appointment id, FK cascade), `booking_blocklist` (unique per therapist and phone hash), both already read by the T4 and T6 checks (`countFor >= strike_limit`, `isBlocked`).
3. The accepted `booking_requests` row of an appointment, which carries the phone hash.

## Design

1. **Event.** New `AppointmentStatusChanged` in the Appointments domain (spec 14.2: "added in T11 if none exists"), dispatched after commit from `updateStatus()` with the appointment id, therapist id, from and to. The Appointments domain imports nothing from Booking.
2. **Sync** (`SyncStrikeForAppointmentAction`, run by `SyncBookingStrikeListener`). A strike is derived from the appointment, never counted up. For an online origin appointment with an accepted request: status Missed and now no later than end plus 7 days gives a strike, any other state removes it. Idempotent through the unique appointment id. A missed mark after 7 days changes the status as today and records nothing (edge 40). The listener does nothing while the feature flag is off and reports, never raises, so a failure cannot undo the therapist's status change.
3. **Limit.** Already enforced in T4 and T6 (OTP send, submit, direct confirm): at the strike limit the phone gets the generic blocked answer. T11 adds the end to end test, including that another therapist is unaffected and that manual booking never reads strikes or the blocklist (spec 14.6).
4. **Reset** (`ResetStrikesAction`): removes all of the signed in therapist's strikes for one phone hash, audits `booking_strike.reset`. **Block** (`BlockPhoneAction`) from a typed number (parsed with `BookingPhoneService`, so every written form gives one hash) or from a hash, with an optional note of 200 characters, idempotent. **Unblock** (`UnblockPhoneAction`) only the therapist's own entry. Audit events `booking_strike.added`, `.removed`, `.reset`, `booking_blocklist.added`, `.removed`, all without phone or hash.
5. **UI.** Pending sheet rows: "Reset no-shows" when there are strikes, "Block this number" with a note dialog. Booking tab: a "Blocked numbers" card (add by number and note, list, unblock). Patient profile: a small Livewire component `PatientBookingStrikes` showing the count for the patient's own phone, reset and block. The profile is where a therapist finds a number at the strike limit, because such a number can no longer submit a request and so never appears in the sheet.

## Decisions

1. The blocklist cannot show the number again (only the HMAC is stored, spec 16.7). The card says so and asks for a note.
2. Block and reset never touch requests already waiting. The sheet's block dialog says to reject the request if it is unwanted.
3. A patient whose phone is missing or not a valid mobile in an allowed country shows no booking panel on the profile, because online booking cannot key them.
4. The strike window uses the appointment end in the practice zone, plus 7 days to the minute.

## Risks

1. `AppointmentStatusChanged` fires for every status write, so the listener loads the appointment on each one. It returns at once for a manual appointment (one query).
2. Strikes are keyed by phone hash. A returning patient who changes number starts at zero, which is accepted in the spec (edge 15 style).
