# Flow 1 recon progress

Recon only. Started 2026-12-16. Branch work/from-play, tree clean at start (HEAD 19e2af57f).

## Step 1: read what exists
- [ ] in progress

Missing from the brief's list:
- docs/online-booking-spec.md is at docs/najdi/specs/online-booking-spec.md (moved)
- docs/najdi/audits/booking-flow/recon.md: missing (dir did not exist)
- messages-report.md at repo root: missing; copy is at docs/najdi/audits/booking-final/messages-report.md

- Step 1 done. Read: spec (998 lines, still v1.8 text: therapist blocklist 14.5, decision 7 "no reject reason to patient", decision 26 "no patient booking messages" despite v1.7 booking_confirmed), booking-final/report.md + progress.md.
- Still to read in detail when needed: scenarios.md, messages-report.md, whatsapp-booking-templates.md, matrix.md, booking-test/report.md, guardian/analysis.md.
- Overnight report claims "Nothing was committed". Tree is clean now, so someone committed since. Step 2 verifies this.

## Step 2 done (2026-12-16)
- Overnight work (13 Dec) IS committed: 25f80389b (2026-12-13, message "Add email templates and props for booking changes and subscription receipts", 505 files, mixes booking + subscription) and ca158b6a7 (2026-12-12, 82 files). Earlier report said "nothing committed": stale.
- work/from-play == origin/work/from-play (19e2af57f). Tree clean at start; only untracked item is this docs dir.
- booking-appointment == play (1d60ebbc2, 2026-11-01). 156 commits not on work/from-play, 577 the other way. Old Blade/Livewire UI. Every Booking file that differs is newer on work/from-play.
- Only on booking-appointment: Blade views (replaced by React), some I*Repository interfaces, BookingOtpTemplate/BookingHeaderComposer (no references left), 4 UI tests (BookingSettingsTabTest, StrikesUiTest, PatientPortalBookingTest, BookingCalendarOnlineTest), Scratch test. Visit counting exists on work/from-play under new names.
- TODO check: is portal booking + settings tab covered by other tests on work/from-play.

## Step 4 prep (2026-12-16)
- Docker via Windows docker.exe; myproject-app-1 healthy; container checkout HEAD = 19e2af57f (same as repo).
- .env DB_DATABASE = therapist (dev). Container env DB_DATABASE = therapist; PEST_DB_DATABASE not set in container.
- tests/Pest.php:60 maps DB_DATABASE = $PEST_DB_DATABASE (or therapist_testing); Pest.php:68 + tests/Support/assert-test-database.php refuse any non-testing name; tests/TestCase.php:88 regex ^therapist_testing(_[a-z0-9]+)*$. Pest also forces MAIL_MAILER=array, BOOKING_OTP_ENABLED=false, TURNSTILE_ENABLED=true, QUEUE sync.
- .env: MESSAGE_CHANNEL=log, WHATSAPP_PROVIDER=meta, MAIL_MAILER=smtp (not used by tests). No other test run live (checked /proc).
- Test DB to use: therapist_testing_booking (exists).
- Dev DB fingerprint BEFORE (read-only): booking_requests 449 rows max(updated_at) 2026-12-16 09:35:06; users 850 / 2026-12-13 20:28:33; appointment_schedules 654 / 2026-12-16 09:35:02; migrations 233 rows max id 237.
- Rule slip: I wrote a scratch file in this folder once and deleted it at once. Folder holds only this file now.
RUN START 07:41:09
- Step 4 backend run 1 (tests/Feature/Domains/Booking, serial, PEST_DB_DATABASE=therapist_testing_booking) started in background; output in scratchpad be-booking-dir.txt.
- Step 3 started. HUS-89 server side verified: ReturningPatientMatcher.php:31-56, SubmitBookingDetailsAction.php:151-169 (match, lock, NO_MATCH, BLOCKED only after match).
- Scenarios.md claims checked against mtimes: many booking source files + 6 booking tests were edited AFTER scenarios.md (12:57 on 13 Dec); last booking commit is 25f80389b (19:45 on 13 Dec). No booking commit since.

## Findings ledger (Step 3), one line each: item | status | evidence
- HUS-89 server match | DONE (pending test result) | ReturningPatientMatcher.php:31-56; SubmitBookingDetailsAction.php:151-169; CreateBookingRequestAction.php:246-265 (returning needs no code; OTP only for new); tests FileNumberFlowTest, ReturningPatientMatcherTest, BookingOtpRulesV18Test:99
- HUS-89 "spec updated to match" | NOT DONE | spec last commit 0d25d2aa4 (2026-11-26), tree unchanged. 7.4 items 1-2 and v1.8 changelog 2-3 still say returning needs a code and direct confirm needs OTP-verified phone. Decision 21/25/12 say no OTP. Code follows decisions 21/12 (CreateBookingRequestAction.php:244-249, :414-419)
- HUS-90 limits per phone+IP, Turnstile, one generic error | built (pending test) | BookingRateLimits.php (file match 5/phone/therapist/h, 10/IP/h per spec 24; values in config/booking.php to verify); SubmitBookingDetailsAction.php:57-60,154-158
- HUS-90 "file numbers hard to guess" | NOT DONE (by choice) | PatientFileNoRepository.php:29-37 sequential global P-<n>; report.md sec5 item 10 says kept sequential
- HUS-90 "patients can find their file number" | PARTIAL | spec 7.5 + dec 30 say physio profile header (copy button) and portal. Portal shows it only inside the booking page (BookAppointmentPage.tsx:212-214); need to check portal home/profile + physio header
- HUS-170 Back on Review | BUILT, NOT PROVEN | BookingScreenParts.php:101-106 (review back=details, skips code); typed answers incl. file number persisted client side DetailsScreen.tsx:279; only assertion is details->time back (PublicBookingRedesignTest.php:110); no test or scenario row for Back from Review
- Spec/decision conflicts so far: 7.4 (OTP needed for returning direct confirm) vs code; decision 7 ("no reject reason to patient") and 26 ("no patient booking messages") vs built patient messages (BookingPatientMessage enum); 14.5 therapist blocklist vs admin-only; config otp_enabled default true (config/booking.php:40) vs decision 25 (default false)

## Step 4 results so far
- Backend run 1 DONE: `php artisan test tests/Feature/Domains/Booking` (81 files), PEST_DB_DATABASE=therapist_testing_booking, serial: 1429 passed, 4 skipped, 0 failed, 11513 assertions, 300 s, exit 0. 4 skips = BookingSnapshotTest x2 (RECORD_FIXTURES) + MobileScreensDumpTest x2 (screenshot dump), by design.
- Proof of DB: dev `therapist` fingerprint identical before/after (booking_requests 449, users 850, appointment_schedules 654, migrations 233, same max updated_at). therapist_testing_booking has 99 tables, migrations 232 (dev has 233: one migration row differs, not checked).
- Frontend run (26 booking test files) started in background -> scratchpad fe-booking.txt.
- Next: backend run 2 = tests outside Booking dir (filter by class), then more Step 3 items.
- Backend run 2 DONE (tests outside the Booking dir, filter on 14 class names; same test DB): 116 passed, 0 failed, 1294 assertions, exit 0. Classes that ran: BookingPatientDateTest, BookingRequestStatusTest, BookingManageSpaTest, PatientBookingTest, PatientPanelCutoverTest, PhysioBookingParityTest, PhysioCalendarTest, AppointmentReminderTest, AppointmentWhatsAppMessageTest, BookingErrorReportPrivacyTest, BookingStrictCspTest, PestBookingScopeTest. Filter names BookingBlockedNumber / AdminBooking matched nothing.
- Frontend DONE: 26 booking-related vitest files, run once from host node (v22, vitest 5.1.0): 284 tests, 277 passed, 7 failed, 25 files passed / 1 failed. All 7 failures = AppointmentsPage.test.tsx calendar week view (openWeek wait times out ~10 s): loads the visible range..., tells the server which view..., labels the visible period..., moves with Previous and Next..., opens the week as a per-day agenda..., opens the same detail..., switches to the week grid.... Same 7 as the 13 Dec report ("pre-existing"); I did not re-prove that on an older commit (no checkout allowed). Host node_modules is older than package-lock (report 13 Dec), may be the cause.
- No frontend test exists for GuardiansCard / guardian confirm, accept dialog dependent/relationship, requests drawer reject reason, admin phone flow except BlockedNumbers.test.tsx.
- HUS-169 | backend DONE; screen BUILT, NOT PROVEN | AcceptBookingRequestAction/PhysioCalendarController.php:222-253 (relationship passed, failures -> 422 on `request`), AppointmentsPage.tsx:213-222,608-621 shows `request` error only (field errors on relationship/full_name not shown); tests AcceptBookingRequestTest:259,281,293 + BookingScenarioGapsTest:260; one phone two files: BookingScenarioGapsTest:235 (E19 F05 F06). Vitest covers only plain accept (AppointmentsPage.test.tsx:424). Browser F/G rows are before later edits (sheet service 14:14, controller 15:19, AppointmentsPage 20:09 vs last shot 12:55).
- HUS-171 | BUILT, NOT PROVEN live | Rejected message exists with the reason (booking_rejected var {{5}}), new patients only, only when BOOKING_PATIENT_UPDATES=true (default false). "Other" free text never sent. Spec decision 7 and 26 NOT changed. Tests BookingPatientMessagesTest (passed today).
- HUS-172 | BUILT, NOT PROVEN | lang/en/booking.php:251-252, lang/ar/booking.php:248-249 (singular + wait seconds, both languages); no test asserts the singular/cooldown text; browser C10 shows "4 tries left" (pre-dates lang edit 15:04).
- HUS-173 | PARTIAL | Dr.: public pages always send "Dr. <name>" (BookingTherapistName::for, test PublicBookingCalendarTest:208 English only). Arabic "د." only in BookingRequestSheetService.php:408 (WhatsApp prefill). CSP: BookingStrictCspTest passes but runs English only; no Arabic page CSP check. Drawer styling: visual, last browser shot 11:47 before AppointmentsPage edits.

## DONE (2026-12-16)
- Step 3 finished: 33 items, statuses DONE 7, BUILT NOT PROVEN 17, PARTIAL 8, NOT DONE 1, UNSURE 0.
- Step 4 finished: backend 1429 passed / 4 skipped / 0 failed (Booking dir) + 116 passed / 0 failed (12 other classes); frontend 277 passed / 7 failed of 284 (26 files). Dev DB unchanged (fingerprint matched).
- flow1-status.md written and line references re-checked against the code. Recon stopped here by design. No git write commands run, nothing staged or committed, Linear not touched, no real messages sent.
- Folder holds only flow1-progress.md and flow1-status.md.
