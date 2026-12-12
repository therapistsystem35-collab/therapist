# Online Booking Phase 2: what changed

Branch `work/from-play`, HEAD `be0549c9a`. **Nothing is committed.** Date 2026-11-25. Spec bumped to **v1.8**.

STOP gate: stopped here. Read section 8 (what is not done or not verified) before approving.

## 1. Baseline (item 7), before any code change

**7a. Stray processes.** Two were running on the host: `docker compose exec ... artisan test --parallel=0 tests/Feature/Domains/Booking tests/Unit/Domains/Booking` (pids 11226 and 11284, state `Tl`, stopped). `pkill` from the Phase 1 session had not removed them. Killed with `kill -9`. Inside the app container nothing was running.

**7b. intl.** Host PHP 8.3.6 has **no intl** (`php -m` empty, `Transliterator` missing). The **app container has it**: `php -m | grep -i intl` returns `intl`, ICU 72.1, `transliterator_transliterate("Any-Latin; Latin-ASCII", "سارة")` returns `sart`. Side finding: Laravel `Str::transliterate("سارة")` returns `sr@`, so the Fortify login throttle key (`FortifyServiceProvider.php:142`) is lossy for Arabic usernames. Not changed.

**7c. Booking tests per directory, with a timeout.**

| Directory | Result |
|---|---|
| `tests/Unit/Domains/Booking` | 7 passed |
| `tests/Feature/Domains/Booking/Support` | helpers only, no tests |
| `tests/Feature/Domains/Booking/*Test.php` (66 files, one at a time, 120 s timeout) | **no file hung**. Slowest 16 s. 65 files pass, 1 fails |
| All booking directories together | 1 failed, 4 skipped, 1148 passed (9922 assertions), 163 s |

**The hang is not a test.** The Phase 1 run died because `php artisan test --parallel=0` is not a valid option in this image ("The --parallel option does not exist"), so paratest printed its usage and the stopped `docker compose` wrappers looked like a hang. Run without `--parallel=0`. No test file or test is excluded.

**Pre-existing failure in Booking:** `BookingOtpDeliveryTest > it retries twice with backoff, then lands in failed_jobs without the code` (`tests/Feature/Domains/Booking/BookingOtpDeliveryTest.php:72`, queue:work `--once` sent 0). Fails before and after my changes. Not fixed.

**7d. Full suite excluding Browser, twice.** `tests/Browser` does not exist on this branch. A single process cannot finish the suite: it dies with `Allowed memory size of 536870912 bytes exhausted` in `zipstream-php/src/File.php:334` right after `tests/Feature/Exports/DirectExportTest`, and again at `-d memory_limit=2G` (in `sebastian/exporter`). Each file in `tests/Feature/Exports` passes alone. So the baseline was taken **per top level directory** (the booking tests are inside it), twice, each run on its own database:

| | passed | failed | skipped | total |
|---|---|---|---|---|
| Baseline run 1 | 5802 | 23 | 30 | 5855 |
| Baseline run 2 | 5800 | 25 | 30 | 5855 |

Failures that are in both baseline runs (not mine): Architecture guards (`ComponentKit`, `DataDisplayPrimitive`, `DesignSystemContract` x4, `DesignSystemToken`, `PageMarkupRatchet`, `TranslationSourceGuard`, `UiDebtGuard`), `LoginSpaTest`, `PhysioAssignedTemplatesTest`, `PhysioSessionExercisesTest` x2, `PhysioSettingsTest`, `ErrorPagesBuildTest` x2, `BookingOtpDeliveryTest`. A few more flip between runs (backup, blog media, exercises, case documents) and pass alone.

## 2. Final result, same method

| | passed | failed | skipped | total |
|---|---|---|---|---|
| After run 1 | 5846 | 26 | 30 | 5902 |
| After run 2 | 5847 | 25 | 30 | 5902 |

Net **+47 tests**. The Booking directory ends at 1 failure, the same pre-existing `BookingOtpDeliveryTest`. Seven failures appear in the after runs but in neither baseline run (`AdminLeadsTest`, `BlogDemoSeederTest`, `GenerateTherapistExportActionTest`, two Exercises files, `CaseAgentBriefDebugLoggerTest`, `DeleteInjuryDocumentActionTest`). Each **passes when run alone** (the two runs share storage while running at once), none touches code I changed. Four baseline flakes did not fail this time.

Also run green: the architecture guards for cross domain imports, domain structure, model responsibility, API contract, unbounded lists, observers, and `tests/Unit/Core/Audit` (502 passed).

## 3. Item 1: spec

`.worktrees/booking-appointment/docs/najdi/specs/online-booking-spec.md` (v1.7) copied to `docs/najdi/specs/online-booking-spec.md`, bumped to **v1.8**. Changelog in section 25 lists every decision of the brief that was built plus yours. Sections updated: header, intro, hold definition, 5.7 link visits, 7.4 (rewritten), 12.1 email wording, 14.5 (new, blocklist), 15.2 rate limit values and the reason, 16.8 migrations, 21 audit events, decision 17, response window default.

## 4. Item 2: OTP and direct confirm

- `config/booking.php`: `otp_enabled` defaults to **true**. The env key `BOOKING_OTP_ENABLED` stays, `.env.example` now says `true`. `tests/Pest.php` still pins it to `false` for every test so a developer `.env` cannot change a result; tests that need it on set it.
- `CreateBookingRequestAction`: with the flag on, **every public patient (new or returning)** needs a verified phone. New rule, whatever the flag says: direct confirm happens only when the phone is OTP verified in the session or the booking comes from the patient portal. A public returning booking without a verified phone becomes a **pending request** on the matched file (`patient_id` set, `phone_verified` false, holds no place).
- `SubmitBookingDetailsAction`: with the flag on, a matched returning patient gets a code too (file match first, then the code). Limit and strike answers still come only after a match.
- `VerifyBookingOtpAction` takes a `direct` flag so a returning patient is not stopped by the pending limit. `SessionPhoneResolver` reads the verified session whatever the flag says. `BookingFlowSteps`, the progress counter and the details screen ask for a code for returning patients too.
- Tests, both flag states: `BookingOtpRulesV18Test` (17 tests), plus the existing flow tests updated.

## 5. Item 3: visit stats

- Per session counting kept, **no IP stored**. Brief item 1.3.6 (hashed IP) dropped.
- `src` (`whatsapp`, `instagram`, `qr`, `direct`) on `booking_link_visits` (unique key now therapist, date, src) and on `booking_requests.src` (nullable). Read from `?src=` on the first page of a session, anything else is `direct`. The WhatsApp share link and the QR download now add `?src=`.
- Obvious bots (preview fetchers, crawlers, scripted clients, empty user agent) are not counted and do not use up the session visit (`BookingSource::isBot`).
- Stats line, English and Arabic: "This month: N visits to your link, M bookings and requests from it. Visits by source: WhatsApp 7, QR code 1, direct 2." Bookings per source are computed in `BookingLinkStatsService` but only visits show in the line.
- Tests: `BookingVisitSourceTest` (8).

## 6. Item 4: rate limits

Values kept: slot listing 180 per IP per minute, submit 90 per IP per hour and 30 per IP per day. A comment in `config/booking.php` explains why (shared IPs on Lebanese mobile networks). Verified and tested in `BookingOtpRulesV18Test`: OTP wrong attempts are **5 per code** (the fifth locks the code, the right code then fails, a new code starts again at 5), and **limiter keys survive phone formatting variants**: seven spellings of one number give one hash and one set of keys, and the 3 codes per hour limit holds across four spellings.

## 7. Items 5 and 6

**Blocklist (item 5).** Table `booking_blocked_phones` (therapist, phone hash, last 3 digits as a label). `BlockBookingPhoneAction` and `UnblockBookingPhoneAction` run under the therapist lock, touch own rows only, and are idempotent. `BookingPhoneStanding` answers "strike limit or blocklist" with one generic BLOCKED answer, used by submit, details and verify. Routes: `POST /api/physio/booking-requests/{id}/block-number` and `DELETE /api/physio/settings/booking/blocked-numbers/{id}`. UI: a "Block this number" button on the pending sheet row (a note shows once blocked) and a minimal "Blocked numbers" card in the Booking tab with Unblock and a confirm. Audit actions `booking_blocklist.added` and `booking_blocklist.removed` are registered in the catalog, labels and presenter, and the rows never hold the phone. Manual booking never reads it (a test scans the Appointments code for it). Strings in en and ar. Tests: `BookingBlocklistTest` (9).

**Email and locale (item 6).** The subject already read ":patient booked an appointment on :date at :time". The line is now ":patient booked an appointment on :date at :time at :location. Check your calendar." and the button "Open calendar"; Arabic updated. **The language switch did not persist per user** (`PUT /api/locale` only wrote the `tl_locale` cookie), so a nullable `users.locale` is added and written by that endpoint. `BookingTherapistNotifier` uses it and falls back to the app locale. The migration is additive, no backfill. Tests: `BookingEmailLocaleV18Test` (6). The "cancelled" email still says "Open your calendar" (outside the brief wording).

**Response window.** The default for a new row is 12 hours from `config('booking.response_window_hours')`. The column default changes with `SET DEFAULT` only, no UPDATE. A test shows an existing row keeps 24.


## 8. Not done, not verified, risks

1. **The brief is not in the repo.** I worked from your Phase 1 decisions and the Phase 1 audit. The link redesign (`link_code`, name part, 301 redirects, admin "Issue new booking link", removing the therapist reset, disabled copy, WhatsApp and QR controls while unsaved, one save control), Open Graph tags and the "Call the clinic" fallback are **not built**. The spec changelog says so.
2. **React checks (run at the end with Node 22 from fnm, `~/.local/share/fnm/node-versions/v22.22.2`; the default `node` on the host is 18 and cannot start vitest).** `BookingTab.test.tsx` passes, including the updated `?src=whatsapp` share link. `AppointmentsPage.test.tsx` has 7 failures (calendar feed, toolbar, small-screen agendas) that **also fail on the untouched HEAD version of the page** (24 passed, 7 failed there), so they are not from this work; the other 24 still pass with my change. `resources/js/spa/pages/physio/settings` and `lib` ran 423 passed, 1 failed (`lib/i18n/messages.test.ts`, not a file I touched). `tsc --noEmit` shows 4 errors, none in my files (`exercises.ts` x2, `mobile.test.ts`, `LocationFormModal.tsx`). `oxlint` reports nothing in my new or changed files beyond two `react(refs)` warnings in `AppointmentsPage.tsx` lines 91 and 114, which are not in lines I added. No new React tests were written for the Block button or the Blocked numbers card.
3. `resources/js/generated/i18n` was regenerated with `php artisan i18n:export` (git ignored).
4. **Existing tests changed** to follow the new rule: `createRequestSubmit` marks the session phone verified for a returning submit unless the test passes `'verified' => false`; returning flow tests go through a code (`publicFlowReturningVerified`); the progress test counts the code step for returning patients; the visits row and response window default (12) in two tests; the old "codes off by default" test is now "on by default in config" plus "codes off" cases. Snapshot JSON files were not re-recorded: the returning path switches codes on only around the code step.
5. **Behaviour to know.** With codes on, a returning patient must receive a WhatsApp code to book directly, so OTP sends and cost rise. With the flag off a returning patient no longer gets an instant confirmation. Production with `BOOKING_OTP_ENABLED` true and `BOOKING_ALLOWED_COUNTRIES=*` still refuses to boot (`BookingConfigGuard`), and true is now the default: **set the country list, or set the flag false, before deploying.**
6. The OTP retry test fails here before and after. The single process memory fatal in the full suite is also pre-existing.
7. No commits, no push. Migrations ran only on throwaway test databases (`therapist_testing_*`). The dev database was not touched.

## 9. Files

New: 4 migrations (`2026_11_25_000001` to `000004`), `BookingBlockedPhone`, `BlockedPhoneRepository`, `BookingPhoneStanding`, `BookingSource`, `BlockBookingPhoneAction`, `UnblockBookingPhoneAction`, `BookingBlockedNumbersResource`, `BlockedNumbersCard.tsx`, `docs/najdi/specs/online-booking-spec.md`, and four Pest files (`BookingOtpRulesV18Test`, `BookingBlocklistTest`, `BookingVisitSourceTest`, `BookingEmailLocaleV18Test`).

Changed (PHP): the create, details and verify actions, `BookingFlowSteps`, `SessionPhoneResolver`, `BookingScreenParts`, `DetailsScreen`, `BookingPublicController`, `BookingFlowResolver`, `BookingFlowState`, `BookingLinkBuilder`, `BookingLinkVisitRepository`, `BookingRequestRepository`, `BookingLinkStatsService`, `BookingPageStatusData`, `BookingSettingsTab`, `BookingRequestSheetService`, `BookingTherapistNotifier`, `BookingConfirmationService`, the DTOs, `BookingRequest`, `User`, `LocaleController`, the two physio controllers, resources, routes, audit catalog, labels and presenter, `config/booking.php`, `.env.example`, `lang/{en,ar}/booking.php` and `booking_mail.php`.

Changed (React and strings): `StatusCard.tsx`, `BookingTab.tsx`, `AppointmentsPage.tsx`, `lib/api/physio/{settings,appointments}.ts`, `settings/testing.ts`, `BookingTab.test.tsx`, `resources/lang-parts/{en,ar}/physio/{settings,appointments}.php`.

## 10. Final check

Booking, I18n, audit and parity tests together: 1 failed, 4 skipped, 1639 passed (12072 assertions). The one failure is the pre-existing `BookingOtpDeliveryTest` retry test. Branch is still `work/from-play`, HEAD `be0549c9a`, **no commit, no merge, no push, no branch created, nothing staged**. The stash list was not changed (a mistaken `git stash` during a lint step was undone with `git stash pop` and every file checked after).
