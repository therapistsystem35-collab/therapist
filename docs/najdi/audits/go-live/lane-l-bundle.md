# Lane L-bundle: result

Written by recon lane R1b from the lane's findings (01:40). The lane wrote no report of its own. **No patch was made.** Nothing is reverted, because nothing was edited. Reason: the bundle is already split well, and every remaining saving changes behaviour.

## What was checked

- Routes: about 100 dynamic imports from `main.tsx`, all lazy. Panel shells are lazy through PanelShell.
- Separate chunks already exist for Chart.js, survey-core, FullCalendar (AppointmentsPage only), DatePicker (react-day-picker plus date-fns, tree-shaken), pusher/echo (useRealtime), icons and overlays. i18n is split per group and per locale.
- main.js before minify: react-dom 645 KB, react-router 229, axios 186, query-core 106, tailwind-merge 105, sonner 68, app code about 75, i18n kit 21.

## Chunk sizes (raw / gzip, bytes)

| Chunk | Raw | Gzip |
|---|---:|---:|
| main | 534,654 | 169,938 |
| SurveyForm | 1,608,627 | 359,564 |
| AppointmentsPage | 298,154 | 87,281 |
| chart | 204,086 | 69,635 |
| physio i18n | 153,785 | 40,692 |
| overlays | 150,297 | 48,270 |
| physio CaseDetailPage | 138,321 | 37,762 |
| physio Settings | 130,321 | 34,619 |
| admin i18n | 116,890 | 35,640 |
| DatePicker | 103,595 | 28,381 |
| useRealtime | 98,000 | 28,223 |
| icons | 52,967 | not given |

Recon 2.2 re-measured these on the s0 build and the numbers match (see `recon-2.2-file-sizes.md`).

## Skipped (not zero-change)

| Idea | Saving | Why skipped |
|---|---|---|
| Lazy pusher/echo inside getEcho | about 37 KB gzip | Realtime starts later. Behaviour change. |
| `ar` date-fns locale only for Arabic | about 3 KB gzip | Adds a lazy fetch for Arabic users. |

## Proposal (for the user, not applied)

- `mainEntryJsBytes` 860,000 to about 560,000. Main is 534,654 today, so it still passes, and pages cannot creep back in.
- Per-sheet gzip limits for the panel CSS. Numbers are in recon 2.2 section 3.
- Total and per-sheet raw limits follow the `@source not` result of lane L-scope, which is a separate patch.

## Decision

No bundle patch tonight. The 5 budget failures (total, admin, patient, physio CSS, site home CSS) are CSS size, not JS. They are lane L-scope's area and the user's call on limits.
