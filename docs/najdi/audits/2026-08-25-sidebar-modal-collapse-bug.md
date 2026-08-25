# Sidebar / Modal Collapse Recon - Physio Panel

Date: 2026-08-25

Scope: read-only recon plus this audit note. No implementation was made.

## Executive Finding

There are two separate bugs/risk areas:

1. Collapsed-sidebar logo/icon overlap is a CSS specificity/cascade issue in the Physio LaralCN branding rules, most visible in the `white` theme. The Blade intentionally renders both full logo variants and compact icon variants; CSS is supposed to hide the full logo in icon-collapsed state.

2. The reported New Case severity click collapse most likely came from a Livewire request/re-render path in `HEAD`: severity buttons used `wire:click.prevent="$set(...)"`. Current working tree already contains an uncommitted mitigation that changes severity to local Alpine state plus `$wire.set('caseForm.severity', selectedSeverity, false)`, which avoids an immediate Livewire request. In the current working tree, I did not find a document/window click handler or `click.outside` handler that should collapse the desktop sidebar from a modal click.

Runtime click reproduction was not completed because the workspace has no Playwright/Puppeteer/Selenium/browser driver installed. The local app was reachable at `http://127.0.0.1:8080/login`, and Docker/container read-only checks confirmed demo patient data exists, but I did not perform a real browser click sequence.

## Sidebar State Owner

The Physio panel replaces native Filament chrome with a custom LaralCN shell:

- `app/Providers/Filament/PhysioPanelProvider.php:149`
  Registers `filament.physio.laralcn.shell-open` at `LAYOUT_START`.
- `app/Providers/Filament/PhysioPanelProvider.php:150`
  Registers `filament.physio.laralcn.shell-close` at `LAYOUT_END`.
- `resources/views/filament/physio/laralcn/shell-open.blade.php:74`
  Starts `<div class="physio-laralcn-shell" data-physio-laralcn-shell ...>`.
- `resources/views/filament/physio/laralcn/shell-open.blade.php:78`
  Defines the sidebar provider `x-data`.
- `resources/views/filament/shared/laralcn/sidebar-provider-data.blade.php:6`
  `open` is the desktop sidebar state.
- `resources/views/filament/shared/laralcn/sidebar-provider-data.blade.php:11`
  `state` is derived as `expanded` or `collapsed`.

Desktop state is written/read here:

- Initial server cookie read: `resources/views/filament/physio/laralcn/shell-open.blade.php:64-67`, cookie name `sidebar_state`.
- Initial client localStorage read: `resources/views/filament/shared/laralcn/sidebar-provider-data.blade.php:30-34`, key `sidebar_state_desktop_open`.
- Desktop/mobile toggle method: `resources/views/filament/shared/laralcn/sidebar-provider-data.blade.php:12-15`.
- Persist on change: `resources/views/filament/shared/laralcn/sidebar-provider-data.blade.php:43-48`, writes both cookie and localStorage.
- Keyboard shortcut: `resources/views/filament/shared/laralcn/sidebar-provider-data.blade.php:53-58`, `Ctrl/Cmd+B`.
- Header trigger: `resources/views/components/laralcn/sidebar/trigger.blade.php:10`, `@click="toggleSidebar()"`.
- Sidebar rail trigger: `resources/views/components/laralcn/sidebar/rail.blade.php:10-11`, `@click="toggleSidebar()"`.

I did not find a custom desktop global click listener that closes this custom sidebar. Mobile only has expected off-canvas close handlers:

- `resources/views/components/laralcn/sidebar/index.blade.php:50`, Escape closes `openMobile`.
- `resources/views/components/laralcn/sidebar/index.blade.php:56`, mobile overlay click closes `openMobile`.

Native Filament still registers its own `Alpine.store("sidebar", ...)` in built Filament JS, but the custom LaralCN sidebar does not use that store. The relevant native store search hit is in `public/js/filament/filament/app.css`/bundled assets, not first-party LaralCN state.

## Collapsed Branding Markup And CSS

Markup:

- `resources/views/filament/shared/laralcn/sidebar-brand-button.blade.php:40-60`
  Renders full logo image(s).
- `resources/views/filament/shared/laralcn/sidebar-brand-button.blade.php:61-84`
  Renders compact icon image(s).

This is intentional variant markup, not a duplicated Blade bug.

Shared CSS intends the collapsed rail to hide wordmarks and show compact icons:

- `public/css/filament/shared/dashboard-brand-logo.css:100-108`
  Full logo default display.
- `public/css/filament/shared/dashboard-brand-logo.css:110-115`
  Icon default hidden.
- `public/css/filament/shared/dashboard-brand-logo.css:135-140`
  In `[data-collapsible='icon']`, logo hidden and icon shown.

Physio-specific white-theme rules are the problem area:

- `public/css/filament/Physio/laralcn-sidebar.css:163-177`
  White theme hides dark logo and sets light logo to `display: block`.
- `public/css/filament/Physio/laralcn-sidebar.css:179-181`
  Current working tree tries to hide the light logo under `[data-collapsible='icon']`, but the selector is less specific than `html[data-theme='white'] .physio-laralcn-shell .laralcn-sidebar-brand-logo--on-light`.
- `public/css/filament/Physio/laralcn-sidebar.css:196-198`
  White theme also shows the light compact icon under collapsed state.

Result: in white theme collapsed state, the full light logo can remain visible while the compact light icon is also displayed. Recommended fix is to add a more specific collapsed white-theme override, e.g. target `html[data-theme='white'] .physio-laralcn-shell [data-collapsible='icon'] .laralcn-sidebar-brand-logo--on-light` with `display: none`, and ideally a panel-scoped collapsed rule that hides all `.laralcn-sidebar-brand-logo` variants before showing exactly one icon variant.

## New Case Modal Trace

New Case modal:

- `resources/views/filament/physio/patients/partials/create-case-modal.blade.php:1-9`
  Uses shared `<x-form-modal>`.
- No `teleport` prop is passed, so it does not use `x-teleport="body"` in current source.
- `resources/views/components/form-modal.blade.php:37-39`
  Teleport only happens when the component prop `teleport` is truthy.
- `resources/views/components/form-modal.blade.php:55`
  Backdrop click uses `x-on:click.self`.
- `resources/views/components/form-modal.blade.php:58`
  Modal window has both `wire:click.stop` and `x-on:click.stop`.
- `public/css/filament/form-modal.css:32-50`
  `.tm-overlay` is fixed, `z-index: 9999`, and receives pointer events only when `.is-open`.

Severity buttons:

- Current working tree: `resources/views/filament/physio/patients/partials/case-form-fields.blade.php:272-296`.
- They now use local Alpine `selectedSeverity`, `x-on:click.stop`, and `$wire.set('caseForm.severity', selectedSeverity, false)`.
- They do not touch a sidebar store/key.
- They only call `newCaseDraftQueueSave($wire)` / `editCaseDraftQueueSave($wire)` if those mixin methods exist.

Important `HEAD` difference:

- `HEAD` used `wire:click.prevent="$set('caseForm.severity', ...)` on the same severity buttons.
- That would send a Livewire request and could trigger a page/component morph.
- Given the sidebar provider initializes from `sidebar_state` cookie and `sidebar_state_desktop_open` localStorage, a Livewire-driven remount or stale persisted state could visually reset the sidebar to collapsed even though no sidebar click occurred.

Backdrop click:

- Current backdrop close path is Alpine-only for New Case: `x-on:click.self="{{ $escapeAction }}"`.
- With `alpine-close-method="newCaseDraftAccidentalClose($wire)"`, the close method flushes the in-memory draft and sets `createCaseModalOpen = false`; it does not call a Livewire reset.
- I did not find a source-level reason for a pure backdrop click to collapse desktop sidebar in the current working tree unless it coincides with a broader remount/navigation, stale persisted state, or the sidebar had already collapsed from a previous Livewire action.

## Shared / Global Click-Outside Search

Relevant first-party `click.outside` / `mousedown.outside` handlers found:

- Patient profile overflow menu: `resources/views/filament/physio/patients/profile.blade.php:317-331`.
- Case typeahead dropdowns: `resources/views/filament/physio/patients/partials/case-form-fields.blade.php:82`, `:137`, `:208`.
- Add/assign/template/appointment dropdowns use local `open = false` in their own Alpine scopes.
- Shared dropdown menu: `resources/views/components/laralcn/dropdown-menu.blade.php:19-20`.
- Shared form modal title help: `resources/views/components/form-modal.blade.php:63-65`.

None of these call `toggleSidebar()`, mutate `sidebar_state`, mutate `sidebar_state_desktop_open`, or dispatch a close-sidebar event.

First-party global click listeners found are unrelated public/flag/typeahead utilities; no custom `document.addEventListener('click', ...)` was found that closes the LaralCN desktop sidebar.

## Other Modals / Scope

Add Patient modal:

- `resources/views/filament/physio/pages/partials/add-patient-modal.blade.php:17-24`
  Also uses `<x-form-modal>` without teleport.
- `resources/views/filament/physio/pages/patients.blade.php:30-72`
  Uses the same modal draft mixin pattern.

Appointment/create/edit/session modals:

- Many Physio partials use `<x-form-modal>` without teleport.
- Some specialized modals do use `x-teleport="body"` (for example `resources/views/filament/physio/patients/partials/fill-template-modal.blade.php:10` and `resources/views/filament/physio/patients/partials/pain-map-modal.blade.php:11`), but New Case does not.

Inference: if sidebar collapse is tied to Livewire re-render/remount, it can affect any modal control that performs a Livewire request while the custom sidebar has stale persisted collapsed state. If it is tied to bubbling, current New Case source does not support that theory because both the modal window and severity buttons stop clicks.

## SPA / Livewire Navigation Interaction

The Physio panel is SPA-enabled:

- `app/Providers/Filament/PhysioPanelProvider.php:131`, `->spa()`.

The custom sidebar provider itself does not listen to `livewire:navigated`.

Filament's native sidebar store does listen to `livewire:navigate` / `livewire:navigated` in bundled JS, but the custom LaralCN sidebar does not read `$store.sidebar`. The only direct SPA interaction for the custom sidebar is that the shell is rendered by layout hooks, and a full layout remount will re-run:

- server cookie read in `shell-open.blade.php`,
- localStorage read in `sidebar-provider-data.blade.php:init()`.

So the most plausible SPA/re-render root cause is state reinitialization from stale persisted `false`, not a click-outside listener.

## Recommended Fix

For collapsed logo/icon overlap:

- Add a panel-scoped, high-specificity collapsed rule that hides all logo variants in Physio collapsed state, including white theme.
- Then explicitly show exactly one compact icon variant based on theme.

For modal interaction collapse:

- Keep the current working-tree direction for severity: local Alpine selection plus deferred/non-live `$wire.set(..., false)` and `.stop`.
- Audit other modal chip/radio buttons that still use `wire:click` for cosmetic/select-only updates, especially inside shared `<x-form-modal>`.
- If runtime reproduction still shows collapse after this, instrument the LaralCN provider temporarily in Phase 2 to log every `open` mutation and `init()` call. The first question to answer is whether `open` changes by `toggleSidebar()` or by provider reinitialization from persisted state.
- Consider making the custom provider resilient across Livewire morphs by preserving an in-memory `window` value as the source of truth before reading cookie/localStorage, but only if instrumentation proves remount/reset is happening.

## Stop Gate

STOP: Phase 1 recon complete. No implementation performed. Await explicit approval before Phase 2.
