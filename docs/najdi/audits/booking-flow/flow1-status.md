# Flow 1, online booking: real status (recon, 16 Dec 2026)

Recon only. Nothing was fixed or built. Branch `work/from-play` at `19e2af57f`, working tree clean. Local only.

## 1. Answer first

**Is Flow 1 finished? No.**

The booking code is mostly built and the tests are green. But one item is not built, several are only partly built, and most of the screens have no current proof. Several decisions are not in the spec yet.

| Status | Items (of 33) |
|---|---|
| DONE | 7 |
| BUILT, NOT PROVEN | 17 |
| PARTIAL | 8 |
| NOT DONE | 1 |
| UNSURE | 0 |

How I counted: DONE needs a test that passed in this run (or a dated browser result that still matches the code) on **both** the server and the screen. Where the server side is proven and the screen side is not, the item is BUILT, NOT PROVEN.

**Tests run today** (existing tests only, nothing changed):

| Run | Result |
|---|---|
| Backend, `tests/Feature/Domains/Booking` (81 files), test DB `therapist_testing_booking` | **1429 passed, 4 skipped, 0 failed** (11,513 assertions, 300 s) |
| Backend, 12 booking tests outside that folder (reminders, manage link SPA, patient portal booking, CSP, privacy, calendar) | **116 passed, 0 failed** (1,294 assertions) |
| Frontend, 26 booking test files (vitest) | **277 passed, 7 failed** of 284 |

- The 4 skips are fixture-recording tests (`BookingSnapshotTest` x2, `MobileScreensDumpTest` x2).
- The 7 frontend failures are all calendar week-view tests in `AppointmentsPage.test.tsx`. The 13 Dec report lists the same 7 as old. I could not prove that on an older commit, because checkout is not allowed.
- Proof the right database was used: the dev `therapist` database was identical before and after (449 booking requests, 850 users, 654 appointments, same latest update times). `therapist_testing_booking` was migrated (99 tables).

## 2. Item table

Branch: everything listed is committed on `work/from-play`, mainly in `25f80389b` (13 Dec, 505 files, title "Add email templates and props for booking changes and subscription receipts", it also holds subscription work) and `ca158b6a7` (12 Dec). Nothing is uncommitted. `booking-appointment` and `play` are older (1 Nov) and hold nothing booking-related that `work/from-play` lacks, except the old Blade pages and four old UI tests.

### Linear issues

| Item | Status | What is missing | Evidence |
|---|---|---|---|
| HUS-89 returning patient: phone + file number, no code, this therapist, server check, direct confirm, spec updated | PARTIAL | **Spec not updated.** Spec 7.4 and v1.8 notes still say a returning patient needs a code and direct confirm needs a verified phone. The code does the opposite. | Code: `ReturningPatientMatcher.php:31-56`, `SubmitBookingDetailsAction.php:151-169`, `CreateBookingRequestAction.php:252-265` (a code is only asked from new patients). Tests: `FileNumberFlowTest`, `ReturningPatientMatcherTest`, `BookingOtpRulesV18Test:99`. Spec last changed 26 Nov (`0d25d2aa4`). |
| HUS-90 attempt limits, Turnstile, one generic error, hard-to-guess file numbers, a way to find the file number | PARTIAL | **File numbers are still sequential** (`P-1`, `P-2`...), so "hard to guess" is not done. The patient can see the file number only in the accepted WhatsApp (new patients) and on the portal booking page. The portal home does not show it. | Limits 5/phone/therapist/hour and 10/IP/hour: `BookingRateLimits.php:114-126`. Generic answer `NO_MATCH`: `SubmitBookingDetailsAction.php:154-158`. Sequential: `PatientFileNoRepository.php:29-37`. Portal: `BookAppointmentPage.tsx:212`. |
| HUS-91 full flow test | BUILT, NOT PROVEN | Every case in the list has a passing feature test (HTTP level). There is no end-to-end browser test in the repo. Arabic and phone width are tested only as page structure. The 13 Dec browser run is older than later edits. | `PublicBookingFlowTest`, `FileNumberFlowTest`, `NeutralPublicAnswersTest`, `EdgeCaseSweepTest`, `CreateBookingRequestTest`, `ManageLinkTest`, `BookingOffPageTest`, `BookingBlocklistTest`, `LanguageParityTest:130`, `lib/booking/mobile.test.ts`. |
| HUS-169 "Create as dependent" sends the relationship, can be accepted, errors show; one phone two files | BUILT, NOT PROVEN | Server side proven. The dialog has no test beyond a plain accept. The dialog shows only errors under `request`. A rule error on `relationship` or `full_name` would not show. | `PhysioCalendarController.php:222-253`, `AppointmentsPage.tsx:213-222,608-621`. Tests `AcceptBookingRequestTest:259,281,293`, `BookingScenarioGapsTest:235,260`. Vitest only `AppointmentsPage.test.tsx:424`. |
| HUS-170 Back on Review reaches the previous real step, keeps data | BUILT, NOT PROVEN | No test and no scenario row for Back from Review. | Back goes to Details and skips the code step: `BookingScreenParts.php:96-102,108`. Typed answers kept in the browser: `DetailsScreen.tsx:279`. Only `back` assertion is Details to Time: `PublicBookingRedesignTest.php:110`. |
| HUS-171 patient told the reason when rejected; or spec decision 7 changed | BUILT, NOT PROVEN | The patient is told, in English and Arabic, but **only new patients**, only when `BOOKING_PATIENT_UPDATES=true` (default off) and the Meta template is approved. "Other" free text is never sent. **Spec decision 7 ("no reason to patient") was not changed.** | `booking_rejected` has `Reason: {{5}}`: `docs/whatsapp-booking-templates.md`, `BookingPatientMessageBuilder.php:70-75,96-110`, `RejectBookingRequestAction.php:98`. Tests `BookingPatientMessagesTest` M02. |
| HUS-172 "1 tries left" wording; resend within 60 s says wait | BUILT, NOT PROVEN | Wording exists in both languages. No test checks the singular or the wait text. The only browser check shows "4 tries left", and it is older than the language file edit (15:04). | `lang/en/booking.php:251-252`, `lang/ar/booking.php:248-249`, `BookingPublicController.php:474,794`. Counting down: `BookingOtpVerifyTest`. |
| HUS-173 requests drawer styling, "Dr." on Arabic screens, CSP warnings on the Arabic page | PARTIAL | **Public Arabic pages still show Latin "Dr."**. Arabic "د." is used only in the therapist's WhatsApp prefill. CSP test runs English only. Drawer styling cannot be judged without a browser, and the page changed after the last screenshot. | `BookingScreenParts.php:47-50` (no locale), `BookingTherapistName.php:26-37`, used only at `BookingRequestSheetService.php:408` (the WhatsApp prefill). `BookingStrictCspTest` passed (English). |
| HUS-174 allowed country setting; blocked cases B1, D2, E3, F4, F5 | BUILT, NOT PROVEN | The country list is an env setting (`BOOKING_ALLOWED_COUNTRIES`), not a screen. The five cases are now covered by feature tests but were not run again in a browser. | Countries: `PublicBookingFlowTest:263`, `BookingPlatformHardeningTest:63`. B1 `BookingPhoneServiceTest`. D2 `BookingScenarioGapsTest:235`. E3 per-location daily limit field `MoreOptionsCard.tsx:272`. F4 `ManageLinkTest:312`. F5 `BookingNotificationsTest:135,150`, `BookingRemainingScenariosTest:60`. |
| HUS-81 extra: link format (decision: therapist name + 8 digits) | NOT DONE | Link is a random `XXXX-XXXX` code. The "name part" redesign is listed as "still open" in the spec. All 451 dev links have the code shape. | `BookingSlugService.php:10-21`, spec 5.3 and v1.8 notes. |

### Guardian and accept

| Item | Status | What is missing | Evidence |
|---|---|---|---|
| 1. Child booked by a parent does not get the parent's phone | BUILT, NOT PROVEN | Accept dialog not covered by a screen test. | `BookingPatientResolver.php`, `AcceptBookingRequestTest:259`, `BookingScenarioGapsTest:260` |
| 2. Guardian-only parent can be linked when booking for themself | BUILT, NOT PROVEN | Same. | `AcceptBookingRequestTest:343,715` |
| 3. Accept screen shows name, relationship, note, clear options, real reason | BUILT, NOT PROVEN | Only the plain accept has a screen test. Choices and relationship fields have none. | `AppointmentsPage.tsx:580-621`, `BookingRequestSheetService.php:332`. Browser G rows are older than the sheet (14:14), controller (15:19) and page (20:09) edits. |
| 4. Wrong guardian corrected, second guardian added | BUILT, NOT PROVEN | `GuardiansCard.tsx` has no test; edited 19:10, after the last browser check. | `BookingGuardianScenarioTest:49,60` |
| 5. Mistyped guardian phone does not link a stranger | BUILT, NOT PROVEN | Confirm step on screen not proven. | `BookingGuardianScenarioTest:74,88`, `BookingScenarioGapsTest:504,521,551` |
| 6. One independent account per adult phone | DONE | None. Server rule, no separate screen. | `BookingScenarioGapsTest:288`, `BookingGuardianScenarioTest:95` |
| 7. "Who is this appointment for?", names as a hint; son and daughter exist | BUILT, NOT PROVEN | Public screen has a test. The hint in the therapist drawer has none. | `BookingForWhom.php`, `BookingRequestSheetService.php:288`, `StorePhysioPatientRules.php:25-31`, `DetailsScreen.tsx`, `lib/booking/details.test.ts` |

### Blocking

| Item | Status | What is missing | Evidence |
|---|---|---|---|
| 1. Admin "Blocked numbers": add, unblock, reason, scope, who and when | BUILT, NOT PROVEN | Server proven. Screen test checks the list only (2 tests). Add and unblock on screen were last seen in a browser at 03:43; the page was edited at 09:43. | `AdminBookingBlockedNumbersController.php`, `routes/api.php:259-261`, `BookingBlocklistTest` L01-L05, `serves list, block and unblock`, `BlockedNumbers.test.tsx` |
| 2. Admin only, every action logged, number encrypted, matched by hash | DONE | None. | `BookingBlocklistTest` L09 L11 L12 L13, `BookingBlockedPhone.php:36` (encrypted), `booking_blocklist.*` audit entries |
| 3. Therapist block/unblock removed; read-only list with the admin note | BUILT, NOT PROVEN | No therapist route exists (proven). The list card has no screen test. | `BookingBlocklistTest` L10, `BlockedNumbersCard.tsx:31`, `lang/en/booking.php:727` |
| 4. Missed never block; old strike blocks lifted; manual kept; missed count shown | DONE | Note: `strike_limit` is now a dead setting (stored, passed, never read). | `BookingPhoneStanding.php`, `BookingBlocklistTest` L14, `StrikesTest`, `BookingStrikesCard.test.tsx` |
| 5. Blocked number's waiting request can only be rejected; can still cancel | BUILT, NOT PROVEN | Server proven. "No Accept button" on screen not tested. | `AcceptBookingRequestAction.php:83-85`, `BookingRequestSheetService.php:223-278`, L06, L08 |

### Patient changes, settings, background

| Item | Status | What is missing | Evidence |
|---|---|---|---|
| 1. Change and cancel from the manage link and from the patient account, cutoff, change limit | PARTIAL | **The patient account can cancel but cannot change.** Only the manage link can change. Change limit is a setting (default 2, range 0-10). Only returning patients can change. | `routes/api.php:508-509`, `ChangeAppointmentByPatientAction.php:60-66`, `PatientChangeBookingTest` (21 tests) |
| 2. Same patient never holds two overlapping appointments | DONE | Applies to online booking only; the therapist can still overlap by hand (a choice). | `BookingPatientOverlap`, `BookingConfirmationService.php:59`, `BookingScenarioGapsTest:225`, `PatientChangeBookingTest:96` |
| 3. Each location has its own times, length, capacity, daily limit | DONE | **Still shared across locations:** buffer, slot step, how far ahead, response window, cancel cutoff, upcoming-booking limit, change limit, notification email, link on/off. | `BookingLocationSettings.php`, `BookingSettings.php:30-45`, `BookingWorkingHours.php:41`, `BookingTab.test.tsx` |
| 4. Accepting above the booking limit warns and still allows | BUILT, NOT PROVEN | Warning text on the drawer row not tested on screen. | `BookingRequestSheetService.php:384-391`, `BookingScenarioGapsTest:323` |
| 5. Requests expire at the earlier of response window and appointment time; accept refuses expired; alert if job stops | PARTIAL | Expiry and accept refusal proven. **The "job stopped" alert runs only when someone opens the therapist's request list or a public booking page.** With no traffic and a stopped scheduler, nothing alerts. | `BookingRequestExpiry`, `BookingExpiryWindowTest`, `BookingJobsTest:215` (every 5 min), `BookingExpiryWatchdog.php`, used from `BookingRequestSheetService.php:55` and `ResolveBookingLinkAction.php:27` |

### Messages

| Item | Status | What is missing | Evidence |
|---|---|---|---|
| 1. Message table for new, returning, child, portal patients | BUILT, NOT PROVEN live | See table below. Never sent for real. Off by default. Templates not approved. | `BookingPatientMessage.php`, `BookingPatientMessages.php`, `BookingPatientMessagesTest` (17), `BookingMessageCostTest` (22) |
| 2. Repeated changes grouped; "changed back" sends nothing | DONE | None. A real 5-minute wait was seen in English only (13 Dec). | `BookingChangeNotices.php:20-26`, `BookingMessageCostTest:156,175,188,212,223` |
| 3. Therapist email + in-app for request, booking, change, cancel; failed sends retried and therapist told | PARTIAL | Email and in-app proven. A failed **patient** WhatsApp is retried 3 times and the therapist is told. A failed **therapist email** is retried 3 times but only lands in `failed_jobs`; nobody is told (the in-app notice still shows). | `BookingNotificationsTest`, `SendBookingPatientMessageJob.php:143`, `SendBookingTherapistChangeMailJob.php:22` |
| 4. Templates in the docs file match the variables sent, in order | DONE | Which still need Meta approval: see section 7. | Compared by reading: body order name, date, time, therapist, then place and address (accepted, changed), file number (accepted) or reason (rejected), Arabic half repeated. `BookingPatientMessageBuilder.php:24-95` vs `docs/whatsapp-booking-templates.md`. `BookingPatientMessagesTest` M01 M02. |

### Spec and scenarios

| Item | Status | What is missing | Evidence |
|---|---|---|---|
| All 55 spec cases | PARTIAL | 60 rows (55 + 1b to 1f). Every row points to a passing test. **Five cases test a different rule than the spec text:** 22 (replaced by "missed never blocks"), 27 and 28 (patient messages now exist), 31 and 52 (codes on, so a verified request holds the place). | `scenarios.md` "Spec section 19", backend run above |
| Every ID in `booking-final/scenarios.md` | PARTIAL | 390 rows. 349 named tests checked: 348 exist and passed today; 1 name mismatch (F20, the real test says the opposite). **0 failed. 7 rows have no automated test** (G05, N07, P02, P03, P06, P07, P08, browser only). **83 rows were never run in a browser** (B04, D06-D08, G21, I07, M09, M12, O01-O15, X01-X57). O01-O15 were proven by a script outside the suite (`booking-final/race.php`), which I did not rerun. Browser passes are from 13 Dec, 03:16 to 12:55. | checked by script against `tests/**` |

## 3. Messages: who is told what

"New" and "returning" mean how the booking was made. Every template carries an English half and an Arabic half in one message. `BOOKING_PATIENT_UPDATES` is false by default, and then new patients get only the old `booking_confirmed` on accept.

| Event | New patient (public) | Returning patient (direct confirm) | Child (booked by parent) | Portal patient |
|---|---|---|---|---|
| Requested | WhatsApp code (`verification_code`, English only) when codes are on. Therapist: email + in-app. | No code. Popup with the private link. Therapist: email + in-app. | Same as new or returning; goes to the parent's number | Direct confirm, popup. Therapist: email + in-app. |
| Accepted | `booking_accepted` (with file number); `booking_confirmed` when updates are off | None from booking | To the number the parent entered | None |
| Rejected | `booking_rejected` with a listed reason; "Other" text never sent. None when updates are off. | n/a | Same as new | n/a |
| Expired | Nothing (template removed). Therapist: in-app only. | n/a | Nothing | n/a |
| Changed (by therapist) | `booking_changed`, grouped 5 min, at once within 2 h | None. Calendar shows "Patient not told" and a manual WhatsApp button | Manual button goes to the guardian's number | None |
| Changed (by patient) | Cannot change | None to patient. Therapist: grouped email + in-app. | n/a | n/a (no change in the account) |
| Cancelled (by therapist) | `booking_cancelled`, same grouping | None, "Patient not told" | Manual, guardian's number | None |
| Cancelled (by patient) | None to patient. Therapist: grouped email + in-app. | Same | Same | Same |

Everyone with an appointment still gets the normal reminder.

## 4. What is not done, in the order to build it

| # | Work | Size | Risk |
|---|---|---|---|
| 1 | Update the spec to match the decisions (see section 5). Also record that one phone + file number confirms directly. | small | none |
| 2 | **File numbers: make them hard to guess, or add a second factor.** Today phone + a small sequential number confirms a booking with no code. 5 wrong tries per phone per hour is the only brake. | medium | **high** (touches patient identity and every printed file number) |
| 3 | Change appointment from the patient account (cancel already works) | medium | low |
| 4 | Booking link redesign: therapist name + 8 digits, 301 redirects, existing links | large | medium (live links must keep working) |
| 5 | Arabic: decide "Dr." or "د." on public pages, then make the pages and WhatsApp agree; check the Arabic page for CSP console warnings | small | low |
| 6 | Screen tests for the accept dialog choices, guardians card, blocked-number rows, the "limit" warning, Back from Review, the "1 try left" text | medium | low |
| 7 | Make the expiry alert independent of web traffic (a scheduled heartbeat) | small | low |
| 8 | Show the file number on the portal home, as the spec says | small | low |
| 9 | Remove the dead `strike_limit` setting | small | low |
| 10 | Fix or retire the 7 failing calendar tests, then a full browser pass in English and Arabic on the committed code | large (manual) | low |

## 5. Where code, spec and decisions disagree

| # | Disagreement | Recommendation |
|---|---|---|
| 1 | **Returning patient and codes.** Spec 7.4 and v1.8 notes: a returning patient proves the phone with a code, and direct confirm needs a verified phone. HUS-89 and the code: phone + file number only, no code. | Code and decision win. Rewrite spec 7.2, 7.4, 11.2 and decisions 21 and 25. |
| 2 | **Messages to patients.** Spec decisions 7 and 26 and section 12: no reject reason, no patient booking messages except `booking_confirmed`. Code sends accepted, rejected (with reason), changed and cancelled. | Update the spec. Keep the flag off until Meta approves. |
| 3 | **Who blocks.** Spec 14.3 to 14.5: strikes block at a limit, the therapist blocks and unblocks. Code and decisions: admin only, missed visits never block. | Update the spec. Remove `strike_limit`. |
| 4 | **Code default.** Decision 25 says codes are off by default. Spec 7.4, `config/booking.php:40` and `.env.example:257` say on. Code asks for a code only from new patients. | Say "on, new patients only" in the spec. |
| 5 | **Daily limit.** Spec 5.1: one daily online cap for the clinic, "not on the tab". Code: one per location, on the tab (`daily_cap` on `booking_location_settings`, `MoreOptionsCard.tsx:272`). | Update the spec. |
| 6 | **Link format.** Decision: name + 8 digits. Spec 5.3 and code: random `XXXX-XXXX`. | Decide once, then build (section 4, item 4). |
| 7 | **Templates and migrations.** The 13:17 final report says five templates and three migrations. The 18:51 messages report and the docs file say four templates; a fourth booking migration `2026_12_13_000005_add_booking_notice_state` exists. | Use four templates and four booking migrations. |
| 8 | **"Nothing was committed."** The final report says so. The work is in `25f80389b` and `ca158b6a7`. | Treat the report as out of date. The big commit message does not mention booking, so reviewers should know. |
| 9 | **File number in the portal.** Spec 7.5 and 8: shown on each visible patient. Code: only on the booking page. | Build it (section 4, item 8) or change the spec. |
| 10 | **Scenarios file.** F20 cites a test that checks the opposite. | Fix the citation. |

## 6. Assumed and never confirmed

| Assumption | What the code does now |
|---|---|
| Direct confirm on phone + file number, no code | Yes, even with codes on. Failed matches are counted per phone and IP, one generic error. `CreateBookingRequestAction.php:252-265`. Risk: sequential file numbers (item 2 above). |
| Admin block scope: one therapist or all therapists | Yes. A global row and a per-therapist row are separate (migration `000001`). `BookingBlocklistTest` L01, L02. |
| Blocked number's waiting request can only be rejected | Yes. The patient is not told why: they go through the normal screens and get the same generic "not available" answer at the end. They can still cancel, not change. |
| Over the booking limit: warn and allow | Yes. The row shows a warning and Accept still works. `BookingScenarioGapsTest:323`. |
| Others the overnight report listed as "choices to check" | Only returning patients can change from the link; a patient's own cancel sends no WhatsApp; "Other" reject text stays private; the overlap rule is for online booking only; the Lebanese phone box stops at 8 digits; repeating time blocks (B13) are not built. |

## 7. Suggested Linear status (I did not edit Linear)

| Issue | Suggested status | Why |
|---|---|---|
| HUS-81 | In progress | Link format not built; several items not proven |
| HUS-89 | In progress | Code done and tested; spec still says the opposite |
| HUS-90 | In progress | Limits done; hard-to-guess file numbers not done |
| HUS-91 | In review | Feature tests pass; needs one browser pass on the current code |
| HUS-169 | In review | Server proven; dialog needs a screen test or browser check |
| HUS-170 | In review | Built; no test |
| HUS-171 | In review | Built, off by default; update spec decision 7; needs Meta |
| HUS-172 | In review | Wording is there; add a test or check in a browser |
| HUS-173 | In progress | Arabic "Dr." still Latin on public pages |
| HUS-174 | In review | Five cases now covered by tests; browser recheck |

New issues for gaps that have none: (1) spec update to match decisions; (2) file numbers hard to guess or second factor; (3) change appointment from the patient account; (4) screen tests for accept dialog, guardians card, blocked rows; (5) expiry alert not tied to web traffic; (6) remove dead `strike_limit`; (7) show file number on portal home; (8) Arabic title decision and CSP check; (9) 7 failing calendar tests.

## 8. Before go live

1. **Meta templates.** Submit the four in `docs/whatsapp-booking-templates.md`: `booking_accepted`, `booking_rejected`, `booking_changed`, `booking_cancelled`. Then set `BOOKING_PATIENT_UPDATES=true` and restart the queue. Also confirm `verification_code` (code, Authentication) and `booking_confirmed` (the fallback when updates are off) are approved. I could not check Meta from here. Remove the old expired template in Meta.
2. **Turnstile.** `TURNSTILE_ENABLED=true`, real `TURNSTILE_SITE_KEY` and `TURNSTILE_SECRET_KEY` (local uses Cloudflare's test keys). Never tried against the real service.
3. **Allowed countries.** Set `BOOKING_ALLOWED_COUNTRIES` (for example `LB`). Production refuses to start booking with codes on and `*` (`BookingConfigGuard.php`).
4. **Keys.** `BOOKING_PHONE_HASH_KEY`, `BOOKING_MANAGE_TOKEN_KEY`, `BOOKING_IP_HASH_KEY` are required (missing ones stop booking from starting). `BOOKING_STATS_SALT` is also needed or visits are not counted. Never change the phone hash key later: it would unlock every blocked number and break the attempt counters.
5. **Flags.** `BOOKING_ENABLED=true`, `BOOKING_OTP_ENABLED=true`, `BOOKING_TEST_OTP=false` (production refuses `true`), `WHATSAPP_PROVIDER=meta`, and `MESSAGE_CHANNEL` not `log` (production refuses it).
6. **Queue worker.** It must run delayed jobs and these queues: `default` (booking emails), `whatsapp`, `whatsapp-otp`. `docker/queue-workers.sh` does. Changed and cancelled messages wait 5 minutes and will not leave without it.
7. **Scheduler.** Expiry every 5 minutes (`booking-expire-requests`), purge daily at 03:15 (`routes/console.php:143-155`). The stopped-job alert only works with web traffic.
8. **Migrations.** Back up first. Four booking migrations: `2026_12_13_000001`, `000002`, `000003`, `000005`. (`000004` is subscription.) All 232 files are already applied on local dev.
9. **Build.** `npm ci` first. The 13 Dec report says the local `node_modules` is older than the lock file.

## What needs a browser (not done in this recon)

Accept dialog choices and errors; guardians card; admin blocked page add and unblock; therapist blocked list; requests drawer styling; "Recently booked" and "Patient not told" lists; Back from Review; "1 try left" and the wait text in both languages; Arabic pages (title, CSP console, right-to-left); phone width; portal popup; the race script `race.php`.
