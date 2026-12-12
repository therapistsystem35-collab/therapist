# Online booking test report (HUS-81, HUS-91)

Date: 2026-12-12. Branch: work/from-play.

Run 1 (4 PASS, 31 BLOCKED) stopped at Turnstile and at the redacted OTP. Run 2 (this update, 2026-12-12 17:40 to 18:55 local time) re-ran the 31 BLOCKED cases with two temporary local-only changes. Both were removed again (proof in section 8).

## 0. Run 2 summary

- All cases: **35 = 28 PASS, 2 FAIL, 5 BLOCKED**. The 31 cases re-run in run 2: **24 PASS, 2 FAIL (A7, C6), 5 BLOCKED (B1, D2, E3, F4, F5)**.
- **The human check (Turnstile) was NOT tested.** It was switched off locally (`TURNSTILE_ENABLED=false` in `.env`) for this run only. Nothing here says whether Turnstile works.
- Provider safety: **PASS**. Before testing, app and queue both reported `services.message_channel=log` and bound `IMessageChannel` to `LogMessageChannel`. Every browser context aborted and recorded any request to `graph.facebook.com` or `twilio.com`: **0** happened. The new part of `laravel.log` and the queue log have 0 matches for facebook or twilio. The OTP and `booking_confirmed` WhatsApp messages went only to `storage/logs/messages-2026-12-12.log`.
- Email: `BookingRequestMail` jobs ran and finished through the `.env` mailer, which is the Mailtrap sandbox. That inbox was not opened, so only "the email job ran" is verified.
- One unintended external page: the "Add to Google Calendar" link was opened once by the test helper (accounts.google.com sign-in page). This was not Meta or Twilio, and no data was sent.
- Served build: another session rebuilt the frontend twice during the run (manifest at 17:47 and 18:25). At 18:25 one page load got a 500 "Vite manifest not found" while the build was being replaced. That G step was run again once the build was back (200). Cases before 17:47 ran on the older build. No rebuild was done by this run.

### How run 2 was done

- Browser: Playwright Chromium on the WSL host (`/home/user/playwright-verify`), base `http://localhost:8080`. Evidence per stage is in `evidence-*.json`.
- Temporary change 1: `TURNSTILE_ENABLED=false` added to `.env`, then `config:clear` and a restart of queue, reverb and scheduler.
- Temporary change 2: `app/Domains/Automation/Channels/LogMessageChannel.php` also logged the code (`local.otp_code`) only when `app()->environment('local')` and the template is `verification_code`. The test read codes from `messages-2026-12-12.log`.
- Seed: `booking.demo@example.test` was not in the dev DB (read-only check), so `BookingDemoSeeder` was run once (it only inserts, and stops if its rows exist). Therapist id 106, link `DMXP-7K2R`, Demo Clinic Hamra (capacity 1) and Demo Clinic Verdun (capacity 2).
- Second therapist (D5): link `9CPN-3T5U` belongs to user 4 (`physio@example.com`). D5 used that therapist's demo patient Sarah (file `DEMO-P001`, +961 70 000 222), found read-only. No login to that account was needed.
- Rate limits are per phone and per IP. Each browser context sent its own documentation-range address (203.0.113.x / 198.51.100.x) as `X-Forwarded-For`, which the app trusts from the private-range nginx peer. Per-phone limits were not bypassed; when a phone hit its limit (G returning), the run waited until the limit cleared.
- Data was made up (+961 70 000 0xx, names starting with "Test") or came from the seeder (Layla 71 555 001). Note: +961 70 000 003, used only to receive a B3 code (no request), is also the phone of a seeded demo patient of therapist 4.

## 1. Run 1 summary (kept)

- Message log channel: **ported and tested**.
- Running app and queue: **PASS** — both report `services.message_channel=log` and resolve `IMessageChannel` to `LogMessageChannel`.
- Pre-browser safety check: **PASS** — no ngrok, cloudflared, similar tunnel process/container, public/tunnel URL setting, or locally configured Meta callback was found. `APP_URL` is local-only.
- Tracked database-dump check: **PASS** — the requested `git ls-files` command returned no `.sql`, `.dump`, `.backup`, or database `.bak` file. A history filename scan found only `docker-compose.yml.bak`, not a database dump.
- Browser cases: **4 PASS, 0 FAIL, 31 BLOCKED** (35 numbered cases).
- Provider monitoring: **PASS** — zero Meta or Twilio browser requests, zero failed browser requests. The only console error was the expected 404 response while deliberately opening the invalid booking link in A1.
- Focused test: **11 passed, 45 assertions** on `therapist_testing_booking`.

The owner accepted the three non-booking Meta paths and asked that they remain unchanged. No WhatsApp Artisan command was run.

The browser run was limited by Turnstile: both therapist login and public phone submission remain at the human-check boundary in headless Chromium. The test brief says not to bypass Turnstile. In addition, `LogMessageChannel` intentionally redacts OTP variables, so a correct browser OTP cannot be recovered from `messages.log`. Cases after phone verification or requiring therapist login are therefore BLOCKED, not failed.

## 2. Case table (updated with run 2)

| Case | Result | What happened | Screenshot |
|---|---|---|---|
| A1 | PASS | Active link opened; an unknown link showed a clear “no longer active” page. | `A1-active-link.png`, `A1-wrong-link.png` |
| A2 | PASS | Existing disabled booking link showed “Online booking is off for now” with contact actions and no booking controls. | `A2-disabled-link.png` |
| A3 | PASS | Run 2. Time off for Verdun over the whole booking window (12 Dec to 12 Jan, "Keep them and add the block"): the location screen showed Verdun as a disabled button with "No online times available", and Hamra as "Soonest". With Verdun set to "Not offered", the flow skipped the location step and opened Hamra's times ("Step 1 of 4"). Saving an offered location with no weekly hours is refused (422 "Add weekly hours before turning booking on…"), so that is not a way to get "no times". | `A3-location-verdun-no-times.png`, `A3-one-location-auto.png`, `A3-time-off-form.png`, `A3-time-off-confirm.png`, `A3-settings-verdun-off.png`, `A3-settings-save-no-hours.png` |
| A4 | PASS | Run 2. Hamra, 22 Dec 14:00 picked, then "Change location" to Verdun: no time selected, day back to the first free day (13 Dec), Continue disabled. | `A4-hamra-picked.png`, `A4-after-change-location.png` |
| A5 | PASS | Browser slots matched the 09:00–17:00 working hours and the partial block through 15:17: Dec 18 offered 15:30 and 16:00 only; unavailable days were marked. | `A5-new-time.png` |
| A6 | PASS | Run 2. Therapist added a manual 60 min appointment ("Test Manual Walkin", Hamra, 17 Dec 10:00). Public times that day: new patients (60 min) lost 9:30, 10:00, 10:30; returning (45 min) lost 9:30, 10:00, 10:30; 9:00 and 11:00 stayed. | `A6-manual-appointment-form.png`, `A6-calendar-after.png`, `A6-public-after.png` |
| A7 | FAIL | Run 2. Back from Code to Details keeps name and phone (correct). Back on the Review step does nothing: it goes to `/code`, which sends a verified visitor straight back to Review (bug 1). The data is kept, but the only way back from Review is the "Change" links. | `A7-code.png`, `A7-back-from-code.png`, `A7-review.png`, `A7-back-from-review.png` |
| B1 | BLOCKED | Run 2. Invalid numbers ("123", "12345678") rejected with "That does not look like a valid mobile number. Please check the number and the country code." (correct). The "country not allowed" part cannot happen locally: `BOOKING_ALLOWED_COUNTRIES` is not set, which means every country (`*`). Changing it was out of scope. | `B1-invalid-number.png`, `B1-invalid-number-2.png` |
| B2 | PASS | Run 2. The correct code passed (C1, D1 and others). Five wrong codes: "…4 tries left" down to "…1 tries left", then the 5th sent the user back to Details with "Too many wrong tries. Please ask for a new code." The code field is gone, so the real code can no longer be used. | `B2-code-screen.png`, `B2-wrong-1.png`, `B2-wrong-5.png`, `B2-correct-after-lock.png` |
| B3 | PASS | Run 2. Entered the correct code 323 s after it was sent (valid 5 min): "That code has expired. Please ask for a new code." | `B3-expired-code.png` |
| B4 | PASS | Run 2. After sending: "New code in 0:59" and the link is aria-disabled (an early click did nothing). After 60 s "Send a new code" goes back to Details, where Send code sent code 2, then code 3. The 4th send: "Too many codes asked for. Please try again in about 57 minutes, or call the clinic." (3 per phone per hour). | `B4-countdown.png`, `B4-limit.png` |
| C1 | PASS | Run 2. New patient "Test Cone Newpatient", Hamra 16 Dec 11:00: code, review, "Request sent / The clinic will contact you to confirm the time." On the calendar it is a faded "(request)" item, not an appointment. | `C1-code.png`, `C1-review.png`, `C1-done.png`, `C1-calendar-pending.png` |
| C2 | PASS | Run 2. While C1 was pending, 16 Dec no longer offered 10:30, 11:00, 11:30 at Hamra (new and returning). The same times were also gone at Verdun (one therapist). Seeded requests made without a code are unverified and hold no time, as the config describes. | `C2-new-hamra-16dec.png`, `C2-returning-hamra-16dec.png` |
| C3 | PASS | Run 2. The request is in the Booking requests drawer. In-app notification: "Test Cone Newpatient wants to book an appointment on Wed, Dec 16 at 11:00 AM…". Queue ran `NotifyTherapistOfBookingRequestJob` and `BookingRequestMail` (DONE). The email went to the Mailtrap sandbox and was not opened. | `C3-requests-drawer.png`, `C3-notifications.png` |
| C4 | PASS | Run 2. Accept (no choice needed): appointment 581, 16 Dec 11:00, source `online_booking`. On the calendar the event has the globe icon, the online style and the title "11am · Test Cone Newpatient · Online booked". A `booking_confirmed` message was written to the message log only. | `C4-after-accept.png`, `C4-calendar-online-badge.png`, `C4-appointment-detail.png` |
| C5 | PASS | Run 2. New-patient request with Layla's phone ("Test Dthree Someonenew"). The accept dialog said "This number belongs to your patient Layla Demo. TheraLink never creates a second account for one number." and offered "Book for Layla Demo (DEMO-LAYLA)" or "Create as dependent". Booked for Layla: request linked to patient 78, the therapist still has 2 patients (no duplicate). | `C5-drawer.png`, `C5-accept-choices.png`, `C5-accept-link-existing.png`, `C5-patients-list.png` |
| C6 | FAIL | Run 2. Rejected a verified request (Hamra 21 Dec 10:00) with reason Other, "Test reason: clinic closed that morning". The reason is stored, 9:30/10:00/10:30 came back on the public page, and the manage link says "Not confirmed". **No patient message was logged.** The app does this on purpose (the dialog says "The patient is not notified from this step"), so this is a difference from the brief, not a code bug (section 4). | `C6-reject-dialog.png`, `C6-after-reject.png`, `C6-slot-free-again.png`, `C6-manage-after-reject.png` |
| D1 | PASS | Run 2. Returning (71 555 001 + DEMO-LAYLA), Hamra 20 Dec 09:00: code, Review shows the masked name "La***a D.", then "Your appointment is confirmed / It is in the clinic's calendar." Appointment 582 is on the calendar. | `D1-returning-details.png`, `D1-review-masked-name.png`, `D1-done-confirmed.png` |
| D2 | BLOCKED | Run 2. A phone with two files could not be made through the screens: accepting a request as "Create as dependent" fails (bug 2). Also, the public flow has no list of files to choose from: the patient types the file number, and Review shows that file's masked name ("La***a D.", "Te***t C."). | `D2-accept-dependent.png`, `D2-accept-dependent-error.png` |
| D3 | PASS | Run 2. Layla's phone, wrong file, "Continue as a new patient", name "Test Dthree Someonenew": code, then "Request sent" (pending, type new). The first try was refused with "You already have a request waiting" because the seeded request for that phone was still pending. The therapist rejected that seeded request, then D3 went through. | `D3-continue-as-new-details.png`, `D3-someone-new-pending.png` |
| D4 | PASS | Run 2. Unknown phone (70 000 020 + TEST-NOPE) and a known phone with a wrong file (71 555 001 + WRONG-1) got the same answer: "We couldn't find a file with these details. Please check both numbers and try again, or continue as a new patient." No code is sent before a match. "Continue as a new patient" led to a pending request. | `D4-unknown-phone.png`, `D4-known-phone-wrong-file.png`, `D4-pending-done.png` |
| D5 | PASS | Run 2. Therapist 4's patient (70 000 222 + DEMO-P001) on DMXP-7K2R got the same "We couldn't find a file…" answer. | `D5-other-therapist-patient.png` |
| D6 | PASS | Run 2. md5 of Layla's `patients` row and `users` row was the same before D1 and after D1, D3 and C5 (`updated_at` unchanged). The md5 of all therapist 4 patients was also unchanged. | none (read-only DB check) |
| E1 | PASS | Run 2. Two browsers at Review for the same last place (Hamra, capacity 1, 18 Dec 09:00), submitted together. One got "Request sent". The other got "This time was just taken" with 10:00, 10:30, 11:00 offered. One request in the DB. | `E1-a-review.png`, `E1-b-review.png`, `E1-a-result.png`, `E1-b-result.png` |
| E2 | PASS | Run 2. Double click on "Send request" (18 Dec 14:00): one done page, one row in the DB. | `E2-after-double-click.png` |
| E3 | BLOCKED | Run 2. Upcoming limit (correct): with 2 upcoming bookings for Layla, the next try showed "Booking limit reached / You already have 2 upcoming bookings with Dr. Booking Demo…". Daily limit not testable: the settings screen has no daily limit control (`booking_settings.daily_cap` exists only in the DB). | `E3-upcoming-limit.png` |
| E4 | PASS | Run 2. The therapist pressed "Block this number" on the 70 000 020 request ("This number is blocked from online booking."). That phone then booked again: after the code, "Online booking is not available / Online booking is not available for this number. Please contact the clinic directly." No reason shown. | `E4-block-number.png`, `E4-blocked-phone.png` |
| F1 | PASS | Run 2. C1's manage link: "Your booking / Confirmed / Your appointment is booked" with date, place and length. | `F1-manage-link.png` |
| F2 | PASS | Run 2. D1's link (20 Dec): Cancel appointment, confirm page "Cancel this appointment? The clinic is told right away…", "Yes, cancel", then "Your appointment is cancelled. The clinic has been told." 09:00 on 20 Dec was offered again. | `F2-manage-before-cancel.png`, `F2-cancel-confirm.png`, `F2-cancelled.png`, `F2-slot-free-again.png` |
| F3 | PASS | Run 2. Cutoff set to 72 h in settings. Returning booking at Verdun 14 Dec 14:00 (under 72 h away): no cancel action, and "This appointment starts in less than 72 hours, so it can no longer be cancelled here. Please contact the clinic." | `F3-inside-cutoff.png`, `settings-F-setup.png` |
| F4 | BLOCKED | Run 2. A booking whose time has passed needs waiting. Dragging one into the past on the calendar (the F3 booking, to 10 Dec) set it to `completed`, so its manage link says "This appointment is completed / The clinic marked this visit as done", not "has passed". | `F4-move-to-past-attempt.png`, `F4-manage-after-move-to-past.png` |
| F5 | BLOCKED | Run 2. No reminder exists at booking time (`reminder_job_id` and `reminder_sent_at` empty, 0 `appointment_reminder_messages` rows for these appointments). Reminders are sent later by a scheduled batch, so "scheduled once" can only be seen at send time, which needs waiting. | none (read-only DB check) |
| G1 | PASS | Run 2. One new ("Test Gone Arabic", Verdun 23 Dec 09:00, pending) and one returning (P-0012, Verdun 23 Dec 10:00, confirmed, appointment 585) booking in Arabic, from landing to done. Every screen: `lang=ar`, `dir=rtl`. Latin text found was only data (therapist, clinic, street and patient names), the "AR" chip, the "Dr." title and "Google" in "Add to Google Calendar". No English UI copy. | `G-new-ar-390-1-landing.png` to `G-new-ar-390-7-done.png`, `G-returning-ar-390-1-landing.png` to `G-returning-ar-390-7-done.png` |
| G2 | PASS | Run 2. The same two bookings at 390 x 844: no horizontal overflow on any of the 14 screens (scrollWidth 390), nothing cut off in the screenshots. One item to check by hand: in the full-page Review capture the sticky action bar covers the consent box, which may only be a capture effect. | same as G1 |
| G3 | PASS | Run 1 and run 2: no Meta or Twilio requests. Run 2 failed requests: one `rum/web-vitals` beacon cut by a page change. Console errors: only the 422 answers in A3 and D2. | `browser-evidence.json`, `evidence-*.json` |

## 3. Bugs (run 2, none fixed)

1. **Back on Review does nothing** (A7, medium). `app/Domains/Booking/Presentation/BookingScreenParts.php` `progress()` sends Back from `review` to `code`. Once the phone is verified, `/code` redirects back to `/review`.
2. **"Create as dependent" cannot be accepted** (D2, high). The React accept dialog in `resources/js/spa/pages/physio/AppointmentsPage.tsx` sends only `choice` and `full_name`. The server answers 422 "Pick how the account holder is related to the patient." The dialog has no relationship (or note) field and shows no error; it just stays open. A therapist cannot add a child or relative from a booking request.
3. **"1 tries left"** (B2, low). The wrong-code message has no singular form.
4. **Misleading cooldown message** (seen in A7, low). After Back from Code to Details, Send code within 60 s says "Too many codes asked for. Please try again in about 1 minutes, or call the clinic." after a single code, and the user cannot return to the still valid code screen. Wording, and "1 minutes".

Observations, not counted as bugs:
- The React Booking requests drawer is plain unstyled text. It shows no phone, WhatsApp or Call actions and no owner hint, although `lang/en/booking.php` has strings for them. Not compared with main in this run.
- Moving an online booking into the past on the calendar sets it to `completed`. The request row keeps its old date (14 Dec) while the appointment is on 10 Dec.
- 4 CSP warnings (`script-src-elem`, inline) for `/book/DMXP-7K2R?lang=ar` during the G runs. Cause not established; one of those loads was the 500 page served while the build was being replaced.
- Arabic screens keep the "Dr." title in Latin script.

## 4. Cases the app does not have

- **C6, message to the patient on reject**: by design the app does not message the patient. The manage link shows "Not confirmed".
- **D2, a list of files to choose from**: the public flow asks for the file number instead; Review shows the masked name of the matched file.
- **E3, daily limit**: no settings control (`daily_cap` has no UI).
- **B1, refused country**: the local allowlist is every country (`*`).
- **F5, reminder at booking time**: none is created then; a scheduled batch sends reminders later.

## 4a. Data created in the local dev DB (run 2)

All for therapist 106 (`booking.demo@example.test`), made through the screens unless noted:
- `BookingDemoSeeder` (run by command): therapist 106, link DMXP-7K2R, 2 locations, hours, day off 19 Dec, patient 78 Layla Demo, requests 15 and 16.
- Booking requests 17 to 27 (names start with "Test"):
  - 17 accepted: appointment 581, new patient 79 "Test Cone Newpatient", file P-0012.
  - 18 rejected, with a reason.
  - 19 accepted directly: appointment 582, later cancelled by the patient.
  - 20 pending; its number +961 70 000 020 is blocked.
  - 21 accepted for Layla: appointment 583.
  - 22, 23, 24, 26 pending. 24 is "Test Dtwo Child", whose dependent accept failed.
  - 25 accepted directly: appointment 584, dragged to 10 Dec and now `completed`.
  - 27 accepted directly: appointment 585.
- Seeded request 16 (Layla) was rejected with "Time no longer available". Seeded request 15 (Rami) is still pending.
- Appointment 580: manual "Test Manual Walkin", Hamra 17 Dec 10:00.
- 1 blocked number (`booking_blocked_phones`).
- Settings changed and put back through the screens:
  - Verdun time off 12 Dec to 12 Jan: removed.
  - Verdun "Not offered": switched back on.
  - Max upcoming 2 to 5 and cancel cutoff 12 to 72 h: back to 2 and 12. The DB shows `max_upcoming_per_phone=2`, `cancel_cutoff_hours=12`, both locations offered.
- Side data:
  - In-app notifications.
  - OTP rows.
  - Redis rate-limit keys, for example +961 70 000 014 (B4), 012 (B2), 001 and 010, which expire within the hour or day.
  - Lines in `storage/logs/messages-2026-12-12.log`, including the temporary `local.otp_code` lines with codes for made-up numbers.

## 5. Existing test results

Backend: all of `tests/Feature/Domains/Booking/`, run with `php artisan test tests/Feature/Domains/Booking` in container `myproject-app-1`, sequentially.
- `.env` database: `therapist`. Test database: `PEST_DB_DATABASE=therapist_testing_booking`. They differ, and the name guard in `tests/Support/assert-test-database.php` accepts it.
- No other test process was running before either run.
- Run 1: 1267 passed, 0 failed, 4 skipped, 11102 assertions, 429 s.
- Run 2: 1267 passed, 0 failed, 4 skipped, 11102 assertions, 292 s.
- The 4 skipped tests were not identified.
- `Batch4ValidationFixesTest.php` was not run: its booking mention is about patient profile rules.
- Output tails: `backend-run-1.txt`, `backend-run-2.txt`.

Frontend: vitest, 22 test files (`lib/booking/*`, `BookingTab`, `CalendarBookingFields`, `PatientBookingModal`, `BookingStrikesCard`, `settings/booking/blockDate`, `settings/booking/logic`).
- 22 of 22 files passed, 234 of 234 tests passed, 0 failed, 0 skipped, 24.5 s.
- Output tail: `frontend-run.txt`.

These counts predate the log-channel port. They come from the two earlier test-running agents; the saved output tails are the evidence.

Focused post-port test:
- Command: `PEST_DB_DATABASE=therapist_testing_booking php artisan test tests/Feature/Domains/Booking/BookingOtpDeliveryTest.php` in the app container.
- Result: **11 passed, 45 assertions, 0 failed**, 10.56 s.

## 6. Browser evidence and remaining blockers

- Screenshots and the reusable Puppeteer run are under `docs/najdi/audits/booking-test/`.
- `browser-evidence.json` records each URL/title/language/direction, viewport overflow, console errors, failed requests and provider requests.
- Run 1 note: finishing the blocked cases needed Turnstile off and a readable OTP. Run 2 did that temporarily (sections 0 and 8).
- Run 2: Playwright scripts were kept in the session scratchpad. Screenshots are in this folder. `evidence-*.json` holds per-stage URLs, overflow, console errors, failed requests and provider requests.

## 8. Run 2 restore proof

Recorded before any change (copies and hashes in the session scratchpad):
- `.env` sha256 `0a210dedc25f7106a6ab043dcd4acd82198e8ea726dbeeae91fd3ba676b3e407`
- `app/Domains/Automation/Channels/LogMessageChannel.php` sha256 `c4f4a5cf76873c229f5ee114abeb5149c4de20ea347dd49b873a7202cde2bb21`
- 591 file hashes: the two above, the 5 other uncommitted files of the other session, `status-check.md` and every file under `last-css/`.
- `git status --short` sha256 `2290c3e4…405e`, `git diff` sha256 `8284cf77…195e`.

After restore (the files were copied back from the byte-for-byte copies, then `config:clear` and a restart of queue, reverb and scheduler):
- `.env` and `LogMessageChannel.php`: the same sha256 as above. `TURNSTILE_ENABLED` line and the `local.otp_code` block are gone.
- `sha256sum -c` of all 591 recorded entries: **ALL OK**.
- `git diff` of the 5 files that were modified at the start: sha256 `8284cf77cc3d3367d733f6e39b3ec22d1dfaaa55a0a686e6caa400b416d9195e`, the same as the full baseline diff.
- Full `git status` and `git diff` hashes are **not** equal to the baseline (now `2ccf6f29…5132` and `6ab9d1c6…865d`). The extra entries come only from another session (Codex) that edited files during the run: `.claude/settings.json`, `.gitattributes`, `.gitignore`, `CLAUDE.md`, `.graphifyignore`, `resources/js/spa/pages/booking/screens/*`, `resources/js/spa/pages/patient/components/*`, `resources/js/spa/styles/*.css`, `resources/js/spa/components/booking/`, `resources/js/spa/components/patient/components/`, `scripts/ui-debt.sh`, `tests/Unit/Architecture/page-markup-ceilings.php`. This run did not touch any of them.
- Config read after restore: app `services.turnstile.enabled=true`, queue `services.turnstile.enabled=true`, both `services.message_channel=log`, config not cached. The public page bootstrap says `"turnstileEnabled":true`.
- Files changed by this run in the end: only `docs/najdi/audits/booking-test/*` (this report, new screenshots and `evidence-*.json`).

## 7. Booking commits missing from `work/from-play`

None besides the log-channel functionality ported in this working tree. `git cherry -v work/from-play booking-appointment` reports only two non-patch-equivalent commits, and neither is a booking commit:

- `afb215882` — `soem docs`
- `1d60ebbc2` — `Stop tracking production database dumps`

They were listed for audit completeness and were not ported.
