# Online Booking Overnight Run Log

Run start: 2026-10-04 00:08 (local, EEST). Starting HEAD: eb17f5ae56236d8eee84731febcbec7a5e06905e on branch booking-appointment. Working tree was clean at start. No Part B work existed, so T6 Part B starts from scratch.

Test database: therapist_testing_booking (already exists). Test command: docker exec -e PEST_DB_DATABASE=therapist_testing_booking myproject-app-1 php artisan test ...

## Standing note
The saved preference "run only the changed feature's tests, at the end" is overridden for this run by the explicit instruction to run the full suite excluding Browser twice per task.

## Progress

- 00:10 T6 Part B started.
- 00:55 T6B: lock, token, matcher, confirm service, CreateBookingRequestAction, repository, bindings, audit catalog, AuditLogService withoutActor, AppointmentService bySystem written. 42 pending route tests pass. Next: direct confirm, matcher, lock and shared tests, concurrency.
- 01:35 T6B: concurrency suite (tests/Concurrency, 9 tests, real processes) green with the lock. Lock-removed proof run: BookingLockService acquire and assert both turned into no-ops, 8 of 9 tests failed with over booking (capacity 1 pending: 6 created, capacity 3 pending: 8 created, capacity 1 direct: 6 confirmed, capacity 3 direct: 7 confirmed, mixed: 8, edge 45: 2, two locations: 4, lock-proof test failed). Lock file restored, sha256 identical to before the edit, no TEMPORARY marker left. (BookingLockService is a new untracked file, so a sha256 comparison stands in for "git diff is clean".) Test database back to zero rows after both runs.
- 02:10 T6B: full run 1: 4678 passed, 8 skipped, 1 failed (AppointmentInterfaceTest pinned create() to one parameter, mine, fixed). PatientProfilePageTest 368 did not fail in this run.
- 02:50 T6B: full suite excluding Browser, run A: 4679 passed, 8 skipped, 0 failed (19128 assertions). Run B: identical, 4679 passed, 8 skipped, 0 failed (19128 assertions). PatientProfilePageTest line 368 did not fail in any run after the first.
- Decisions: Patient and GuardianPatient are models, scanner excludes them, so no allowlist line for them (comment only). New allowlist lines: AppointmentService and IAppointmentClock in the two new Booking files. New test suite "Concurrency" added to phpunit.xml and tests/Pest.php (shared test config, needed for real commits). Idempotency unique violation is not caught (lock makes it unreachable). Pint run on changed files.
- Review first in the morning: CreateBookingRequestAction (order of checks), BookingConfirmationService, the AppointmentService and AuditLogService optional parameters, tests/Concurrency.
- 02:55 T6B committed: 8cb1fcdc T6(booking): request creation and direct confirm (Part B). Finished.

## T5 public booking flow
- 02:56 T5 started.
- 04:10 T5: built. Routes /book/{slug}/... outside {locale}, BookingPublicPage middleware (flag 404, tl_locale cookie, ?lang switch, noindex, no-referrer, no-store), controller, ResolveBookingLinkAction, BookingPublicPageService, BookingFlowState, 12 Blade views, lang en and ar, public/css/booking/booking.css, 52 flow tests.
- Decisions: plain CSS instead of Tailwind (Vite build artifacts are not tracked, a Tailwind entry would make every render depend on a build; reason in the T5 recon). One phone field (LB only today). No therapist photo column, initials shown. Unknown and reset slugs get one identical 404 page. Done page keeps the first result in the session so a replay shows the same screen. The manage link is shown but its page is T9 (404 until then).
- Shared code change (small, spec named): ApplySecurityHeaders no longer overwrites a Referrer-Policy a page already set, so booking pages can send no-referrer (spec 13.7, 15.4.8). Other pages unchanged.
- Bug found by tests and fixed: ConvertEmptyStringsToNull turned the empty honeypot into null, which first read as "bot filled it".
- Test counts, full suite excluding Browser: run A 4731 passed, 8 skipped, 0 failed (19701 assertions); run B identical.
- Review first: Arabic copy in lang/ar/booking.php (needs a native read), the visual look (no browser available here, markup and CSS checked by rendering tests only), controller outcome mapping.
