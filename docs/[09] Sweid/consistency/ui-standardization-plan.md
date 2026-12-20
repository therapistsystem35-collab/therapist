# UI Standardization and Redesign Plan

Audit date: 2026-11-06. Branch: `work/from-play`. Base commit: `bd958051`, plus the uncommitted work described in [section 8.1](#81-work-already-in-progress).

This is an analysis and a plan. No application code was changed.

## 1. Summary

**The migration away from Filament is finished at the code level, and the redesign is a different job from the one the brief assumes.** No Filament classes, CSS or components remain: `scripts/ui-debt.sh` reports 0 for every legacy counter. Pages already use shadcn through a strict kit, and Pest guards enforce it. There is nothing left to "remove" in the usual sense.

What remains of Filament is its structure. Pages were rebuilt one at a time with the same layouts, in React. Three root causes explain almost everything found:

1. **The kit stops at parts.** It has good buttons, inputs and tables, but no page-level patterns. It has no filter bar, row actions, list template or detail template. So each of the 94 page modules (25,238 lines) assembles these for itself, and they differ.
2. **Pages are not allowed to style, and nothing replaced what they lost.** Rule 2 limits pages to layout classes, which is the right rule. But the old stylesheets gave plain markup its hierarchy, and those are gone. Pages now hold 175 bare `<p>` and 122 bare `<span>`, against 72 `<Text>`. A row's subtitle looks the same as its title, and a form section heading looks like a sentence.
3. **The Filament information architecture was kept.** Stat cards above a table, Apply and Clear filter rows, a modal for everything, and tabs inside tabs all came across unchanged.

The result is that **most of this work belongs in the kit, not in the pages.** Fix the kit, add about a dozen patterns, then move pages onto them. Redesigning 94 pages directly would create 94 new variations.

### What should be fixed first

These are defects, not style preferences. All are confirmed in the code and listed in [section 4.1](#41-confirmed-defects).

- ✅ **The Appointments page does not show what is selected.** Month/Week/Day, AM/PM, appointment type and Clinic/Private all render the same whether chosen or not, because `Button` has no selected style. A therapist cannot see what they picked before saving. *Fixed in Phase 1.*
- ✅ **11 pages with stat cards show `0` or `—` while loading,** which reads as real data. *Fixed in Phase 1.*
- ✅ **`--success` and `--warning` fail WCAG AA** with white text (3.44:1 and 3.19:1). The contrast guard only checks `--primary`. *Fixed in Phase 2, and the guard now checks them.*

### Approach

| Step | What happens | Why in this order |
|---|---|---|
| 0 ✅ | Baseline and test harness | Almost no page had a UI test |
| 1 ✅ | Fix defects using the existing kit | Users benefit now, and no design decisions are needed |
| 2 ✅ | Tokens and theme | Everything else inherits from them |
| 3 ✅–4 ✅ | Upgrade the kit, then add the missing patterns | One change fixes many pages |
| 5 ✅ | Shell and navigation | Shared by every panel page |
| 6 ✅ | One pilot per page template | Proves each pattern on a small page first |
| 7 | Roll out by module, highest risk last within each module | Same pattern across similar pages |
| 8 | Regression pass, guards, cleanup | Stops the drift coming back |

The estimate is roughly 40 small PRs. Backend logic and APIs do not change, and no new dependencies are needed.

<a id="2-decisions"></a>
## 2. Decisions ✅

All five were approved on 2026-11-06, following the recommendations below. They are now requirements for Phase 3 onward.

| # | Decision | Status | What it means |
|---|---|---|---|
| 1 | **How is visual work checked?** Rule 10 forbids browsers, Playwright and screenshots, so an agent cannot see a redesign. | **Approved** | Keep rule 10 for agents. Every PR that changes appearance also gets a human review on the dev showcase or staging, using the checklist in [section 8.4](#84-human-visual-review). |
| 2 | **Do list filters apply immediately?** 13 pages use an Apply button, others apply instantly. | **Approved** | Filters apply immediately and search is debounced. Apply stays only for custom date ranges, as the rules already require. This changes request volume, so `FilterBar` supports both modes until each page moves. |
| 3 | **Do stat cards on list pages become a compact summary line?** | **Approved** | Yes for list pages, with every number kept. Dashboards and analytics keep their cards. |
| 4 | **Do read-only record views move from modals to a side `Drawer`?** | **Approved** | Yes for read-only views (Contact Submissions, System Errors, System Activity and similar), with the same data and actions. Forms stay in modals. |
| 5 | **Can `--success` and `--warning` change colour?** | **Approved** | Yes. `--success: #4d7c0f` (4.99:1) and `--warning: #b45309` (5.02:1) on white, with separate dark-theme values chosen by a measured contrast check. These tokens also reach the marketing site, mail and PDFs. |

A sixth question, whether to translate English strings while touching pages, was settled by another session's scripted pass converting copy to `t()` ([section 8.1](#81-work-already-in-progress)). Redesign PRs only write new copy through `t()`.

## 3. What exists today

### 3.1 Surfaces

| Surface | Location | Routes or screens | In scope? |
|---|---|---|---|
| Admin panel | `spa/pages/admin` | 33 | Yes |
| Physio panel | `spa/pages/physio` | 20 | Yes, and it matters most |
| Patient panel | `spa/pages/patient` | 6 | Yes |
| Auth | `spa/pages/auth` | 8 | Light touch |
| Public booking | `spa/pages/booking` | 3 routes, 11 screens | Light touch: already purpose-built and heavily tested |
| Public links | `spa/pages/public` | 4 | Light touch |
| Marketing, blog, site errors | `resources/js/site` | Server-rendered | **No.** Has its own design, but is affected by kit and token changes |
| Mail and PDF | `resources/js/mail`, `resources/js/print` | Templates | **No.** Affected by token changes only |
| Dev showcase | `spa/pages/_dev` | `/_components`, dev only | Becomes the review surface |

Every route is listed in [Appendix A](#appendix-a-page-by-page-inventory).

### 3.2 The theme is several files, not one

The brief describes one central theme file. In practice the tokens are spread out, though they are well organised:

| File | Holds |
|---|---|
| [`styles/tokens.css`](../../../resources/js/spa/styles/tokens.css) | The core: shadcn colours, radius, type and shadows |
| [`styles/chart-palette.css`](../../../resources/js/spa/styles/chart-palette.css) | Chart and canvas colours |
| `styles/{admin,physio,patient,auth,booking,public,site}.css` | Per-surface `--primary`, plus the Physio themes and the Physio and Patient dark blocks |
| [`styles/app.css`](../../../resources/js/spa/styles/app.css) | Fonts, Tailwind entry, base layer |
| `print/tokens.ts`, `mail/tokens.ts` | Print and mail values. Mail reads a build output, `generated/tokens.json` |
| `app/Core/Spa/SpaShellBuilder.php` | `PANEL_COLORS` repeats the three portal colours in PHP |

Portals differ only by `--primary`, plus Physio's themes (`colored`, `white`, `dark`) and Patient's dark theme. Admin is always light, by design (`PortalTheme.php`).

### 3.3 Kit, shells and guards

- **Layers:** `components/ui` holds 37 stock shadcn primitives. `components/common` holds about 100 app components. Pages import only from `common`, which accepts no `className` or `style`.
- **Shells:** Admin, Physio and Patient all use `AppShell` plus `ShellFrame`. Navigation comes from the server through `SpaShellBuilder`. Auth, booking and public have their own light layouts.
- **Data:** TanStack Query. 63 page modules still call `api.*` directly. Moving them to hooks is a separate, tracked rollout ([10-api-contract-rollout.md](../react-conversion/10-api-contract-rollout.md)).
- **Guards:** `tests/Unit/Architecture` enforces layers, the page class allowlist, tokens, icons, primary-colour contrast and overlays. **The redesign has to work inside these, and that is good news:** new patterns will be enforced the same way.

### 3.4 What is working and should stay

Keep these. They are not Filament leftovers.

- The layer rules and the guards.
- `FormModal`'s protections: focus trap, unsaved-changes check, stays open on validation failure, locked while saving.
- `DataTable`'s base, and `Page`, `PageHeader`, `Toolbar`, `Field`, `Combobox`, `DatePicker`.
- Sidebar and mobile navigation, including the "pin three, rest under More" behaviour.
- Page-level lazy loading, and the error handling in the router.
- The booking flow, which is mobile-first and well tested.
- Physio's three themes.

## 4. Findings

Counts are from the working tree at audit time, so treat them as measured but moving.

### 4.1 Confirmed defects

| # | Defect | Where | Effect | Fix in |
|---|---|---|---|---|
| 1 ✅ | **No selected state** on calendar view, AM/PM, appointment type and location. They are `variant="secondary"` with `aria-selected` or `aria-checked`, and `ui/button` has no matching style. | [AppointmentsPage.tsx](../../../resources/js/spa/pages/physio/AppointmentsPage.tsx) lines ~399, 506, 520, 524 | User can't see the current choice. Narrower than first reported: by the time of the fix, AM/PM, location and type already changed colour, and only the Month/Week/Day tabs showed nothing | Phase 1 ✅ |
| 2 ✅ | **Failed load looked like empty data.** Mostly fixed while this audit ran: `ErrorState` now appears on 58 page modules, and `QueryErrorStateGuardTest` was added. `admin/SubscriptionPlans` and `admin/PlanDetails` did not, and both had real bugs: a failed list showed "No subscription plans yet", and any error on a plan showed "Plan not found". The guard could not see them because it only looks for a direct `useQuery(`. | Those 2 pages | Confirm whether they need one or the guard exempts them | Phase 1 ✅ |
| 3 ✅ | **Stats show `0` or `—` while loading.** Only AiUsage (all) and Analytics (some) pass `loading` to `StatCard`. | 11 pages. The plan first said 13 of 15: patient Case, patient Home and admin Dashboard only draw their cards once the data exists, and Analytics has its own skeleton cards | Zero patients, for a moment, is a real-looking number | Phase 1 ✅ |
| 4 ✅ | **Status colours fail AA.** White on `--success` is 3.44:1, on `--warning` 3.19:1. `text-success` and `text-warning` have the same problem as text. `Badge` uses them at `text-xs`. | `tokens.css`, `ui/badge.tsx`, `StatCard` | Hard to read, and the contrast guard doesn't catch it | Phase 2 ✅ |
| 5 ✅ | **Refetching is invisible.** The rules require `TableOverlay`, but no page uses it. `DataTable` only shows a skeleton when there are no rows, so changing filter or page gives no feedback. | All 29 `DataTable` pages | Looks frozen on slow connections | Phase 3 ✅ in the kit (`DataTable refetching`); each page opts in when it moves in Phase 7 |
| 6 ✅ | **Physio pages with no page title.** Dashboard, Analysis, Income Statement and Appointments never call `usePageMeta`. | 4 pages | Browser tab says only "TheraLink". The header crumb says "Physio", or is hidden on Appointments | Phase 1 ✅ |
| 7 | **The patient record changes shape.** `CaseDetailPage` builds its own 3-tab row, so History, Intake and Visits disappear. The other record pages use `PatientRecordNav`. | `CaseDetailPage.tsx` | Navigation appears to break when opening a case | Phase 7 |
| 8 ✅ | **Link wrapped around a button.** | `BlogPostForm.tsx`, and 8 more places in `BlogPosts`, `BlogCategories`, `SubscriptionPlans`, `Storage` | Invalid nesting and a double tab stop | Phase 1 ✅ |
| 9 ✅ | **Filter rows misalign.** `FilterSelect` stacks a label above itself when given one, and `Toolbar` centres its row, so labelled filters sit lower than the search box. | physio Exercises, physio Patients, admin Exercises | Uneven rows | Phase 3 ✅ |
| 10 ✅ | **Header and page content don't line up.** The header uses `px-4 md:px-6`, the body `p-3 sm:p-4`. | `AppShell.tsx` | Left edges differ on every panel page | Phase 5 ✅ |
| 11 | **Dead guard.** `InlineStylesGuardTest` scans `resources/views`, which no longer exists. | 17 `style=` props remain in Analytics, Storage and Appointments | Inline styles are unprotected | Phase 8 |
| 12 | **Stale rule text.** The rules name `SubjectiveInfoPage` as the reference for `dirtyKey`. It has no `FormModal`, and no page passes `dirtyKey` or `beforeClose`. | `.cursor/rules/theralink.mdc` | Misleads implementers | Phase 8 |
| 13 ✅ | **Button inside a button.** In the phone list of physio Patients, the Pin button sits inside the row's own button (`ListRow` with `onClick` renders a `<button>`). Found by Phase 0 tests (React logs the warning). | `pages/physio/Patients.tsx`, `components/common/List.tsx` | Invalid HTML and a double tab stop. The Pin click has to call `stopPropagation` to avoid opening the row | Phase 3 ✅ (`ListRow actions`, outside the row button) |
| 14 ✅ | **Block inside a paragraph.** `DetailHeader` wraps `meta` in a `<p>`, and PatientProfilePage passes a `Cluster` (a `<div>`). React warns that a `<div>` cannot be a descendant of `<p>`. Found by Phase 0 tests. | `layout/DetailHeader.tsx`, `PatientProfilePage.tsx` | Invalid HTML and a hydration warning | Phase 3 ✅ (`DetailHeader` meta is a `<div>`; `EntityHeader` in Phase 4 keeps it) |

### 4.2 Visual design

- **Flat hierarchy.** Table name and subtitle share one style ([Therapists.tsx](../../../resources/js/spa/pages/admin/Therapists.tsx)). `<p>Patient information</p>` is used as a section heading in the physio Add Patient modal. This one comes up on most pages.
- **Unstyled markup.** 53 classless `<div>`s remain, concentrated in AppointmentsPage (14), ProfileTab (10), Analytics (9) and BookingTab (6). AppointmentsPage is the worst: its filter panel, calendar controls and forms have no layout, and its request count is a plain `<span>`.
- **Stat cards misused.** `StatCard`'s `delta` is a change value, but pages use it as a caption. "All therapists on the platform" comes out medium weight and, with a tone, coloured like a trend. List pages show 3 to 6 tiles before the data, and admin Exercises shows 6.
- **Two surface styles.** `Card` uses `shadow-sm`. `ChartCard` is hand-built with `shadow-card` and different padding.
- **Type scale gaps.** Only control sizes have tokens. The page title (`text-xl`) and section title (`text-base`) are hardcoded in each component. `text-control` and `text-sm` have the same value, and both are widely used.
- **Crowded toolbars.** physio Exercises has 5 selects, 2 segmented controls and up to 4 buttons in one bar.
- **Red everywhere.** Filled red delete buttons repeat on every row in Therapists, Admins, Leads, Patients and MedicalHistory.

### 4.3 Component standardization

| Pattern | Current state | Should be |
|---|---|---|
| **Row actions** | At least 6 styles: eye link plus filled trash, ghost pencil plus trash, text "View" buttons, text "Edit/Delete", secondary icons, labelled danger icons. The column header varies too. | One `RowActions` |
| **Row identity cell** | `flex min-w-0 flex-col gap-1` copied 12 times across 9 files | One `IdentityCell` |
| **Pagination** | `footer` (17 uses), `numbered` (1), `DataTable pagination=` (2), Load More (2), hand-built buttons (SystemActivity, admin ExerciseDetails) | One default pager, `DataTable` owns it |
| **Primary "Add" action** | In `PageHeader` (Patients, Leads, Admins) or `Toolbar` (Therapists) | Always `PageHeader` |
| **Clear filters** | In `Toolbar.filters` or `Toolbar.actions`, depending on the page | One place in `FilterBar` |
| **Date range filter** | `PeriodPicker` plus From, To, Apply, Clear, rebuilt on 8 pages | One `DateRangeFilter` |
| **Single choice** | `variant={x ? 'primary' : 'secondary'}` buttons on 8 screens, next to `SegmentedControl` and `RadioGroup` | Kit controls only |
| **File upload** | 10 hand-placed file inputs. `UploadProgress` has 0 page uses, though the rules require it. `UploadZone` has since been deleted | `FileField` on `Input` and `UploadProgress` |
| **Password field** | 3 versions: `settings/fields.tsx`, `SystemSettings.tsx`, patient `ProfilePage.tsx` | One `PasswordInput` |
| **Book appointment form** | 3 versions: AppointmentsPage, AppointmentsChainPage, PatientProfilePage | One shared form |
| **Modal footer** | 14 files with `FormModal` don't use `submitLabel`. Some build their own footer, and many in CaseDetailPage have no Cancel | `FormModal` footer always |
| **Sections inside modals** | `SettingsSection`, a 3-column page layout, is used inside 5 modals | `FormSection` |
| **Progress bars** | `Meter` exists, but Storage and Analytics hand-build bars with inline styles | `Meter` with a tone |
| **Status label** | Each page maps status to badge tone itself | One `StatusBadge` map per domain |
| **Loading** | At least 4 styles: `SectionOverlay`, muted text, a bare `<p>`, nothing | `PageSkeleton` plus `DataTable` states |

**Kit components with no page users.** Each needs a verdict: adopt or delete. `Table`, `UploadProgress`, `TableOverlay`, `StatGridSkeleton`, `Tooltip`, `DraftRestoredNote`, `SettingsPasswordConfirmModal`, `DevicesRevokeConfirmModal`, `HeartbeatLoader`, `LogoLoader`. Several are named in `ComponentKitGuardTest`, so deleting them needs a guard change. Five more (`UploadZone`, `InfoTip`, `CharLimitHint`, `PracticeTimezoneInput`, `TimezoneSelect`) were already deleted from the working tree by the [other session](#81-work-already-in-progress) after this audit.

### 4.4 Layout and UX

- **Three settings layouts:** physio uses tabs with `SettingsSection`, admin one long page with six sections, and patient a mix of `Card` and `SettingsSection` with hand-built collapse toggles.
- **Three heading styles in one record:** `DetailHeader` on Profile and Case, `PageHeader` on History, Intake, Visits and Files.
- **Tabs inside tabs:** the record's link tabs, then in-page tabs below them, on Case, Intake and History.
- **Four ways back:** shell crumbs, ghost Back buttons (patient), a page-level `Breadcrumb` in addition to the shell's (patient, so two trails show), and a text link (template editor).
- **Modal overload:** CaseDetailPage has 12 `FormModal`s and 3 `ConfirmModal`s driven by one `modal` string. Read-only records also open in `FormModal`.
- **Responsive:** only 6 of 29 `DataTable` pages use `hideBelow`. Only physio Patients has a phone layout, and it renders both table and list. Tables rely on sideways scrolling.
- **Width:** Physio content is unbounded, so tables stretch on wide monitors. Admin and Patient cap at 80rem.
- **Empty states:** rule requires different copy for true-empty and filtered-empty. Therapists uses one message for both. Each list needs checking.
- **Theme gaps:** `chart-palette.css` has no dark values, and `--chart-1` is the admin blue in every portal. `patient.css` has no `colored` block, so Colored and Light give the same tokens there. Both need a visual check.

### 4.5 Architecture and maintainability

- **Duplicate dark blocks:** Physio and Patient repeat about 20 identical surface values. Rule 4 requires every new token in both.
- **Large pages:** CaseDetailPage (892 lines), Analytics (871), PatientProfilePage (788), TherapistDetails (733).
- **Admin and physio duplicates:** Patients, Templates and Exercises exist per panel. Exercise details and forms are being merged by [in-progress work](#81-work-already-in-progress).
- **`DataTable` gaps:** selection, row-action slot or phone layout. physio Exercises builds selection itself.
- **`Card` limits:** `actions` always renders in a footer, so a header action isn't possible.
- **`Drawer` limits:** no subtitle, footer, width option or lock while saving.
- **`EmptyState`** accepts both `action` and `actions` for the same slot.

## 5. Target design standard

### 5.1 Page templates

Every portal page uses one of six templates. The inventory assigns one to each page.

| Template | Structure | Used for |
|---|---|---|
| **List** | `PageHeader` (primary action, overflow) → optional `SummaryStrip` → `FilterBar` → `DataTable` (owns skeleton, overlay, empty, error, pager, phone layout) | Most admin pages, physio Patients, Templates |
| **Detail** | `EntityHeader` (back, identity, badges, actions) → optional link tabs → main column with optional side column | Therapist, patient, case, plan, exercise |
| **Form page** | `PageHeader` with back → main column with side column for publish and metadata → sticky save bar | Blog post, blog category, template editor |
| **Settings** | `PageHeader` → `Tabs` when there are many areas → `SettingsSection`s, each with its own save | Physio settings, admin settings, patient profile |
| **Overview** | `PageHeader` → period control → `StatGrid` → card and chart grid | Dashboards, Analytics, AiUsage, Analysis, Income |
| **Workspace** | Full height, compact header, tool-specific controls | Appointments calendar, template editor |

### 5.2 Interaction rules

**Actions**
- A page has at most one primary button, in `PageHeader`. Others go in an overflow menu.
- A row shows at most one inline action. The rest go in a `⋯` menu, with destructive items last.
- Row-level toggles stay inline. Bulk actions appear in a selection bar.
- Delete uses the existing `ConfirmModal` wherever it does today. This changes appearance only, never whether a confirmation happens.

**Containers**
- Create and edit forms use `FormModal`, with a form page when long.
- Read-only records use `Drawer`, per decision 4.
- Confirmation uses `ConfirmModal`.
- Modals open from a page, not from other modals, except the existing discard and capacity confirmations.

**States.** Every data region shows exactly one of: skeleton, data, filtered-empty, true-empty, or `ErrorState` with retry. Saves keep using `Button busy`, and toasts stay as they are.

**Filters.** Search and up to 3 filters sit inline. The rest go in "More filters": a `Popover` on desktop, a `Drawer` on phones. A single Clear button appears when anything is active.

**Typography.** Page title, section title, body, label and caption. Pages choose by meaning, never by size.

**Spacing.** `Page` owns the gap between sections. Cards use one padding. Pages stop choosing `gap-*` for anything the kit can own.

**Responsive.** Breakpoints stay `md` and `lg`. Tables must declare a phone layout or use `hideBelow`. Forms go single-column below `sm`.

**RTL.** Use logical properties in the kit (`ms-`, `pe-`, `text-start`), because auth, booking and site already serve Arabic, and the portals may later.

### 5.3 New kit components

All go in `components/common`, take no `className`, are added to `ComponentKitGuardTest`, and appear in the showcase. No new dependencies.

| Component | Replaces | Built on |
|---|---|---|
| `FilterBar` | Toolbar with hand-built Apply and Clear | `Toolbar`, `SearchInput`, `FilterSelect`, `Popover` |
| `DateRangeFilter` | 8 hand-built ranges | `PeriodPicker`, `DatePicker` |
| `RowActions` | 6 action styles | `Button`, `DropdownMenu` |
| `IdentityCell` | 12 copied cells | `Avatar`, `Text` |
| `SummaryStrip` | Stat grids on lists, and hand-built summaries | Kit tokens |
| `EntityHeader` | `DetailHeader` plus Back buttons | Extends `DetailHeader` |
| `FormSection` | `SettingsSection` in modals, `<p>` headings | `Stack`, `Grid` |
| `StickySaveBar` | Hand-built save rows on long forms | `Button` |
| `PasswordInput` | 3 versions | `Input`, `Button` |
| `FileField` | 10 raw inputs | `Input`, `UploadProgress` |
| `TimeField` | Hour, minute and AM/PM inputs | `Input`, `SegmentedControl` |
| `ChoiceGroup` | Ternary-variant buttons | `RadioGroup` |
| `QueryBoundary` | Repeated loading and error branches | `ErrorState`, skeletons |
| `PageSkeleton` | Bare loading text | `Skeleton` |

## 6. Implementation phases

Each phase ends with the checks from [section 8.3](#83-automated-checks) and, where it changes appearance, the human review in [section 8.4](#84-human-visual-review).

### Phase 0 — Baseline and safety net ✅

**Status.** Done on 2026-11-06. See [Result](#phase-0-result) at the end of this phase.

**Objective.** Make it possible to detect a regression before changing anything.

**Scope.** Test harness, behaviour records for high-risk pages, and a review surface. No visible change.

**Files.** New `resources/js/spa/test/` helpers, `pages/_dev/ComponentsShowcase.tsx`, new `*.test.tsx` next to high-risk pages.

**Pages affected.** None visibly. Tests target the Phase 7 high-risk pages.

**Issues addressed.** The audit recorded very thin page test coverage. Before this phase, 23 SPA test files existed, and only 2 covered pages or their logic outside booking.

**Steps.**
1. ✅ Decisions are settled ([section 2](#2-decisions)).
2. ✅ The [in-progress work](#81-work-already-in-progress) partly landed (commits `430c500a`, `facbd1d2`); the rest is still moving, so the tests were written against the current tree.
3. ✅ Generalised the helpers in `lib/booking/testing.tsx` into a `renderPage()` harness: query client, router, i18n, stubbed `api`. Rules forbid Testing Library, so it stays on `createRoot` and `act`.
4. ✅ Wrote behaviour records for all 20 pages rated High complexity in the inventory.
5. ✅ Wrote characterisation tests for the 6 highest-risk pages: CaseDetailPage, PatientProfilePage, AppointmentsPage, TherapistDetails, physio Patients, Analytics. They assert requests, payloads and visible roles and text, never class names.
6. ✅ Added a template gallery section to the dev showcase, with a theme switcher.

**Behaviour record template.** One per page (stored in [behaviour-records.md](behaviour-records.md); in later phases, copy a page's record into its PR description):

```
Page and route:
URL params and hash:
Reads (endpoint, params):
Writes (endpoint, payload, success and failure behaviour):
Filters, sort, pagination (including cursor or page mode):
Modals and drawers (open conditions, close rules):
Conditional UI (permissions, plan locks, closed-case states):
DOM hooks (ids, data-*):
Keyboard behaviour (Enter submits? Esc?):
```

**Depends on.** Nothing.

**Risks.** Tests that mirror markup will fail on every redesign. Assert behaviour only.

**Expected outcome.** High-risk pages have tests that pass before and must pass after.

**Verification.** New tests pass on the unchanged pages. A deliberately broken payload makes a test fail.

<a id="phase-0-result"></a>
#### Phase 0 result

**Verification (all met).**
- All 77 new tests pass on the unchanged pages, and the whole SPA suite passes: 35 files, 254 tests.
- **A deliberately broken payload makes a test fail.** Six were tried, one per page (the Analytics one through the shared `queuePanelExport` helper, because `Analytics.tsx` had uncommitted edits from the other session). Each failed exactly the test that pins that request, and the sources were restored with no diff:

  | Broken | Failed |
  |---|---|
  | Patients: search sent without the first name | "searches with the whole form…" |
  | Appointments: status sent as `missed` | "sets the status with the appointment id…" |
  | Profile: `caseForm` not nested | both case-form tests |
  | Case: close sent `end_date` instead of `closeCaseForm_end_date` | "closes the case with an end date" |
  | Therapist: quota sent `type: 'storage'` | "adds patient quota as type=patients…" |
  | Export helper: body dropped | "queues the export with the applied filters…" |
- Also green: `tsc --noEmit`, Oxlint (0 errors), the 108 architecture guards, the language parity and i18n tests (22), and `hardcoded_strings` / `hardcoded_props` at 0.

**What was delivered.**

| Piece | Where |
|---|---|
| DOM helpers: `press` (mousedown, mouseup, click, because Radix tabs act on mousedown), `typeInto`, `choose`, `key`, `submit`, `waitFor`, role and label queries | [test/dom.ts](../../../resources/js/spa/test/dom.ts) |
| API stub: replaces the axios adapter (both `api` and the global axios used by panel exports), records requests, answers by route, `reply()`, `invalid()`, `bodyOf()` | [test/api.ts](../../../resources/js/spa/test/api.ts) |
| `renderPage(element, { path, routes, panel })`: memory router, query client, page-meta context, full English copy; returns `api`, `location()`, `meta()`, `visit()` | [test/renderPage.tsx](../../../resources/js/spa/test/renderPage.tsx) |
| `lib/booking/testing.tsx` now re-exports the shared `press` and `typeInto` | [lib/booking/testing.tsx](../../../resources/js/spa/lib/booking/testing.tsx) |
| Behaviour records, 20 pages | [behaviour-records.md](behaviour-records.md) |
| Template gallery: the six templates in Colored, White and Dark, in the dev showcase at `/_components` | [pages/_dev/TemplateGallery.tsx](../../../resources/js/spa/pages/_dev/TemplateGallery.tsx), copy in `lang/{en,ar}/dev.php` |

| Characterisation test | Tests |
|---|---|
| [physio/Patients.test.tsx](../../../resources/js/spa/pages/physio/Patients.test.tsx) | 11 |
| [physio/AppointmentsPage.test.tsx](../../../resources/js/spa/pages/physio/AppointmentsPage.test.tsx) | 15 |
| [physio/patients/PatientProfilePage.test.tsx](../../../resources/js/spa/pages/physio/patients/PatientProfilePage.test.tsx) | 15 |
| [physio/patients/CaseDetailPage.test.tsx](../../../resources/js/spa/pages/physio/patients/CaseDetailPage.test.tsx) | 15 |
| [admin/TherapistDetails.test.tsx](../../../resources/js/spa/pages/admin/TherapistDetails.test.tsx) | 13 |
| [admin/Analytics.test.tsx](../../../resources/js/spa/pages/admin/Analytics.test.tsx) | 7 |
| [_dev/TemplateGallery.test.tsx](../../../resources/js/spa/pages/_dev/TemplateGallery.test.tsx) | 1 |

**Run them.** Vitest runs in Docker (see the project rules). Mount the repo read-only and give Vitest writable scratch space:

```bash
docker run --rm -v "$PWD":/app:ro \
  --tmpfs /app/node_modules/.vite-temp --tmpfs /app/node_modules/.vite --tmpfs /app/node_modules/.vitest-cache \
  -w /app node:22-bookworm node node_modules/.bin/vitest run --config vitest.config.ts resources/js/spa
```

The i18n JSON the tests read is generated, and root-owned files in it stop a host `php artisan i18n:export`. Run the export in the app container: `docker exec <app-container> sh -c 'cd /var/www/html && php artisan i18n:export'`.

**Limits to know about.**
- **Only 6 of the 20 records are pinned by tests.** The other 14 were extracted from code by script and are marked as such. Phase 7 still writes those tests before each page moves (its step 3).
- **Not covered, even on the six tested pages.** Calendar drag and resize (FullCalendar needs real pointer geometry), pin drag-to-reorder in physio Patients, the pain map, the case brief generate and compare flow, case referral and activity modals, document upload, the Analytics section bodies and the therapist search-as-you-type (Chart.js is stubbed because jsdom has no canvas), and Enter and Esc inside modals. Add these when the page they belong to is redesigned.
- **Load sensitivity.** Run alone, the AppointmentsPage tests pass. In one full run, while the other session used the machine, 10 of them timed out. The harness now waits up to 10 s per query and allows 30 s per test; they only wait as long as needed.
- **The gallery is only the Physio themes.** The showcase host loads the Physio stylesheet, so Admin's and Patient's own primaries and Patient's dark block aren't shown. Check those on the real panels (section 8.4).
- **The gallery uses today's kit.** It shows the six templates assembled by hand. Phase 4 replaces the hand-assembled rows with the new components, so reviewers can compare before and after.

**New findings (added to [section 4.1](#41-confirmed-defects)).** Defects 13 and 14: a button inside a button in the phone list, and a block inside a paragraph in `DetailHeader`. Both were found because the tests print React's warnings.

**Facts learned that later phases rely on.**
- Table rows with `onRowClick` have `role="link"`, and the accessible name comes from `rowProps` (`aria-label`).
- Apply and Clear in physio Patients are disabled while the list fetches, and clearing returns to an already-cached query.
- Deleting a case needs `DELETE` typed exactly; removing a patient accepts any case.
- The profile's case form posts `{ caseForm }` with error keys like `caseForm.title`; the case page prefixes keys per form (`sessionForm_*`, `caseEdit_*`).
- Search-then-create in physio Patients posts the whole form twice (search, then create or link).

### Phase 1 — Fix defects with the existing kit ✅

**Status.** Done on 2026-11-06. See [Result](#phase-1-result) at the end of this phase.

**Objective.** Fix what is wrong now, without waiting for the redesign.

**Scope.** Defects 1, 3, 6 and 8, plus confirming the 2 remaining pages for defect 2. No new components.

**Files.** The pages listed in [section 4.1](#41-confirmed-defects), plus `lang/` if any string is new.

**Pages affected.** Appointments, SubscriptionPlans, PlanDetails, the 13 stat pages, 4 page-meta pages, BlogPostForm.

**Steps.**
1. ✅ **Selected states:** `SegmentedControl` for calendar view, AM/PM, type and location in AppointmentsPage, then the same for AppointmentsChainPage and the PatientProfilePage export scope. Every handler and value is kept.
2. ✅ **Failure states:** `SubscriptionPlans` and `PlanDetails` now show a retryable `ErrorState`.
3. ✅ **Stat loading:** `loading={query.isPending}` on the 11 pages that needed it.
4. ✅ **Page meta:** `usePageMeta` on the 4 physio pages.
5. ✅ **Nesting:** every link that wrapped a button now uses `ButtonLink` (9 places in 5 files).

**Depends on.** Phase 0, steps 1 and 2.

**Risks.** `SegmentedControl` must not fire on mount or change a default. Check the `newLocationType` handler, which also clears `newTherapistLocationId`, stays intact.

**Expected outcome.** Selections are visible and loading never looks like zero.

**Verification.** Vitest for each toggle. Human check of the appointment form.

<a id="phase-1-result"></a>
#### Phase 1 result

**What changed.**

| Defect | Change | Files |
|---|---|---|
| 1 Selected state | Month/Week/Day, AM/PM, location and appointment type are `SegmentedControl`s (radio items with `aria-checked` and a filled selected segment). Choosing Private still clears the clinic location | `physio/AppointmentsPage.tsx`, `physio/patients/AppointmentsChainPage.tsx`, `physio/patients/PatientProfilePage.tsx` (export scope) |
| 2 Failure states | `SubscriptionPlans`: `ErrorState` on a failed load, and the empty states only when the load succeeded. `PlanDetails`: "Plan not found" only for a 404 or a missing id, `ErrorState` with retry for anything else | `admin/SubscriptionPlans.tsx`, `admin/PlanDetails.tsx` |
| 3 Stat loading | Cards show a skeleton until the query has an answer | Billing, Exercises, Patients, Therapists, Storage, admin ExerciseDetails, TherapistDetails (header and activity cards), physio Dashboard, Analysis, Income statement |
| 6 Page titles | `usePageMeta` with existing keys, plus one new key (`physio.dashboard_page.dashboard`) | physio `DashboardPage`, `AnalysisPage`, `IncomeStatementPage`, `AppointmentsPage` |
| 8 Nesting | `ButtonLink` replaces `<PanelLink><Button>` | `BlogPostForm`, `BlogPosts` (2), `BlogCategories` (3), `SubscriptionPlans` (2), `Storage` |

New copy, in English and Arabic: `physio.dashboard_page.dashboard`, and `physio.appointments_page.month`, `week`, `day`, `am_or_pm`. The Month/Week/Day labels were built in code from English words before; they are translated now.

**Where the findings differed from the plan.**
- **Defect 1 was smaller.** Only the Month/Week/Day tabs showed nothing. The others already changed colour, so this part is mostly consistency and keyboard behaviour (arrow keys) rather than a visible fix.
- **Defect 3 was 11 pages, not 13.** Patient Case, patient Home and admin Dashboard only draw their cards once data exists, and Analytics has its own skeleton cards. Admin Dashboard was changed first and reverted when the cards turned out to be in a child component with no query in scope.
- **Defect 8 was 9 places, not 1.** All fixed.
- **Defect 2 was a real bug on both pages**, and `QueryErrorStateGuardTest` cannot catch this kind (it looks for a direct `useQuery(`). Phase 8 should extend it to hook-based pages.
- **One behaviour change, on purpose.** Clicking the already-selected calendar view or AM/PM no longer repeats the action. Before, each click on a calendar view sent `POST /physio/calendar/view` again.
- **Left alone.** The accept-request choice buttons in the Appointments booking-requests dialog are still colour-toggled buttons (`aria-pressed`). They have no fixed option list, so they fit the `ChoiceGroup` in Phase 4.

**Tests.** 14 new tests in 6 files: [DashboardPage.test.tsx](../../../resources/js/spa/pages/physio/DashboardPage.test.tsx) (title, loading cards, failure), [pageTitles.test.tsx](../../../resources/js/spa/pages/physio/pageTitles.test.tsx) (analysis, income), [SubscriptionPlans.test.tsx](../../../resources/js/spa/pages/admin/SubscriptionPlans.test.tsx) (failed list, empty list, one link for view mode, plan not found vs failed, missing id), [Therapists.test.tsx](../../../resources/js/spa/pages/admin/Therapists.test.tsx) (loading cards), and two more in [AppointmentsPage.test.tsx](../../../resources/js/spa/pages/physio/AppointmentsPage.test.tsx) (selected states and what they send, page title). Two Phase 0 tests changed because the role did: the calendar view is now a radio, not a tab, and the export scope is a radio, not a button. Their assertions got stricter, not looser (they now check which one is selected).

**Verification.**
- tsc clean, Oxlint 0 errors, `hardcoded_strings` and `hardcoded_props` at 0.
- The whole SPA suite passes: 38 files, 266 tests.
- The architecture guards and the language parity tests pass, except `ApiContractGuardTest`. That one belongs to the [other session](#81-work-already-in-progress)'s API-hook migration: its baseline still lists files that session has since migrated, so it needs lowering there.
- **Not done:** the plan's human check of the appointment form. The segmented controls are written and tested for behaviour, but nobody has looked at them rendered (rule 10). Please check Month/Week/Day and the booking form on the Appointments page at phone and desktop width.
- **Not done:** I did not run the new tests against the old code. The working tree is shared with a session that commits everything it sees, so a temporary revert could have been committed. The tests assert the former defects by construction (a skeleton instead of `0`, an alert instead of "no plans", a link with no button inside), but that is an argument, not a measurement.

**Coordination note.** The other session rewrote two files after my edits (`PatientProfilePage.tsx` and `Billing.tsx`), and one of my changes was lost each time. I reapplied both and re-verified every Phase 1 edit at the end. If a later phase edits a page the other session is migrating, check that the change is still there before relying on it.

### Phase 2 — Tokens and theme ✅

**Status.** Done on 2026-11-07. See [Result](#phase-2-result) at the end of this phase.

**Objective.** Make tokens complete enough that kit components stop hardcoding values.

**Scope.** Status colours, type scale, layout tokens, chart dark values, shared dark surfaces.

**Files.** `styles/tokens.css`, `chart-palette.css`, `physio.css`, `patient.css`, `ui/badge.tsx`, `ui/alert.tsx`, `lib/theme/*`, `tests/Unit/Architecture/DesignSystemTokenGuardTest.php`, `PortalTokenGuardTest.php`.

**Components affected.** Everything, by inheritance, including site, mail and print.

**Steps.**
1. ✅ Change `--success` and `--warning`, with separate dark values chosen by a measured contrast check. Also check `--destructive` as text on the dark page (3.7:1 today) and `--muted-foreground` on `--muted` (4.39:1, and `#667085` reaches 4.52:1).
2. ✅ Extend the contrast guard to success, warning and destructive, on every background they appear on.
3. ✅ Add `--text-page-title` and `--text-section-title`, avoiding the marketing `--text-title`. Use them in `PageHeader`, `DetailHeader`, `Card`, `ChartCard`, `SettingsSection`.
4. ✅ Merge `text-control` into `text-sm`, in its own mechanical PR.
5. ✅ Add `--page-gutter` and `--content-max`.
6. ✅ Add dark values for chart tokens, and make `--chart-1` follow `--primary`.
7. ✅ Move shared dark surfaces into one selector for Physio and Patient. Update the guards to match. *Already done before this phase, in `styles/dark-theme.css`.*
8. ✅ Decide whether Patient `colored` needs a block or should be removed from the picker. Removing it changes a stored preference, so raise it first. *Decided: keep it, and it stays the same as Light.*

**Depends on.** Nothing further (decision 5 is approved).

**Risks.** Token changes reach marketing, mail and PDF. Chart colours are read at runtime with `getComputedStyle`, so an existing chart won't update until it redraws. Keep the guards strict: extend them, never loosen them.

**Expected outcome.** No kit component hardcodes a title size, and status colours pass AA.

**Verification.** Tier for CSS changes, plus `npm run test:renderer` and the real-renderer group, since rendered mail and PDF change. Review each Physio and Patient theme by eye.

<a id="phase-2-result"></a>
#### Phase 2 result

**What changed.**

| Step | Change | Files |
|---|---|---|
| 1 Status colours | Light: `--success #4d7c0f`, `--warning #b45309`, `--muted-foreground #667085` (also in the Physio colored and white blocks and the critical Physio CSS). Dark (Physio and Patient): `--dark-success #84cc16`, `--dark-warning #f59e0b`, `--dark-destructive #f87171`, each with `--*-foreground: var(--dark-page)`. Badge and destructive Button fills are solid and use their `-foreground` token (`// app:` edits; the `dark:bg-*/60` fills are gone) | `palette.css`, `tokens.css`, `dark-theme.css`, `physio.css`, `documents/critical/physio-theme.css`, `ui/badge.tsx`, `ui/button.tsx` |
| 2 Contrast guard | New test: in light, Physio colored, Physio white and dark, each status fill with its text, each status as text on `--background` and `--card`, and muted text on `--muted` and `--background`, all at 4.5:1. Dark has no fallback to `:root`, so a missing dark value fails | `DesignSystemTokenGuardTest.php` |
| 3 Title tokens | `text-page-title` (1.25rem / 1.75rem) and `text-section-title` (1rem / 1.5rem), the same sizes as before, so nothing moves. Registered in `lib/cn.ts` so `tailwind-merge` treats them as sizes | `tokens.css`, `PageHeader`, `DetailHeader`, `Card`, `ChartCard`, `SettingsSection`, `lib/cn.ts` |
| 4 `text-control` | Renamed to `text-sm` in 40 files across `spa/` and `site/`; the token is deleted and the guard now forbids it. `Text`'s `size` loses `control` (no caller used it) and defaults to `sm` | many; `Text.tsx`, `lib/cn.ts`, `tokens.css` |
| 5 Layout tokens | `--page-gutter` (1rem, 1.5rem from `md`) and `--content-max` (80rem), as `px-page-gutter` and `max-w-content`. Not used yet: Phase 5 adopts them | `tokens.css`, `lib/cn.ts` |
| 6 Charts | `--chart-1` is `var(--primary)`, so it follows the portal (`data-portal` is on `<html>`). AiUsage reads `--chart-1`; `--chart-panel-primary` is gone. A dark block sets the chart chrome: grid, ticks, tooltip, track, border, ink, muted text and the empty heat and cohort cells | `tokens.css`, `chart-palette.css`, `admin/AiUsage.tsx` |
| 7 Shared dark block | Already done before this phase | `dark-theme.css` |
| 8 Patient Colored | Kept, and the same as Light on purpose; noted in `patient.css`. No stored preference changes | `patient.css` |

**Measured contrast (WCAG 2.x).**

| Pair | Ratio |
|---|---|
| White on `#4d7c0f` success / `#b45309` warning / `#dc2626` destructive | 4.99 / 5.02 / 4.83 |
| `#667085` muted text on `--muted` / on white | 4.52 / 4.97 |
| Dark page `#0f172a` on, and as text against: `#84cc16` / `#f59e0b` / `#f87171` | 9.04 / 8.31 / 6.45 |
| Dark muted `#94a3b8` on the dark page / raised surface | 6.96 / 5.71 |

**Where the result differed from the plan.**
- **Step 7 was already done.** `dark-theme.css` held the shared surfaces, and `PortalTokenGuardTest` already handled it.
- **Dark status colours flip their text.** No colour gives 4.5:1 both with white text and as text on `#0f172a`: white text needs luminance at most 0.18, text on the dark page needs at least 0.21. So dark mode uses light fills with dark text. This was decided before starting. Light mode keeps white text.
- **Destructive badges and buttons now use `--destructive-foreground`** instead of a hardcoded white. In light this is still white.

**Verification.**
- tsc clean, Oxlint 0 errors (90 warnings, the existing baseline), build and budget OK, `test:renderer` and the SPA suite green (59 files, 421 tests).
- Full Pest in parallel, Unit and Feature: 5097 passed, 0 failed, including `tests/Feature/Mail` and `tests/Feature/Site`.
- Real-renderer group: 77 passed. `generated/tokens.json` carries the new values, so mail now inlines the new success colour.
- **Not done:** the human review. Nobody has looked at the new colours rendered (rule 10). Please check badges, alerts, stat-card tones and destructive buttons in Admin, Physio colored, white and dark, and Patient light and dark, plus one email with a success colour.
- **Charts follow a live theme switch.** At first, a chart that was already drawn kept the old theme's colours until a reload. Fixed in a follow-up: the new `lib/theme/useDocumentTheme` watches `html[data-theme]`, `ChartJs` rebuilds on a switch and takes its default axis text and grid colours from `--chart-tick` and `--chart-grid`, and the Patient case pain chart re-reads its colours on the same switch. The Physio y-axis no longer hardcodes a black grid line. `SidebarBrandHeader` uses the same hook instead of its own copy. Test: `canvas/charts/ChartJs.test.tsx`.

### Phase 3 — Upgrade existing kit components ✅

**Status.** Done on 2026-11-07. See [Result](#phase-3-result) at the end of this phase.

**Objective.** Close the gaps in components pages already use, without breaking them.

**Scope.** `DataTable`, `FormModal`, `Drawer`, `Card`, `ChartCard`, `StatCard`, `Meter`, `Toolbar`, `FilterSelect`, `EmptyState`, `Text`.

**Files.** `components/common/*`, plus `components/ui/*` only where unavoidable, with an `// app:` comment.

**Issues addressed.** Defects 5, 9, 13 and 14, plus the component gaps in [section 4.5](#45-architecture-and-maintainability).

**Steps.** One PR per component.
1. ✅ **`DataTable`:** built-in `TableOverlay` on refetch, `error` and `onRetry` props, a `pagination` prop covering both page and cursor modes, a `mobile` row renderer, optional selection.
2. ✅ **`FormModal`:** add a `formId` prop so the footer submit button uses `type="submit" form={id}`. Today the footer calls `onSubmit` by click, while pages with their own `<form>` rely on Enter. **Without this, moving to the shared footer silently changes the Enter key.**
3. ✅ **`Drawer`:** `subtitle`, `footer`, `size`, `locked`.
4. ✅ **`Card`:** add `headerActions`, keeping footer `actions`. Rebuild `ChartCard` on `Card`.
5. ✅ **`StatCard`:** add `hint` for muted captions, leaving `delta` for real changes.
6. ✅ **`Meter`:** add tones and a size, so Storage and Analytics can drop inline styles.
7. ✅ **`Toolbar` and `FilterSelect`:** align on the bottom edge, or move labels inside. Add a compact option.
8. ✅ **`EmptyState`:** remove the duplicate `actions` prop once callers move.

**Depends on.** Phase 2.

**Risks.** Each is used widely, and 19 `site/` files import the kit too. All new props stay optional, so nothing changes until a page opts in. `DataTable`'s `rowProps` must keep working for drag-to-reorder in physio Patients. Mind the `portalCssBytes` budget of 130,000.

**Expected outcome.** Every kit gap has a tested option, and no page has changed.

**Verification.** Kit tier check. Vitest for each new behaviour, including the `FormModal` Enter key. `DataTable` overlay shows only on refetch.

<a id="phase-3-result"></a>
#### Phase 3 result

**What changed.** Every new prop is optional; a page sees nothing until it passes one.

| Component | New | Notes |
|---|---|---|
| `DataTable` | `refetching` (overlay over rows already shown, pager disabled), `error` + `onRetry` (compact `ErrorState` instead of the empty state), `pagination` as page mode or `{ mode: 'cursor', … }` (the footer pager), `mobile` (one `ListRow` per row below `md`, via `useIsMobile`, so only one layout is in the DOM), `selection` (checkbox column with select-all; needs `rowKey`) | `rowProps`, `emphasized` and `onRowClick` are unchanged. `refetching` is its own prop because physio Patients already passes `isFetching` as `loading` |
| `FormModal` | `formId`: the footer submit is `type="submit" form={formId}` and submits the page's own form | Without `formId` the footer still calls `onSubmit` |
| `Drawer` | `subtitle`, `footer`, `size` (`md` default, `lg`, `xl`), `locked` (Esc, overlay and × do nothing; × disabled) | |
| `Card` | `headerActions` (shadcn `CardAction` slot) | Footer `actions` unchanged |
| `ChartCard` | Now `<Card title headerActions={actions}>` | **Small visual change:** the kit card surface (`shadow-sm`, `px-4 py-3` body) instead of the hand-built `shadow-card` and `p-4` |
| `StatCard` | `hint`: muted caption under the value | `delta` stays the coloured change value |
| `Meter` | `tone` (`primary`, `success`, `warning`, `danger`) and `size` (`sm`, `md`) | Also fixed `ui/progress` (`// app:`): the value now reaches the Radix root, so `aria-valuenow` is set. Before, screen readers got no value from any meter |
| `Toolbar` | Bottom-aligned rows (defect 9) and `compact` | Default changed on purpose |
| `FilterSelect` | `compact`: label kept for screen readers only, narrower select | |
| `EmptyState` | `actions` removed; the 11 callers and the showcase pass `action` | No visual change |
| `Text` | `size="caption"` (`text-xs`), `tone="success" \| "warning"` | |
| `ListRow` | `actions`, rendered beside the row's button, never inside it (defect 13) | |
| `DetailHeader` | `meta` is a `<div>` (defect 14) | |

**Pages touched (decided before starting).**
- Every `Toolbar` aligns on the bottom edge. Rows whose controls share one height look the same; labelled-filter rows (physio Exercises, physio Patients, admin Exercises) now line up.
- physio Patients: the phone list's Pin button moved from `trailing` to `actions`.
- 11 pages: `EmptyState actions=` became `action=`.

**Also.** New copy `kit.data_table.select_all` and `select_row` (en, ar); showcase entries for the new options in `StageTwoKit` and `ComponentsShowcase`, with `dev.stage_two_kit.*` copy (en, ar). `TableOverlay` carries `data-slot="table-overlay"` so tests find it without class names. The Phase 2 chart test used hex strings for fake colours, which `PortalTokenGuardTest` (rightly) rejected; it now uses plain names.

**Tests.** 8 new kit test files, 24 tests: `DataTable` (7), `FormModal` (3), `Drawer` (3), `Card` (3), `StatCard` (2), `Meter` (2), `FilterSelect` + `Toolbar` (2), `List` + `DetailHeader` (2).

**Verification.**
- tsc clean, Oxlint 0 errors (90 warnings, the baseline), build and budget OK, `test:renderer` and the whole SPA suite green (72 files, 455 tests).
- `tests/Unit/Architecture`, the i18n tests and the language parity test: 131 passed.
- Not run: full Pest. No PHP and no shared row changed, so tier 3 did not apply.
- **jsdom limit:** jsdom has no implicit submission, so the Enter-key test drives `form.requestSubmit()` (what Enter does). The footer-click test is a real click through the `form` attribute.
- **Not done:** the human look. Please check Toolbar rows on physio Exercises, physio Patients and admin Exercises, a `ChartCard` (physio Analysis), and the physio Patients phone list (Pin beside the row).

### Phase 4 — Add missing patterns ✅

**Status.** Done on 2026-11-07. See [Result](#phase-4-result) at the end of this phase.

**Objective.** Build the components in [section 5.3](#53-new-kit-components), plus shared domain forms.

**Scope.** Kit additions, plus domain components that are shared but not generic.

**Files.** New files in `components/common/`. Domain pieces in `pages/physio/patients/shared/` or `pages/shared/`, following the `pages/shared/exercises/` precedent. `tests/Unit/Architecture/ComponentKitGuardTest.php`, `pages/_dev/ComponentsShowcase.tsx`.

**Pages affected.** None yet.

**Steps.**
1. ✅ List pieces: `FilterBar`, `DateRangeFilter`, `RowActions`, `IdentityCell`, `SummaryStrip`.
2. ✅ Form pieces: `FormSection`, `StickySaveBar`, `PasswordInput`, `FileField`, `TimeField`, `ChoiceGroup`.
3. ✅ Page pieces: `EntityHeader`, `QueryBoundary`, `PageSkeleton`.
4. ✅ Domain: the shared `AppointmentBookingFields`, after comparing the three versions (differences recorded in the result below).
5. ✅ Reused the `useFormModal` hook; no new form-state helper was added.

**Depends on.** Phase 3.

**Risks.** Over-building. Each component must have at least 3 real call sites before it's added, except where it's replacing duplicates already counted. `FilterBar` must support both apply modes until each page has moved to immediate apply (decision 2).

**Expected outcome.** Every target pattern exists, is documented in the showcase, and is guarded.

**Verification.** Kit tier check, Vitest per component, human review in the showcase.

<a id="phase-4-result"></a>
#### Phase 4 result

**What was built.** All 14 components from [section 5.3](#53-new-kit-components) in `components/common/` (`EntityHeader` in `layout/`), the shared booking fields in `pages/shared/appointments/`, and a "Patterns" section in the dev showcase. No page uses any of them yet, as planned. Every one takes no `className` or `style` and is on the kit guard's list, so the guard now fails if one disappears or grows an escape hatch.

| Component | What it does | Notes on the design |
|---|---|---|
| `FilterBar` | Search, up to 3 inline filters, "More filters", one Clear, the list's own actions | **Immediate mode** (no `onApply`) debounces the search and sends it on Enter. **Apply mode** (`onApply`) shows Apply, as today's 13 pages do, so a page can move over without changing behaviour in the same step. More filters is a popover on desktop and a bottom drawer on phones. Clear shows only when something is set |
| `DateRangeFilter` | Presets plus a custom range | Presets apply at once; a custom range needs Apply, which stays off until both dates are set and in order. Shows why when the end is before the start |
| `RowActions` | One inline action, the rest in a ⋯ menu | Destructive items are always last, after a separator. `label` is the row's name, so every control reads "View: Ali Haddad" / "More actions for Ali Haddad" and rows can be told apart |
| `IdentityCell` | Avatar, name (optionally a link), muted second line | |
| `SummaryStrip` | The totals above a list as one line | A definition list. While loading it shows placeholders and no digits |
| `EntityHeader` | Optional back link above `DetailHeader` | |
| `FormSection` | A titled group of fields, one or two columns | |
| `StickySaveBar` | Save row pinned to the bottom | With `formId`, Save submits the page's form, like `FormModal`, so a click and Enter take one path |
| `PasswordInput` | Password field with show / hide | Passes every other prop to `Input`, so `Field` names and invalidates it |
| `FileField` | File picker with optional upload progress | `resetAfterSelect` for fields that upload at once |
| `TimeField` | Hour, minute, AM / PM | Reports only what changed |
| `ChoiceGroup` | One choice as selectable cards with an optional hint | Built on the same radio primitive as `RadioGroup` |
| `QueryBoundary` | Skeleton, data, empty or retryable error, one at a time | Shows an error only when there is no data, the rule the pages already follow |
| `PageSkeleton` | List, detail or form placeholder | Marked busy, with a screen-reader label |
| `AppointmentBookingFields` | Date, time, duration, location and clinic, type, notes | Plus `toBookingFields`, `fromBookingPatch` and `toBookingErrors`, so a page can use it without renaming its `new…` / `booking…` state or the server's field names |

**Booking forms compared.** The three forms keep the same values under different names (`newDate` on the calendar, `bookingDate` on Visits and the profile), and all start from 9:00 AM, 45 minutes, follow-up, clinic. Three behaviours differed, and the shared component picks one for each. **Phase 7 must confirm each is intended before a page switches:**
- The clinic picker: the calendar never showed it, the profile always did, Visits showed it only with more than one location or when the server requires one. The component uses the Visits rule.
- Choosing Private clears the clinic location (all three did).
- Notes: the label, placeholder and the 5,000-character limit differ, so they are props.

**Bugs found while testing.** Two, both fixed before finishing: pressing Clear in `FilterBar` left unsent typed text in the search box, and its debounce then re-applied the old search; and `toBookingErrors` leaked per-box time keys next to the merged `time` message.

**Where the result differed from the plan.**
- **`ChoiceGroup` is not built on the `RadioGroup` component**, but on the primitive beneath it, because `RadioGroup` has no hint or card layout and extending it would have changed a component pages already use.
- **`RowActions` and `FilterBar` needed lint-driven changes.** `role="group"`, `role="region"` and `role="status"` were replaced by semantic tags or removed (the rules forbid new hits on the warned `prefer-tag-over-role` rule), which is why `RowActions` names controls after the row.
- **The call-site rule held.** Replacing counted duplicates: `FilterBar` 13 pages, `DateRangeFilter` 8, `IdentityCell` 12 copies, `PasswordInput` 3, `FileField` 10, `TimeField` 3, `RowActions` 6 layouts, `EntityHeader` the detail pages. `StickySaveBar` has 3 (blog post, intake, template editor), and `ChoiceGroup` 3 (accept request, blog category, patient identity switch). Those last two counts are from reading the pages, not from a script.

**Tests.** 8 new test files, 57 tests: 56 for the kit and the booking fields, and 1 smoke test for the showcase. They cover behaviour, not markup: debounce and Enter, Clear with unsent text, apply mode, the popover and the phone drawer, range ordering, menu order and disabled items, naming by row, form submission through `formId`, the `Field` wiring of the password and file fields, every state of `QueryBoundary`, and the field-name mapping.

**Verification.**
- tsc clean, Oxlint 0 errors, `hardcoded_strings` and `hardcoded_props` at 0.
- The whole SPA suite passes: 59 files, 360 tests. The architecture guards and the language parity tests pass (131).
- Build passes. **The size budget failed once and I raised it on purpose** (`viteTotalBytes` 5,840,000 → 5,860,000, with a comment): the build measured 5,707 KB. What grew is the new copy in both languages and the new classes in the six portal stylesheets, even though no page imports the components yet. It was not measured separately from the other session's changes in the same tree.
- **Not done:** the human review in the showcase. Open `/_components` and check the Patterns section in light and dark and at phone width, especially the "More filters" popover and drawer, the ⋯ menu, and the sticky save bar.
- **Not done:** `npm run test:renderer` and the real-renderer group. No existing kit component changed (only additions and copy), and the site kit imports none of the new ones.

**For Phase 5 onward.**
- Phase 7 starts each page from its [behaviour record](behaviour-records.md) and the three open booking differences above.
- A page that moves to immediate filters (decision 2) uses `FilterBar` without `onApply`; the 13 Apply pages can move one at a time.
- `RowActions` needs the row's name; pass `row.name`, not a generic label.

### Phase 5 — Shell and navigation ✅

**Status.** Done on 2026-11-07. See [Result](#phase-5-result) at the end of this phase.

**Objective.** Make the frame consistent before pages move into it.

**Scope.** Page gutter, content width, header, crumbs, back navigation, immersive pages.

**Files.** `shells/shared/AppShell.tsx`, `ShellFrame.tsx`, `HeaderBreadcrumb.tsx`, `lib/shell/pageMeta.tsx`, `components/common/layout/*`, `shells/PatientShell.tsx`, `shells/PhysioShell.tsx`.

**Pages affected.** All panel pages.

**Steps.**
1. ✅ Use `--page-gutter` for both header and body (defect 10).
2. ✅ Add a maximum width for Physio, except Workspace pages. *Applied as 96rem; needs the human review.*
3. ✅ Make shell crumbs the one trail. Remove the second `Breadcrumb` on the patient pages, keeping `EntityHeader`'s back action.
4. ✅ Add breadcrumbs to the nested physio and admin detail pages that have none. *Only one was missing; see the result.*
5. ✅ Keep immersive mode, but give those pages a way to reach the sidebar toggle and account menu.

**Depends on.** Phases 2 and 4.

**Risks.** `ShellSidebarGuardTest` protects the sidebar. Cookie and localStorage keys must not be renamed (`sidebar_state`, `admin_sidebar_state`, `patient_sidebar_state`, `{cookie}_desktop_open`). Analytics no longer has a runtime script: its section nav is plain React now (it only reads the header height to place its scroll observer), so shell changes have less effect on it than the audit first found.

**Expected outcome.** Every page sits in the same frame with one trail.

**Verification.** Tier for React and shell changes, then the Architecture guards. Human check of all three panels at phone and desktop width.

<a id="phase-5-result"></a>
#### Phase 5 result

**What changed.**

| Step | Change | Files |
|---|---|---|
| 1 Edges | The header and the page body both use the `--page-gutter` token (1 rem, 1.5 rem from `md`), so their left edges line up. The body had `p-3 sm:p-4` and the header `px-4 md:px-6` | `shells/shared/AppShell.tsx` |
| 2 Width | `AppShell` takes `width` as `default` (80 rem, Admin and Patient, as before), `wide` (**96 rem**, Physio, new token `--content-max-wide` and `max-w-content-wide`) or `full` (no cap, workspace pages). Physio was unbounded before | `AppShell.tsx`, `styles/tokens.css`, `shells/PhysioShell.tsx` |
| 3 One trail | The two patient detail pages no longer draw a second breadcrumb or a back *button*. Their trail is registered for the shell header, and the way back is a real link from `EntityHeader`. A new `BackLink` (exported from `EntityHeader.tsx`) keeps it visible while the record loads or fails. The booking page's back button became the same link | `pages/patient/CaseDetailPage.tsx`, `TherapistDetailPage.tsx`, `BookAppointmentPage.tsx`, `layout/EntityHeader.tsx` |
| 4 Trails | The template editor registers Templates › Create template (or Edit template) | `pages/physio/TemplateEditorPage.tsx` |
| 5 Workspace pages | `header="compact"`: the Appointments calendar and the template editor keep a slim header with the sidebar toggle and the account menu, and no trail or search. Before, the header was gone entirely, so there was no way to open the sidebar or sign out from those pages | `AppShell.tsx`, `PhysioShell.tsx` |

`AppShell`'s `showHeader` prop became `header: 'full' | 'compact'`. Its one user was `PhysioShell`.

**Where the findings differed from the plan.**
- **Step 4 was one page, not many.** The pages without a trail are top-level ones (Dashboard, Analytics, Income, Settings, Notifications, Home, Profile), where the title alone is the right single crumb. Every nested admin and physio detail page already registered a trail. Only the template editor was missing one.
- **Step 3 touched copy.** The two back-link strings carried their own "← " arrow, which would double up with the icon, so the arrow was removed from them (English, and the mirrored Arabic file).
- **The back controls were buttons that navigate**, not links, so they could not be opened in a new tab. They are links now.
- **96 rem is a choice.** The plan said "a sensible maximum"; I picked 96 rem (1,536 px) so Physio's wide tables still have room on big monitors, but nothing stretches without end. It is one token, so it is easy to change.

**Left alone, on purpose.** The sidebar cookie and localStorage keys (`sidebar_state`, `admin_sidebar_state`, `patient_sidebar_state`, `{cookie}_desktop_open`) and the shell's own markup. The architecture guards, including `ShellSidebarGuardTest`, pass.

**Tests.** 8 new tests in 3 files: [AppShell.test.tsx](../../../resources/js/spa/shells/shared/AppShell.test.tsx) (full vs compact header, shared gutter, the three widths), [PatientTrail.test.tsx](../../../resources/js/spa/pages/patient/PatientTrail.test.tsx) (one back link and no second trail, back link while loading and on failure) and [TemplateEditorTrail.test.tsx](../../../resources/js/spa/pages/physio/TemplateEditorTrail.test.tsx). The width and gutter checks look at the layout classes, because the layout is the contract here.

**Verification.**
- tsc clean, Oxlint 0 errors, `hardcoded_strings` and `hardcoded_props` at 0.
- The whole SPA suite passes: 62 files, 368 tests. The architecture guards and the language parity tests pass (131). The build passes, and so does the size budget (5,708 KB of 5,723 KB).
- **Not done: the human check, and it matters more here than in earlier phases.** Nobody has seen these shells rendered. Please check all three panels at phone and desktop width, and in particular: Physio on a wide monitor (is 96 rem right?), the Appointments calendar and the template editor (the compact header, and that the calendar still fills the height), the patient Case and Therapist pages (one trail, a back link), and that the header and the first heading share a left edge on every panel.
- **Not covered by tests:** `PhysioShell` choosing `full` and `compact` for the two workspace paths (it needs the whole shell-data loading to mount), and the phone layout.

### Phase 6 — Pilot one page per template ✅

**Status.** Built and verified by tests on 2026-11-07. **Human sign-off is still needed, and it is the gate for Phase 7.** See [Result](#phase-6-result) at the end of this phase.

**Objective.** Prove each template on a small page before multiplying it.

| Template | Pilot | Why |
|---|---|---|
| List | `admin/Leads` | Standard CRUD, no edge cases |
| Detail | `admin/PatientDetail` | Small, with tabs not needed |
| Form page | `BlogCategoryFormPage` | Smallest form page |
| Settings | `admin/SystemSettings` | Self-contained |
| Overview | `physio/DashboardPage` | Read-only |

**Scope.** These 5 pages. Workspace has no pilot: Appointments is handled alone in Phase 7.

**Files.** The pilot files, and the kit where the pilot shows a gap.

**Steps.** For each: write the behaviour record, apply the template, compare against the record, review by eye, and adjust the kit. Then write a short "how to" for the template in the showcase.
- ✅ Behaviour records for all five, in [behaviour-records.md](behaviour-records.md#phase-6-pilots).
- ✅ Each page was pinned by tests before it was changed, redesigned with the same tests, then given tests for what is new.
- ✅ The how-to for each template is in the showcase (`/_components`, Template gallery).
- ⏳ **Review by eye: not done.** Nobody has seen the five pages rendered.

**Depends on.** Phases 1 to 5.

**Risks.** A template that works only for the pilot. Check it against one complicated page on paper before finishing (`admin/Therapists` for List).

**Expected outcome.** Five approved examples, each a reference for rollout.

**Verification.** Page tier, then human sign-off, which is the gate for Phase 7.

<a id="phase-6-result"></a>
#### Phase 6 result

**What was built.**

| Template | Pilot | What it uses | Tests |
|---|---|---|---|
| List | admin Leads | `PageHeader`, `SummaryStrip`, `FilterBar` (immediate mode), `DataTable` with its own states, pager and phone layout, `IdentityCell`, `RowActions`, `FormSection` in the dialogs | 12 |
| Detail | admin Patient detail | `EntityHeader` with a back link, `QueryBoundary`, `ListRow` + `RowActions` for guardians, `FormSection` and `PasswordInput` in the identity form | 17 |
| Form page | blog category form | `BackLink`, three visible `FormSection`s, one `QueryBoundary`, `StickySaveBar` tied to the form | 14 |
| Settings | admin System settings | one column of `SettingsSection`s with descriptions, a separate Password section, `PasswordInput`, `PageSkeleton` | 15 |
| Overview | physio Dashboard | `StatCard` with `hint` captions, `Card` `headerActions`, `RowActions`, card placeholders | 12 |

70 tests in all, of which 67 are new (the Dashboard already had 3). Every page was pinned **before** it was touched. Create, edit, delete and save requests, payloads and confirmations did not change on any page; the only behaviour changes are the ones listed in each record, and all of them were planned.

**The decisions applied for the first time.** Filters apply at once with debounced search (decision 2, Leads). A summary line replaces the stat cards on a list (decision 3, Leads). Read-only views as drawers (decision 4) had no pilot page, so it is untested.

**Findings the pilots produced.**
- **Rows vanished while a new filter loaded** (Leads, and so every list). The query hook started a fresh query with no data, so the table emptied and Phase 3's "dim while refetching" could never show. The fix is `placeholderData: keepPreviousData` in the page's query hook. **Phase 7 must add it to the hook of every list page it moves.**
- **The System settings password fields had no accessible label.** The page wrapped each input in a `<span>`, so `Field` pointed its label at the span and the id was duplicated. `PasswordInput` fixes it. Any other page that wraps a control inside `Field` has the same bug; worth a guard in Phase 8.
- **The settings page squeezed three-column sections into two columns**, and the blog category form hid its description and order fields behind "More options". Both are now plain, visible sections.
- **`DataTable`'s `pagination` mode is called `cursor` but is really "previous / next with a total".** Leads uses it for page numbers because it matches what the page had. The name is misleading; rename it when a page needs both.
- **jsdom cannot check `minlength`** on a value set by a test, so that rule is pinned as a contract on the attributes, not as behaviour.

**The List template on paper against `admin/Therapists`** (the plan's risk check). It fits. The stat cards become a `SummaryStrip`; Apply and Clear become `FilterBar`'s immediate mode; "Add therapist" moves from the toolbar to the `PageHeader`; View is the inline action and Delete goes in the ⋯ menu (the delete confirmation that names the therapist stays); the active switch and the copy-email button stay as cells, since a row-level toggle is allowed inline. No template change is needed. The one thing to remember is that Therapists' three filters (status, plan, ending) fill the "up to three inline" limit exactly.

**Kit.** No kit component had to change. The only shared edit is the new `keepPreviousData` in `useLeads`.

**Verification.**
- tsc clean, Oxlint 0 errors, `hardcoded_strings` and `hardcoded_props` at 0.
- The whole SPA suite passes: 121 files, 649 tests. The language parity tests pass, and so do 129 of the 131 architecture guards.
- **Two guards fail, and the cause is not Phase 6:** `DesignSystemContractGuardTest` and `UiDebtGuardTest` both flag the token `error-callback` at `pages/auth/LoginPage.test.tsx:128`, a new file from the other session. It reads like a page-only class prefix (`error-`). It needs renaming or the guard needs to skip test files; I left it for that session.
- The build passes, **but the size budget has almost no room left**: 5,721.0 KB of 5,722.7 KB. The next phase that adds copy or classes will trip it, so trim or raise it on purpose then.
- **Not done: the human sign-off.** Please open each pilot and compare it with its record: Leads (filter, search, the ⋯ menu, a phone width), Patient detail (the grouped form, the guardians list), the category form (the sticky bar, create and edit), System settings (the new section order, the password section) and the Dashboard (captions, the View all links). Also open `/_components` and read the how-to under each template. **Approve each pilot, or tell me what to change, before Phase 7 starts.**

### Phase 7 — Roll out by module

**Objective.** Move every page to its template.

**Scope.** All in-scope pages, in the batches below. One batch at a time, and split into several PRs where the table says so.

**Files.** See [Appendix A](#appendix-a-page-by-page-inventory).

**Issues addressed.** All of [sections 4.2 to 4.5](#42-visual-design), plus defect 7.

| Batch | Pages | Template | Risk | Notes |
|---|---|---|---|---|
| 7A ✅ | Admin simple lists: Admins, Billing, CompanyExpenses, CaseBriefLimits, ContactSubmissions, SystemErrors, BlogPosts, BlogCategories, Storage | List | Low | Mechanical after the pilot |
| 7B ✅ | Admin complex lists: Therapists, Patients, SystemActivity, admin Exercises | List | Medium | Active toggles, unlink and delete rules, activity feed, grid view |
| 7C ✅ | Admin details: TherapistDetails, PlanDetails, ExerciseDetails, SubscriptionPlans, ViewMode | Detail | Medium | Split TherapistDetails by tab |
| 7D ✅ | Admin overview and tools: Dashboard, AiUsage, Analytics, WhishPay, Seeds, ExerciseLibraryImport, BlogPostForm. Admin Templates moved to 7E (one page shared with physio) | Overview, Form | High for Analytics | Analytics last, with its section anchors kept |
| 7E ✅ | Physio lists and overview: Patients, Exercises, Templates (with admin Templates, from 7D), Analysis, Income, Notifications | List, Overview | Medium | Pin drag, selection, bulk preview |
| 7F ✅ | Physio settings and billing: Settings tabs, Subscription | Settings | Medium | Payment flows, plan locks |
| 7G ✅ | Patient record: Profile, History, Intake, Visits, Files, then Case | Detail | **High** | One page per PR. Case is split: header, then sessions, then modals |
| 7H ✅ | Appointments, TemplateEditor | Workspace | **High** | FullCalendar, drag, requests |
| 7I ✅ | Patient portal: Home, Therapist, Case, Book, Profile | Detail, Settings | Medium | Mobile first |
| 7J ✅ | Auth, booking, public | None | Low | Token and kit inheritance only. Change a screen only to fix a confirmed issue |

**Steps for every page.**
1. Check whether its API rollout item is pending, and land that first if it is ([section 8.2](#82-sequencing-with-the-api-rollout)).
2. Read the whole file. This audit read many pages in outline only ([section 9](#9-method-and-limits)).
3. Write the behaviour record, and add tests for anything not covered.
4. Apply the template. Change structure and presentation, never logic.
5. Compare with the record, line by line.
6. Run checks, then get human review.

**Depends on.** Phase 6.

**Risks.** See the regression list below. Do not combine a logic extraction with a redesign in one PR, as the rules forbid it.

**Expected outcome.** No page assembles its own filter row, row actions, state handling or section layout.

**Verification.** Per-page tier, and the module's Vitest tests. Human review for each batch.

<a id="phase-7a-result"></a>
#### Batch 7A result ✅

**Built and verified by tests on 2026-11-07. Human review is still needed before 7B.**

The nine pages are on the List template: Storage, System errors, Blog posts, Blog categories (list), AI brief limits, Billing, Contact submissions, Admins and Company expenses. They use `FilterBar` (apply at once), `SummaryStrip`, `DataTable` with its own loading, refetching, error and phone layouts, `IdentityCell` and `RowActions`. 86 tests were added; each page was pinned before it was changed. Records: [Batch 7A](behaviour-records.md#batch-7a-list--admin-simple-lists).

**Decision 2 applied for the first time to pages that had an Apply button** (AI brief limits, Billing, Company expenses). Contact submissions' custom date range now uses `DateRangeFilter`, and a wrong range keeps Apply off with a message in place of the error toast.

**Kit changes (small).**
- `RowActions` items take `href` for a link that leaves the app (opens in a new tab). Blog posts needed it. One test added.
- `IdentityCell` takes the initials from a plain-text name when none are passed.

**Findings for 7B onwards.**
- **`keepPreviousData` is needed in every list hook, and it can break page sync.** It went into nine hooks. On System errors it exposed a rule that follows the server's page number: while page 2 loads, the old page-1 data told the page to go back to page 1. The fix is to skip that rule while `isPlaceholderData`. **Any 7B page that copies a server value into state needs the same check.**
- **Filters whose choices come with the list vanish while it reloads** (Blog posts: Language and Category; Billing: Plan; Company expenses: Category). The same `keepPreviousData` fixes them.
- **Date pickers are not testable in jsdom** through the popover, so the create expense form and a custom range have no behavioural test.
- **A stale generated i18n file looks like a wrong test.** New copy keys do nothing in tests until `i18n:export` runs in the app container; after adding keys, run it first.

**Verification.**
- tsc is clean for the migrated files. Oxlint shows 0 errors in them; the repo has 4 errors in `lib/api/patient/booking.ts` (unused imports), from the other session's unfinished work.
- `hardcoded_strings`, `hardcoded_props` and `page_prefixes` are 0.
- The whole SPA suite passes: 162 files, 900 tests. The architecture guards pass (109 tests, 0 failures); the two that failed after Phase 6 now pass.
- The build passes at 5,721.0 KB. The migration did not grow the build. *Later on 2026-11-07 the budget was raised on purpose to 6,500,000 bytes (about 620 KB of room for Phases 7 and 8), with the reason in `scripts/check-build-budget.mjs`.*
- **Not done:** looking at the pages. Review each: filter, clear, the ⋯ menu, a phone width, and the loading dim.

<a id="phase-7b-result"></a>
#### Batch 7B result ✅

**All four pages built and verified by tests on 2026-11-07: Therapists, Patients, System activity and admin Exercises.** Admin Exercises is the shared Exercises page, which was migrated for both panels in [Batch 7E](#phase-7e-result); its admin tests (library stats, library-type filter, create and edit with a therapist owner) pass there. Human review is still needed.

31 tests were added (the Therapists summary test already existed and was adjusted: its loading marker is now one summary strip, not three cards). Every page was pinned before it was changed.

**Findings.**
- **System activity was the clearest case of the loading defect.** The whole filter bar disappeared while any answer loaded. Keeping the previous rows fixes it, and one test now pins that the filters stay.
- **`isPlaceholderData` guards.** System activity has two rules that act on server data (the stale-cursor fallback and "reset an action type that is no longer offered"). Both now skip placeholder data, for the same reason as System errors in 7A. **Any page with such a rule needs the guard when it gets `keepPreviousData`.**
- **Kit gaps:** a pager without a total (System activity); and `FilterBar` cannot hold more than three filters when some are searchable pickers.

**Verification.**
- tsc clean; the whole SPA suite passes (1,003 tests, including other work in the tree). `hardcoded_strings` and `hardcoded_props` are 0.
- **Not from this batch:** Oxlint reports 1 error and the architecture guards 3 failures, all in new untracked test files from the other session (`ExerciseAttachments.test.tsx`, `BroadcastModal.test.tsx`, `TherapistCreateModal.test.tsx`: a `physio-attachment-file` token that reads as a page-only class prefix, an optional-chaining pattern, and raw controls in test files).
- Not done: looking at the pages.

<a id="phase-7c-result"></a>
#### Batch 7C result ✅

**All five pages built and verified by tests on 2026-11-07: Plan details, Subscription plans, View mode, Therapist details and admin Exercise details.** Admin Exercise details is the shared page migrated for both panels in [Batch 7E](#phase-7e-result) (back link, skeleton, usage filters with one Clear, rows that stay while loading and never another exercise's). Human review is still needed.

11 tests were added on top of the 27 that already covered these pages.

**TherapistDetails was split in two separate steps**, as the plan requires: first the move into one file per tab (`pages/admin/therapistDetails/`), with its 15 tests unchanged and green; then the redesign. The two were never mixed in one step.

**Findings.**
- **`keepPreviousData` must not cross entities.** The plain form would show another plan's (or therapist's) rows while the next one loads. The plan, subscription-history and quota hooks keep the previous rows only when the key still holds the same id. **Every detail hook that pages or filters needs this form, not the plain one.**
- **Some of these pages had no loading state at all** (Plan details showed an empty header; Subscription plans showed nothing). `QueryBoundary` gives each a skeleton and a retryable error.
- **Kit:** no change was needed.

**Verification.**
- tsc clean; Oxlint 0 errors; `hardcoded_strings`, `hardcoded_props` and `page_prefixes` are 0.
- The whole SPA suite passes (1,070 tests); the architecture guards pass (109 tests, 0 failures).
- Not done: looking at the pages. Review each: the back link, the tabs on Therapist details, the Clear buttons, and a phone width.

<a id="phase-7d-result"></a>
#### Batch 7D result ✅

**Built and verified by tests on 2026-11-07: Seeds, Whish Pay, Library import, Dashboard, AI usage, Blog post form and Analytics, in that order (Analytics last).** Admin Templates is the shared page, which was migrated for both panels in 7E (see [Batch 7E](#phase-7e-result)). Human review is still needed. Records: [Batch 7D](behaviour-records.md#batch-7d-overview-and-form--admin-overview-and-tools).

Every page already had a test file. Each was read and run on the unchanged page first; 16 tests were added (58 in all on these pages), and three were rewritten because the behaviour changed on purpose (filters that now apply at once, and a wrong date range that is now refused in place instead of by a toast). Writes, payloads, confirmations, routes, `?external_id`, the `aa-*` section ids, `data-card`, metadata-then-sections loading and the export parameters did not change.

**Decision 2 applied to Analytics and AI usage.** Analytics' plan, therapist and comparison now apply at once; its Apply button is gone. Choosing Custom on either page only opens the range: Analytics used to ask the server for a custom period with no dates.

**Kit change (small).** `Text` takes `dir`, for a URL or slug that stays left-to-right in an Arabic post. No caller changes.

**Copy.** New keys in `lang/{en,ar}/admin.php`: the four "Needs attention" cards on the Dashboard (title, caption, urgency word; they were English literals in the page), the two role names in the online accounts drawer, and the Blog post form's "Article" and "Address and summary" section titles. The admin files carry English in both languages, as before.

**Findings.**
- **The slice legend on Analytics cannot be a `SegmentedControl`** (the plan said so). A slice filters the attention table and is cleared by a second press; `SegmentedControl` and `ChoiceGroup` cannot be cleared. It uses the kit's `RowButton` (pressed state, swatch, value), which keeps the toggle.
- **`keepPreviousData` must not go on Analytics' metadata hook.** The sections are keyed from the metadata's list, so stale metadata would start the new section requests before the new metadata answers, possibly for the wrong sections. The page keeps the last plan list in state instead, so the plan filter keeps its choices while the metadata reloads.
- **One primary per page, on a form page with Publish.** The sticky bar's Save draft / Update is the primary; Publish became a secondary button in the publish card. **Needs a human decision:** if Publish should stand out more, the sticky bar needs a secondary action slot.
- **Kit gap: `ListRow` has no selected state.** Whish Pay marks the selected intent with `unread`, so a screen reader hears "Unread". Left as it was; worth a `selected` prop when a second page needs it.
- **Literal English left in the code** (all from before): "yes / no" on Whish Pay, "Still needed: …" on the post form, "N failed" and "request(s)" on AI usage, the Analytics period and option labels. The admin panel is English only, but the translation guard's report count does not see them.

**Verification.**
- tsc clean. Oxlint 0 errors, 88 warnings (90 before). The whole SPA suite passes: 187 files, 1,094 tests (including other work in the tree).
- `tests/Unit/Architecture`, `tests/Feature/I18n` and the language parity test: 131 passed. Pint passes on the two copy files.
- Build and budget pass: 5,722.1 KB of 6,500,000 bytes. The renderer was restarted after the build.
- Not run: `npm run test:renderer` (the only kit change is an optional prop; the site renders nothing new) and tier 3 (no PHP code and no shared row changed).
- **Not covered by a test:** the calendar popover on Analytics' custom range (AI usage drives it), picking an inline image file, and Copy Markdown (clipboard).
- **Not done: looking at the pages.** Review each: the Dashboard while loading and the online accounts drawer; Whish Pay with no intents and with one selected; Library import with a running job; AI usage's filter row, Clear and paging; the post form's two columns, the sticky bar and the category cards at phone width; Analytics' filter row, the section headings and the status legend in light and dark.

<a id="phase-7e-result"></a>
#### Batch 7E result ✅

**Built and verified by tests on 2026-11-07: physio Patients, Income statement, Analysis, Notifications (shared), Exercises and Exercise details (shared with admin) and Templates (shared with admin).** Human review is still needed. Records: [Batch 7E](behaviour-records.md#batch-7e--physio-lists-and-overview-with-the-shared-exercises-notifications-and-templates).

The first part (Income statement and Analysis) went in while the 7D agent worked; the rest waited until that agent and the API work had finished, so no edit overwrote another.

**Findings.**
- **Shared pages move for every panel at once.** Notifications, Exercises, Exercise details and Templates serve admin, physio and (for Notifications) patient, so the admin side of 7B / 7C / 7D and the patient side of 7I are partly done by this batch. Review them on every panel.
- **Exercises keeps its card grid and "load more".** The page accumulates rows across pages in state set during render. Adding `keepPreviousData` there would mix a previous filter's first page into that list, so it was left out on purpose. **Later fixed** (see [Leftovers fixed](#phase-7-leftovers)): both list hooks are now infinite queries. The card actions are still hand-built.
- **A filter bar with `debounceMs: 0` passes every keystroke.** Notifications and Exercises need the raw text (a two-character hint, their own debounce), so they use it that way.
- **Kit gaps:** a pager without a total (System activity, Income statement's fake page numbers); the page-mode pager shows no "Showing x of y".

**Verification.**
- tsc clean; Oxlint 0 errors; `hardcoded_strings`, `hardcoded_props` and `page_prefixes` are 0.
- The whole SPA suite passes (1,094 tests); the architecture guards pass (109 tests, 0 failures).
- Not done: looking at the pages. Review each: the filters and Clear, the "More filters" popover on Notifications, drag-to-reorder pins on Patients, and a phone width.

<a id="phase-7f-result"></a>
#### Batch 7F result ✅

**Built and verified by tests on 2026-11-07: the physio Settings page and its eight panels (Profile, Security, Reminders, Practice, Locations, Online booking, Exercises, Categories) and physio Subscription.** Human review is still needed. Records: [Batch 7F](behaviour-records.md#batch-7f-settings--physio-settings-and-subscription).

Every panel and the Subscription page already had a test file (from another agent). All 50 passed on the unchanged pages; 8 were added (58 now), and three lookups changed because an action moved into a ⋯ menu. Writes, payloads, confirmations, `?section=` (old section names included), `data-tab`, the Whish redirect, the renewal lock, cancel and the thank-you sheet did not change.

**Kit change (small).** `StickySaveBar` takes `id`, because the Online booking page links to its save bar (`#booking-savebar`) from the "changes not saved yet" alert.

**Copy.** New keys in `lang/{en,ar}/physio.php` (`settings_booking_tab`): the section titles "Booking rules" and "Time off", the seven booking rule labels (they were English literals in the page), names for each opening-hours box ("Monday, from" / "Monday, until", and the remove button), and "No time off planned.". The Arabic file has Arabic for these; the rest of that group in it is still English, as before.

**Findings.**
- **The opening hours keep the native time inputs, not `TimeField`** (the inventory said `TimeField`). The hours are stored as 24-hour `HH:MM`; `TimeField` holds hour, minute and AM / PM separately, so moving would add a conversion in both directions for 14 boxes per location, inside a redesign step. The inputs now have names (they had none). Worth doing only together with the booking forms that already use `TimeField`.
- **The booking rule inputs had no labels at all for a screen reader** (a bare `<label>` with a `<span>` and no `for`), and the hour boxes had none. Both are named now.
- **Save on Online booking stays enabled with nothing changed**, as before; the save bar only adds the "unsaved changes" note once something changed. Turning Save off when clean would be a behaviour change, so it was left.
- **The weekday names on Online booking are English constants** (`settings/types.ts`), also in Arabic. Left as they were.

**Verification.**
- tsc clean. Oxlint 0 errors, 85 warnings (88 before). The whole SPA suite passes (187 files).
- `tests/Unit/Architecture`, `tests/Feature/I18n` and the language parity test: 131 passed. Pint passes on the two copy files.
- Build and budget pass: 5,723.0 KB of 6,500,000 bytes. The renderer was restarted after the build.
- Not run: tier 3 (no PHP code and no shared row changed).
- **Not covered by a test:** picking a time-off date through the calendar popover (the time-off tests submit the form as it opens), and the photo upload's own progress (the field is disabled while it saves).
- **Not done: looking at the pages.** Review: Settings while loading; Profile (avatar, photo field, two-column sections); Online booking (status alert, booking page links, the rules grid, a location's week at phone width, time off, the pinned save bar); Locations and Categories (the ⋯ menu); Security (passwords-match colour); Subscription (Change plan as the primary button, the skeleton, the history filters, Clear and paging).

<a id="phase-7j-result"></a>
#### Batch 7J result ✅

**Checked on 2026-11-07. No screen was changed, because no confirmed issue was found** (the batch's own rule: tokens and kit inheritance only).

**What was checked.**
- Auth (login, register, forgot and reset password), booking (the public flow and the manage page) and the public pages (appointment link, exercise share) use no raw form controls, no hard-coded colours and no inline styles. They get their look from the shell and the tokens, so Phases 1 and 5 already reached them.
- The three debt counters, `tm`, `fi` and `laralcn`, and `page_prefixes` are all 0.
- The audit's inventory lists "no known issues" for all of them. The booking flow is deliberately bespoke mobile markup.
- Their 27 tests pass (auth, public and booking folders).

**Left as a possible follow-up, not done:** the register, reset and login password fields are plain inputs with no show / hide button, while the rest of the app now uses `PasswordInput`. The audit marks the login page High risk (lockout timer, bot check, session flash), and the batch says to change a screen only for a confirmed issue, so I did not touch it. Say if you want it.

Not done: looking at these screens in a browser.

<a id="phase-7h-result"></a>
#### Batch 7H result ✅

**Built and verified by tests on 2026-11-07: physio Appointments and the template editor. Calendar internals were deliberately not touched, and the calendar has not been looked at in a browser, so human review is essential here.** Records: [Batch 7H](behaviour-records.md#batch-7h-workspace--appointments-and-template-editor).

**Scope kept small on purpose.** FullCalendar draws its own events and drag-and-drop, and jsdom cannot show or drag them, so the rules were: do not touch `Calendar`, `fullcalendar.css`, the `#appointments-calendar` wrapper the CSS depends on, or any request, drag, resize or capacity logic. Only the page shell around the calendar changed.

**What changed.**
- **Appointments:** "New appointment" is the page's main action in the header; the three numbers (today, remaining this week, missed this week) are one summary line; the patient search sits in the shared filter bar, and the status, location and source filters are its "More filters" popover with a count on the button; one Clear. The reject-reason field has a real label (it was a raw label beside the control).
- **Template editor:** a back link; one title (the page showed two); titled sections; every question is a card with labelled fields (they had only hidden labels); errors use the shared alert; a skeleton while loading (it showed a bare line of text).

**Findings.**
- **A dead control:** the "View legends" button on Appointments had no action. **Later fixed** (see [Leftovers fixed](#phase-7-leftovers)).
- **Kit gap:** the sticky save bar has one Save; the template editor needs two actions (Save draft and Publish), so it keeps its own row.
- The wrapper and CSS reachability guard passes.

**Verification.**
- 19 Appointments tests (18 existed or were adapted, one new) and 6 editor tests pass; the whole SPA suite passes (1,103 tests); the architecture guards pass (109 tests, 0 failures); tsc and Oxlint are clean; the debt counters are 0.
- **Not done, and the one that matters most:** look at Appointments in a browser: the calendar's colours and spacing after the CSS cuts of Phase 1, dragging and resizing an appointment, creating one by clicking a day, and a phone width. If anything looks wrong, it is the earlier CSS cut, not this batch.

<a id="phase-7i-result"></a>
#### Batch 7I result ✅

**Built and verified by tests on 2026-11-07: patient Home, Therapist detail, Case detail, Book appointment and Profile.** Human review is needed, on a phone first. Records: [Batch 7I](behaviour-records.md#batch-7i-patient-portal).

**This batch was small, because the patient pages were already on kit pieces** (entity header, back links, settings sections, the password input, the shared theme selector). What was left:
- **A skeleton while loading** on all five pages (each showed a blank page or half a page until the data arrived).
- **The plain counts on Home and Case detail** are one summary line, not stat cards.
- **Book appointment:** the consent line is a checkbox with its own label (it was a raw label around a checkbox).

**Left as it was, on purpose.**
- Profile's two collapsible cards ("tap to expand") are hand-built; the kit has a collapsible, but swapping it changes the open / closed behaviour the 11 tests pin, and the cards work.
- Book appointment's step-by-step chooser and Case detail's session history are bespoke, with their own tests.

**Verification.** The patient folder passes (35 tests, none changed); the whole SPA suite passes (1,103 tests); the architecture guards pass (109 tests, 0 failures); tsc and Oxlint are clean; the debt counters are 0. Not done: looking at the pages, especially at phone width.

<a id="phase-7g-result"></a>
#### Batch 7G result ✅

**Built and verified by tests on 2026-11-07: the six physio patient-record pages, one at a time: Profile, History, Intake, Visits, Files, then Case in four steps.** Human review is still needed. Records: [Batch 7G](behaviour-records.md#batch-7g-detail--physio-patient-record).

Every page already had tests (103 in the patient folder, all green on the unchanged pages). 21 were added (124 now). Payloads, error keys (`caseForm.*`, `profileForm.*`, `form_*`, `sessionForm_*`, `caseEdit_*`, `paymentForm`, …), dialog ids, control ids that tests or links use (`#section-cases`, `#history-upload-file`, `#case-upload-file`, `#pi-*`), `?action=upload`, the typed DELETE rules and the closed-case locks did not change.

**Defect 7 is fixed.** The case page now shows the same record tabs as the other record pages (Overview, History, Intake, Visits, Case, Files); it had its own three-tab row, so History, Intake and Visits disappeared when a case was opened.

**Case was split before it was redesigned**, as the plan required: first a move into `pages/physio/patients/case/` (the main, sessions and assessments tabs, the edit dialogs, the pain map, the session dialogs, the confirmations and the brief) with the 15 tests unchanged and green; then 6 tests pinned the writes nobody had covered (info, notes, discharge, referral, activities, pain map, templates for the case and for a session, exercise, payment); only then the header, the sessions and the dialogs changed. `CaseDetailPage.tsx` went from 776 to about 220 lines.

**Behaviour changes, all intended.**
- **Profile's booking form is the shared one, with the shared clinic rule** (your decision): the clinic picker shows only with more than one location or when the server requires one, and a private visit sends no clinic. Visits uses the same form now, so the two cannot drift.
- **The visit detail on Visits is a side drawer** (decision 4), with Delete in its footer.
- **`?session_id` opens the Sessions tab** (a link to a session used to land on the Main tab).
- **A case link without ids says where to open a case**; it showed "Loading case…" forever. **A 404 says "Case not found"** on Case and Files, instead of offering a retry that cannot work.
- **Row actions:** one named inline action per row (Edit: name, Download: name) and Delete last in the ⋯ menu, on Profile's cases, History's records and documents, and Files. Profile's case rows lost the eye button; the row itself opens the case, as it did before.

**Deviation from the plan.** `keepPreviousData` was **not** added to the selected-session query. The session is the record itself: keeping the previous answer would show one session's treatment under another session's card while it loads, which is the cross-entity mix-up 7C warned about. The panel shows a loading placeholder instead, and a retry when the session fails.

**Findings.**
- The two arbitrary grid classes on the case page (`lg:grid-cols-[…]`) are inside the page allowlist, so they stay.
- **Literal English left** (all from before): Intake's education and marital-status options. Profile's DELETE check still accepts lowercase while the case's is exact; both are behaviour, so both were kept.
- The case brief now shows a section's extra lines too (it reuses the brief history's section cards, which show them).

**Verification.**
- tsc clean. Oxlint 0 errors, 84 warnings (85 before). The whole SPA suite passes: 187 files, 1,124 tests.
- `tests/Unit/Architecture`, `tests/Feature/I18n` and the language parity test: 131 passed. Pint passes on the two copy files.
- Not run: build and budget (no kit or CSS file changed), tier 3 (no PHP code).
- **Not covered by a test:** placing a pain point (needs real pointer geometry), the calendar popovers for dates, and the upload progress.
- **Not done: looking at the pages.** Review: each record page while loading (tabs plus skeleton); Profile's booking form with one and with two clinics; Visits' drawer and its delete; Intake's pinned save bar; Files' upload form and ⋯ menu; Case's tabs, a `?session_id` link, the session panel while it loads, and the brief.

#### Things that must survive the redesign

Found in the code. Each is easy to break without noticing.

| Item | Where | Why |
|---|---|---|
| `#section-cases` | PatientProfilePage | `/patients/cases` redirects here and scrolls to it |
| Section ids `aa-overview` … `aa-therapists`, `data-card` | Analytics | The section nav links to the ids as `#aa-*` anchors, and KPI cards carry `data-card`. (The `adminAnalyticsRuntime.js` script that read many `data-aa-*` hooks has been deleted since the audit.) |
| `data-ops-activity` | SystemActivity | Read back to manage open `<details>` |
| `data-book-appointment-link`, `data-panel-broadcast`, `data-notifications-mark-all-read` | Patient home, Notifications | Hooks for the page |
| `data-screen`, `data-section`, `data-times*`, `data-cal-*`, `data-turnstile-*` | Booking | Used by booking tests and screen behaviour |
| `?section=` | Physio settings | Deep links, including from Exercises' Manage Library |
| `?action=upload` | Case documents | Opens upload directly from the case header |
| `?patient_id`, `?case_id`, `?session_id`, `?therapist_id`, `?plan_id`, `?exercise`, `?template_id`, `?external_id`, `?date`, `?edit` | Detail pages | Encrypted ids in URLs, and bookmarks. Filter state stays where it is unless a PR says otherwise |
| Cursor pagination | physio Patients | Different from page numbers, and history is kept client-side |
| Pinned rows and drag | physio Patients | `pin_sort`, `rowProps`, `emphasized` |
| Enter to submit | Any `<form onSubmit>` inside a modal | See Phase 3, step 2 |
| `fieldset disabled` | Modal forms | Disables everything while saving |
| `[&_label:not([class])]`, `[&_table]` rules | `FormModal` body | Pages rely on these. Adding a class to a label changes its layout |
| First-letter capitalize | Physio only | Global listener on text fields. New inputs must stay real inputs |
| 422 field names | All forms | Mapped to `Field` ids, for example `addForm_phone` |
| `FormModal` `dirty` | MedicalHistory, CaseDetail pain map | Edits the modal can't detect itself |
| Plan and role conditions | Therapist subscription locks, `can_delete`, `can_toggle_active`, closed cases, ghost nav items | Keep every condition when moving actions into menus |
| Confirmation typing | Patient deletion (`DELETE`), remove from list | Don't drop when restyling |

<a id="phase-7-leftovers"></a>
#### Phase 7 leftovers fixed ✅

Five small items recorded during Phase 7 are now done. Built and test-verified; not yet viewed in a browser.

- **Auth password fields** (`AuthPages.tsx`: reset, confirm, activate): now `PasswordInput`, so they have the show / hide button. The sign-in page already used its own field and is unchanged.
- **Calendar "View legends"** (Appointments): opens a panel with the status and location keys, as the patient's chain page does. The status and location words reuse existing strings.
- **Pager without a total**: `Pagination` (numbered and footer) and `DataTable` (`total` optional; `perPage` for page mode). With no total they show "Page 2 of 5" (or "Page 2") instead of a wrong "Showing x of y". No page changed.
- **`StickySaveBar`**: new `actions` prop for extra buttons between Cancel and Save. Save stays the one primary action.
- **Exercises "load more"** (admin and physio, one page): both hooks are now `useInfiniteQuery`. Rows come from the loaded pages, so there is no state set during render; saves, pins and bulk changes reload every loaded page, so none goes stale; a filter change starts again from page 1. Side effect: the library total, catalog and pin count are read from the first page, so they no longer drop out after "Load more".

**Checks.** New tests for each; SPA suite 1,283 passed; tsc clean; Oxlint 0 errors; debt counters 0.

### Phase 8 — Regression pass, guards and cleanup ✅ (step 6 needs a person)

**Objective.** Confirm nothing was lost, then stop drift from returning.

**Scope.** Full regression, a cross-page audit, guards, dead code and docs.

**Files.** `tests/Unit/Architecture/*`, `react-only-ceilings.php`, `scripts/ui-debt.sh`, `tests/Support/ReactOnlyDebt.php`, `.cursor/rules/theralink.mdc`, unused kit files, and `docs/[05] TheraLink-QA-docs` if it describes old layouts.

**Steps.**
1. Run tier 3 in full.
2. Replace `InlineStylesGuardTest` with one that scans TSX (defect 11), allowing only dynamic values such as chart widths.
3. Add ratchets that may only fall: bare `<p>` and `<span>` in pages, classless `<div>`, `Button variant={…?…}` ternaries, `SettingsSection` in modals.
4. Give each unused kit component its verdict. Delete, and update `ComponentKitGuardTest`.
5. Update the rules: template list, the `dirtyKey` reference (defect 12), the modal and drawer rule, and the kit list.
6. Do a final pass with the human review checklist on every route in the inventory.
7. Compare the behaviour records with the final pages, one last time.

**Depends on.** Phase 7.

**Risks.** Ratchets that flag acceptable code. Keep them as ceilings first, and set the value from what's left.

**Expected outcome.** New drift fails CI.

**Verification.** All tiers pass, and the budget passes. Every inventory row is ticked off by a person.

<a id="phase-8-result"></a>
#### Phase 8 result

Built and test-verified on 2026-11-07. Step 6 (the human review of every route) is the one thing left, and only a person can do it.

1. **Full regression ✅.** SPA suite 1,281 passed (1 skipped); PHP `tests/Unit` 2,345 passed, including all 111 architecture guards; tsc clean; Oxlint 0 errors; every debt counter 0.
2. **Inline styles ✅.** `InlineStylesGuardTest` now scans the React source, not the Blade views that no longer exist. Pages may have no `style=`. Eight kit files may keep one each (a few are stock shadcn), because the value is computed at run time. Any other file fails, and a listed file that no longer needs one fails too, so the list cannot rot. Mail templates are exempt because email clients need inline styles.
3. **Ratchets ✅.** New `PageMarkupRatchetTest` with ceilings in `page-markup-ceilings.php`, set from the pages as they are: bare `<p>` 108, bare `<span>` 68, classless `<div>` 10, `variant={a ? b : c}` 8, `SettingsSection` in modal files 5. Each may only fall, and a drop fails until the ceiling is lowered, so the gain is locked in.
4. **Unused kit ✅.** Eleven components had no page using them. **Deleted:** `StatGridSkeleton` (replaced by `PageSkeleton`), `DraftRestoredNote`, `SettingsPasswordConfirmModal`, `DevicesRevokeConfirmModal` (and its test), all used only by the dev showcase. **Kept on purpose:** `ComparisonTable` (the site pricing page uses it), `Table` (named in the design-system contract), `Collapsible` and `Tooltip` (kit primitives the plan expects pages to adopt), `HeartbeatLoader` and `LogoLoader` (brand loaders), and `PainMapImage` (it is used, through another import path). `ComponentKitGuardTest` and the showcase were updated.
5. **Rules ✅.** `.cursor/rules/theralink.mdc`: the `dirtyKey` text is corrected (it only tags the modal; nothing restores a draft, and the real reference is `BookingTab`), and new rules 10 to 12 give the six templates, the modal and drawer rule, and the ratchets.
6. **Human review ⏳.** Open every route on desktop and phone width against the [review checklist](#84-human-visual-review) and the records. Priorities: 7G patient record, 7H Appointments and the template editor, 7D Analytics, then the Exercises load-more.
7. **Records compared ✅.** Every page file named in the plan and the records still exists. The records and the plan carry a result section for every batch, 7A to 7J, and the leftovers.

**Not changed.** The QA docs under `docs/[05]` mention a few words such as "Load more"; I did not rewrite them, as they describe behaviour and not layout.

## 7. Implementation strategy

- **One concern per PR.** A kit change, a page move and a logic extraction never share a PR.
- **Kit changes are additive** until no page uses the old form. Then remove it.
- **No backend changes.** If a page needs data it doesn't have, stop and raise it. Don't reshape an endpoint for appearance.
- **No new dependencies.** Everything planned uses packages already installed. The rules also forbid running `npm install` or `npx shadcn add` while another agent may be working here.
- **Don't simplify to fit a template.** If a page needs something the template lacks, extend the template or leave that part as it is.
- **Keep the page guards.** Don't widen the class allowlist to make a page easier. Add a kit prop.
- **Prefer shared code by behaviour, not by appearance.** Admin and physio Patients look alike but have different rules, so they share list parts, not one page.

## 8. Coordination

### 8.1 Work already in progress

Another process has been changing this working tree throughout the audit and Phase 0. Its first batch landed in commits `430c500a` and `facbd1d2`. A second batch was uncommitted at the last check (about 115 paths) and may still grow.

It overlaps this plan in these ways:

| Change | Effect on this plan |
|---|---|
| `pages/shared/exercises/` merges exercise details and forms | Good, and part of the duplication finding. Don't redo it |
| `lib/hooks/useFormModal.ts`, used by SubscriptionPlans and PlanDetails | Reuse it in Phase 4 |
| `surveyjs-physio.css` cut from 2,189 to 26 lines, `fullcalendar.css` from 799 to 496, `painMap.css` from 237 to 93 | SurveyJS and calendar appearance may have changed, so review before Phase 7H |
| New `CssReachabilityGuardTest` | Its comment confirms defect 1's cause: Appointments lost the wrappers its CSS expected. It will also constrain Phase 7H |
| `lib/api/types.ts` shared page metadata, used across admin lists | Helps the `DataTable` pagination work |
| `ErrorState` added to 21 pages, with new `QueryErrorStateGuardTest` | Resolves almost all of defect 2 |
| Deleted `UploadZone`, `InfoTip`, `CharLimitHint`, `PracticeTimezoneInput`, `TimezoneSelect` (uncommitted) | The verdicts in [section 4.3](#43-component-standardization) for these are made. `FileField` no longer builds on `UploadZone` |
| Deleted `adminAnalyticsRuntime.js`; Analytics loads metadata then each section | Changes the Analytics regression risks. See its behaviour record and the updated list in Phase 7 |
| Scripted pass converting hardcoded copy to `t()`, adding keys to `lang/{en,ar}` | Removes the translation question from redesign PRs. New copy still goes through `t()`. Expect large merge conflicts if page work starts before it lands |

**Phase 0 ran against this moving tree and its tests passed at the end.** One full-suite run failed only because of machine load, not because of these changes (see the Phase 0 result). Before each later phase, re-check the line references and counts in this report: they may have moved.

### 8.2 Sequencing with the API rollout

The [API contract rollout](../react-conversion/10-api-contract-rollout.md) is moving the same pages to hooks, and the rules forbid mixing that with redesign. **For any page, land its API item first.** Hooks make pages easier to test and reduce merge conflicts. Where the API item is far off, don't wait: redesign the page and leave the calls as they are.

Rollout items 1 to 4 (TherapistDetails, Appointments, PatientProfile, Case) cover the riskiest redesign pages, so doing them before batches 7C, 7G and 7H is especially worthwhile.

### 8.3 Automated checks

From the project rules. Define `$DC`, `$PEST` and `$NODE` as the rules describe, and use a unique test database. Run the smallest set that covers the change.

| Changed | Run |
|---|---|
| A page or shell | `$NODE "npx tsc --noEmit && npm run lint"`, Vitest for that area |
| `components/common` or `components/ui` | `$NODE "npx tsc --noEmit && npm run build && npm run budget"` |
| CSS or tokens | `$PEST tests/Unit/Architecture --filter='Token|DesignSystem|UiDebt'`, build and budget |
| `lang/*.php` | `$PEST tests/Unit/Architecture/TranslationSourceGuardTest.php tests/Feature/I18n tests/Feature/Domains/Booking/LanguageParityTest.php` |
| Anything | Finish with `$PEST tests/Unit/Architecture` |
| End of a phase that touched shared code | Tier 3 as written in the rules, once |

Mail and PDF output are not covered by CI, so run the real-renderer group after Phase 2.

### 8.4 Human visual review

These checks can't be automated under rule 10.

- **Widths:** 375, 768, 1280, 1920.
- **Themes:** Physio colored, white and dark. Patient light and dark. Admin light.
- **States:** loading, loaded, empty, filtered-empty, failed.
- **Interaction:** keyboard through the page, modal open and close, and the action menu.
- **Parity:** every action in the behaviour record is still reachable, and at the same permission level.

## 9. Method and limits

**How this was done.** Static reading of the code, with scripted counts across all page modules.

- **Read in full:** the routes, shells, theme CSS, shared layout, table, form and modal components, the project rules, the UI guards, Therapists and physio Settings and Dashboard.
- **Read in large part:** physio Exercises, physio Patients, AppointmentsPage, PatientProfilePage.
- **Read in outline:** every other page, using an extraction of its kit components, endpoints and URL params. Their inventory rows are less certain, which is why Phase 7 requires reading each file in full.

**What was not done.**

- **Nothing was seen rendered.** No browser, screenshots or logged-in session, as rule 10 requires. Every visual statement comes from the code, so some may look better or worse than described. Items like the wide-screen width and chart dark theme are marked for checking for this reason.
- **No tests were run,** because the task was analysis only. `scripts/ui-debt.sh` was the only script run.
- **No backend review.** Endpoints are listed from frontend calls.
- **Contrast figures** were computed from token values, not measured on rendered pages.
- **Marketing, blog, mail and print** were checked only for how they depend on the kit and tokens.
- **The earlier audit's parity list** was not re-verified in full. Several items appear restored, but confirm the rest separately, since this plan does not restore lost features.

## Appendix A: Page-by-page inventory

**Complexity** reflects logic in the page. **Scope:** *Light* means a kit swap, *Restructure* means a new layout on the same content, *Rework* means a page with several structural problems. **Priority:** P1 means daily use or a confirmed defect, P2 is regular use, P3 is occasional or internal.

"All" in the *Should use* column means the standard set for that template: for List, `FilterBar`, `RowActions`, `IdentityCell`, `SummaryStrip` and `DataTable` states.

### Admin

| Page and file | Current implementation | Design issues | Should use | Complexity | Scope | Regression risks | Priority |
|---|---|---|---|---|---|---|---|
| Dashboard `/admin-dashboard` — `Dashboard.tsx` | 8 `StatCard`, 3 `Card`, `Drawer` with `DataTable`, `SectionOverlay` | Stats show zeros while loading, grouped sections hand-built | Overview, stat `loading` | Med | Restructure | Online accounts drawer, quick links | P2 |
| Admins `/admins` — `Admins.tsx` | `DataTable`, 2 `FormModal`, `SettingsSection` in modal | no filters, delete disabled by rule, sections in modal | List, `FormSection`, All | Low | Light | `?page=` URL state, disabled delete condition | P2 |
| Therapists `/therapists` — `Therapists.tsx` | 3 `StatCard`, `Toolbar`, `DataTable`, footer pager, `ConfirmModal`, `TherapistCreateModal` | Reference page, but stats above table, Apply and Clear, red row buttons, add in Toolbar | List, All | Med | Restructure | Active toggle, copy email, delete error message, filters | P1 |
| Therapist details `/therapist-details` — `TherapistDetails.tsx` (733) | `DetailHeader`, 6 `StatCard`, `Tabs`, 7 `Card`, 5 `FormModal`, 2 `DataTable` | Long file, many actions, export progress card | Detail, `EntityHeader`, `DateRangeFilter` | High | Rework | Subscription and quota writes, export progress, 6 queries, tab data loading | P1 |
| Patients `/patients` — `Patients.tsx` | 4 `StatCard`, 2 `SearchInput`, `DataTable`, 2 `ConfirmModal`, `FormModal`, Excel form post | Two searches, stats above table, red icon actions | List, All | High | Restructure | Hard delete typing `DELETE`, unlink vs delete, native export form with CSRF, therapist search | P2 |
| Patient detail `/patient-detail` — `PatientDetail.tsx` | `DetailHeader`, 3 `Card`, inline edit via `?edit`, `FormModal` guardians | Pilot page, 9 bare `<p>` | Detail, `EntityHeader` | Med | Restructure | `?edit` mode, activation, guardian edit | P2 |
| Exercises `/exercises` — `Exercises.tsx` | 6 `StatCard`, filters, `MediaCard` grid, Load More | Six stat tiles, pager differs | List (grid), `SummaryStrip` | Med | Restructure | In-flux work, Load More paging, options query | P2 |
| Exercise details `/exercise-details` — `ExerciseDetails.tsx` | `DetailHeader`, 8 `Card`, usage table with hand-built pager | Card per field, pager differs | Detail, `DataTable` pagination | Med | Restructure | In-flux work, attachments, delete permission | P3 |
| Library import `/exercise-library-import` — `ExerciseLibraryImport.tsx` | `SettingsSection`, `FormModal`, 2 wipe `ConfirmModal` | Danger actions mixed with normal ones, no `PageHeader` | Settings, danger section | Med | Light | Wipe preview counts, ranges | P3 |
| Templates `/templates` — `Templates.tsx` | Card list, `FormModal` with `SettingsSection` | no search, sections in modal | List (cards), `FormSection` | Low | Light | Ownership fields | P3 |
| Subscription plans `/subscription-plans` — `SubscriptionPlans.tsx` | `PricingCard` grid, 2 `FormModal` | 2 filters plus a link | List (cards) | Med | Light | In-flux work, plan and add-on forms | P2 |
| Plans view mode `/subscription-plans/view-mode` — `SubscriptionPlansViewMode.tsx` | `SegmentedControl`, `PricingCard` | No `PageHeader` copy issue, plain preview | Overview | Low | Light | Preview data | P3 |
| Plan details `/plan-details` — `PlanDetails.tsx` | `PageHeader` not `DetailHeader`, 3 `Card`, 2 `DataTable`, 4 `FormModal` | Header type differs, view modals for read-only data | Detail, `Drawer` | Med | Restructure | In-flux work, discount rules, delete permission | P3 |
| Billing `/billing` — `Billing.tsx` | 4 `StatCard`, 3 filters, `DataTable`, `FormModal` | stats above table | List, All | Med | Light | Payment edit rules | P2 |
| Whish Pay `/whish-pay` — `WhishPay.tsx` | 3 `Card`, `List`, `DescriptionList` | master-detail built by hand | Detail | Med | Light | `?external_id`, live test checkout, refresh | P3 |
| Company expenses `/company-expenses` — `CompanyExpenses.tsx` | `Toolbar`, `DataTable`, 3 `FormModal`, inline category editing in a modal | modal has its own mini-CRUD | List, All | Med | Restructure | Category deactivate rules, 6 mutations | P3 |
| Analytics `/analytics` — `Analytics.tsx` (871) | `Card` as filter shell, `StatCard`, `ChartCard`, `TableFrame`, 15 `style=` | Inline bars, heatmap styles, filter card, 20 bare `<p>` | Overview, `Meter`, `DateRangeFilter` | High | Restructure | Section anchors, metadata-then-sections loading with abort on filter change, heat cell colours | P2 |
| AI usage `/ai-usage` — `AiUsage.tsx` | Filter card, 6 `StatCard`, 3 `ChartCard`, `DataTable` | Filter card, bare chart loading `<p>` | Overview, `DateRangeFilter` | Med | Light | Date Apply rule | P3 |
| AI brief limits `/ai-brief-limits` — `CaseBriefLimits.tsx` | `Toolbar`, `DataTable`, 2 `FormModal`, `ConfirmModal` | text row actions | List, All | Low | Light | Toggle confirmation | P3 |
| Leads `/leads` — `Leads.tsx` | `Toolbar`, `DataTable`, 2 `FormModal`, `ConfirmModal` | Pilot. Apply and Clear, red icon | List, All | Low | Restructure | Filters | P2 |
| Contact submissions `/contact-submissions` — `ContactSubmissions.tsx` | Filters plus date range, `DataTable`, wide `FormModal` read-only | Read-only modal, sections in modal | List, `Drawer`, `DateRangeFilter` | Med | Restructure | Export queue, read state, nav badge update, delete from inside the view | P2 |
| Storage `/storage` — `Storage.tsx` | 3 `StatCard`, `DataTable`, `FormModal`, inline bars | Inline style bars, sections in modal | List, `Meter`, `FormSection` | Low | Light | Quota adjustments | P3 |
| System activity `/system-activity` — `SystemActivity.tsx` | Filters, `DataTable`, hand-built pager, `FormModal`, `<details>` feed | Hand-built pager, read-only modal, raw `<table>` in modal | List, `Drawer` | Med | Restructure | `data-ops-activity`, scroll to feed | P3 |
| System errors `/system-errors` — `SystemErrors.tsx` | `DataTable`, read-only `FormModal`, 2 `ConfirmModal` | Red actions, read-only modal | List, `Drawer` | Low | Light | Clear all, delete | P3 |
| Settings `/settings` — `SystemSettings.tsx` | 6 `SettingsSection`, 5 saves, local password field | Pilot. long page, "Coming soon" toggles | Settings, `PasswordInput`, `Switch` | Med | Restructure | Backup confirmation, password confirm, disabled placeholders | P2 |
| Seeds `/seeds` — `Seeds.tsx` | `Card` list, `ConfirmModal` | Small, internal | Light swap | Low | Light | Run confirmation | P3 |
| Blog posts `/blog-posts` — `BlogPosts.tsx` | Filters, `DataTable`, `Pagination` | Close to target | List | Low | Light | Status filters | P3 |
| Blog form `/blog-posts/create`, `/:postId/edit` — `BlogPostForm.tsx` | 5 `Card`, 13 `Field`, `FormModal` import, file inputs | Button-as-radio categories, nested link | Form page, `ChoiceGroup`, `FileField`, `StickySaveBar` | High | Restructure | Publish rules, `missing` checks, inline images, Markdown import, cover replace | P2 |
| Blog categories `/blog-categories`, create, edit — `BlogCategories.tsx` | `DataTable` with up and down, form page | Pilot form. Text reorder buttons | List, Form page | Low | Light | Reorder API, delete | P3 |
| Notifications `/notifications` — shared | See Shared | | | | | | |

### Physio

| Page and file | Current implementation | Design issues | Should use | Complexity | Scope | Regression risks | Priority |
|---|---|---|---|---|---|---|---|
| Dashboard `/physio-dashboard` — `DashboardPage.tsx` | 3 `StatCard`, 4 `Card`, `List` | Pilot. Zeros while loading, no page meta, links in card footers | Overview, stat `loading`, `headerActions` | Low | Restructure | Greeting, conditional View All, follow-up links | P1 |
| Income statement `/income-statement` — `IncomeStatementPage.tsx` | `SegmentedControl`, `PeriodPicker`, `ChartCard`, `DataTable` | No page meta | Overview, `DateRangeFilter` | Med | Light | Currency save, saved period, custom range rule | P2 |
| Analysis `/analysis` — `AnalysisPage.tsx` | 8 `StatCard`, nested `StatCard` in `Card`, `ChartCard` | No page meta, card in card, zeros while loading | Overview | Med | Restructure | PDF and XLSX export, locked plan cards, saved period | P2 |
| Subscription `/subscription` — `Subscription.tsx` | `Tabs`, `PricingCard`, 2 `FormModal`, 3 `ConfirmModal`, 20 `Text` | Many modals, flash banner | Settings, `Meter` | High | Restructure | Whish checkout, cancel, renewal lock, history filters, celebration modal | P2 |
| Settings `/settings` — `Settings.tsx` plus 9 files | `Tabs` from server payload, `SettingsSection` | Blank while loading | Settings, `QueryBoundary` | Med | Light | `?section=`, server-driven tab list, hints | P2 |
| → Profile tab — `ProfileTab.tsx` | Form, photo upload | 10 bare `<div>`, raw labels | `FormSection`, `FileField` | Low | Restructure | Photo remove confirm | P2 |
| → Booking tab — `BookingTab.tsx` | Hours editor, blocks, link tools | 6 bare `<div>`, raw labels, one big section | `FormSection`, `TimeField` | High | Restructure | Copy to all days, block preview and reject-all, link reset | P1 |
| → Practice, Reminders, Security, Exercises, Categories, Locations | `SettingsSection`, some `DataTable`, `Card` | Mostly fine, local password field | `PasswordInput`, `FormSection` | Low to Med | Light | Pin location, default location, device revoke | P2 |
| Exercises `/exercises` — `Exercises.tsx` | Toolbar with 5 selects and 2 segmented, grid or table, selection, Load More, 2 modals | Most crowded toolbar, raw `<img>`, differs from admin's `MediaCard` | List (grid), `FilterBar`, `MediaCard`, `DataTable` selection | High | Rework | Bulk preview and apply, select mode, view switch, in-flux work | P1 |
| Exercise details `/exercises/details` — `ExerciseDetails.tsx` | `PageHeader` and `DetailHeader`, 3 `Card`, attachments, usage table | Two headers | Detail, `FileField` | Med | Restructure | In-flux work, attachment preview | P2 |
| Templates `/templates` — `Templates.tsx` | Card grid, `DropdownMenu` per card | Close to target | List (cards) | Low | Light | Template actions | P2 |
| Template editor `/templates/create` — `TemplateEditorPage.tsx` | `Tabs`, hand-built question list, `SurveyForm`, `TemplateResponsesPanel` | 6 raw labels, 4 bare `<div>`, bare loading `<p>` | Workspace, `FormSection`, `StickySaveBar` | High | Rework | Draft vs publish, field editing, SurveyJS CSS just cut, responses panel | P2 |
| Patients `/patients` — `Patients.tsx` | Toolbar, summary line, `DataTable` plus phone `List`, cursor pager, add flow | Double render, Apply and Clear, `<p>` headings | List, `DataTable mobile`, `FormSection` | High | Restructure | Pin and drag, cursor paging, search-then-create flow, `addForm_*` errors | P1 |
| Profile `/patients/profile` — `PatientProfilePage.tsx` (788) | `DetailHeader`, 2 `Card`, cases table, 4 `FormModal`, 5 `ConfirmModal` | returns `null` while loading, red and hand toggles | Detail, `EntityHeader`, `ChoiceGroup`, `FileField` | High | Rework | `#section-cases`, booking, export scope, activation, reminders lock, remove confirmation | P1 |
| Medical history `/patients/medical-history` — `MedicalHistoryPage.tsx` | `PageHeader`, `Tabs`, config-driven tables, 3 `FormModal` | header differs | Detail, `RowActions`, `FileField` | High | Restructure | Generic config, `dirty`, sleep card, uploads | P1 |
| Intake `/patients/subjective-info` — `SubjectiveInfoPage.tsx` | `PageHeader`, `Tabs`, 6 `Card`, one form | Tabs in tabs, 5 `<Page>` returns, bare loading | Detail, `QueryBoundary`, `StickySaveBar` | High | Restructure | One form across tabs, dirty state, reports-access resend | P1 |
| Cases redirect `/patients/cases` — `PatientCasesPage.tsx` | Redirect | None | Keep | Low | None | Hash target | P3 |
| Case `/patients/case` — `CaseDetailPage.tsx` (892) | `TabLinks`, `DetailHeader`, `Tabs`, 7 `Card`, 12 `FormModal`, 3 `ConfirmModal` | Own tab row, primary without Cancel, huge file | Detail, `PatientRecordNav`, `FormSection`, split components | High | Rework | Pain map, session selection, brief, templates, payments, closed-case locks | P1 |
| Session redirect `/patients/session` — `PatientSessionPage.tsx` | Redirect | None | Keep | Low | None | Param passing | P3 |
| Case documents `/patients/case-documents` — `CaseDocumentsPage.tsx` | `PageHeader`, inline upload `Card`, `DataTable` | loading text | Detail, `FileField`, `RowActions` | Med | Restructure | `?action=upload`, closed-case lock | P2 |
| Visits `/patients/appointments` — `AppointmentsChainPage.tsx` | `MonthGrid`, `Timeline`, 2 wide `FormModal` | third booking form | Detail, shared booking fields, `Drawer` | High | Restructure | Date filter, booking errors, delete | P1 |
| Appointments `/appointments` — `AppointmentsPage.tsx` | `Calendar`, 14 bare `<div>`, 8 raw labels, 3 `FormModal`, 3 `ConfirmModal`, `Drawer` | Defect 1, no layout, no meta | Workspace, shared booking fields, `SegmentedControl`, `Field` | High | Rework | Drag and resize, capacity retry, requests drawer, `?date`, reject reason, strikes, `CssReachabilityGuardTest` | P1 |
| Notifications `/notifications` — shared | See Shared | | | | | | |

### Patient

| Page and file | Current implementation | Design issues | Should use | Complexity | Scope | Regression risks | Priority |
|---|---|---|---|---|---|---|---|
| Home `/patient-dashboard` — `HomePage.tsx` | `PageHeader`, 3 `StatCard`, `Card` list, `Alert` | Zeros while loading, disabled ghost buttons as status | Overview, `StatusBadge` | Med | Restructure | Approve, decline, dismiss, `data-book-appointment-link` | P1 |
| Therapist `/therapist/:id` — `TherapistDetailPage.tsx` | Back button, `Breadcrumb`, `DetailHeader`, `Card` | Two trails | Detail, `EntityHeader` | Low | Light | Encrypted id | P2 |
| Case `/case/:id` — `CaseDetailPage.tsx` | Back, `Breadcrumb`, `DetailHeader`, stats, `ChartJs`, table, phone cards, `FormModal` | Two trails, stat loading, exercises in wide modal | Detail, `DataTable mobile` | High | Restructure | PDF queue, documents, session exercises | P1 |
| Book `/book-appointment` — `BookAppointmentPage.tsx` | 4 `Card`, picker steps, `ConfirmModal` | Steps not visually linked | Task flow within Detail, `ChoiceGroup` | High | Restructure | Days and slots queries, outcome messages, cancel rules | P1 |
| Profile `/profile` — `ProfilePage.tsx` | `SettingsSection`, `Card`, hand-built collapse | own password field, mixed layout | Settings, `PasswordInput`, `Collapsible` | High | Restructure | Who-you-are-editing switch, transfer access, reminders, theme | P2 |
| Notifications `/notifications` — shared | See Shared | | | | | | |

### Shared

| Page and file | Current implementation | Design issues | Should use | Complexity | Scope | Regression risks | Priority |
|---|---|---|---|---|---|---|---|
| Notifications (all panels) — `NotificationsPage.tsx` | `Card`, `Toolbar`, `Tabs`, `PeriodPicker`, grouped `List`, selection, `BroadcastModal` | Toolbar holds many things, allowed use of `lib/overlay` | List, `DateRangeFilter` | High | Restructure | Selection, mark all read, nav badge, realtime, admin broadcast | P1 |
| Broadcast modal — `BroadcastModal.tsx` | `FormModal`, audience logic | Sections in modal | `FormSection` | Med | Light | Audience preview | P3 |
| Route errors — `RouteErrorPage.tsx` | `ErrorState` | None | Keep | Low | None | Tested already | P3 |

### Auth, booking and public

Light touch. These inherit token and kit changes, and only change for a confirmed issue.

| Page and file | Current implementation | Design issues | Should use | Complexity | Scope | Regression risks | Priority |
|---|---|---|---|---|---|---|---|
| Login — `LoginPage.tsx` | `AuthFrame`, `Field`, Turnstile | No known issues. Own password toggle | `PasswordInput` if compatible | High | Light | Lockout timer, Turnstile, session flash | P2 |
| Forgot, OTP, reset, 2FA, activate, confirm, verify — `AuthPages.tsx` | `AuthFrame` | None known | Keep | Med | None | OTP, tokens, resend | P3 |
| Book `/book/:slug/:step?` and manage `/booking/:token` — `BookingFlow.tsx`, 11 screens | Purpose-built mobile flow | None known. Bespoke markup is acceptable here | Keep | High | None | Tests rely on `data-*`, language switch keeps input | P3 |
| Map and contact links — `AppointmentLinkPage.tsx` | `Card` in `PublicShell` | None known | Keep | Low | None | Bilingual copy | P3 |
| Exercise share `/e/:token` — `ExerciseSharePage.tsx` | `MediaCard`, `Card` | None known | Keep | Low | None | Download link | P3 |
| Errors `/errors/:code` — `ErrorPage.tsx` | Hand-built | Check against `ErrorState` | `ErrorState` if equal | Low | Light | CSRF meta read | P3 |
