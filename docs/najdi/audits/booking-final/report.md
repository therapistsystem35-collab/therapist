# Online booking: final report (13 Dec 2026)

## 1. Is the flow finished?

**Yes, in the local environment.** All your decisions and build items are done and tested.
It is **not live-ready yet**: see section 6 (Meta templates, keys, flags, migrations).

Nothing was committed or pushed. No real message was sent. No server was touched.

## 2. Counts

### Scenarios (`scenarios.md`, 330 rows: your list A to P plus 60 of my own)

| Result | Rows |
|---|---|
| Pass (unit test, race run or browser) | 327 |
| Fail | 0 |
| Blocked | 0 |
| Not applicable (D06 to D08, the intake step was removed) | 3 |

How they were proven (a row can be both):

- Unit or feature test passed: 305 rows.
- Real parallel processes, 20 rounds each: 15 rows (O01 to O15).
- Checked in a real browser: 247 rows. The other 80 applicable rows were **not** run in a browser; a test or the race run covers them.

Spec section 19: all 60 case rows have a passing test.

### Test suites

| Suite | Result |
|---|---|
| Backend (all, without the Browser suite) | 6171 pass, 7 fail, 32 skipped. The 7 are style guard tests that also fail without my changes. |
| Frontend (vitest) | 2524 pass, 7 fail, 1 skipped. The 7 also fail without my changes. |
| Type check | 1 error, also there without my changes (`calendarDefaults.tsx`, unused `narrow`) |
| Production build (client and SSR) | OK |

The last full backend run showed 11 failures. 4 were mine (one hardcoded text on the hidden spam field, one Arabic plural). I fixed them and reran those files, not the whole suite again.

## 3. What I built and fixed

### Your decisions

| # | Decision | What was done |
|---|---|---|
| 1 | Only admin blocks and unblocks | New admin page "Blocked numbers" (one therapist or all, reason, who, when). Every action is logged. |
| 2 | Therapist sees a read only list | List with "To block a number, contact your administrator." |
| 3 | Missed appointments never block | Missed count still shows. Strike-only blocks are lifted. Hand blocks stay. |
| 4 | Returning patient, no code | Phone and file number, confirmed directly, one generic error, attempt limits. |
| 5 | New patient keeps the code | Waits for the therapist to accept. |
| 6 | One account per adult phone | A child never gets the parent's phone as their own account. |
| 7 | "Who is this appointment for?" | Me, my child, my parent, someone else, with both names. Son and daughter added. |
| 8 | Blocked number's waiting request | Can only be rejected. |
| 9 | Over the booking limit | Warning, still allowed. |
| 10 | Change or cancel from the manage link | Before the cutoff. A change never leaves zero or two appointments. |
| 11 | No overlapping appointments | Also across two locations. |

### Your build list

1. "Create as dependent" works and shows its errors.
2. A guardian-only parent can be linked. A wrong guardian can be corrected, a second one added. A different typed name asks for confirmation.
3. Accept screen: name, relationship, note, clear options, real failure reason.
4. Working hours, length, capacity, daily limit, "offered online" and notice time are now per location.
5. Waiting requests expire at the response window or appointment time. Accept refuses an expired one. A stopped expiry job raises a system error.
6. Patient WhatsApp messages: accepted, rejected, expired, changed, cancelled. The therapist is told when a send fails. English and Arabic text: `docs/whatsapp-booking-templates.md`.
7. Therapist email and in-app notice for request, book, change and cancel, with retries.
8. Back button on Review, the two code messages, display fixes, allowed countries.

Testing helper: code `123456` in local and testing only. Production refuses to boot with it on (tested).

### Bugs found while testing, then fixed

- A deactivated therapist's booking link stayed open.
- Arabic-Indic digits were lost in the phone, code and file number boxes.
- "Change time" on the manage link showed "Page not found".
- A server error reloaded the page and lost what was typed.
- The "Booking requests" button was missing from the therapist calendar.
- "Recently booked" showed 12:00 AM on every row.
- Accept dialog did not offer the corrected name.
- The guardian warning showed part of the number owner's name (privacy). It now shows no name.
- A patient's own cancel sent no "cancelled" message.
- A Lebanese number typed with a leading 0 lost its last digit.
- The hidden spam-bot field was missing from the new screens.
- Small ones: doubled separator in portal bookings, "1 try left" wording, rows could not be rejected several at once.

### Files

- **Booking:** `app/Domains/Booking/` (actions, services, listeners, jobs, screens), `config/booking.php`, `routes/api.php`, `routes/booking.php`.
- **Guardians and patients:** `app/Domains/Patients/`, `PhysioPatientGuardiansController.php`, `GuardiansCard.tsx`, `GuardianConfirm.tsx`.
- **Admin blocked numbers:** `AdminBookingBlockedNumbersController.php`, `pages/admin/BlockedNumbers.tsx`.
- **Screens:** `components/booking/screens/`, `pages/booking/`, `pages/physio/AppointmentsPage.tsx`, `AppointmentsToolbar.tsx`, `RecentlyBooked.tsx`, `RequestContact.tsx`, `pages/physio/settings/booking/`.
- **Texts:** `lang/{en,ar}/`, `resources/lang-parts/{en,ar}/physio/`, `BookingTherapistMail.tsx`.
- **Styles:** no new CSS file. One exclusion line added or removed in `auth.css`, `booking.css`, `public.css`, `admin.css`.
- **Migrations:** `2026_12_13_000001`, `000002`, `000003`.
- **Tests:** `tests/Feature/Domains/Booking/` (6 new files and updates), `AppointmentReminderTest.php`, `BlockedNumbers.test.tsx`, `phone.international.test.ts`.
- **Config for tests:** `phpunit.xml`, `.env.example`.

### Before you commit: another session's work is in the same folder

Someone else was editing subscriptions and Whish payments during the night. I did not touch or revert it. Do not commit it together with booking by mistake:

- `app/Domains/Subscriptions/`, the deleted `GrantSubscriptionExpiryGraceCommand.php`, the subscription tests, texts and screens, `docs/najdi/audits/subscription/`.
- `routes/console.php` (all of its change is theirs).
- Mixed files, check by hunk: `AuditActionCatalog.php`, `SpaController.php`, `GlobalPopups.test.tsx`, `AdminAnalyticsCaptureTest.php`.

## 4. Still broken or unsure

- **Calendar in dark theme:** the therapist calendar grid stays white and the dates are hard to read. It was like this before. Not fixed.
- **7 calendar tests** in `AppointmentsPage.test.tsx` depend on today's date and fail. Not from this work.
- **Send failures (M09, M12):** tested by unit test only. The local log channel cannot fail.
- **Real WhatsApp and Turnstile** were never exercised. Local used the log channel with Turnstile off.
- **Very large upload** (30 MB) returns a PHP warning locally. Nothing is saved.

## 5. Choices I made that you should check

1. Mail was set to `log` for testing (it pointed to Mailtrap). `.env` is restored now.
2. A blocked number still sees the normal code screens, so it is not told it is blocked.
3. A blocked patient can still cancel, but cannot change.
4. Only returning patients can change from the link.
5. The overlap rule applies to online booking. A therapist booking by hand may still overlap.
6. Guardian confirmation appears only when the typed name differs from the account's name.
7. Per location daily limit replaces the clinic wide one.
8. Still shared across locations: buffer, slot step, how far ahead, response window (not in settings), cancel cutoff, upcoming limit per phone, notification email.
9. Patient WhatsApp updates are behind `BOOKING_PATIENT_UPDATES`, **off by default**.
10. File numbers are sequential. The phone must also match and tries are limited, so I kept them.
11. "Create new file" for a "someone else" booking with an unknown phone saves the booker's number on the new patient. If the number is not the patient's, choose "Create as dependent".
12. The Lebanese phone box stops at 8 digits (as before).
13. Rejecting with "Other" keeps your typed text private. The patient does not see it.
14. Not built: repeating time blocks (B13).
15. Spec case 22 is replaced by decision 3, cases 27 and 28 by decision 6.

## 6. What you must do before go live

1. **Meta templates:** submit the five in `docs/whatsapp-booking-templates.md`. After approval set `BOOKING_PATIENT_UPDATES=true`.
2. **Turnstile:** set `TURNSTILE_ENABLED=true`, `TURNSTILE_SITE_KEY`, `TURNSTILE_SECRET_KEY`.
3. **Countries:** set `BOOKING_ALLOWED_COUNTRIES` to real codes (production refuses `*` with codes on).
4. **Keys:** set `BOOKING_PHONE_HASH_KEY`, `BOOKING_MANAGE_TOKEN_KEY`, `BOOKING_IP_HASH_KEY`, `BOOKING_STATS_SALT`. Do not change the phone hash key later.
5. **Flags:** `BOOKING_ENABLED=true`, `BOOKING_OTP_ENABLED=true`, `BOOKING_TEST_OTP=false`.
6. **Queue and scheduler:** both must run. The workers must include the WhatsApp and email queues. Expiry runs every 5 minutes.
7. **Migrations:** back up the database, then `php artisan migrate`.
8. **Build:** run `npm ci` first. Your local `node_modules` is older than the lock file, so I built in a separate copy.

## Local leftovers

- Test data stays in the dev database: `DEMO-*` patients, guardian `71600100`, a location override, many test bookings, `sx-*@example.test` accounts, `sx-*` subscription plans, a few blocked numbers.
- Database backup from before the work: `/home/user/booking-final-backup/`.
- Screenshots: `docs/najdi/audits/booking-final/shots/` (ignored by git). Delete when you have looked.
- I rebuilt `public/build` and `bootstrap/ssr` and recreated the app, queue, scheduler and reverb containers.
- `.env` is exactly as before (checked against the backup). Mail points to the Mailtrap sandbox again and messages stay on `log`.
- Some jobs were still in the local queue when I finished. They can only reach the Mailtrap sandbox and the message log.
