# Online Booking T8 Recon: Notifications and the Reminder Window

Date: 2026-10-04. Spec v1.2.1 sections 5.5, 12 (12.1 to 12.3), 13.1, edges 27 to 30, 46.

## Inputs

1. The events the booking Actions already dispatch (T9, T10) and the ones T8 adds: request created, confirmed directly, accepted, rejected.
2. `IMessageChannel` (WhatsApp, or `LogMessageChannel` with `MESSAGE_CHANNEL=log`), `NotificationService` for in-app notices, Laravel Mail, `booking_settings.notify_email`.
3. `AppointmentReminderService` (`arm()`, `armFixedTime()`, the claim mechanism) and the private `sanitizeReminderVariables()`.

## Design

1. **Events to messages.** The Actions dispatch events after commit (`DB::afterCommit`). `BookingNotificationSubscriber` maps each to `BookingNotificationService`, which queues `SendBookingPatientMessageJob` (patient WhatsApp: tries 3, backoff 10 and 30 seconds, final failure to `failed_jobs`) and writes the therapist side through `BookingTherapistNotifier` (in-app notice always, queued Mailable when `notify_email` is on). Every handler is wrapped so an exception is reported and never undoes or breaks the booking (edges 29 and 30).
2. **Patient messages** (`BookingPatientMessageService`): received (new request), accepted (confirmation), rejected (therapist reject, expired, void with the fixed system texts of spec 12.1). Variables: 1 first name, 2 date, 3 time, 4 therapist, 5 location (or the reason for rejected), 6 manage link (or the clinic phone for rejected). All through `WhatsAppVariableSanitizer` (200 character cap). Template SIDs are env driven per message and language in `config/services.php`, empty by default. With a real channel and no SID the job fails (failed_jobs, in-app note to the therapist to call the patient). With `MESSAGE_CHANNEL=log` it is only logged.
3. **Reminder window rule** (spec 12.2), decided when the confirmation job runs:
   1. `AppointmentReminderService::reminderSendTime()`, new, public, read only. It follows `arm()` and `armFixedTime()` and returns the instant the reminder would go, or null when it would not send at all (feature off, locked out, global WhatsApp reminders off, no patient, no contact, not scheduled, already sent, fixed time with no time or already passed).
   2. Send time in the future: send `booking_accepted`, the reminder fires later as usual.
   3. Send time now or already passed: `sendNowAndMarkSent()`, new: sets a fresh job id (the delayed job armed at create then steps aside), claims the row, sends the normal reminder message, marks it sent through the existing retry logic. Every later path skips a row with `reminder_sent_at`, so no second reminder. If it cannot send (returns false) the patient still gets `booking_accepted`. If the send itself throws, the claim is released, the reminder is re-armed through the normal path and the job retries.
   4. Reminders that would not send at all: `booking_accepted` only.
4. **Shared sanitizer.** `WhatsAppVariableSanitizer` in `app/Domains/Automation/Support/`, extracted from the reminder code. The reminder calls it with no length cap, so its output is byte for byte what it was: proven by a test that runs the old algorithm (copied into the test) against 300 generated inputs and the fixed samples.
5. **Therapist email.** Three queued Mailables (`BookingConfirmedMail`, `BookingRequestMail`, `BookingCancelledByPatientMail`), one shared Blade view (HTML and text), English and Arabic. They carry the patient name, date, time, length, location, new or returning, and one button to the Appointments page. Never a phone, intake or identity data. Tries 3, backoff 30 and 120 seconds.
6. **In-app.** Four new `SystemNotificationType` cases (booking request, online booking, booking cancelled, booking message not sent). Sender and recipient are both the therapist (decision 11).

## Decisions

1. **Manage link in messages.** The plain token is not stored, but messages sent after a therapist accept, or after the patient's browser is gone, need it. The token is now derived from the request uuid with an HMAC under the app key (`BookingTokenService::forRequest()`, 48 characters), stored only as its sha256 as before. The done screen and the WhatsApp message therefore carry the same link. This replaces the random token T6 made. It stays a 288 bit secret, never stored or logged in plain. Anyone with the app key could derive a link, which is the same trust as the encryption of every other secret here.
2. **Patient language.** Requests carry no language column (spec 16.5, and no schema change was allowed). The language of a patient message is Arabic when the patient's name contains Arabic letters, English otherwise, and the other language's template is used when one is missing. Flagged for review: a stored language per request would be better.
3. **Therapist email language.** There is no per user language column, so the therapist's "panel locale" is the app locale (`config('app.locale')`, English by default). Flagged for review for the same reason.
4. **The test channel.** Booking feature tests set `MESSAGE_CHANNEL=log` (a `beforeEach` for `tests/Feature/Domains/Booking` in `tests/Pest.php`), because the sync queue in tests runs the message jobs inline and no SID is configured. Tests of the real send path set the channel and the SIDs themselves.
5. **Events are dispatched by the Actions, not the services**, so a rolled back confirm or accept sends nothing.

## Risks

1. The reminder window decision happens when the job runs, a moment after commit. A queue backlog of minutes could make a "future" send time into "now" by then. The rule is evaluated at send time on purpose, so the outcome stays correct.
2. `reminderSendTime()` duplicates the branching of `arm()` and `armFixedTime()`. Both are covered by tests that compare the answers, but a future change to one must touch the other.
3. The Arabic patient and email copy is mine and needs a native read. The WhatsApp template wording itself belongs to the Meta approval.
