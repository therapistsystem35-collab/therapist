# Case detail page, pass 3: readability recon

Phase 1, read-only. Written 2026-11-20 on `work/from-play`. The only file created is this one. No source, test, lang or token file was changed.

How it was gathered: source read by file and line; contrast computed by a script that parses the token stylesheets and resolves the physio portal in each theme; the case-detail Vitest files and twelve frontend guard tests were run once to record a baseline. Items marked "not verified" were not opened or not run.

## 0. What changes the plan

1. Discharge summary has no draft or final flag. It is one nullable string. "Draft" has to be derived on the client as "case is open and a summary is saved".
2. The header already prints body area, but hides it when the case title contains it. The header has no severity dot today. The dot lives in the "Case details" card.
3. Styled markup cannot live in the page files. A guard allows only layout classes in a literal `className` under `pages/`. The new read pattern, blocks and card headers have to be components in `components/common/casepage/`, and those may not accept a `className` or `style` prop.
4. The grey tiles and the blue box are also used by `ExerciseDetailsModal.tsx`, which has uncommitted edits. They can leave the two tabs but the primitives cannot be deleted.
5. Secondary text (`muted-foreground`) fails 4.5:1 on most light tints. Inside a coloured block only the body colour and the block's title colour are safe.
6. There is no success tint token. Warning, danger and brand each have a `soft-*` family; success does not.
7. The baseline is not green. Two case-detail Vitest tests and four guard tests fail before any change (section 6).
8. `resources/lang-parts/` is untracked, so `git diff --stat` will not show lang edits. `git status --short` is needed alongside it.

## 1. Components and read primitives

### Overview tab

`CaseOverviewTab`, `resources/js/spa/pages/physio/patients/case/CaseOverviewTab.tsx` (53-273), mounted from `CaseDetailPage.tsx:247-260`. `wide` comes from `useMediaQuery('(min-width: 1024px)')` (`CaseDetailPage.tsx:99`).

| Card | Lines | Renders with |
|---|---|---|
| To do | 101-114 | `Card divided={false}`, `CaseTodoList` / `CaseTodoItem`. Shown only when the case is open and something is unfilled or the diagnosis is empty (77). |
| Pain trend | 116-127 | `PainProgressionCard` (chart area 232px). |
| Last session | 129-160 | `Text`, `PainChange`, outlined `Button`. |
| Case details | 164-209 | `CaseReadGrid` (`grid grid-cols-2 gap-x-6 gap-y-4 md:grid-cols-3`) with six `CaseReadField`: Case type, Severity (with dot), Body area, Status badge, Timeline, Cause. Diagnosis sits below in its own `<dl>` as `ClampedText expandable`. |
| Notes | 211-219 | `ClampedText expandable`, or `CaseEmptyLine` with an Add link. |
| Discharge summary | 221-236 | `ClampedText expandable`, or `CaseEmptyLine`. Edit shows only when open and a summary exists. |
| Pain map | 238-264 | `PainMapThumbButton`, `PainMapImage variant="thumb"`, severity legend. |

Layout is `CaseTabGrid` (`components/common/casepage/CaseRead.tsx:49-77`).

- At 1024 and up: `lg:grid-cols-[minmax(0,2fr)_minmax(16rem,1fr)]`, `items-start`. Main column: Pain trend, Case details, Notes, Discharge. Side column: To do, Last session, Pain map.
- Below 1024: one column in the order To do, Pain trend, Last session, Case details, Notes, Discharge, Pain map.

This is the cause of the empty strip: three text cards stack in the main column while the side column ends after the pain map.

Overview cards pass `title` to `Card`, so they have no icon. Background cards pass `header={<CaseCardTitle>}` and do have one.

### Header meta line

`metaItems()` in `case/CaseHeaderBar.tsx:27-35` returns strings: `injury_type`, "Moderate severity" (`meta_severity`), `body_area`, timeline. Body area is dropped when the title contains it (line 32). Items are joined by `CaseMetaItems` / `CaseMetaSeparator` (`casepage/CasePageParts.tsx:78-101`) with an aria-hidden " · ". `CaseDetail.body_area: string | null` is in `lib/api/physio/cases.ts:46`.

The separator is " · ", not a comma. I read the commas in the brief as prose and plan to keep " · ".

### Background tab

`CaseBackgroundTab`, `case/CaseBackgroundTab.tsx` (98-169), private `BackgroundCard` (47-91). Layout `CaseTabGrid from="xl" split="halves"`: two columns from 1280, stacked below.

| Field style | Used for | Primitive and classes |
|---|---|---|
| Grey tile | Referred by, Date of referral | `CaseFactTile` in `CaseTileGrid`: `rounded-lg border bg-tile px-3 py-2.5` |
| Blue box | Referral Diagnosis | `CaseHighlightField`: `rounded-lg border border-soft-info-border bg-soft-info px-3 py-2.5`, label `text-primary-ink` |
| Plain text | Chief Complaint, Past Medical History, Family History, General Health Status, Medication | `CaseReadField` in `CaseReadList columns={2}`: `grid grid-cols-1 gap-4 md:grid-cols-2 md:gap-x-6` |
| Grey tile with icon | Personal, Work, Leisure, Devices | `CaseActivityTile`: `flex min-w-0 gap-3 rounded-lg border bg-tile px-3 py-3`, plus `sm:col-span-2` when wide |

A value spans both columns only when it is over 70 characters or contains a newline (39-44). That is why a short "Leisure activities" tile shrinks.

Labels and field order come from the server in English. `caseFormat.ts:35-48` (`FIELD_KEYS`) maps each English label to a lang key, and `ACTIVITY_ICONS` (`CaseBackgroundTab.tsx:32-37`) maps the same labels to icons. The new row order (diagnosis first) has to be applied on the client by key.

### Read primitives

All in `components/common/casepage/CaseRead.tsx` unless noted.

| Primitive | Line | Note |
|---|---|---|
| `CaseReadField` | 96 | Label over value. Label `text-label font-medium text-muted-foreground` (0.78rem, about 12.5px). Value `text-sm leading-normal whitespace-pre-wrap`. |
| `CaseReadGrid`, `CaseReadList` | 88, 83 | The 3 column and 2 column `<dl>` grids. |
| `CaseFactTile`, `CaseHighlightField`, `CaseActivityTile`, `CaseTileGrid` | 159, 169, 181, 154 | Tiles and the blue box. |
| `CaseCardTitle` | 136 | 32px well `size-8 rounded-sm bg-primary-soft text-primary` plus `h2 text-section-title font-semibold` (16px). Already the shape section B asks for. It has no tone option yet. |
| `CaseMissingLine` | 196 | "N fields empty" warning badge with Add. Stays. |
| `CaseEmptyLine`, `CaseEmptyValue` | 110, 233 | Empty states. |
| `CaseEditButton` | 22 | Ghost button with pencil. |
| `ClampedText` | `components/common/session/SessionText.tsx:15` | The clamp. `text-sm leading-[1.6] whitespace-pre-wrap`, `line-clamp-6`, "Show more" from `kit.show_more`. Overflow measured by `useClampOverflow` (`RecordTable.tsx:511-531`). |
| `Card` | `components/common/Card.tsx:24` | Shared shell. Title is an `h2`. |

### Edit actions (to prove unchanged later)

All under `/api/physio/patients/{patient}/cases/{case}` (`routes/api.php:379-387`), hooks in `lib/api/physio/cases.ts`, modals in `case/CaseEditModals.tsx`.

| Action | Modal | Method and path | Payload keys |
|---|---|---|---|
| Edit case details, Add diagnosis, Add cause | `EditCaseModal` (74-164) | PUT `/info` | `caseEdit_diagnose`, `caseEdit_injury_type`, `caseEdit_cause`, `caseEdit_status`, `caseEdit_severity`, `caseEdit_body_area`, `caseEdit_notes`, `caseEdit_discharge_summary` |
| Edit notes, Add notes | `TextModal` edit-case-notes (45-54) | PUT `/notes` | `caseFieldEdit_notes` |
| Edit discharge, Add discharge summary | `TextModal` edit-case-discharge (57-66) | PUT `/discharge` | `caseFieldEdit_discharge_summary` |
| Edit referral, Add referral details | `EditReferralModal` (166-215) | PUT `/referral` | `caseReferralEdit_reffered_by`, `_referred_date`, `_note`, `_pmh`, `_family_history`, `_general_health_status`, `_referral_medication`, `_diagnosis` |
| Edit activities, Add activities details | `EditActivitiesModal` (217-254) | PUT `/activities` | `caseActivitiesEdit_activities_personal`, `_work`, `_leisure`, `_devices` |
| Edit pain map | `PainMapModal` | PUT `/pain-map` | `points: [{x, y, severity}]` |

`CaseDetailPage.test.tsx:1202-1241` already asserts the referral and activities payload keys.

## 2. Tokens and contrast

Token files: `resources/js/spa/styles/tokens.css` (raw vars 11-232, `@theme inline` 240-401), `palette.css`, `dark-theme.css`, `panel-theme.css`, `physio.css`. Tailwind 4, no config file.

Dark mode is `data-theme="dark"` on `<html>`, set by `ThemeSelector.tsx:55-58`. `dark:` follows it through `@custom-variant dark` (`app.css:58`). The physio light themes are `white` and `colored`; they resolve to identical values for everything inside a card.

### Text and tint tokens, physio portal

| Role | Token (utility) | Light | Dark |
|---|---|---|---|
| Body text | `--foreground` (`text-foreground`) | #0f172a | #f8fafc |
| Secondary text | `--muted-foreground` | #667085 | #94a3b8 |
| Lightest grey | `--faint-foreground` | #9ca3af | #9ca3af |
| Card | `--card` | #ffffff | #0f172a |
| Hairline | `--border` | #e5e7eb | rgba(148,163,184,0.15) |
| Brand solid | `--primary` | #1a6b9e | #2a7ac0 |
| Brand text | `--primary-ink` | #155a7f | #9ec9ea |
| Brand tint | `--primary-soft` | #e8f2f8 | 14% primary on page |
| Brand tint, lighter | `--primary-tint`, `--soft-info` | #eef5fa | 14% primary on page |
| Warning solid | `--warning` | #b45309 | #f59e0b |
| Warning tint | `--soft-warning` | #fffbeb | 12% warning on page |
| Warning text | `--soft-warning-foreground`, `--warning-soft-foreground` | #b45309, #92400e | #f59e0b |
| Danger solid | `--physio-danger` | #dc2626 | #f87171 |
| Danger tint | `--soft-danger` | #fef2f2 | 12% red-400 |
| Danger text | `--soft-danger-foreground` | #b91c1c | #fca5a5 |
| Success solid | `--success` | #047857 | #34d399 |
| Success text | `--success-soft-foreground` | #065f46 | #34d399 |
| Success tint | none. `bg-success/10` is used by Badge, Avatar, StatePill | #e6f2ee composited | #132a35 composited |
| Clinical pills | `--status-success` / `-warning` / `-danger` with `-foreground` | #eaf3de, #faeeda, #fcebeb | 14% mixes |
| Severity dot | `--severity-mild-border`, `-moderate-border`, `-severe-border` | #639922, #ef9f27, #dc2626 | #94c748, #ef9f27, #f87171 |
| Info solid | `--info` | #1d4ed8 | #60a5fa |
| Neutral tile | `--tile` | #f1f5f9 | #111c34 |

On physio, `--soft-info` is the brand tint, not a separate blue.

### Contrast, computed

Ratios are text on the resolved background, light then dark. Opacity tints are composited over the card. Bold marks a failure of 4.5:1.

On the card:

| Text | Light | Dark |
|---|---|---|
| `foreground` | 17.85 | 17.06 |
| `muted-foreground` | 4.97 | 6.96 |
| `faint-foreground` | **2.54** | 7.03 |
| `primary` | 5.77 | **3.95** |
| `primary-ink` | 7.50 | 10.20 |

On each tint:

| Tint | Body (`foreground`) | `muted-foreground` | Title candidate | Title candidate |
|---|---|---|---|---|
| `soft-info` | 16.22 / 14.74 | 4.52 / 6.01 | `primary-ink` 6.81 / 8.81 | `primary` 5.24 / **3.41** |
| `primary-soft` | 15.72 / 14.74 | **4.38** / 6.01 | `primary-ink` 6.60 / 8.81 | `primary` 5.08 / **3.41** |
| `soft-warning` | 17.22 / 14.11 | 4.80 / 5.76 | `warning-soft-foreground` 6.84 / 6.88 | `soft-warning-foreground` 4.84 / 6.88 |
| `soft-danger` | 16.32 / 14.59 | 4.55 / 5.95 | `soft-danger-foreground` 5.91 / 8.04 | `physio-danger` **4.41** / 5.52 |
| `success/10` | 15.51 / 14.26 | **4.32** / 5.82 | `success-soft-foreground` 6.67 / 7.76 | `success` 4.76 / 7.76 |
| `status-success` | 15.62 / 13.18 | **4.35** / 5.38 | `status-success-foreground` 5.43 / 9.08 | |
| `status-warning` | 15.56 / 13.57 | **4.34** / 5.54 | `status-warning-foreground` 5.87 / 8.50 | |
| `status-danger` | 15.49 / 14.13 | **4.32** / 5.76 | `status-danger-foreground` 6.13 / 7.79 | |
| `info/10` | 15.29 / 14.60 | **4.26** / 5.96 | `info-soft-foreground` 7.47 / 6.01 | |
| `tile` | 16.30 / 16.19 | 4.54 / 6.61 | | |

Solid colours against the card, for 3px borders and icons (3:1 applies): `primary` 5.77 / 3.95, `success` 5.48 / 9.29, `warning` 5.02 / 8.31, `physio-danger` 4.83 / 6.45, `info` 6.70 / 7.02. The hairline `border` is 1.24 / 1.28, which is fine for a divider and carries no meaning.

What this fixes for Phase 2:

1. Labels use `muted-foreground` on the card (4.97 / 6.96). Never `faint-foreground`.
2. Inside a coloured block, text is `foreground` and the title colour only. No muted text.
3. Brand titles use `primary-ink`. `primary` is for borders and icons only, because as text it fails in dark.
4. Red flags title uses `soft-danger-foreground`. `physio-danger` is for the border only.
5. Precautions title uses `warning-soft-foreground` (6.84), not `soft-warning-foreground` (4.84, passes with little margin).
6. Goals need a success tint. See question 5.

## 3. Icons

Kit: `resources/js/spa/components/common/icons/index.ts`, named re-exports from `lucide-react` 1.67.0 (installed version matches `package.json`). Only this folder and `components/ui` may import `lucide-react`. `Icon` sizes: sm 16px, md 20px, lg 32px.

| Use | Icon | In kit | Lucide file exists |
|---|---|---|---|
| Clinical summary | `StethoscopeIcon` | yes | yes |
| Notes | notebook-text | new import | yes (`notebook`, `notebook-text`, `notebook-pen`) |
| Discharge summary | clipboard-check | new import | yes |
| Pain trend | `ActivityIcon` | yes | yes |
| Pain trend, alternative | trending-down | new import | yes |
| Last session | calendar-check | new import | yes |
| Pain map | person-standing or scan | new import | yes, both |
| Reason for referral | `FileTextIcon` | yes | yes |
| Activities | `ActivityIcon` | yes | yes |
| Referring doctor, Personal | `UserIcon`, `UserRoundIcon` | yes | yes |
| Referral date | `CalendarIcon` | yes | yes |
| Precautions | shield-alert | new import | yes |
| Red flags | flag | new import | yes |
| Goals | target | new import | yes |
| Plan, Home programme | `ListChecksIcon` | yes | yes |
| Medication | pill | new import | yes |
| Work | `BriefcaseIcon` | yes | yes |
| Leisure | `BikeIcon` | yes | yes (`dumbbell` would be new) |
| Assistive devices | `AccessibilityIcon` | yes | yes (`WrenchIcon` also in kit) |

Seven new imports are certain: notebook-text, clipboard-check, calendar-check, shield-alert, flag, target, pill. Two more depend on choices below.

1. No body icon is in use today. The Pain map card has no icon at all. I suggest person-standing.
2. `ActivityIcon` would head both Pain trend and Activities. I suggest trending-down for Pain trend so each card has its own icon.
3. Reason for referral uses `StethoscopeIcon` today. It moves to Clinical summary, and referral takes `FileTextIcon`.

## 4. Line breaks and stored format

1. Every long text surface uses `whitespace-pre-wrap` (`CaseRead.tsx:100, 174, 189`, `SessionText.tsx:12`). Stored breaks are kept. A blank line shows as one empty line of full height, not paragraph spacing.
2. Nothing splits on `\n` for display. The only check is `value.includes('\n')` for the wide rule.
3. No HTML or markdown anywhere. No `dangerouslySetInnerHTML`, no markdown renderer, no rich text editor. Edit forms use the plain `Textarea` with `maxLength={5000}`.
4. Backend, checked only to confirm the format: validation is `nullable|string|max:5000` (`UpdateCaseRules.php`), the columns are `encrypted` casts on `Injury`, and no sanitiser or HTML handling touches these fields. They are plain text.

So React text nodes are safe for all parsing in sections D and E, and nothing needs escaping.

## 5. Where the same primitives are used

Nothing outside `pages/physio/patients/**` imports from `components/common/casepage/`.

| Primitive | Other users | Consequence |
|---|---|---|
| `CaseReadField`, `CaseReadGrid`, `CaseReadList`, `CaseActivityTile`, `CaseEmptyValue`, `CaseMissingLine` | none beyond the two tabs | Free to replace. Unused ones get deleted in the same pass. |
| `CaseCardTitle` | Background only | Free to extend with a tone. |
| `CaseFactTile`, `CaseHighlightField`, `CaseTileGrid` | `case/session/ExerciseDetailsModal.tsx:80-135` (uncommitted edits) | Leave the primitives untouched. Only stop using them on the two tabs. |
| `ClampedText` | `SessionNotesSection.tsx:30,33`, `SessionTreatmentSection.tsx:60` | Do not change its defaults. New behaviour goes in a new component or an opt-in prop. |
| `CaseEditButton`, `CaseEmptyLine` | Assessments tab, Files tab, session panel | Do not restyle. |
| `CaseTabGrid` | Assessments tab (`split="rail"`) | Add to it, do not change existing splits. |
| `CaseHeader`, `CaseMetaItems` | `CaseHeaderBar` only | Free to extend for the dot. |
| `Card`, `Badge`, `Button`, `EmptyState`, `Text`, `Stack`, `Cluster` | every role, 160+ files | Must not change. |
| Tokens in `tokens.css`, `physio.css`, `dark-theme.css` | every page | Add only. Do not edit existing values. |

The lang keys behind the Background labels (`referral_diagnosis`, `referral_chief_complaint` and the rest) are also the field labels in `EditReferralModal` (`CaseEditModals.tsx:204-205`). Print reports use their own `print.*` keys and are not affected.

## 6. Tests that pin these sections

### Baseline, run before any change

Vitest, `CaseDetailPage.test.tsx` plus `components/common/casepage` and `pages/physio/patients/case`: 239 tests, 237 pass, 2 fail. Both failures are in `CaseDetailPage.test.tsx`, both assertions were committed in `1073931aa`, and both disagree with the components at HEAD.

1. Line 527 expects the Overview `dt` list to be `['Diagnosis', 'Cause']`. HEAD renders seven. Section C4 produces exactly the expected list, so this one turns green.
2. Line 1150 expects Chief Complaint before Referral Diagnosis. HEAD puts the diagnosis first, and section E3 also wants it first. The assertion has to be rewritten.

Guard tests, twelve frontend files under `tests/Unit/Architecture`: 51 tests, 47 pass, 4 fail.

1. `DesignSystemContractGuardTest` "pages only use layout allowlist classNames": 24 hits in `CaseOverviewTab.tsx`, 30 in `ExerciseDetailsModal.tsx`, the rest in `DashboardPage.tsx`.
2. `DesignSystemContractGuardTest` page prefixes: hits in `AppointmentsPage.test.tsx`, `DashboardPage.tsx`, `ExerciseDetailsModal.tsx`.
3. `PageMarkupRatchetTest`: `bare_spans` 62 against a ceiling of 60, `classless_divs` 8 against 7. Two of the bare spans are in `CaseOverviewTab.tsx` (178, 254).
4. `UiDebtGuardTest`: `page_prefixes` is 4.

Phase 2 clears the `CaseOverviewTab.tsx` hits as a side effect. The others belong to files outside this task. The full Pest suite and the full SPA suite were not run.

### Assertions Phase 2 will change

`resources/js/spa/pages/physio/patients/CaseDetailPage.test.tsx`:

| Lines | Pins | Why it changes |
|---|---|---|
| 469, 476, 548 | Ordered `h2` lists including "Case details" | Title becomes "Clinical summary" and the DOM order changes with the new rows. |
| 563-575 | "Case type", "Severity", "Body area", "Status", "Timeline" inside the card | They leave the card. |
| 577-593 | "No diagnosis yet", "Not set", "Add cause" | Kept, but the markup moves. |
| 607-630 | Discharge states | Gains the draft line on an open case. |
| 378, 393 | Header meta text | Changes if body area always shows. |
| 1147-1173 | Background order, "Referral Diagnosis", `data-slot="case-highlight"`, `data-slot="case-fact-tile"` | Label renamed, tiles and box removed. |
| 1151-1159 | "Past Medical History", "Personal Activities", "Leisure Activities" | Sentence case. |
| 135 | Fixture labels | Same. |

`resources/js/spa/components/common/casepage/CasePage.test.tsx`: lines 128-143 pin the `dt`/`dd` output of `CaseReadField` and the two column list, and 156-173 pin `CaseMissingLine`. The first group goes with the removed primitives. Lines 55-56 pin the header meta text and the aria-hidden separator, which survive as long as the dot is aria-hidden. Line 116 depends on the wrapper depth of `CaseTabGrid`.

No snapshot files cover these components. No Pest test asserts on these English strings. There is no browser test suite in the repo.

### Guards the new code has to satisfy

| Rule | Source |
|---|---|
| In `pages/`, a literal `className` may hold only layout classes (`flex`, `grid`, `grid-cols-*`, `gap-*`, `items-*`, `justify-*`, `col-span-*`, `min-w-0`, `w-full`, `hidden`, `sr-only`). | `DesignSystemContractGuardTest:341` |
| In `pages/`: no raw `button`, `input`, `select`, `textarea`; no `className` on a kit component; no sizing props on an icon. | same, 216, 252, 421 |
| Bare `<p>`, `<span>`, `<div>` in pages are counted repo-wide, and the test fails when a count is above or below its ceiling. | `PageMarkupRatchetTest`, `page-markup-ceilings.php` |
| Components under `components/common` may not declare or destructure `className` or `style`. | `ComponentKitGuardTest:233-284` |
| No `style={}` in these folders. | `InlineStylesGuardTest` |
| No hex, `rgb()`, `hsl()` in any SPA `.tsx`, tests included. No `[color-mix(` class outside `components/ui`. | `PortalTokenGuardTest:187`, `DesignSystemTokenGuardTest:493` |
| No `ml-`, `mr-`, `pl-`, `pr-`, `text-left`, `text-right`, `rounded-l-`, `rounded-r-`. | `LogicalDirectionClassGuardTest:18` |
| Icons only through the kit. No hand-drawn `<svg>`. | `UiLayerImportGuardTest:93`, `SpaIconImportGuardTest` |
| No English literal in JSX text or in label, title, hint style props. Every string through `t()`. Ceiling 0. | `TranslationSourceGuardTest`, `react-only-ceilings.php` |
| `en` and `ar` must have identical key sets. | `TranslationSourceGuardTest:201` |
| A `var(--x)` read must be defined somewhere under `resources/js`. | `CssReachabilityGuardTest:74` |
| Solid `bg-success`, `bg-warning`, `bg-destructive`, `bg-info` are banned in pages. `/10` forms are allowed. | `DesignSystemTokenGuardTest:695` |

Arbitrary values such as `text-[13px]`, `max-w-[70ch]`, `border-s-[3px]` are allowed in `components/common/casepage/` and are already used there.

### Translations

Source of truth is `resources/lang-parts/{en,ar}/physio/cases.php`, group `patients_case_detail_page`. `lang/{en,ar}/physio.php` only aggregates the parts. The SPA reads generated JSON from `resources/js/generated/i18n/` (git-ignored), built by `npm run i18n:build`, which is `php artisan i18n:export`. `npm run dev` does not rebuild it, so it has to be run after each lang edit.

Current values: `case_details` = "Case details" (217), `referral_diagnosis` = "Referral Diagnosis" / "تشخيص الإحالة" (79).

### Commands

`package.json` has `lint` (`oxlint resources/js`), `build` (i18n, tokens, vite, ssr, prerender), `test:spa`. There is no typecheck script; `npx tsc --noEmit` runs against the root `tsconfig.json`. Pest runs in the app container. `tokens:build` writes `resources/js/generated/tokens.json`, also git-ignored.

## 7. Risks and open questions

### Risks

1. Clamp over several paragraphs. Section A5 turns blank lines into paragraph spacing, which means several block elements inside the clamped area. `line-clamp` over multiple block children is unreliable across browsers. I plan to clamp by a maximum height of six lines with the same overflow measurement, in a new component, and leave `ClampedText` alone.
2. Row 1 height. With `items-start`, a side column holding To do, Last session and Pain map is taller than the Pain trend card, so a strip can open under Pain trend instead. It has to be measured at 1440 with the demo case before the layout is fixed.
3. Label parsing false positives. "Short label:" needs a colon followed by a space or line end, so times ("10:30") and URLs are not matched. The unit tests will include those two cases.
4. Server labels. Row order and icons depend on matching the server's English labels in `FIELD_KEYS`. An unknown label keeps working but goes to the end of the list without an icon.
5. Whitespace-only values count as filled today (`CaseBackgroundTab.tsx:100, 107`) and would render an empty row. The new list will trim before deciding a row is empty. Display only.
6. Files outside `resources/js/`. The ratchet test fails when a count drops below its ceiling, and removing bare spans from `CaseOverviewTab.tsx` moves `bare_spans`. That can require an edit to `tests/Unit/Architecture/page-markup-ceilings.php`, which conflicts with verification step 4. See question 12.
7. "Pest twice with identical counts" will show failures that exist today. I will record the full baseline before the first edit and report the difference.
8. `ExerciseDetailsModal.tsx`, `CaseRead.tsx`, `CaseBackgroundTab.tsx` and both test files have uncommitted edits from other work. Phase 2 edits three of them. The diff you review will mix both.
9. Lang edits are invisible to `git diff --stat` while `resources/lang-parts/` is untracked.
10. Renaming `referral_diagnosis` also renames the field in the Edit referral form, because both read the same key.

### Open questions

Each has a recommendation. Approving the document as is means the recommendation applies.

1. Draft rule. There is no draft flag. Recommended: "Draft" means the case is open and a summary is saved. A closed case shows the full card with no badge.
2. "View" on the draft line. No read-only view of the discharge summary exists. Recommended: "View" expands the line into the full text in place, with "Hide" to collapse. No new modal.
3. Header. Recommended: body area always shows, even when the title names it, and the severity dot moves from the removed card rows into the header as an aria-hidden dot before "Moderate severity". Separator stays " · ".
4. To do card. The brief does not mention it. Recommended: it stays at the top of the narrow column at 1024 and up. Below 1024 the order is To do, Pain trend, Last session, Clinical summary, Notes, Discharge summary, Pain map.
5. Success tint. Recommended: add `--soft-success`, `--soft-success-foreground` and `--soft-success-border` to `tokens.css` with dark values in `dark-theme.css`, mirroring the existing `soft-warning` and `soft-danger` families, and map them in `@theme inline`. The alternative is the existing olive `status-success` pair, which passes contrast but does not match the green of the success badge.
6. Known labels. Recommended English forms: Precautions, Precaution, Contraindications, Contraindication; Red flags, Red flag; Goals, Goal; Plan, Home programme, Home program. Proposed Arabic forms, please correct: الاحتياطات، احتياطات، موانع، موانع الاستعمال; علامات الخطر، العلامات الحمراء; الأهداف، أهداف; الخطة، البرنامج المنزلي. Both languages are matched whatever the interface language, since a therapist may write notes in either. The Arabic comma and semicolon (، ؛) are treated like the Latin ones.
7. Where a block ends. Recommended: a labelled block runs from its label to the next blank line or the next known label, whichever comes first. So "Goals:" followed by three lines is one block.
8. Hoisting. Section D7 shows Precautions and Red flags first when the notes are clamped. Recommended: they stay first when expanded too, so nothing jumps on "Show more". The alternative is to return to the stored order when expanded.
9. Rename. Recommended: "Referring doctor's diagnosis" in both the read view and the Edit referral form, one name everywhere. Proposed Arabic: "تشخيص الطبيب المُحيل". Say so if the form should keep the old label, and I will add a separate key.
10. "Every card on every tab". Recommended scope: every `Card` title on Overview, Background, Assessments and Files gets the icon header. The session panel's inner sections are not cards and stay as they are. Unlisted cards: To do (clipboard list), Assessments pain map (same as Overview), template cards (clipboard list), Files (paperclip). All brand.
11. `ExerciseDetailsModal`. Recommended: untouched. It keeps the tiles and the blue box, so those three primitives stay in `CaseRead.tsx`.
12. Tests and ceilings. Updating the two test files is unavoidable and they are under `resources/js/`. If the ratchet requires it, may I lower numbers in `tests/Unit/Architecture/page-markup-ceilings.php`? Recommended: yes, that one file only, and I list it separately.
13. Demo case and payload proof. Which patient and case is "the filled demo case"? I need the two ids, or confirmation that I should use a fixture with the same text. For step 5, recommended: capture each PUT in the browser and stop it before it reaches the server, so the endpoint and payload are recorded and no stored data is rewritten.
14. Screenshots. Earlier screen folders under `docs/najdi/audits/` are git-ignored. Recommended: same for `case-detail-readability-screens/`, kept on disk for your review.
15. Sizes. 13px labels and the 15px diagnosis have no type token. Recommended: arbitrary values inside the casepage components, as that folder already does, and no new type tokens.
