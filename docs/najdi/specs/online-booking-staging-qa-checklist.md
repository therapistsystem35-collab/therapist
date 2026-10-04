# Online Booking: Staging QA Checklist

For Najdi, before any production release. Staging only. Nothing here has been run on a real phone, a real browser or real WhatsApp: the overnight build had none of them.

## Setup on staging

1. Set `BOOKING_ENABLED=true`, `MESSAGE_CHANNEL=log`, `MAIL_MAILER=log` (or the staging mail setup), `BOOKING_PHONE_HASH_KEY` to a long random value. Leave every `TWILIO_WHATSAPP_BOOKING_*` template SID empty.
2. Run the booking migrations (T1 and T6a). They are additive and reversible. Production migrations are run by hand over SSH.
3. Make sure the queue worker and the scheduler run. The scheduler must list `booking-expire-requests` (every 5 minutes) and `booking-purge-request-data` (03:15).
4. Create a physio test account with the automation plan. Add two clinic locations, one with capacity 2.
5. Read the staging message log (`storage/logs/messages-*.log`) to see OTP codes and every patient message. Read the mail log for therapist emails.

## Therapist setup (Settings, Booking tab)

1. With no hours the "Accept online bookings" switch is disabled and says why. Add hours per offered location under "Where and when", turn the switch on, then use "Save changes" at the bottom.
2. Set the session lengths, then under "More options" the capacity, notice, horizon, response window, cancel cutoff, strike limit, intake on or off, "Email me about online bookings" on. Save once with "Save changes".
3. Use "Add time off" over a day that has a waiting request: the warning must offer "Reject all with message" and "Keep them".
4. Reset the link: the new link is a code like K7PQ-4X2M and the old link shows "no longer active". A link that was a name before (run `php artisan booking:regenerate-codes` once) redirects (301) to its code. The "Your booking page" line in the status card shows the real reason the page is open or closed.
5. Add and remove a blocked number.

## Public flow on a real phone (Instagram or WhatsApp in-app browser)

1. Open the link in English and in Arabic (right to left). Check every page for broken layout, clipped text, wrong direction of arrows, and tap targets.
2. New patient: pick time, phone, code from the log, name, intake (and skip it), review, send. Expect "Request sent, waiting for approval", the manage link, a WhatsApp line in the log and an email in the mail log.
3. Returning patient (a patient with a file and the same phone): masked name, direct confirm, appointment in the calendar with "Online booked", email and in-app notice.
4. Double tap the send button, refresh the done page, go back and send again: one request only.
5. Wrong code five times, resend before 60 seconds, a foreign number, a landline.
6. Try a taken time (use two phones at once), a time inside the notice, and a day with no hours.

## Therapist daily use (Appointments page)

1. The "Booking requests" button shows a count (no badge when nothing waits). Open the sheet: soonest first, time left, phone, no-shows, intake.
2. Accept a new patient. Accept for a phone that already has an account: Link to existing and Create as dependent.
3. Reject with each reason and with free text. Bulk reject two.
4. Add a manual appointment into a full slot: "Save anyway" appears, then the waiting request shows as a conflict.
5. Drag a confirmed online appointment: the badge stays. Pending placeholders must not drag.
6. Block a number from a request, reset no-shows on the patient profile.

## Patient manage link and portal

1. Open the manage link of a pending request, cancel it (confirm step), cancel a confirmed appointment outside the cutoff, try inside the cutoff.
2. Patient panel: "Book an appointment" from the reports page, as a guardian for a dependent.

## Messages and reminders

1. Confirm an appointment far in the future: only the confirmation. Confirm one inside the reminder window: only the reminder, once. Check no second reminder arrives ten minutes later.
2. Turn the email toggle off: no therapist emails, in-app notices stay.

## Time based

1. Let a request pass its response window: it expires, the patient line appears in the log, the slot reopens.
2. Let the subscription lapse past the grace window on a test account: waiting requests are voided.
3. After 30 days (use a database copy and the scheduler clock), names and intake of closed requests are gone.

## Before production

1. Meta business verification done and the six booking templates approved (received, accepted, rejected, each in English and Arabic), SIDs set.
2. A native Arabic speaker reads `lang/ar/booking.php`, `lang/ar/booking_mail.php` and the Arabic template wording.
3. Decide the open points in `docs/najdi/specs/online-booking-overnight-log.md` (language per request, `phone_e164` after purge, panel locale for emails).
4. Keep `BOOKING_ENABLED` off in production until all of the above is signed off.
