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
- 04:15 T5 committed: 85843247 T5(booking): public booking flow. Finished.

## T7 pending sheet, accept and reject, calendar
- 04:16 T7 started.
- T7 note: I truncated BookingServiceProvider.php by mistake mid-task and restored it with git show HEAD (no other git commands). Contents identical to HEAD, no loss.
- 07:10 T7: built. BookingRequestPolicy (real), AcceptBookingRequestAction, RejectBookingRequestAction (single and bulk), BookingPatientResolver, update branch in BookingConfirmationService, BookingRequestSheetService (live conflicts), BookingRequestsSheet Livewire component and view, calendar placeholders, Online booked badge (class, detail payload, modal row, legends), BookingCapacityProbeService and the "Save anyway" warning in the manual modal, "Reject all with message" on blocks (TODO(T7) removed). Tests: accept 22, reject 14, sheet and calendar 25, manual warning 9, 3 more concurrency tests (parallel accepts, accept vs reject, accept vs submits).
- Decisions: SlotQueryData::$isRecheck (no min notice and no "booking enabled" switch when re-checking an existing request, otherwise the spec's accept re-check refuses every request answered inside the notice window and edge 11 breaks). Expired requests answer "expired", status flip left to T10. Another therapist's request answers "already handled". Slot is checked before any patient file is created. Inline style in the modal moved to form-modal.css (architecture guard).
- Shared code touched: ManagesAppointmentBooking (capacityWarning, probe call, saveAppointmentAnyway), Appointments page (placeholders, badge class), AppointmentDetailPayload (isOnlineBooked), appointments-calendar.js (two small edits, not runnable here), appointments css files, form-modal.css, appointment-detail-modal view, PhysioSettingsBookingTab (reject all). All additive.
- Test counts, full suite excluding Browser: run A 4808 passed, 8 skipped, 0 failed (20076 assertions). First attempt had 3 failures of mine (allowlist line, inline style guard, an old T2 test asserting the absent Reject all button), fixed. Run B identical to A after one run showed an unrelated flaky Mockery failure in SendMonthlyNeglectedCases command test (passes alone three times, nothing to do with booking; the rerun was clean with identical counts).
- Review first: AcceptBookingRequestAction and BookingPatientResolver (creates users and patients), the CSS for the badge (not visible to tests), the JS edits.
- 07:15 T7 committed: 3a424c68 T7(booking): pending sheet, accept and reject, calendar placeholders, Online booked badge. Finished.

## T9 manage link and patient cancel
- 07:16 T9 started.
- 08:20 T9: built. Manage page /booking/{token} with all states (pending, confirmed, passed, rejected with reason, expired, cancelled, closed, gone), 7 day window, confirm step, CancelBookingRequestByPatientAction, CancelAppointmentByPatientAction, AppointmentService::cancelByPatient, invalidateKeepingClaim (clearJobIdUnlessClaimed) used by the therapist cancel and the patient cancel, events AppointmentCancelledByPatient and BookingRequestCancelledByPatient for T8, AppointmentStatusSource::Patient, audit events registered, 25 tests, Arabic strings.
- Decisions: see the T9 recon. Notably: no new migration (source column is varchar(20) no check), a "passed" appointment page shows no actions but never 404s, a cancelled appointment link lasts 7 days.
- Test counts, full suite excluding Browser: run A 4837 passed, 8 skipped, 0 failed (20293 assertions); run B identical.
- Review first: the cancel actions (they change appointment status without a logged in user), the claim behavior change in AppointmentService::cancel for therapists (spec 13.8 says it applies there too), Arabic copy.
- 08:25 T9 committed: df009afa T9(booking): manage link page, patient cancel paths, reminder claim fix. Finished.

## T10 expiry, void sweep, purge
- 08:26 T10 started.
- 09:00 T10: built. ExpireBookingRequestsAction and job (expiry filters expires_at IS NOT NULL, void sweep for locked out therapists, per request lock and row lock, event after commit once), PurgeBookingRequestDataAction and job (30 days, name and intake, OTPs older than 24h), IBookingRequestSweepRepository, scheduler entries (every 5 minutes, daily 03:15, withoutOverlapping, onOneServer), 3 audit events registered, events BookingRequestExpired and BookingRequestVoided for T8, 21 time travel tests.
- Decisions and a flag for review: phone_e164 stays after a purge (spec only names name and intake, and removing it needs a schema change that was not made). Purge keeps updated_at so the manage link window does not reopen.
- Test counts, full suite excluding Browser: run A 4864 passed, 8 skipped, 0 failed (20417 assertions); run B identical.
- Review first: whether phone_e164 should be purged too.
- 09:05 T10 committed: 3138f706 T10(booking): expiry, void sweep and purge jobs with scheduler entries. Finished.

## T8 notifications
- 09:06 T8 started.
- 11:10 T8: built. WhatsAppVariableSanitizer (reminders switched, byte identical proven against the old code), AppointmentReminderService::reminderSendTime() and sendNowAndMarkSent(), BookingPatientMessageService and SendBookingPatientMessageJob (received, confirmation with the window rule, rejected, expired and void texts), BookingTherapistNotifier (in-app always, 3 queued Mailables en and ar when notify_email is on), BookingNotificationService and subscriber, events dispatched after commit by the Actions, template SIDs env driven and empty by default, 4 new in-app notification types, 29 booking notification tests and 23 reminder window and sanitizer tests.
- Decisions to review first: (1) manage token is now derived from the request uuid with an HMAC under the app key so messages after an accept can carry the link, replaces the random token from T6; (2) patient message language is chosen from the name script (no language column exists), therapist email language is the app locale (no user locale column); (3) booking feature tests run with MESSAGE_CHANNEL=log via a beforeEach in tests/Pest.php, because the sync queue runs message jobs inline.
- Not done by design: no real Twilio template exists yet, so nothing is sent for real until SIDs are set (all empty). The Arabic copy needs a native read.
- Test counts, full suite excluding Browser: run A 4916 passed, 8 skipped, 0 failed (20731 assertions); run B identical.
- 11:15 T8 committed: 1828d32a T8(booking): notifications, shared WhatsApp sanitizer, reminder window rule. Finished.

## T11 strikes and blocklist
- 11:16 T11 started.
- 12:40 T11: built. AppointmentStatusChanged event (Appointments domain, after commit from updateStatus), SyncStrikeForAppointmentAction and listener (7 day window to the minute, removal when moved off missed, edge 40), ResetStrikesAction, BlockPhoneAction, UnblockPhoneAction, repositories extended, 5 audit events registered, UI in the pending sheet, a Blocked numbers card on the Booking tab, and PatientBookingStrikes on the patient profile. 30 tests.
- Decision to review: the blocklist cannot show a number again (only the HMAC is stored), so the card asks for a note. Strike management lives in the patient profile and the sheet; a number at the limit cannot submit so the profile is where it is found.
- Test counts, full suite excluding Browser: run A 4956 passed, 8 skipped, 0 failed (20872 assertions); run B identical.
- 12:45 T11 committed: eca8cf24 T11(booking): strikes and blocklist. Finished.

## T13 intake step and mapping
- 12:46 T13 started.
- 13:40 T13: built. Intake step 6 in the public flow (all fields optional, Skip for now, off when the therapist turned it off), BookingIntake sanitizer and mapper, intake encrypted on the request for pending and direct routes, mapping into pmh, referral_medication and note only for a patients row the accept created, intake summary in the pending sheet, Arabic strings, 23 tests.
- Decisions to review: pain area is a checklist of 18 body regions, not a drawn body map (needs JS and an asset, no browser here); "created" is decided before the call for linked users because PatientService returns a reloaded row (wasRecentlyCreated is always false there).
- Test counts, full suite excluding Browser: run A 4979 passed, 8 skipped, 0 failed (21043 assertions); run B identical.
- 13:45 T13 committed: e8e70369 T13(booking): intake step and mapping on accept. Finished.

## T12 patient portal booking
- 13:46 T12 started.
- 14:35 T12: built. Patient panel page BookAppointment (404 when flag off, patients only), BookingPortalService (bookable therapists, own bookings), CreateBookingRequestAction::executeForPortal (no bot check or OTP, viewer's own phone, same transaction and limits), portal variants of both patient cancel actions with an ownership check, link from the reports page, source patient_portal, 19 tests.
- Decisions to review: the portal books with the profile phone and requires consent; the page is English only (the patient panel has no Arabic); the slot listing rate limit is consumed per render.
- Test counts, full suite excluding Browser: run A 4998 passed, 8 skipped, 0 failed (21113 assertions); run B identical.
- 14:40 T12 committed: 130ee04d T12(booking): patient portal booking. Finished.

## T14 hardening
- 14:41 T14 started.
- 15:50 T14: done. Edge case matrix (all 47 mapped to tests, 5 gaps filled), link pause notification for the therapist (was missing, edge 33), audit presentation for all 19 section 21 events with Patient shown as Patient and a System / Patient actor filter split, booking redaction in the presenter, Arabic and RTL tests (key parity, placeholders, 11 pages rtl, logical CSS, emails), staging QA checklist, spec section 26 (v1.2.2).
- Test counts, full suite excluding Browser: run A 5077 passed, 8 skipped, 0 failed (22032 assertions); run B identical.

## Summary for the morning

All ten tasks are committed on booking-appointment, nothing was pushed or merged. BOOKING_ENABLED is still off by default everywhere. No real WhatsApp, SMS or email was sent, and the dev database was never touched (all runs used therapist_testing_booking).

Review first, in this order:
1. Open decisions that need you: patient message language is guessed from the name script and therapist email language is the app locale (no language columns); phone_e164 stays after a purge; the manage token is now an HMAC of the request uuid instead of random.
2. AcceptBookingRequestAction, BookingPatientResolver and CreateBookingRequestAction (they create users, patients and appointments), and the AppointmentService / AuditLogService optional parameters.
3. Shared files I touched: ApplySecurityHeaders (Referrer-Policy), tests/Pest.php and phpunit.xml (Concurrency suite and a log channel beforeEach for booking tests), AppointmentRepository::updateStatus (new event), ManagesAppointmentBooking (capacity warning), the Appointments calendar page, css and js, the patient profile and reports pages, the System Activity actor filter, the Notifications system type enum.
4. Things no test could check: how any page looks (no browser), the calendar badge and placeholder CSS, the two small calendar JS edits, all Arabic wording, real WhatsApp templates.
5. Known flaky test outside booking: SendMonthlyNeglectedCases command test failed once in one run (Mockery log expectation), passes alone and in the rerun.
6. Not done by design: see docs/najdi/specs/online-booking-staging-qa-checklist.md.
- 15:55 T14 committed: 3dd4964c T14(booking): hardening, edge case sweep, audit presentation, Arabic and RTL pass.


# Review pass

Started 2026-10-04 (local, EEST) on branch booking-appointment, starting HEAD b96b6d03, working tree clean. Test database therapist_testing_booking only, dev database not touched, nothing pushed, BOOKING_ENABLED still off by default. The standing note above applies again: the explicit "full suite excluding Browser twice" per part overrides the saved preference to test only the changed feature.

## Part 1 decisions (R1)

- R1.1 Locale: migration 2026_10_04_000002 adds booking_requests.locale varchar(5) NOT NULL DEFAULT 'en' (reversible, tested up and down). The public flow stores PublicLocale::normalize(app locale), which the BookingPublicPage middleware set from the tl_locale cookie or ?lang. The portal stores the app locale of the signed in user's request. Neither users nor therapist_profiles has a locale column, so "the user's locale" in the portal is the request locale (the patient panel is English only today). BookingPatientMessageService reads the stored value, and the name script guessing (BookingMessageText::localeForName) is deleted.
- R1.2 Therapist email locale: no locale or language column exists on users, therapist_profiles or anywhere else except the new booking_requests.locale (checked with information_schema on the test database). So the therapist emails use the application locale (config app.locale). Reported, not changed.
- R1.3 Purge: PurgeBookingRequestDataAction now also nulls phone_e164 (migration 2026_10_04_000003 makes it nullable, down fills '' so NOT NULL can return). phone_hash stays. Candidates also include rows an earlier purge already stripped of name and intake but that still hold a phone. Accepted requests are never candidates (tested with a 400 day old accepted request). A purged request gets no patient message any more (no phone to send to).
- R1.4 Manage token: it was NOT compliant, so it was fixed. It used APP_KEY. Now: dedicated BOOKING_MANAGE_TOKEN_KEY (config booking.manage_token_key, no fallback, RuntimeException when missing or blank, same style as BOOKING_PHONE_HASH_KEY), 48 URL safe characters, only sha256 stored, the page looks up by the hash of the token so the uuid (or the stored hash) alone returns 404, and the token no longer reaches logs: the messages log channel (LogMessageChannel) and LogRedactor (error rows, exception messages, traces, urls) now mask /booking/{40+ chars}. The unused random generate() is removed. .env.example has BOOKING_MANAGE_TOKEN_KEY= (empty). tests/Pest.php sets a test key for every test process, and the concurrency workers get one too.
  - Key rotation: tokens are only ever compared as stored hashes, so every link already handed out (done screen, earlier messages) keeps working. But the confirmation message sent after a therapist accept derives the link again from the uuid, and after a rotation it derives a token that no longer matches the stored hash, so that link answers 404 "gone". Pending requests at the time of a rotation are the ones at risk. Rotate only when no request is pending, or accept that those patients have to use the link from their first message.
  - Also noticed: web server access logs record the path, so /booking/{token} is in nginx logs. That is outside the application and is not changed here.
- R1.5 Tailwind. Finding to read first: the existing public site is NOT Tailwind. The marketing pages, contact page and login use hand written static CSS (public/css/filament/public/home.css, tl-* classes), and resources/css/filament-panel.css says so itself. The only Tailwind entry in the project is the panel one. So there were no Tailwind public layouts or components to reuse. What was reused: the favicon partial, the same Manrope and IBM Plex Sans Arabic font files and preloads, the same palette (blue 207FBF, green 4CAF93, text 1F2A37, page background EBF5EE, navy 0A1F2E) and the 12px button radius, all in a new Vite entry resources/css/booking-public.css (added to vite.config.js, @source limited to resources/views/booking). Secondary text is a slightly darker grey than the site's 6B7280 because these pages put it on the pale green background. The public nav and footer partials were not reused on purpose: they link to the marketing site and their language switch is route based, while booking pages are noindex, no-referrer and switch with ?lang.
  - All 12 views, the layout and 2 partials were rebuilt with utility classes, same markup structure, logical utilities only (ms, me, ps, pe, start, text-start, rtl: variant for the back arrow), mobile first. The selected choice, selected day and disabled day are now either/or class sets plus data-chosen and data-day, and slot buttons have data-slot, so tests no longer read class names. public/css/booking/booking.css is deleted (nothing references it). Physio panel CSS and scoped style blocks untouched.
  - Verified: npx vite build into a scratch outDir (not public/build) compiles the new entry (17 kB, 4.5 kB gzip) and contains the logical utilities, the rtl variant and the turnstile arbitrary variants. Not verified: how it looks (no browser here). In the booking test group Vite is faked ($this->withoutVite() in the existing booking beforeEach in tests/Pest.php). Production and local dev need npm run build (or npm run dev) like the panels already do.
- R1.6 Spec: v1.3. Decisions 16 to 20 added to section 23, items 1, 2, 3 and 7 of section 26 now point to them, changelog entry v1.3 in section 25. Nothing else changed.
- R1 test counts, full suite excluding Browser: run A 5105 passed, 8 skipped, 0 failed (22399 assertions); run B identical.

## Part 2 self review (R2)

- Full report: docs/najdi/audits/online-booking-shared-changes-review.md (one section per item, 12 items plus other shared changes).
- Found and fixed: (1) AppointmentRepository::updateStatus dispatched the status event in an afterCommit callback with no guard, so a listener that could not be built (container error) would have thrown out of a status change that was already saved (calendar drag, no show, auto complete job, cancel). Dispatch is now wrapped with try/catch and report(); a test failed before and passes after. (2) The Concurrency suite was in phpunit.xml, so a plain default run included tests that only work on therapist_testing_booking. Moved to phpunit.concurrency.xml (phpunit.xml is now identical to its pre booking content). Run it with: docker exec -e PEST_DB_DATABASE=therapist_testing_booking myproject-app-1 php artisan test -c phpunit.concurrency.xml (12 passed this pass).
- Confirmed, no change needed: lock line unchanged, Referrer-Policy identical on every other route (route sweep test), AppointmentService::create and AuditLogService::log defaults identical for old callers, capacity warning never blocks and is invisible with booking off, enum only appended, calendar JS passes node --check, Reports page link is the only entry to portal booking so it was kept, BOOKING_ENABLED=false hides every surface (one test each).
- Flaky SendMonthlyNeglectedCases command test: 20 of 20 passed in a loop; no booking commit touched any file it uses; not fixed.
- Test counts, full suite excluding Browser (default run now without the 12 Concurrency tests): run A 5120 passed, 8 skipped, 0 failed (22492 assertions); run B identical. 5120 = 5105 - 12 Concurrency + 27 new tests.

## Part 3 local QA kit (R3)

- database/seeders/BookingDemoSeeder.php: not in DatabaseSeeder, throws in production, throws when BOOKING_PHONE_HASH_KEY or BOOKING_MANAGE_TOKEN_KEY is missing, stops before writing when the demo therapist (booking.demo@example.test) or the link (booking-demo) already exists. Creates one therapist (Starter plan if that plan exists, else a warning), two offered locations (capacity 1 and 2), 09:00-17:00 hours every weekday at both, one whole day block 7 days ahead, one returning patient with a phone, two pending requests, and prints the login, the link and the two manage links (manage links are masked in logs, so the console output is the only place). 5 tests in BookingDemoSeederTest (rows created, slots offered, writes only its own rows and a second run writes nothing, production and missing key refusal, not registered, manage link opens).
- docs/najdi/specs/online-booking-local-qa.md: env lines, backup, migrate (not run), seeder command (not run), URLs, where the OTP code is in storage/logs/messages-*.log, per screen checklist for desktop, phone width and Arabic, calendar badge, pending placeholders, capacity warning, flag off check.
- The migrate and the seeder were NOT run on the dev database. Tests ran on therapist_testing_booking only.
- Tests: tests/Feature/Domains/Booking directory 848 passed (5091 assertions). The full suite was not repeated for R3 (only a seeder, a doc and a test file were added, nothing in app code changed).

## Finish

Branch: booking-appointment. git status: clean before this entry. git log --oneline origin/booking-appointment..HEAD (local ref, nothing fetched; this log's own final commit comes after it):

```
5ccf50b7 R3(booking): local QA kit, demo seeder and manual test steps
6ff8e887 R2(booking): shared code review, guarded status event, concurrency suite out of the default run
2311ba6b R1(booking): request locale, purge phone, manage token key, Tailwind public pages, spec 1.3
```

## Summary: what needs your eyes first

1. **Tailwind premise was wrong.** The existing public site is not Tailwind (hand written CSS under public/css, the panel entry says so). I built the booking pages on a new Tailwind Vite entry using the public site's fonts, palette and radii, but there were no Tailwind public layouts to reuse, and I did not reuse the marketing nav and footer on purpose. Please look at the pages in a browser (desktop, phone, Arabic): nothing visual could be checked here. Run npm run build (or npm run dev) first.
2. **Manage token was not compliant** (it used APP_KEY). Now BOOKING_MANAGE_TOKEN_KEY, add it to your .env before testing. Rotating it breaks the link in any message sent after the rotation for older requests (existing links keep working). Details in the R1 section above.
3. **Real bug fixed in shared code:** a listener that cannot be built could have made a finished status change (drag, no show, auto complete, cancel) throw. Now guarded. Review the 9 line diff in AppointmentRepository::updateStatus.
4. **Default test run:** the Concurrency suite is out of phpunit.xml (it only works on therapist_testing_booking). Run it with -c phpunit.concurrency.xml. Default full run is now 5120 passed, 8 skipped.
5. **Run these yourself:** migrate on the dev DB (3 new booking migrations since T14 included in the pending set), then the seeder, following docs/najdi/specs/online-booking-local-qa.md. Neither was run here.
6. **Still needs a native read or a real device:** Arabic wording, the calendar badge and placeholder CSS, the two calendar JS edits (syntax checked only), real WhatsApp templates (SIDs empty, nothing sent).
7. Decisions to confirm: therapist emails use the app locale (no locale column exists on users or therapist profiles); the portal stores the request locale because the patient panel has no language setting; a purged request is left without phone, name and intake but keeps phone_hash.
8. SendMonthlyNeglectedCases flaky test: 20 of 20 passes, not caused by booking.

## UX rework: Booking settings tab and Requests button
Test database therapist_testing_booking only, dev database not touched. Full suite excluding Browser, run A and run B: 5140 passed, 8 skipped, 0 failed (22668 assertions) both times. Alpine inline x-data (More options, Add time off window, reset modal, copy link) checked in jsdom, no errors. Not checked in a real browser (none available here): layout, widths, RTL, sticky Save bar.

## UX2: link codes, info icons, public page redesign, closed page fix
Test database therapist_testing_booking only. The dev database was only read, to find the closed page cause; no writes, and booking:regenerate-codes was run on the test database only (by the tests). Full suite excluding Browser, run A and run B: 5164 passed, 8 skipped, 0 failed (23566 assertions) both times. Concurrency suite (phpunit.concurrency.xml): 12 passed. `npm run build` succeeds (run in the app container, as before). The (i) icon, the Quick fill menu and the six code boxes with paste and the resend countdown were run in jsdom with Alpine, no errors. Not checked in a real browser (none available here): layout at 360px, RTL look, the tooltip position.

1. **Closed page cause.** In the dev database `booking_settings.enabled` was false until 10:33:35 (audit event 122), although the hours had been saved earlier. The switch on the Booking tab is part of the form and only counts after "Save changes", so the tab showed it on while the saved value was off. The public page follows what is saved, so it was correctly closed. No bug in the gate, the slug lookup, the subscription guard or config (config not cached, BOOKING_ENABLED true). The new "Your booking page" status line says this ("Changes not saved yet") and every other reason.
2. **Link codes.** Links are `XXXX-XXXX` (no 0, O, 1, I, L), case insensitive. Change link is gone (ChangeBookingSlugAction and its tests removed, audit names kept). Older name links move to a code on the next save of the Booking tab or with `php artisan booking:regenerate-codes` (refuses production without --force) and 301 from the old name.
3. **No therapist photo exists** in the data model, so the header shows an initials circle. A photo can be added to BookingHeaderComposer and layout.blade.php when a column exists.

## UX3: brand, header, footer, calendar flow, therapist title
Test database therapist_testing_booking only. Full suite excluding Browser, run A and run B: 5191 passed, 8 skipped, 0 failed (23754 assertions) both times. Concurrency suite: 12 passed. `npm run build` succeeds. The calendar (day pick loads times in place, a refused day falls back to the link), the reused public language switcher and the code boxes were run in jsdom, no errors. Not checked in a real browser: 360px, RTL look.

1. **Dev DB incident.** A `php artisan migrate --env=testing` inside the app container ran on the dev database `therapist` and applied the new title migration (batch 20). It was rolled back right away with `migrate:rollback --step=1` (batch 20 held only that migration, the column was empty). The dev DB is back to batch 19, no `title` column.
2. **Brand.** Every colour, radius, shadow and font of the booking pages is a token of the public site (home.css :root): primary #207FBF, secondary #4CAF93, text #1F2A37, muted #6B7280, page #EBF5EE, border rgba(31,42,55,0.1), input border, pale blue and green tints, danger #DC2626, shadow-soft, button 12px/50px with the blue shadow, card 18px, Manrope and IBM Plex Sans Arabic. The panel's #1A6B9E is not used: the patient facing pages follow the public site.
3. **Title.** No title field existed, only the free text reminder display name. Added nullable `therapist_profiles.title` (None, Dr., Mr., Ms., Mrs.) in Profile settings; the reminder display name puts it before the account name and a custom reminder name still wins. Booking pages and booking messages use the same function. With no title, reminder variable 4 is unchanged (tested).
4. **Start times.** The 30 minute rule was not in the engine (unset meant the session length). Now unset is Automatic: every 30 minutes, every 15 under 30 minute sessions. Availability tests updated to the 30 minute grid.

## T15: file number flow, no booking messages, full cleanup (spec v1.6 and v1.6.1)
Test database therapist_testing_booking only. The dev database `therapist` was only read (patient count and file number format, read only transaction). The T15 work is in commits `10f3fdb2` and `26afa497` (built by an earlier session that stopped at its usage limit). The resume session made no git write: its changes (spec v1.6.1, this log section, the resume note, the manifest and one test fix) are uncommitted. Full suite excluding Browser, run A and run B: 5186 passed, 8 skipped, 0 failed (23588 assertions) both times. Concurrency suite: 15 passed (133 assertions). `npm run build` passes (Docker `vite-build` service, the host build cannot write `node_modules/.vite-temp`, owned by root).

1. **Part 1, file number flow.** Returning patients enter phone and file number (trimmed, case insensitive, `P-` optional). Match and direct confirm run in the submit transaction under the lock through `BookingConfirmationService` (actor system, `FollowUp`, normal reminder armed by `AppointmentService::create()`). One neutral no match message for every reason, limits 5 per phone hash per therapist per hour and 10 per IP per hour, then the hour lock. File numbers and phones are not logged or stored on the request; the audit records `file_number` or `otp` as the method. The file number shows on the Physio patient profile with a copy button and in the patient portal. Dev DB: 37 patients, none without a file number; all are `DEMO-*` numbers, matched as typed.
2. **Part 2, no OTP by default.** `booking.otp_enabled` (`BOOKING_OTP_ENABLED`, default false). Off: no code screen, no send, no masked candidate list. `booking_requests.phone_verified` decides who holds capacity: only a pending request whose phone passed a code. 3 submits per IP per day, 1 pending per phone, flood pause at 30 pending, blocklist and strikes.
3. **Part 3, no booking messages.** Patient request received, accepted, rejected, expired and voided sends are gone with their service, job, exception, events, templates and translation keys. `AppointmentReminderService::sendNowAndMarkSent()`, the send time method and the window rule are gone (145 lines). Against the merge base with dev the file differs only by the shared sanitizer (`maxLength: null`, reminder text unchanged) and `invalidateKeepingClaim`. Pending sheet WhatsApp and Call buttons, manage page status texts, reject and expiry send nothing.
4. **Part 4.** Intake removed (columns dropped by a reversible migration, `down()` restores them empty). The Booking tab no longer shows the daily cap, strike limit, upcoming per number, response window or start spacing; columns and defaults stay and tab saves never write them. Therapist photo (512 and 128 WebP, EXIF stripped, `avatars/{therapist_id}/`), QR download, Add to calendar, WhatsApp the clinic, Next available, monthly link visits line.
5. **Part 5.** Dead code, views, keys and tests removed; `BookingServiceProvider` binds only what exists; the Category E allowlist updated; Pint run on every changed PHP file. No static analysis tool is configured in the repo. Local QA guide, staging checklist, edge case matrix and the spec (now v1.6.1) updated.
6. **Migrations added (4, all reversible, run them yourself on dev):** `2026_10_05_000001_add_phone_verified_to_booking_requests_table`, `000002_drop_intake_from_booking_tables`, `000003_create_booking_link_visits_table`, `000004_create_therapist_photos_table`.
7. **Test fix in the resume session.** `PublicBookingCalendarTest` "shows the therapist title" compared the page against the raw name, so a Faker surname with an apostrophe (O'Keefe) made it fail intermittently; it failed once in run A and passed in the next two runs. It predates T15 (UX3). It now compares the escaped name.
8. **Env keys.** Add `AVATARS_DISK=public` locally; production needs `AVATARS_DISK=r2_avatars` and `CLOUDFLARE_R2_AVATARS_BUCKET`. `BOOKING_OTP_ENABLED` stays false unless you want codes. Remove any `TWILIO_WHATSAPP_BOOKING_REQUEST_RECEIVED_*`, `..._ACCEPTED_*` and `..._REJECTED_*` lines from your local `.env`; nothing reads them. The `BOOKING_OTP` template keys stay. Rebuild the app image once for GD with JPEG and WebP (Dockerfile changed).
9. **Needs your decision:** see the Questions list in `online-booking-t15-resume.md` (separate avatars bucket, `therapist_photos` is a new non booking table, Dockerfile.prod rebuild, historical manifests and recon files still mention intake).
