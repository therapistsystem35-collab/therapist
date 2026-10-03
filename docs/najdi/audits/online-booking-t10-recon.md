# Online Booking T10 Recon: Expiry, Void Sweep, Purge

Date: 2026-10-04. Spec v1.2.1 sections 9.3, 15.4.6, 18, edges 4, 6, 10, 31, 39.

## Inputs

1. `booking_requests`: `status`, `expires_at` (nullable since v1.2), `decided_at`, `updated_at`, `purged_at`.
2. `TherapistSubscriptionGuard::isLockedOut()` for the void sweep (there is no subscription end event).
3. `booking_otps.created_at` for the OTP cleanup.

## Design

1. `ExpireBookingRequestsAction` (run by `ExpireBookingRequestsJob` every 5 minutes, `withoutOverlapping()->onOneServer()`):
   1. Expiry: candidates are pending rows with `expires_at IS NOT NULL AND expires_at <= now`. Rows with no expiry are never candidates.
   2. Void: for each therapist with pending requests who is locked out, every pending request becomes `void`, expired or not.
   3. Each request is its own transaction: therapist lock, row lock, then the checks again (still pending, still past its expiry). The status change under the row lock is the claim. Only the run that changed the row dispatches the `BookingRequestExpired` or `BookingRequestVoided` event, after commit, so the T8 patient message goes out exactly once. A request accepted, rejected or cancelled a moment earlier is skipped, so accept and expiry racing give one winner (edge 6).
2. `PurgeBookingRequestDataAction` (run by `PurgeBookingRequestDataJob`, daily 03:15, same flags): rejected, expired, cancelled and void requests whose final time (`decided_at`, else `updated_at`) is more than 30 days old get `full_name` and `intake` set to null and `purged_at` set, through Eloquent. The row, status and phone hash stay. `booking_otps` older than 24 hours are deleted.
3. Both jobs return at once while `BOOKING_ENABLED` is off. Scheduler entries are in `routes/console.php`.
4. Reads for the jobs live in a separate `IBookingRequestSweepRepository`, so the request repository interface does not grow with every job.
5. Audit events `booking_request.expired`, `.voided`, `.purged` with actor type system and no user, registered in the catalog, labels and presenter. Payloads carry no name or phone.

## Decisions

1. The purge saves with timestamps off. For expired and cancelled requests `updated_at` is the "closed at" time the manage link's 7 day window counts from, and a purge at day 30 must not move it.
2. The patient messages for expired and voided are T8. T10 only dispatches the events.
3. The accepted request's name is never purged here (spec 18 limits purging to final non accepted requests).
4. `phone_e164` stays after a purge. The spec keeps the status row and hash and says nothing about the encrypted number. Flagged for review: if the number should go too, that needs a nullable `phone_e164`, which is a schema change and was not made.

## Risks

1. A therapist whose subscription lapses with thousands of pending requests is handled 200 per run per therapist (batch limit), so the sweep finishes over a few runs.
2. The sweep takes the therapist lock per request. That is the same lock every submit takes, so a very large backlog briefly competes with submits. Acceptable at the expected volumes.
