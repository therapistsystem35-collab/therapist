# Patient Sidebar Label Truncation Recon

Date: 2026-08-25

## Scope

Read-only Phase 1 recon for the Patient-facing Filament panel at `/patient-dashboard`.
No implementation changes were made.

## Navigation Rendering

- Patient panel provider: `app/Providers/Filament/PatientPanelProvider.php:35-49`
  - Panel id is `patient`.
  - Path is `patient-dashboard`.
  - Filament's built-in topbar/navigation are disabled with `->topbar(false)` and `->navigation(false)`.
- Patient custom shell: `resources/views/filament/patient/laralcn/shell-open.blade.php:64-101`
  - Reads navigation with `Filament::getNavigation()` at `resources/views/filament/patient/laralcn/shell-open.blade.php:17`.
  - Opens the shared LaralCN sidebar at `resources/views/filament/patient/laralcn/shell-open.blade.php:75`.
  - Includes the shared nav partial at `resources/views/filament/patient/laralcn/shell-open.blade.php:85-90`.
- Shared nav partial: `resources/views/filament/shared/laralcn/sidebar-nav-groups.blade.php`
  - Used by both Patient and Physio shells.
  - Outputs full labels directly as `<span>{{ $label }}</span>` in both grouped and ungrouped paths:
    - Grouped path: `resources/views/filament/shared/laralcn/sidebar-nav-groups.blade.php:61-80`
    - Ungrouped path: `resources/views/filament/shared/laralcn/sidebar-nav-groups.blade.php:108-127`
  - No `Str::limit()`, `substr()`, first-letter abbreviation, or other server-side label shortening is present in this partial.

## Physio Comparison

- Physio panel uses the same shared nav partial:
  - `resources/views/filament/physio/laralcn/shell-open.blade.php:95-100`
- Both panels use the same sidebar component:
  - `resources/views/components/laralcn/sidebar/index.blade.php:26-40`
- Key structural difference found in CSS:
  - Physio only adjusts menu-button typography/active states at `public/css/filament/Physio/laralcn-sidebar.css:136-149`.
  - Patient also adds a collapsed-state forced size rule at `public/css/filament/Patient/laralcn-sidebar.css:689-694`.

## CSS Findings

The shared menu-button component includes full-width layout in expanded state, plus collapsed-state Tailwind group variants:

- `resources/views/components/laralcn/sidebar/menu-button.blade.php:10-11`
  - Base classes include `w-full`, `overflow-hidden`, `[&>span:last-child]:truncate`, `group-data-[collapsible=icon]:size-8!`, and `group-data-[collapsible=icon]:p-2`.

The Patient stylesheet adds a second collapsed-state button clamp:

- `public/css/filament/Patient/laralcn-sidebar.css:689-694`
  - `.patient-laralcn-shell .group[data-collapsible='icon'] [data-sidebar='menu-button']`
  - Forces `width: 44px !important`, `height: 44px !important`, `min-width: 44px`, `min-height: 44px`.

Because the menu button has `overflow-hidden` and the label span has truncate styling, any case where `data-collapsible="icon"` is active while the visible/sidebar frame appears expanded will clip the full label inside a 44px button. With the icon occupying the first part of the row, the visible remainder can look like a single stray label character (`H`, `T`, `F`) instead of the full label.

No Patient-specific `.fi-sidebar-item-label` or `.fi-sidebar-nav-item` override was found as the rendering path does not use the default Filament sidebar. The relevant classes are the custom LaralCN `[data-sidebar='menu-button']` selectors.

## Livewire / Alpine State

The sidebar component binds the desktop collapsed marker directly from Alpine state:

- `resources/views/components/laralcn/sidebar/index.blade.php:26-29`
  - `x-bind:data-state="state"`
  - `x-bind:data-collapsible="state === 'collapsed' ? '{{ $collapsible }}' : ''"`

The state provider reads/writes a panel-specific cookie and localStorage key:

- `resources/views/filament/shared/laralcn/sidebar-provider-data.blade.php:1-44`
  - `state` is derived from `open`.
  - `init()` can override initial server cookie state from `localStorage`.
- Patient shell passes `patient_sidebar_state`:
  - `resources/views/filament/patient/laralcn/shell-open.blade.php:54-72`
- Physio shell passes `sidebar_state`:
  - `resources/views/filament/physio/laralcn/shell-open.blade.php:64-82`

I could not inspect the authenticated rendered DOM via unauthenticated curl: `http://127.0.0.1:8080/patient-dashboard` returned `302 Found` to `/login`. From the Blade path, the server-rendered text is full. The one-character symptom is therefore a CSS/state visual clip, not DOM-level text truncation.

The screenshots show the issue across Patient pages rather than as a single transition frame, so the strongest hypothesis is a persistent collapsed marker/width mismatch rather than a momentary collapse animation capture.

## Responsive / Container Queries

No Patient sidebar container-query rule was found that abbreviates labels or intentionally switches expanded labels to first-letter text.

The active collapsed behavior comes from:

- Tailwind group-data classes in `resources/views/components/laralcn/sidebar/menu-button.blade.php:11`
- Patient-specific collapsed-state CSS in `public/css/filament/Patient/laralcn-sidebar.css:689-694`
- Alpine `data-collapsible` state binding in `resources/views/components/laralcn/sidebar/index.blade.php:26-29`

## Theme Token Leakage

The Physio `--tl-panel-*` token layer is scoped to `.fi-panel-physio`:

- `public/css/filament/Physio/theme-tokens.css:4-71`
- Theme variants are also scoped to `.fi-panel-physio`:
  - `public/css/filament/Physio/theme-tokens.css:73-75`
  - `public/css/filament/Physio/theme-tokens.css:77-126`
  - `public/css/filament/Physio/theme-tokens.css:128-192`

Patient styles do not import `css/filament/Physio/theme-tokens.css`:

- `resources/views/filament/patient/styles.blade.php:1-12`

Current Patient sidebar CSS uses its own `--pt-panel-*` variables in `public/css/filament/Patient/laralcn-sidebar.css:3-60`, not `--tl-panel-*`. So the Physio `--tl-panel-*` layer is not leaking into the Patient panel through the stylesheet import path.

## Root Cause Hypothesis

This is CSS-level visual clipping.

The full labels are present in the shared nav Blade. The visual truncation is caused when Patient's collapsed-sidebar selectors apply to menu buttons while the sidebar frame still appears expanded. The most suspicious selector is the Patient-only forced 44px rule:

- `public/css/filament/Patient/laralcn-sidebar.css:689-694`

That rule combines with:

- `overflow-hidden` on the shared menu button
- `[&>span:last-child]:truncate` on the label span
- `group-data-[collapsible=icon]:size-8!` in the shared Tailwind classes

Physio does not have the Patient-only forced 44px menu-button override, which matches the report that Physio does not show this specific one-letter clipping.

## Proposed Minimal Fix

After approval, keep the fix scoped to Patient sidebar CSS unless live browser inspection proves the Alpine state itself is wrong.

Preferred minimal CSS fix:

- Remove or narrow the Patient-only rule at `public/css/filament/Patient/laralcn-sidebar.css:689-694` so it only affects the truly collapsed icon rail.
- Add an expanded-state safeguard for Patient nav buttons/labels, for example:
  - when the Patient sidebar group is not `data-collapsible="icon"`, force `[data-sidebar='menu-button']` back to full width and visible label flow.

If browser inspection shows `data-collapsible="icon"` remains set while the sidebar panel width is expanded, fix the Patient state synchronization instead so the DOM state and visual width cannot disagree.

No shared Blade truncation helper needs correction based on this recon.

## Stop Gate

STOP HERE. No implementation was performed. Awaiting explicit approval for Phase 2.
