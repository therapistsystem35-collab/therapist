# Online booking flow: final report

Date: 2026-12-19. Branch `work/from-play`. Local only, nothing deployed.
Sources: the brief, `final-progress.md`, and the tests under `tests/Feature/Domains/Booking` and `tests/Unit/Domains/Booking`.

How to read the status column:

- **pass**: a test exists and `final-progress.md` records the booking folder run green (twice, 1656 passed, 4 skipped, 0 failed, agent G). That run is before the race file and before the waiting-list blocker below.
- **built, not run**: a test exists, no run is recorded.
- **missing**: no test found.
- **TBD**: waits for the race run or the browser run.

## 1. Is the flow finished?

Updated 2026-12-19 23:56, after the last test run.

- Finished: not yet. Booking tests are green; the open points are below.
- Booking suite: run twice, each time 1667 passed (1644 feature + 23 unit), 4 skipped, 0 failed. Includes the race tests (S59-S64) and S13, S15, S66.
- Frontend: booking tests 172 passed (includes S06). The full vitest run and the build are from before the latest edits (see final-progress.md).
- Type check: 1 error, in `resources/js/site/enhance/home.test.ts` (marketing home work, not booking).
- Browser: patient booking pages at 360 px and the therapist requests drawer and edit-time dialog at desktop and phone width, English and Arabic: no console errors, no sideways scroll, correct direction. Emails in Arabic not checked in Mailpit.
- Another session was editing the edit-time dialog during and after these runs, so re-run once it has finished.

Test names in the files use the older ids (A08, M01, edge 3). Only S17-S64 carry S ids. The others are mapped by what the test does.

### Scenario table

| Id | Scenario | Status | Test |
|---|---|---|---|
| S01 | Invalid phone | pass | BookingOtpSendTest::refuses an invalid phone with its reason |
| S02 | Wrong OTP 5 tries, resend before and after 60 s | pass | BookingOtpVerifyTest::S02 five wrong codes per phone per hour...; ::counts down wrong codes and locks the code at the 5th wrong attempt; BookingOtpSendTest::enforces a 60 second cooldown per phone |
| S03 | Old code after resend | pass | BookingOtpVerifyTest::lets only the newest code win |
| S04 | Phone of an existing active patient used as new, existence not revealed | pass | BookingOtpSendTest::returns exactly the same result for an existing patient's phone and an unknown phone |
| S05 | Blocked number | pass | BookingBlocklistTest::L02 blocks a number for every therapist; ::L08 stops a returning patient too |
| S06 | OTP delayed, UI recoverable | pass | CodeScreen.resend.test.tsx; no explicit "code could not be sent" message on the screen |
| S07 | Slot taken before submit | pass | PublicBookingFlowTest::shows "This time was just taken" with the next three times and lets the patient pick one |
| S08 | Double submit | pass | PublicBookingFlowTest::shows the same done screen on a double submit and creates nothing twice |
| S09 | Accept, accepted WhatsApp once | pass | BookingPatientMessagesTest::M01 accepted: one message with the day, time, therapist, place, map and manage link |
| S10 | Reject with and without reason | pass | RejectBookingRequestTest::rejects a pending request with the reason text...; BookingPatientMessagesTest::M02 rejected with a listed reason... |
| S11 | Request expires, cannot accept after | pass | BookingJobsTest::expires a pending request exactly when its hold runs out; ::reports a request accept refuses as expired before the sweep ran |
| S12 | Patient cancels while pending | pass | ManageLinkTest::asks for a confirm step before cancelling a request, then releases the hold |
| S13 | Accept after the patient cancelled | pass | BookingOpenRequestsScenariosTest |
| S14 | Accept after a manual appointment took the slot | pass | AcceptBookingRequestTest::refuses a slot that filled since the request... (edge 3) |
| S15 | Two pending, same slot, second accept refused | pass | BookingOpenRequestsScenariosTest |
| S16 | Subscription locked out, request void | pass | BookingJobsTest::voids pending requests of a locked out therapist even before they expire |
| S17 | Propose once, one message after the delay | pass | BookingTimeProposalTest::S17 proposes once...; ::S17 queues the send on the whatsapp queue... |
| S18 | Four edits in a minute, one message, final time | pass | BookingTimeProposalTest::S18 |
| S19 | Edit back to original, no message | pass | BookingTimeProposalTest::S19 |
| S20 | Send now | pass | BookingTimeProposalTest::S20 |
| S21 | Cancel before the delay ends, nothing sent | pass | BookingTimeProposalTest::S21 |
| S22 | Proposed slot unavailable before send, send blocked, therapist told | pass | BookingTimeProposalTest::S22 does not send a time that went before the message...; ::S22 a manual appointment that takes the proposed time... |
| S23 | Third proposal refused | pass | BookingTimeProposalTest::S23 |
| S24 | Replaced draft not counted | pass | BookingTimeProposalTest::S24 |
| S25 | Edit after the patient got a proposal | pass | BookingTimeProposalTest::S25 |
| S26 | Returning patient cannot be proposed | pass | BookingTimeProposalTest::S26 |
| S27 | Another therapist's request refused | pass | BookingTimeProposalTest::S27 |
| S28 | Confirm: one appointment, no patient WhatsApp, therapist told | pass | BookingTimeProposalTest::S28 sends no WhatsApp...; ::confirms into exactly one appointment at the proposed time |
| S29 | Double click confirm | pass | BookingTimeProposalTest::S29 |
| S30 | Confirm after expiry refused | pass | BookingTimeProposalTest::S30 |
| S31 | Confirm after withdrawn refused | pass | BookingTimeProposalTest::S31 |
| S32 | Confirm vs slot taken, hold and failure path | pass | BookingTimeProposalTest::S32 holds the proposed time...; ::S32 gives a closed reason... |
| S33 | Decline frees slot, notifies | pass | BookingTimeProposalTest::S33 |
| S34 | No answer, expiry job, slot freed | pass | BookingTimeProposalTest::S34 |
| S35 | Patient cancels while proposal open | pass | BookingTimeProposalTest::S35 |
| S36 | Old link after a newer proposal | pass | BookingTimeProposalTest::S36 (two tests) |
| S37 | Token tampering, brute force, rate limit | pass | ManageLinkTest::answers one identical page for an unknown token...; ::limits manage page requests per IP; BookingManageTokenTest |
| S38 | Cancel proposal, original free, back to pending | pass | BookingTimeProposalTest::S38 |
| S39 | Cancel proposal, original taken, Accept blocked, Reject allowed | pass | BookingTimeProposalTest::S39 |
| S40 | Cancel after sent, old link withdrawn | pass | BookingTimeProposalTest::S40 |
| S41 | Reject directly from time_proposed | pass | BookingTimeProposalTest::S41 |
| S42 | Phone + code books directly | pass | DirectConfirmTest::confirms a returning patient whose phone and file number match directly... |
| S43 | Wrong code, neutral error, attempts | pass | BookingCodeNoMatchTest::answers a wrong code, an unknown phone... with the same bytes; BookingCodeLockoutTest |
| S44 | Over the upcoming limit | pass | UpcomingLimitBothPathsTest::rejects a third booking on the public link |
| S45 | Overlap | pass | BookingScenarioGapsTest::E15 E16 E17 the same patient cannot hold two overlapping times... |
| S46 | Therapist edits time, no message | pass | BookingMessageCostTest::S46 |
| S47 | Three changes in four minutes, one email, final state | pass | BookingMessageCostTest::S47 (two tests) |
| S48 | Changed back, no email | pass | BookingMessageCostTest::S48 |
| S49 | Patient cancels, one email | pass | BookingMessageCostTest::S49 |
| S50 | Two patients, two emails | pass | BookingMessageCostTest::S50 (two tests) |
| S51 | 4th template to the same phone in an hour held | pass | BookingWhatsAppLimitsTest::S51 |
| S52 | Held message would pass expiry, therapist told | pass | BookingWhatsAppLimitsTest::S52 |
| S53 | Queue throttle, 50 sends | pass | BookingWhatsAppLimitsTest::S53 |
| S54 | Send fails, 3 retries, therapist told, no loop | pass | BookingWhatsAppLimitsTest::S54 |
| S55 | Worker stopped, saved, sent later once | pass | BookingWhatsAppLimitsTest::S55; BookingTimeProposalTest::S55 (catch-up sweep) |
| S56 | Mailpit down, in-app shown | pass | BookingMessageCostTest::S56 |
| S57 | Job runs twice, one message | pass | BookingWhatsAppLimitsTest::S57 |
| S58 | No message when the transaction rolled back | pass | BookingPatientMessagesTest::M08 a rolled back action queues no message |
| S59 | Therapist edits time vs patient cancels | pass | BookingRaceTest::S59 |
| S60 | Confirm vs expiry job | pass | BookingRaceTest::S60 |
| S61 | Confirm vs therapist cancels proposal | pass | BookingRaceTest::S61 |
| S62 | Two patients take the held original slot | pass | BookingRaceTest::S62 |
| S63 | Accept vs propose | pass | BookingRaceTest::S63 |
| S64 | Two expiry jobs | pass | BookingRaceTest::S64 |
| S65 | Subscription ends with proposals open | pass | BookingTimeProposalTest::S32 gives a closed reason... when the subscription is locked out; BookingJobsTest (void). Not tested with an open proposal swept by the void job |
| S66 | Therapist turns booking off with proposals open | pass | BookingOpenRequestsScenariosTest |
| S67 | DST day | pass | AvailabilityTimeTest::skips a spring candidate...; ::skips a fall candidate... (availability only, no proposal on a DST day) |
| S68 | Long and Arabic names, emoji | pass | BookingRemainingScenariosTest::M18 a long Arabic name...; BookingScenarioGapsTest::D03 D04 D09 names... |
| S69 | No medical data or code in message, log, URL, error | pass | BookingPatientMessagesTest::M19 clinical notes...never reach the patient message; BookingNotificationsTest::renders the therapist emails without a phone, file number or identity data; BookingCodeNeverLeaksTest; BookingManageTokenTest |
| S70 | Arabic and English pages and emails RTL | partial | screens checked in the browser; Arabic emails not checked in Mailpit |
| S71 | No console errors | partial | no console errors on manage pages and therapist drawer; booking form steps not recorded |
| S72 | Links of removed or inactive locations | pass | BookingScenarioGapsTest::A13 a location not offered online is not listed; BookingOffPageTest::keeps the link open when only one of two locations has no hours; BookingModelRelationsTest (soft deleted location) |

Also recheck items (from the brief): distinct refusal messages = BookingTimeRefusalReasonsTest; clean errors with APP_DEBUG=false = BookingErrorResponsesTest; E04 = BookingWhoIsThisForLimitTest; D02 = UpcomingLimitBothPathsTest (no parallel test yet); clinic phone and address = BookingLocationContactTest. All in the folder run.

## 2. What was built and fixed

State machine and proposals
- `BookingRequestStatus.php`: `assertTransitionTo`, new `InvalidBookingTransition` exception for unknown transitions.
- `ProposeBookingTimeAction.php`: drafts, 3 minute debounce, replace a proposal, change back sends nothing, limit 2 sent messages, send now.
- `WithdrawTimeProposalAction.php`: cancel proposal re-checks the original slot; `original_slot_lost` blocks Accept, Reject and Edit time stay.
- `AnswerTimeProposalAction.php`: confirm sends no patient WhatsApp (was a defect), proposal version on Confirm and Decline, patient cancel while proposed.
- `CatchUpOverdueTimeProposalsAction` and `CatchUpTimeProposalsJob`: send a proposal whose delayed job was lost.
- Migrations: `2026_12_19_000001_add_proposed_time_to_booking_requests`, `2026_12_19_000002_add_proposal_drafts_to_booking_requests`.

WhatsApp limits and cost
- `BookingSendGuard` (with interface and `GuardsBookingSends`): 3 per phone per hour, 100 per therapist per day, 1 per second; held not dropped; held past expiry is not sent and the therapist is told.
- `SendBookingPatientMessageJob.php`: atomic idempotency claim, 3 tries.
- Permanent failure blocks the request's number (`whatsapp_blocked_at`, `whatsapp_block_code`). Migration `2026_12_19_100001_add_whatsapp_block_to_booking_requests`.
- Held and suppressed messages are logged in `outbound_messages` with the reason.

Therapist email and notices
- Per patient email merge (`therapist_email_quiet_minutes`), including the returning "booked" email.
- Therapist email language read at send time from `users.locale`.
- Distinct time refusal messages (`AvailabilityService::refusal`, en + ar), E04 per-file limit at choice, 5 wrong OTP codes per phone per hour, clean errors with APP_DEBUG=false.
- Recently booked limit and days moved to config (`BookingRequestSheetService.php`).

Template and manage page
- `booking_time_proposed`: bilingual body (5 variables per language), two token-only URL buttons, routes `booking.manage.accept` and `booking.manage.reject` write nothing on open. `BookingPatientMessageBuilder.php`.
- `docs/whatsapp-booking-templates.md` and `docs/whatsapp-booking-templates.json` updated (also `verification_code` and `booking_confirmed`).
- Manage page: "New time", withdrawn notice, expired proposal shown as rejected (`ManageScreen.tsx`).
- Fake inbox catalog regenerated: `docker/fake-whatsapp/catalog.json`.

Screens (React)
- `BookingRequestCard.tsx`, `ProposalWaiting.tsx`, `ProposeTimeModal.tsx`: Edit time on the pending card, countdown with Send now and Cancel, "Sent, expires in X h", limit state, Accept-blocked text.
- Held stripes in the calendar and agenda (`agendaModel.ts`, `calendarDefaults.tsx`).
- `AppointmentDetailModal`: note "The patient is not notified automatically" for returning online bookings.

Tests added
- BookingTimeProposalTest, BookingWhatsAppLimitsTest, BookingTimeProposedTemplateTest (6), BookingProposalLinksTest (6), BookingTherapistEmailLocaleAtSendTest (5), BookingTimeRefusalReasonsTest, BookingErrorResponsesTest, BookingWhoIsThisForLimitTest, BookingLocationContactTest, BookingMessageCostTest additions, BookingRaceTest (untracked, race processes), frontend manage.test.ts and booking lib tests.

Waiting list
- Waiting list code, tests and the admin setting removed (migration `2026_12_19_110001_remove_waiting_list_enabled_from_admin_settings_table`).

## 3. Choices to check

1. Accept sends `booking_accepted` when `BOOKING_PATIENT_UPDATES` is on and `booking_confirmed` when it is off (`AcceptBookingRequestAction.php:158-160`). The brief says `booking_confirmed`. Kept as it was.
2. `booking_time_proposed` has no phone button. Meta phone buttons are static, so the clinic phone is in the location line.
3. The location line is the same text in the English and Arabic halves, because locations are stored in one language.
4. Option (a): `booking_changed` stays the "appointment moved" notice. `booking_time_proposed` has its own bilingual body with two URL buttons, Accept and Reject, token only. This replaces the brief's single "Confirm or decline" button.
5. Header "Time Change Request" lives in the Meta definition only, not in the local body.
6. 10 variables for `booking_time_proposed`: 5 English, 5 Arabic, like `booking_changed`. Arabic dates and times use Arabic-Indic digits.
7. Held and suppressed messages are logged as `failed` rows with the reason in `error_code`, so the frozen admin WhatsApp page stays unchanged. No new status.
8. The admin alert for the per therapist daily limit reuses `WHATSAPP_ACCOUNT_UPDATE` and has no copy of its own.
9. Book then cancel inside the quiet window sends no therapist email (in-app is still shown).
10. Opening Accept or Reject from the WhatsApp button writes nothing; it highlights the choice and the patient confirms on the page.
11. An expired proposal is shown to the patient as rejected.
12. The booking WhatsApp rate is 1 per second (`whatsapp_booking_per_second`). The global WhatsApp budget stays 20 per second (`config/whatsapp.php:16`).
13. Therapist email language is read at send time from `users.locale`. The `requestExpired` in-app notice stays in the default locale (existing comment).
14. The limit screen uses the flow location or the profile phone. The manage link uses the booked location. Wrong address not reproduced.
15. The edit-time button reads "Propose another time" in the sheet (brief says "Edit time").
16. Waiting list: the user said to remove the card and its tests. Removed.
17. On the local DB only: test plans hidden (not deleted) and Basic renamed Epic, to keep three cards (Main, Epic, Customized). TBD: confirm the exact names and that production needs its own change.
18. Recently booked: 10 bookings, 7 days, now in config.
19. Held proposals expire at the earlier of 12 hours and the proposed slot start.

## 4. Still broken or unsure

- Edit time is offered only when Accept needs no patient-file choice (`BookingRequestSheetService.php`, `canPropose`). A booking made for a child or relative cannot get a new time. The brief says the pending card shows Accept, Edit time and Reject. Owner to decide.
- No explicit "code could not be sent" message on the code screen.
- Arabic emails not checked in Mailpit; `booking_time_proposed` still needs Meta approval.
- The fake inbox image must be rebuilt to keep the catalog.
- Not tested: S65 with a proposal open, S67 with a proposal across a DST change, the `suppressed_changed_back` log reason.
- Spec 5.7 (visit counting) not re-checked. Booking settings are shared across locations.
- Fixed in this run: the Arabic "new time" line on the manage page used an English comma. Needs a frontend build to show in the browser.

## 5. Suggested Linear status

Issue ids not checked; Linear not edited.

| Work area | Suggested status |
|---|---|
| Returning patient flow (direct confirm, batching, edit note) | In review |
| State machine and transition exception | In review |
| Propose another time: drafts, debounce, limit, withdraw | In review |
| Patient answers on the manage page | In review |
| WhatsApp limits, hold, idempotency, permanent failure | In review |
| `booking_time_proposed` template and docs | Blocked (Meta approval) |
| Therapist email batching and locale at send | In review |
| Therapist screens (sheet, calendar, modal) | In review (browser run TBD) |
| Race tests S59-S64 | In review |
| Browser, RTL, console check | In progress (emails, booking form console) |
| Waiting list removal | In review (fresh test DB migrates, /en/home answers 200) |
| Spec and final report | In review |

## 6. Go-live checklist

Run in this order. Tick each one only after seeing it done.

1. Database backup (full dump) before anything else.
2. Migrations, in order. The new booking ones:
   - `2026_12_19_000001_add_proposed_time_to_booking_requests`
   - `2026_12_19_000002_add_proposal_drafts_to_booking_requests`
   - `2026_12_19_100001_add_whatsapp_block_to_booking_requests`
   - `2026_12_19_110001_remove_waiting_list_enabled_from_admin_settings_table` (waiting list)
3. Booking code backfill: there is no artisan command. The backfill runs inside migration `2026_12_18_000001_add_booking_code_to_users` (`backfill()`), which fills `booking_code_hash` and `booking_code_encrypted` for users without a code. `BOOKING_CODE_HASH_KEY` must be set before it runs. TBD: confirm every activated patient has a code after migrating.
4. Meta approval for the edited `booking_time_proposed`, English and Arabic. Do not turn on proposals before it is approved. Text is in `docs/whatsapp-booking-templates.md` and `docs/whatsapp-booking-templates.json`.
5. Turnstile: `TURNSTILE_ENABLED=true`, `TURNSTILE_SITE_KEY`, `TURNSTILE_SECRET_KEY`.
6. `BOOKING_ALLOWED_COUNTRIES` set to the real list. Production refuses to boot with OTP on and `*`. `BOOKING_DEFAULT_COUNTRY` (default LB).
7. Hash and token keys, each its own value, never APP_KEY, no fallback (production refuses to boot if one is missing):
   - `BOOKING_PHONE_HASH_KEY`
   - `BOOKING_IP_HASH_KEY`
   - `BOOKING_CODE_HASH_KEY` (rotating it invalidates every code hash)
   - `BOOKING_MANAGE_TOKEN_KEY`
   - `BOOKING_STATS_SALT`
   - also `BOOKING_SUPPORT_WHATSAPP`, `BOOKING_SUPPORT_EMAIL`
8. New config values in `config/booking.php` (defaults; change only on purpose):
   - `proposal_expiry_hours` 12
   - `proposed_address_length` 120
   - `proposal_send_delay_minutes` 3
   - `proposal_send_catchup_minutes` 2
   - `max_proposals_per_request` 2
   - `whatsapp_template_per_phone_per_hour` 3
   - `whatsapp_booking_per_therapist_per_day` 100
   - `whatsapp_booking_per_second` 1
   - `therapist_email_quiet_minutes` 5
   - `otp_wrong_per_phone_per_hour` 5
   - `recently_booked_limit` 10
   - `recently_booked_days` 7
9. Flags: `BOOKING_ENABLED` (on when ready), `BOOKING_OTP_ENABLED=true`, `BOOKING_PATIENT_UPDATES` (decide; see choice 1), `BOOKING_TEST_OTP=false` (must be false; production refuses to boot otherwise).
10. Queue workers on three queues: `default`, `whatsapp`, `whatsapp-otp`. The `whatsapp` queue carries the 1 per second limit; OTP must never wait behind it.
11. Scheduler running (`routes/console.php`), all on one server without overlap:
    - `booking-expire-requests`, every 5 minutes
    - `booking-catch-up-time-proposals`, every minute (new)
    - `booking-expiry-heartbeat`, every 5 minutes
    - `booking-purge-request-data`, daily at 03:15
12. Build: frontend build and i18n export, then check `/en/home` and a booking page in English and Arabic. Rebuild the fake inbox image only for local use.

Deploying is the owner's job.
