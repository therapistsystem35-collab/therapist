# Real React UI — the full plan

**Date:** 2026-11-01
**Status:** not started.
**Comes after:** `6-design-system-plan.md` (Phases 0–8 done). This file replaces Phase 9 of that plan and adds the work that plan did not cover.
**Read this first if you are confused.** It says where the app is, why it still looks like Filament, and every step to the end, page by page.

---

## 1. Where you are, in one paragraph

The **engine** is React. Routing, data, forms, state, and every screen are React (`resources/js/spa`, 161 `.tsx` files). The **look** is still Filament. The React app dresses itself up as a Filament page so the old CSS keeps working:

- `resources/views/spa.blade.php` renders `<body class="fi-body fi-panel-{panel}">`.
- `shells/shared/FilamentMain.tsx` renders Filament's own wrappers, `div.fi-main-ctn > main.fi-main`.
- `styles/admin.css`, `styles/physio.css`, and `styles/patient.css` `@import` **115 old files** from `public/css/filament/`. That is **about 72,000 lines** of CSS, with **772 `!important`**.
- Even the shared components render old class names. `Button` renders `tm-btn`, `Card` renders `tm-settings-card`, `Grid` renders `tm-grid`. Their look comes from `form-modal.css` (2,725 lines).
- Pages contain **about 4,200 `className` strings**. About 1,000 are `tm-*`. Most of the rest are names that belong to one page only: `pcd-`, `pp-`, `physio-`, `admin-`, `analytics-`, `appt-`, `notif-`, `cd-`, `pt-`, and others.
- `tokens.css` “locks” input height by overriding everything with `!important`. It fights the old CSS. It does not replace it.

So every page has its own private CSS vocabulary. That is why two screens with the same job (two tables, two headers, two cards) look and behave a little differently. React does not fix that by itself. **A component set that owns all of the styling fixes it**, and today that is true only for buttons and inputs.

## 2. What “done” means (the ending flag)

You are finished when all of these are true. Each one can be checked with a command or a look, not a feeling.

| # | Flag | How to check |
|---|---|---|
| F1 | `public/css/filament/` does not exist. Only the domain canvases keep CSS (FullCalendar, SurveyJS, pain map, Chart.js), and it lives next to their component. | `ls public/css/filament` fails |
| F2 | No React file uses `tm-*`, `fi-*`, `laralcn-*`, or a page-only prefix (`pcd-`, `pp-`, `physio-`, `admin-`, …). | `scripts/ui-debt.sh` prints 0 for each (Step 0.2) |
| F3 | Pages render only components from `components/ui`, `components/form`, `components/modal`, plus Tailwind **layout** utilities on plain `div`s from an allowlist. | `DesignSystemContractGuardTest` is a hard failure everywhere |
| F4 | Patient, Physio, and Admin differ only by `--primary` (and Physio's surface tokens for its 3 themes). | Change `--primary` and the whole portal recolors; nothing else differs |
| F5 | `body` has no `fi-*` class. `FilamentMain.tsx` is gone. | `grep -r "fi-" resources/js/spa resources/views/spa*.blade.php` is empty |
| F6 | `filament/filament` and Livewire are not in `composer.json`. `app/Filament`, `app/Livewire`, `config/filament.php`, and `config/livewire.php` are deleted. | `composer show filament/filament` fails, and the app still boots |
| F7 | Every page has been checked on desktop (1440px) and phone (390px), in its themes, against the showcase. | The per-page checklist in section 6 is fully ticked |
| F8 | Pest, `tsc`, the Vite build, and the build budget are green. | CI |

When F1–F8 are all true, the migration is over.

## 3. The approach (decide once, do not revisit)

1. **Tailwind v4 is the styling engine for components.** It is already installed (`@tailwindcss/vite`). Tokens become a Tailwind `@theme` block, so `bg-primary`, `rounded-control`, and `h-control` exist as utilities.
2. **Components own the look. Pages compose.** A component (in `components/ui`, `components/form`, `components/modal`) writes its own Tailwind classes. A page writes no styling classes, except layout utilities on a plain `div`.
3. **Page layout allowlist** (the only classes a page may write): `flex`, `grid`, `grid-cols-*`, `md:grid-cols-*`, `lg:grid-cols-*`, `col-span-*`, `gap-*`, `items-*`, `justify-*`, `flex-wrap`, `min-w-0`, `w-full`, `hidden`, `md:block`, `md:hidden`, `sr-only`. Anything else is a component.
4. **The old CSS goes into a low cascade layer** while you work, so new component styles always win and old pages still render. You delete it one file at a time as pages stop using it.
5. **One page at a time, then delete that page's CSS file.** A page is not done until its old CSS file is deleted.
6. **Domain canvases keep their own CSS.** FullCalendar, SurveyJS (creator and form), the pain map, and Chart.js keep their library CSS. Everything *around* them (toolbar, buttons, dialogs, cards) uses components.

## 4. Stage overview

| Stage | What | Rough size |
|---|---|---|
| 0 | Measure and set up guard rails | ½ day |
| 1 | Foundation: tokens in Tailwind, cascade layers, remove the `!important` lock | 1 day |
| 2 | Rebuild the component kit on Tailwind (no `tm-*` inside components) | 4–6 days |
| 3 | Rebuild the shells (sidebar, header, content frame) and drop `fi-*` from the DOM | 2–3 days |
| 4 | Pilot page: Physio → Patients | 1 day |
| 5 | Patient portal pages | 3–4 days |
| 6 | Physio portal pages | 8–12 days |
| 7 | Admin portal pages | 7–10 days |
| 8 | Auth, booking, public app pages | 2–3 days |
| 9 | Delete the old CSS | 1 day |
| 10 | Remove Filament and Livewire from the backend | 2–3 days |
| 11 | Final walkthrough against the flags | 1 day |

Work in this order. Do not start a portal before the component kit (Stage 2) and the shells (Stage 3) are done. Otherwise you will end up building one-off styles per page again.

---

## 5. Stages in detail

### Stage 0 — Measure and set up guard rails

- [ ] **0.1** Commit or stash the current uncommitted CSS and doc changes so you start from a clean tree.
- [ ] **0.2** Add `scripts/ui-debt.sh`. It prints these counts, and each one must reach 0:
  - lines under `public/css/filament/` (`find public/css/filament -name '*.css' | xargs cat | wc -l`)
  - `tm-` classes in `resources/js/spa` (`grep -roE '\btm-[a-z0-9_-]+' resources/js/spa | wc -l`)
  - `fi-` classes in `resources/js/spa` and `resources/views/spa*.blade.php`
  - `laralcn-` classes in `resources/js/spa`
  - page-only prefixes in `resources/js/spa/pages` (`pcd|pp|physio|admin|analytics|appt|notif|cd|pt|si|mh|pac|stg|ba|td|tlb|...`)
  - `@import` lines in `resources/js/spa/styles/*.css` that point at `public/css/filament`
- [ ] **0.3** Record today's numbers at the bottom of this file (section 8). Today they are roughly: 72k CSS lines, about 1,176 `tm-`, 41 `fi-`, about 4,200 `className` in pages.
- [ ] **0.4** Add a `UiDebtGuardTest` (Pest, like the existing architecture tests). It stores the counts and **fails if any count goes up**. The counts can only go down.
- [ ] **0.5** Take baseline screenshots of every page in section 6 (Playwright is already a dev dependency). They are the “before” pictures, so you can tell a bug from an intended redesign.

### Stage 1 — Foundation

- [ ] **1.1** Turn `styles/tokens.css` into a Tailwind v4 `@theme` block: `--color-primary`, `--color-surface`, `--color-border`, `--color-muted`, `--color-success` (`#639922`), `--color-danger`, `--color-warning`, `--radius-control`, `--radius-card`, `--spacing-control` (height), the font sizes, and the shadows. Keep the existing names (`--tl-*`, `--primary`) as aliases until Stage 9.
- [ ] **1.2** Create one SPA entry stylesheet, `styles/app.css`, in this layer order:
  ```css
  @layer legacy, theme, base, components, utilities;
  @import 'tailwindcss';
  @import './tokens.css';
  ```
  Each panel stylesheet (`admin.css`, `physio.css`, `patient.css`) then imports its old files **into the legacy layer**:
  `@import '../../../../public/css/filament/Physio/Pages/patients.css' layer(legacy);`
  Unlayered CSS beats layered CSS, so this step is what lets the new Tailwind components win over the old files.
- [ ] **1.3** Remove the `!important` “lock” rules at the bottom of `tokens.css`. Under layers, an `!important` in `legacy` would *beat* the new components, so search the legacy files for `!important` on `height`, `padding`, `border-radius`, `font-size`, and `box-shadow` on controls, and delete those declarations (there are 772 `!important` in total; most are not on controls).
- [ ] **1.4** Each portal sets only `--color-primary`: Patient `#0EA5E9`, Physio `#1A6B9E` (dark `#5BA4E0`), Admin `#3E6AB3`. Physio's colored, white, and dark themes swap surface tokens on `[data-theme]`, nothing else.
- [ ] **1.5** Add `data-portal="patient|physio|admin"` and `data-theme` on `<html>` in `spa.blade.php`, next to the old `fi-*` classes. Stage 3 removes the old classes.
- [ ] **1.6** Check: `tsc`, `npm run build`, `npm run budget`. Click through one page per portal. Nothing should look different yet.

### Stage 2 — Rebuild the component kit on Tailwind

Rule for every component: **no `tm-`, `fi-`, `laralcn-`, or page prefix inside it.** It writes Tailwind classes that read the tokens. It accepts only the props in the `6-design-system-plan.md` table plus the new ones below. Each one appears on `pages/_dev/ComponentsShowcase.tsx` in all three portal colors and in the Physio dark theme.

**2a. Rewrite the existing components** (same props, new internals):

- [ ] `Button` (drop `tm-btn`). Add `size` (`sm` | `md`) and an `iconOnly` variant for toolbar icons.
- [ ] `Input`, `Textarea`, `Select`, `SearchableSelect`, `FlagSearchableSelect`, `Checkbox`, `Switch`, `RadioGroup`, `DatePicker`, `PhoneCountryInput`, `NationalitySelect`, `TimezoneSelect`, `PracticeTimezoneInput`
- [ ] `Field`, `Label`, `FormFieldError`, `CharLimitHint`
- [ ] `FormModal`, `ConfirmModal`, plus the 3 special modals (`DevicesRevokeConfirmModal`, `SettingsPasswordConfirmModal`, `SettingsSaveConfirmModal`). These 3 become `ConfirmModal`/`FormModal` with content, not separate chrome.
- [ ] `Card` (drop `tm-settings-card`), `Table`, `Tabs`, `Badge`, `Alert`, `EmptyState`, `Pagination` (merge `Pagination`, `PaginationFooter`, and `PaginationNumbered` into one component with a `variant`), `Breadcrumb`, `Tooltip`, `InfoTip`, `Popover`, `Icon`
- [ ] `Stack`, `Grid`, `Cluster` (drop `tl-stack` and `tm-grid`; Tailwind `flex flex-col gap-*` and `grid md:grid-cols-2 gap-4`)
- [ ] **Merge `AdminPageHeader` and `PageFrame` into one `PageHeader` + `Page`.** Today Patient and Admin use `AdminPageHeader` and Physio uses none. Every page in every portal uses `<Page>` with a `<PageHeader title subtitle actions breadcrumb />`.
- [ ] `Toaster` / `toast()` (drop `filament-toast.css`)
- [ ] Loading: `Skeleton`, `StatCardSkeleton`, `StatGridSkeleton`, `TableOverlay`, `SectionOverlay`, `UploadProgress`, `HeartbeatLoader` (drop `loading.css`)
- [ ] laralcn `Avatar`, `DropdownMenu`, `Separator`, `Collapsible`, `Skeleton` move into `components/ui` and lose the `laralcn-` classes. laralcn `Button` is deleted (use `Button`).

**2b. New components the pages need.** The same patterns are built by hand on many pages today. Build each once:

| Component | Replaces (built by hand today on) | Props |
|---|---|---|
| `StatCard` + `StatGrid` | KPI tiles on both dashboards, Analytics, AiUsage, Billing, Storage, IncomeStatement, Subscription | `label`, `value`, `delta`, `tone`, `icon`, `loading` |
| `DataTable` | Every list page (Patients ×2, Therapists, Leads, Billing, Storage, SystemErrors, SystemActivity, ContactSubmissions, CompanyExpenses, …) | `columns`, `rows`, `loading`, `empty`, `onRowClick`, `pagination` |
| `Toolbar` | The search + filter + action row above each table | `search`, `filters`, `actions` |
| `SearchInput` | Search boxes inside toolbars, `PanelPageSearch` | `value`, `placeholder`, `onChange` |
| `FilterSelect` / `FilterChips` | Status, period, and type filters | `value`, `options`, `onChange` |
| `PeriodPicker` | The analytics period switch (Admin Analytics, AiUsage, Physio Analysis, IncomeStatement) | `value`, `onChange`, `custom` |
| `DescriptionList` | Key/value blocks on all detail pages (PatientDetail, TherapistDetails, PlanDetails, PatientProfile, ExerciseDetails) | `items: {label, value}[]`, `columns` |
| `DetailHeader` | The avatar + name + badges + actions block at the top of detail pages | `avatar`, `title`, `meta`, `badges`, `actions` |
| `ChartCard` | Each chart wrapped in a card with a title and legend | `title`, `actions`, `children` (the `ChartJs` canvas) |
| `Timeline` | SystemActivity, AppointmentsChain, notification history | `items`, `renderItem` |
| `ListRow` / `List` | Notification rows, inbox rows, document rows | `leading`, `title`, `meta`, `trailing`, `unread`, `onClick` |
| `FileList` + `UploadZone` | CaseDocuments, MedicalHistory, PatientProfile uploads, BlogPostForm cover, Exercise media | `files`, `onUpload`, `accept`, `progress` |
| `PricingCard` | SubscriptionPlans, SubscriptionPlansViewMode, Physio Subscription | `name`, `price`, `features`, `current`, `action` |
| `SegmentedControl` | Small view switches (list/grid, month/week) | `value`, `options`, `onChange` |
| `Drawer` | Mobile filter panels and side detail panels | `open`, `title`, `onClose`, children |
| `SettingsSection` | The settings layout (left: title and help; right: fields) on Physio Settings, Admin SystemSettings, Patient Profile | `title`, `description`, children |
| `MediaCard` | Exercise cards and therapist cards | `image`, `title`, `meta`, `badges`, `onClick` |

- [ ] Build all of 2b. Each one goes on the showcase with loading, empty, and error states.
- [ ] Extend `DesignSystemContractGuardTest` to also fail on `tm-`, `fi-`, and `laralcn-` **inside `components/**`**.
- [ ] Check: the showcase page uses zero old classes, and it looks right in all three portal colors, in Physio dark, at 1440px and 390px.

### Stage 3 — Rebuild the shells

- [ ] **3.1** One `AppShell` in `shells/shared` with sidebar, top bar, and content area. `PatientShell`, `PhysioShell`, and `AdminShell` only pass their nav items, logo, and extras (Physio: `BriefUsageMeter`, `GlobalPopups`, theme selector).
- [ ] **3.2** Rewrite `SidebarNavGroups`, `SidebarBrandHeader`, `SidebarAccountFooter`, `AccountMenu`, `HeaderBreadcrumb`, `NavBadges`, `PanelPageSearch`, and `LogoutForm` on Tailwind and the Stage 2 components. Fix the 6 raw-control warnings in `6-design-system-violations.md` while you are there.
- [ ] **3.3** Mobile navigation: `PatientMobileNav` and `PhysioMobileNav` become one `MobileNav` with the same behavior. Admin gets it too.
- [ ] **3.4** `ThemeSelector` (patient and physio) becomes one component that sets `data-theme`.
- [ ] **3.5** Delete `FilamentMain.tsx`. Content width is a prop on `AppShell` (`wide` for Physio, `default` for Patient and Admin).
- [ ] **3.6** Remove `fi-body fi-panel-*` from `spa.blade.php`, `spa-auth.blade.php`, `spa-booking.blade.php`, and `spa-public.blade.php`. Use `data-portal`. Search the legacy CSS for selectors that start with `.fi-panel-*` or `.fi-body`. These pages break until migrated, so either do 3.6 as the very last part of Stage 7, or keep a `.fi-panel-x` class on an inner wrapper until then. **Recommended:** keep the class on an inner wrapper and remove it in Stage 9.
- [ ] **3.7** Delete the old shell CSS once nothing uses it: `Patient/laralcn-sidebar.css` (673), `Physio/laralcn-sidebar.css` (1,315), `Admin/laralcn-sidebar.css` (298), `shared/laralcn-sidebar-account.css`, `shared/dashboard-brand-logo.css`, `shared/breadcrumb.css`, `shared/panel-page-search.css`, `shared/scrollbar.css`, `Patient/patient-panel.css`, `Physio/physio-panel.css`, `Admin/admin-panel.css`, `resources/css/laralcn-*.css`.
- [ ] Check: all three portals and the 3 Physio themes at 1440px and 390px. The sidebar collapses, the account menu opens, the badges show, and the search works.

### Stage 4 — Pilot page: Physio → Patients

This page proves the method before you repeat it 60 times. Do it carefully and write down anything that was missing from the kit.

- [ ] Rebuild `pages/physio/Patients.tsx` with only: `Page`, `PageHeader`, `Toolbar` (`SearchInput`, `FilterSelect`), `DataTable` (with `Avatar` and `Badge` in cells), `Pagination`, `EmptyState`, `FormModal` for “add patient”, and `Field`/`Input`/`PhoneCountryInput`/`NationalitySelect`.
- [ ] No `physio-*`, `tm-*`, or `patients-*` classes remain in the file.
- [ ] Delete `public/css/filament/Physio/Pages/patients.css` (2,087 lines) and its `@import`.
- [ ] Desktop, phone, and all 3 Physio themes look right. Add patient, search, filter, pagination, and the row click still work.
- [ ] If you needed something not in the kit, **add it to the kit**, not to the page. Then update the kit list in Stage 2.

### Stages 5–8 — Pages

Section 6 lists every page. Work through them in the order shown. For **each page**, the steps are the same:

1. Open the page and its baseline screenshot.
2. Replace the page frame with `Page` + `PageHeader`.
3. Replace each hand-built block with its kit component (the “Build with” column says which).
4. Remove every `className` that is not on the layout allowlist.
5. Remove the `@import` of the page's old CSS file and delete the file. If another page still uses some of its classes, leave the file and tick it off when that page is done.
6. Check desktop and phone, in that portal's themes. Check every button, modal, filter, and empty state on the page.
7. Run `scripts/ui-debt.sh` and lower the stored counts in `UiDebtGuardTest`.
8. Tick the page in section 6 and commit (`One page per commit`).

After the last page in a portal, make the guard test a hard failure for page-only prefixes in that portal's folder.

### Stage 9 — Delete the old CSS

- [ ] Delete the shared legacy files once no page uses them: `form-modal.css` (2,725), `Physio/physio-pcd-components.css` (2,688, also used by Admin), `shared/notifications.css` (2,164), `loading.css`, `modal-overlay.css`, `page-loader.css`, `shared/pagination-footer.css`, `shared/empty-state.css`, `shared/nationality-select.css`, `shared/animated-cover.css`, `shared/exercises-library.css`, `shared/filament-toast.css`, `shared/manrope.css` (move the font to `app.css`).
- [ ] Delete `styles/base/filament-app.css`, `filament-root.css`, and `filament-colors-*.css`, and `resources/css/filament-panel.css` and `theralink-theme.css`, and their Vite inputs.
- [ ] Collapse `styles/admin.css`, `physio.css`, and `patient.css` to a few lines each (the `--color-primary` and theme tokens), or into `app.css` with `[data-portal]` selectors.
- [ ] Remove the `--tl-*` and old brand variable aliases from `tokens.css`.
- [ ] Remove the `legacy` layer.
- [ ] Remove the inner `.fi-panel-*` wrapper from Stage 3.6.
- [ ] Move the canvas CSS next to its component: `appointments-fullcalendar.css` → `components/calendar/`, `surveyjs-physio.css` (canvas part only) → `components/survey/`, `painMap.css` (canvas part only) → the pain map component.
- [ ] `rm -r public/css/filament` except `public/` (the marketing site and blog stay Blade; move those files to `public/css/site/` and update their Blade links).
- [ ] Check: flags F1, F2, F4, F5.

### Stage 10 — Remove Filament and Livewire from the backend

This is more than deleting folders. **API controllers still import code from `app/Filament`**, so move that code first.

- [ ] **10.1** Move the shared code out of `app/Filament` into `app/Domains/*` or `app/Support/*`. Today these files outside `app/Filament` use it:
  - `app/Http/Controllers/Api/Physio/`: `PhysioCalendarController`, `DailyBriefingController`, `PhysioCaseDocumentsController`, `PhysioTemplateController`, `PhysioTemplateEditorController`, `PhysioExerciseController`, `PhysioAppointmentsChainController`, `PhysioAnalysisController`, `PhysioPatientProfileController`
  - `app/Http/Controllers/Api/Admin/AdminExerciseController`
  - `app/Core/Filament/SpaShellBuilder.php` (rename to `app/Core/Spa/`)
  - `app/Domains/Therapists/Audit/TherapistActivityEntityResolver.php`, `app/Domains/Patients/Audit/PatientActivityEntityResolver.php`, `app/Domains/Subscriptions/Services/TherapistSubscriptionPopupService.php`
  - The likely candidates are `app/Filament/Concerns/*` (for example `MapsExerciseFormPayload`, `HasAnalyticsPeriod`, `ManagesPatientPortalActivation`) and `app/Filament/Support/*` (for example `AddPatientFormPayloadMapper`, `DocumentFileUsageGuard`). Move each one, update its namespace, and run Pest after each move.
- [ ] **10.2** Livewire users outside `app/Livewire`: `Api/Shared/ExportDownloadUrlController`, `Api/Physio/PanelThemeController`, `Api/Shared/NotificationUnreadCountController`, `Api/Admin/ContactSubmissionUnviewedCountController`. Replace each Livewire dependency with plain Laravel.
- [ ] **10.3** Move the remaining routes out of `app/Providers/Filament/*PanelProvider.php` (dashboards, PDF and export routes, panel middleware, auth guards) into `routes/web.php` and normal middleware.
- [ ] **10.4** Delete `app/Filament`, `app/Livewire`, `app/Providers/Filament`, `app/Providers/FilamentLivewireServiceProvider.php` (remove it from `bootstrap/providers.php`), `resources/views/filament`, `resources/views/livewire`, `config/filament.php`, and `config/livewire.php`.
- [ ] **10.5** In `composer.json`, remove `filament/filament`, Livewire, the `filament` entry on line 8, and the `filament:upgrade` script. Run `composer update`.
- [ ] **10.6** Delete the Filament-only guard tests and Browser tests. Keep the Pest API tests.
- [ ] **10.7** Update `Dockerfile.prod` (remove the Filament vendor checks), the nginx SPA fallback, and the build budget (`4-docker-build-deploy.md`).
- [ ] Check: flag F6 and F8. The app boots, all portals render, and exports and PDFs download.

### Stage 11 — Final walkthrough

- [ ] Run `scripts/ui-debt.sh`. Every count is 0 (F1, F2, F5).
- [ ] Walk every page in section 6 again, desktop and phone, every theme (F7).
- [ ] Change `--color-primary` to red in dev. All three portals turn red everywhere, and nothing else changes (F4).
- [ ] Mark this file **Done**, and mark `5-phase-7-checklist.md` and `6-design-system-plan.md` Phase 9 done, pointing here.

---

## 6. Every page and what to do on it

Columns: **Page** (file under `resources/js/spa/pages/`), **Size** (lines / `className` count / `tm-` count), **Old CSS to delete** (under `public/css/filament/`), **Build with** (kit components from Stage 2), **Notes**.

Every page also gets `Page` + `PageHeader` (or `DetailHeader` on detail pages), so those are not repeated in the table.

### 6.1 Patient portal (Stage 5). Do these first: they are the smallest.

| ✓ | Page | Size | Old CSS to delete | Build with | Notes |
|---|---|---|---|---|---|
| [ ] | `patient/HomePage.tsx` | 318 / 39 / 0 | `Patient/treatment-experience.css` (236) | `StatGrid`, `Card`, `List`/`ListRow`, `EmptyState`, `Badge` | `pt-*` classes (38). Uses `AdminPageHeader` today; switch it to `PageHeader`. |
| [ ] | `patient/ProfilePage.tsx` | 656 / 70 / 3 | `Patient/Pages/profile.css` (493) | `SettingsSection`, `Field`/`Input`/`PhoneCountryInput`/`NationalitySelect`, `Avatar`, `Tabs`, `FormModal`, `ConfirmModal` | Largest Patient page (`pt-*` 67). |
| [ ] | `patient/TherapistDetailPage.tsx` | 193 / 23 / 0 | `Patient/Pages/therapist-detail.css` (111) | `DetailHeader`, `DescriptionList`, `Card`, `Button` | `td-*` classes. |
| [ ] | `patient/CaseDetailPage.tsx` | 762 / 70 / 1 | `Patient/Pages/case-detail.css` (587), `Patient/Pages/reports.css` (650) | `Tabs`, `Card`, `ChartCard`, `DataTable`, `Timeline`, `Badge`, `FormModal` | `cd-*` classes (57). Chart canvas stays Chart.js. |
| [ ] | `patient/BookAppointmentPage.tsx` | 382 / 27 / 0 | `Patient/Pages/book-appointment.css` (1) | `Card`, `Field`, `Select`, `DatePicker`, `SegmentedControl` (time slots), `Button` | `ba-*` classes. |
| [ ] | `shared/NotificationsPage.tsx` (Patient view) | 582 / 73 / 8 | `shared/notifications.css` (2,164) only after Physio and Admin also pass | `Tabs`, `Toolbar`, `List`/`ListRow`, `Pagination`, `EmptyState`, `ConfirmModal` | Shared by all three portals. Do it here once; it fixes all three. `notif-*` 63. |
| [ ] | Patient dark mode | | `Patient/Pages/dark-overrides.css` (138) | tokens only | Delete after all Patient pages pass in dark. |
| [ ] | Patient shell | | `Patient/patient-panel.css` (319), `Patient/laralcn-sidebar.css` (673) | `AppShell`, `MobileNav`, `ThemeSelector` | Done in Stage 3. Confirm here. |

**Patient done when:** `styles/patient.css` has no `public/css/filament/Patient/*` import, and `pt-`, `cd-`, `td-`, and `ba-` count 0.

### 6.2 Physio portal (Stage 6). The biggest. Do it in this order.

| ✓ | Page | Size | Old CSS to delete | Build with | Notes |
|---|---|---|---|---|---|
| [ ] | `physio/Patients.tsx` | 560 / 115 / 44 | `Physio/Pages/patients.css` (2,087) | (pilot, Stage 4) | Done in Stage 4. |
| [ ] | `physio/DashboardPage.tsx` | 251 / 96 / 0 | `Physio/Pages/dashboard.css` (582), `Physio/daily-briefing.css` (436) | `StatGrid`, `Card`, `List`/`ListRow` (today's appointments), `Avatar`, `EmptyState` | `physio-*` 106. The daily briefing becomes a `Card` with a `List`. |
| [ ] | `physio/AppointmentsPage.tsx` | 592 / 85 / 30 | `Physio/Pages/appointments.css` (1,286), `Physio/Pages/booking-requests.css` (84) | `Toolbar`, `SegmentedControl` (calendar/list), `DataTable`, `FormModal`, `ConfirmModal`, `Badge` | **Keep** `appointments-fullcalendar.css` (799) as canvas CSS. Move it next to `components/calendar/Calendar.tsx`. `appt-*` 41. |
| [ ] | `physio/AnalysisPage.tsx` | 498 / 138 / 0 | `Physio/Pages/analytics.css` (1,280) | `PeriodPicker`, `StatGrid`, `ChartCard`, `DataTable`, `Avatar` | `analytics-*` 160. Mostly cards and charts; quick once the kit exists. |
| [ ] | `physio/IncomeStatementPage.tsx` | 327 / 63 / 0 | `Physio/Pages/income-statement.css` (1,181) | `PeriodPicker`, `StatGrid`, `ChartCard`, `DataTable` | |
| [ ] | `physio/Exercises.tsx` | 294 / 73 / 0 | `Physio/Pages/exercises.css` (1,647) (shared with ExerciseForm and ExerciseDetails) | `Toolbar`, `FilterChips`, `MediaCard` grid, `DataTable` (list view), `SegmentedControl`, `EmptyState` | `exercise-*` and `exercises-*` (64). |
| [ ] | `physio/ExerciseForm.tsx` | 135 / 31 / 34 | (with Exercises) | `FormModal`, `Field`, `Input`, `Textarea`, `Select`, `UploadZone` | `tm-*` 34. |
| [ ] | `physio/ExerciseDetails.tsx` | 297 / 108 / 7 | `Physio/Pages/exercise-details.css` (1,018) | `DetailHeader`, `DescriptionList`, `Card`, `Tabs`, `FileList`, `ConfirmModal` | Uses `pcd-*` 17. |
| [ ] | `physio/Templates.tsx` | 260 / 38 / 2 | `Physio/Pages/templates.css` (2,657, minus any SurveyJS canvas rules) | `Toolbar`, `MediaCard` or `DataTable`, `FormModal`, `ConfirmModal`, `EmptyState` | `pcd-*` 22, `template-*` 21. |
| [ ] | `physio/TemplateEditorPage.tsx` | 189 / 17 / 3 | Non-canvas part of `Physio/Pages/surveyjs-physio.css` (2,189) | `PageHeader` with `actions` (save, preview), `Card` around the canvas | **Keep** the SurveyJS creator canvas CSS and move it to `components/survey/`. |
| [ ] | `physio/Settings.tsx` | 1,057 / 248 / 167 | `Physio/Pages/settings.css` (2,504), `Physio/Pages/booking-settings.css` (1,163) | `Tabs`, `SettingsSection`, every form control, `Switch`, `DataTable` (devices, working hours), `UploadZone` (logo), the 3 settings modals as `ConfirmModal`/`FormModal` | **Biggest page in the app.** Split it into one file per tab (`settings/Profile.tsx`, `settings/Booking.tsx`, `settings/Security.tsx`, …) before restyling. `tm-*` 167. |
| [ ] | `physio/Subscription.tsx` | 524 / 172 / 10 | `Physio/Pages/subscription.css` (793) | `PricingCard`, `StatGrid` (usage), `DataTable` (invoices), `Pagination`, `ConfirmModal` | `physio-*` 129, `plans-*` 35. |
| [ ] | `physio/patients/PatientProfilePage.tsx` | 752 / 141 / 46 | `Physio/Patient/patientDetails.css` (2,564) | `DetailHeader`, `Tabs`, `DescriptionList`, `DataTable`, `FileList`/`UploadZone`, `FormModal`, `Pagination` | `pp-*` 70, `cl-*` 12. |
| [ ] | `physio/patients/SubjectiveInfoPage.tsx` | 551 / 85 / 5 | `Physio/Patient/patientSubjectiveInfo.css` (493) | `Card`, `Field`, `Textarea`, `RadioGroup`, `Checkbox`, `FormModal` | `si-*` 34, `pp-*` 39. |
| [ ] | `physio/patients/MedicalHistoryPage.tsx` | 580 / 60 / 0 | `Physio/Patient/patientMedicalHistory.css` (307) | `Tabs`, `Card`, `DataTable`, `FileList`/`UploadZone`, `Field` | `mh-*` 35. |
| [ ] | `physio/patients/CaseDetailPage.tsx` | 500 / 72 / 12 | `Physio/Patient/patientCaseDetail.css` (3,298), `Physio/Patient/patientCase.css` (416), `Physio/Patient/case-agent-brief.css` (544), `Physio/Patient/mobile-flow.css` (396), non-canvas part of `Physio/Patient/painMap.css` (237) | `DetailHeader`, `Tabs`, `Card`, `ChartCard`, `Timeline`, `FileList`/`UploadZone`, `FormModal` | **Largest CSS file in the app.** `pcd-*` 65. The pain map canvas keeps its own CSS. |
| [ ] | `physio/patients/CaseDocumentsPage.tsx` | 295 / 62 / 0 | Part of `Physio/physio-pcd-components.css` | `Tabs`, `FileList`, `UploadZone`, `DataTable` | `pcd-*` 87. |
| [ ] | `physio/patients/AppointmentsChainPage.tsx` | 579 / 125 / 50 | `Physio/Patient/patientAppointmentsChain.css` (683) | `Timeline`, `Card`, `Badge`, `FormModal`, `Avatar` | `pac-*` 48, `leg-*` 20. |
| [ ] | `physio/patients/PatientSessionPage.tsx` | 27 / 0 / 0 | `Physio/Patient/patientSessionDetail.css` (772): check whether anything still uses it, then delete | — | Only redirects (returns `null`). Nothing to restyle. |
| [ ] | `physio/patients/PatientCasesPage.tsx` | 26 / 1 / 0 | — | `EmptyState` or the loader | Only redirects. Replace its `si-title` paragraph. |
| [ ] | Assigned templates and template fill-out (inside case and patient pages) | | `Physio/Patient/assigned-templates.css` (812), `Physio/Patient/template-fillout.css` (1,085) | `Card`, `List`, `Button`, SurveyJS form canvas | Find the components that use `assigned-` and `template-fillout` classes and convert them with the page that hosts them. |
| [ ] | Physio shell, `GlobalPopups`, `BriefUsageMeter`, `PhysioMobileNav`, `ThemeSelector` | | `Physio/physio-panel.css` (634), `Physio/laralcn-sidebar.css` (1,315), `Physio/theme-tokens.css` (208, becomes tokens) | `AppShell`, `MobileNav`, `FormModal`, `Alert` | Done in Stage 3. `GlobalPopups` (`physio-*` 54) becomes `FormModal`/`Alert`. |
| [ ] | 3 themes check | | | | Colored, white, and dark on every Physio page above. |

**Physio done when:** `styles/physio.css` has no `Physio/*` import other than the canvas files that moved into components, and `physio-`, `pp-`, `pcd-`, `appt-`, `analytics-`, `si-`, `mh-`, `pac-`, and `stg-` count 0.

### 6.3 Admin portal (Stage 7)

Most Admin pages are “table + toolbar + modal”. Once `DataTable`, `Toolbar`, and `FormModal` exist, these go fast. Do the list pages first, then the detail pages.

| ✓ | Page | Size | Old CSS to delete | Build with | Notes |
|---|---|---|---|---|---|
| [ ] | `admin/Dashboard.tsx` | 446 / 73 / 0 | `Admin/Pages/admin-dashboard.css` (686) | `StatGrid`, `ChartCard`, `DataTable`, `EmptyState` | `admin-*` 67. |
| [ ] | `admin/Analytics.tsx` | 819 / 202 / 0 | `Admin/Pages/admin-analytics.css` (194), plus `admin-*` rules from `admin-dashboard.css` | `PeriodPicker`, `StatGrid`, `ChartCard`, `DataTable`, `Tabs` | `admin-*` 180. **No page header today** (only `PageFrame`); add `PageHeader`. |
| [ ] | `admin/Therapists.tsx` | 327 / 52 / 2 | `Admin/Pages/therapists.css` (1,504) | `Toolbar`, `DataTable`, `Avatar`, `Badge`, `Pagination`, `EmptyState` | |
| [ ] | `admin/TherapistCreateModal.tsx` | 228 / 9 / 9 | — | `FormModal`, `Field`, `Grid` | |
| [ ] | `admin/TherapistDetails.tsx` | 672 / 119 / 35 | `Admin/Pages/therapist-details.css` (1,803) | `DetailHeader`, `Tabs`, `DescriptionList`, `StatGrid`, `DataTable`, `FormModal`, `ConfirmModal` | `therapist-*` 73. |
| [ ] | `admin/Patients.tsx` | 347 / 73 / 14 | `Admin/Pages/patients.css` (1,419) | `Toolbar`, `DataTable`, `Avatar`, `Pagination`, `FormModal` | |
| [ ] | `admin/PatientDetail.tsx` | 245 / 37 / 7 | `Admin/Pages/patient-detail.css` (1,174) | `DetailHeader`, `DescriptionList`, `Card`, `ConfirmModal` | |
| [ ] | `admin/Admins.tsx` | 559 / 59 / 44 | `Admin/Pages/admins.css` (189) | `Toolbar`, `DataTable`, `Avatar`, `Tabs`, `FormModal`, `ConfirmModal` | `tm-*` 44. |
| [ ] | `admin/Leads.tsx` | 447 / 102 / 68 | `Admin/Pages/leads.css` (361) | `Toolbar`, `FilterSelect`, `DataTable`, `Badge`, `Pagination`, `FormModal` | `tm-*` 68. |
| [ ] | `admin/ContactSubmissions.tsx` | 524 / 63 / 3 | `Admin/Pages/contact-submissions.css` (609) | `Toolbar`, `DataTable` or `List`, `Drawer` (read message), `Badge`, `Pagination` | |
| [ ] | `admin/BroadcastModal.tsx` | 389 / 47 / 39 | (part of `shared/notifications.css`) | `FormModal`, `Field`, `SearchableSelect`, `RadioGroup` | |
| [ ] | `admin/Billing.tsx` | 231 / 58 / 5 | `Admin/Pages/billing.css` (722) | `StatGrid`, `Toolbar`, `DataTable`, `Badge`, `Pagination` | |
| [ ] | `admin/WhishPay.tsx` | 188 / 27 / 0 | `Admin/Pages/whish-pay.css` (183) | `Card`, `DescriptionList`, `DataTable` | |
| [ ] | `admin/SubscriptionPlans.tsx` | 250 / 77 / 17 | `Admin/Pages/subscription-plans.css` (1,162) | `PricingCard`, `FormModal`, `ConfirmModal` | `pcd-*` 20. |
| [ ] | `admin/SubscriptionPlansViewMode.tsx` | 104 / 39 / 0 | `Admin/Pages/subscription-plans-view-mode.css` (330) | `PricingCard`, `Tabs` | Same cards as above. |
| [ ] | `admin/PlanDetails.tsx` | 364 / 93 / 28 | `Admin/Pages/plan-details.css` (735) | `DetailHeader`, `DescriptionList`, `DataTable`, `FormModal` | `plan-*` 63. |
| [ ] | `admin/AiUsage.tsx` | 365 / 43 / 0 | `Admin/Pages/ai-usage.css` (348) | `PeriodPicker`, `StatGrid`, `ChartCard`, `DataTable` | |
| [ ] | `admin/CaseBriefLimits.tsx` | 287 / 49 / 27 | `Admin/Pages/ai-brief-limits.css` (201) | `Toolbar`, `DataTable`, `FormModal` | |
| [ ] | `admin/CompanyExpenses.tsx` | 455 / 84 / 39 | `Admin/Pages/company-expenses.css` (292) | `StatGrid`, `Toolbar`, `DataTable`, `FormModal`, `ConfirmModal` | |
| [ ] | `admin/Storage.tsx` | 313 / 75 / 14 | `Admin/Pages/storage.css` (542) | `StatGrid`, `Toolbar`, `DataTable`, `Avatar` | `strg-*`. |
| [ ] | `admin/SystemActivity.tsx` | 704 / 80 / 3 | `Admin/Pages/system-activity.css` (923) | `Toolbar`, `FilterSelect`, `DatePicker`, `Timeline` or `DataTable`, `Drawer` (detail) | `system-*` 78. |
| [ ] | `admin/SystemErrors.tsx` | 303 / 44 / 3 | `Admin/Pages/system-errors.css` (208) | `Toolbar`, `DataTable`, `Drawer` (stack trace), `Badge`, `Pagination` | |
| [ ] | `admin/SystemSettings.tsx` | 408 / 66 / 67 | (uses `form-modal.css`) | `Tabs`, `SettingsSection`, form controls, `UploadZone` | `tm-*` 67. |
| [ ] | `admin/Exercises.tsx` | 240 / 44 / 2 | `Admin/Pages/exercises.css` (1,298), `shared/exercises-library.css` (45) | `Toolbar`, `MediaCard` grid, `FilterChips`, `EmptyState` | Should look like Physio Exercises. Reuse the same components. |
| [ ] | `admin/ExerciseForm.tsx` | 154 / 40 / 38 | (with Exercises) | `FormModal`, `Field`, `UploadZone` | |
| [ ] | `admin/ExerciseDetails.tsx` | 275 / 62 / 8 | `Admin/Pages/admin-exercise-details.css` (549) | Same as Physio ExerciseDetails | |
| [ ] | `admin/ExerciseLibraryImport.tsx` | 156 / 44 / 45 | — | `Card`, `UploadZone`, `DataTable` (preview), `Alert` | `tm-*` 45. |
| [ ] | `admin/Templates.tsx` | 164 / 33 / 22 | `Admin/Pages/templates.css` (500) | `MediaCard` or `DataTable`, `FormModal` | Should look like Physio Templates. |
| [ ] | `admin/BlogPosts.tsx` | 144 / 12 / 1 | `Admin/Pages/blog.css` (315) (shared by the three blog pages) | `Toolbar`, `DataTable`, `Badge` | |
| [ ] | `admin/BlogPostForm.tsx` | 494 / 54 / 23 | (with BlogPosts) | `Card`, `Field`, `Input`, `Textarea`, `Select`, `UploadZone` (cover) | |
| [ ] | `admin/BlogCategories.tsx` | 282 / 32 / 25 | (with BlogPosts) | `DataTable`, `FormModal`, `ConfirmModal` | |
| [ ] | `admin/Seeds.tsx` | 82 / 8 / 2 | `Admin/Pages/seeds.css` (42) | `Card`, `Button`, `ConfirmModal` | Smallest. Good warm-up. |
| [ ] | Notifications (Admin view) | | | | Already done in 6.1. Check it in Admin. |
| [ ] | Admin shell | | `Admin/admin-panel.css` (559), `Admin/laralcn-sidebar.css` (298) | `AppShell` | Done in Stage 3. |

**Admin done when:** `styles/admin.css` has no `Admin/*` import, and `admin-`, `therapist-`, `patients-`, `plan-`, `system-`, and every page prefix count 0. `physio-pcd-components.css` must also no longer be imported by Admin.

### 6.4 Auth, booking, public app pages (Stage 8)

These use their own Blade documents (`spa-auth`, `spa-booking`, `spa-public`) and their own CSS entries (`resources/css/booking-public.css`, `public-exercise-share.css`).

| ✓ | Page | Size | Build with | Notes |
|---|---|---|---|---|
| [ ] | `auth/AuthScreen.tsx` (the frame) | 145 / 9 | `AuthLayout` with `Card` | One frame for every auth page. `login-*`. |
| [ ] | `auth/LoginPage.tsx` | 425 / 31 | `Field`, `Input`, `Button`, `Checkbox`, `Alert` | Turnstile widget stays as it is. |
| [ ] | `auth/AuthPages.tsx` (2FA, forgot, OTP, reset, confirm, verify, activate) | 291 / 19 | `Field`, `Input`, `Button`, `Alert` | All of them use the same `AuthScreen`. |
| [ ] | `booking/BookingFlow.tsx` | 336 / 54 | `Card`, `SegmentedControl` (slots), `DatePicker`, `Field`, `Button` | `tlb-*`. Public, so set the clinic's `--color-primary`. |
| [ ] | `booking/BookingManage.tsx` | 395 / 68 | `Card`, `DescriptionList`, `Button`, `ConfirmModal` | `tlb-*` 25. |
| [ ] | `public/AppointmentLinkPage.tsx` | 118 / 15 | `Card`, `DescriptionList`, `Button` | |
| [ ] | `public/ExerciseSharePage.tsx` | 102 / 18 | `Card`, `MediaCard` | Uses `pt-*`. |
| [ ] | `public/ErrorPage.tsx` | 162 / 21 | `EmptyState` (large) + `Button` | `error-*` 31. |
| [ ] | `_dev/ComponentsShowcase.tsx` | 709 / 20 / 21 | everything | Remove the 21 `tm-*` and the raw buttons listed in `6-design-system-violations.md`. The showcase must be the cleanest page. |

The marketing pages and the blog (`public/home.css`, `about.css`, `blog.css`, `contact.css`, `policies.css`, `waiting-list.css`) **stay Blade**. They are not part of this plan, except that their CSS moves out of `public/css/filament/` in Stage 9.

---

## 7. Rules while you work

- **Never** add a class to a page to fix a look. Fix or extend the component.
- **Never** add a new file under `public/css/filament/`. The `UiDebtGuardTest` count must only go down.
- If two pages need the same block, it is a component. If one page needs it, it is still a component if it has a button, field, or dialog in it.
- If a page looks different from the baseline screenshot **on purpose** (because it now matches the kit), that is the goal. If it lost a feature, that is a bug.
- One page per commit. The commit message names the page and the CSS file deleted.
- Do not mix the backend removal (Stage 10) with page work.

## 8. Progress log

Fill this in at the end of each stage with the output of `scripts/ui-debt.sh`.

| Date | Stage | CSS lines in `public/css/filament` | `tm-` | `fi-` | page prefixes | Notes |
|---|---|---|---|---|---|---|
| 2026-11-01 | before Stage 0 | ~71,664 | ~1,176 | 41 | ~2,500 | Engine is React. Look is Filament. |
