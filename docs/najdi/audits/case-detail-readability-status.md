> **Superseded (2026-11-20).** This status is replaced by `docs/najdi/audits/case-detail-calm-colour-recon.md` and the pass that followed it (safety banner, one read pattern, two-thirds Background). Kept for history; the rest is not updated.

# Case detail readability pass: status at stop

Stopped on request on 2026-11-20, branch `work/from-play`, on top of commit `72963eee6`. Nothing is staged or committed. The work is unfinished: the tree does not type-check yet (3 errors, listed below) and no visual check has been done.

Plan and recon: `docs/najdi/audits/case-detail-readability-recon.md`. The frozen implementation plan and brief are in the session scratchpad and are summarised here where they matter.

## 1. Done

### Phase 1
- Recon document written and approved.

### Baselines, recorded before the first edit
| Suite | Result |
|---|---|
| Vitest, full SPA | 1740 tests: 1737 pass, 3 fail (2 stale assertions in `CaseDetailPage.test.tsx`, 1 in `ChartJs.test.tsx`) |
| Architecture guards | 113 tests: 109 pass, 4 fail (hits in `DashboardPage.tsx`, `ExerciseDetailsModal.tsx`, `AppointmentsPage.test.tsx`, `CaseOverviewTab.tsx`) |
| Pest, full | 5162 pass, 25 fail, 34 skipped |

### Pure logic (finished, tests green)
- `components/common/casepage/caseText.ts`: notes parser, alert hoisting, paragraph split, first sentence, medication split, `isFilled`.
- `components/common/casepage/caseText.test.ts`: 40 cases, including a time, a URL, Arabic labels and the real demo note.
- `pages/physio/patients/case/caseFormat.ts` and its test: `fieldKey`, row order constants, `orderByKey`, `noteLabelSets`, `noteBlockTitles`. Additive only.

### Tokens, icons, lang (finished, six guard files green)
- `styles/tokens.css`, `styles/dark-theme.css`: new `--soft-success`, `--soft-success-foreground`, `--soft-success-border`, mapped in `@theme inline`. No existing value changed.
- `components/common/icons/index.ts`: nine new exports (calendar-check, clipboard-check, flag, notebook-text, person-standing, pill, shield-alert, target, trending-down).
- `resources/lang-parts/{en,ar}/physio/cases.php`: 8 new keys and 4 label-alias keys with your Arabic forms. Key sets identical in both files.

### Shared components (finished, 85 casepage tests green)
New in `components/common/casepage/`:
- `CaseFieldList.tsx`: label beside value rows (180px label column from 768, stacked below), emphasis row for Diagnosis, empty value, medication list, facts line.
- `CaseLongText.tsx`: paragraphs from blank lines, six line clamp by max height, Show more / Show less at 44px. `ClampedText` untouched.
- `CaseNoteText.tsx`: Precautions, Red flags, Goals and Plan blocks; alerts hoisted above the clamp.
- `CaseDischargeDraft.tsx`: Draft badge, first sentence, View / Hide in place, Edit.
- `CaseOverviewGrid.tsx`: the three-row Overview layout with the stretching Pain trend card.
- `severity.ts`: one shared severity dot map.

Changed:
- `CaseRead.tsx`: `CaseCardTitle` has a tone (brand, success); added `CaseInlineLabel` and `PainMapSeverityLegend`.
- `CasePageParts.tsx` and `case/CaseHeaderBar.tsx`: header meta items can carry the aria-hidden severity dot. Body area rule unchanged.
- `PainProgressionCard.tsx`: `fill` prop so the chart grows with the row.
- `CasePage.test.tsx`: new tests for all of the above.

### Verification tooling (written, not run)
- `/home/user/playwright-verify/case-readability-shots.mjs`: screenshots at 390, 768, 1024, 1440 in light and dark, layout metrics, measured contrast, and capture-then-abort of each edit form's PUT.
- The Sarah Demo case payload was exported read-only from the local database (patient 1, case 2) to feed it. No data was written.
- `docs/najdi/audits/case-detail-readability-screens/` exists and ignores its own contents. It is empty.

## 2. Stopped mid-way (pages package)

The agent wiring the pages was stopped while editing the page test file. State of its files:

| File | State |
|---|---|
| `case/CaseOverviewTab.tsx` | Rewritten to the new layout and components. Only layout classes remain in it. Not yet verified in a browser or by its tests. |
| `case/CaseBackgroundTab.tsx` | Rewritten. One type error at line 150: `string \| null` passed where `string` is expected. |
| `case/CaseAssessmentsTab.tsx` | Pain map card has the icon header. |
| `resources/lang-parts/{en,ar}/physio/cases.php` | Sentence-case labels applied, `referral_diagnosis` renamed ("Referring doctor's diagnosis" / "تشخيص الطبيب المحيل"), `case_details` and `timeline` removed. Translations regenerated. |
| `pages/physio/patients/CaseDetailPage.test.tsx` | Partly updated (83 lines added, 23 removed). Two type errors at line 1237 (`Element` used as `HTMLElement`). Not run since the edit, so its pass/fail state is unknown. |

`npx tsc --noEmit` now reports 5 errors: the 3 above plus the 2 that were there before in `lib/api/physio/exercises.ts`.

## 3. Still to do

1. Fix the three type errors above.
2. Finish `CaseDetailPage.test.tsx`: check every assertion in the plan's test list is updated, then get the file green, including the two formerly stale assertions.
3. Cleanup: delete `CaseReadField`, `CaseReadGrid`, `CaseReadList`, `CaseActivityTile`, `CaseEmptyValue` from `CaseRead.tsx` and their tests in `CasePage.test.tsx`. Only those two files still reference them. `CaseFactTile`, `CaseHighlightField` and `CaseTileGrid` stay because `ExerciseDetailsModal.tsx` uses them.
4. Guards: run the architecture tests and confirm no hit names a file from this pass. Expected `bare_spans` 62 to 60, which is exactly its ceiling, so `page-markup-ceilings.php` should not need an edit.
5. Build. `npm run build` cannot run as one command here: its first step needs PHP, the host PHP fails the composer platform check, and the app container has no Node. Run `php artisan i18n:export` in the container, then tokens, vite, ssr and prerender on the host.
6. Run the screenshot script and review: no horizontal scroll, labels above values below 768, no empty strip at 1440 in either column, 16px block padding on phones, 44px targets.
7. Contrast table from the measured values, light and dark.
8. Payload proof: one captured and aborted PUT per edit form, compared with the table in recon section 1.
9. `npm run lint`, `npm run test:spa`, guards, then Pest twice, each compared with the baselines above.
10. Final list of changed files, `git status --short` next to `git diff --stat`.

## 4. Decisions made during the work that you have not seen

1. Known labels also open a block at the start of a sentence, not only at the start of a line. Reason: in the real demo note, "Goals:" follows a full stop in the middle of a line, so under the brief's rule D4 it would never become a block, yet verification asks for a Goals block with the demo text. A label word without the colon ("Red flags (…) were screened") still stays in place, and other short labels still count only at line start. Say so if you want the strict rule back; it is one branch in `parseNotes`.
2. No heading was added to the Assessments templates card or the Files card. They are untitled on purpose and four tests pin that. Only cards that already had a title got the icon header.
3. The "Draft" badge is neutral, not amber, since draft is not a clinical state.
4. The discharge card on an open case has its Edit inside the draft line, not in the card header, so there is one Edit and not two.
5. The pain map legend dots are now aria-hidden. The severity names beside them are unchanged.

## 5. Not mine in the working tree

- `resources/js/spa/components/common/canvas/calendar/fullcalendar.css` (modified)
- `docs/najdi/audits/branch-port-plan.md` (untracked)
