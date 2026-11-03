# Real React UI — the full plan

**Date:** 2026-11-01
**Status:** **Done** (2026-11-03). Every stage through Stage 11 is complete, and F1–F7 pass. The only open box is F8 in CI: the `tests` workflow does not run on `work/from-play`, so its jobs were run locally and are green. It closes when the branch goes through a pull request into `develop` or `dev`.
**Comes after:** `6-design-system-plan.md` (Phases 0–8 done). This file replaces Phase 9 of that plan and adds the work that plan did not cover.
**Verification:** automated only. No screenshots and no manual walkthroughs. Every step ends with the standard check (section 3.1).

---

## 1. Where you are

The **engine** is React. Routing, data, forms, state, and every screen are React (`resources/js/spa`, 161 `.tsx` files). The **look** is still Filament. The React app dresses itself up as a Filament page so the old CSS keeps working:

- `resources/views/spa.blade.php` renders `<body class="fi-body fi-panel-{panel}">`.
- `shells/shared/FilamentMain.tsx` renders Filament's own wrappers, `div.fi-main-ctn > main.fi-main`.
- `styles/admin.css`, `styles/physio.css`, and `styles/patient.css` `@import` **115 old files** from `public/css/filament/`. That is **about 72,000 lines** of CSS, with **772 `!important`**.
- The shared components render old class names. `Button` renders `tm-btn`, `Card` renders `tm-settings-card`, `Grid` renders `tm-grid`. Their look comes from `form-modal.css` (2,725 lines).
- Pages contain **about 4,200 `className` strings**. About 1,000 are `tm-*`. Most of the rest are names that belong to one page only: `pcd-`, `pp-`, `physio-`, `admin-`, `analytics-`, `appt-`, `notif-`, `cd-`, `pt-`, and others.
- `tokens.css` “locks” input height by overriding everything with `!important`. It fights the old CSS. It does not replace it.

Every page has its own private CSS vocabulary. That is why two screens with the same job look and behave a little differently. **A component set that owns all of the styling fixes it.** Today that is true only for buttons and inputs.

## 2. What “done” means (the ending flag)

You are finished when all of these pass. Each one is a test or a command.

| # | Flag | Checked by |
|---|---|---|
| F1 | `public/css/filament/` does not exist. Only the domain canvases keep CSS (FullCalendar, SurveyJS, pain map, Chart.js), next to their component. | `UiDebtGuardTest` (count = 0) |
| F2 | No React file uses `tm-*`, `fi-*`, `laralcn-*`, or a page-only prefix (`pcd-`, `pp-`, `physio-`, `admin-`, …). | `UiDebtGuardTest` (count = 0) |
| F3 | Pages render only kit components, plus Tailwind layout utilities from the allowlist on plain elements. | `DesignSystemContractGuardTest` (hard failure everywhere) |
| F4 | Patient, Physio, and Admin differ only by `--color-primary` (and Physio's surface tokens for its 3 themes). No color literal outside the token files. | `PortalTokenGuardTest` |
| F5 | No `fi-*` class on any SPA document. Each portal document links only its own stylesheet. `FilamentMain.tsx` is gone. | `SpaDocumentTest` (feature) + `UiDebtGuardTest` |
| F6 | `filament/filament` and Livewire are not installed. `app/Filament`, `app/Livewire`, `config/filament.php`, and `config/livewire.php` are deleted. | `FilamentRemovedGuardTest` + `composer show filament/filament` fails |
| F7 | Every page in section 6 is ticked. | This file |
| F8 | Pest (all suites), `tsc`, `npm run build`, and `npm run budget` are green. | CI |

When F1–F8 all pass, the migration is over.

## 3. The approach (decide once, do not revisit)

1. **Tailwind v4 is the styling engine for components.** It is already installed (`@tailwindcss/vite`). Tokens become a Tailwind `@theme` block, so `bg-primary`, `rounded-control`, and `h-control` exist as utilities.
2. **Components own the look. Pages compose.** A component (in `components/ui`, `components/form`, `components/modal`) writes its own Tailwind classes. A page writes no styling classes, except layout utilities on a plain element.
3. **Page layout allowlist** (the only classes a page may write): `flex`, `flex-col`, `grid`, `grid-cols-*`, `md:grid-cols-*`, `lg:grid-cols-*`, `col-span-*`, `gap-*`, `items-*`, `justify-*`, `flex-wrap`, `min-w-0`, `w-full`, `hidden`, `md:block`, `md:hidden`, `sr-only`. Anything else is a component.
4. **The old CSS goes into a low cascade layer** while you work, so new component styles win and unmigrated pages still render. You delete it one file at a time as pages stop using it.
5. **One page at a time, then delete that page's CSS file.** A page is not done until its old CSS file is deleted.
6. **Domain canvases keep their own CSS.** FullCalendar, SurveyJS (creator and form), the pain map, and Chart.js keep their library CSS. Everything around them uses components.

### 3.1 The standard check

Run this at the end of every step, page, and stage. It is the only verification in this plan.

```bash
npx tsc --noEmit
npm run build
npm run budget
php artisan test --compact tests/Unit/Architecture   # guards: debt counts, contract, tokens
php artisan test --compact                           # full Pest: API, feature, unit
```

A step is done when all five pass. Do not take screenshots or click through the app to verify.

### 3.2 The tests this plan adds

| Test | Where | What it fails on |
|---|---|---|
| `UiDebtGuardTest` | `tests/Unit/Architecture/` | Any debt count goes **up** from the stored number (section 8). At the end, any count above 0. |
| `DesignSystemContractGuardTest` (extend the existing one) | `tests/Unit/Architecture/` | `tm-`, `fi-`, or `laralcn-` inside `components/**`. A page `className` outside the allowlist, per finished portal folder. |
| `PortalTokenGuardTest` | `tests/Unit/Architecture/` | A hex, `rgb()`, or `hsl()` color in `resources/js/spa/**/*.tsx` or in component CSS. `--color-primary` set anywhere other than the token and portal files. |
| `SpaDocumentTest` | `tests/Feature/Ui/` | For each portal (Patient, Physio, Admin), auth, booking, and public: the document returns 200, `<body>` has no `fi-` class, it has `data-portal`, and it links only its own stylesheet and no `public/css/filament` path. |
| `ComponentKitGuardTest` | `tests/Unit/Architecture/` | A component listed in Stage 2 is missing from `components/`, or a component exports a `className` or `style` prop. |
| `FilamentRemovedGuardTest` | `tests/Unit/Architecture/` | Any `App\Filament`, `Filament\`, or `Livewire\` reference in `app/`, `routes/`, `config/`, or `bootstrap/`. |

The existing Pest API and feature tests stay. They prove behavior did not break while the markup changed.

## 4. Stage overview

| Stage | What | Rough size |
|---|---|---|
| 0 ✅ | Debt script and guard tests | ½ day |
| 1 ✅ | Foundation: tokens in Tailwind, cascade layers, remove the `!important` lock | 1 day |
| 2 ✅ | Rebuild the component kit on Tailwind (no `tm-*` inside components) | 4–6 days |
| 3 ✅ | Rebuild the shells and drop `fi-*` from the DOM | 2–3 days |
| 4 | Pilot page: Physio → Patients | 1 day |
| 5 | Patient portal pages | 3–4 days |
| 6 | Physio portal pages | 8–12 days |
| 7 | Admin portal pages | 7–10 days |
| 8 | Auth, booking, public app pages | 2–3 days |
| 9 | Delete the old CSS | 1 day |
| 10 | Remove Filament and Livewire from the backend | 2–3 days |
| 10A ✅ | Icons: sizing back inside the kit, no `fi-*` in `NavIcon` | ½ day |
| 10B | Finish the Physio record pages on the kit (contract guard green) | 3–4 days |
| 10C | Land the working tree in reviewed commits | ½ day |
| 10D | Clean test environment and the last real Pest failures | 1 day |
| 11 | Final: every count at 0, every guard hard | ½ day |

Work in this order. Do not start a portal before the component kit (Stage 2) and the shells (Stage 3) are done. Otherwise you will end up building one-off styles per page again.

---

## 5. Stages in detail

### Stage 0 — Debt script and guard tests ✅

- [x] **0.1** Commit or stash the current uncommitted CSS and doc changes so you start from a clean tree.
- [x] **0.2** Add `scripts/ui-debt.sh`. It prints these counts:
  - lines under `public/css/filament/`
  - `tm-` classes in `resources/js/spa`
  - `fi-` classes in `resources/js/spa` and `resources/views/spa*.blade.php`
  - `laralcn-` classes in `resources/js/spa`
  - page-only prefixes in `resources/js/spa/pages` (`pcd|pp|physio|admin|analytics|appt|notif|cd|pt|si|mh|pac|stg|ba|td|tlb|...`)
  - `@import` lines in `resources/js/spa/styles/*.css` that point at `public/css/filament`
- [x] **0.3** Add `UiDebtGuardTest`. It computes the same counts in PHP and compares them with the numbers stored in the test. It fails if any count goes up. Store today's numbers (section 8).
- [x] **0.4** Add `SpaDocumentTest`, `PortalTokenGuardTest`, and `ComponentKitGuardTest` (section 3.2) in **report mode**: they record today's state and fail only if it gets worse. Each becomes strict at the stage that finishes its area.
- [x] **0.5** Standard check.

### Stage 1 — Foundation ✅

- [x] **1.1** Turn `styles/tokens.css` into a Tailwind v4 `@theme` block: `--color-primary`, `--color-surface`, `--color-border`, `--color-muted`, `--color-success` (`#639922`), `--color-danger`, `--color-warning`, `--radius-control`, `--radius-card`, `--spacing-control` (height), the font sizes, and the shadows. Keep the existing names (`--tl-*`, `--primary`) as aliases until Stage 9.
- [x] **1.2** Create one SPA entry stylesheet, `styles/app.css`, in this layer order:
  ```css
  @layer legacy, theme, base, components, utilities;
  @import 'tailwindcss';
  @import './tokens.css';
  ```
  Each panel stylesheet (`admin.css`, `physio.css`, `patient.css`) imports its old files **into the legacy layer**:
  `@import '../../../../public/css/filament/Physio/Pages/patients.css' layer(legacy);`
  Unlayered CSS beats layered CSS, so this step is what lets the new Tailwind components win over the old files.
- [x] **1.3** Remove the `!important` “lock” rules at the bottom of `tokens.css`. Under layers, an `!important` in `legacy` *beats* the new components, so search the legacy files for `!important` on `height`, `padding`, `border-radius`, `font-size`, and `box-shadow` on controls and delete those declarations. Update `DesignSystemTokenGuardTest` to match.
- [x] **1.4** Each portal sets only `--color-primary`: Patient `#0EA5E9`, Physio `#1A6B9E` (dark `#5BA4E0`), Admin `#3E6AB3`. Physio's colored, white, and dark themes swap surface tokens on `[data-theme]`, nothing else.
- [x] **1.5** Add `data-portal="patient|physio|admin"` and `data-theme` on `<html>` in `spa.blade.php`, next to the old `fi-*` classes. Add the `data-portal` assertion to `SpaDocumentTest`.
- [x] **1.6** Standard check.

### Stage 2 — Rebuild the component kit on Tailwind

Rule for every component: **no `tm-`, `fi-`, `laralcn-`, or page prefix inside it.** It writes Tailwind classes that read the tokens. It accepts only the props in the `6-design-system-plan.md` table plus the new ones below. It does not accept `className` or `style`. Each one is also added to `pages/_dev/ComponentsShowcase.tsx` as living documentation.

**2a. Rewrite the existing components** ✅ (same props, new internals):

- [x] `Button` (drop `tm-btn`). Add `size` (`sm` | `md`) and an `iconOnly` variant for toolbar icons.
- [x] `Input`, `Textarea`, `Select`, `SearchableSelect`, `FlagSearchableSelect`, `Checkbox`, `Switch`, `RadioGroup`, `DatePicker`, `PhoneCountryInput`, `NationalitySelect`, `TimezoneSelect`, `PracticeTimezoneInput`
- [x] `Field`, `Label`, `FormFieldError`, `CharLimitHint`
- [x] `FormModal`, `ConfirmModal`. The 3 special modals (`DevicesRevokeConfirmModal`, `SettingsPasswordConfirmModal`, `SettingsSaveConfirmModal`) become `ConfirmModal`/`FormModal` with content, not separate chrome.
- [x] `Card` (drop `tm-settings-card`), `Table`, `Tabs`, `Badge`, `Alert`, `EmptyState`, `Pagination` (merge `Pagination`, `PaginationFooter`, and `PaginationNumbered` into one component with a `variant`), `Breadcrumb`, `Tooltip`, `InfoTip`, `Popover`, `Icon`
- [x] `Stack`, `Grid`, `Cluster` (drop `tl-stack` and `tm-grid`)
- [x] **Merge `AdminPageHeader` and `PageFrame` into one `PageHeader` + `Page`.** Today Patient and Admin use `AdminPageHeader` and Physio uses none. Every page in every portal uses `<Page>` with `<PageHeader title subtitle actions breadcrumb />`.
- [x] `Toaster` / `toast()` (drop `filament-toast.css`)
- [x] Loading: `Skeleton`, `StatCardSkeleton`, `StatGridSkeleton`, `TableOverlay`, `SectionOverlay`, `UploadProgress`, `HeartbeatLoader` (drop `loading.css`)
- [x] laralcn `Avatar`, `DropdownMenu`, `Separator`, `Collapsible`, `Skeleton` move into `components/ui` and lose the `laralcn-` classes. laralcn `Button` is deleted (use `Button`).

**2b. New components the pages need.** These patterns are built by hand on many pages today. Build each once:

| Component | Replaces (built by hand today on) | Props |
|---|---|---|
| `StatCard` + `StatGrid` | KPI tiles on both dashboards, Analytics, AiUsage, Billing, Storage, IncomeStatement, Subscription | `label`, `value`, `delta`, `tone`, `icon`, `loading` |
| `DataTable` | Every list page (Patients ×2, Therapists, Leads, Billing, Storage, SystemErrors, SystemActivity, ContactSubmissions, CompanyExpenses, …) | `columns` (optional `hideBelow`), `rows`, `loading`, `empty`, `onRowClick`, `pagination`, `rowProps`, `emphasized` |
| `Toolbar` | The search + filter + action row above each table | `search`, `filters`, `actions` |
| `SearchInput` | Search boxes inside toolbars, `PanelPageSearch` | `value`, `placeholder`, `onChange`, `onSubmit` |
| `FilterSelect` / `FilterChips` | Status, period, and type filters | `value`, `options`, `onChange` |
| `PeriodPicker` | The analytics period switch (Admin Analytics, AiUsage, Physio Analysis, IncomeStatement) | `value`, `onChange`, `custom` |
| `DescriptionList` | Key/value blocks on detail pages (PatientDetail, TherapistDetails, PlanDetails, PatientProfile, ExerciseDetails) | `items: {label, value}[]`, `columns` |
| `DetailHeader` | The avatar + name + badges + actions block at the top of detail pages | `avatar`, `title`, `meta`, `badges`, `actions` |
| `ChartCard` | Each chart in a card with title and legend | `title`, `actions`, `children` (the `ChartJs` canvas) |
| `Timeline` | SystemActivity, AppointmentsChain, notification history | `items`, `renderItem` |
| `ListRow` / `List` | Notification rows, inbox rows, document rows | `leading`, `title`, `meta`, `trailing`, `unread`, `onClick` |
| `FileList` + `UploadZone` | CaseDocuments, MedicalHistory, PatientProfile uploads, BlogPostForm cover, Exercise media | `files`, `onUpload`, `accept`, `progress` |
| `PricingCard` | SubscriptionPlans, SubscriptionPlansViewMode, Physio Subscription | `name`, `price`, `features`, `current`, `action` |
| `SegmentedControl` | Small view switches (list/grid, month/week, time slots) | `value`, `options`, `onChange` |
| `Drawer` | Mobile filter panels and side detail panels | `open`, `title`, `onClose`, children |
| `SettingsSection` | The settings layout (title and help beside fields) on Physio Settings, Admin SystemSettings, Patient Profile | `title`, `description`, children |
| `MediaCard` | Exercise cards and therapist cards | `image`, `title`, `meta`, `badges`, `onClick` |

- [x] Build all of 2b.
- [x] Make `ComponentKitGuardTest` strict: every component above exists, and none accepts `className` or `style`.
- [x] Make `DesignSystemContractGuardTest` fail on `tm-`, `fi-`, and `laralcn-` inside `components/**`. `laralcn/Sidebar.tsx` is the one file still allowed: the shell CSS selects those names, and Stage 3 removes them.
- [x] Standard check.

### Stage 3 — Rebuild the shells

- [x] **3.1** One `AppShell` in `shells/shared` with sidebar, top bar, and content area. `PatientShell`, `PhysioShell`, and `AdminShell` only pass their nav items, logo, and extras (Physio: `BriefUsageMeter`, `GlobalPopups`, theme selector).
- [x] **3.2** Rewrite `SidebarNavGroups`, `SidebarBrandHeader`, `SidebarAccountFooter`, `AccountMenu`, `HeaderBreadcrumb`, `NavBadges`, `PanelPageSearch`, and `LogoutForm` on Tailwind and the kit. Fix the 6 raw-control warnings in `6-design-system-violations.md` while you are there.
- [x] **3.3** `PatientMobileNav` and `PhysioMobileNav` become one `MobileNav`. Admin uses it too.
- [x] **3.4** The two `ThemeSelector`s become one component that sets `data-theme`.
- [x] **3.5** Delete `FilamentMain.tsx`. Content width is a prop on `AppShell` (`wide` for Physio, `default` for Patient and Admin).
- [x] **3.6** Move the `fi-body fi-panel-*` classes from `<body>` in `spa.blade.php`, `spa-auth.blade.php`, `spa-booking.blade.php`, and `spa-public.blade.php` onto an inner wrapper, so unmigrated pages still match their legacy selectors. Stage 9 removes the wrapper.
- [x] **3.7** Delete the old shell CSS once nothing uses it: `Patient/laralcn-sidebar.css` (673), `Physio/laralcn-sidebar.css` (1,315), `Admin/laralcn-sidebar.css` (298), `shared/laralcn-sidebar-account.css`, `shared/dashboard-brand-logo.css`, `shared/breadcrumb.css`, `shared/panel-page-search.css`, `shared/scrollbar.css`, `Patient/patient-panel.css`, `Physio/physio-panel.css`, `Admin/admin-panel.css`, `resources/css/laralcn-*.css`.
- [x] **3.8** Make the `shells/**` part of `DesignSystemContractGuardTest` strict. `SpaDocumentTest`: `<body>` has no `fi-` class.
- [x] Standard check.

### Stage 4 — Pilot page: Physio → Patients

This page proves the method before you repeat it. Write down anything that was missing from the kit.

- [x] Rebuild `pages/physio/Patients.tsx` with only: `Page`, `PageHeader`, `Toolbar` (`SearchInput`, `FilterSelect`), `DataTable` (with `Avatar` and `Badge` in cells), `Pagination`, `EmptyState`, `FormModal` for “add patient”, and `Field`/`Input`/`PhoneCountryInput`/`NationalitySelect`.
- [x] No `physio-*`, `tm-*`, or `patients-*` classes remain in the file.
- [x] Delete `public/css/filament/Physio/Pages/patients.css` (2,087 lines) and its `@import`.
- [x] The Physio patients API tests (`tests/Feature/Api/...`) still pass. If the add-patient flow has no API test, add one now.
- [x] If you needed something not in the kit, **add it to the kit**, not to the page, and to the Stage 2 list.
- [x] Standard check. Lower the stored counts in `UiDebtGuardTest`.

### Stages 5–8 — Pages

Section 6 lists every page. Work through them in the order shown. For **each page**, the steps are the same:

1. Read the page file and its old CSS file.
2. Replace the page frame with `Page` + `PageHeader`.
3. Replace each hand-built block with its kit component (the “Build with” column).
4. Remove every `className` that is not on the layout allowlist.
5. Remove the `@import` of the page's old CSS file and delete the file. If another page still uses some of its classes, leave the file and delete it when that page is done.
6. Make sure the page's API endpoints have Pest coverage for what the page does (list, create, update, delete). Add any missing test before you change the page.
7. Standard check. Lower the stored counts in `UiDebtGuardTest`.
8. Tick the page in section 6 and commit (one page per commit).

After the last page in a portal, make `DesignSystemContractGuardTest` strict for that portal's folder (allowlist only, no page prefixes).

### Stage 9 — Delete the old CSS

- [x] Delete the shared legacy files once no page uses them: `form-modal.css` (2,725), `Physio/physio-pcd-components.css` (2,688, also used by Admin), `shared/notifications.css` (2,164), `loading.css`, `modal-overlay.css`, `page-loader.css`, `shared/pagination-footer.css`, `shared/empty-state.css`, `shared/nationality-select.css`, `shared/animated-cover.css`, `shared/exercises-library.css`, `shared/filament-toast.css`, `shared/manrope.css` (move the font to `app.css`).
- [x] Delete `styles/base/filament-app.css`, `filament-root.css`, and `filament-colors-*.css`, plus `resources/css/filament-panel.css` and `theralink-theme.css`, and remove their Vite inputs.
- [x] Collapse `styles/admin.css`, `physio.css`, and `patient.css` to the `--color-primary` and theme tokens, or merge them into `app.css` with `[data-portal]` selectors.
- [x] Remove the `--tl-*` and old brand variable aliases from `tokens.css`.
- [x] Remove the `legacy` layer and the inner `.fi-panel-*` wrapper from Stage 3.6.
- [x] Move the canvas CSS next to its component: `appointments-fullcalendar.css` → `components/calendar/`, the canvas part of `surveyjs-physio.css` → `components/survey/`, the canvas part of `painMap.css` → the pain map component.
- [x] Move the marketing and blog CSS (`public/home.css`, `about.css`, `blog.css`, `contact.css`, `policies.css`, `waiting-list.css`) to `public/css/site/` and update their Blade links. Those pages stay Blade.
- [x] `rm -r public/css/filament`.
- [x] Make `UiDebtGuardTest`, `PortalTokenGuardTest`, and `SpaDocumentTest` strict (counts must be 0).
- [x] Standard check.

### Stage 10 — Remove Filament and Livewire from the backend

Done against the tree after `a1032d92` (packages/apps already gone). Residuals finished in follow-up commits: `Core/Filament` → `Core/Spa`, Livewire lockout/tmp scrub, branded helper renames, Pest cleanup, `FilamentRemovedGuardTest`, stale `vendor/filament`+`vendor/livewire` wipe.

- [x] **10.1** Shared Filament code moved; APIs use Domains + `app/Core/Spa/*` (`SpaShellBuilder`, `HeroiconSvg`, `TheraLinkUiAvatarsProvider`).
- [x] **10.2** Badge/theme/export Livewire APIs are plain JSON controllers; subscription guard no longer allowlists `livewire/*`; Livewire tmp cleanup job removed.
- [x] **10.3** Panel routes live in [`routes/panels.php`](../../../routes/panels.php) (not `web.php`); `PanelRedirectToLogin` + role middleware. Export Pest routes still use legacy `filament.*` **route names**.
- [x] **10.4** `app/Filament`, `app/Livewire`, Filament providers/configs/views deleted.
- [x] **10.5** `composer.json` no longer requires `filament/filament` or `livewire/livewire`; wipe stale vendor trees (`composer show filament/filament` fails).
- [x] **10.6** Filament/Livewire Pest imports stripped; patient export tests moved to `tests/Feature/Exports/`.
- [x] **10.7** `FilamentRemovedGuardTest` (section 3.2 / F6).
- [x] **10.8** `Dockerfile.prod` Filament vendor checks removed; nginx uses Laravel `try_files` → `index.php` (see `4-docker-build-deploy.md`).
- [x] Standard check (Architecture + Exports + F6; full Pest / tsc / build as in Stage 10 finish).

### Stages 10A–10D — Fix what the Stage 11 check found (2026-11-03)

The first Stage 11 run stopped. The Architecture suite had 6 red tests and full Pest had 239 red tests. The lists below separate the real problems from noise. Stages 10A–10D fix the real ones. Stage 11 starts only after all four are done.

**Not problems (no stage needed):**

- Most full-Pest failures (`QueryException` "column/relation does not exist", `relation "migrations" does not exist`, `DeadlockException`, `UniqueConstraintViolationException`) came from two test runs re-migrating the same Postgres test database at the same time. The same classes pass when run alone (for example 120/120 in `Domains/Patients` + `ReturningPatientMatcherTest`).
- `vendor/safi/laralcn-ui/.../laralcn-ui.php` "failed to open stream" happened while Composer was rewriting the vendor tree in the middle of a run. The package manifest is clean now.
- `Route [physio.api.exercises] / [admin.api.exercises] not defined`: the tests already use `api.physio.exercises.index` / `api.admin.exercises.index`.
- The `SpaDocumentTest` database error was transient. The test passes.
- The `design system warning list matches` failure is a symptom of the raw-button problem (10B). Regenerate `6-design-system-violations.md` with `UPDATE_DESIGN_SYSTEM_REPORT=1` after 10B.
- `vite build` `EACCES` on `public/build/assets`: that folder is root-owned locally. A build to a temp directory succeeds and CI is not affected. Fix locally with `chown -R $(id -u):$(id -g) public/build`.

#### Stage 10A — Icons: sizing inside the kit ✅

The icon move (kit `Icon` / `iconPaths.ts` / `RawSvg.tsx` replaced by `components/icons/`) made pages size Heroicons themselves. There are 66 `className="size-* shrink-0"` uses in pages, which breaks the "pages compose, components own the look" rule.

- [x] Pages render icons through `Icon` (`icon`, `size: 'sm' | 'md' | 'lg'`), `UiIcon` (`name`, `size`), or `PhysioIcon`, or pass a bare Heroicon to a kit slot that sizes it (`EmptyState icon`). No `className`, `width`, `height`, or `style` on a Heroicon inside `pages/**`.
- [x] Admin: `BroadcastModal`, `ExerciseDetails`, `Exercises`, `Patients`, `PlanDetails`, `SubscriptionPlans`, `Templates`, `TherapistDetails`, `Therapists`. Physio: every `size-*` hit in the 10B files. Also the `width={…} height={…}` icons on Admin `Admins`, `Analytics`, `Billing`, `CaseBriefLimits`, `CompanyExpenses`, `ContactSubmissions`, `Dashboard`, `Leads`, `Storage`, `SubscriptionPlansViewMode`, `SystemSettings`, Physio `settings/fields`, and the three `size-*` icons on shared `NotificationsPage` (16 px → `sm`, 18 and 20 px → `md`).
- [x] `shells/shared/NavIcon.tsx`: no `fi-*`, and no `className` from callers. It takes `size` and renders the kit `Icon` (`md` by default, `sm` in the sidebar). The shell Heroicons that were only sized (`PhysioShell`, `PanelPageSearch` clear, `SidebarAccountFooter`, `MobileNav`) use `Icon` too.
- [x] New guard in `DesignSystemContractGuardTest`: `pages size icons through the kit, not on the Heroicon`.
- [x] Green: `admin pages only use layout allowlist classNames`, `shells do not use …`, `UiDebtGuardTest` (all counts 0), the architecture suite (58), `tsc`, build, and budget.

#### Stage 10B — Finish the Physio record pages on the kit

These pages were ticked in section 6 but still write their own styling (non-allowlist `className` counts on 2026-11-03):

| Page | Non-allowlist classes | Raw controls |
|---|---|---|
| `physio/patients/AppointmentsChainPage.tsx` | 118 | `<button>` L318 |
| `physio/patients/CaseDetailPage.tsx` | 95 | `<button>` L323, L456 |
| `physio/patients/PatientProfilePage.tsx` | 81 | `<button>` L665 |
| `physio/Templates.tsx` | 45 | — |
| `physio/patients/SubjectiveInfoPage.tsx` | 21 | — |
| `physio/patients/CaseDocumentsPage.tsx` | 10 | — |
| `physio/patients/PatientRecordNav.tsx` | 3 | — |
| `physio/Subscription.tsx` | 2 | — |

The most common classes are `text-control` (49), `size-*` (44, handled in 10A), `text-muted` (34), `text-foreground` (29), `border` / `border-border` (26), `rounded-control` (12), `font-medium` (12), `text-label`, `px-*` / `py-*`, `hover:bg-*`, and `bg-surface`. Each one is a missing kit piece:

- [x] Text with a role → `components/ui/Text` (`tone`, `size`, `weight`, `truncate`) instead of `text-control text-muted` etc. on a `<p>`/`<span>`.
- [x] Bordered clickable tiles (pain-map thumb button, template cards, chain items) → `MediaCard` (`onClick`) or `List` rows. If neither fits, add one kit `Tile` component (listed in `ComponentKitGuardTest`) instead of per-page markup. The 4 raw `<button>`s become `Button` or that tile.
- [x] Pill and status chips → `Badge`.
- [x] Timeline markup in AppointmentsChain → `Timeline` `renderItem`.
- [x] One page per commit, in this order: AppointmentsChain, CaseDetail, PatientProfile, Templates, SubjectiveInfo, CaseDocuments, PatientRecordNav, Subscription. Re-tick its section 6 row when its classes leave the guard output.
- [x] Green: `physio pages and shells contain no raw controls`, `physio pages only use layout allowlist classNames`. Then regenerate `6-design-system-violations.md` so the warning-list test is green.

**10B result (2026-11-03):** all 8 pages are on the kit, and the visit list in AppointmentsChain renders through `Timeline`. `DesignSystemContractGuardTest` 15/15, Architecture 57/57, `tests/Feature/Api` + `tests/Feature/Ui` 237/237, `tsc`, `npm run build`, and `npm run budget` are green (`main` about 1,522 KB after Chart.js moved out of the main bundle in `09273e10`).

#### Stage 10C — Land the working tree ✅

On 2026-11-03 there were about 91 uncommitted changes, including the staged deletions of `components/ui/Icon.tsx`, `components/ui/iconPaths.ts`, and `shells/shared/RawSvg.tsx`, the new `components/icons/`, `shells/shared/NavIcon.tsx`, and `components/pain-map/PainMapImage.tsx`.

- [ ] One agent at a time owns the tree. No parallel agent edits during 10C. (Not held; see the result below.)
- [x] Commit in slices, one concern each: icons kit + `NavIcon`; pain-map component + strict `ComponentKitGuardTest` (escape list empty; `BrandMark` / `LogoLoader` / `SurveyForm` lost their `className` prop); backend middleware and booking repository changes; each 10B page; test env changes (`phpunit.xml`, `phpunit.concurrency.xml`, `tests/Pest.php`: `TURNSTILE_ENABLED=true`, rate-limit envs).
- [x] `git status` is clean before Stage 10D.

**10C result (2026-11-03):** the tree is clean. Where each slice landed:

| Slice | Commits |
|---|---|
| Icons kit + `NavIcon` | `20e504e9`, `172be386`, `de3512b1` (last page and shell icons, plus the `pages size icons through the kit` guard) |
| Pain map + strict `ComponentKitGuardTest` | `f50b0b5f`, `20e504e9` |
| Backend middleware and booking repositories | `73726929`, `7ee42994` |
| 10B pages | `825a373f`, `6006f301`, `5fa58c46`, `32bf3f5b`, `3eac47d3`, `4fa6fb70` |
| Test env (`phpunit.xml`, `phpunit.concurrency.xml`, `tests/Pest.php`) | `7ee42994`, together with the removal of the old JSON routes. It was not split out. History was left as it is because other sessions were committing at the same time. |

Several agent sessions committed in parallel during 10C, so the one-owner rule did not hold. Two stale stashes from 2026-11-02 (`wip-appointments`, `wip-physio-parallel`) were superseded by later page rewrites. They are kept until someone confirms they can be dropped.

#### Stage 10D — Clean test environment and the last real Pest failures

- [x] Each agent or CI job uses its own test database (`DB_DATABASE=therapist_testing_<name>`, as `therapist_testing_iso` already does). Never two `php artisan test` runs on one database.
- [x] Run full Pest once, alone, on a freshly migrated database. Only the failures from that run count.
- [x] Known real failure: `PatientActivationLinkTest` (5 tests, red when run alone). Fix it.
- [x] Re-check the older list from the Stage 9 and 10 runs (`TurnstileEnforcementTest`, `LoginLockoutTest`, `OutboundMessageLoggingTest`, `AppointmentClockEngineTest`, `PhysioExportQueueTest`, `ExerciseProgramPdfTest`, `ApplySecurityHeadersTest`, `CdnResourceIntegrityTest`, `AutoGraceLifecycleTest`, `AdminCompanyExpensesAndAnalyticsTest`, `TherapistSubscription*`). Fix each one that is still red in the clean run.
- [ ] Green: full Pest with 0 failures locally, then the `tests` workflow (Pint + Unit + Feature with `tsc` / `build` / `budget`) green in CI.

**10D result (2026-11-03):**

- **Own database per run.** Both guards (`tests/Support/assert-test-database.php`, `tests/TestCase.php`) accept `therapist_testing_<name>` and ParaTest clones, and a local run creates its database on first use (`d20e8dd6`). Run with `docker compose exec -T -e PEST_DB_DATABASE=therapist_testing_<name> app php -d memory_limit=2G artisan test --compact`. The default 512 MB runs out in a single process.
- **First clean run** (`therapist_testing_agent10d`): 4,974 passed, 2 failed, 2 skipped. Both failures were `BlogArabicToggleTest`: `symfony/yaml` came in through a package that `ff566d79` dropped. `c7cfd767` requires it directly.
- **`PatientActivationLinkTest`**: 13/13 when run alone. It was fixed by `3db205cf`, which asserts the SPA activation state.
- **Older list**: every class on it passed in the clean run.
- **Pint**: `pint --test` (the first CI job) had 52 style issues left by the dead-code sweep. `89237e6b` fixes them, formatting only.
- **Final run** on a fresh database (`therapist_testing_agent10dfinal`): **4,976 passed, 0 failed, 2 skipped** (522 s). The skips are the library-image tests that need assets that are not on this machine. `tsc`, `npm run build`, `npm run budget`, and the Architecture suite (58) are green.
- **CI**: `tests.yml` runs only on pushes to `develop` / `dev` / `main` and on pull requests into `develop` / `dev`, so a push to `work/from-play` does not trigger it. Work stays on this branch with no PR for now, so every job in the workflow was run locally instead: `pint --test`, full Pest, `tsc`, build, and budget. The CI box stays open until the branch goes through the workflow.

### Stage 11 — Final

**Starts after Stages 10A–10D.** Already done in the first Stage 11 run: the page-prefix regression on Physio case detail is fixed (pain map in `components/pain-map/PainMapImage.tsx`, ids renamed), and `ComponentKitGuardTest` is strict with an empty escape list.

- [x] `scripts/ui-debt.sh` prints 0 for every count.
- [x] Every test in section 3.2 is strict, with no report-mode exceptions left.
- [x] Every row in section 6 is ticked.
- [ ] Standard check passes in CI. (Green locally; CI needs a pull request into `develop` or `dev`.)
- [x] Mark this file **Done**. Mark `5-phase-7-checklist.md` and `6-design-system-plan.md` Phase 9 done, pointing here.

**Stage 11 result (2026-11-03):**

- **Strict guards.** The report-mode constants and ceiling tables are gone from `UiDebtGuardTest`, `PortalTokenGuardTest`, `ComponentKitGuardTest`, and `SpaDocumentTest`. Each one now asserts 0.
- **`DesignSystemContractGuardTest`, hard failure everywhere (F3).** The per-portal tests became three that cover all of `pages/**`, including `pages/shared`, which no test covered before: layout allowlist only, no `tm-`/`fi-`/`laralcn-`/page-only prefix, and no raw control or `className` on a kit component in pages and shells. The prefix check skips URLs (`/physio-dashboard/…`), so the `physio-dashboard` and `admin-dashboard` exemptions are gone. The warning-list comparison is replaced by an empty-list assertion, and `6-design-system-violations.md` is deleted. A probe file in `pages/shared` with a raw `<button>`, `text-muted`, and `notif-row` failed all three tests.
- **Canvas exemption (F4).** `PortalTokenGuardTest` exempts only FullCalendar, SurveyJS, and the pain map. `components/loading/page-loader.css` reads `--color-surface` and `--color-primary` instead of its 4 hex fallbacks. The pre-CSS first paint is still the inline `spa/partials/css-gate-critical` Blade partial.
- **F1, F5, F6.** `public/css/filament` and `FilamentMain.tsx` are gone. `composer show filament/filament` and `composer show livewire/livewire` both fail.
- **Standard check, local:** `pint --test`, `tsc`, `npm run build`, `npm run budget`, Architecture + `tests/Feature/Ui` (52), and full Pest on `therapist_testing_stage11`: **4,966 passed, 0 failed, 2 skipped**. The 2 skips are the library-image tests from 10D.

---

## 6. Every page and what to do on it

Columns: **Page** (file under `resources/js/spa/pages/`), **Size** (lines / `className` count / `tm-` count), **Old CSS to delete** (under `public/css/filament/`), **Build with** (kit components from Stage 2), **Notes**.

Every page also gets `Page` + `PageHeader` (or `DetailHeader` on detail pages), so those are not repeated.

### 6.1 Patient portal (Stage 5). Do these first: they are the smallest.

| ✓ | Page | Size | Old CSS to delete | Build with | Notes |
|---|---|---|---|---|---|
| [x] | `patient/HomePage.tsx` | 318 / 39 / 0 | `Patient/treatment-experience.css` (236) | `StatGrid`, `Card`, `List`/`ListRow`, `EmptyState`, `Badge` | `pt-*` 38. Uses `AdminPageHeader` today; switch to `PageHeader`. |
| [x] | `patient/ProfilePage.tsx` | 656 / 70 / 3 | `Patient/Pages/profile.css` (493) | `SettingsSection`, `Field`/`Input`/`PhoneCountryInput`/`NationalitySelect`, `Avatar`, `Tabs`, `FormModal`, `ConfirmModal` | Largest Patient page (`pt-*` 67). |
| [x] | `patient/TherapistDetailPage.tsx` | 193 / 23 / 0 | `Patient/Pages/therapist-detail.css` (111) | `DetailHeader`, `DescriptionList`, `Card`, `Button` | `td-*`. |
| [x] | `patient/CaseDetailPage.tsx` | 762 / 70 / 1 | `Patient/Pages/case-detail.css` (587), `Patient/Pages/reports.css` (650) | `Tabs`, `Card`, `ChartCard`, `DataTable`, `Timeline`, `Badge`, `FormModal` | `cd-*` 57. The chart canvas stays Chart.js. |
| [x] | `patient/BookAppointmentPage.tsx` | 382 / 27 / 0 | `Patient/Pages/book-appointment.css` (1) | `Card`, `Field`, `Select`, `DatePicker`, `SegmentedControl` (time slots), `Button` | `ba-*`. |
| [x] | `shared/NotificationsPage.tsx` | 582 / 73 / 8 | `shared/notifications.css` (2,164), once Admin `BroadcastModal` is also done | `Tabs`, `Toolbar`, `List`/`ListRow`, `Pagination`, `EmptyState`, `ConfirmModal` | Shared by all three portals. Doing it here fixes all three. `notif-*` 63. |
| [x] | Patient dark mode | | `Patient/Pages/dark-overrides.css` (138) | tokens only | Delete when every Patient page above is done. Dark becomes a token swap. |
| [x] | Patient shell | | `Patient/patient-panel.css` (319), `Patient/laralcn-sidebar.css` (673) | `AppShell`, `MobileNav`, `ThemeSelector` | Done in Stage 3. |

**Patient done when:** `styles/patient.css` has no `public/css/filament/Patient/*` import, the `pt-`, `cd-`, `td-`, and `ba-` counts are 0, and the guard is strict for `pages/patient/**`.

### 6.2 Physio portal (Stage 6). The biggest. Do it in this order.

| ✓ | Page | Size | Old CSS to delete | Build with | Notes |
|---|---|---|---|---|---|
| [x] | `physio/Patients.tsx` | 560 / 115 / 44 | `Physio/Pages/patients.css` (2,087) | (pilot) | Done in Stage 4. |
| [x] | `physio/DashboardPage.tsx` | 251 / 96 / 0 | `Physio/Pages/dashboard.css` (582), `Physio/daily-briefing.css` (436) | `StatGrid`, `Card`, `List`/`ListRow`, `Avatar`, `EmptyState` | `physio-*` 106. The daily briefing becomes a `Card` with a `List`. |
| [x] | `physio/AppointmentsPage.tsx` | 592 / 85 / 30 | `Physio/Pages/appointments.css` (1,286), `Physio/Pages/booking-requests.css` (84) | `Toolbar`, `SegmentedControl` (calendar/list), `DataTable`, `FormModal`, `ConfirmModal`, `Badge` | **Keep** `appointments-fullcalendar.css` (799) as canvas CSS; move it next to `components/calendar/Calendar.tsx`. `appt-*` 41. |
| [x] | `physio/AnalysisPage.tsx` | 498 / 138 / 0 | `Physio/Pages/analytics.css` (1,280) | `PeriodPicker`, `StatGrid`, `ChartCard`, `DataTable`, `Avatar` | `analytics-*` 160. Mostly cards and charts. |
| [x] | `physio/IncomeStatementPage.tsx` | 327 / 63 / 0 | `Physio/Pages/income-statement.css` (1,181) | `PeriodPicker`, `StatGrid`, `ChartCard`, `DataTable` | |
| [x] | `physio/Exercises.tsx` | 294 / 73 / 0 | `Physio/Pages/exercises.css` (1,647), shared with ExerciseForm and ExerciseDetails | `Toolbar`, `FilterChips`, `MediaCard` grid, `DataTable` (list view), `SegmentedControl`, `EmptyState` | `exercise-*`/`exercises-*` 64. |
| [x] | `physio/ExerciseForm.tsx` | 135 / 31 / 34 | (with Exercises) | `FormModal`, `Field`, `Input`, `Textarea`, `Select`, `UploadZone` | `tm-*` 34. |
| [x] | `physio/ExerciseDetails.tsx` | 297 / 108 / 7 | `Physio/Pages/exercise-details.css` (1,018) | `DetailHeader`, `DescriptionList`, `Card`, `Tabs`, `FileList`, `ConfirmModal` | `pcd-*` 17. |
| [x] | `physio/Templates.tsx` | 260 / 38 / 2 | `Physio/Pages/templates.css` (2,657, minus any SurveyJS canvas rules) | `Toolbar`, `MediaCard` or `DataTable`, `FormModal`, `ConfirmModal`, `EmptyState` | `pcd-*` 22, `template-*` 21. |
| [x] | `physio/TemplateEditorPage.tsx` | 189 / 17 / 3 | Non-canvas part of `Physio/Pages/surveyjs-physio.css` (2,189) | `PageHeader` with `actions` (save, preview), `Card` around the canvas | **Keep** the SurveyJS creator canvas CSS; move it to `components/survey/`. |
| [x] | `physio/Settings.tsx` | 1,057 / 248 / 167 | `Physio/Pages/settings.css` (2,504), `Physio/Pages/booking-settings.css` (1,163) | `Tabs`, `SettingsSection`, every form control, `Switch`, `DataTable` (devices, working hours), `UploadZone` (logo), the 3 settings modals as `ConfirmModal`/`FormModal` | **Biggest page in the app.** First split it into one file per tab (`settings/Profile.tsx`, `settings/Booking.tsx`, `settings/Security.tsx`, …), then restyle. `tm-*` 167. |
| [x] | `physio/Subscription.tsx` | 524 / 172 / 10 | `Physio/Pages/subscription.css` (793) | `PricingCard`, `StatGrid` (usage), `DataTable` (invoices), `Pagination`, `ConfirmModal` | `physio-*` 129, `plans-*` 35. |
| [x] | `physio/patients/PatientProfilePage.tsx` | 752 / 141 / 46 | `Physio/Patient/patientDetails.css` (2,564) | `DetailHeader`, `Tabs`, `DescriptionList`, `DataTable`, `FileList`/`UploadZone`, `FormModal`, `Pagination` | `pp-*` 70, `cl-*` 12. |
| [x] | `physio/patients/SubjectiveInfoPage.tsx` | 551 / 85 / 5 | `Physio/Patient/patientSubjectiveInfo.css` (493) | `Card`, `Field`, `Textarea`, `RadioGroup`, `Checkbox`, `FormModal` | `si-*` 34, `pp-*` 39. |
| [x] | `physio/patients/MedicalHistoryPage.tsx` | 580 / 60 / 0 | `Physio/Patient/patientMedicalHistory.css` (307) | `Tabs`, `Card`, `DataTable`, `FileList`/`UploadZone`, `Field` | `mh-*` 35. |
| [x] | `physio/patients/CaseDetailPage.tsx` | 500 / 72 / 12 | `Physio/Patient/patientCaseDetail.css` (3,298), `Physio/Patient/patientCase.css` (416), `Physio/Patient/case-agent-brief.css` (544), `Physio/Patient/mobile-flow.css` (396), non-canvas part of `Physio/Patient/painMap.css` (237) | `DetailHeader`, `Tabs`, `Card`, `ChartCard`, `Timeline`, `FileList`/`UploadZone`, `FormModal` | **Largest CSS file in the app.** `pcd-*` 65. The pain map canvas keeps its own CSS. |
| [x] | `physio/patients/CaseDocumentsPage.tsx` | 295 / 62 / 0 | Its part of `Physio/physio-pcd-components.css` | `Tabs`, `FileList`, `UploadZone`, `DataTable` | `pcd-*` 87. |
| [x] | `physio/patients/AppointmentsChainPage.tsx` | 579 / 125 / 50 | `Physio/Patient/patientAppointmentsChain.css` (683) | `Timeline`, `Card`, `Badge`, `FormModal`, `Avatar` | `pac-*` 48, `leg-*` 20. |
| [x] | `physio/patients/PatientSessionPage.tsx` | 27 / 0 / 0 | `Physio/Patient/patientSessionDetail.css` (772): grep for its classes; delete if unused | — | Only redirects (returns `null`). Nothing to restyle. |
| [x] | `physio/patients/PatientCasesPage.tsx` | 26 / 1 / 0 | — | `EmptyState` or the loader | Only redirects. Replace its `si-title` paragraph. |
| [x] | Assigned templates and template fill-out (inside case and patient pages) | | `Physio/Patient/assigned-templates.css` (812), `Physio/Patient/template-fillout.css` (1,085) | `Card`, `List`, `Button`, SurveyJS form canvas | Grep for the `assigned-` and `template-fillout` classes and convert them with the page that hosts them. |
| [x] | Physio shell, `GlobalPopups`, `BriefUsageMeter`, `PhysioMobileNav`, `ThemeSelector` | | `Physio/physio-panel.css` (634), `Physio/laralcn-sidebar.css` (1,315), `Physio/theme-tokens.css` (208, becomes tokens) | `AppShell`, `MobileNav`, `FormModal`, `Alert` | Done in Stage 3. `GlobalPopups` (`physio-*` 54) becomes `FormModal`/`Alert`. |

**Physio done when:** `styles/physio.css` has no `Physio/*` import other than the canvas files that moved into components, the `physio-`, `pp-`, `pcd-`, `appt-`, `analytics-`, `si-`, `mh-`, `pac-`, and `stg-` counts are 0, and the guard is strict for `pages/physio/**` and `shells/physio/**`.

### 6.3 Admin portal (Stage 7)

Most Admin pages are “table + toolbar + modal”. Once `DataTable`, `Toolbar`, and `FormModal` exist, these go fast. Do the list pages first, then the detail pages.

| ✓ | Page | Size | Old CSS to delete | Build with | Notes |
|---|---|---|---|---|---|
| [x] | `admin/Seeds.tsx` | 82 / 8 / 2 | `Admin/Pages/seeds.css` (42) | `Card`, `Button`, `ConfirmModal` | Smallest. Good warm-up. |
| [x] | `admin/Dashboard.tsx` | 446 / 73 / 0 | `Admin/Pages/admin-dashboard.css` (686) | `StatGrid`, `ChartCard`, `DataTable`, `EmptyState` | `admin-*` 67. |
| [x] | `admin/Analytics.tsx` | 819 / 202 / 0 | `Admin/Pages/admin-analytics.css` (194), plus the `admin-*` rules it uses from `admin-dashboard.css` | `PeriodPicker`, `StatGrid`, `ChartCard`, `DataTable`, `Tabs` | `admin-*` 180. **No page header today** (only `PageFrame`); add `PageHeader`. |
| [x] | `admin/Therapists.tsx` | 327 / 52 / 2 | `Admin/Pages/therapists.css` (1,504) | `Toolbar`, `DataTable`, `Avatar`, `Badge`, `Pagination`, `EmptyState` | |
| [x] | `admin/TherapistCreateModal.tsx` | 228 / 9 / 9 | — | `FormModal`, `Field`, `Grid` | |
| [x] | `admin/TherapistDetails.tsx` | 672 / 119 / 35 | `Admin/Pages/therapist-details.css` (1,803) | `DetailHeader`, `Tabs`, `DescriptionList`, `StatGrid`, `DataTable`, `FormModal`, `ConfirmModal` | `therapist-*` 73. |
| [x] | `admin/Patients.tsx` | 347 / 73 / 14 | `Admin/Pages/patients.css` (1,419) | `Toolbar`, `DataTable`, `Avatar`, `Pagination`, `FormModal` | |
| [x] | `admin/PatientDetail.tsx` | 245 / 37 / 7 | `Admin/Pages/patient-detail.css` (1,174) | `DetailHeader`, `DescriptionList`, `Card`, `ConfirmModal` | |
| [x] | `admin/Admins.tsx` | 559 / 59 / 44 | `Admin/Pages/admins.css` (189) | `Toolbar`, `DataTable`, `Avatar`, `Tabs`, `FormModal`, `ConfirmModal` | `tm-*` 44. |
| [x] | `admin/Leads.tsx` | 447 / 102 / 68 | `Admin/Pages/leads.css` (361) | `Toolbar`, `FilterSelect`, `DataTable`, `Badge`, `Pagination`, `FormModal` | `tm-*` 68. |
| [x] | `admin/ContactSubmissions.tsx` | 524 / 63 / 3 | `Admin/Pages/contact-submissions.css` (609) | `Toolbar`, `DataTable` or `List`, `Drawer` (read message), `Badge`, `Pagination` | |
| [x] | `admin/BroadcastModal.tsx` | 389 / 47 / 39 | (part of `shared/notifications.css`) | `FormModal`, `Field`, `SearchableSelect`, `RadioGroup` | |
| [x] | `admin/Billing.tsx` | 231 / 58 / 5 | `Admin/Pages/billing.css` (722) | `StatGrid`, `Toolbar`, `DataTable`, `Badge`, `Pagination` | |
| [x] | `admin/WhishPay.tsx` | 188 / 27 / 0 | `Admin/Pages/whish-pay.css` (183) | `Card`, `DescriptionList`, `DataTable` | |
| [x] | `admin/SubscriptionPlans.tsx` | 250 / 77 / 17 | `Admin/Pages/subscription-plans.css` (1,162) | `PricingCard`, `FormModal`, `ConfirmModal` | `pcd-*` 20. |
| [x] | `admin/SubscriptionPlansViewMode.tsx` | 104 / 39 / 0 | `Admin/Pages/subscription-plans-view-mode.css` (330) | `PricingCard`, `Tabs` | Same cards as above. |
| [x] | `admin/PlanDetails.tsx` | 364 / 93 / 28 | `Admin/Pages/plan-details.css` (735) | `DetailHeader`, `DescriptionList`, `DataTable`, `FormModal` | `plan-*` 63. |
| [x] | `admin/AiUsage.tsx` | 365 / 43 / 0 | `Admin/Pages/ai-usage.css` (348) | `PeriodPicker`, `StatGrid`, `ChartCard`, `DataTable` | |
| [x] | `admin/CaseBriefLimits.tsx` | 287 / 49 / 27 | `Admin/Pages/ai-brief-limits.css` (201) | `Toolbar`, `DataTable`, `FormModal` | |
| [x] | `admin/CompanyExpenses.tsx` | 455 / 84 / 39 | `Admin/Pages/company-expenses.css` (292) | `StatGrid`, `Toolbar`, `DataTable`, `FormModal`, `ConfirmModal` | |
| [x] | `admin/Storage.tsx` | 313 / 75 / 14 | `Admin/Pages/storage.css` (542) | `StatGrid`, `Toolbar`, `DataTable`, `Avatar` | `strg-*`. |
| [x] | `admin/SystemActivity.tsx` | 704 / 80 / 3 | `Admin/Pages/system-activity.css` (923) | `Toolbar`, `FilterSelect`, `DatePicker`, `Timeline` or `DataTable`, `Drawer` (detail) | `system-*` 78. |
| [x] | `admin/SystemErrors.tsx` | 303 / 44 / 3 | `Admin/Pages/system-errors.css` (208) | `Toolbar`, `DataTable`, `Drawer` (stack trace), `Badge`, `Pagination` | |
| [x] | `admin/SystemSettings.tsx` | 408 / 66 / 67 | (uses `form-modal.css`) | `Tabs`, `SettingsSection`, form controls, `UploadZone` | `tm-*` 67. |
| [x] | `admin/Exercises.tsx` | 240 / 44 / 2 | `Admin/Pages/exercises.css` (1,298), `shared/exercises-library.css` (45) | `Toolbar`, `MediaCard` grid, `FilterChips`, `EmptyState` | Same components as Physio Exercises. |
| [x] | `admin/ExerciseForm.tsx` | 154 / 40 / 38 | (with Exercises) | `FormModal`, `Field`, `UploadZone` | |
| [x] | `admin/ExerciseDetails.tsx` | 275 / 62 / 8 | `Admin/Pages/admin-exercise-details.css` (549) | Same as Physio ExerciseDetails | |
| [x] | `admin/ExerciseLibraryImport.tsx` | 156 / 44 / 45 | — | `Card`, `UploadZone`, `DataTable` (preview), `Alert` | `tm-*` 45. |
| [x] | `admin/Templates.tsx` | 164 / 33 / 22 | `Admin/Pages/templates.css` (500) | `MediaCard` or `DataTable`, `FormModal` | Same components as Physio Templates. |
| [x] | `admin/BlogPosts.tsx` | 144 / 12 / 1 | `Admin/Pages/blog.css` (315), shared by the three blog pages | `Toolbar`, `DataTable`, `Badge` | |
| [x] | `admin/BlogPostForm.tsx` | 494 / 54 / 23 | (with BlogPosts) | `Card`, `Field`, `Input`, `Textarea`, `Select`, `UploadZone` (cover) | |
| [x] | `admin/BlogCategories.tsx` | 282 / 32 / 25 | (with BlogPosts) | `DataTable`, `FormModal`, `ConfirmModal` | |
| [x] | Admin shell | | `Admin/admin-panel.css` (559), `Admin/laralcn-sidebar.css` (298) | `AppShell` | Done in Stage 3. |

**Admin done when:** `styles/admin.css` has no `Admin/*` import and no `physio-pcd-components.css` import, every Admin page prefix count is 0, and the guard is strict for `pages/admin/**` and `shells/AdminShell.tsx`.

### 6.4 Auth, booking, public app pages (Stage 8)

These use their own Blade documents (`spa-auth`, `spa-booking`, `spa-public`) and their own CSS entries (`resources/css/booking-public.css`, `public-exercise-share.css`).

| ✓ | Page | Size | Build with | Notes |
|---|---|---|---|---|
| [x] | `auth/AuthScreen.tsx` (the frame) | 145 / 9 | `AuthLayout` with `Card` | One frame for every auth page. `login-*`. |
| [x] | `auth/LoginPage.tsx` | 425 / 31 | `Field`, `Input`, `Button`, `Checkbox`, `Alert` | The Turnstile widget stays as it is. `tests/Feature/Auth` must stay green. |
| [x] | `auth/AuthPages.tsx` (2FA, forgot, OTP, reset, confirm, verify, activate) | 291 / 19 | `Field`, `Input`, `Button`, `Alert` | All use `AuthScreen`. |
| [x] | `booking/BookingFlow.tsx` | 336 / 54 | `Card`, `SegmentedControl` (slots), `DatePicker`, `Field`, `Button` | `tlb-*`. Public; sets the clinic's `--color-primary`. |
| [x] | `booking/BookingManage.tsx` | 395 / 68 | `Card`, `DescriptionList`, `Button`, `ConfirmModal` | `tlb-*` 25. SPA uses styles/booking.css; Blade still loads booking-public.css. |
| [x] | `public/AppointmentLinkPage.tsx` | 118 / 15 | `Card`, `DescriptionList`, `Button` | |
| [x] | `public/ExerciseSharePage.tsx` | 102 / 18 | `Card`, `MediaCard` | Uses `pt-*`. |
| [x] | `public/ErrorPage.tsx` | 162 / 21 | `EmptyState` (large) + `Button` | `error-*` 31. SPA uses styles/public.css; Blade still loads errors.css. |
| [x] | `_dev/ComponentsShowcase.tsx` | 709 / 20 / 21 | every kit component | Remove the 21 `tm-*` and the raw buttons listed in `6-design-system-violations.md`. |

The marketing pages and the blog **stay Blade** and are not part of this plan, except that their CSS moves out of `public/css/filament/` in Stage 9.

---

## 7. Rules while you work

- **Never** add a class to a page to fix a look. Fix or extend the component.
- **Never** add a new file under `public/css/filament/`. `UiDebtGuardTest` counts only go down.
- If two pages need the same block, it is a component. If a block has a button, field, or dialog in it, it is a component even if only one page uses it.
- Behavior is proven by Pest. If a page action (create, update, delete, filter) has no API test, add one before you change the page.
- Verification is the standard check (section 3.1) only. No screenshots and no manual walkthroughs.
- One page per commit. The commit message names the page and the CSS file deleted.
- Do not mix the backend removal (Stage 10) with page work.

## 8. Progress log

Fill this in at the end of each stage with the output of `scripts/ui-debt.sh`. These are also the numbers stored in `UiDebtGuardTest`.

| Date | Stage | CSS lines in `public/css/filament` | `tm-` | `fi-` | `laralcn-` | page prefixes | filament `@import`s | Notes |
|---|---|---|---|---|---|---|---|---|
| 2026-11-01 | before Stage 0 | ~71,664 | ~1,176 | 41 | | ~2,500 | | Engine is React. Look is Filament. |
| 2026-11-01 | 0 | 71681 | 1176 | 53 | 86 | 3285 | 109 | Ceilings in `UiDebtGuardTest`. `fi-` counts every token in React/TS/JS and in `spa*.blade.php` (the earlier 41 was `.tsx` plus the two body classes). Page prefixes are the names in sections 0.2 and 6. A URL token and Tailwind `pt-4` do not count. `tsc` and the architecture suite passed. `npm run build` cannot replace root-owned `public/build/assets`. `npm run budget` fails on that bundle (about 6 MB). A single-process `php artisan test --compact` ran out of memory after pre-existing failures, including Blade `<x-heroicon-*>` on the booking pages. |
| 2026-11-01 | 1 | 71680 | 1176 | 53 | 86 | 3285 | 109 | Tokens are a Tailwind `@theme`. Old panel CSS is in `layer(legacy)`. The `!important` control lock is gone. Panel `<html>` has `data-portal` and `data-theme`. CSS line ceiling dropped by the one deleted `box-shadow` lock. `tsc`, the architecture suite (38), and `SpaDocumentTest` passed. `npm run build` still cannot replace root-owned `public/build/assets`. A Vite build to a temp directory succeeds and still misses the budget (main JS about 1.7 MB, physio CSS about 1 MB). A parallel Pest run reported 196 failures that were already in the tree (missing `WhatsAppChannel`, Blade `<x-heroicon-*>`). |
| 2026-11-01 | 2a | 71680 | 1037 | 42 | 75 | 3209 | 103 | The kit writes Tailwind utilities from the tokens. `Page` + `PageHeader` replace `PageFrame` and `AdminPageHeader` on Admin, Physio, and Patient. Pagination is one component with `numbered` and `footer`. laralcn `Button` is deleted; Avatar, DropdownMenu, Separator, Collapsible, and Skeleton live in `components/ui`. Panel sheets no longer import `loading.css` or `filament-toast.css`. `tsc` and the architecture suite (39) passed. 2b and the standard check are still open. |
| 2026-11-01 | 3.1–3.4 | 71680 | 1027 | 32 | 17 | 3209 | 103 | One `AppShell` draws the sidebar, top bar, and content. Patient, Physio, and Admin pass nav, logo, and extras. `MobileNav` and `ThemeSelector` are each one component; the theme control sets `data-theme`. The shell raw-control warnings are gone. `FilamentMain` and the old shell CSS stay until 3.5–3.7. `tsc` and the architecture suite (40) passed. 3.5–3.8 and the standard check are still open. |
| 2026-11-01 | 3.5–3.8 | 67239 | 1025 | 24 | 0 | 3209 | 82 | `FilamentMain` is gone. Physio content is `wide`; Patient and Admin are `default`. `fi-body` and `fi-panel-*` sit on an inner wrapper in `spa.blade.php` (auth, booking, and public already had none on `<body>`). The old shell stylesheets and `resources/css/laralcn-*.css` are deleted. Shells fail on `tm-`, `fi-`, `laralcn-`, and raw controls. `tsc` and the architecture suite (42) passed. The standard check is still open. |
| 2026-11-02 | 4 | 40769 | 604 | 22 | 0 | 1337 | 49 | Physio Patients pilot on the kit. `patients.css` deleted; DataTable gained `rowProps`/`emphasized`/`hideBelow`; SearchInput gained `onSubmit`. Create/link/search API Pest added. Ceilings match live `scripts/ui-debt.sh` (parallel portal CSS deletions included). |
| 2026-11-02 | 5 | 51594 | 930 | 22 | 0 | 2202 | 50 | Patient portal (section 6.1) on the kit. `Patient/*` CSS imports gone from patient.css. Shared Notifications rebuilt; notifications.css kept for Admin BroadcastModal. DesignSystemContractGuard is strict for pages/patient/** (layout allowlist + no pt/cd/td/ba/notif/tm/fi/laralcn). Later Stage 4 finish lowered `tm`/`page_prefixes` ceilings further (see Stage 4 row). |
| 2026-11-02 | 8 | 20369 | 0 | 15 | 0 | 0 | 21 | Auth, booking, and public SPA pages on the kit (section 6.4). Host CSS: `styles/auth.css`, `styles/booking.css`, `styles/public.css`. `login.css` deleted; Blade still owns `booking-public.css` / `errors.css` / `public-exercise-share.css`. DesignSystemContractGuard is strict for pages/auth|booking|public|_dev (layout allowlist + no login/tlb/error/pt/tm/fi/laralcn in classNames). Violations report count 0. |
| 2026-11-02 | 9 | 0 | 0 | 0 | 0 | 0 | 0 | Deleted `public/css/filament`. Portal CSS is token-only (~82 KB each). Canvas CSS lives under `components/{calendar,survey,pain-map}`; marketing/print under `public/css/site/`. No `html.fi` / `fi-body` wrapper. UiDebt + PortalToken + SpaDocument strict at 0. `tsc`, Vite build, budget OK. Architecture suite green. Full Pest still has unrelated pre-existing failures (WhatsApp channel, exports, some auth/subscription Errors). |
| 2026-11-02 | 10 | 0 | 0 | 0 | 0 | 0 | 0 | Filament/Livewire backend removed. `Core/Spa` owns shell helpers; `FilamentRemovedGuardTest` enforces F6; stale vendor trees wiped; patient export Pest under `tests/Feature/Exports`. Panel host routes stay in `routes/panels.php`. |
| 2026-11-03 | 11 | 0 | 0 | 0 | 0 | 0 | 0 | Every section 3.2 guard is strict, with no report mode or ceilings. `DesignSystemContractGuardTest` covers all of `pages/**` and shells. Full Pest 4,966 passed, 0 failed. `pint`, `tsc`, build, and budget are green locally. CI waits for a pull request. |
