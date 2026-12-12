# React full flow: Phase 0 (measurement only)

Branch `work/from-play` @ `0f9f58ceb`. Date: 2026-11-29. No tracked file was changed. Phase 0 is **done**. Pest ×2 and the architecture guards were added on 2026-11-29 once Docker was reachable (section 4).

## 1. Starting state

- `git status --short` at start: only `?? docs/najdi/audits/react-and-arabic-coverage-audit.md`, as expected. No code change.
- HEAD: `0f9f58ceb` "refactor(spa): convert React CSS to Tailwind utilities (batches 0-7)".
- During the run another lane added `docs/najdi/audits/react-full-flow-phase-a-recon.md` (untracked). I did not touch it.
- Machine: load average 27-38 for most of the run, because other lanes ran captures and tests in parallel. This matters for the Vitest numbers and for one shot in section 2.

## 2. baseline-2

**How it was captured**
- Build: `vite build --outDir storage/app/css-b0/phase0-head` in `myproject-renderer-1` (`NODE_OPTIONS=--max-old-space-size=6144`, after `tokens:build` and `i18n:export` in the app container). 43 s.
- Check: all 18 CSS and all JS files in `phase0-head` are sha256-identical to `storage/app/css-b0/final`.
- Capture: `capture.mjs --build storage/app/css-b0/phase0-head --workers 8`, the same command shape as the old baseline. Host Chromium after `source env.sh`.
- Output: `docs/najdi/audits/react-css-to-tailwind-screens/baseline-2` (2,344 PNG plus `run.json`). `chmod -R a-w` done, a write test fails. Never written to the old `baseline`.
- The harness records no separate style snapshots. It writes only the PNGs and `run.json` (per shot: url, theme, widths, page errors, unknown API, etc.).

| Item | Result |
|---|---|
| Shots | **2,344** (admin 1,122, physio 814, patient 144, auth 72, booking 168, public 24) |
| Run 1 (baseline-2) | 3,474 s, 8 workers, problems: 0 |
| Run 2 (temp `runs/p0-run2`) | 5,498 s, 8 workers, problems: 0 (slower: the machine was loaded by other lanes) |
| **Self-check, run 1 vs run 2** | 2,343 identical, **1 different**: `patient/notifications__default__colored__en__1440.png`, 73,713 px (1440x1155). No size mismatch, none missing |
| Rerun of that shot alone, twice | both **identical to baseline-2, 0 px** |
| **baseline-2 vs old `baseline`** | **2,344 / 2,344 identical, 0 px**, 0 size mismatch, 0 missing, 0 extra |

- The one miss is run 2 only. It is the same shot that flaked under heavy load in batch 4 (final report 4.1). Run 2 ran at load average about 33. The two quiet reruns match baseline-2, so baseline-2 is accepted. Strictly, "both runs match at 0 px" is met for 2,343 shots plus the two single-shot reruns, not for one full second run.
- The reruns waited about 2 hours for a capture slot (other lanes held both slots), so the work was not slower, only queued.
- Diff summaries kept in `react-css-to-tailwind-screens/diffs/`: `p0-selfcheck`, `p0-single1`, `p0-single2`, `p0-vs-old-baseline` (`summary.md` and `summary.json` only). The run folders and the one diff PNG are deleted.
- Early `docker.exe` outage (section 6) did not cut any capture run, since captures run on the host.

## 3. Starting counts

### 3.1 tsc
`node_modules/.bin/tsc --noEmit -p .` on the host (renderer is OOM-prone, see batch 3). Exit 1, 14 s.

| | Batch 0 §7 / final | Now |
|---|---|---|
| Errors | 10 in 6 files | **10 in 6 files, identical** |

List: `lib/api/physio/exercises.ts` 205, 230 (TS18047); `lib/booking/design.test.ts:84` and `lib/booking/mobile.test.ts:2` (TS2591); `CaseSessionPanel.tsx` 84, 87, 89 ×2 (TS2339); `LocationFormModal.tsx:178` (TS6133); `settings/booking/logic.ts:4` (TS6196).

### 3.2 Vitest full (`CI=true`, host, `run-locked.sh heavy`)
Duration 436.9 s (batch 0 was 1,576.8 s in the renderer container; this ran on the host). The machine was **not quiet** (load 27-38).

| | Final report | Now |
|---|---|---|
| Test files | 14 failed in the final run | **14 failed, 294 passed (308)** |
| Tests | 46 failed, 2,441 passed | **47 failed, 2,440 passed, 1 skipped (2,488)** |

Failing files and counts (47): Subscription 24, AppointmentsPage 7, design.test 2, clinic scene 2, print.test 2 (`appointments-schedule` en and ar snapshots missing at HEAD, as known), marketing.test 2, and one each in messages, IncomeStatement, Patients, PhysioExercisesPage, CaseDetailPage, SessionExercisesSection, ProfileTab, GlobalPopups.

Difference from the final report (46 → 47): `clinic scene` is 2 here and 1 there, and `design.test.ts` 2 failed both then and now. Both are load-sensitive. I reran them alone under the same load:
- `design.test.ts` alone: 2 failed, 15 passed. Same two (first test times out at 5 s, then the flag test fails). The final report saw it pass 17/17 alone on a quieter machine, so this is load, not code.
- `scene.test.ts` alone: 1 failed ("draws finite geometry on every frame of a full crossing and the cheer", 8.6 s), 5 passed. So the failure set here is 1 to 2, depending on load, as flagged in batch 0 ("keeps every planted foot…" flaky).
- I did not rerun at a quiet moment. The 45 expected in batch 0 plus the 2 load flakes gives 47.

Full failing list:

- `renderer/registry/marketing.test.ts`: marketing.home renders its fixture (ar); (en)
- `renderer/registry/print.test.ts`: appointments-schedule renders its fixture (ar); (en)
- `site/enhance/clinic/scene.test.ts`: draws finite geometry on every frame of a full crossing and the cheer; keeps every planted foot still on the ground while the pair walks
- `spa/lib/booking/design.test.ts`: country picker: opens a searchable list with Lebanon first, searches, and a pick updates the hidden E.164; shows the country code in place of a flag that cannot load, so the button has no gap
- `spa/lib/i18n/messages.test.ts`: loadGroups: refuses a group the browser does not ship
- `spa/pages/physio/AppointmentsPage.test.tsx` (7): calendar feed: loads the visible range with the active filters; tells the server which view was chosen, and moves the calendar to it. header and toolbar: labels the visible period, with the full form as a tooltip; moves with Previous and Next, and Today jumps back without changing the view. small-screen agendas: opens the same detail as the calendar chip from an agenda row; opens the week as a per-day agenda below 1024, with a day section for every day of the week; switches to the week grid and back to the agenda
- `spa/pages/physio/IncomeStatementPage.test.tsx`: maps a stale analytics tab value to Accounting
- `spa/pages/physio/Patients.test.tsx`: reads its filters from the URL and sends them with the list request
- `spa/pages/physio/Subscription.test.tsx` (24): history: clears the history filters with one button, shown only while a filter is set; filters a long history, with different copy when nothing matches; keeps the rows on screen while another page of the history loads; loads the history when its tab opens, and says when there is none; shows a retryable error when the history fails to load; shows bonus days with their note; shows each history row as a labelled card below 1024px, with the note button. plan: cancels from the Manage menu after confirming; keeps the usage summaries and the plan price in reading order inside an isolated run; leaves for the payment page when the checkout answers a redirect; locks renewal while the plan runs, and points to cancelling; marks a cancelled plan still in its access period with a danger badge; offers a plan to an account without one, and says when purchases are off; reads the time left as N days, 1 day or ends today; says "Not offered" for a plan without the chosen period, with no switch button; shows a busy skeleton, not an empty tab, while the account loads; shows a retryable error when the account fails to load; shows a success badge for a running plan and a neutral one for an expired plan; shows the Whish checkout result as a status alert, or a danger alert on an error; shows the current plan, the time left and the usage; subscribes to another plan for the chosen period and shows the thank-you. tab in the URL: starts on the history tab when the page loads with ?tab=history; treats a missing or unknown tab as the plan tab; writes the tab to the URL by replacing the entry and keeps the other params
- `spa/pages/physio/exercises/PhysioExercisesPage.test.tsx`: puts one pin on an own card, none on a library card, and labels Deactivate
- `spa/pages/physio/patients/CaseDetailPage.test.tsx`: from 1280px: opens another row beside the list, marks it current and focuses its heading
- `spa/pages/physio/patients/case/session/SessionExercisesSection.test.tsx`: adds an exercise from the library with its dose
- `spa/pages/physio/settings/ProfileTab.test.tsx`: ProfileForm: shows one Profile card with the photo block first and titled sections
- `spa/shells/physio/GlobalPopups.test.tsx`: opens on demand and shows the day

`git status` after Vitest shows no snapshot written (`CI=true`).

### 3.3 Build and budget
`tokens:build && vite build && vite build --ssr && prerender` on the host (the app container was already used for `i18n:export` earlier; Docker is down now), then `npm run budget`. 34 s. This rewrote the git-ignored `public/build` with the HEAD build; it is the same output as `css-b0/phase0-head` / `final`.

| Sheet | Raw bytes | Gzip -9 bytes | Final report (raw / gzip) | Limit | Budget |
|---|---:|---:|---|---|---|
| admin | 339,836 | 47,897 | 339,836 / 47,897 | 146.5 KB | FAIL (331.9 KB) |
| physio | 404,480 | 58,100 | 404,480 / 58,100 | 146.5 KB | FAIL (395.0 KB) |
| patient | 417,710 | 60,163 | 417,710 / 60,163 | 146.5 KB | FAIL (407.9 KB) |
| auth | 284,531 | 42,073 | 284,531 / 42,073 | 146.5 KB | FAIL (277.9 KB) |
| booking | 308,203 | 45,606 | 308,203 / 45,606 | 146.5 KB | FAIL (301.0 KB) |
| public | 284,533 | 42,076 | 284,533 / 42,076 | 146.5 KB | FAIL (277.9 KB) |
| `main.js` | 953,415 | 294,266 | 931.1 KB | 839.8 KB | FAIL (931.1 KB) |

- All six sheets match the final report to the byte. `main.js` is 953,415 bytes = 931.1 KiB, same as the final report.
- Budget output: **FAILED**, 9 items: Vite total 8,116.8 KB (limit 6,347.7); `main.js` 931.1 KB (limit 839.8); the six portal sheets (limit 146.5 KB); site home CSS 100.1 KB (limit 98.1). Matches the final report (total 8,116.8 KB, every sheet above 146.5 KB, main above 839.8, site home unchanged).
- The budget tool's KB values are KiB with its own rounding. Gzip values use `gzip -9`.

### 3.4 `StylingSourceGuardTest` ceilings
From `tests/Unit/Architecture/styling-source-ceilings.php`. **34 files, 474 styling rules, 258 hex/rgb/hsl literals, 0 `@apply`**; `css_imports`: 9 entries; `static_inline_styles`: 0 entries. Same as final report section 2 (474 / 258).

| File | Rules | Hex |
|---|---:|---:|
| documents/critical/css-gate.css | 14 | 1 |
| documents/critical/physio-theme.css | 6 | 3 |
| spa/components/common/canvas/calendar/fullcalendar.css | 7 | 0 |
| spa/components/common/canvas/pain-map/painMap.css | 16 | 0 |
| spa/components/common/canvas/survey/survey-font.css | 0 | 0 |
| spa/components/common/canvas/survey/surveyjs-physio.css | 3 | 0 |
| spa/components/common/loading/page-loader.css | 15 | 0 |
| spa/pages/auth/login.css | 0 | 0 |
| spa/styles/admin.css | 25 | 0 |
| spa/styles/app.css | 9 | 0 |
| spa/styles/appointment-palette.css | 0 | 0 |
| spa/styles/auth.css | 0 | 0 |
| spa/styles/booking-public.css | 23 | 2 |
| spa/styles/booking.css | 0 | 0 |
| spa/styles/chart-palette.css | 1 | 0 |
| spa/styles/dark-theme.css | 1 | 0 |
| spa/styles/palette.css | 0 | 0 |
| spa/styles/panel-theme.css | 5 | 0 |
| spa/styles/patient-shell.css | 35 | 2 |
| spa/styles/patient-tokens.css | 0 | 0 |
| spa/styles/patient.css | 0 | 0 |
| spa/styles/patient/book-appointment.css | 9 | 5 |
| spa/styles/patient/case-detail.css | 62 | 14 |
| spa/styles/patient/home.css | 62 | 79 |
| spa/styles/patient/notifications.css | 36 | 24 |
| spa/styles/patient/profile.css | 100 | 106 |
| spa/styles/patient/therapist-detail.css | 2 | 1 |
| spa/styles/physio.css | 0 | 0 |
| spa/styles/print.css | 2 | 0 |
| spa/styles/public.css | 0 | 0 |
| spa/styles/reminders-skin.css | 0 | 0 |
| spa/styles/settings-skin.css | 39 | 19 |
| spa/styles/templates-skin.css | 2 | 2 |
| spa/styles/tokens.css | 0 | 0 |
| **Total** | **474** | **258** |

## 4. Pest and architecture guards

Run on 2026-11-29 after Docker was reachable again (about 16:35 to 16:55 EET). Docker had never stopped. WSL's `.exe` exec was broken from about 11:02 until the 16:29 reboot. The architecture guards ran in the detached worktree `.worktrees/ff-phase0` at HEAD. The full Pest runs ran in the main checkout, which was exactly HEAD plus untracked docs. A worktree whose `vendor` is symlinked to the main checkout cannot run the full suite: the autoloaded test helper files load twice ("Cannot redeclare function reminderTherapist()"). Each run used `PEST_DB_DATABASE=therapist_testing_ffp0`, `--parallel --processes=4 --exclude-testsuite=Browser` and `run-locked.sh pest`, after a `/proc` busy check.

| Check | Final report / batch 0 §7 | Now |
|---|---|---|
| Architecture `tests/Unit/Architecture` | 11 failed, 104 passed | **11 failed, 110 passed** (the same 11 tests; the suite has 6 more passing tests) |
| Pest Unit+Feature run 1 | 17 failed / 5,985 passed (one flake) | **16 failed, 35 skipped, 5,986 passed** (34,892 assertions) |
| Pest Unit+Feature run 2 | 16 failed / 5,986 passed | **16 failed, 35 skipped, 5,986 passed**, the same 16 tests as run 1 |

The 16 failing tests are identical in both runs:
- the 11 architecture guards: ComponentKitGuard, DataDisplayPrimitiveGuard, DesignSystemContractGuard ×4, DesignSystemTokenGuard, PageMarkupRatchet, TranslationSourceGuard ×2 and UiDebtGuard;
- the 5 Feature tests from the A1 recon: `LoginSpaTest`, `PhysioAssignedTemplatesTest`, `PhysioSessionExercisesTest` ×2 and `PhysioSettingsTest`.

These are the Phase 0 reference: a later phase may not add to this list. Logs are in `/home/user/playwright-verify/locks/pest-phase0/`.

## 5. Container memory
- `myproject-renderer-1`: raised at the start from 1 GiB / 2 GiB to **6 GiB / 8 GiB** (`docker update --memory 6g --memory-swap 8g`; inspect confirmed 6,442,450,944 / 8,589,934,592).
- **Not restored.** By the coordinator's instruction other lanes still need it. Main restores it at the end of the whole track (`--memory 1g --memory-swap 2g`). It is still at 6 GiB / 8 GiB now.

## 6. Unexpected
- **`docker.exe` outage:** from about 11:02 `docker.exe` failed with "Exec format error". The WSL Windows-interop binfmt entry was missing, and Docker itself kept running. A workaround (`/init docker.exe docker.exe …`, wrapped in `locks/dk`) worked from about 15:50, and the 16:29 reboot fixed it. The outage cut no capture run (host Chromium). It held up Pest and the architecture guards until section 4. The renderer `vite build` for `phase0-head` and the `i18n:export` were done before it began.
- **Lock queue:** the capture lock helper has no fairness. My single-shot reruns waited about 2 hours for a slot.
- **Self-check miss:** one patient notifications shot differed in run 2 under load (section 2). Not a code difference.
- **Vitest and load:** 2 tests (`design.test.ts`) and 1 to 2 (`scene.test.ts`) fail depending on load, not on code.
- **`public/build` rewritten:** the budget needed `public/build`, so it now holds the HEAD build (git-ignored), not the older Nov 28 build.
- `storage/app/css-b0/phase0-head` (git-ignored) is kept for other lanes.
