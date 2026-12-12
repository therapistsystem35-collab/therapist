# Phase E items 4 and 5: tsc and Vitest at HEAD 0f9f58ceb

Lane E-tests. Worktree `.worktrees/ff-e-tests`. Nothing committed. Host node (docker.exe interop was broken from about 11:02).

## Numbers

| | Before | After |
|---|---|---|
| tsc (`tsconfig.json`) | 10 errors in 6 files | 0 |
| Vitest, first full run in this worktree (machine load 30+, missing generated files) | 71 failed in 20 files | |
| Vitest, final | | 42 failed in 11 files, all left for the user (2,445 passed, 1 skipped) |

## tsc: each error and its fix

| Error | Fix | Runtime effect |
|---|---|---|
| `lib/api/physio/exercises.ts` 205, 230: `current` possibly null | Added `current === null` to the existing guard in both `setQueriesData` updaters (`'pages' in null` would have thrown). | None for real data. Pure. |
| `lib/booking/design.test.ts:84`, `mobile.test.ts:2`: `node:fs` has no types | `/// <reference types="node" />` at the top of both test files. `tsconfig.json` untouched. A `?raw` import was tried and rejected: Vitest returns `''` for a raw CSS import. | Test only |
| `CaseSessionPanel.tsx` 84, 87, 89: `query` narrowed to `never` | The alias `const session = query.data` narrowed `query` itself. Now `const { data: session, isPending, isError, isFetching, error, refetch } = query;` and the `session === undefined` branch uses those. | None. Pure. |
| `LocationFormModal.tsx:178`: `countries` unused | The prop was dead (no phone picker reads it). Removed from `LocationFormModal`, `LocationsPanel` and the one call in `Settings.tsx`; the `LocationsPanel` test stops passing it. | None. No markup changes. Pure. |
| `settings/booking/logic.ts:4`: `BookingHours` unused | Removed the import. | None. Pure. |

No `any`, no `as`, no ignores. All fixes are pure type or dead-prop removals with no rendered difference, so no screenshots were taken.

## Worktree setup (not code)

Two git-ignored build outputs were missing in the worktree and caused about 25 of the 71 failures: `resources/js/generated/tokens.json` and `bootstrap/ssr/` (the `documents` pages). I copied both from the main checkout (read only). Affected: `renderer/documents.test.ts` (6), `registry/mail.test.ts` (12), `print-exercise-program`, `print-income-statement`, `kit.test.ts`. They now pass.

## Vitest: each failing file

Fixed (code or test setup):

| File | Root cause | Fix | Kind |
|---|---|---|---|
| `lib/booking/design.test.ts` | The country-picker test opens a list of every country in jsdom and filters it: about 3 s a step. It timed out at 5 s and kept running, and its mounted React tree was never unmounted (afterEach only cleared `document.body`). The next test (flag fallback) failed with `''` instead of `LB`. | `testing.tsx` now tracks mounted screens and exports `unmountAll()`; `design.test.ts` calls it in `afterEach`. The picker test gets a 30 s timeout. Assertions unchanged. | test setup |
| `site/enhance/clinic/scene.test.ts` | A 2,700-frame loop with a DOM scan every 30 frames. 3 to 10 s alone, over the 5 s default. | 60 s timeout on that test. | test setup |
| `pages/physio/Patients.test.tsx` "reads its filters from the URL" | The page now also requests `GET /physio/recent-patients` (recent-patients feature), which the test never stubbed, so `api.unmatched` was not empty. | Added `'GET /physio/recent-patients': { data: [] }` to that test's routes. | test setup |
| `lib/booking/mobile.test.ts`, `kit`, `mail`, `documents`, `print-*` | See worktree setup / the tsc `node:fs` fix. | | |

## Left for the user (42 failures, 11 files). The test expectation no longer matches the code, so I did not touch them

| File | Failing | What happens | Why I stopped |
|---|---|---|---|
| `renderer/registry/print.test.ts` | 2 (`appointments-schedule` en, ar) | The snapshot file has no `appointments-schedule` entries at HEAD. With `CI=true` a missing snapshot fails. | Decision: write the two snapshots (`vitest run -u` for that file) or not. I did not write any. |
| `renderer/registry/marketing.test.ts` | 2 (`marketing.home` en, ar) | Snapshot expects `figure[data-clinic-scene]`. `HomeSections.tsx` has `<ClinicScene />` commented out with "Temporarily hidden". | Re-enable the scene or update the snapshot: a product decision. |
| `spa/lib/i18n/messages.test.ts` | 1 | Test uses `booking` as the "group the browser does not ship". `booking` is now in the lazy glob in `messages.ts`. | Test data is stale (use `mail` or `print`), but it changes the asserted message. |
| `spa/shells/physio/GlobalPopups.test.tsx` | 1 | Expects "12d since last visit"; code uses `tChoice('...d_since_last_visit_count')` and prints "12 days since last visit". | Stale expectation. |
| `spa/pages/physio/settings/ProfileTab.test.tsx` | 1 | Expects a `Profile` heading and its subtitle inside `ProfileForm`. The card is now `SettingsCard kind="sheet"` with no title there. | Stale expectation (the parent shows the title). |
| `spa/pages/physio/patients/case/session/SessionExercisesSection.test.tsx` | 1 | Expects `exerciseForm_reps: null`; the form sends `10` (reps prefilled from the chosen exercise). | Stale expectation. |
| `spa/pages/physio/IncomeStatementPage.test.tsx` | 1 | "maps a stale analytics tab value to Accounting": the page maps `analytics` to Sessions, and the test just above it (which passes) asserts exactly that. The two tests contradict each other. | One of them is wrong. |
| `spa/pages/physio/exercises/PhysioExercisesPage.test.tsx` | 1 | Expects one button named /Bridge/ (Deactivate). The whole card cover is now a `button[aria-pressed]` (selection) that also matches. | Stale expectation. |
| `spa/pages/physio/AppointmentsPage.test.tsx` | 7 | Tests assume the default view is week (`2026-06-07` start). The page has `useState('month')`, so the feed starts `2026-05-31`. | Default view is a product decision. File is lane A2B's. |
| `spa/pages/physio/patients/CaseDetailPage.test.tsx` | 1 | Split view (1280 px): the test expects focus on the session heading; `showHeading` now returns early when `split` ("would jump the breadcrumb and sidebar"). | Stale expectation. |
| `spa/pages/physio/Subscription.test.tsx` | 24 | Every `loaded()` waits for `tablist "Subscription sections"`; the page now renders a `SegmentedControl` (radio group), so none is found. 23 fail on that, 1 more (`?tab=history`) fails fast. | Stale role in the shared helper. Changing it is a one-line selector fix but the user must approve. |

## Changed files

Code: `lib/api/physio/exercises.ts`, `pages/physio/patients/case/session/CaseSessionPanel.tsx`, `pages/physio/settings/LocationFormModal.tsx`, `pages/physio/settings/LocationsPanel.tsx`, `pages/physio/Settings.tsx`, `pages/physio/settings/booking/logic.ts`.

Tests / test helpers (all under `resources/js`):
- `spa/lib/booking/design.test.ts`: node types, `unmountAll` in afterEach, 30 s on the picker test.
- `spa/lib/booking/mobile.test.ts`: node types.
- `spa/lib/booking/testing.tsx`: mounted-screen registry and `unmountAll`.
- `site/enhance/clinic/scene.test.ts`: 60 s timeout.
- `spa/pages/physio/Patients.test.tsx`: stub for `recent-patients`.
- `spa/pages/physio/settings/LocationsPanel.test.tsx`: no longer passes the removed `countries` prop and drops the unused `PHONE_COUNTRIES` import.

No assertion value was changed anywhere.

## Final runs

Both with `CI=true`, heavy lock, host node, machine busy with other lanes (load 25 to 35):

- Run 1: Test Files 11 failed, 297 passed (308). Tests 42 failed, 2445 passed, 1 skipped (2488).
- Run 2: identical, same 11 files and same 42 tests. No flaky test was seen.
- tsc: 0 errors.

Note: the 1 skipped test is pre-existing (not skipped by me).
