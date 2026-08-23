# Physio Panel Theme System Recon

Date: 2026-08-23
Scope: Physio panel only, plus Admin comparison points needed for the white-theme reference
Phase: Recon only

## Executive summary

- Physio is already using a custom panel shell and custom CSS stack, not stock Filament chrome.
- Filament panel config does use `->colors()` for primary/success, but the visible look is driven mostly by custom CSS and custom Blade shell markup.
- Filament built-in dark mode is not enabled anywhere relevant to this pilot: both Physio and Admin explicitly call `->darkMode(false)`.
- Physio already has a small client-side preference layer (`public/js/filament/physio-ui-prefs.js` + `App\Core\Support\PhysioUiPrefs`) for cookies/localStorage, but there is no existing persisted theme preference in `users` or `therapist_profiles`.
- Admin's "white" look is not just "default Filament". It is a custom white shell implemented with Admin-specific CSS tokens and a custom LaralCN sidebar/header shell.
- Chart.js colors are currently hardcoded inline in Blade `@script` blocks; a theme switch will need chart re-theming as well as CSS tokenization.
- Live theme switching is realistic in SPA mode if we drive CSS via root class/attribute and dispatch a custom chart/widget refresh event. A full reload is not strictly required, but initial-paint correctness still needs an early bootstrap script.

## 1. Physio panel styling surface inventory

### 1.1 Panel provider and shell entry points

Primary provider:

- `app/Providers/Filament/PhysioPanelProvider.php`

Relevant provider behavior:

- Uses Filament panel id/path: `physio` / `physio-dashboard`
- Uses Filament color map:
  - `primary => #1A6B9E`
  - `success => #1A6B9E`
- Explicitly disables Filament dark mode: `->darkMode(false)`
- Disables stock topbar and navigation: `->topbar(false)`, `->navigation(false)`
- Runs in SPA mode: `->spa()`
- Mounts custom chrome via render hooks:
  - `HEAD_START`: CSP bootstrap, Physio CSS gate, Physio UI prefs script
  - `STYLES_AFTER`: `resources/views/filament/physio/styles.blade.php`
  - `LAYOUT_START` / `LAYOUT_END`: custom LaralCN shell
  - `SCRIPTS_AFTER`: Physio panel scripts

Visible Physio header/sidebar shell:

- `resources/views/filament/physio/laralcn/shell-open.blade.php`
- This is the real topbar/profile-button implementation for the Physio panel.

Current profile button location:

- In `resources/views/filament/physio/laralcn/shell-open.blade.php`
- The visible profile dropdown is the `x-laralcn.dropdown-menu` inside:
  - `.physio-laralcn-shell__header-account`

### 1.2 Panel-scoped Physio CSS/theme files

Always-loaded Physio shell/theme files:

- `resources/views/filament/physio/styles.blade.php`
- `public/css/filament/Physio/physio-panel.css`
- `public/css/filament/Physio/laralcn-sidebar.css`
- `public/css/filament/Physio/Pages/dashboard.css`
- `public/css/filament/Physio/Patient/patientCaseDetail.css`
- shared head includes also load breadcrumb/search/nationality/loading/sidebar-account styles

Page-level Physio styles loaded directly by views:

- `public/css/filament/Physio/Pages/analytics.css`
- `public/css/filament/Physio/Pages/appointments.css`
- `public/css/filament/Physio/Pages/appointments-fullcalendar.css`
- `public/css/filament/Physio/Pages/exercises.css`
- `public/css/filament/Physio/Pages/exercise-details.css`
- `public/css/filament/Physio/Pages/income-statement.css`
- `public/css/filament/Physio/Pages/patients.css`
- `public/css/filament/Physio/Pages/settings.css`
- `public/css/filament/Physio/Pages/subscription.css`
- `public/css/filament/Physio/Pages/templates.css`
- `public/css/filament/Physio/Pages/template-details.css`
- `public/css/filament/Physio/Patient/patientCase.css`
- `public/css/filament/Physio/Patient/patientDetails.css`
- `public/css/filament/Physio/Patient/patientMedicalHistory.css`
- `public/css/filament/Physio/Patient/patientAppointmentsChain.css`
- `public/css/filament/Physio/Patient/patientSessionDetail.css`
- `public/css/filament/Physio/Patient/patientSubjectiveInfo.css`
- `public/css/filament/Physio/Patient/painMap.css`
- `public/css/filament/Physio/Patient/assigned-templates.css`
- `public/css/filament/Physio/Patient/template-fillout.css`
- `public/css/filament/Physio/Patient/responsive-utils.css`

### 1.3 Hardcoded colors vs current token usage by surface

#### Sidebar

Main files:

- `public/css/filament/Physio/physio-panel.css`
- `public/css/filament/Physio/laralcn-sidebar.css`

Current state:

- Tokenized at the shell level, but token values are hardcoded teal/white literals.
- `physio-panel.css` defines shell tokens such as:
  - `--physio-primary`
  - `--physio-primary-hover`
  - `--physio-text`
  - `--physio-surface`
  - `--physio-border`
  - `--physio-status-*`
- `laralcn-sidebar.css` defines another token layer for the custom sidebar shell:
  - `--sidebar-*`
  - `--primary`
  - `--background`
  - `--foreground`
  - `--border`
- Sidebar still contains hardcoded literals in token declarations and a few direct rules:
  - gradient frame colors
  - white ring/shadow literals
  - white text literals

Assessment:

- Sidebar is the closest thing to a theme-ready surface today.
- It already runs on CSS variables, but the token vocabulary is Physio-specific and still anchored to teal values.

#### Topbar / header

Main files:

- `resources/views/filament/physio/laralcn/shell-open.blade.php`
- `public/css/filament/Physio/laralcn-sidebar.css`

Current state:

- Topbar is custom markup, not Filament stock topbar.
- Layout is custom and tokenized via the LaralCN shell variables.
- Avatar fallback is hardcoded teal in Blade:
  - `fallback-class="bg-[#1A6B9E] text-white"`

Assessment:

- Header chrome mostly follows shell variables.
- The profile button is custom, so the selector can be added beside it without touching Filament internals.

#### Cards / surfaces

Main files with many literals:

- `public/css/filament/Physio/Pages/analytics.css`
- `public/css/filament/Physio/Pages/income-statement.css`
- `public/css/filament/Physio/Pages/settings.css`
- `public/css/filament/Physio/Patient/patientCaseDetail.css`
- `public/css/filament/Physio/Pages/patients.css`

Current state:

- Heavy use of hardcoded `#fff`, `#f9fafb`, `#e5e7eb`, `#111827`, `#374151`, `#6b7280`, teal accents, and status colors.
- `patients.css` is mixed: it consumes some `--physio-*` tokens but still contains many direct literals.
- `analytics.css`, `settings.css`, `income-statement.css`, and `patientCaseDetail.css` are mostly literal-driven.

Assessment:

- Cards and general page surfaces are the largest theme-refactor area.
- White and dark themes will need a broader token layer, not just provider `->colors()`.

#### Tables

Main files:

- `public/css/filament/Physio/Pages/patients.css`
- `public/css/filament/Physio/Pages/income-statement.css`
- `public/css/filament/Physio/Patient/patientCaseDetail.css`
- some page-specific tables in `subscription.css`, `exercise-details.css`, `patientSessionDetail.css`

Current state:

- Table headers, borders, row hover states, empty states, and inline status chips are mostly hardcoded.
- Income Statement especially uses many direct surface/border/text values.

Assessment:

- Tables are not theme-ready yet.
- They will need tokenized background, border, muted text, hover, divider, and emphasis colors.

#### Badges / status colors

Main files:

- `public/css/filament/Physio/physio-panel.css`
- `public/css/filament/Physio/Pages/appointments-fullcalendar.css`
- `public/css/filament/Physio/Patient/patientCaseDetail.css`
- `public/css/filament/Physio/Pages/income-statement.css`
- `public/css/filament/Physio/Pages/patients.css`

Current state:

- Some status values are tokenized in `physio-panel.css`:
  - active / hold / closed
- Appointments FullCalendar uses page-scoped status tokens for scheduled/completed/missed/cancelled.
- Patient case detail badges are still hardcoded literal colors.
- Patients/Income Statement include several literal badges/chips.

Assessment:

- Status color semantics already exist conceptually, but they are split across multiple token systems and hardcoded page styles.

#### Buttons

Main files:

- `public/css/filament/Physio/Patient/patientCaseDetail.css`
- `public/css/filament/Physio/Pages/analytics.css`
- `public/css/filament/Physio/Pages/income-statement.css`
- `public/css/filament/Physio/Pages/patients.css`

Current state:

- Shared `.pcd-btn` system is reused broadly, but its underlying palette is still Physio-blue biased.
- Many page-specific buttons use hardcoded teal/white/gray literals.
- Admin already remaps shared button tokens from Physio blue to Admin blue in `public/css/filament/Admin/admin-panel.css`.

Assessment:

- Buttons can be brought under theme control, but shared button tokens need to move from Physio naming toward panel-agnostic naming.

## 2. Filament 4 theming / dark mode audit

### Confirmed usage

- `->colors()` is in use in panel providers.
- `->darkMode(false)` is explicitly set on:
  - `app/Providers/Filament/PhysioPanelProvider.php`
  - `app/Providers/Filament/AdminPanelProvider.php`
  - `app/Providers/Filament/PatientPanelProvider.php`

### What is not in use

- Filament built-in dark mode switching is not active.
- The visible Physio/Admin shell is not the stock Filament shell.
- The project is not relying on a simple Filament theme file alone.

### Important nuance

- There are many custom `.dark ...` CSS branches already present across Physio and Admin CSS.
- That means custom dark styling has already been partially authored at the CSS level.
- But because the providers disable Filament dark mode, any actual dark-mode toggle would need to be app-driven, not delegated to Filament defaults.

Bottom line:

- Built-in Filament theming is only lightly used for base palette values.
- The real implementation is custom CSS + custom shell + custom page styles.

## 3. Admin "white" reference audit

### What makes Admin visually white today

Admin is not white because it lacks customization. Admin is white because it has its own custom white shell and white surface tokens.

Key files:

- `app/Providers/Filament/AdminPanelProvider.php`
- `resources/views/filament/admin/styles.blade.php`
- `resources/views/filament/admin/laralcn/shell-open.blade.php`
- `public/css/filament/Admin/admin-panel.css`
- `public/css/filament/Admin/laralcn-sidebar.css`

### Admin shell characteristics

`public/css/filament/Admin/admin-panel.css`:

- `--admin-surface: #ffffff`
- `--admin-text: #0f172a`
- `--admin-border: #e5e7eb`
- main background `#f8fafc`
- custom header/sidebar/page-shell spacing

`public/css/filament/Admin/laralcn-sidebar.css`:

- `--sidebar: #f8fafc`
- `--background: #ffffff`
- `--foreground: #0f172a`
- `--sidebar-accent: #e8eef7`
- `--primary: #3e6ab3`

`resources/views/filament/admin/laralcn/shell-open.blade.php`:

- white header container
- custom search positioning
- custom profile/avatar button
- fallback avatar uses Admin blue, not Physio teal:
  - `bg-[#3E6AB3] text-white`

### Admin conclusion

- The desired Physio white theme should copy the Admin shell/surface model, not just remove teal from the provider.
- Matching Admin means matching:
  - white header
  - white/near-white content surfaces
  - pale sidebar
  - neutral borders
  - Admin-style primary/accent remapping

## 4. Chart.js audit

### Physio Chart.js instances found

#### A. Analytics page

File:

- `resources/views/filament/physio/pages/analysis.blade.php`

Charts:

1. `chart-booked-vs-completed`
   - type: line
   - Booked border: `#1a6b9e`
   - Booked fill: `rgba(55,138,221,0.08)`
   - Completed border: `#155a7f`
   - Completed fill: `rgba(45,184,154,0.08)`

2. `chart-appointment-status`
   - type: doughnut
   - colors: `['#155a7f', '#e24b4a', '#d1d5db', '#1a6b9e']`

3. `chart-cases-opened-closed`
   - type: bar
   - Opened: `#155a7f`
   - Closed: `#1a6b9e`

4. `chart-peak-hours`
   - type: bar
   - peak bar: `#f59e0b`
   - non-peak bars: `#155a7f`

5. `chart-body-areas`
   - type: horizontal bar
   - bars: `#1a6b9e`

6. `chart-case-severity`
   - type: doughnut
   - colors: `['#155a7f', '#f59e0b', '#e24b4a']`

7. `chart-busiest-days`
   - type: bar
   - same peak/non-peak logic as peak-hours:
     - peak unique max: `#f59e0b`
     - otherwise `#155a7f`

Other chart defaults in same file:

- global chart font color: `#888780`
- y-grid: `rgba(0,0,0,0.06)`
- axes mostly grid/border suppressed

Implementation notes:

- Existing implementation already destroys/recreates charts safely.
- Uses idle/IntersectionObserver mounting to protect INP.
- Uses `wire:ignore` and explicit rebuild logic already.

#### B. Income Statement page

File:

- `resources/views/filament/physio/pages/finance/income-statement.blade.php`

Charts:

1. `is-chart-series`
   - type: line
   - Revenue border: `#155a7f`
   - Revenue fill: `rgba(45,184,154,0.08)`
   - Expenses border: `#e07b54`
   - Expenses fill: `rgba(224,123,84,0.08)`
   - y-grid: `rgba(0,0,0,0.05)`

2. `is-chart-donut`
   - type: doughnut
   - palette:
     - `#1a6b9e`
     - `#155a7f`
     - `#f59e0b`
     - `#e07b54`
     - `#8b5cf6`
     - `#ec4899`
     - `#14b8a6`
     - `#6366f1`
     - `#f97316`
     - `#84cc16`
   - donut border: `#ffffff`

Implementation notes:

- Existing `buildCharts()`/destroy/rebuild pattern already handles Livewire re-init safely.
- Theme parameter is technically easy to add without breaking the current `wire:ignore` fix.
- Better option than passing raw colors from PHP: derive colors from CSS vars or a small JS theme map when rebuilding.

#### C. Subscription overview partial

File:

- `resources/views/filament/physio/pages/partials/subscription-overview.blade.php`

Chart:

1. `physio-usage-patients-chart`
   - type: line
   - border: `#1a6b9e`
   - fill: `rgba(26, 107, 158, 0.08)` via helper
   - x/y tick color: `#94a3b8`
   - y-grid: `rgba(148, 163, 184, 0.2)`

### Per-theme chart changes needed

For all Chart.js surfaces, per-theme theming will need:

- dataset stroke/fill colors
- axis/tick text color
- gridline color
- tooltip background/text/border
- donut border color
- legend/annotation text where applicable
- peak/non-peak highlight colors

Recommendation:

- Do not keep chart colors as inline literals.
- Centralize them in a JS theme resolver that reads CSS vars or a root theme key.
- Existing `buildCharts()` functions can accept a theme argument, but reading from CSS vars at rebuild time is lower-friction and keeps Blade payloads clean.

## 5. Storage and switching mechanism

### Existing persisted preference surface

Existing non-theme Physio preferences:

- `public/js/filament/physio-ui-prefs.js`
- `app/Core/Support/PhysioUiPrefs.php`

Current persisted values are cookie/localStorage based:

- calendar view
- analytics default period
- various accordion/open-state preferences

### Existing database candidates checked

Checked:

- `users` table
- `therapist_profiles` table
- Physio-specific settings structures

Findings:

- No existing theme column
- No existing general-purpose Physio preferences JSON column
- No existing therapist UI settings table

Relevant existing Physio-owned persistence:

- `therapist_profiles.currency`
- `therapist_profiles.lbp_rate`

### Recommended persistence location

Recommended:

- Add a dedicated Physio-only preference column on `therapist_profiles`
- Suggested name: `panel_theme`

Why this is the cleanest fit for this pilot:

- The preference is therapist-owned, not patient/admin-owned.
- `therapist_profiles` is already the place for therapist-specific panel-level preferences.
- The pilot is explicitly Physio-only, so putting it on `users` would over-generalize too early.
- It avoids inventing a generic settings subsystem before we know Admin/Patient will adopt it.

Recommended values:

- `colored`
- `white`
- `dark`

### DDD / audit recommendation

For implementation, prefer a dedicated Physio theme preference flow:

- Action
  - `UpdateTherapistPanelThemeAction`
- Service
  - `TherapistPreferenceService` or `TherapistUiPreferenceService`
- Repository
  - `TherapistProfileRepository` extension or a focused preference repository

Audit recommendation:

- Log theme changes through `IAuditLogService`
- Proposed action key:
  - `therapist.panel_theme_updated`

Trade-offs:

- `therapist_profiles.panel_theme`
  - Pros: scoped correctly, simple, matches current Physio pilot
  - Cons: if many unrelated UI prefs appear later, column sprawl or a later migration to JSON/table may be needed
- `users.panel_theme`
  - Pros: simple if all panel types eventually share the same concept
  - Cons: wrong scope for a Physio-only pilot; user can span concerns broader than Physio
- new JSON prefs column/table now
  - Pros: future-flexible
  - Cons: extra architecture before the pilot proves out

Recon conclusion:

- For this pilot, `therapist_profiles.panel_theme` is the cleanest recommendation.

## 6. Live switch vs reload

### Can panel CSS react live?

Yes, with an important caveat.

Current CSS already contains many `.dark ...` branches. So if we toggle a root `.dark` class, much of the dark CSS can react immediately without a page reload.

What does not exist yet:

- a shared `data-theme` contract
- a complete token layer for three themes
- a unified event that tells charts/theme-sensitive widgets to rebuild

### Best technical direction

Recommended mechanism:

1. Set a root theme marker on `html` or the Physio shell root
   - `data-theme="colored|white|dark"`
2. For dark compatibility, either:
   - also toggle `.dark`, or
   - refactor current `.dark` selectors to use `[data-theme="dark"]`
3. On switch:
   - update DOM state immediately
   - persist preference asynchronously
   - dispatch a custom event for charts/widgets to rebuild

### Is full reload required?

Not required for the actual switch.

Why live switch is realistic:

- Physio is already SPA-enabled.
- The visible topbar is custom Blade/Alpine shell markup.
- `HEAD_START` already injects `ui-prefs-script.blade.php`, which is the right early bootstrap slot for initial theme state.
- Current chart builders already tolerate destroy/rebuild cycles.

What still needs early bootstrap even with live switching:

- initial paint theme
- SSR/first-request correctness
- avoiding a flash of the wrong theme during hydration/navigation

Practical recommendation:

- live switch for user interaction
- early head bootstrap for initial theme class/attribute
- no forced reload unless Najdi prefers the lower-risk first implementation path

## 7. Selector insertion point

### Actual visible insertion point

Best insertion point for the pilot:

- `resources/views/filament/physio/laralcn/shell-open.blade.php`
- place the selector as a sibling immediately before `.physio-laralcn-shell__header-account`

Why:

- This is the real visible topbar row.
- The profile button already lives here.
- This avoids touching unrelated Filament topbar behavior that is hidden by the LaralCN shell.

### Filament hook answer

If this panel were using the stock topbar, the likely hook candidates would be:

- `PanelsRenderHook::GLOBAL_SEARCH_AFTER`
- `PanelsRenderHook::TOPBAR_END`

But for the visible Physio chrome today, those are secondary because the stock topbar is hidden when the LaralCN shell is active.

Recon conclusion:

- The correct practical insertion point is the custom Physio shell header, not a stock Filament topbar hook.

## 8. Proposed draft token list

Starting draft only, not final:

- `--tl-panel-bg`
- `--tl-panel-surface`
- `--tl-panel-surface-alt`
- `--tl-panel-surface-muted`
- `--tl-panel-text`
- `--tl-panel-text-muted`
- `--tl-panel-text-soft`
- `--tl-panel-border`
- `--tl-panel-border-strong`
- `--tl-panel-shadow`
- `--tl-panel-accent`
- `--tl-panel-accent-hover`
- `--tl-panel-accent-soft`
- `--tl-panel-accent-contrast`
- `--tl-panel-sidebar-bg`
- `--tl-panel-sidebar-text`
- `--tl-panel-sidebar-border`
- `--tl-panel-sidebar-accent`
- `--tl-panel-topbar-bg`
- `--tl-panel-topbar-border`
- `--tl-panel-input-bg`
- `--tl-panel-input-text`
- `--tl-panel-input-border`
- `--tl-panel-input-ring`
- `--tl-panel-card-bg`
- `--tl-panel-card-border`
- `--tl-panel-table-row-hover`
- `--tl-panel-badge-bg`
- `--tl-panel-badge-text`
- `--tl-panel-chart-grid`
- `--tl-panel-chart-text`
- `--tl-panel-chart-tooltip-bg`
- `--tl-panel-chart-tooltip-text`
- `--tl-panel-status-success-bg`
- `--tl-panel-status-success-text`
- `--tl-panel-status-warning-bg`
- `--tl-panel-status-warning-text`
- `--tl-panel-status-danger-bg`
- `--tl-panel-status-danger-text`
- `--tl-panel-status-neutral-bg`
- `--tl-panel-status-neutral-text`

Theme-specific aliases likely still needed:

- `--tl-panel-theme-colored-accent`
- `--tl-panel-theme-white-accent`
- `--tl-panel-theme-dark-accent`

## 9. Stop-gate recommendations for Najdi

Items to confirm before implementation:

1. Token strategy
   - Prefer a new panel-agnostic `--tl-panel-*` token layer instead of expanding `--physio-*`

2. Storage approach
   - Prefer `therapist_profiles.panel_theme`

3. Switching mechanism
   - Prefer live switch with early bootstrap, not reload-only

4. Selector placement
   - Prefer insertion in `resources/views/filament/physio/laralcn/shell-open.blade.php`, beside the existing profile button

## Appendix: key files reviewed

- `app/Providers/Filament/PhysioPanelProvider.php`
- `app/Providers/Filament/AdminPanelProvider.php`
- `resources/views/filament/physio/styles.blade.php`
- `resources/views/filament/admin/styles.blade.php`
- `resources/views/filament/physio/laralcn/shell-open.blade.php`
- `resources/views/filament/admin/laralcn/shell-open.blade.php`
- `resources/views/vendor/filament-panels/livewire/topbar.blade.php`
- `resources/views/filament/physio/ui-prefs-script.blade.php`
- `public/js/filament/physio-ui-prefs.js`
- `app/Core/Support/PhysioUiPrefs.php`
- `public/css/filament/Physio/physio-panel.css`
- `public/css/filament/Physio/laralcn-sidebar.css`
- `public/css/filament/Admin/admin-panel.css`
- `public/css/filament/Admin/laralcn-sidebar.css`
- `public/css/filament/Physio/Pages/analytics.css`
- `public/css/filament/Physio/Pages/appointments-fullcalendar.css`
- `public/css/filament/Physio/Pages/income-statement.css`
- `public/css/filament/Physio/Pages/patients.css`
- `public/css/filament/Physio/Pages/settings.css`
- `public/css/filament/Physio/Patient/patientCaseDetail.css`
- `resources/views/filament/physio/pages/analysis.blade.php`
- `resources/views/filament/physio/pages/finance/income-statement.blade.php`
- `resources/views/filament/physio/pages/partials/subscription-overview.blade.php`
- `app/Domains/Users/Models/User.php`
- `app/Domains/Therapists/Models/TherapistProfile.php`
- `database/migrations/0001_01_01_000000_create_users_table.php`
- `database/migrations/2026_04_29_000001_create_therapist_profiles_table.php`
