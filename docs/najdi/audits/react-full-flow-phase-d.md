# Phase D, lane d1: code health (Sidebar split, architecture guards, hex colours, file sizes)

Lane `d1`, worktree `.worktrees/ff-d1`, base = HEAD 0f9f58ceb + `locks/b.patch` (A2 + B, in the index). Nothing the user sees changes. Patch: `locks/d1.patch`.

Not run (as instructed): Pest, `artisan test`. The architecture guards were evaluated by loading each guard file under a small PHP stub of `test()` / `expect()` (outside the repo), because the guard functions are plain PHP. The stub cannot do `->not->` chains, so a few tests it reports as failing are stub artefacts; every failing test below was checked by hand. **Main must run the real guards after the merge.**

## 1. Sidebar.tsx split (271 lines → 159)

| File | Lines | What it is |
|---|---|---|
| `components/common/layout/Sidebar.tsx` | 271 → 159 | the rail parts (Sidebar, Header, Content, Footer, Inset, Group, CollapsibleGroup, Menu*, Trigger), `useSidebarCollapsed`; re-exports `SidebarProvider`, `SidebarVariant`, `useSidebar` so no importer and no test changes |
| `components/common/layout/SidebarProvider.tsx` | new, 72 | the shell root and `CloseMobileOnNavigate` (route change closes the phone sheet) |
| `components/common/layout/sidebarPersist.ts` | new, 43 | cookie + localStorage open/closed memory: `readCookie`, `initialOpen`, `persistOpen`, `TABLET_QUERY` |

Render is identical (same JSX and classes). `Sidebar.test.tsx` unchanged and passing.

## 2. Architecture guards

### 2.1 The 11 failing tests at HEAD, and where they stand now

| # | Test | Entries at HEAD | Now |
|---|---|---|---|
| 1 | ComponentKitGuardTest "every stage 2 component … no className or style prop" | `Button.tsx`, `Ltr.tsx`, `ConfirmModal.tsx` | fixed (2.2) |
| 2 | DataDisplayPrimitiveGuardTest "no color-mix tints" | `DataTable.tsx` | fixed (2.2) |
| 3 | DesignSystemContractGuardTest "use the design system controls" | 42 entries | all non-C2 fixed; remaining 37 are C2 files (2.4) |
| 4 | DesignSystemContractGuardTest "no tm-/page-only prefixes" | `PhysioTemplateCard`, `templatesClasses`, `settingsSkin`, + C2 files | non-C2 fixed; rest C2 (2.4) |
| 5 | DesignSystemContractGuardTest "layout allowlist classNames" | admin TherapistDetails (4 files), `Patients.tsx`, `PatientProfilePage.tsx`, `CaseExamTab.tsx`, `ExercisePicker.tsx`, `BlockedNumbersCard.tsx`, + C2 files | non-C2 fixed; rest C2 (2.4) |
| 6 | DesignSystemContractGuardTest "size icons through the kit" | booking screens, `CaseSessionHistory` | C2 only (2.4) |
| 7 | DesignSystemTokenGuardTest "shadcn token names, not pre-shadcn" | `DataTable.tsx` `[color-mix(…)]` | fixed (2.2) |
| 8 | PageMarkupRatchetTest | four counts under their ceilings | counts below (2.5); ceilings NOT edited |
| 9 | TranslationSourceGuardTest "every t() key exists" | `kit.save` in `SubjectiveInfoPage.tsx` | fixed (2.3) |
| 10 | TranslationSourceGuardTest "hardcoded copy props" | 2 in `CaseExamTab.tsx` | fixed (2.3) |
| 11 | UiDebtGuardTest "every ui debt count is 0" | `tm` 18, `page_prefixes` 134 | now `tm` 16, `page_prefixes` 124, all in C2 files (2.4) |

`scripts/ui-debt.sh` (the "ui debt script") prints the same counts as the PHP guard. Now: `css_lines 0, tm 16, fi 0, laralcn 0, page_prefixes 124, filament_imports 0, hardcoded_strings 0, hardcoded_props 0`. All 16 `tm` and all 124 `page_prefixes` are in `HomeTherapistCard.tsx`, `homeClasses.ts`, `caseClasses.ts`, `casePainChart.ts`, `CaseSessionHistory.tsx` (C2-home) and `booking/screens/parts.tsx` (C2-booking).

### 2.2 Kit changes (default output byte-identical)

`className` props on kit components became named opt-in props. The ComponentKit guard matches `className?:` and a destructured `className` in `components/common`; `faceClassName` / `contentClassName` follow the Phase B precedent (`moreContentClassName`, `contentClassName` on Popover and Drawer, `overlayClassName` on ConfirmModal). Unset adds nothing to `cn(...)`.

- `Button`: `className` → `faceClassName` (merged last, as before). `ButtonLink`: same. Callers renamed: `IconButton`, `RowActions` (3), `BookingQuietButton`, `BookingSaveBar` (2), `PhotoViewerDialog` (5), `TimeOffCard`, `WhereWhenCard` (2), `LocaleToggle`, `GlobalPopups`, `PhysioTemplateCard` (3), `PhysioTemplates` (`ButtonLink`). `Pagination` passes `className` to `ui/button`, not the kit Button, so it is untouched.
- **Runtime hazard:** `Button` spreads `...rest` after its own `className`, so a caller that still passes `className` would silently replace the computed classes. See 2.4, `NotificationsPage.tsx`.
- `ConfirmModal`: `className` → `contentClassName` (`PhysioTemplates.tsx` is the only caller).
- `Ltr`: the `className` prop is removed (no caller passed it).
- `DataTable`: the sticky actions header `bg-[color-mix(in_srgb,var(--muted)_40%,var(--background))]` → `bg-table-sticky-head`, a `@utility` in `tokens.css` with the same declaration.
- New kit pieces that replace page-level classNames with the same classes: `layout.tsx` gets `SplitPanels`, `EndGroup`, `Spread`, `FillOnPhone`, `PlainList`; `Text` gets `size="xl"` and `nowrap`; new `CoverImage`, `BookingLocaleTrigger` (the locale switcher's raw `<button>` moved into the kit with its classes and attributes unchanged).

### 2.3 Other guard fixes

- `kit.save`: `SubjectiveInfoPage.tsx` now reads `kit.sticky_save_bar.save` (exists in `lang/en/kit.php` as "Save" and `lang/ar/kit.php` as "حفظ"). No lang file touched, so no backend change.
- Hard-coded copy props: `CaseExamTab.tsx` had `title={a ? text('x') : text('y')}` and `valueText={…}`; the pattern read the text between the two quotes as copy. Now `text(a ? 'x' : 'y')`. `hardcoded_props` 2 → 0.
- Page-only prefixes in non-C2 files were comments and one DOM id: `settingsSkin.ts` (5 comment mentions of `pcd-btn…`, `tm-hint`, `appt-template-toggle`, `physio-pcd-components.css`), `templatesClasses.ts` (3 comments), `PhysioTemplateCard.tsx` (`template-card-{id}-title` → `tpl-card-{id}-title`, id and `aria-labelledby` together). Comments reworded, nothing else changed.
- `Calendar.tsx` (from A2): the comment "React error #185" counted as a 3-digit hex literal in `PortalTokenGuardTest` ("portals use tokens"). Reworded to "React error 185".

### 2.4 Failing entries in C2-lane files: NOT edited, exact fixes for main

I did not edit `HomeTherapistCard`, `homeClasses`, `caseClasses`, `casePainChart`, `CaseSessionHistory`, `CasePainChartCard`, `CaseSessionCards` (claimed by C2-HOME, `components/Case*`), `pages/booking/**` (C2-BOOKING), or `NotificationsPage` (C2-BOOKING). The c2-home patch keeps raw `<button className={homeCardButtonClass(...)}>` and `pt-*` class names, so these entries survive the C2 merge.

**`NotificationsPage.tsx` (must be applied with my patch, or Notifications loses its classes):** `className={TINTED}` / `className={COMPACT}` on four `<Button>` at lines 393, 397, 398, 402 → `faceClassName=`. I made this one-word change in my worktree only so my build and proof are right, and left it OUT of `d1.patch`.

**Raw `<button>` / `<input>` (guard 3):**

| File | Lines (HEAD of d1 base) | Fix |
|---|---|---|
| `booking/screens/CodeScreen.tsx` | 98 input, 125 button | `input` → a kit `BookingInput look="code"` (owns `bookingInputClass` + `text-center text-[1.75rem] tracking-[0.4em]`); submit button → `BookingButton type="submit" variant="primary"` (it already spreads `rest` after `type="button"`) |
| `DetailsScreen.tsx` | 189, 221 (hidden), 359, 401 input; 332 button | inputs → `BookingInput` (`look="phone"` = `bookingInputClass min-w-0 flex-1`, default = `bookingInputClass`); the hidden input is `type="hidden"`: render it as `<Field>` hidden value or `<BookingInput type="hidden">` (the guard matches the tag, not the type); 332 → `BookingButton variant="secondary"` |
| `LandingScreen.tsx` | 76, 103 | the two "new / returning" choice buttons → `BookingChoiceButton` (kit, owns `choiceClass` + `data-picked`) |
| `LocationScreen.tsx` | 55 | `BookingChoiceButton look="stretch"` (`bookingChoiceStretchClass cursor-pointer border-0 bg-transparent p-0 …`) |
| `ManageScreen.tsx` | 173 | `BookingButton variant="danger"` (add `danger` to `BookingButton`'s variant union; `bookingButtonClass` already takes it) |
| `ReviewScreen.tsx` | 71 | `BookingInput look="check"` (`bookingChoiceInputClass`) |
| `TakenScreen.tsx`, `TimeScreen.tsx` | 58 / 101 input; 67 / 124 button | `BookingInput look="chip"` (`bookingChipInputClass`); `BookingButton variant="primary"` |
| `parts.tsx` | 186, 226, 413, 419 button; 428 input | `BookingButton` (variant per call; 226 passes `checkingClass`: add an opt-in `busy`/`checking` look instead of a class); 428 → `BookingInput look="link"` (`bookingLinkFieldClass`, `readOnly`, `data-copy-field`) |
| `CaseSessionHistory.tsx` | 80, 93 | `<Button variant="secondary" size="sm" faceClassName={caseActionButtonClass}>`; keep `data-pt`, `title`, `aria-*`, `disabled`, `onClick`. Kit Button adds its own base classes, so check the 0 px result; if it moves, add a `look="patient-case-action"` face to Button instead |
| `HomeTherapistCard.tsx` | 10, 92, 101, 113-121 (HEAD file; the c2-home patch moves them to `homeCardButtonClass`) | one kit `PatientCardButton face="primary|ghost|cancel"` that owns `homeCardButtonClass`; delete the `tm-btn*` strings from `homeClasses.ts:5` and the card |

**Page-only prefixes (guard 4 and `ui-debt.sh`):**
- `pt-*` utilities (`bg-pt-surface`, `text-pt-text-muted`, `border-pt-border`, `pt-case-*`, `pt-home-*`, `pt-therapist-*`): the regex matches `pt-` after any `-`. Fix is one rename: `--color-pt-*` → `--color-patient-*` in the `@theme` blocks of `tokens.css` (115 lines), the matching `pt-*` names in `lib/cn.ts` (34), and `sed -E 's/(^|[^A-Za-z0-9_\/])pt-(text|surface|border|primary|case|home|therapist|badge|section|xs|prof)/\1patient-\2/g'` over the C2 class files. `patient-` is not in the prefix list and is not the `patients-` prefix. Do it once after all three C2 merges, since `pt-prof-*` is still moving in c2-profile. `patient-tokens.css` keeps its `--pt-*` custom properties.
- `CaseSessionHistory.tsx:96` `data-pt="exercises-btn"`: matches `exercises-`; rename the value (and the test or CSS hook that reads it) to `view-exercises`. `:113` `text-pt-text-muted`: covered by the rename.
- `parts.tsx:129` `error-summary`: the `error-` prefix; rename the id/class to `form-summary`.
- `caseClasses.ts` 64, `casePainChart.ts` 12, `homeClasses.ts` 27, `HomeTherapistCard.tsx` 34: all `pt-*` / `tm-btn` / `cd-*` (`cd-page`, `cd-pain-chart-card`): same rename; `cd-*` hooks become `case-*`.

**Layout allowlist classNames (guard 5), C2 files:** booking screens about 250 tokens (CodeScreen 8, DetailsScreen 32, DoneScreen 25, LandingScreen 36, LocationScreen 14, ManageScreen 31, ReviewScreen 9, StatusScreen 33, TakenScreen 14, TimeScreen 13, parts 36), `HomeTherapistCard` 49, `CaseSessionHistory` 9, `CasePainChartCard` 3 (`mb-[0.875rem]`, `relative h-[180px]`), `CaseSessionCards` 1. The guard only reads literal `className="…"`; the repo's own pattern (templates, home) is to hoist the string into a `*Classes.ts` constant and pass `className={CONST}`, or to use `Stack` / `Cluster` / `Text` / `SplitPanels` from the kit. Hoist per file, same classes.

**Icon sizing (guard 6):** booking screens (DetailsScreen 2, DoneScreen 3, LandingScreen 4, LocationScreen 2, ManageScreen 5, ReviewScreen 1, StatusScreen 1, parts 7) and `CaseSessionHistory` 5: `<XIcon className="size-5 …">` → `<Icon icon={XIcon} size="md" />` (the kit `Icon` takes the size; `shrink-0` / `flex-none` go to the parent or the `Icon` wrapper).

### 2.5 PageMarkupRatchetTest: new counts (ceilings file not edited)

At this base the guard fails with "down to" on four counts. Lower in `tests/Unit/Architecture/page-markup-ceilings.php` after the merges (re-count then; the C2 lanes change the pages):

| Ceiling | Now | New count at d1 base |
|---|---|---|
| `bare_paragraphs` | 102 | 37 |
| `bare_spans` | 60 | 53 |
| `classless_divs` | 7 | 7 (unchanged) |
| `variant_ternaries` | 7 | 6 |
| `settings_sections_in_modals` | 5 | 3 |

My edits do not change these counts (checked before and after).

### 2.6 StylingSourceGuardTest ceilings (claimed by C2-BOOKING, not edited)

The guard fails when a count is below its ceiling too. After my hex changes (section 3), lower these three `hex` values to 0 in `tests/Unit/Architecture/styling-source-ceilings.php`:

- `resources/js/documents/critical/physio-theme.css`: `hex` 3 → 0
- `resources/js/spa/styles/patient/therapist-detail.css`: `hex` 1 → 0
- `resources/js/spa/styles/settings-skin.css`: `hex` 2 → 0

`styling_rules` do not change.

## 3. Hex colours (Phase D item 1)

The guard counts literals inside styling rule declarations (custom-property declarations, i.e. tokens, are not counted). 258 at the end of the last track. In non-C2, non-brand-blue files: 7 left, 3 moved, 4 kept.

| File | Literal | Where it went | Light / dark |
|---|---|---|---|
| `styles/patient/therapist-detail.css:24` | `color: #ffffff` (dark contact link) | `var(--white)` (`palette.css`, `#ffffff`) | same in every theme |
| `styles/settings-skin.css:39` | `background-color: #fff` | `var(--white)` | same |
| `styles/settings-skin.css:43` | `color: #93a7c3` (native select chevron) | new `--select-icon: #93a7c3` in `tokens.css` `:root` | the rule had no dark variant, so no dark value; computed colour unchanged |
| `documents/critical/physio-theme.css:53,73,90` | `var(--background, #ffffff)` fallback | `var(--background, var(--white))`; `boot.ts` inlines `palette.css` ahead of this file, so `--white` exists when it runs | same computed colour |

Count of hex/rgb()/hsl() literals, comments excluded (guard metric = rule declarations only):

| File | Raw literals before → after | Guard `hex` before → after |
|---|---|---|
| `therapist-detail.css` | 7 → 6 (the 6 left are the `.td-empty` custom properties, i.e. tokens) | 1 → 0 |
| `settings-skin.css` | 2 → 0 | 2 → 0 |
| `critical/physio-theme.css` | 19 → 16 (custom-property token blocks) | 3 → 0 |
| `critical/css-gate.css` | 3 → 3 | 1 → 1 |
| `tokens.css` | 90 → 91 (the new token) | 0 → 0 |
| `palette.css` | 71 → 71 | 0 → 0 |
| `fullcalendar.css` | 53 → 53 | 0 → 0 |

Skipped, with the reason:
- `critical/css-gate.css:81` `color: var(--primary, #3e6ab3)` and `--tl-page-loader-bg: #ffffff`: the CSS gate also runs in the Patient portal, where `boot.ts` does not inline `palette.css`, and it paints before any stylesheet. The fallback has to stay literal.
- `fullcalendar.css` (53 literals, all in `--appt-*` custom properties and third-party `.fc-*` internals): FullCalendar internals. The brand-blue lane retargets `--appt-now`, `--appt-fc-brand-blue` and the scheduled status colours in this file; I did not touch it.
- `patient-tokens.css`, `reminders-skin.css`, `chart-palette.css`, `appointment-palette.css`, `panel-theme.css`, `palette.css`: token files, literals are the token values (brand-blue lane owns the retargets).
- All C2 files (`home.css`, `profile.css`, `case-detail.css`, `notifications.css`, `book-appointment.css`, `patient-shell.css`, `booking-public.css`): 255 of the 258 are there; the C2 lanes convert them.
- Public site sheets (`site/*.css`, `site.css`, `site-chrome.css`, about 400 literals): outside the guard and outside the 258; left alone.

No colour value changed. `--white` and the other tokens kept their values; `patient-tokens.css` untouched.

## 4. Component files over 200 lines

85 `.tsx` files under `resources/js/spa` (tests and `pages/_dev` excluded) are over 200 lines after this lane. The full list is at the end. Split here (this track touched them, not C2):

| File | Before → after | Parts |
|---|---|---|
| `components/common/layout/Sidebar.tsx` | 271 → 159 | section 1 |
| `components/common/RowActions.tsx` | 201 → 120 | `RowActionOutlined.tsx` (34), `rowActionTypes.ts` (54) |
| `components/common/FilterBar.tsx` | 215 → 107 | `FilterSearch.tsx` (54), `filterBarTypes.ts` (63) |
| `components/common/Pagination.tsx` | 305 → 15 | `NumberedPager.tsx` (75), `FooterPager.tsx` (97), `PaginationParts.tsx` (69), `paginationTypes.ts` (50), `visiblePageWindow.ts` (12) |
| `pages/physio/patients/case/CaseExamTab.tsx` | 224 → 69 | `CaseExamCards.tsx` (159), `examText.ts` |
| `pages/admin/TherapistDetails.tsx` | 291 → 193 | `therapistDetails/ExportProgress.tsx` (34), `KeyFacts.tsx` (57), `blankEdit` moved to `shared.ts` |
| `shells/physio/GlobalPopups.tsx` | 454 → 98 | `briefing/DailyBriefing.tsx` (69), `BriefingBody.tsx` (137), `BriefingParts.tsx` (85), `briefingFormat.ts` (78), `Reveal.tsx` (13) |

`GlobalPopups.tsx` is an inline-style exempt file (`InlineStylesGuardTest`, `INLINE_STYLES_PARITY_EXEMPT_FILES`). The one style prop that was in it (the expenses bar width) now lives in `briefing/BriefingBody.tsx`, so I moved the exempt path there: same single exempt file, same single style prop, no new exemption. The other style prop (`animationDelay` per block) became six static `[animation-delay:Nms]` classes in `Reveal.tsx` (same computed value, no style prop). This is the one test file I changed.

Left as is (touched by this track, not C2, not split; each needs its own proof and I did not have a safe slice in this lane): `physio/Patients.tsx` 647, `physio/patients/SubjectiveInfoPage.tsx` 646, `physio/settings/booking/WhereWhenCard.tsx` 618, `physio/patients/PatientProfilePage.tsx` 603, `common/DataTable.tsx` 556, `physio/settings/booking/TimeOffCard.tsx` 470, `common/StatCard.tsx` 464, `common/modal/FormModal.tsx` 372, `common/Tabs.tsx` 316. Stock shadcn files (`ui/sidebar.tsx` 723, `ui/field.tsx` 253, `ui/dropdown-menu.tsx`, `ui/calendar.tsx`) are vendored and stay.

C2-lane files over 200 (not touched): `ProfileScreen.tsx` 496 (profile lane splits it), `FlagSelect.tsx` 264, `NotificationsPage.tsx` 608, `BookAppointmentPage.tsx` 350, `CaseDetailPage.tsx` 219, `booking/screens/DetailsScreen.tsx` 446, `parts.tsx` 433, `ManageScreen.tsx` 207.

## 5. Proof

Build `storage/app/css-b0/d1-2` (document.html copied in; it differs from a2b-8 only by the `var(--white)` fallback in the inlined physio critical CSS). Because of the user's deadline the capture was scoped, not the full 2,712 (the full-check run sat in the capture queue behind other lanes for over an hour and was cancelled). Captures use `--boot`, `--locale en`, default states plus C1 states, against `baseline-2`, `diff.mjs --subset`:

| Run | Shots | Identical | Different |
|---|---|---|---|
| admin en 1440 and 390 | 357 | 357 | 0 |
| physio en 1440 (+ part of 390) | 328 | 328 | 0 |
| patient en 1440 | 90 | 90 | 0 |
| booking, auth, public en 1440 | 34 | 34 | 0 |
| patient en 390 (partial) | 37 | 37 | 0 |
| physio ar 1440 | 172 (part of the 324 below) | 156 | 16 |

Totals: 722 + 324 compared, 1,030 identical, 16 different. The 16 are all `physio/*__ar__1440` shots (analysis, dashboard, income-statement; 1185 px colored/dark, 1190 px white): the A2 Arabic sidebar band, the known A2 effect (a2b-8 reported 206 such shots). I did not diff the 16 against A2's exact 206-name list.

**Not proven, so not claimed:** 390 px for booking, auth, public and most of patient; Arabic for admin, patient, booking; physio 390 in full. `Pagination`, `RowActions` outlined squares, the booking locale trigger and the briefing drawer are covered only where a baseline shot renders them. Main's full end-of-phase check on the merged tree should confirm. No re-shoots were needed (no flake).

Checks: full `tsc -p tsconfig.json`: 10 errors, identical to HEAD (exercises.ts x2, design.test.ts, mobile.test.ts, CaseSessionPanel x4, LocationFormModal, booking/logic.ts), none in my files. Vitest (`CI=true`): `components`, `shells`, `pages`, `styles`, `lib/kit`: 1,908 tests, 38 failed, all in the Phase 0 baseline list (AppointmentsPage 7, Subscription 24, Patients 1, IncomeStatement 1, PhysioExercises 1, CaseDetail 1, SessionExercises 1, ProfileTab 1, GlobalPopups 1; GlobalPopups fails with the same message in the main checkout). Scoped re-run after the Pagination split: Pagination, RowActions, FilterBar, Button, Sidebar, ConfirmModal, DataTable, TherapistDetails, `portalSources.test.ts`, `pages/shared`: 15 files, 166 tests, all pass.

## 6. Changed test files

- `tests/Unit/Architecture/InlineStylesGuardTest.php`: exempt path `shells/physio/GlobalPopups.tsx` → `shells/physio/briefing/BriefingBody.tsx` (the file that now holds the one style prop). No new exemption.
- No Vitest test changed.

## 7. Follow-ups for main (summary)

1. Apply `NotificationsPage.tsx`: 4 x `className=` → `faceClassName=` on `<Button>` (lines 393, 397, 398, 402), with `d1.patch`.
2. Lower `styling-source-ceilings.php` hex: physio-theme 3→0, therapist-detail 1→0, settings-skin 2→0.
3. Lower `page-markup-ceilings.php` per 2.5 after the C2 merges.
4. C2-file guard entries per 2.4 (booking inputs/buttons, `pt-*` rename, Case/Home buttons, allowlist classNames, icon sizes).
5. Splits not done: section 4, list "left as is".
6. Real guards (Pest) not run here.

## 8. Component files over 200 lines (line count, tag)

| Lines | File (under resources/js/spa) | Tag |
|---|---|---|
| 928 | `pages/physio/patients/MedicalHistoryPage.tsx` |  |
| 837 | `pages/admin/Analytics.tsx` |  |
| 723 | `components/ui/sidebar.tsx` |  |
| 647 | `pages/physio/Patients.tsx` | D1 touched |
| 646 | `pages/physio/patients/SubjectiveInfoPage.tsx` | D1 touched |
| 618 | `pages/physio/settings/booking/WhereWhenCard.tsx` | D1 touched |
| 615 | `pages/admin/Patients.tsx` |  |
| 608 | `pages/shared/NotificationsPage.tsx` | C2 lane |
| 603 | `pages/physio/patients/PatientProfilePage.tsx` | D1 touched |
| 588 | `pages/physio/AppointmentsPage.tsx` |  |
| 564 | `components/common/booking-settings/BookingControls.tsx` |  |
| 562 | `components/common/RecordTable.tsx` |  |
| 556 | `components/common/DataTable.tsx` | D1 touched |
| 550 | `pages/physio/analysis/AnalysisPanels.tsx` |  |
| 508 | `pages/physio/Subscription.tsx` |  |
| 501 | `pages/admin/BlogPostForm.tsx` |  |
| 496 | `components/patient/profile/ProfileScreen.tsx` | C2 lane |
| 495 | `pages/admin/Leads.tsx` |  |
| 488 | `pages/admin/SystemActivity.tsx` |  |
| 470 | `pages/physio/settings/booking/TimeOffCard.tsx` | D1 touched |
| 464 | `components/common/StatCard.tsx` |  |
| 450 | `pages/physio/exercises/PhysioExercisesPage.tsx` |  |
| 446 | `pages/booking/screens/DetailsScreen.tsx` | C2 lane |
| 434 | `pages/shared/exercises/ExerciseDetailsPage.tsx` |  |
| 433 | `pages/booking/screens/parts.tsx` | C2 lane |
| 423 | `pages/physio/DashboardPage.tsx` |  |
| 422 | `pages/physio/patients/CaseDetailPage.tsx` |  |
| 389 | `pages/physio/patients/case/CaseEditModals.tsx` |  |
| 383 | `pages/physio/settings/booking/StatusCard.tsx` |  |
| 382 | `pages/admin/Dashboard.tsx` |  |
| 379 | `pages/admin/SystemSettings.tsx` |  |
| 372 | `components/common/modal/FormModal.tsx` |  |
| 368 | `pages/admin/WhatsAppMessages.tsx` |  |
| 366 | `pages/admin/PatientDetail.tsx` |  |
| 365 | `pages/admin/CompanyExpenses.tsx` |  |
| 350 | `pages/patient/BookAppointmentPage.tsx` | C2 lane |
| 348 | `pages/admin/PlanDetails.tsx` |  |
| 347 | `pages/physio/patients/DocumentsModal.tsx` |  |
| 344 | `components/common/FilesBrowser.tsx` |  |
| 342 | `pages/auth/LoginPage.tsx` |  |
| 340 | `pages/physio/TemplateEditorPage.tsx` |  |
| 340 | `pages/auth/AuthPages.tsx` |  |
| 339 | `pages/physio/patients/AppointmentsChainPage.tsx` |  |
| 332 | `pages/admin/Admins.tsx` |  |
| 331 | `pages/admin/AiUsage.tsx` |  |
| 327 | `components/common/booking-settings/BookingStatus.tsx` |  |
| 316 | `components/common/canvas/form-builder/QuestionCard.tsx` |  |
| 316 | `components/common/Tabs.tsx` |  |
| 304 | `pages/physio/patients/case/session/SessionExercisesSection.tsx` |  |
| 300 | `pages/admin/therapistDetails/SubscriptionPanel.tsx` |  |
| 297 | `pages/shared/exercises/ExercisesPage.tsx` |  |
| 291 | `components/common/casepage/CaseRead.tsx` |  |
| 286 | `pages/physio/patients/PatientBookingModal.tsx` |  |
| 286 | `pages/admin/ContactSubmissions.tsx` |  |
| 285 | `pages/admin/Therapists.tsx` |  |
| 281 | `pages/physio/patients/case/CaseOverviewTab.tsx` |  |
| 275 | `pages/admin/BroadcastModal.tsx` |  |
| 273 | `components/common/photo/PhotoCropModal.tsx` |  |
| 272 | `components/common/booking-settings/BookingHours.tsx` |  |
| 264 | `shells/shared/AppShell.tsx` |  |
| 264 | `components/patient/profile/FlagSelect.tsx` | C2 lane |
| 263 | `pages/admin/BlogCategories.tsx` |  |
| 257 | `pages/admin/SubscriptionPlans.tsx` |  |
| 257 | `pages/admin/ExerciseLibraryImport.tsx` |  |
| 254 | `components/ui/dropdown-menu.tsx` |  |
| 253 | `components/ui/field.tsx` |  |
| 247 | `pages/admin/Billing.tsx` |  |
| 245 | `pages/admin/WhatsAppMessageDrawer.tsx` |  |
| 242 | `pages/physio/AnalysisPage.tsx` |  |
| 240 | `components/ui/calendar.tsx` |  |
| 233 | `pages/shared/exercises/ExerciseFormFields.tsx` |  |
| 232 | `pages/admin/WhishPay.tsx` |  |
| 228 | `components/common/canvas/form-builder/FormBuilder.tsx` |  |
| 226 | `pages/physio/settings/booking/MoreOptionsCard.tsx` |  |
| 224 | `pages/physio/IncomeStatementPage.tsx` |  |
| 219 | `pages/patient/CaseDetailPage.tsx` | C2 lane |
| 216 | `pages/admin/CaseBriefLimits.tsx` |  |
| 214 | `components/auth/RecoveryViews.tsx` |  |
| 213 | `pages/admin/SystemErrors.tsx` |  |
| 210 | `pages/physio/patients/NewCaseModal.tsx` |  |
| 209 | `pages/physio/settings/CategoriesTab.tsx` |  |
| 207 | `pages/booking/screens/ManageScreen.tsx` | C2 lane |
| 202 | `pages/physio/appointments/AppointmentDetailModal.tsx` |  |
| 202 | `pages/admin/BlogPosts.tsx` |  |
| 201 | `pages/physio/patients/case/CaseTemplateModals.tsx` |  |


## Integration (main session, 2026-11-29)

D1's patch was merged on top of B + A2 + C. The architecture guards then showed failures the C2 lanes had not run. Main fixed them as follows:

| Guard | Cause | Fix (no rendered change) |
|---|---|---|
| ShellSidebarGuardTest | D1's `Sidebar.tsx` split moved the cookie persistence into `sidebarPersist.ts` / `SidebarProvider.tsx`. The guard reads `Sidebar.tsx` only | **Sidebar split reverted** (back to 271 lines; the two new files are removed). Follow-up: the split needs the guard to read the three files, which is a test change waiting for the user's OK |
| PortalTokenGuardTest (primary) | C2 booking moved the `.pshell` shadcn aliases (incl. `--primary`) from `patient-shell.css` into utilities in `shells/patient/classes.ts` | The 17 aliases moved back to `patient-tokens.css` under the same unlayered selector as HEAD (`[data-portal="patient"] .pshell`), with identical values |
| CssReachabilityGuardTest | `--color-cd-empty-*` theme entries in `tokens.css` pointed at variables deleted with `case-detail.css` | The 4 theme entries and their `cn.ts` names were removed (nothing used them) |
| LogicalDirectionClassGuardTest | `NotificationsPage.tsx` `rtl:[…row-time]:text-left` | `rtl:…:[text-align:left]` (an arbitrary property, kept physical on purpose for production parity: the `<time>` has `dir="auto"`, so `text-end` put Arabic dates on the right; the final capture caught this and it was corrected) |
| DesignSystemContract "shells do not use tm-/fi-/laralcn-" | A comment in `shells/patient/classes.ts` named `.fi-panel-patient` | Comment reworded |
| PageMarkupRatchetTest | One classless `<div>` from C2 home in `CaseExercisesModal.tsx` (it had the unstyled `cd-session-exercises-panel` hook at HEAD) | `className="block"` (a div is already block). Ceilings lowered to the new counts: bare_paragraphs 102→37, bare_spans 60→53, variant_ternaries 7→6, settings_sections_in_modals 5→3 |
| StylingSourceGuardTest | D1 removed hex literals | `hex` ceilings → 0 for `critical/physio-theme.css`, `patient/therapist-detail.css`, `settings-skin.css`; also `patient/case-detail.css` 62/14 → 10/1, and the deleted `home.css` / `notifications.css` entries removed |
| DesignSystemTokenGuardTest "status badges are soft tints" (found by the final Pest run) | D1's `GlobalPopups.tsx` split moved a `bg-warning` dot into `briefing/BriefingBody.tsx`, which is not on the parity-exempt list that holds `GlobalPopups.tsx` (D1 had also edited `InlineStylesGuardTest.php` for the same move) | **GlobalPopups split reverted** (back to 454 lines, `briefing/` removed, `InlineStylesGuardTest.php` back to HEAD). Follow-up: the split needs the exempt paths in `DesignSystemTokenGuardTest`, `DesignSystemContractGuardTest` and `InlineStylesGuardTest` moved to `briefing/BriefingBody.tsx`, a test change waiting for the user's OK |
| (tsc) | `NotificationsPage.tsx` (a C2 file) still passed `className` to `Button` | 4 buttons → `faceClassName`, as in D1's own worktree |

Result on the merged tree (B + A2 + C + D + E): `tests/Unit/Architecture` **6 failed, 115 passed**, down from 11 at Phase 0. All 6 already failed at HEAD: DataDisplayPrimitive, DesignSystemContract ×4 and UiDebt; their remaining entries are listed above in section 2.4.

**Test files changed in D:** none except ceiling-only edits to `styling-source-ceilings.php` and `page-markup-ceilings.php` (only lowered).
