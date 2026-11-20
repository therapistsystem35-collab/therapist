# Case detail page, pass 4 (one colour, plain readable text): recon

Phase 1, read-only. Written 2026-11-20 on branch `work/from-play`, on top of `72963eee6`, with the pass 3 work uncommitted in the tree. The only file this phase writes is this doc. Nothing is staged, stashed or committed.

Abbreviations: `CP` = `resources/js/spa/components/common/casepage/`, `CASE` = `resources/js/spa/pages/physio/patients/case/`, `SPA` = `resources/js/spa/`.

## 1. State of pass 3 on disk

**Pass 3 is finished in code. Its status doc is stale.** `case-detail-readability-status.md` was written at 14:10. The page files were edited again until about 20:14 and the open code items in it are now done:

| Status doc item | Now |
|---|---|
| 3 pass 3 type errors (`CaseBackgroundTab.tsx:150`, two in `CaseDetailPage.test.tsx:1237`) | Gone. `npx tsc --noEmit` reports only the 2 errors that were already there before pass 3, in `lib/api/physio/exercises.ts:205,230` (`'current' is possibly 'null'`). |
| `CaseDetailPage.test.tsx` half updated | Green (below). |
| Cleanup: delete `CaseReadField`, `CaseReadGrid`, `CaseReadList`, `CaseActivityTile`, `CaseEmptyValue` | Done. No `.tsx` in `resources/js` names any of them. |
| Readability tests | Green. `CP/`, `CASE/` and `pages/physio/patients/CaseDetailPage.test.tsx`: **14 files, 294 tests, all pass.** |
| Guard hits from pass 3 files | None (see 2). |
| Screenshots, contrast table and PUT payload proof (status items 6 to 8) | No output on disk. `case-detail-readability-screens/` holds only its `.gitignore`. The screenshot script was edited at 20:03 and the folder was emptied at 20:25, so they were likely taken and then deleted, as the screenshot rule says. There is no record of what they showed. |

The status doc still lists these as open, but you have reviewed pass 3 on real text and called it in, so this recon goes on. The doc should be marked as superseded once pass 4 lands.

Other sessions are working in the same checkout right now (the Subscription, Appointments fill and Analysis/Income recon docs and scripts were edited between 20:11 and 20:43). Their work in progress shows up in the baselines below.

## 2. Baselines (before any pass 4 edit)

| Suite | Command | Result |
|---|---|---|
| TypeScript | `npx tsc --noEmit` | 2 errors, both pre-existing: `lib/api/physio/exercises.ts:205` and `:230`. |
| Vitest, full SPA | `npm run test:spa` | **1903 tests: 1897 pass, 6 fail** (255 files, 4 failing). |
| Architecture guards | `php artisan test tests/Unit/Architecture` (container) | **113 tests: 107 pass, 6 fail** (337 assertions). |
| Pest, full | `php artisan test --parallel --processes=4 --exclude-testsuite=Browser` (container) | **5221 tests: 5157 pass, 30 fail, 34 skipped** (29029 assertions, 552 s). No other run was live when it started. |

Failing Pest tests by file (30). None touches the case page, and the 6 guards are the ones listed below:
- `Unit/Domains/Appointments/Services/AppointmentReminderTemplate…` (11): template name `theralink_appointment_reminder` against `_private`, and a `MessageDeliveryException` that is not thrown.
- `Feature/Domains/Appointments/AppointmentReminderTest` (3): the same template name assertion.
- `Feature/Domains/Booking/BookingOtpSendTest` (2) and `BookingNotificationsTest` (1): the same template and `'unavailable'` assertions.
- `Feature/Errors/ErrorPagesBuildTest` (3): `public/build/errors/{500,502,503}.html` is missing. The build output is not there; this is not a code failure.
- `Feature/Api/PhysioSessionExercisesTest` (2): a 422 where a 200 is expected, and `Class Database\Factories\Domains\Exercises\Models\ExerciseFactory not found`.
- `Feature/Api/PhysioAssignedTemplatesTest` (1): it rejects a nested … (array mismatch).
- `Feature/Exports/PdfRenderContractTest` (1): no PHP PDF package … (`ReactOnlyDebt` ceiling).
- `Unit/Architecture`: `DesignSystemContractGuardTest` (4), `PageMarkupRatchetTest` (1), `UiDebtGuardTest` (1).

The pass 3 baseline was 5162 pass, 25 fail and 34 skipped out of the same 5221 tests. The 5 extra failures come from other work in the tree since then.

Failing Vitest tests (none in a case file):
1. `components/common/canvas/charts/ChartJs.test.tsx`: rebuilds the chart with the new theme colors when html[data-theme] switches (was failing at the pass 3 baseline too).
2. `pages/admin/SystemActivity.test.tsx`: starts over from the first page when the server drops a stale cursor (12.9 s, likely a timeout under load).
3. `pages/physio/Subscription.test.tsx`: shows a busy skeleton, not an empty tab, while the account loads (10.4 s).
4. `pages/physio/Subscription.test.tsx`: shows the current plan, the time left and the usage.
5. `pages/physio/Subscription.test.tsx`: subscribes to another plan for the chosen period and shows the thank-you.
6. `pages/physio/pageTitles.test.tsx`: titles the income statement page.

Items 2 to 6 sit in files another session is editing now (Subscription, income/analysis). Vitest ran while Pest was loading the machine, so the two slow ones may be timeouts and not real failures. Compare names, not only counts, in Phase 2.

Failing guards (no hit names a case page file):
1. `DesignSystemContractGuardTest`, pages use the design system controls: raw `<button>` in `pages/physio/AnalysisPage.test.tsx:16`.
2. Same file, no `tm-`/`fi-`/page prefixes: `DashboardPage.tsx:310,311`, `case/session/ExerciseDetailsModal.tsx:12`.
3. Same file, layout allowlist classNames: 143 hits in `DashboardPage.tsx`, 29 in `ExerciseDetailsModal.tsx`, 2 in `AnalysisPage.tsx`.
4. Same file, icons sized through the kit: `AnalysisPage.tsx:76,79`.
5. `PageMarkupRatchetTest`: `classless_divs is 8, ceiling 7`. The bare `<div>`s are in `Subscription.tsx` (3), `ExerciseDetailsPage.tsx` (2), `SubscriptionPlans.tsx`, `SystemActivity.tsx` and `ExerciseDetailsModal.tsx` (1 each). None is a case file.
6. `UiDebtGuardTest`: `page_prefixes => 3` (the same three prefix hits as item 2).

At the pass 3 baseline these were 1740 Vitest tests and 113 guards with 4 failing. The tree has grown since then through other work.

## 3. Label beside value layout and who uses the long text components

**Where it is decided.** `CP/CaseFieldList.tsx`:
- `:14` the `dl` is a container: `@container m-0 flex flex-col divide-y divide-border`.
- `:17` `ROW`: `grid grid-cols-1 gap-1 py-3 first:pt-0 last:pb-0 @[40rem]:grid-cols-[180px_minmax(0,1fr)] @[40rem]:gap-x-4 @[40rem]:gap-y-0`. The label column switches on a **container query at 40rem (640px) of the list width**, not at the 768px viewport its header comment (`:7`) claims. Removing D1's beside layout means removing the `@[40rem]:` classes on `:17` and the `@[40rem]:pt-0.5` on the `dt` (`:26`).
- `:19` `ROW_EMPHASIS` adds the 3px brand bar (`before:-start-3 before:w-[3px] before:bg-primary`) and `data-emphasis`.
- Label `dt` (`:26`): `text-label font-medium text-muted-foreground`. `text-label` is 0.78rem (12.48px) with a 1.1rem line height (`styles/tokens.css:419-420`).
- Value `dd` (`:20`): `max-w-[70ch] text-[15px] leading-[1.6] text-foreground` (`CASE_READING_TEXT` from `CP/caseReading.ts:2`). The 70ch cap is already on the `dd`.
- Other parts: `CaseFieldEmpty` (`:40-68`), `CaseFieldItems` (medication `ul`, `:71-81`), `CaseFactsLine` (`:86-100`, its own `text-label` `dt`s and an icon per fact).

**Usages.** All are on the therapist case page. Nothing else would be restyled by accident.

| Component | Production callers | Tests |
|---|---|---|
| `CaseFieldList` / `CaseField` / `CaseFieldEmpty` / `CaseFieldItems` / `CaseFactsLine` | `CASE/CaseOverviewTab.tsx:172-186` (Clinical summary), `CASE/CaseBackgroundTab.tsx:119-151` (facts line, Reason for referral, Activities) | `CP/CasePage.test.tsx:288-341`, `CaseDetailPage.test.tsx:569,1199-1205` |
| `CaseLongText` (`CP/CaseLongText.tsx:63`) | `CaseOverviewTab.tsx:175,184` (Diagnosis, Cause), `CaseBackgroundTab.tsx:128,151` (referral rows, activity rows) | `CasePage.test.tsx:343-365` |
| `CaseNoteText` (`CP/CaseNoteText.tsx:53`) | `CaseOverviewTab.tsx:204` (Notes card), `:218` (discharge summary of a closed case), `CP/CaseDischargeDraft.tsx:49` (open draft, `clamp={false}`) | `CasePage.test.tsx:367-388` |
| `ClampedText` (`components/common/session/SessionText.tsx:16`) | `CASE/session/SessionNotesSection.tsx:30,33` (notes, feedback), `CASE/session/SessionTreatmentSection.tsx:60` (treatment) | `CaseSessionPanel.test.tsx` |

No patient portal, modal or PDF uses any of them. `pages/patient/CaseDetailPage.tsx` imports nothing from `casepage/`.

## 4. Clamping today

| | `CaseLongText` (via `CaseClamp`, `CP/CaseLongText.tsx:40-60`) | `CaseNoteText` | `ClampedText` (session card) |
|---|---|---|---|
| Line count | 6, as the literal `max-h-[9.6em]` (`:50`, "6 x 1.6em"). No named constant. | Same `CaseClamp` | 6, Tailwind `line-clamp-6` (`SessionText.tsx:21,32`) |
| Mechanism | max-height plus a mask fade `linear-gradient(... calc(100%-3em), transparent)` while collapsed | Same | Native `-webkit-line-clamp` |
| Scope | One clamp per field | **One clamp around the whole non-alert body, i.e. per card.** Red flags and Precautions are hoisted above it (`:55-69`). Goals, Plan and paragraphs share that one clamp. | Per column |
| Toggle | `CaseTextButton` (`:13-38`): `min-h-11 min-w-11 text-[13px] font-semibold text-primary-ink`, `aria-expanded`, `aria-controls`, `kit.show_more` / `kit.show_less` | Same | Own button, `text-[0.8125rem] font-semibold text-primary`, `max-lg:min-h-11` (44px only below 1024) |
| Overflow test | `useClampOverflow` (`components/common/RecordTable.tsx:511-531`): `scrollHeight > clientHeight + 1`, ResizeObserver, boolean only, idle while open | Same | Same hook |

**The "..." on its own line.** There is no literal "..." in the code. It is the browser's line-clamp ellipsis. The text is `whitespace-pre-wrap`, so when the sixth visible line is a blank line between stored paragraphs, the ellipsis is the only thing on that line. That is most likely what the review saw.

**"Do not clamp when fewer than three lines would be hidden" without editing `ClampedText`: yes.** The clamp can be rebuilt in `CP/` from scratch:
- `scrollHeight` reports the full content height whether or not a max-height cuts it off, so one measurement is enough. No hidden measuring copy is needed.
- Read the line height from `getComputedStyle(el).lineHeight` (24px at 15px / 1.6).
- Clamp only when `scrollHeight > (8 + 3) x lineHeight`, i.e. 11 lines or more. Below that, render the whole text and no toggle.
- Re-measure on resize and text change with a ResizeObserver, like `useClampOverflow`.
- The 0.8em paragraph gaps count as part of a line, which is close enough for a three line threshold.

Smallest change: one new hook (`useClampExcess(ref, lines, minHidden)`, in `CP/`) and one new `CaseClamp` mode, replacing the hard-coded `max-h-[9.6em]` with an 8 line value. `ClampedText` and `useClampOverflow` stay untouched. `SessionTreatmentSection` keeps using `ClampedText`, so it keeps a reader (see 11, Q4).

## 5. From the notes parser to the Notes card, and how to feed a banner

Today:
- `CASE/CaseOverviewTab.tsx:90-91` builds `noteLabelSets()` and `noteBlockTitles()` (`CASE/caseFormat.ts:89-100`) on every render.
- `:203-204` passes only the **raw string** to `<CaseNoteText text={data.notes} labels titles />`. Its only other use of `data.notes` is `isFilled`, to choose the empty line.
- `parseNotes` (`CP/caseText.ts:103`) and `hoistAlerts` (`:153`) are called in one place, inside `CaseNoteText` (`CP/CaseNoteText.tsx:54`), on every render with no memo.
- `hoistAlerts` returns `{ alerts, rest }`. `alerts` holds the `red_flags` and `precautions` blocks in source order. "Contraindications" is a `precautions` alias (`resources/lang-parts/en/physio/cases.php:254`), so it is already an alert.
- `CaseOverviewGrid` (`CP/CaseOverviewGrid.tsx`) gets the cards as `ReactNode`s and never sees the data.

**Proposed (one parse, no new request):**
1. In `CaseOverviewTab`, compute once with `useMemo(() => hoistAlerts(parseNotes(data.notes, labels)), [data.notes])`. This is logic, not markup, so the page file rule allows it.
2. A new `CP/CaseSafetyBanner.tsx` takes `blocks={alerts}`, `titles` and an optional `onEdit`, and renders them with the existing `TONE` styles for precautions and red flags.
3. `CaseNoteText` gets a second input, `blocks` (already parsed, alerts removed), next to `text`. The Notes card passes `rest`. The discharge views keep passing `text`, so they still parse and still show their alerts tinted.
4. The Notes card is "empty" when `rest.length === 0`, not when `isFilled(data.notes)` is false. That gives B4: only safety blocks means the Notes card shows `CaseEmptyLine` with Add.
5. `CaseOverviewGrid` gets an optional `banner` slot above row 1. The narrow single column in `CaseOverviewTab.tsx:264` puts the banner first, before To do.

The parser and its matching rules do not change.

## 6. Text colour for the stronger label

Measured on the card background (`--card`: `#ffffff` light, `#0f172a` dark):

| Token | Light | Contrast | Dark | Contrast |
|---|---|---|---|---|
| `--muted-foreground` (today's label) | `#667085` | 4.97 | `#94a3b8` | 6.96 |
| `--control-foreground`, `--kv-value` | `#374151` | 10.31 | `#f8fafc` (= foreground) | 17.06 |
| `--foreground` | `#0f172a` | 17.85 | `#f8fafc` | 17.06 |

**No existing token fits.** Each candidate that is darker than muted in light mode resolves to `--foreground` in dark mode (`--control-foreground`, `--kv-value`, `--modal-menu-hover-foreground`, `--label-heading`). `--kv-label-foreground` is the brand ink in physio, so it is a colour, not a neutral. Every other neutral is lighter than muted.

**Proposed new token `--field-label-foreground`**, added to `styles/tokens.css` with its `@theme inline` mapping and a dark value in `styles/dark-theme.css`. No existing value changes. The palette has no slate-600 or slate-300, so there are two ways to get the values:

| Option | Light | Contrast | Dark | Contrast |
|---|---|---|---|---|
| A (recommended): add `--slate-600: #475569` and `--slate-300: #cbd5e1` to `palette.css` | `var(--slate-600)` | 7.58 | `var(--slate-300)` | 12.02 |
| B: reuse existing values only | `var(--control-foreground)` | 10.31 | `var(--slate-200)` | 14.48 |

A sits about halfway between muted and foreground in both themes, so the label stays clearly a label. B is very close to the value colour in light mode, which leaves size and weight to do most of the work. The colored and white physio themes (`panel-theme.css`) re-set only `--muted-foreground`, so the new token needs no override there. `scripts/tokens-export.mjs` exports every custom property it finds, so it needs no change. The pair should be added to the contrast lists in `DesignSystemTokenGuardTest.php:556-604` so a guard covers it.

Banner tints, measured (the dark tints are `color-mix` over the dark background, computed):

| Block | Light title | Light body (`foreground`) | Dark title | Dark body |
|---|---|---|---|---|
| Precautions, Contraindications (`bg-soft-warning`, title `text-warning-soft-foreground`) | `#b45309` on `#fffbeb`: **4.84** | 17.22 | `#f59e0b` on `#2b2726`: 6.88 | 14.13 |
| Red flags, physio (`bg-soft-danger`, title `text-soft-danger-foreground`) | `#b91c1c` on `#fef2f2`: 5.91 | 16.32 | `#fca5a5` on `#2b2233`: 8.02 | 14.55 |

All are at or above 4.5:1. The light amber title is the thinnest at 4.84, so Phase 2 should measure it in the browser rather than trust the computed value.

## 7. Session "Notes and feedback" card

- Component: `CASE/session/SessionNotesSection.tsx:13-39`, rendered from `CaseSessionPanel.tsx:94`. Shell is `SessionSection` (`components/common/session/SessionSection.tsx:78-92`). Columns are `SessionTextColumns` (`:95-97`, `grid-cols-1 lg:grid-cols-2`). Column labels are `SessionTextBlock` h4s (`:100-107`, `text-label text-muted-foreground`).
- Clamp: `ClampedText expandable`, six lines by `line-clamp-6`, ellipsis (see 4). The toggle is 44px only below 1024.
- Labels: `physio.case_session_panel.fact_notes` "Notes" and `fact_feedback` "Feedback" (`resources/lang-parts/en/physio/sessions.php:33-34`).
- **`fact_feedback` is not shared.** Its only reader is `SessionNotesSection.tsx:32`. The other keys whose value is "Feedback" are separate keys: `case_session_panel.field_feedback` (Edit session modal), `patients_case_detail_page.feedback` (New session modal) and `patient.case_detail_page.feedback` (patient portal session dialog, `pages/patient/CaseDetailPage.tsx:426`). So H1 can change the value of `fact_feedback` directly, with no new key.
- The Arabic value is already `آراء المريض` ("patient's feedback"), so only the English changes.
- The page file rule is respected by swapping `ClampedText` for the new `CP/` clamp component in `SessionNotesSection`. That is a component swap, with no styled markup in the page.

## 8. "Referred by Dr."

- Key: `physio.patients_case_detail_page.referral_referred_by_dr`. English `Referred by Dr.` (`resources/lang-parts/en/physio/cases.php:73`), Arabic `محال من الطبيب` (`ar/physio/cases.php:73`).
- Readers of that key: the read view (`CASE/CaseBackgroundTab.tsx:91-95`, through `caseFormat.ts:38,51,55`) and the **Edit referral form** (`CASE/CaseEditModals.tsx:195-196`). They share one key, so changing its value fixes both, as F1 asks.
- The server sends a hard-coded English label `'Referred by Dr.'` (`app/Http/Resources/Physio/Cases/CaseDetailResource.php:141`), and `FIELD_KEYS` (`caseFormat.ts:37-52`) maps that server label to the key. That mapping stays as it is. No backend change.
- Nothing adds "Dr." to the name. The doubling comes from therapists typing "Dr. Karim Haddad" into a field the label already prefixes. Stored text stays untouched.
- **Arabic has the same problem in a different word.** `الطبيب` ("the doctor") before a stored `د. كريم` or `Dr. Karim` repeats the title. There is no literal `د.` in the label, but the meaning is the same. Proposed Arabic: `محال من`, matching the existing patient PDF label `print.patient_case_report.referred_by` = `محوّل من`.
- **Exports and PDFs do not read this key**, so they stay as they are. Reported for later:
  - `print.case_report.referred_by` and `print.export_case_report.referred_by` (`lang/{en,ar}/print.php:247,191`) still say "Referred by Dr.". They are used by `print/CaseReport.tsx:165`, `PatientRecord.tsx:262` and `TherapistExportCaseReport.tsx:113`, and English PDFs show the same doubled title.
  - The PDFs read `patients.reffered_by`, while the case screen reads and writes `injuries.referred_by_dr`. A PDF can therefore show a different doctor than the case screen.
- Proposal: change the value only and keep the key name `referral_referred_by_dr`. Renaming it would touch `caseFormat.ts` and four test sites for no visible gain. Say if you want the rename.

## 9. Pass 3 tints, icons and tokens that lose their readers

| Item | Added in pass 3? | Readers after pass 4 | Action |
|---|---|---|---|
| `TONE.goals` and `TONE.plan` in `CaseNoteText.tsx:16-17` | yes | none | delete both entries |
| `text-soft-success-foreground` / token `--soft-success-foreground` | yes | none | delete the token in light and dark and its `@theme` mapping |
| `--soft-success-border` | yes | **none already today**. The Goals box uses `border-s-success`. | delete the token and its mapping |
| `--soft-success` / `bg-soft-success` | yes | `CaseRead.tsx:111` `WELL.success` (Discharge summary title icon) | keep, unless Q2 removes the green well |
| `ROW_EMPHASIS` bar (`before:bg-primary`), `emphasis` / `data-emphasis` | yes | none | replace with a `lead` (16px value) prop, used by Diagnosis and by the referring doctor's diagnosis |
| `CaseField` `icon` prop | yes | none, once Medication and the Activities rows lose their icons | delete |
| `PillIcon` export (`icons/index.ts`) | yes | none | delete |
| `UserRoundIcon`, `BriefcaseIcon`, `BikeIcon`, `AccessibilityIcon` | no, already at HEAD | none outside `CaseBackgroundTab` | delete the imports. Keep the kit exports unless you want unused kit icons pruned (Q6). |
| `ShieldAlertIcon`, `FlagIcon` | yes | banner, discharge | keep |
| `TargetIcon`, `ListChecksIcon` | Target yes, ListChecks no | Goals and Plan labels (B1 keeps an icon on the label line) | keep |
| `bg-soft-info`, `border-s-primary`, `border-s-success`, `border-s-warning`, `border-s-physio-danger` | no | other readers (`SoftButton`, `StatCard`, `DashboardPage`, `CaseRead`), `border-s-physio-danger` the banner | nothing to delete |
| `CaseTabGrid` split `halves` | no | none in production once Background moves to the new 2/3 split. The test is `CasePage.test.tsx:117`. | keep. Rule 5 forbids changing existing splits, which wins over rule 11 (Q5). |

## 10. Tests that pin what this pass changes

- `CP/CasePage.test.tsx`
  - `:288-304`: field markup as `dt`/`dd`. "Referred by" is already the term used in this fixture.
  - `:306-319`: `data-emphasis` on the emphasised row. This becomes the lead row.
  - `:321-341`: facts line with icons.
  - `:343-365`: `CaseLongText` Show more and Show less. It mocks scrollHeight 200 against clientHeight 100, which a new threshold must still treat as overflowing. Use more lines than 11 x 24px in the mock.
  - `:367-388`: `CaseNoteText` block titles, red flags outside `[data-case-clamp]`, `clamp={false}`.
  - `:419-425`: `CaseCardTitle tone="success"`.
  - `:445-452`: `CaseOverviewGrid` order "TSUND", which gains a banner.
  - `:117-118`: `CaseTabGrid` halves.
- `pages/physio/patients/CaseDetailPage.test.tsx`
  - `:99-102,1179,1197`: fixture and assertions with "Referred by Dr.".
  - `:1272`: edit form label regex `/^Referred by Dr\./`.
  - `:473-478,545-549`: Overview order and side column headings.
  - `:564-579`: Clinical summary labels and `data-emphasis`.
  - `:602-612`: Notes empty line and Add.
  - `:614-622`: note block titles Red flags, Precautions, Plan inside the Notes card. Red flags and Precautions move to the banner.
  - `:1166-1191`: Background field order and the empty counts.
  - `:1218-1246`: medication `li`, an `svg` in each activity row (the icons go).
  - `:1266-1304`: referral and activities PUT payloads. Keep these as they are, as payload guards.
- `CASE/caseFormat.test.ts:61-69`: `REFERRAL_ROW_ORDER` and `ACTIVITY_ROW_ORDER`. Only Personal before Leisure is pinned, and that still holds with Work first.
- `CASE/session/CaseSessionPanel.test.tsx`
  - `:141-149`: heading list includes "Feedback". `:148` also checks there is no disclosure button. That passes in jsdom because scroll height is 0, so it does not test the clamp.
  - `:163-173`: `lg:grid-cols-2`.
  - `:269-295`: session PUT payload.
  - No test covers the session card's Show more.
- `CP/caseText.test.ts`: parser rules. These must not change.
- PHP tests: none pin this SPA markup. The renderer print tests (`resources/js/renderer/registry/print-*.test.ts`) pin the `print.*` labels, which this pass does not touch.

## 11. Risks and open questions

**Risks**
1. Other sessions are editing this checkout (Subscription, Appointments, Analysis and Income). Their files fail Vitest and the guards now and may change state again during Phase 2. Compare by test name. Only `resources/js/`, `resources/lang-parts/`, `docs/najdi/audits/` and the ceilings file will be in my diff, so their files will be listed as theirs, not mine.
2. The other sessions also run `artisan test --parallel` on the same `therapist_testing_test_1..4` databases. Each Pest run waits until no other run is live, but a run that starts after mine can still collide with it. If the two Pest runs disagree, the first step is to look for a concurrent run.
3. The Sarah Demo case payload that `case-readability-shots.mjs` needs (`<caseJson>`) no longer exists. It was in an earlier session's scratchpad. Phase 2 must export it again, read-only, from local patient 1, case 2.
4. The script does not cover the session detail card. `case-sessions-polish.mjs` has session fixtures (`/api/physio/patients/*/cases/*/sessions/*`) that can be merged in.
5. `npm run build` cannot run as one command here, because the host PHP fails the platform check. Run `php artisan i18n:export` in the container, then tokens, vite, ssr and prerender on the host.
6. 13px labels: `text-label` is 12.48px. The new label style needs `text-[13px]` (or a new size token) rather than `text-label`, which other screens use.
7. 70ch on Arabic text is wider in practice than on Latin text. Check the 1440 Arabic shots for very long lines.
8. Moving Goals out of the clamp and never clamping it means a very long Goals block will make the Notes card tall. That is what the brief intends. I'm noting it for the screenshot review.

**Open questions** (my default in brackets; I will use these unless you say otherwise)
1. **Contraindications title.** The parser files "Contraindications:" under `precautions`, so today the banner would title it "Precautions". Should the banner show the label as the therapist typed it ("Contraindications")? That is a rendering change only. [Yes: show the typed label for precautions aliases, and keep the title key for the rest.]
2. **Discharge summary title icon** uses the green `tone="success"` well (`CaseOverviewTab.tsx:234`). It is a small icon well, not a block, but it is the one other colour on the page, and problem 4 says green reads as "achieved". [Switch it to the default brand well and delete `tone`, `WELL.success` and the whole `--soft-success` family.]
3. **The closed case notice** (`CasePageParts.tsx:145-152`) is an amber tinted block on a closed case. With safety blocks present, a closed case would show two amber blocks. It is page chrome outside the tab panel. [Leave it as it is.]
4. **Session treatment** (`SessionTreatmentSection.tsx:60`) also uses `ClampedText`. E5 says one clamp style everywhere, H2 names only the notes and feedback card. Moving treatment too would leave `ClampedText` with no reader, which clashes with rule 5. [Move only the notes and feedback card, and leave treatment.]
5. **`CaseTabGrid` `halves`** has no production reader once Background uses the new 2/3 split. [Keep it, because of rule 5.]
6. **Activities icons** (`UserRoundIcon`, `BriefcaseIcon`, `BikeIcon`, `AccessibilityIcon`) were kit exports before pass 3 and will have no reader. [Remove the imports and keep the kit exports.]
7. **G2 "icons on card headers only, on every tab"** clashes with B1 (an icon on the Goals, Plan and Home programme label line), and it would also cover the facts line icons (`UserIcon`, `CalendarIcon` in `CaseBackgroundTab.tsx:95,98`). [Keep the B1 note block icons, drop the facts line icons, and limit "every tab" to Overview and Background.]
8. **Discharge view "keep their tint in place"**: today `CaseNoteText` hoists Precautions and Red flags to the top of the discharge text. [Keep the hoisting. Safety still comes first, and only the Plan, Goals and Home programme tints go.]
9. **Unknown referral fields** (for example a server label like "Smoking", pinned at `CaseDetailPage.test.tsx:1237-1241`) have no group. [Put them at the end of "Medical history", in server order.]
10. **Label token values**: option A (new palette steps slate-600 and slate-300) or B (existing values). [A.]
