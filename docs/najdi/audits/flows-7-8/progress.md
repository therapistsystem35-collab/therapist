# Flows 7–8 progress

## Completed implementation

- Flow 8 missing Whish amount/currency now holds funds for admin review behind `WHISH_REQUIRE_AMOUNT_CURRENCY=true` by default. Updated X41 verifies no days before verification and one-time “Apply now.”
- Failed callbacks are retried by scheduled reconciliation; tests cover recovery and persistent unknown status with one admin alert.
- Flow 7 is incomplete in the current checkout. Its repository/API/page reverted to the earlier three appointment-count metrics during this turn; the expanded tests fail against that current shape. Visits, request outcomes, visitor share, missed bookings, peak time, and acceptance latency are absent. No 390/1440 English/Arabic browser check was run.
- Added rule-3 duplicate-history rejection coverage. Money rules 1–7 are checked with deliberately invalid fixtures and the checker test uses the populated isolated test database.

## Verification complete

- Subscription suite: 203 passed / 1,269 assertions before the final rule-3 test; focused money suite after it: 15 passed / 45 assertions.
- Analytics tests are currently failing against the current three-count implementation; the temporary expanded aggregate was not retained as verified.
- Vite client and SSR builds passed before the final Flow 7 edits; translation/token export passed. Full prerender was not run. `git diff --check` passed at the earlier checkpoint.
- Test DB `therapist_testing` is distinct from `.env` DB `therapist`. No migrations or external payment/message/mail actions. No containers started and no commit made.

## Remaining before release

- Real parallel-process races E01–E09, 20 rounds each; current race tests are ordered in-process interleavings only.
- Row-by-row rerun of all 124 subscription scenarios, including browser-only rows. Known X04, X36 and G03 failures are still open.
- Complete Flow 7 metrics implementation and browser check at 390/1440 px in English/Arabic.
- Frontend classification: AiUsage issue did not reproduce; 7 Appointments and 4 portal-source failures reproduced in unrelated files. Typecheck also has two unrelated errors in `calendarDefaults.tsx` and `AppointmentsPage.requests.test.tsx`.
- Separate release decisions and evidence are in `report.md`; both flows remain not safe to release until these gaps are closed.
