# Recon 2.3 and Wave 3: the 42 failing Vitest tests

Lane W3-vitest, 2026-11-30. Worktree `.worktrees/w3-vitest` (s0 content). Main checkout untouched.

## Result
- All 42 tests were stale tests. Git history shows a deliberate commit for every one (rule 1).
- No code was changed. There is no VISIBLE fix and nothing for decisions-1.
- Only 11 test files differ from s0 (7 `.test.tsx`, 1 `.test.ts`, 2 `.snap`, counted per patch below).
- Full Vitest after all patches (`run-locked.sh heavy`, `CI=true`): **0 failed of 2,495** (2,494 passed, 1 skipped, 309 of 309 files passed). Before: 42 failed.
- The three load-sensitive tests outside the 42 (design.test, clinic scene, Patients) also passed in this run. They are not part of any patch.

## Table
Each patch is `locks/overnight/w3-vitest-<name>.patch` with a `.files` list. Each one applies on its own on top of s0 (`git apply --check` in a scratch copy, all 11 OK).

| Test (count) | Cause | Rule | Commit | Patch | After |
|---|---|---|---|---|---|
| Subscription, all 24 (plan 14, history 7, tab in URL 3) | The Plan/History switch is now a `SegmentedControl` (radio group) in the page header. Tests looked for `tablist`/`tab`/`aria-selected`. Now `radiogroup`/`radio`/`aria-checked`. | 1 | 2f3cf57b7 "many ui enhancments and fixes" (replaced `Tabs` with `SegmentedControl`) | subscription | 25/25 pass |
| AppointmentsPage, 7 | The page opens on the month, tests assumed week. 6 tests now switch to Week first (`openWeek` helper). The feed test now expects the month grid range (31 May to 4 Jul). | 1 | 44efd506b "Add Physio shell parity audit and implement locale toggle functionality" (default view `week` to `month`) | appointments | 31/31 pass |
| marketing.home (en, ar), 2 | The snapshot still has the clinic scene `<figure>`. The code has it commented out: "Temporarily hidden". Two lines removed from the snapshot. | 1 | 53cc6b42a "Port play features: leads pipeline, ..." (hid ClinicScene in `HomeClose`) | marketing-snapshot | passes |
| print appointments-schedule (en, ar), 2 | Snapshots were never recorded for the new entry, and CI mode fails on a missing snapshot. 112 lines added, no existing line touched. | 1 | 53cc6b42a (added the appointments schedule PDF) | print-snapshot | passes |
| messages: "refuses a group the browser does not ship" | The test used `booking` as the unshipped group. `booking` is now shipped. Test uses `mail` (still not shipped). | 1 | a985dc14f "Add styles for therapist detail and settings skin; ..." (added `booking`, `turnstile` to the lazy groups) | messages | passes |
| IncomeStatement: "maps a stale analytics tab value to Accounting" | Test used `loaded()`, which waits for the transaction row "Clinic rent". The Accounting view shows only Quick Entry and the analytics, no rows. Test now uses `open()`. | 1 | 351597bec "React port: settings, subscription, analysis/income, case page polish" (Accounting view shows Quick Entry only; Analytics folded in, see also 44efd506b) | income-statement | 23/23 pass |
| PhysioExercisesPage: pins and Deactivate | The whole exercise card is now a button that opens the exercise, so a third button matches `/Bridge/` with no `aria-label`. Test counts only the labelled action buttons. | 1 | 2f3cf57b7 (`ExerciseCard` got `onClick` navigate) | exercises-page | 18/18 pass |
| CaseDetailPage: "from 1280px ... focuses its heading" | In split view a picked row no longer scrolls or focuses the heading. Test now asserts focus does not move, and renamed. | 1 | 2f3cf57b7 (`showHeading` returns in split view; `reveal = !split`) | case-detail | 93/93 pass |
| SessionExercisesSection: "adds an exercise from the library with its dose" | Adding from the library starts from `standardDose` (3 x 10, once a day, 3 days a week). The saved body has `reps: 10`, test expected `null`. | 1 | 2f3cf57b7 (`standardDose` introduced) | session-exercises | 18/18 pass |
| ProfileTab: "one Profile card ..." | The card no longer has its own title and description (`layout="stacked"`). Test now asserts they are absent, and renamed. | 1 | 2f3cf57b7 (removed `title` and `description` from the `SettingsCard`) | profile-tab | 16/16 pass |
| GlobalPopups: "opens on demand and shows the day" | Chip copy changed from "12d since last visit" to "12 days since last visit" (plural rule). | 1 | 2f3cf57b7 (`d_since_last_visit_count` in `resources/lang-parts/en/physio/shell.php`) | global-popups | 6/6 pass |

## Notes for the morning
- Marketing snapshot (53cc6b42a): the home page clinic scene is hidden on purpose ("Temporarily hidden ... until we re-enable"). If the scene is meant to come back, drop the `marketing-snapshot` patch and re-enable the scene instead. The `scene.test.ts` file is already modified in the working tree (not by this lane).
- Subscription and Appointments: the tests changed to match the UI, no behaviour was changed.
- The Appointments feed test no longer checks the week range. A week press after the month load does not refetch, because FullCalendar already holds those dates.
- Exact test names, reasons and the full failing list: `docs/najdi/audits/react-full-flow-phase-0.md` section 3.2.
