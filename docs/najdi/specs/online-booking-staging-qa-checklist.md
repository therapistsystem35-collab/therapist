# Online Booking: Staging QA Checklist

For Najdi, before any production release. Staging only. Nothing here has been run on a real phone, a real browser or real WhatsApp: the overnight build had none of them. Updated for spec v1.6 (T15): returning patients book with phone and file number, TheraLink sends patients no booking messages, and the WhatsApp code is optional and off.

## Setup on staging

1. Set `BOOKING_ENABLED=true`, `BOOKING_OTP_ENABLED=false`, `MESSAGE_CHANNEL=log`, `MAIL_MAILER=log` (or the staging mail setup), `BOOKING_PHONE_HASH_KEY`, `BOOKING_MANAGE_TOKEN_KEY` and `BOOKING_IP_HASH_KEY` to three different long random values. Set all three before deploying: without `BOOKING_IP_HASH_KEY` every booking page fails.
2. Photos: set `AVATARS_DISK=r2_avatars` and `CLOUDFLARE_R2_AVATARS_BUCKET` to a bucket of its own (never the documents bucket), or `AVATARS_DISK=public` with `php artisan storage:link`. Rebuild the image from `Dockerfile.prod`: GD now has JPEG and WebP.
3. Run the booking migrations, including T15's four (`phone_verified`, intake columns dropped, `booking_link_visits`, `therapist_photos`). They are reversible. Production migrations are run by hand over SSH.
4. Make sure the queue worker and the scheduler run. The scheduler must list `booking-expire-requests` (every 5 minutes) and `booking-purge-request-data` (03:15).
5. Create a physio test account with the automation plan. Add two clinic locations, one with capacity 2. Note a test patient's file number from the patient profile header.

## Therapist setup (Settings)

1. Profile: upload a photo taken on a phone in portrait. It must show upright and square as the panel avatar and on the booking page. Remove it.
2. Booking tab: with no hours the "Accept online bookings" switch is disabled and says why. Add hours per offered location, turn the switch on, "Save changes".
3. Set the session lengths, then under "More options" capacity, notice, horizon, cancel cutoff, buffer, "Email me about online bookings" on. The daily limit, no-show limit, upcoming per number, response window, start time spacing and intake are not on the tab any more.
4. Download the QR code as PNG and SVG; scan the PNG with a phone.
5. "Add time off" over a day that has a waiting request: the warning offers "Reject all" and "Keep them".
6. Reset the link: the old link shows "no longer active". The "This month" line counts link visits and bookings.

## Public flow on a real phone (Instagram or WhatsApp in-app browser)

1. Open the link in English and in Arabic (right to left). Check every page for broken layout, clipped text, wrong direction of arrows, and tap targets. The landing shows "Next available".
2. Returning patient: phone and file number (try lower case and the number without `P-`). Masked name on review, confirmed at once, appointment in the calendar with "Online booked", therapist email and in-app notice, no WhatsApp to the patient. Done page: Add to Google Calendar, .ics, Copy link, Call and WhatsApp the clinic.
3. A wrong file number, a wrong phone and another clinic's file number: one identical message. Five misses lock the option for an hour.
4. New patient: name and phone, no code. "Request sent. The clinic will contact you to confirm.", the manage link, an email and an in-app notice for the therapist, nothing to the patient.
5. Double tap the send button, refresh the done page, go back and send again: one request only. A fourth submit from one network in a day is refused.
6. Two phones asking for the same time as new patients: both wait.

## Therapist daily use (Appointments page)

1. The "Booking requests" button shows a count. Open the sheet: soonest first, time left, phone, no-shows, "Same time" when two requests overlap.
2. WhatsApp on a row opens the therapist's WhatsApp with the prefilled text in the patient's language; Call starts a phone call.
3. Accept a new patient. Accept for a phone that already has an account: Link to existing and Create as dependent. Accepting one of two same time requests at capacity 1 turns the other into a conflict.
4. Reject with each reason and with free text. Bulk reject two. Nothing goes to the patient.
5. Add a manual appointment into a full slot: "Save anyway" appears.
6. Drag a confirmed online appointment: the badge stays. Pending placeholders must not drag.
7. Reset no-shows on the patient profile.

## Patient manage link and portal

1. Pending request: plain status, cancel it (confirm step). Confirmed appointment: cancel outside the cutoff, try inside the cutoff, add it to a calendar.
2. Rejected or expired request: "The clinic couldn't confirm this time. Please book another time or contact the clinic." with Call, WhatsApp and "Book another time".
3. Patient panel: "Book an appointment" shows the file number; book as a guardian for a dependent.

## Reminders

1. A confirmed online appointment gets the same reminder as a manual one at the same time: in the future, the reminder fires at its usual time; close to the start, the reminder logic does what it does for a manual appointment made at short notice. No other message is sent.
2. Turn the email toggle off: no therapist emails, in-app notices stay.

## Time based

1. Let a request pass its response window: it expires and the manage page shows the plain status. Nothing is sent.
2. Let the subscription lapse past the grace window on a test account: waiting requests are voided.
3. After 30 days (use a database copy and the scheduler clock), names and phone numbers of closed requests are gone.

## Optional code (only if Najdi decides to turn it on)

1. Set `BOOKING_OTP_ENABLED=true` and the two `TWILIO_WHATSAPP_BOOKING_OTP_TEMPLATE_SID_*` values (Meta approved Authentication templates).
2. New patient: code on WhatsApp, six boxes, resend after 60 seconds, five wrong codes lock it. A verified request holds its time.

## Before production

1. No patient booking templates are needed any more. Only the optional code needs Meta approval, and only if it is turned on.
2. A native Arabic speaker reads `lang/ar/booking.php` (including the WhatsApp prefill text) and `lang/ar/booking_mail.php`.
3. Keep `BOOKING_ENABLED` off in production until all of the above is signed off.
