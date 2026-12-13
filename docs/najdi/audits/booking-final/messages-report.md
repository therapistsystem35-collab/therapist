# Online booking messages: cost change (2026-12-13)

"New" and "returning" mean how the booking was made. The appointment reminder was not changed.

## 1. What existed before (line numbers from before the change)

Flags: `config/booking.php:21` (booking on), `:70` (patient updates, off by default), `:40` and `:66` (code by WhatsApp, test code).

| Message to the patient | Where it was sent | Who got it |
|---|---|---|
| Verification code | `SendBookingOtpJob.php:31,53`, from `BookingOtpService.php:83` | New |
| Accepted | `AcceptBookingRequestAction.php:156-158` | New |
| Accepted (direct booking) | `BookingNotificationSubscriber.php:47` | Returning |
| Confirmed (patient updates off) | `AcceptBookingRequestAction.php:159-161` | New |
| Rejected | `RejectBookingRequestAction.php:98` | New |
| Expired | `BookingNotificationSubscriber.php:48`, `BookingRequestExpiry.php:74`, `routes/console.php:145-149` | New |
| Changed | `NotifyBookingPatientOfChangeListener.php:37-39` | Both |
| Cancelled | `NotifyBookingPatientOfChangeListener.php:42-51`, `BookingNotificationSubscriber.php:49` | Both |
| Reminder | `AppointmentReminderService.php:307-309,914-916` | Everyone |

Also before: the patient file number (`PatientFileNoRepository.php:27-48`) was in no message. The private link (`BookingTokenService.php:26-38`, `routes/booking.php:68-80`) already allowed cancel without an account. There was no limit on patient changes. Cancel from the patient account did not check read only. Therapist emails were sent at once (`BookingTherapistNotifier.php:240`).

## 2. What changed

- New patient: WhatsApp on accept, reject, change and cancel by the therapist. The accepted message now has the file number.
- Returning patient: no booking WhatsApp. A popup shows date, time, location and the private link, with "Copy" and "Save to my WhatsApp". The same popup shows when booking from the patient account.
- Therapist moves or cancels a returning patient's booking: the calendar page shows "Patient not told" and "Message on WhatsApp" (guardian's number for a child).
- Changed and cancelled WhatsApp messages wait 5 minutes and send only the last state. Changed back sends nothing. Within 2 hours of the appointment they go at once.
- Therapist emails for changes and cancellations are grouped the same way. In-app notices stay immediate.
- A patient can change a booking 2 times, then "Please contact the clinic." Setting: booking settings, more options (0 to 10).
- The expired WhatsApp is off and removed from `docs/whatsapp-booking-templates.md`.
- Patient account cancel is now blocked when the therapist is read only.

## 3. Every message the system can still send

### WhatsApp

| Message | To | When |
|---|---|---|
| Verification code (booking) | New patient | While booking |
| Booking accepted, with file number and private link | New patient | Therapist accepts (patient updates on) |
| Booking confirmed | New patient | Therapist accepts (patient updates off) |
| Booking rejected | New patient | Therapist rejects |
| Booking changed | New patient | Therapist moves it (5 min wait, at once within 2 h) |
| Booking cancelled | New patient | Therapist cancels or deletes it (same wait) |
| Appointment reminder | Patient or guardian | Scheduled, unchanged |
| Password reset code | Patient, therapist or admin | They ask to reset by phone |
| Account locked | User with a phone | Too many failed logins |
| Login ready | Patient or therapist | An admin creates the account |
| Account activation | Patient, guardian or therapist | Sent by hand from the panel, or a new therapist is created |
| Subscription expiry | Therapist | Under 24 h before the subscription ends |
| Automatic reply | Anyone who writes to the number | At most once in 24 h |
| Test template | A typed number | Only the manual artisan command |

Accepting a booking sends no login or activation message.

### Email

| Email | To | When |
|---|---|---|
| New booking request | Therapist | At once |
| Returning booking confirmed | Therapist | At once |
| Patient changed or cancelled | Therapist | Grouped 5 min, at once within 2 h |
| Password reset code | User | They ask to reset by email |
| Account locked | User | Too many failed logins |
| Subscription receipt | Payer | Payment confirmed |
| Contact form | Admin inbox | Someone sends the public form |
| Monthly neglected cases | Therapist | 1st of the month, 09:00 |
| Patient case report | Patient or approved person | Case closed with report, access approved |

No SMS and no push. No booking email goes to a patient. The therapist can turn booking emails off.

### By hand, no API cost
"Save to my WhatsApp" (patient) and "Message on WhatsApp" (therapist).

### In the app only (therapist)
Request, confirmed, changed, cancelled, request cancelled, expiring soon, expired, link paused, message or confirmation not delivered.

## 4. Tests

Only the new features were tested, as asked. No full suite run.

| Check | Result |
|---|---|
| Booking tests (includes 21 new cases in `BookingMessageCostTest.php`) | 1429 passed, 4 skipped |
| Appointment and architecture tests | 286 passed, 7 failed. These 7 style guards failed before this change |
| Frontend tests for booking, appointments and settings | 438 passed, 7 failed. These 7 date-dependent calendar tests failed before this change |
| Type check | 1 old error in `calendarDefaults.tsx` |
| Frontend build | Built and in place |

The frontend test run was done before the computer restarted, on the same code. A rerun after the restart could not start most test files under this computer's Node 18.

### Browser, phone width

| Check | English | Arabic |
|---|---|---|
| New patient: cancel without an account, while waiting and after acceptance | pass | pass |
| Accepted message carries the two file number values | pass | pass |
| Returning: popup, copy link, WhatsApp link, no booking message | pass | pass |
| Therapist move and cancel: "Patient not told", cleared after pressing | pass | pass |
| Child: WhatsApp link goes to the guardian | pass | pass |
| Patient account: book (popup) and cancel | pass | pass |
| Two changes, then "Please contact the clinic" | pass | pass |
| Setting visible in therapist settings | pass | pass |
| Real 5-minute wait: two moves gave one message, none in the first minute | pass | not run |

No page scrolled sideways and no console errors. The therapist's move and cancel were sent through the app's API, then checked on screen. The message log hides values, so the file number itself is checked by a unit test. "Changed back" and "within 2 hours" are unit tests only.

## 5. Before going live

1. Submit the four templates in `docs/whatsapp-booking-templates.md` to Meta. The accepted template changed. Remove the expired template in Meta.
2. Run migration `2026_12_13_000005_add_booking_notice_state`.
3. The queue worker must run delayed jobs, or changed and cancelled messages will not leave.
4. On the local dev database, the same `migrate` also applied another task's pending subscription migration (`2026_12_13_000004`). I left it.

## 6. Choices to check

- With patient updates off, new patients get only the old "confirmed" message. Change and cancel messages are not sent.
- New patients can cancel from the link but cannot change.
- A patient cancelling their own booking gets no WhatsApp.
- Cancel from the public link still works when the therapist is read only. Only the account is blocked.
- "Patient not told" is shown on the calendar page only.
- Bookings made before this change have no saved "last told" state, so their first change is always reported.
