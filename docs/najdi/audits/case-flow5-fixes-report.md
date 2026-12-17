# HUS-85 · Case page fixes

17 December 2026 · work/from-play · Local Physio Demo · [Evidence](case-flow5-fixes-screens/)

## A. Blocking save defect

### Diagnosis in investigation order

1. In local template_fields, 1 and 14 are grid fields with the same seven ROM rows, left/right columns, numeric 0–360 and degree suffix. Fields 2 and 15 have identical seven strength rows, sides, numeric 0–5 and /5 suffix. Their template IDs changed from 1 to 7 and 8. No seed repair was needed.
2. SurveyJsTemplateMapper.php, mapGridElement (561–592), generated equivalent matrixdropdown questions. The names and theralinkFieldId changed with the new field IDs. I compared row keys, titles, cell types, bounds, column names and required flags.
3. FormEntryService.php decodedAnswerValue (current lines 230–240) returns an empty PHP array for an unanswered grid. SurveyJsTemplateMapper.php (153–186) passes it through. In the original SurveyForm.tsx (100–101, 139), assigning it directly to model.data caused SurveyJS to discard named rows. In a standalone reproduction a zero in neck.left serialized to [] with an array seed and to {"neck":{"left":0}} with an object seed. CaseTemplateModals.tsx originally submitted the last React snapshot at line 130. SurveyForm.tsx now normalizes only matrices (74–82), updates on typing (109) and exposes the current data at submit (140) to both modals.
4. A second defect in AssignTemplateRules.php (original 32–38) rejected nested rows even if the browser sent them correctly. Only grid questions belonging to this assignment now accept a matrix. TemplateAnswerValidator still enforces row, column, number and range. SurveyJsTemplateMapper.php encodeGridValue (645 onward) correctly keeps 0 and drops blanks. FillAssignedTemplateAction.php formerly skipped empty optional answers and committed an empty transaction (original 50–80). Now it rolls back an all-empty submission and returns a localized 422. An omitted saved answer stays intact. The successful response body is unchanged. X-Saved-Values carries the count of saved cells and non-grid answers for the success notice.

### Payloads and checks

Original requests were {"answers":{"field_14":[]}} and {"answers":{"field_15":[]}}. These are the observed replacement request bodies in order, one per line.

```jsonl
{"answers":{"field_14":{"neck":{"left":0,"right":42},"shoulder":{"left":110,"right":150}}}}
{"answers":{"field_15":{"deltoid":{"left":0,"right":3},"bicep":{"left":4,"right":5}}}}
{"answers":{"field_14":{"neck":{"left":45,"right":50},"shoulder":{"left":135,"right":160},"elbow":{"left":130,"right":135},"wrist":{"left":65,"right":70},"hip":{"left":100,"right":95},"knee":{"left":110,"right":120},"ankle":{"left":15,"right":0}}}}
{"answers":{"field_15":{"deltoid":{"left":4,"right":5},"bicep":{"left":4,"right":4},"tricep":{"left":3,"right":4},"hamstring":{"left":3,"right":5},"quadricep":{"left":4,"right":5},"gastroc":{"left":3,"right":3},"abd":{"left":2,"right":0}}}}
```

| Gate | Local result |
|---|---|
| ROM and strength | Both passed. Typed with Tab and saved the last value. After each hard reload and reopen all 14 positions matched. Four values plus ten blanks in round one, all 14 in round two. First and last zeros survived. Server counts 4, 4, 14, 14. |
| [Empty](case-flow5-fixes-screens/qa-empty-1440-en.png) | 422, inline explanation and modal stayed open. Pest also verified no filled_at and no clearing prior data. |
| [Network interruption](case-flow5-fixes-screens/qa-offline-1440-en.png) | Aborted the ROM PUT with internetdisconnected. Rechecked all 14 visible positions before retry. Successful retry with the same four values. |
| [Baseline](case-flow5-fixes-screens/qa-progress0-1440-en.png) and [trend](case-flow5-fixes-screens/qa-progress1-1440-en.png) | One form of each type showed one baseline table per type on the same day. Second fills yielded two charts. Both visits were simulated within minutes. |
| S09-F1 | Vitest reads a matrix zero and the still-focused final textarea in one submit. The previous filled_at flag enabled View after the first saved answer. Completion now compares active question IDs with answered IDs. A timestamp with missing questions gives Partially filled and Fill. A sparse matrix answers one question, and unmeasured cells remain blank. Required questions still validate. |
| Other templates | All local grid fields were accounted for. Template 1 has both original fields, 7 is ROM, 8 is strength. No other local custom or system matrix fields were found. The API tests also created a custom grid in an isolated test database. |

### Split audit

Read-only comparison through the decrypted FormAnswer value cast, full string equality including keys, ordering and all cells. The split copied stored answers outside of SurveyJS. No discrepancies.

| Sarah original | Date | ROM copy | Strength copy | Result |
|---|---|---|---|---|
| 1 | May 14 | 42 | 43 | Both exact 11-byte Demo answer strings. Neither is numeric. |
| 3 | Sep 26 | 44 | 45 | 14/14 ROM and 14/14 strength, exact 252 and 243 bytes |
| 7 | Nov 1 | 46 | 47 | 14/14 ROM and 14/14 strength, exact 252 and 243 bytes |

Additional ledger pairs 17 → 48/49 and 18 → 50 also matched byte for byte. No source or copied row was edited.

### QA cleanup

QA Astra, P-90000012, QA Astra Shoulder Review. This pass created only case assignments 57 and 59 (ROM) and 58 and 60 (strength) and their four answers. Original pending assignments 53–56 remained blank. The earlier review inventory is in [the original report](case-therapist-ux-review.md). Keep the QA patient until review.

## B. Case workflow

### Progress and pain

The change table precedes each chart. Each row uses the first and last observed value for the selected measure and side. A lone value has no calculated change. The summary and chart description use the current selection. With Right selected on both cards, the English and Arabic descriptions named only right-side measures. Sarah’s right neck changed from 70° to 72° and right shoulder from 170° to 155°. Right bicep changed from 5/5 to 4/5. The nonnumeric May form is explicitly excluded from each chart.

On Nov 05, 2026 the mouse tooltip showed neck 72° and shoulder 155°. A simulated tap showed deltoid 5/5 and bicep 4/5 for the same date. The chart uses a linear timestamp axis, two short endpoint labels, full dated tooltips and the existing chart interaction for mouse and touch. ROM fits the selected data with padding. Strength retains 0–5. Baselines and empty states use numeric entries only. When a matching assignment is pending, the first action opens it and a secondary action offers a fresh assignment when available.

Overview, Progress and Compare separate the before-treatment series from the final visit. Sarah’s ten sessions show 7 → 1 /10 before treatment and 1 → 0 /10 at the last visit.

### Compare sessions

- The list leaves the layout at every width. At 1440 × 855 the body and list returned to 60 px and 31 px with #10 still selected. The selectors stayed at y = 215 px at scroll offsets 420 and 700. The default switch was checked and the list was absent.
- The #9 → #10 comparison shows 2 → 1 /10 before, 1 → 0 /10 after and 30 → 45 minutes. Showing all revealed equal $30.00 payments. The Progress shortcut selected #1 and #10. Notes and treatment can expand together across both sessions.
- Hidden rows include identical summary values, text, exercises and measurements. Exercises match by trimmed, case-insensitive name, reserving the same side first. Remaining candidates pair in order. Ambiguous matches carry Check. Missing values stay distinct from zero. Only session-linked readings can pair.
- Below 1024 px the two values stack with their session numbers. The earlier visit appears at the reading start. User text uses automatic direction and amounts use isolation. The Arabic review caught a reversed /10 in the headline. The translation now isolates the entire final score and denominator. Session heading and More actions use the existing guarded navigation.

### Assessments

The case showed 9 of 11 filled and 2 pending. Browser counts in both languages were All 11, Pending 2, ROM 5, Strength 3 and Other 3. Pending rows come first. A pending status and explicit unfilled date replace the empty date. Partial entries keep Fill. Row actions have 44 px minimum dimensions.

Assign and fill refreshes the case and opens the newest unfilled entry matching the selected template name. The existing assignment response has no new entry ID. If refresh fails or there is no match the list opens. Identically named custom templates can be ambiguous. Assign only keeps the list open. Both flows have SPA tests with mocked responses.

## C. Smaller changes

- Verified 14 degree suffixes for ROM and 14 /5 suffixes for strength in saved forms. I reopened both pending forms on QA Astra without saving and counted all 14 correct units in edit mode as well. It recognizes the seeded row keys, so unrelated custom grids get no guessed unit.
- Session rows use tabular figures and a before/after key. Empty weight, duration and notes are suppressed in read-only rows. Numeric zero remains visible.
- Known case types are localized. Free text stays as entered. Currency isolation keeps the symbol with its amount in Arabic.
- Closed cases suppress editing guidance. Files and case assignment no longer ask to reopen the current list after success. The active tab is brought inside the scrollable strip and its overflowing edges fade.

## Visual verification

The [local screenshot folder](case-flow5-fixes-screens/) contains 100 before, 100 after and eight QA captures. The before set reflects the local Compare work already present at the start of HUS-85. The files are ignored by Git. Each phase covers five views, five viewport widths including 1280, two languages and two themes. I inspected contact sheets and enlarged individual phone and desktop frames. These are Chromium viewport checks, not physical-device testing. A phone frame shows only part of a long card. The after Progress captures have Right selected on both charts.

| View | Before, English light | After, English light | After, Arabic dark |
|---|---|---|---|
| Right-side progress | [1440](case-flow5-fixes-screens/before-progress-1440-en-light.png) | [1440](case-flow5-fixes-screens/after-progress-1440-en-light.png) | [390](case-flow5-fixes-screens/after-progress-390-ar-dark.png) |
| Sessions 9 and 10 | [1440](case-flow5-fixes-screens/before-compare9-1440-en-light.png) | [1440](case-flow5-fixes-screens/after-compare9-1440-en-light.png) | [390](case-flow5-fixes-screens/after-compare9-390-ar-dark.png) |
| Sessions 1 and 10 | [1440](case-flow5-fixes-screens/before-compare1-1440-en-light.png) | [1440](case-flow5-fixes-screens/after-compare1-1440-en-light.png) | [390](case-flow5-fixes-screens/after-compare1-390-ar-dark.png) |
| Assessments | [1440](case-flow5-fixes-screens/before-assessments-1440-en-light.png) | [1440](case-flow5-fixes-screens/after-assessments-1440-en-light.png) | [390](case-flow5-fixes-screens/after-assessments-390-ar-dark.png) |
| ROM | [1440](case-flow5-fixes-screens/before-rom-1440-en-light.png) | [1440](case-flow5-fixes-screens/after-rom-1440-en-light.png) | [390](case-flow5-fixes-screens/after-rom-390-ar-dark.png) |

### Contrast

Relative luminance ratios from computed foreground and card colours, compositing the selected chip’s 12% primary tint over the card. Both exceed 4.5 to 1. The measured selected buttons were 44 px tall.

| Element | Light text / background | Ratio | Dark text / background | Ratio |
|---|---|---:|---|---:|
| Assessments heading | #0f172a / #ffffff | 17.85 | #f8fafc / #0f172a | 17.06 |
| Selected chip | #0f172a / #e4edf3 | 15.05 | #f8fafc / #12233c | 15.08 |

## Verification

Final paired runs used the local Docker application’s PHP runtime and the project’s Node environment. Pest ran only on the isolated therapist_testing_flow5ux database. The earlier Part A pair passed before B began. I repeated verification after UI edits.

| Check | Run 1 | Run 2 |
|---|---|---|
| npx tsc --noEmit | 0 diagnostics | 0 diagnostics |
| npm run lint | 173 warnings, 0 errors | 173 warnings, 0 errors |
| npm run build | 3572 client modules, 379 SSR, 4 pages | 3572 client modules, 379 SSR, 4 pages |
| Case SPA and survey Vitest | 14 files, 316 passed | 14 files, 316 passed |
| PhysioAssignedTemplatesTest.php | 13 passed, 149 assertions | 13 passed, 149 assertions |

The Vitest command covered CaseDetailPage.test.tsx, the case and common/casepage directories and SurveyForm.test.tsx with two workers. The tests include closed cases, guarded changes, browser Back, custom grids, partial completion and bilingual payment rendering. The UI tests use simulated responses. No files or payments were created to test these flows on a patient. Browser save tests used only QA Astra. Sarah was read only.

The first type check exposed the unrelated existing identifier narrow() in calendarDefaults.tsx at line 129. I used the file’s phone() helper to unblock it. Lint still reports project-wide warnings, including accessibility suggestions. Vite reports runtime font resolution, annotation and chunk size warnings. The local build ran i18n:export. I compared all 356 case-detail translation keys in the generated bundles. The sets match. git diff --check was clean. No migrations, data repairs, deployments or remote environment access.

## Workspace inventory

The working tree includes the preceding audit and Compare work. No deletions. The stat covers tracked changes only. The two reports and two comparison sources are untracked. No files were staged, committed or pushed.

### git status --short

```text
 M app/Domains/Templates/Actions/FillAssignedTemplateAction.php
 M app/Domains/Templates/Repositories/FormEntryRepository.php
 M app/Domains/Templates/Requests/AssignTemplateRules.php
 M app/Domains/Templates/Services/FormEntryService.php
 M app/Http/Controllers/Api/Physio/PhysioAssignedTemplateController.php
 M app/Http/Resources/Physio/Cases/AssignedTemplateResource.php
 M app/Http/Resources/Physio/Cases/CaseTemplateEntryRows.php
 M resources/js/spa/components/common/RecordTable.tsx
 M resources/js/spa/components/common/Tabs.tsx
 M resources/js/spa/components/common/canvas/calendar/calendarDefaults.tsx
 M resources/js/spa/components/common/canvas/survey/SurveyForm.test.tsx
 M resources/js/spa/components/common/canvas/survey/SurveyForm.tsx
 M resources/js/spa/components/common/casepage/CaseSessionList.tsx
 M resources/js/spa/components/common/casepage/TemplateEntryTable.test.tsx
 M resources/js/spa/components/common/casepage/TemplateEntryTable.tsx
 M resources/js/spa/lib/api/physio/caseSession.ts
 M resources/js/spa/lib/api/physio/cases.ts
 M resources/js/spa/pages/physio/patients/CaseDetailPage.test.tsx
 M resources/js/spa/pages/physio/patients/CaseDetailPage.tsx
 M resources/js/spa/pages/physio/patients/case/CaseAssessmentsTab.tsx
 M resources/js/spa/pages/physio/patients/case/CaseHeaderBar.tsx
 M resources/js/spa/pages/physio/patients/case/CaseOverviewTab.tsx
 M resources/js/spa/pages/physio/patients/case/CaseSessionsTab.tsx
 M resources/js/spa/pages/physio/patients/case/CaseTemplateModals.tsx
 M resources/js/spa/pages/physio/patients/case/UploadDocModal.tsx
 M resources/js/spa/pages/physio/patients/case/caseFormat.test.ts
 M resources/js/spa/pages/physio/patients/case/caseFormat.ts
 M resources/js/spa/pages/physio/patients/case/compare/CaseCompare.tsx
 M resources/js/spa/pages/physio/patients/case/compare/compareRows.ts
 M resources/js/spa/pages/physio/patients/case/progress/CaseProgressTab.tsx
 M resources/js/spa/pages/physio/patients/case/progress/ProgressLegend.tsx
 M resources/js/spa/pages/physio/patients/case/progress/ProgressSeriesCard.tsx
 M resources/js/spa/pages/physio/patients/case/progress/progressChart.ts
 M resources/js/spa/pages/physio/patients/case/session/CaseSessionPanel.test.tsx
 M resources/js/spa/pages/physio/patients/case/session/SessionExercisesSection.tsx
 M resources/js/spa/pages/physio/patients/case/session/SessionHeading.tsx
 M resources/js/spa/pages/physio/patients/case/session/SessionTemplatesSection.test.tsx
 M resources/js/spa/pages/physio/patients/case/session/TemplateFillModal.tsx
 M resources/js/spa/pages/physio/patients/case/session/sessionFormat.ts
 M resources/js/spa/pages/physio/patients/case/useCaseForms.ts
 M resources/js/spa/styles/physio.css
 M resources/lang-parts/ar/physio/cases.php
 M resources/lang-parts/en/physio/cases.php
 M tests/Feature/Api/PhysioAssignedTemplatesTest.php
?? docs/najdi/audits/case-flow5-fixes-report.md
?? docs/najdi/audits/case-therapist-ux-review.md
?? resources/js/spa/pages/physio/patients/case/compare/ComparisonDetails.tsx
?? resources/js/spa/pages/physio/patients/case/compare/compareRows.test.ts
```

### git diff --stat

```text
 .../Actions/FillAssignedTemplateAction.php         |  17 +-
 .../Templates/Repositories/FormEntryRepository.php |   6 +-
 .../Templates/Requests/AssignTemplateRules.php     |  20 +-
 .../Templates/Services/FormEntryService.php        |  12 +
 .../Physio/PhysioAssignedTemplateController.php    |  10 +-
 .../Physio/Cases/AssignedTemplateResource.php      |   2 +-
 .../Physio/Cases/CaseTemplateEntryRows.php         |   5 +-
 resources/js/spa/components/common/RecordTable.tsx |   3 +
 resources/js/spa/components/common/Tabs.tsx        |  26 +-
 .../common/canvas/calendar/calendarDefaults.tsx    |   2 +-
 .../common/canvas/survey/SurveyForm.test.tsx       |  19 +
 .../components/common/canvas/survey/SurveyForm.tsx |  39 +-
 .../components/common/casepage/CaseSessionList.tsx |   2 +-
 .../common/casepage/TemplateEntryTable.test.tsx    |   4 +-
 .../common/casepage/TemplateEntryTable.tsx         | 135 ++++--
 resources/js/spa/lib/api/physio/caseSession.ts     |   8 +-
 resources/js/spa/lib/api/physio/cases.ts           |  14 +-
 .../pages/physio/patients/CaseDetailPage.test.tsx  |  57 ++-
 .../spa/pages/physio/patients/CaseDetailPage.tsx   |  66 ++-
 .../physio/patients/case/CaseAssessmentsTab.tsx    |  98 ++--
 .../pages/physio/patients/case/CaseHeaderBar.tsx   |   7 +-
 .../pages/physio/patients/case/CaseOverviewTab.tsx |   4 +-
 .../pages/physio/patients/case/CaseSessionsTab.tsx |  35 +-
 .../physio/patients/case/CaseTemplateModals.tsx    | 187 +++++---
 .../pages/physio/patients/case/UploadDocModal.tsx  |  27 +-
 .../pages/physio/patients/case/caseFormat.test.ts  |   4 +-
 .../spa/pages/physio/patients/case/caseFormat.ts   |  24 +-
 .../physio/patients/case/compare/CaseCompare.tsx   | 512 +++++++++++++--------
 .../physio/patients/case/compare/compareRows.ts    | 102 +++-
 .../patients/case/progress/CaseProgressTab.tsx     |  68 ++-
 .../patients/case/progress/ProgressLegend.tsx      |   2 +-
 .../patients/case/progress/ProgressSeriesCard.tsx  | 180 ++++++--
 .../physio/patients/case/progress/progressChart.ts |  78 +++-
 .../case/session/CaseSessionPanel.test.tsx         |   2 +-
 .../case/session/SessionExercisesSection.tsx       |  12 +-
 .../patients/case/session/SessionHeading.tsx       |  27 +-
 .../case/session/SessionTemplatesSection.test.tsx  |   2 +-
 .../patients/case/session/TemplateFillModal.tsx    |   9 +-
 .../physio/patients/case/session/sessionFormat.ts  |   3 +
 .../spa/pages/physio/patients/case/useCaseForms.ts |   5 +-
 resources/js/spa/styles/physio.css                 |  33 ++
 resources/lang-parts/ar/physio/cases.php           |  65 ++-
 resources/lang-parts/en/physio/cases.php           |  65 ++-
 tests/Feature/Api/PhysioAssignedTemplatesTest.php  |  36 ++
 44 files changed, 1452 insertions(+), 582 deletions(-)
```

### File notes

| Path | Purpose |
|---|---|
| `app/Domains/Templates/Actions/FillAssignedTemplateAction.php` | Count stored values, preserve omitted answers and roll back empty submissions. |
| `app/Domains/Templates/Repositories/FormEntryRepository.php` | Load the question and answer IDs for completion and sort newest first. |
| `app/Domains/Templates/Requests/AssignTemplateRules.php` | Allow nested scalar rows only on the assignment’s own grid fields. |
| `app/Domains/Templates/Services/FormEntryService.php` | Determine completion from active answerable questions. |
| `app/Http/Controllers/Api/Physio/PhysioAssignedTemplateController.php` | Validate by assigned field type and send a confirmed save count. |
| `app/Http/Resources/Physio/Cases/AssignedTemplateResource.php` | Return completion on case and session detail reads. |
| `app/Http/Resources/Physio/Cases/CaseTemplateEntryRows.php` | Report partial entries consistently in lists and retain the timestamp. |
| `resources/js/spa/components/common/RecordTable.tsx` | Support hiding an empty labelled cell in phone layouts. |
| `resources/js/spa/components/common/Tabs.tsx` | Reveal the active tab and fade only overflowing edges in either direction. |
| `resources/js/spa/components/common/canvas/calendar/calendarDefaults.tsx` | Repair the existing unresolved narrow() call with the neighbouring phone() breakpoint helper. |
| `resources/js/spa/components/common/canvas/survey/SurveyForm.test.tsx` | Exercise a real matrix and the focused textarea at submit. |
| `resources/js/spa/components/common/canvas/survey/SurveyForm.tsx` | Normalize empty matrices, expose current answers and render unit suffixes. |
| `resources/js/spa/components/common/casepage/CaseSessionList.tsx` | Allow room for comparison shortcuts and the session pain key. |
| `resources/js/spa/components/common/casepage/TemplateEntryTable.test.tsx` | Check the pending badge and explicit empty date. |
| `resources/js/spa/components/common/casepage/TemplateEntryTable.tsx` | Show partial status, readable headings, touch actions and quiet deletion. |
| `resources/js/spa/lib/api/physio/caseSession.ts` | Use the shared submit and count handling in sessions. |
| `resources/js/spa/lib/api/physio/cases.ts` | Read the save count from response headers for both fill flows. |
| `resources/js/spa/pages/physio/patients/CaseDetailPage.test.tsx` | Cover direct fill, assign only, removal of follow-up prompts and revised case labels. |
| `resources/js/spa/pages/physio/patients/CaseDetailPage.tsx` | Coordinate guarded comparison, return position, Progress actions and immediate fill. |
| `resources/js/spa/pages/physio/patients/case/CaseAssessmentsTab.tsx` | Add status totals and stable pending-first filters. |
| `resources/js/spa/pages/physio/patients/case/CaseHeaderBar.tsx` | Localize known case type labels and leave free text unchanged. |
| `resources/js/spa/pages/physio/patients/case/CaseOverviewTab.tsx` | Use the two-line pain summary and suppress closed-case guidance. |
| `resources/js/spa/pages/physio/patients/case/CaseSessionsTab.tsx` | Hide the list in Compare and add shortcuts and a pain key. |
| `resources/js/spa/pages/physio/patients/case/CaseTemplateModals.tsx` | Open assignments directly, submit current answers and retain failed drafts. |
| `resources/js/spa/pages/physio/patients/case/UploadDocModal.tsx` | Remove the redundant document follow-up. |
| `resources/js/spa/pages/physio/patients/case/caseFormat.test.ts` | Update pain summary expectations. |
| `resources/js/spa/pages/physio/patients/case/caseFormat.ts` | Share translated pain and assessment summaries. |
| `resources/js/spa/pages/physio/patients/case/compare/CaseCompare.tsx` | Render the full-width comparison, pinned dates, filters, summary and linked sessions. |
| `resources/js/spa/pages/physio/patients/case/compare/compareRows.ts` | Pair by name and side, flag ambiguity and compute differences. |
| `resources/js/spa/pages/physio/patients/case/progress/CaseProgressTab.tsx` | Connect pending forms, pain summary and first versus latest. |
| `resources/js/spa/pages/physio/patients/case/progress/ProgressLegend.tsx` | Keep legend labels together at narrow widths. |
| `resources/js/spa/pages/physio/patients/case/progress/ProgressSeriesCard.tsx` | Filter changes, summaries, baselines and accessible chart names together. |
| `resources/js/spa/pages/physio/patients/case/progress/progressChart.ts` | Use timestamp positions, padded axes, short ticks and exact tooltip values. |
| `resources/js/spa/pages/physio/patients/case/session/CaseSessionPanel.test.tsx` | Verify isolated Arabic payment amounts. |
| `resources/js/spa/pages/physio/patients/case/session/SessionExercisesSection.tsx` | Suppress empty optional read-only exercise details. |
| `resources/js/spa/pages/physio/patients/case/session/SessionHeading.tsx` | Expose Compare with previous in the session heading. |
| `resources/js/spa/pages/physio/patients/case/session/SessionTemplatesSection.test.tsx` | Check shared assessment statuses in session rows. |
| `resources/js/spa/pages/physio/patients/case/session/TemplateFillModal.tsx` | Read the active survey at save and keep validation errors visible. |
| `resources/js/spa/pages/physio/patients/case/session/sessionFormat.ts` | Isolate currency strings in payment labels. |
| `resources/js/spa/pages/physio/patients/case/useCaseForms.ts` | Remove the redundant assignment confirmation callback. |
| `resources/js/spa/styles/physio.css` | Retain the earlier comparison print layout using existing tokens. |
| `resources/lang-parts/ar/physio/cases.php` | Provide Arabic labels and validation messages. |
| `resources/lang-parts/en/physio/cases.php` | Provide English labels and validation messages. |
| `tests/Feature/Api/PhysioAssignedTemplatesTest.php` | Verify persistence of partial, full, zero and empty grids and completion. |
| `docs/najdi/audits/case-flow5-fixes-report.md` | Record the HUS-85 investigation, verification and inventory. |
| `docs/najdi/audits/case-therapist-ux-review.md` | Preserve the preceding local therapist review that informed these changes. |
| `resources/js/spa/pages/physio/patients/case/compare/ComparisonDetails.tsx` | Render paired exercise, dose and measurement details at both breakpoints. |
| `resources/js/spa/pages/physio/patients/case/compare/compareRows.test.ts` | Check side changes, duplicate names, signed changes and linked measurements. |
