# Physio Theme Persistence + Dark Coverage Recon

Date: 2026-08-23
Scope: Phase 1 recon only, no implementation

## 1. Theme persistence bug root cause

### Current bootstrap path

- The Physio theme bootstrap is injected from [app/Providers/Filament/PhysioPanelProvider.php](/home/user/myproject/app/Providers/Filament/PhysioPanelProvider.php) via `PanelsRenderHook::HEAD_START`.
- The script lives in [resources/views/filament/physio/theme-bootstrap.blade.php](/home/user/myproject/resources/views/filament/physio/theme-bootstrap.blade.php).
- It is marked `data-navigate-once`.
- It computes `$panelTheme` server-side from `auth()->user()?->therapistProfile?->panel_theme`, normalizes it, defines `window.theralinkPhysioTheme`, and immediately calls `applyTheme(initialTheme)`.

### What it sets today

- `document.documentElement[data-theme]`
- `document.documentElement.style.colorScheme`
- `[data-physio-laralcn-shell][data-theme]`

### What it does not do

- It does not register any `livewire:navigated` listener.
- It does not re-read persisted theme state after SPA navigation.
- It does not reconcile the DOM after a navigate cycle the way Filament's own dark-mode helper does in [resources/views/vendor/filament-panels/components/layout/base.blade.php](/home/user/myproject/resources/views/vendor/filament-panels/components/layout/base.blade.php), which explicitly re-runs `loadDarkMode()` on `livewire:navigated`.

### Selector behavior today

- The selector lives in [resources/views/livewire/physio-theme-selector.blade.php](/home/user/myproject/resources/views/livewire/physio-theme-selector.blade.php).
- Clicking a theme does two things:
- `window.theralinkPhysioTheme?.setTheme(value)` updates the current DOM immediately.
- `$wire.setTheme(value)` persists the value through [app/Livewire/PhysioThemeSelector.php](/home/user/myproject/app/Livewire/PhysioThemeSelector.php).
- The selector only reacts to:
- a user click
- the custom `physio-theme-save-failed` rollback event
- It does not listen for `livewire:navigated`.

### Likely root cause of the revert

- The Physio theme system is optimistic on the current DOM, but not navigation-aware.
- In SPA mode, moving from one Physio page to another does not re-run the `HEAD_START` theme bootstrap because it is `data-navigate-once`.
- That means the global `html[data-theme]` state is not re-applied from the server on navigate.
- If navigation happens before or around the same time as the Livewire persistence round-trip, the next page can be rendered from stale server state while the old page had already been themed client-side.
- Even if `therapist_profiles.panel_theme` ends up persisted correctly, the post-navigation DOM is not guaranteed to be reconciled with that persisted value because there is no `livewire:navigated` re-apply step.
- This is the same class of bug as the earlier SPA initialization issues: setup runs on first load, not on subsequent Livewire navigations.

### Fresh login / logout findings

- Fresh authenticated first paint appears structurally correct.
- Probe result from a server-rendered authenticated request:
- response status `200`
- `therapist_profiles.panel_theme` for the probed user was `colored`
- rendered shell HTML included `data-theme="colored"` from [resources/views/filament/physio/laralcn/shell-open.blade.php](/home/user/myproject/resources/views/filament/physio/laralcn/shell-open.blade.php)
- The bootstrap view also derives its initial value from `auth()->user()?->therapistProfile?->panel_theme`, so first full load is profile-sourced, not selector-sourced.
- There is no Physio-specific use of `localStorage` in the theme bootstrap or selector.
- The response still contains `localStorage` elsewhere because Filament writes its own light/dark mode bootstrap script, but that is not the Physio theme mechanism.
- Read-only limitation:
- all inspected local therapist profiles were currently `panel_theme = colored`
- because recon was read-only, I did not mutate multiple therapists to different stored values
- so cross-therapist leak was not fully exercised with distinct persisted values
- Code-path conclusion:
- a full login should source the theme from the authenticated therapist profile
- there is no Physio client cache layer that should intentionally carry one therapist's theme to another
- the bigger risk is SPA navigate state drift inside an authenticated session, not full-load login

## 2. Dark theme page coverage inventory

General pattern:

- Stage A tokens already define dark shell-level values in [public/css/filament/Physio/theme-tokens.css](/home/user/myproject/public/css/filament/Physio/theme-tokens.css).
- Many page files still use literal `#fff`, `#f9fafb`, `#e5e7eb`, teal pills, light table hovers, and light empty states.
- A few files already have partial dark variables or `[data-theme="dark"]` support, but still leave white cards, table cells, filters, pills, or modals unconverted.
- Phase 2 should add `[data-theme="dark"]` overrides only, using `--tl-panel-*` tokens plus a few additional page-surface tokens if needed.

### Dashboard

File: [public/css/filament/Physio/Pages/dashboard.css](/home/user/myproject/public/css/filament/Physio/Pages/dashboard.css)

- Mostly token-driven already, but still has light literals for cards, secondary surfaces, hover rows, empty states, and white translucent metric pills.
- Needs dark overrides for stat cards, summary chips, drawer/modal surfaces, table rows, empty-state shells, and any white translucent overlays.

### Analytics

File: [public/css/filament/Physio/Pages/analytics.css](/home/user/myproject/public/css/filament/Physio/Pages/analytics.css)

- Heavy use of white cards and pale gray surfaces.
- Needs dark overrides for:
- outer cards and widget shells
- filter controls / select-like pills
- table surfaces and row hover
- status chips and legend pills
- empty-state text and muted copy
- chart wrapper cards only

### Income Statement

File: [public/css/filament/Physio/Pages/income-statement.css](/home/user/myproject/public/css/filament/Physio/Pages/income-statement.css)

- One of the heaviest files for light literals.
- Needs dark overrides for:
- summary stat cards
- segmented filter pills
- date range inputs
- toolbar buttons and outline buttons
- modal shells and popovers
- donut chart cards and legend wrappers
- tables, headers, row hover, action buttons
- empty states
- badges and transaction status pills

### Patients

File: [public/css/filament/Physio/Pages/patients.css](/home/user/myproject/public/css/filament/Physio/Pages/patients.css)

- Has partial dark variable support already.
- Still contains light literals for search controls, dialogs, row hover, chips, and some text states.
- Needs dark cleanup for:
- search/filter inputs
- modal/popover shells
- section dividers
- table/list row backgrounds
- empty-state and placeholder text
- badges/pills still using light backgrounds

### Settings

File: [public/css/filament/Physio/Pages/settings.css](/home/user/myproject/public/css/filament/Physio/Pages/settings.css)

- Strongly light-themed throughout.
- Needs dark overrides for:
- tab buttons
- section cards
- form inputs
- upload / toggle / segmented controls
- help text and validation text
- progress bars / meters
- status notices, warnings, destructive alerts
- subscription/account cards and footer dividers

### Subscription

File: [public/css/filament/Physio/Pages/subscription.css](/home/user/myproject/public/css/filament/Physio/Pages/subscription.css)

- Mostly custom card system with light mixes against white.
- Needs dark overrides for:
- plan cards and gradients
- current-plan highlight card
- success / failure notices
- CTA buttons and pill badges
- pricing breakdown surfaces
- comparison rows and callout boxes

### Templates

File: [public/css/filament/Physio/Pages/templates.css](/home/user/myproject/public/css/filament/Physio/Pages/templates.css)

- Light cards, white filters, light list rows, teal selection chips.
- Needs dark overrides for:
- header actions
- template cards
- filter chips and selects
- list/table headers and rows
- checked / selected state styling
- empty state shell

### Template Details

File: [public/css/filament/Physio/Pages/template-details.css](/home/user/myproject/public/css/filament/Physio/Pages/template-details.css)

- Mixed token usage with many remaining light literals.
- Needs dark overrides for:
- metadata badges
- warning / destructive pills
- detail cards and sections
- row separators
- buttons and selectable pills
- fill-state / status chips

### Exercises

File: [public/css/filament/Physio/Pages/exercises.css](/home/user/myproject/public/css/filament/Physio/Pages/exercises.css)

- Some existing physio variables, but still many white cards and light borders.
- Needs dark overrides for:
- exercise cards
- filters and search inputs
- selected-state chips
- list/detail drawers
- action buttons
- placeholder icons and muted text

### Exercise Details

File: [public/css/filament/Physio/Pages/exercise-details.css](/home/user/myproject/public/css/filament/Physio/Pages/exercise-details.css)

- Contains both white shells and alert-style states.
- Needs dark overrides for:
- sticky action bar / CTA buttons
- destructive warning blocks
- loading / image placeholder shells
- metadata chips
- content cards and gradient headers

### Appointments

File: [public/css/filament/Physio/Pages/appointments.css](/home/user/myproject/public/css/filament/Physio/Pages/appointments.css)

- Already has meaningful dark variable setup.
- Remaining work is coherence cleanup, not ground-up dark mode.
- Needs dark overrides or token hookups for:
- any controls still inheriting light literal fills
- modal / form surfaces
- status pills where light text/background assumptions remain
- table/list row hovers and input borders

### Appointments FullCalendar

File: [public/css/filament/Physio/Pages/appointments-fullcalendar.css](/home/user/myproject/public/css/filament/Physio/Pages/appointments-fullcalendar.css)

- Already has dark variable branches for the calendar system.
- Needs targeted dark cleanup for:
- surrounding card / wrapper surfaces if still white
- toolbar buttons / pills around the calendar
- list-style companion blocks outside the calendar grid
- any white popovers or detail cards rendered around FullCalendar

### Assigned Templates

File: [public/css/filament/Physio/Patient/assigned-templates.css](/home/user/myproject/public/css/filament/Physio/Patient/assigned-templates.css)

- Needs dark overrides for:
- table shell
- row striping / hover
- status pills
- filter pills and action buttons
- modal shell and preview panel

### Pain Map

File: [public/css/filament/Physio/Patient/painMap.css](/home/user/myproject/public/css/filament/Physio/Patient/painMap.css)

- Needs dark overrides for:
- form shell / filter controls
- select/input backgrounds
- active state pills
- supporting text and legends
- any white panel beneath the map UI

### Patient Appointments Chain

File: [public/css/filament/Physio/Patient/patientAppointmentsChain.css](/home/user/myproject/public/css/filament/Physio/Patient/patientAppointmentsChain.css)

- Large custom component with many literal light surfaces.
- Needs dark overrides for:
- timeline cards
- filter inputs and dropdowns
- empty states
- appointment status pills
- drawer / modal surfaces
- CTA buttons and icon buttons

### Patient Case

File: [public/css/filament/Physio/Patient/patientCase.css](/home/user/myproject/public/css/filament/Physio/Patient/patientCase.css)

- Heavy use of white cards and light tables.
- Needs dark overrides for:
- modal shell
- case cards
- table headers / rows / hover
- state badges
- search/filter controls
- selected row / accent bar treatments

### Patient Case Detail

File: [public/css/filament/Physio/Patient/patientCaseDetail.css](/home/user/myproject/public/css/filament/Physio/Patient/patientCaseDetail.css)

- This is one of the most visibly broken dark pages today.
- Needs dark overrides for:
- page background and card shells
- section separators
- all status/badge variants
- pills and chip controls
- modal / popover shells
- inputs, dropdowns, and toolbar actions
- embedded chart wrapper cards if they are white

### Patient Details

File: [public/css/filament/Physio/Patient/patientDetails.css](/home/user/myproject/public/css/filament/Physio/Patient/patientDetails.css)

- Needs dark overrides for:
- page background
- cards
- section headers / labels / empty values
- metadata pills
- info blocks and inset callouts
- action links and list rows

### Patient Medical History

File: [public/css/filament/Physio/Patient/patientMedicalHistory.css](/home/user/myproject/public/css/filament/Physio/Patient/patientMedicalHistory.css)

- Needs dark overrides for:
- page background
- cards and section headers
- tables and row hovers
- inputs and focus rings
- add-row highlights
- warnings / field errors
- document cards

### Patient Session Detail

File: [public/css/filament/Physio/Patient/patientSessionDetail.css](/home/user/myproject/public/css/filament/Physio/Patient/patientSessionDetail.css)

- Needs dark overrides for:
- section cards
- tabs / pills
- table separators
- info badges
- multi-tone section head backgrounds
- any light gradient blocks

### Patient Subjective Info

File: [public/css/filament/Physio/Patient/patientSubjectiveInfo.css](/home/user/myproject/public/css/filament/Physio/Patient/patientSubjectiveInfo.css)

- Already has a partial dark block.
- Still needs cleanup for:
- card shells using pale blue wash
- section dividers
- pills and error callouts
- inputs and destructive notices
- translucent white overlay surfaces

### Template Fillout

File: [public/css/filament/Physio/Patient/template-fillout.css](/home/user/myproject/public/css/filament/Physio/Patient/template-fillout.css)

- Needs dark overrides for:
- modal shell
- sticky header/footer surfaces
- pills / status chips
- button variants
- form controls and focus states
- table/grid boundaries
- empty values and helper copy

### Responsive Utilities

File: [public/css/filament/Physio/Patient/responsive-utils.css](/home/user/myproject/public/css/filament/Physio/Patient/responsive-utils.css)

- Utility file still includes light literal background/text/border classes.
- Needs dark overrides only where these helpers are actually used inside dark Physio content surfaces.

## 3. Files that already have partial dark support

- [public/css/filament/Physio/Pages/patients.css](/home/user/myproject/public/css/filament/Physio/Pages/patients.css)
- [public/css/filament/Physio/Pages/appointments.css](/home/user/myproject/public/css/filament/Physio/Pages/appointments.css)
- [public/css/filament/Physio/Pages/appointments-fullcalendar.css](/home/user/myproject/public/css/filament/Physio/Pages/appointments-fullcalendar.css)
- [public/css/filament/Physio/Patient/patientSubjectiveInfo.css](/home/user/myproject/public/css/filament/Physio/Patient/patientSubjectiveInfo.css)

These are not finished. They reduce the amount of work, but they still leave light backgrounds and literal page-content colors in place.

## 4. Likely token extensions needed for Phase 2

Stage A tokens cover shell/surface/text/border reasonably well, but page-content dark cleanup will likely benefit from a few extra aliases:

- `--tl-panel-card-bg-elevated`
- `--tl-panel-card-bg-muted`
- `--tl-panel-table-head-bg`
- `--tl-panel-table-row-hover`
- `--tl-panel-input-bg-muted`
- `--tl-panel-overlay-bg`
- `--tl-panel-danger-soft`
- `--tl-panel-warning-soft`
- `--tl-panel-success-soft`
- `--tl-panel-empty-text`

These should be dark-only additions for this pass. White-theme page coverage remains out of scope.

## Stop gate

Do not proceed to implementation until Najdi signs off on:

- the SPA persistence fix approach
- the dark-only page coverage scope
- any token additions needed for page surfaces
