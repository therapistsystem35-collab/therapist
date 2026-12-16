# Flows 7–8 completion report — 16 Dec 2026

## Release decisions

- **Flow 8 subscription renewal: safe to release — NO.** The missing-amount/currency hold and callback retry/alert behavior are implemented and covered. Release blockers remain in the requested verification: the documented race suite requires real parallel processes (the new 20-round tests are ordered in-process interleavings), the full scenario matrix was not rerun row by row, browser scenarios remain unverified, and known scenario failures X04, X36 and G03 remain open.
- **Flow 7 online booking analytics: safe to release — NO.** The current code on disk still exposes only the three appointment-total counts. Visits, request outcomes, linked visitor share, missed bookings, peak day/hour, and acceptance time are not implemented in the current API/UI. The requested 390/1440 English/Arabic browser check was not run.

## Completed

### Flow 8

- Added `WHISH_REQUIRE_AMOUNT_CURRENCY`, defaulting to `true`. With strict verification on, a Whish success without amount or currency is held with no subscription days; an admin task is created. Once a matching response is available, “Apply now” activates once. Updated X41 accordingly and added English/Arabic task text.
- A failed callback remains pending for scheduled reconciliation. A successful retry fulfills once; if status is still unknown, the intent is held for review and admins are alerted once. Tests cover recovery and persistent failure.
- Added a populated test-database money-check case. Tests deliberately create rule violations for money rules 1–7; rule 3 also attempts a duplicate history row and verifies the database unique constraint rejects it.
- Added five 20-round ordered race interleaving checks (renew double-click, same-terms tabs, callback/recheck, admin plan assignment/payment, admin days/payment). These do **not** simulate concurrent processes.

### Flow 7 — incomplete in the current checkout

- The current repository still returns only `total`, `new_patients`, and `returning_patients` for accepted online appointments.
- I drafted the complete aggregate and fixed-data tests, but the repository/API/page files reverted to the earlier three-count implementation during this turn. The expanded tests then failed against the code on disk. I did not leave the temporary expanded implementation presented as verified.
- No 390/1440 English/Arabic browser check was performed.

## Verification

- PHP subscription feature suite: **203 passed, 1,269 assertions** before the final direct Rule 3 guard test; focused money-rule suite after that addition: **15 passed, 45 assertions**.
- Analytics verification is not complete in the current checkout: the fixed-data/API/SQL test and Analysis page SPA test fail against the current three-count implementation. A transient draft version passed some aggregate tests, then the source reverted; do not use its timing as release evidence.
- The current Analysis page SPA test is failing because its expanded assertions expect metrics that are not present in the current three-count page/API. Focused AiUsage failure rerun: **1 passed** (not reproduced).
- Reproduced the other **11 of the prior 12 frontend failures**: seven `AppointmentsPage` calendar-range/event timing failures and four `portalSources` exclusion failures. These concern files outside this work; no Flow 7/8 change caused them, so they were left untouched. No pre-change baseline exists, so “pre-existing” cannot be proven.
- TypeScript check did not pass: existing errors in `calendarDefaults.tsx` (unused `narrow`) and `AppointmentsPage.requests.test.tsx` (`needsName` union). Neither file is part of this work.
- Translation export succeeded with PHP 8.4.27 in the already-running app container; token export and Vite client and SSR builds succeeded. Full prerender was not run. Build emitted existing unresolved font-path and large-chunk warnings.
- `git diff --check` passed. Test database was `therapist_testing`, distinct from local `.env` database `therapist`. No migrations, container starts, live Whish calls, messages, or mail were used. No commit was made.

## Incomplete requested work and known risks

- `docs/najdi/audits/subscription/scenarios.md` has 124 historical rows. The feature suite passed, but every row was not re-executed individually; browser-only rows remain incomplete. Known documented failures X04 (admin plan assignment can be replaced by an older paid plan), X36 (renewal boundary wording), and G03 (write controls remain enabled in read-only mode) remain unresolved.
- E01–E09 require 20 rounds each with real parallel processes. Current tests only exercise sequential interleavings; no race harness/process concurrency was run.
- Browser checks at 390 px and 1440 px in English and Arabic were not performed. No isolated authenticated QA browser session was available without creating and serving a new test account; the task's test-database and no-live-service constraints were preserved.
- The full frontend suite still has the 11 reproduced unrelated failures above, TypeScript has two unrelated errors, and prerender was not run.

## Changes made for Flows 7–8

- `app/Domains/Analytics/Physio/Repositories/OnlineBookingAnalyticsRepository.php` (current implementation remains three counters)
- `app/Domains/Analytics/Physio/Presenters/PhysioAnalysisPresenter.php`
- `app/Domains/Subscriptions/Services/SubscriptionMoneyCheck.php`
- `app/Domains/Subscriptions/Whish/Services/WhishCheckoutService.php`
- `app/Domains/Subscriptions/Whish/Services/WhishPaymentNotifier.php`
- `config/subscriptions.php`, `.env.example`, `lang/en/subscription.php`, `lang/ar/subscription.php`
- `resources/js/spa/lib/api/physio/analysis.ts`, `resources/js/spa/pages/physio/AnalysisPage.tsx`, `resources/js/spa/pages/physio/AnalysisPage.test.tsx`
- `resources/lang-parts/en/physio/analytics.php`, `resources/lang-parts/ar/physio/analytics.php`
- `tests/Feature/Domains/Analytics/OnlineBookingAnalyticsTest.php`
- `tests/Feature/Subscriptions/SubscriptionCloseOutTest.php`, `SubscriptionMoneyRulesTest.php`, `SubscriptionRaceInterleavingsTest.php`
- `tests/Support/subscription-payment-helpers.php`
