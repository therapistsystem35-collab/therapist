# Flows 3–4 verification report

Date: 2026-12-16  
Branch: `work/from-play`  
Scope: Patients list (HUS-105, HUS-106) and patient profile (HUS-108). Local seeded account only; no staging/production/VPS or database writes.

## Result summary

Flow 3 is implemented and verified with one phone-search bug fixed. Flow 4 is verified by existing implementation and focused tests. The 1440×900 patient list first row is at 296.5px from the viewport top, within the 320px target. The seeded dataset did not provide a positive Arabic-script patient-name match, so that one search case remains unverified.

## Patients page — HUS-105 / HUS-106

| Check | Result | Evidence |
|---|---|---|
| Total/Open/Closed counts reflect whole-caseload data; Open + Closed = Total | Pass | Browser showed 36 / 23 / 13. |
| Count cards filter the list, stay in sync with Case, and second click returns to All | Pass | Browser checked both card and Case-control directions. |
| Search by name, partial text, extra spaces, and phone | Fixed, pass | Name `Sarah`, partial phone `222`, surrounding spaces, and formatted phone `000 222` checked. Phone display separators are stripped only from the API query; typed text and chip remain readable. Added a regression test. |
| Arabic-script name search | Not run (fixture unavailable) | The seeded page/list exposed no Arabic-script patient name to use as a positive match. Arabic query input was accepted and returned no rows; this does not establish positive matching. |
| Each filter alone; combined filters with search; chips and clear | Pass | Portal and Practice individually, Case/card synchronization, combined `q=Sarah&case=open&account=active&practice=clinic`, removable chips, and Clear filters checked in browser. |
| Pagination resets to page 1 on search/filter change | Pass | Browser changed a filter from page 2 and verified the first page; frontend tests cover reset behavior. |
| Recently opened: empty, populated, correct destination, Escape/outside close, focus return | Pass | Empty menu remains hidden; after visiting a profile, the patient appeared and its link opened that profile. Escape and outside click close it; Escape returns focus to the trigger. Screenshots include populated menu at 390 and 1440. |
| Loading, empty, filtered-empty, error copy | Pass | Browser route-state checks verified each state, including retry affordance. |
| First table row ≤320px at 1440×900 | Pass | 296.5px after; before was 248px. The 48.5px increase remains within target. |

## Patient profile — HUS-108

| Check | Result | Evidence |
|---|---|---|
| Online booking card absent, no gap/dead code/unused translations | Pass | Profile source and rendered screenshots show no card or reserved gap; focused profile tests cover absence. No profile source changes were needed. |
| Missed-booking badge number and hidden states | Pass | Focused `PatientProfilePage.test.tsx` covers positive count, zero, and unavailable data; live seeded profile showed no badge when count was unavailable/zero. |
| Reset for pending booking requests | Pass | Focused reset test passed (1 passed, 31 skipped); reset is offered only for a request with strikes. No DB/backend changes made. |
| Tabs and page actions | Pass | Browser visited Overview, History, Intake, and Visits; Schedule opened its booking dialog; More actions menu opened. Profile frontend tests cover the page actions and badge/card states. |

## Responsive, language, theme, and accessibility review

Saved 48 stable screenshots covering both pages × EN/AR × colored/white/dark themes × 390/768/1024/1440 widths, plus 390/1440 Recently opened menu screenshots and one keyboard-focus screenshot. `after-final/browser-matrix.json` records all viewport measurements and checks.

- All 48 matrix captures loaded. No horizontal overflow was detected at any tested combination.
- Visual review sampled English and Arabic layouts in light/dark/colored themes and mobile/desktop widths. No clipped text or unintended overlap was seen; contrast remained readable.
- Keyboard use was checked for the Recently opened menu, including visible focus, Escape close, and focus return; outside-click close also passed. Profile tab navigation was exercised.
- Final matrix recorded zero browser console/page errors. The test harness disabled local Echo websocket and RUM traffic to avoid browser network-policy and rate-limit noise; this is a local browser harness constraint.

Screenshots: [`after-final/`](after-final/). Before measurements and captures: [`before/`](before/); before captures cover EN/AR and widths 390/768/1024/1440. Patient-row comparison: 248px before, 296.5px after at 1440×900.

## Automated checks

- Focused frontend tests: `Patients.test.tsx` + `PatientProfilePage.test.tsx` — **84 passed across 2 files**.
- Pending booking reset test — **1 passed, 31 skipped**.
- Full frontend suite (`npm run test:spa`) — **282 files: 279 passed, 3 failed; 2,354 tests: 2,322 passed, 32 failed**. Failures were 4 CSS-source-closure assertions in `portalSources.test.ts`, 6 calendar assertions in `AppointmentsPage.test.tsx`, and 22 timeouts in `IncomeStatementPage.test.tsx`. An isolated selection reproduced a calendar-view timeout and an IncomeStatement transaction timeout; the reset test still passed. These failures are outside Patients/Profile. No source files in those failing areas were changed for this task; the worktree already contained unrelated changes there. The Patients/Profile focused suite passes.
- Type check (`npx tsc --noEmit`) — **pass, exit 0**.
- Production build (`PATH=/tmp/theralink-php84:$PATH npm run build`) — **pass, exit 0**, including client, SSR, and prerender builds. Existing build warnings include runtime-resolved font assets and a large chunk warning.
- `git diff --check` — **pass**.

## Changes and remaining items

Changed for this task:

- `resources/js/spa/pages/physio/Patients.tsx`: normalize numeric phone search for the list API while preserving the entered search text.
- `resources/js/spa/pages/physio/Patients.test.tsx`: regression test for formatted phone search.
- `docs/najdi/audits/flows-2-4/after-final/`: browser screenshots and matrix results.
- This report.

The Recently opened row styling is present in the current worktree diff and was preserved during verification. Profile implementation files were not changed. Analytics, header, dashboards, and unrelated dirty worktree files were left untouched. No database/backend changes were made; no commit or staging was performed.

Remaining verification: obtain a local seeded patient with an Arabic-script name and rerun a positive Arabic name search. The full-suite failures listed above remain outside this task's scope and need their own investigation. No other Flow 3/4 blocker was found.

## Suggested Linear status

- HUS-105: Ready for review.
- HUS-106: Ready for review.
- HUS-108: Ready for review.
- HUS-83 / HUS-84: Ready for review, with the Arabic-name fixture verification gap recorded under Flow 3.

Linear was not edited.
