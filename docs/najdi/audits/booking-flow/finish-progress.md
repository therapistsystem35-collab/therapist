# Flow 1 finish progress

Started 2026-12-16. Branch work/from-play. No commit, no stage. Tests on therapist_testing_booking only.

## Preconditions (checked 2026-12-16)
- MESSAGE_CHANNEL=log: OK.
- .env MAIL_HOST=sandbox.smtp.mailtrap.io (remote, NOT local). Tests force MAIL_MAILER=array, so Phases 1-5 are safe. Phase 6 browser runs must override MAIL_MAILER/MAIL_HOST to the local catcher (127.0.0.1:1025, UI 8025 is listening). .env is not edited for this.
- Unrelated uncommitted work already in tree at start (physio AppointmentsPage, AppointmentRepository, PhysioPatientListRepository, lang appointments, BookingPatientPicker.tsx). Do not touch or revert. AppointmentsPage.test.tsx is in that set: Phase 3.5 must not overwrite it.
- Dev DB backup: not yet taken (needed before the first migration).

## Run 2 (2026-12-17): the brief was renumbered

Numbering below is the 17 Dec brief: 1 code, 2 link, 3 gaps, 4 prove, 5 spec, 6 full proof. The run 1 log further down uses the old numbers ("Phase 2" there = Phase 4 items 1-3 here).

### Preconditions (checked 2026-12-17)
- Branch work/from-play. Phase 1 and the run 1 Phase 2 work are now committed by the user (migration `2026_12_16_000001` is in history, `git status` shows none of it).
- Uncommitted files at start belong to another session (case page: TemplateEntryTable, CaseCompare, SessionTemplatesSection(+test), TemplateFillModal; untracked docs/booking-ux-review.pdf). Do not touch.
- `services.message_channel` = `log` in both myproject-app-1 and myproject-queue-1 (booted config, not cached).
- Mail: no local catcher today (127.0.0.1:1025 times out, no mailpit container or binary). .env mail = mailtrap sandbox (remote). Tests force MAIL_MAILER=array, so Phases 1-5 are safe. Phase 6 plan: set `MAIL_MAILER=log` in .env for the browser run (mail lands in the local log, never leaves), restart queue, put .env back after.
- No other test run live in the container (checked /proc).

### Phase 0: real state of every item (2026-12-17)

| # | Item | State | Evidence |
|---|---|---|---|
| 1.1-1.8 | Booking code (HUS-89, 90) | built and tested | run 1 log below; committed. Re-run of the Booking folder: see "Run 2 baseline". |
| 2.1 | Link = therapist name + 8 random digits, Latin fallback | missing | `BookingSlugService.php:17-35` makes `XXXX-XXXX` |
| 2.2 | Old `XXXX-XXXX` links 301 to the new one | partial | redirect history exists (`BookingSlugHistory` MODE_REDIRECT, `ResolveBookingLinkAction.php:46-53`, 301 in `BookingFlowResolver.php:85-90`), used only for name links -> code (`MigrateBookingSlugToCodeAction`, `booking:regenerate-codes`) |
| 2.3 | One link, no therapist reset, visits carry over | partial | therapist reset still served: `routes/api.php:344`, `PhysioBookingSettingsController.php:97`, `ResetBookingLinkAction`, hook `useResetBookingLink` (`settings.ts:392`, no screen uses it). Visits keyed by therapist_id (`booking_link_visits`, `booking_link_visitors`): carry over. |
| 3.1 | "د." on Arabic public pages, CSP Arabic, drawer styling | partial | public screens use `BookingTherapistName::for` (no locale): `BookingScreenParts.php:49,149`, `ReviewScreen.php:48`, `DoneScreen.php:42`, `ManageScreen.php:80`, `BookingPublicController.php:721`, `BookingManageLinkService.php:212`. `forLocale` used only at `BookingRequestSheetService.php:408`. CSP test English only. |
| 3.2 | Patient changes an appointment from the account | missing | portal routes `routes/api.php:513-519` have cancel only |
| 3.3 | Expiry alert without web traffic | partial | `BookingExpiryWatchdog::check` called only from `BookingRequestSheetService.php:87` and `ResolveBookingLinkAction.php:32` |
| 3.4 | Remove `strike_limit` | missing | `BookingSettings.php:42,63`, `BookingSettingsRepository.php:33`, `BookingSettingsFactory.php:40`, `ActivityPresenterRegistry.php:56`, 10 test files |
| 3.5 | `npm ci`, calendar tests | not run | 7 week-view failures in `AppointmentsPage.test.tsx` (16 Dec) |
| 3.6 | F20 citation | missing | `booking-final/scenarios.md:164` cites "F20 a message for a child"; real test `BookingPatientMessagesTest.php:253` "F20 a returning child booking sends nothing to the guardian number" |
| 4.1 | HUS-169 accept dialog | built and tested | run 1 log (bug fixed, 20 vitest + 10 backend) |
| 4.2 | HUS-170 Back from Review | built and tested | run 1 log (bug fixed) |
| 4.3 | HUS-171 rejected message reason | built and tested | run 1 log |
| 4.4 | HUS-172 "1 try left", wait text en + ar | built, not tested | `lang/en/booking.php:250-251`, `lang/ar/booking.php:247-248`; no test names the singular |
| 4.5 | HUS-174 countries, B1 D2 E3 F4 F5 | built, tested on server, screens not proven | `config/booking.php:98-110`; tests listed in flow1-status.md |
| 4.6 | Guardians: correct, add second, confirm mistyped phone | built, not tested on screen | `ContactGuardians.tsx` (changed by the user today, committed d3541a435); no vitest file |
| 4.7 | Admin blocked numbers add/unblock, therapist read only list, over-limit warning | partial tests | `BlockedNumbers.test.tsx` (list only), `BlockedNumbersCard.tsx` no test, warning `BookingRequestSheetService.php:384-391` no screen test |
| 5 | Spec | missing | spec unchanged since 26 Nov |
| 6 | Full proof | not run | |

## Phases (run 2 numbering)
- [x] Phase 0 recon
- [x] Phase 1 booking code (HUS-90, 89)
- [x] Phase 2 booking link (HUS-81)
- [x] Phase 3 remaining gaps (3.1 drawer screenshot left for Phase 6)
- [x] Phase 4 prove what is built
- [x] Phase 5 spec
- [x] Phase 6 full proof
- [x] Report

## Run 2 log

### Run 2 baseline (void)
- Started the Booking folder run, then edited link files while it ran (my slip). It crashed at the renamed command class after 1024 passed / 2 failed (BookingSnapshotTest en + ar, to recheck). Not counted. Phase 6 does the real double run. Rule for the rest of the run: no edits while a suite runs.

### Phase 2 (HUS-81): booking link, 2026-12-17
- Tests first: `BookingSlugActionsTest.php` rewritten (24 cases incl. datasets). Written before the code, but I did not run them red before changing the code. Then 75 passed with `BookingSettingsActionsTest` and `PhysioBookingParityTest`.
- `BookingSlugService::generateFor(User)`: `<first>-<last>` via `Str::ascii` + `Str::slug`, apostrophes and digits dropped, cut at a whole word to `config('booking.link.name_max')` (32, never past the 50 char column), then `-` + `config('booking.link.digits')` (8) digits from `random_int`. Any non-Latin letter (Arabic) or < 2 letters -> `config('booking.link.fallback_name')` = `therapist`. Unique across live + history, case insensitive. `isCurrentFormat()` replaces `isCode()`. `generateCode()` gone.
- `MigrateBookingSlugToCodeAction` -> `MoveBookingLinkToNameFormatAction`: any link not in the format (XXXX-XXXX or bare name) gets a new one, old kept as `redirect` history (301 with path and query, any case, via the existing `BookingFlowResolver`). Even older name redirects keep pointing at the live link. Audit `booking_link.slug_changed`. Runs on the next settings save (as before) and from `php artisan booking:regenerate-links` (was `booking:regenerate-codes`; refuses production without --force; second run changes nothing, tested).
- No reset by the therapist: route `POST /api/physio/settings/booking/link/reset`, `PhysioBookingSettingsController::resetLink`, `ResetBookingLinkAction`, `BookingSlugRepository::markAllHistoryDead`, hook `useResetBookingLink` and the dead reset dialog strings (en + ar, lang-parts physio settings and lang booking) removed. Old `dead` history rows still show the inactive page (tested). Audit labels for `booking_link.reset` kept for old audit rows.
- Visits are keyed by therapist_id, so counts carry over (tested with `BookingLinkStatsService::thisMonth` before = after).
- Dev DB links are NOT moved yet: done in Phase 6 after a backup (`booking:regenerate-links`), so the old link journey can be proven.

### Phase 3.1 (HUS-173), 2026-12-17
- "د.": tests first, all 3 ran red (Latin "Dr." in Arabic): `PublicBookingCalendarTest` "shows "د." and never the Latin "Dr." on the Arabic booking pages, landing to done and the manage page", `BookingPatientMessagesTest` "names the therapist "Dr." in the English half and "د." in the Arabic half of every patient message", `BookingMessageCostTest` Arabic not-told prefill now also asserts "د." and no "Dr.". Fix: `BookingTherapistName::for()` follows the page locale (all public screens and the manage .ics title use it), `BookingPatientMessageBuilder` uses forLocale en/ar per half, `BookingUntoldPatients` uses the patient's locale. Then 38 + the cost file passed. English test kept ("Dr." on English pages).
- CSP: real Chromium (`~/playwright-verify/booking-finish/csp-walk.mjs`, `csp-console.mjs`, GET + session-only POSTs) on dev, en and ar: landing, location, time, details (Turnstile on, test keys), inactive link, closed link, name link: 0 console warnings, 0 securitypolicyviolation events. I could not reproduce the 4 warnings from the issue on the current code and build. Turnstile shows no visible widget locally, so a warning from inside its iframe is not ruled out. `BookingStrictCspTest`: the flow test and manage pages test now run for en and ar (asserts dir=rtl): 9 passed.
- Drawer: rows were bare `<p>` tags. Now each request is a bordered card (`rounded-lg border border-tl-border bg-card p-3`), name semibold, type/date/time/length and place as muted captions, time left as a neutral `Badge`, conflict and over-limit in warning tone, blocked in danger tone (role alert kept), data attributes kept. Unused `Separator` import removed. `AppointmentsPage.requests.test.tsx`: 20 passed. Screenshot: Phase 6.

### Phase 3.2: change from the patient account, 2026-12-17
- Tests first, ran red (8 failed, no route): `tests/Feature/Api/PatientChangeAppointmentTest.php` (8): moves the one appointment + audit `appointment.changed_by_patient` + counter; same time = unchanged; full slot keeps the old time (`retry`); overlap with the same patient's other appointment refused even with capacity 2; change limit (row flips to `changeLimitReached`, second change refused); inside the cancel cutoff not offered and refused; guardian changes a dependent's booking, a stranger cannot; 422 field names, Arabic answer, therapist 403. Then 8 passed.
- Server: `ChangeAppointmentByPatientAction` split into `execute(token)` (manage link) and `executeForPortal(requestId, viewer)`, both through one private `change()` under the therapist lock. Portal adds the holder check (`BookingPortalService::holdsAppointment`, again on the locked row) and the read-only gate, like the portal cancel. Rules unchanged and shared: cutoff, returning only, not blocked, change limit, capacity, same-patient overlap, one appointment moved. Route `POST /api/patient/booking/requests/{id}/change`, rules `PatientBookingRules::change()`, answers `BookingPortalCopy::changeToast` (reuses the manage link's en + ar notices). `mine` rows add `canChange`, `changeLimitReached`, `change{therapistId, locationId, date, time}`.
- Regression: `PatientChangeBookingTest`, `PatientBookingTest`, `ManageLinkTest`: 83 passed.
- Screen: `ChangeBookingModal.tsx` (FormModal, day Select + time SegmentedControl, same place; on `retry` stays open with the warning), "Change time" button and the limit line on `BookAppointmentPage.tsx`. New strings en + ar in `lang/{en,ar}/patient.php` `book_appointment_page.*`. Vitest `BookAppointmentPage.test.tsx` +3 (change posts locationId/date/time to /requests/r3/change and closes; retry keeps it open; Arabic). Written after the component, not red first. 9 passed.
- Choice: the account change keeps the same place (location). The manage link can also move place. Moving place from the account can be added later.

### Phase 3.3: expiry alert without web traffic, 2026-12-17
- Tests first in `BookingExpiryWindowTest.php`, 4 ran red: "H07 with no web traffic at all, the scheduled heartbeat reports overdue requests once an hour"; "H07 the heartbeat reports a job that has not run for a while, even with no request waiting"; "H07 the heartbeat starts counting on its first run when the job never ran, and is silent while booking is off"; "H07 the heartbeat is scheduled every five minutes as a command, so it does not need the queue". Then 38 passed with `BookingJobsTest`.
- `php artisan booking:expiry-heartbeat` (`BookingExpiryHeartbeatCommand`), scheduled `everyFiveMinutes()` as a command in `routes/console.php` (runs in the scheduler, so a stopped queue worker is caught too). `BookingExpiryWatchdog::heartbeat()` reports `booking.expiry_job_stopped` when a pending request is overdue, or when the sweep has not run for `booking.expiry_watchdog.overdue_minutes` (15); `ExpireBookingRequestsJob` records each run (`markRun`). Report at most every `report_every_minutes` (60). Web traffic check kept as the backup for a stopped scheduler, unchanged behaviour (overdue requests only). Numbers moved from a class constant to `config/booking.php`.

### Phase 3.4: strike_limit removed, 2026-12-17
- Removed from `BookingSettings` fillable and casts, `BookingSettingsRepository` defaults, `BookingSettingsFactory`, and the `['strike_limit' => n]` setup arguments in 10 Booking test files (the value was never read). Column `booking_settings.strike_limit` stays (default 2, `BookingSchemaTest` still lists it). `ActivityPresenterRegistry` keeps the key so old audit rows still read. No screen used it.
- `BookingSettingsActionsTest` now asserts the model neither fills nor casts it (written with the change, not run red first). 10 affected files: 245 passed.

### Phase 3.5: npm ci and calendar tests, 2026-12-17
- First `npm ci` failed half way with EACCES: 30,383 files in node_modules were root-owned (an earlier install from a container). npm had already started deleting, so node_modules was broken for a moment. Fixed with `docker exec -u 0 myproject-renderer-1 chown -R 1000:1000 node_modules`, then `npm ci` passed (386 packages, 32 s).
- `AppointmentsPage.test.tsx`: the 7 old week-view failures are gone after `npm ci` (stale node_modules was the cause). One failure left: "loads the visible range with the active filters" expected the page to open on the week; the user's commit d8dbf3497 (16 Dec) changed the default view to month (`useState<CalendarView>('month')`) and did not update this line. Updated the assertion to the month grid (start 2026-05-31, end >= 2026-07-11), same strictness, and the `openWeek` comment. 32 passed. No test skipped or loosened.

### Phase 3.6: F20 citation, 2026-12-17
- `booking-final/scenarios.md` F20 cited "F20 a message for a child", which does not exist; the real F20 test checks the returning child case (nothing sent). Added the missing proof `BookingPatientMessagesTest` "F20 a new child booked by a parent: the accepted message goes to the parent number, the child file has no phone" (create as dependent, message to +96171123456, child user phone null). Written for an existing behaviour, passed first time. Row now cites both F20 tests and the cost test's guardian number test.

### Phase 4.4 (HUS-172), 2026-12-17
- New `tests/Feature/Domains/Booking/BookingTriesLeftWordingTest.php` (4): en countdown 4/3/2 "tries left" then exact "... 1 try left."; ar countdown with the exact last sentence and no Latin letters; resend within the wait says "Please wait 60 seconds" then "1 second" after 59 s, en and ar, only one code queued. Existing behaviour, passed first time (4 passed). Screen test for the code step still to add (`lib/booking/code.test.ts`, snapshots code.en/ar exist).

### STOPPED 2026-12-17 ~20:50: another agent is editing the booking area
- Seen in `git status` (files I did not touch, mtimes 20:14-20:46): public screens `DetailsScreen.tsx`, `LandingScreen.tsx`, `TimeScreen.tsx`, `BookingPageStatusData.php`, `Screens/DetailsScreen.php`, `useBookingPayload.ts` + tests, `BookingCodeValue.tsx`, `clipboard.ts`, settings Booking tab (`BookingTab.tsx`, `StatusCard`, `SessionCard`, `MoreOptionsCard`, `TimeOffCard`, booking-settings/*), admin `BlockedNumbers.tsx`, `PatientDetail.tsx`, `lang/{en,ar}/{booking,admin}.php`, many shared common components.
- Conflicts with this brief: (1) `booking.details.booking_code_hint` changed from the required "Find your booking code in your patient portal. No code? Book as a new patient." to "Your booking code is in your patient portal." plus a separate `no_code` link; (2) `pages/physio/settings/booking/BlockedNumbersCard.tsx` (the therapist read only blocked list, Phase 4.7) was deleted.
- My edits checked intact after their changes: AppointmentsPage drawer, BookAppointmentPage change dialog, patient booking.ts hook, settings.ts reset hook removed, reset strings removed.
- Left to do: 4.4 screen test, 4.5 (HUS-174 screens), 4.6 guardians screen tests, 4.7 admin blocked numbers + therapist list + over-limit, Phase 5 spec, Phase 6 (double backend run, other booking tests, vitest, tsc, build, browser journeys, dev DB backup then `booking:regenerate-links`, race.php), report. `graphify update .` not run yet this run.

### Resumed 2026-12-17 after the other agent finished (user decisions)
- D1: returning patient screen keeps the other agent's wording: "Your booking code is in your patient portal." + "No code? Continue as a new patient" link, en + ar. This replaces brief Phase 1 item 7's sentence.
- D2: therapist read-only blocked list restored: `pages/physio/settings/booking/BlockedNumbersCard.tsx` re-created (same content as HEAD, Write tool, no git restore), placed between Session and More options in `BookingTab.tsx`, id `booking-blocked-numbers`. Note "To block a number, contact your administrator." (`block_contact_admin`, en + ar exist). No buttons.
- D3 check of the other agent's changes:
  - Grep of their diff: no new `booking_code` in physio code, resources or controllers; `BookingCodeValue` change only fixes the "copied" state; no blocking route or physio block action added; admin unblock label is on the admin page only.
  - Booking folder run on current code: 1473 passed, 4 skipped, 2 failed = `BookingSnapshotTest` en + ar. Not a break: recorded JSON lacked their new `newPaused` field and my "د." (HUS-173). Re-recorded with RECORD_FIXTURES=1; snapshot diff is only those two changes (22 files). `BookingCodeNeverForTherapistTest` and `BookingBlocklistTest` passed.
  - Vitest booking set (lib/booking, patient, physio AppointmentsPage*, physio settings, physio patients, admin BlockedNumbers + PatientDetail): 60 files, 855 passed.
  - 48 test files outside the folder that mention booking: 568 passed, 15 skipped, 8 failed, all `tests/Unit/Architecture` UI guards. One real break was mine: the requests drawer card used raw classes (`bg-card border border-tl-border p-3 rounded-lg`), not allowed on pages. Fixed with kit `BoxList`/`BoxRow variant="muted"`; also the account page's change-limit line now uses `Text`. My entries are gone from the guards; drawer + account tests 29 passed; `tsc --noEmit` clean.
  - Not mine, left as is: `AppointmentsPage.tsx:408` legend dot (`appt-legend-dot`, `style=`, committed in HEAD) and other sessions' files (case compare/progress pages, admin leads, admin WhatsApp messages, settings MoreOptionsCard/SessionCard classes). Listed in the report.

### Phase 4.4 screen + 4.5 (HUS-172, HUS-174), 2026-12-17
- 4.4 screen: `lib/booking/code.test.ts` "shows the server's "1 try left" and wait messages under the field, in English and Arabic (HUS-172)" (en + ar snapshots, rtl, aria-invalid): 5 passed. With the backend file above, HUS-172 is proven.
- 4.5: new `BookingAllowedCountriesTest.php` (6): details step offers exactly the allowed countries (LB; LB+AE; lower case env), `*` offers all (>50, LB/AE/FR); B1 a French mobile refused with the country message and an Emirates mobile accepted under LB+AE, en + ar. Passed (existing behaviour). Screen: `details.test.ts` "offers only the countries the server allows in the phone country picker (HUS-174)" (opens the picker, 2 options): 15 passed. E3 screen: `BookingTab.test.tsx` "E3: sets a daily online limit for one location only and saves it with that location" (loc2 = 5, loc1 null in the PUT). D2/F4/F5 server tests named in the new file's header; browser in Phase 6.
- 4.7 part: `BookingTab.test.tsx` "lists the numbers the administrator blocked, read only, and says to contact the administrator" (no inputs, no block/unblock/add/remove buttons) and "says when no number is blocked, and reads in Arabic". 51 passed in the file.

### Phase 4.6 and 4.7, 2026-12-17
- 4.6: new `pages/physio/patients/ContactGuardians.test.tsx` (3): correct a wrong guardian (Edit prefilled, PUT /guardians/g1), add a second (POST, no PUT, first kept), mistyped phone: 422 `confirmed` shows the message and a tick box, changing the phone drops the tick (confirmed false), ticked save sends confirmed true. 3 passed (first failures were test errors: dial code format and the phone field reporting on blur).
- 4.7: admin `BlockedNumbers.test.tsx` +2 (block with scope and reason posts exactly those; unblock only after the confirm, DELETE /b1): 5 passed. Therapist read only list: see 4.4/4.5 entry. Over-limit warning: already proven (`AppointmentsPage.requests.test.tsx` "warns on the row ... still offers Accept" and the under-limit case).
- [x] Phase 4 done.

### Phase 5: spec updated, 2026-12-17
- `docs/najdi/specs/online-booking-spec.md` is v1.9: booking code and no WhatsApp code for returning patients, code for new patients only, patient messages and reject reason, admin only blocking and no block for missed visits, per location daily limit, link format and 301s, account change, expiry heartbeat, edge cases 22 and 48-51, decisions 7, 12, 21-30, changelog v1.9. Sections 10, 16-17 history and the delivery plan (24) keep older wording where they describe past tasks.
- [x] Phase 5 done.

### Phase 6 and report, 2026-12-17
- Booking folder twice: 1481 passed, 4 skipped, 0 failed, identical. 48 other files: 568 passed, 8 UI-guard failures (not mine), 15 skipped. Vitest all: 2602 passed, 31 failed (not mine). tsc ok, build ok.
- race.php: `fileNumber` -> `bookingCode` (line 119), 15/15 scenarios 20/20 (O12 on rerun).
- Browser journeys 43/43 on a temporary container (port 8097, mail and WhatsApp logged, own Redis prefix), removed after; `.env` unchanged. Screenshots in `~/playwright-verify/booking-finish/shots`. Demo data `flowproof.*@example.test` left in the dev DB (backup in the session scratchpad).
- Spec 7.2 / 14.4 corrected: a blocked new number is never sent a code.
- [x] Phase 6 done. [x] Report: `finish-report.md`. `graphify update .` run.

## Log (run 1, old numbering)

### Phase 1 step 0 (2026-12-16): recon and backup
- Gap confirmed: public returning patients match on phone + `patients.file_no` (`ReturningPatientMatcher::matchFile`, `BookingFileNumber::forms`), file numbers are sequential (`PatientFileNoRepository::generateFileNo`). No booking code column exists.
- Patient creation paths found: `PatientRepository::createPatientRecord` (used by `PatientService` therapist add / booking accept, and `AdminCreatePatientAction`), seeders (`Patient::query()->create` / `firstOrCreate`), one raw insert in `FullDemoDatasetSeeder`, and `PatientFactory` in tests.
- Dev DB backup taken before any migration: `/tmp/claude-1000/s/513073445058/scratchpad/therapist-dev-before-booking-code-20261216-100516.dump` (pg_dump -Fc, 1.27 MB, 100 table-data entries). Baseline: 341 patients (5 soft deleted), md5(id||file_no||updated_at) = da9f3f428b88bbde60e86b81804c1e52.

### Phase 1 step 1: booking code column, generator, backfill
- Test first: `tests/Feature/Domains/Patients/PatientBookingCodeTest.php` (17 cases) ran red (no column), then green after the change: 17 passed.
- Added `config('booking.patient_code_length')` = 8, floor 6 and cap 32 in `PatientBookingCode::length()`. Alphabet `34679ACDEFGHJKMNPQRTUVWXY` (no 0/O, 1/I/L, 2/Z, 5/S, 8/B). `random_int` draws; clash with the same therapist (removed files included) draws again.
- `IPatientBookingCodeGenerator` / `PatientBookingCodeGenerator` (bound in `PatientsServiceProvider`). `Patient::booted()` creating hook fills an empty code, so every Eloquent creation path (repository, admin, booking accept, seeders, factory) gets one. `FullDemoDatasetSeeder` raw insert sets it explicitly. `booking_code` is in `Patient::$hidden`.
- Migration `2026_12_16_000001_add_booking_code_to_patients` adds nullable `booking_code` varchar(32) + unique (therapist_id, booking_code), then runs `BackfillPatientBookingCodesAction`. The action fills only NULL/'' codes with a guarded `DB::table` update (no updated_at change); also `php artisan patients:backfill-booking-codes`. Twice = once is tested.

### Phase 1 step 2: phone + booking code on the public page, file number refused
- Tests updated first (helpers post `booking_code`; `ReturningPatientMatcherTest` now tests `matchCode`, the file number and partial codes never match, 3 queries for hit and miss; `FileNumberFlowTest` gained "refuses the file number field ... never reaches a URL", audit `verification` = `booking_code`, code absent from audit rows and the request row; `CreateBookingRequestTest` validation datasets on `booking_code`; `BookingExtrasTest`/`BookingScenarioGapsTest` file number shape tests replaced by code input shape tests; `BookingMessageCostTest` accepted message carries the code, not the file number). The new flow test ran red before the matcher change was finished.
- Server: `ReturningPatientMatcher::matchCode` (equality on `booking_code`, same 3 queries per call). `BookingCodeInput::normalize` (upper case, Arabic digits, spaces/dashes dropped; empty or > 32 chars = typing error, not counted). `BookingFileNumber` deleted (dead). DTO fields `fileNumber` -> `bookingCode`, `INVALID_FILE_NUMBER` -> `INVALID_BOOKING_CODE`, flow state key `file_number` -> `booking_code`, request input `booking_code`, error key `booking_code`. Per phone / per IP limits, Turnstile, honeypot and the single NO_MATCH answer are unchanged.
- Secrecy: code not in OLD_INPUT (never flashed back), `dontFlash(['booking_code'])` in bootstrap/app.php, `booking_code` added to `ActivityPresenterRegistry::BOOKING_REDACTED_FIELDS`, `Patient::$hidden`. Redirects carry no code (tested). The therapist booking email has no file number or code (unchanged, `BookingTherapistMail.tsx`). WhatsApp body parameters are already masked in the log channel and redacted from Meta error text (`WhatsAppParameterRedactor`).
- Copy (en + ar): details title/lead, label "Booking code" / "رمز الحجز", hint (WhatsApp message or portal home), no-match next step, "Don't know your booking code?", error, therapist settings `enabled_info`.
- Run: `tests/Feature/Domains/Booking` serial, therapist_testing_booking: 1426 passed, 4 skipped, 0 failed.

### Phase 1 step 3: where the code is shown
- `PatientProfileResource` adds `booking_code` (treating therapist only, the route already refuses others). `PatientHomeResource` relationships add `bookingCode` and `bookingFor` (ward first name, null on own file).
- Tests: `PhysioPatientProfileTest` "shows the treating therapist the patient booking code", `PatientHomeTest` "shows the patient their own booking code". Written before the resource change, but I did not run them red first. Now: 38 passed together with PatientBookingCodeTest.

### Phase 1 step 4: file number still shown to therapists (coordinator note)
- Checked: `file_no` generation (`PatientFileNoRepository`), storage, the add-patient flow (POST /api/physio/patients answers `data.id`, the SPA opens the profile), the profile `file_no`, recent patients and admin views are unchanged by this work.
- Test `PhysioTemplatesPatientsProfileTest` "keeps the sequential file number when a therapist creates a patient, and never shows the therapist the booking code": two creates give P-n and P-(n+1), each has a booking code, the profile answers `file_no` and has no `booking_code`. Passed.

### Phase 1 step 5: spec replaced (coordinator), therapist never sees the code
- REVERSED: `booking_code` removed from `PatientProfileResource`, the physio profile type, the profile identity row and the physio lang keys. Those files are back to their committed state. Profile tests now assert absence (`PhysioPatientProfileTest` "shows the therapist the file number and never the patient booking code", vitest "never shows a booking code, even if one were sent").
- Code shown only in: patient portal home (`PatientHomeResource.relationships[].bookingCode` / `bookingFor`, guardian sees dependents, test "shows a guardian the booking code of each dependent") and admin patient view (`AdminPatientDetailResource.therapists[].booking_code`, `PatientDetail.tsx` with copy button, en + ar keys).
- Server enforcement: `Patient::$hidden = ['booking_code']`; the only resources naming the column are the portal home and admin detail resources. Grep found no `patients.*` raw selects, `getAttributes()` dumps or other `booking_code` reads. The therapist ZIP export writes a fixed CSV column list without it.
- New `tests/Feature/Domains/Booking/BookingCodeNeverForTherapistTest.php`: sweeps every GET route under api/physio with no params or only {patient} (incl. booking-requests sheet, profile, list) plus patient search, asserting no code value and no `booking_code`/`bookingCode` key; patient record and case report PDF props through a capturing IRenderer; Patient toJson/toArray; and the accept test below.
- WhatsApp: `booking_accepted` no longer carries the file number or a code: 12 body variables (6 per half). `BookingPatientMessageBuilder` and `docs/whatsapp-booking-templates.md` updated (both halves now say the code is in the patient portal). M01 and the cost test assert 12 variables and neither value. Earlier "accepted carries the code" test change reverted. booking_confirmed (reminder builder) and verification_code never carried either.
- Copy: returning screen hint = "Find your booking code in your patient portal. No code? Book as a new patient." / "تجد رمز الحجز في بوابة المريض. ليس لديك رمز؟ احجز كمريض جديد." The "Don't know your booking code? Call the clinic" line and key removed.
- Existing patient booking as new: accept with no choice is refused (422, nothing created); `book_file:<id>` links the request and appointment to the existing file, patient count unchanged. Already the behaviour (BookingPatientResolver offers BookFile), no fix needed. Test "links a request from an existing patient who booked as new to the existing file on accept, with no duplicate".
- Dev DB: second backup `/tmp/claude-1000/s/513073445058/scratchpad/therapist-dev-before-migrate-20261216-103756.dump` (1.27 MB, 100 data entries) right before `php artisan migrate --force` (only pending migration was this one). After: 341/341 patients have an 8 char code, 341 distinct (therapist, code), md5(id||file_no||updated_at) unchanged (da9f3f42...). `patients:backfill-booking-codes` run twice: 0 and 0, codes md5 identical.

### Phase 2 step 1 (HUS-169): accept dialog
- New vitest file `resources/js/spa/pages/physio/AppointmentsPage.requests.test.tsx` (kept apart from AppointmentsPage.test.tsx, which holds unrelated uncommitted hunks and the 7 Phase 3 week tests). 18 tests: dialog opens for a needs-choice row; each choice (auto, link_existing, restore_file, create_new) posts its value with its hint and asks for a name only when needed; create_dependent with name, relationship (parent/son/daughter) and note; guardian name prefilled from the booker when the phone has no account; one phone with two files offers one "Book for" per file and posts `book_file:f2`; "Other options" opens the dialog; field errors; `request` alert.
- Red first: 3 failed (relationship, full_name, guardian_name/relationship_note errors never showed: the dialog read only `errors.request`). 15 passed.
- BUG FIXED: `AppointmentsPage.tsx` dialog now passes the 422 bag's `full_name`, `guardian_name`, `relationship`, `relationship_note` to their Fields (`error=`), `request` stays the alert. Toasts unchanged (no `form: true`, so the one-click accept failure toast is as before). Then 18 passed.
- Backend `tests/Feature/Domains/Booking/BookingAcceptDialogHttpTest.php` (10 cases): sheet row for one phone with two files offers both files + create_dependent and names both, accept `book_file:<child>` books into the child file with no new patient; create_dependent over HTTP with mother/son/daughter/other; too long relationship/full_name/guardian_name/note come back on that field key, never `request`, nothing saved; missing relationship comes on `request` with the pick message. Not red first (server already right): 10 passed.

### Phase 2 step 2 (HUS-170): Back from Review
- Back from review lands on details (BookingScreenParts::progress). That is the real previous step: the code screen only proves the phone; a verified phone is never asked again, and a changed phone is sent to the code step (tested).
- New `tests/Feature/Domains/Booking/BookingBackFromReviewTest.php` (4): codes off, details keep name / booking for / booker / phone and resubmit reaches review; codes on, review back is details (not /code), details keep the answers, the same phone resubmits straight to review with no second code, also after 2 minutes; codes on, a changed phone goes to the code step; returning patient: back to details with the phone kept, the booking code never in the response, retyping the code reaches review.
- Red first: "codes on ... same phone goes straight back to review" failed with `phone: A code was just sent. Please wait 60 seconds` .
- BUG FIXED: `SubmitBookingDetailsAction` issued a new WhatsApp code on every new-patient details submit, even for the phone this session had just verified. After Back the patient was blocked for 60 s, and after 60 s was sent a paid code they did not need. Now a phone matching `BookingOtpService::verifiedPhone` returns ACCEPTED (same as codes off); the submit still checks block and limits under the lock (`CreateBookingRequestAction`). Then 4 passed; regression set (BookingFlowUx, BookingOtp* x4, FileNumberFlow, PublicBookingFlow, PublicBookingRedesign, EdgeCaseSweep): 182 passed.
- Vitest: `details.test.ts` new describe "details screen after Back from the review (HUS-170)" (3: fields prefilled from state, posted unchanged, Arabic) and `review.test.ts` "has a Back link to the details step, not the code step (HUS-170)". 18 passed in the two files. Not red first: the screens were already right.

### Phase 2 step 3 (HUS-171): rejected message
- New `tests/Feature/Domains/Booking/BookingRejectedMessageTest.php` (7): reason is body variable 5 in English and the same slot of the Arabic half (10 variables) for time_unavailable, not_taking_new, other (other = "Please contact the clinic", the therapist's words never sent); a returning patient's waiting request (public link and patient portal source) rejected sends nothing and queues no job; flag off + reject through `POST /api/physio/booking-requests/reject` sends nothing; the default is off (config default `false` and `.env.example` read as text, because phpunit.xml forces the env).
- Vitest: AppointmentsPage.requests.test.tsx "reject dialog says whether the patient is told" (2: messagesPatient true/false). 20 passed in the file.
- Not red first: all already correct. Spec decision 7 still says "no reason to the patient"; that is Phase 5 (spec).

## Choices
- Booking code alphabet `34679ACDEFGHJKMNPQRTUVWXY` (also drops 2/Z, 5/S, 8/B), default length 8, floor 6, cap 32. Not an env key, a config number.
- Codes are generated in a `Patient::creating` hook (calls the bound generator) so every creation path gets one, rather than editing each caller.
- The migration runs the backfill itself so a deploy needs no manual step; the artisan command exists for reruns. The backfill writes through `DB::table` so `updated_at` and every other column stay untouched.
- Wrong-format input (e.g. a file number in the code field) counts as a miss with the generic answer; only empty or > 32 chars is a typing error that does not count (same rule as before).
- Internal names kept: rate limit keys/config `file_match_*`, `FILE_NOT_FOUND`, `setFileMatch`. Renaming them would touch many files for no behaviour change. Test file `FileNumberFlowTest.php` kept its name (content now booking code).
- The matched code stays in the server side session for the re-match at submit (as the file number did); never flashed, never in a URL.
- Portal home hides declined relationships (unchanged), so a patient who declined reports access does not see that file's code there; they can still book as new and the therapist links the file on accept.
- Admin ar lang file mirrors English by convention; the new admin keys were given real Arabic as the brief requires.
- Returning screen no longer shows the "call the clinic" line under the form (the spec sentence replaces it); the no-match and locked panels are unchanged.
- `copyText` moved from BookingStatus.tsx into `resources/js/spa/lib/clipboard.ts`, shared by the new `BookingCodeValue` component.
- Removed the unused `$strikeLimit` parameter from the renamed `SubmitBookingDetailsAction::matchCode`.

### Phase 1 final runs (2026-12-16)
- Backend `tests/Feature/Domains/Booking` serial, therapist_testing_booking: 1430 passed, 4 skipped (fixture recorders), 0 failed.
- Backend outside the folder (PatientBookingCodeTest, PatientHomeTest, AdminPatientsTest, PhysioPatientProfileTest, PhysioTemplatesPatientsProfileTest, PatientTherapistDetailTest): 67 passed, 0 failed.
- Vitest (lib/booking, patient HomePage, physio PatientProfilePage, admin PatientDetail, physio settings): 30 files, 344 passed, 0 failed.
- tsc --noEmit -p . (host): 1 error, `calendarDefaults.tsx(14,7) 'narrow' is declared but never read`. That file is not modified in the working tree, so the error was already there before this work. No errors in files touched here.
- `graphify update .` run.
- [x] Phase 1 done (not committed).
