# Online booking flow: final progress

Started 2026-12-19. Branch `work/from-play`. Updated after every step.
Status words: **built+tested** (code and a test exist; "ran" says whether this run executed it), **built not tested**, **partial**, **missing**, **defect** (built against the brief).

## Phase 0 findings

- `propose-time-progress.md` was stale: commit 45d29baef already holds propose, withdraw, answer, holds, expiry and the manage-page proposal screens, not only step 1.
- Migration `2026_12_19_000001_add_proposed_time_to_booking_requests` already ran on the dev DB (batch 47, columns `proposed_date`, `proposed_start_time`, `proposed_at`, `proposal_sent_at`, `proposed_by`). No backup was needed for it. A backup is taken before any new migration in this run.
- Uncommitted work from another session (idle) in `AppointmentsPage.tsx`, new `BookingRequestCard.tsx`, `RequestContact.tsx`, `RecentlyBooked.tsx`, `appointments.ts`: the request card was split out. Built on, not reverted.
- Local services up: app, queue, scheduler, Postgres, Redis, Mailpit (8025), fake WhatsApp inbox (8027).

## Flow 1: returning patient

| Item | Status | Evidence | Test |
|---|---|---|---|
| Phone + booking code, no OTP | built+tested | `SubmitBookingDetailsAction.php:87-101`, OTP gate new-only `CreateBookingRequestAction.php:252-256`, `BookingFlowSteps.php:37-62` | `ReturningPatientMatcherTest`, `FileNumberFlowTest`, `BookingOtpRulesV18Test:99` |
| Confirmed directly in the locked transaction | built+tested, race test missing | `CreateBookingRequestAction.php:121,228,364`, `BookingConfirmationService.php:68-101` | `DirectConfirmTest:257` |
| No WhatsApp to returning patient | built+tested | `BookingChangeNotices.php:52`, `BookingPatientMessages.php:52` | `BookingMessageCostTest:134`, `BookingNotificationsTest:135` |
| Therapist email + in-app, batched | partial | debounce per request `BookingChangeNotices.php:81-85` under `notice_delay_minutes`; no per-patient merge, no `therapist_email_quiet_minutes` | `BookingMessageCostTest:299,319,338` |
| Therapist edit, no template | built+tested | `NotifyBookingPatientOfChangeListener.php:37-40` | `BookingMessageCostTest:236,261` |
| Upcoming limit / cancel cutoff / change limit / overlap / blocked / neutral error / attempt limits | built+tested | `BookingPhoneLimits.php:36`, `CancelAppointmentByPatientAction.php:116`, `ChangeAppointmentByPatientAction.php:69,161`, `BookingPhoneStanding.php:18`, `BookingRateLimits.php:113` | `UpcomingLimitBothPathsTest`, `PatientChangeBookingTest`, `BookingCodeNoMatchTest`, `BookingSubmitLimitsTest` |
| Per-location settings | partial | settings shared across locations (flow1-status.md sec 2) | `BookingTab.test.tsx` |
| Returning-edit note "patient is not notified automatically" | missing | none | none |

## Flow 2: new patient and state machine

| Item | Status | Evidence | Test |
|---|---|---|---|
| OTP resend 60 s, 5 tries per code, old code dead after resend | built+tested | `BookingRateLimits.php:148-176`, `BookingOtpService.php:102-129` | `BookingOtpSendTest:59,169`, `BookingOtpVerifyTest:73` |
| 5 wrong codes per phone per hour | missing | no limiter in `VerifyBookingOtpAction` | none |
| Transition table | partial | `BookingRequestStatus.php:52-87` | `tests/Unit/Domains/Booking/BookingRequestStatusTest.php` |
| Unknown transition -> domain exception | missing | `canTransitionTo` returns bool | none |
| pending -> time_proposed | built+tested | `ProposeBookingTimeAction.php:68-121` | `BookingTimeProposalTest:75` |
| time_proposed -> time_proposed (replace) | missing | second proposal refused `ProposeBookingTimeAction.php:68` | `BookingTimeProposalTest:99` asserts refusal |
| time_proposed -> pending, re-hold original, Accept blocked | partial | `WithdrawTimeProposalAction.php:56-83` no re-check, no flag | `BookingTimeProposalTest:194,205` |
| confirm / decline / expire | built+tested | `AnswerTimeProposalAction.php:76-160`, `BookingRequestExpiry.php:47-82` | `BookingTimeProposalTest:137,172,182` |
| Confirm sends no patient WhatsApp | **defect** | `AnswerTimeProposalAction.php:169-173` sends accepted/confirmed | none asserts it |
| Patient cancel while proposal open (manage UI) | partial | domain allows; `BookingManageLinkService.php:100-106` gives no cancel button | none |
| Proposed slot held, original released | built+tested | `BookingOccupancyRepository.php:65-92`, `BookingBlockRepository.php:80-100` | `BookingTimeProposalTest:75,305,329` |
| Expiry capped at proposed slot start | built+tested | `ProposeBookingTimeAction.php:111,119` | `BookingTimeProposalTest:91` |
| Lockout during confirm says "slot gone" | partial | `AnswerTimeProposalAction.php:129-131` | none |
| Distinct refusal reasons (propose + public, recheck 1) | missing | one `error_slot`; `CreateBookingRequestAction.php:581-589` maps all to SLOT_UNAVAILABLE | none |
| Race tests S59-S64, direct confirm, portal | missing | none | none |

## Anti-spam and cost

| Rule | Status | Evidence |
|---|---|---|
| 1 Debounce 3 min, draft, Send now, Cancel | missing | proposal sent at once `ProposeBookingTimeAction.php:138` |
| 2 Changed back sends nothing | missing (proposal); built for returning changes | `BookingMessageCostTest:338` |
| 3 Max 2 proposal messages | missing (limit is 1 proposal ever) | `ProposeBookingTimeAction.php:68` |
| 4 Per phone 3/h held, tell therapist past expiry | missing | only generic `WhatsAppSendBudget.php:66-77` |
| 5 Per therapist 100/day + admin alert | missing | none |
| 6 `whatsapp` queue 1/s, OTP separate | partial | OTP on `whatsapp-otp` `SendBookingOtpJob.php:53`; budget 20/s `config/whatsapp.php:16` |
| 7 Idempotency, 3 retries, permanent failure stops sends | partial | Cache::has/put not atomic `SendBookingPatientMessageJob.php:79-81,173`; tries 3 backoff 10/30; no per-request suppression |
| 8 Send after commit | built+tested | `BookingPatientMessages.php:39-45` | M08 |
| 9 Therapist email batching per patient | partial | per request only |
| 10 Held/merged/suppressed logged with reason | missing | `outbound_messages` has no held/suppressed status |
| Config keys | missing | none of the five new keys in `config/booking.php` |

## Templates

- `booking_time_proposed`: enum and builder exist with 6 variables (`BookingPatientMessageBuilder.php:93-108`). Brief wants 5 variables like `booking_changed`, header, URL button (token only, already right), phone button. Missing from `docs/whatsapp-booking-templates.json`.
- `verification_code`, `booking_confirmed`: missing from `docs/whatsapp-booking-templates.md`.
- Accept sends `booking_accepted` when `BOOKING_PATIENT_UPDATES` is on, `booking_confirmed` when off (`AcceptBookingRequestAction.php:158-160`). Brief table says `booking_confirmed`: kept as is, listed in the report.

## Screens

| Item | Status | Evidence |
|---|---|---|
| Pending card Accept / Edit time / Reject visible | built (Edit time labelled "Propose another time"), Edit time untested | `BookingRequestCard.tsx:116-140` |
| Picker uses public availability, same location | built not tested | `BookingProposalTimes.php:32-56`, `ProposeTimeModal.tsx` |
| Waiting card: proposed + original | built+tested | `ProposalWaiting.tsx`, `AppointmentsPage.requests.test.tsx:333` |
| Countdown, Send now, Cancel, "Sent, expires in X h", limit reached | missing | row type has no fields `appointments.ts:111` |
| Waiting copy says send by hand | defect | `lang-parts/en/physio/appointments.php:20` |
| Calendar held styling | partial (label only) | `agendaModel.ts:56` |
| Calendar "Online booked" badge | built, badge untested | `calendarDefaults.tsx:62` |
| Manage page proposal: new time line, withdrawn copy | partial | `ManageScreen.tsx:191-226`; no withdrawn keys |
| Manage page noindex / no referrer | built | `SpaHost.php:25-30`, `PrivatePageHeaders.php:24` |
| Frontend tests for ProposeTimeModal, ProposalWaiting, manage proposal | missing | none |

## Also recheck

1. Distinct time messages: missing (see above).
2. APP_DEBUG=false on booking routes: handler exists `bootstrap/app.php:107-137`; no booking-route test.
3. E04: likely gap, who-screen lists files with no per-file limit `PatientScreen.php:38-41`; no test.
4. D02: limit test exists `UpcomingLimitBothPathsTest:51`; no parallel test.
5. Clinic phone: limit screen uses the flow location, manage uses the appointment location (`BookingPublicPageService.php:157-162`, `BookingPublicController.php:764`, `ManageScreen.php:51`). Address: candidate `BookingDoneScreenService.php:46` (pending uses flow location). Repro still to do.

## Steps

- [x] P0 audit, this file
- [~] P1 domain: transition exception, replace, remove confirm WhatsApp, config keys (in progress, agent A)
- [~] P2 drafts + debounce + limit + changed back (agent A; migration written, dev DB backed up before running)
- [~] P3 cancel-proposal re-hold + Accept blocked, send-time slot re-check, patient cancel while proposed (agent A)
- [x] P1-P3 (agent A): `InvalidBookingTransition` + `assertTransitionTo`; confirm sends no patient WhatsApp (S28); drafts with 3 min debounce, Send now, changed back, limit 2 sent messages, withdraw re-checks original (`original_slot_lost`, Accept blocked), send-time slot re-check (S22), version on Confirm/Decline (S36), patient cancel while proposed; sheet payload fields. Migration `2026_12_19_000002_add_proposal_drafts_to_booking_requests` (dev DB backed up to ~/db-backups/therapist-2026-12-19-before-proposal-drafts.sql.gz, then migrated). Ran: booking folder 1619 passed, 2 failed (BookingSnapshotTest manage-pending en/ar, stale snapshot), 4 skipped. Open: catch-up sweep for overdue `proposal_dispatch_at`; S22 manual-appointment case untested.
- [x] P4 (agent D): `BookingSendGuard` (+ interface, `GuardsBookingSends`): per phone 3/h held then sent, hold past expiry not sent + therapist told; per therapist 100/day held + admin alert (reuses WHATSAPP_ACCOUNT_UPDATE alert type); 1/s booking rate; atomic idempotency claim; permanent failure blocks the request's number (`whatsapp_blocked_at`, `whatsapp_block_code`); held/suppressed rows in `outbound_messages` as `failed` with reason in `error_code` (frozen admin page unchanged). Migration `2026_12_19_100001_add_whatsapp_block_to_booking_requests` (dev DB backed up to ~/db-backups/therapist-2026-12-19-before-whatsapp-block.sql.gz, then migrated). Tests: BookingWhatsAppLimitsTest S51-S55, S57, permanent failure, log reasons (9 passed); S58 = BookingPatientMessagesTest M08. Gaps: no test for suppressed_changed_back; admin alert has no copy of its own.
- [x] Option (a) (agent F): booking_time_proposed bilingual body, Arabic-Indic digits in AR date/time (location line same text both halves: locations are stored in one language), two URL buttons token-only, routes `booking.manage.accept|reject` write nothing on open and highlight the choice, expired proposal shown as rejected, withdrawn notice tested. Fake inbox catalog regenerated and copied into the running container (image rebuild needed to keep it). Tests: BookingTimeProposedTemplateTest (6), BookingProposalLinksTest (6), manage.test.ts (+4). Snapshots refreshed (only `answerProposal`, `proposal`, `highlight` keys added). Last booking run 1656 passed, 4 skipped, while other agents were editing: to be re-run clean. **Needs Meta approval: edited `booking_time_proposed`, en + ar.**
- [x] P7 (agent E): Edit time visible on the pending card, Accept-blocked text, live countdown with Send now / Cancel, "Sent, expires in X h", limit state, held stripes in calendar and agenda, "patient is not notified automatically" note in AppointmentDetailModal (returning online bookings), manage page sends `version` and shows "New time". Ran: vitest booking lib 159/159, calendar+page+appointments 102/102; tsc clean (both configs). Not run: browser at 390/768 px and RTL, production build.
- [x] Fix-up list, all done ((1) agent F, (2) agent F, (3)-(5) agent G, (6) agent F): (1) manage link opened fresh after a SENT proposal was cancelled or replaced shows plain pending, needs a "proposal withdrawn" notice (rule 2, S40); (2) BookingSnapshotTest manage-pending snapshots stale; (3) catch-up sweep for overdue `proposal_dispatch_at`; (4) S22 manual-appointment test; (5) `recently_booked_limit` 10 / `recently_booked_days` 7 hard-coded in BookingRequestSheetService.php:131-136, move to config; (6) regenerate docker/fake-whatsapp/catalog.json
- [ ] P6b therapist email language read at SEND time from `users.locale` for every booking email (user decision 2026-12-19), incl. link paused / confirmation failed notices that use app.locale (after agent B)
- [~] User chose (a), 2026-12-19: `booking_changed` stays the "appointment moved" notice. `booking_time_proposed` gets the new bilingual body (EN 1-5, underscores, AR 6-10 with Arabic digits), header, footer, no hours in text, two URL buttons Accept `/booking/accept/{{1}}` and Reject `/booking/reject/{{1}}` (token only, index 0 and 1), no Directions. New GET routes that change nothing on open; expired proposal shown as rejected; withdrawn notice (fix-up 1). Needs Meta approval (edited `booking_time_proposed`, en + ar). Agent F.
- [x] P5 template rebuild + docs + templates.json: 5 vars per language (10, bilingual like booking_changed), URL button token only, no phone button (Meta phone buttons are static; phone in the location line), header in Meta definition only; md gained verification_code and booking_confirmed; `BookingTimeProposedTemplateTest` passed (1). Address cap moved to `booking.proposed_address_length`. Fake inbox catalog.json still to regenerate.
- [x] P6 (agent B): per-patient therapist email merge (`therapist_email_quiet_minutes` 5, `moreLines` in mails), distinct time refusals (`AvailabilityService::refusal`, en+ar keys), E04 per-file limit at choice, OTP `otp_wrong_per_phone_per_hour` 5, APP_DEBUG=false clean errors test, recheck 5 (manage link uses the booked location; limit screen uses the flow location or the profile phone, by design; wrong address not reproduced). Ran: booking folder 1620 passed, 2 failed (stale manage-pending snapshot), 4 skipped. Tests: S46-S50, S56 in BookingMessageCostTest; BookingTimeRefusalReasonsTest; BookingErrorResponsesTest; BookingWhoIsThisForLimitTest; BookingOtpVerifyTest; BookingLocationContactTest. Gap: returning "booked" email was instant (fix-up agent G).
- [x] Fix-up agent G: therapist email locale read at send time from `users.locale` (fallback app.locale; `requestExpired` in-app stays default locale by its existing comment); returning "booked" email joins the per-patient quiet window (book then cancel inside the window = no email, in-app already told); `CatchUpOverdueTimeProposalsAction` + `CatchUpTimeProposalsJob` every minute, `proposal_send_catchup_minutes` 2; S22 manual appointment test (passed, no fix); `recently_booked_limit` 10 / `recently_booked_days` 7 in config. Tests: BookingTherapistEmailLocaleAtSendTest (5), BookingMessageCostTest (+5), BookingTimeProposalTest (+4), NeutralPublicAnswersTest updated. Ran twice: 1656 passed, 4 skipped, 0 failed (13390 assertions) each.
- [ ] BLOCKER (not ours, 2026-12-19 22:40): uncommitted waiting-list removal deleted `WaitingListPhoneNormalizer.php`; migration `2026_08_22_180000_remove_waiting_list_ip_uniqueness.php:48` still uses it, so a fresh test DB cannot migrate (MetaWhatsAppWebhookTest 21 failed for this reason) and `/en/home` answers 503 (renderer expects `waitingList`). Waiting for the user.
- [ ] P7 screens (sheet, calendar, edit note, manage page) + frontend tests
- [x] Missing scenarios: `BookingOpenRequestsScenariosTest` S13, S15, S66 (3 passed, run twice); `CodeScreen.resend.test.tsx` S06 (3 passed). Gap: no explicit "code could not be sent" message on the code screen.
- [x] Docs: online-booking-spec.md v1.11 (9.4, 12.4, 12.5, 27 config table, changelog); whatsapp-booking-templates.md aligned. Spec 5.7 (visit counting) not re-checked.
- [x] tsc clean (SPA + renderer). Full vitest: 2699 passed, 5 failed (marketing.home/_kit_site fixtures, home hero cubic), the 5 pass when run alone (24/24). Build (tokens, vite, ssr, prerender) exit 0.
- [x] Race tests `BookingRaceTest` (pcntl_fork, file barrier, committed fixtures, 20 iterations each): S59, S60, S61, S62, S63, S64, returning direct-confirm last slot, D02 portal limit. Run twice: 8 passed (1080 assertions) both times. No bug found, no domain change.
- [x] MetaWhatsAppWebhookTest 2 failures: local `.env` `META_WA_BASE_URL` (fake inbox) leaked into tests; `tests/Pest.php` now pins `META_WA_BASE_URL` to graph.facebook.com. File: 24 passed.
- [x] Final booking suite twice, own DB `therapist_testing_bookingfinal`: 1667 passed, 4 skipped, 0 failed both times
- [~] P9 browser run: manage pages + drawer + edit dialog, en/ar, no console errors. Left: Mailpit Arabic emails, console on booking form steps. Fixed Arabic comma on manage "new time" line (not built yet)
- [~] P10 final-report.md updated
