# Booking A to Z: progress

Continue from here. Branch `work/from-play`. Never commit/push/checkout/stash/reset.
Single agent (task rule 7). Run `graphify query` before searching; `graphify update .` after code changes.

## Safety state
- Backups outside the repo: `/home/user/booking-final-backup/` (`env.original` = .env before this work, `therapist-before-*.dump` = dev DB).
- `.env` changed for testing: MAIL_MAILER=log (was Mailtrap SMTP), TURNSTILE_ENABLED=false, plus test flag later.
  **Restore at the end:** `cp /home/user/booking-final-backup/env.original .env` then recreate app/queue/scheduler/reverb.
- Containers: `docker compose -f docker-compose.yml -f docker-compose.local.yml up -d --no-deps app queue scheduler reverb`.
- Tests: `docker exec -e PEST_DB_DATABASE=therapist_testing_booking myproject-app-1 php artisan test tests/Feature/Domains/Booking`.

## Plan (tick when done AND verified)
All items 1-16 done. Result, counts, choices and go-live steps: `report.md`. Per-ID results: `scenarios.md`.

## Log
- 2026-12-13 01:1x: safety checks, backups, mail to log, Turnstile off. Read matrix, guardian analysis, booking-test report.
- 01:5x: item 1 done (config booking.test_otp + guard + .env.example; test still to write). Item 2 backend + admin page + therapist read-only written (migration 2026_12_13_000001); NOT yet migrated/tested.
- 01:46: NOTE another session is editing this checkout (subscription files, docs/najdi/audits/subscription/). Not mine: do not touch or revert.
- 01:46: items 2-6 written and migrated on dev (000001, 000002): admin blocking, returning direct confirm, overlap, booking-for, guardians (therapist card + confirm step). Containers recreated with test .env.
- Tests must run with: -e BOOKING_TEST_OTP=false -e BOOKING_ALLOWED_COUNTRIES='*' -e TURNSTILE_ENABLED=true -e MAIL_MAILER=array (container env beats phpunit.xml).
- 02:0x: items 2-7 written; migrations 000001-000003 on dev; tests/Feature/Domains/Booking 1277 pass, 4 skipped. [~] = written, new per-ID tests still to add. Next: 8-12.

- Items 9+10 (patient messages) done and tested: BookingPatientMessagesTest (M01-M09, M19, F20, J03, H06) + BookingNotificationsTest = 42 pass. Templates: docs/whatsapp-booking-templates.md. BUG-6 also fixed in SendBookingConfirmedWhatsAppJob. Reject dialog copy is flag aware.
- Next: 8 (job-stopped alert), 11 (change/cancel from link), 12, 13-16.
- Item 8 done: BookingExpiryWatchdog (+BookingExpiryWindowTest, 8 pass).
- Item 11 done (backend+screen): ChangeAppointmentByPatientAction, /booking/{token}/change, ManageChange screen, therapist notice+email (kind 'changed'), PatientChangeBookingTest 19 pass. Needs i18n:export, type check, vite build, browser check.
- Next: 12, 13-16.
- Item 12 done: singular "1 try left", cooldown says "a code was just sent" with seconds, request drawer shows phone/WhatsApp/Call/file on this number. Back on Review already goes to Details.
- Build: local node_modules is older than package-lock (fullcalendar 6 vs 7), so build/tests run in a copy in scratchpad/build with npm ci. 7 AppointmentsPage.test failures also happen on committed HEAD.
- Fixed during scenarios: deactivated therapist's link stayed open; Arabic-Indic digits lost (phone box, code box, file number). Gap tests: BookingScenarioGapsTest 68 pass, BookingGuardianScenarioTest 7 pass.
- Next: race harness (O), browser (P), scenarios.md, full suite, report.
- Race harness O01-O15: 20/20 each. Booking suite 1402 pass, 4 skipped (fixture/screenshot tests).
- scenarios.md written (generator: session scratchpad scen/gen.py). Added: recently booked list (G20), blocked flag on calendar (L07).
- Browser (screenshots in shots/, gitignored): patient journeys EN/AR desktop+phone, returning, guardian child, change, cancel, therapist, admin, patient panel. Found and fixed: manage-link "Change time" showed Page not found (missing SPA route); a server 500 reloaded the page and lost typed data; doubled separator in portal bookings.
- Running now: asset rebuild, full backend suite. Left: rebuild once more (portal separator), rerun A20/A19/I09 browser checks, report.md, graphify update, restore .env + recreate containers.
- Final: G19 and P06 rerun PASS. Full backend 11 failures -> 4 mine fixed and rerun; 7 guard failures pre-existing. vitest 7 pre-existing. `.env` restored, containers recreated, graphify updated. Nothing committed.
