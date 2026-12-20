# Flow 1, online booking: finish report (17 Dec 2026)

Branch `work/from-play`. Nothing committed or staged. Local only: no VPS, staging or production, and no real WhatsApp or email.

## 1. Is Flow 1 finished?

**Yes, in code and on local. No, it is not live.** It needs the checklist in section 6 (Meta templates, real Turnstile keys, the link move). Nothing with a real provider has been run.

## 2. Counts

| What | Pass | Fail | Skipped | Note |
|---|---|---|---|---|
| Booking backend tests, run twice | 1481 | 0 | 4 | Identical both times. The 4 skips record fixtures |
| Other test files that mention booking (48) | 568 | 8 | 15 | All 8 are UI design-rule checks on files from other work (section 4) |
| Frontend tests, all files | 2602 | 31 | 1 | 31 are in Dashboard, Income statement and the CSS source list, none touched here |
| Type check, build | pass | | | Build made before the last admin edits of another session |
| Parallel race scenarios (O01 to O15) | 15 | 0 | | 20 runs each. O12 missed once in its setup (duplicate fake email), then 20/20 |
| Browser journeys | 43 | 0 | | After fixing my own script selectors. No app fix was needed |

Blocked: 0.

**Not run:** real Meta WhatsApp, real Turnstile, real email delivery, a real phone device (phone width was emulated), and most journeys in all four language and width combinations (only new and returning booking ran in all four).

## 3. Each item

| Item | Done | Main files | Test |
|---|---|---|---|
| 1. Booking code (HUS-89, 90) | Yes | `PatientBookingCodeGenerator`, `ReturningPatientMatcher` | `PatientBookingCodeTest`, `ReturningPatientMatcherTest`, `FileNumberFlowTest`, `BookingCodeNeverForTherapistTest` |
| 2. Booking link (HUS-81) | Yes | `BookingSlugService`, `MoveBookingLinkToNameFormatAction`, `booking:regenerate-links` | `BookingSlugActionsTest`; browser: old link 301 |
| 3.1 "د.", CSP, drawer (HUS-173) | Yes, one part unproven | `BookingTherapistName`, `AppointmentsPage.tsx` | `PublicBookingCalendarTest`, `BookingPatientMessagesTest`, `BookingStrictCspTest`; drawer screenshots en and ar |
| 3.2 Change from the account | Yes | `ChangeAppointmentByPatientAction`, `ChangeBookingModal.tsx` | `PatientChangeAppointmentTest`, `BookAppointmentPage.test.tsx`; browser |
| 3.3 Expiry alert without traffic | Yes | `BookingExpiryWatchdog`, `booking:expiry-heartbeat` | `BookingExpiryWindowTest` (H07) |
| 3.4 `strike_limit` removed | Yes (column kept) | `BookingSettings` | `BookingSettingsActionsTest` |
| 3.5 `npm ci`, calendar tests | Yes | `AppointmentsPage.test.tsx` | 32 pass |
| 3.6 F20 citation | Yes | `booking-final/scenarios.md` | `BookingPatientMessagesTest` "F20 a new child booked by a parent" |
| 4.1 HUS-169 accept dialog | Yes | `AppointmentsPage.tsx` | `AppointmentsPage.requests.test.tsx`, `BookingAcceptDialogHttpTest`; browser child accept |
| 4.2 HUS-170 Back from Review | Yes | `SubmitBookingDetailsAction` | `BookingBackFromReviewTest` |
| 4.3 HUS-171 reject reason | Yes | | `BookingRejectedMessageTest` |
| 4.4 HUS-172 "1 try left", wait text | Yes | | `BookingTriesLeftWordingTest`, `code.test.ts` |
| 4.5 HUS-174 countries, B1 D2 E3 F4 F5 | Yes | | `BookingAllowedCountriesTest`, `details.test.ts`, `BookingTab.test.tsx` |
| 4.6 Guardians | Yes | | `ContactGuardians.test.tsx` |
| 4.7 Blocked numbers, limit warning | Yes | `BlockedNumbersCard.tsx` (restored) | `BlockedNumbers.test.tsx`, `BookingTab.test.tsx`; browser |
| 5. Spec | Yes | `online-booking-spec.md` v1.9 | |
| 6. Full proof | Yes, with the gaps in section 2 | | |

## 4. Choices to check

1. The returning screen keeps the newer wording and "Continue as a new patient" link (your decision).
2. A blocked **new** number is answered like anyone else but is never sent a code, so it never sees the "not available" message. This was already built this way and tested. A blocked **returning** patient sees the message.
3. Changing from the account keeps the same location. The manage link can also change location.
4. Arabic names become `therapist-12345678` in the link.
5. HUS-173 mentions 4 console warnings on the Arabic page. I saw none on any page, so nothing was changed for them. Turnstile shows no visible widget locally.
6. The calendar test now expects month view, which your 16 Dec commit made the default.
7. `npm ci` first failed on root-owned files in `node_modules`. I gave them back to your user from the renderer container.
8. I re-recorded the booking screen snapshots (only `newPaused` and "د." changed) and updated `race.php` from file number to booking code.
9. Not mine and still failing: design-rule checks (case compare and progress pages, admin leads and WhatsApp messages, a legend dot on the calendar page) and the 31 frontend tests. `InfoValueLine.tsx` is missing from the CSS source lists.
10. Another session was still editing admin pages during the proof. The type check broke for a moment while a file was half saved.
11. The browser run used a temporary container on port 8097, because your containers send mail to the Mailtrap sandbox whatever `.env` says. It is removed, `.env` is unchanged.
12. The local dev database now has demo accounts `flowproof.*@example.test` (therapist ids 877 and 878, 878 with booking off) and their bookings. Only 877's link was moved. A backup from before is in `/tmp/claude-1000/s/605991168021/scratchpad/therapist-dev-before-phase6.dump`.

Screenshots: `/home/user/playwright-verify/booking-finish/shots` (outside the repo, delete when you are done).

## 5. Suggested Linear status (Linear not edited)

| Issue | Status | Why |
|---|---|---|
| HUS-81 | In review | Run `booking:regenerate-links` at go live |
| HUS-89, 90 | Done | |
| HUS-91 | In review | Needs one check with real WhatsApp and Turnstile |
| HUS-169, 170, 172, 174 | Done | |
| HUS-171 | In review | Needs the Meta template approved |
| HUS-173 | In review | The CSP warnings could not be reproduced |

## 6. Go live checklist, in order

1. Back up the database.
2. Run migrations (`php artisan migrate`). Booking ones: `2026_12_13_000001`, `000002`, `000003`, `000005`, `2026_12_16_000001`.
3. Booking codes: the last migration fills them. Check with `php artisan patients:backfill-booking-codes` (should say 0).
4. Links: `php artisan booking:regenerate-links --force`. Old links keep working.
5. Meta: approve `verification_code`, `booking_confirmed`, `booking_accepted` (12 variables), `booking_rejected`, `booking_changed`, `booking_cancelled` (`docs/whatsapp-booking-templates.md`).
6. Turnstile: `TURNSTILE_ENABLED=true` with real keys.
7. `BOOKING_ALLOWED_COUNTRIES` (for example `LB`). Production refuses codes with `*`.
8. Keys: `BOOKING_PHONE_HASH_KEY`, `BOOKING_MANAGE_TOKEN_KEY`, `BOOKING_IP_HASH_KEY`, `BOOKING_STATS_SALT`. Never change the phone hash key later.
9. Flags: `BOOKING_ENABLED=true`, `BOOKING_OTP_ENABLED=true`, `BOOKING_TEST_OTP=false`, `WHATSAPP_PROVIDER=meta`, `MESSAGE_CHANNEL` not `log`. Turn on `BOOKING_PATIENT_UPDATES=true` only after step 5.
10. Queue worker running queues `default`, `whatsapp`, `whatsapp-otp`, with delayed jobs.
11. Scheduler running: expiry every 5 minutes, the new expiry heartbeat, daily purge.
12. Build: `npm ci`, then `npm run build`.
