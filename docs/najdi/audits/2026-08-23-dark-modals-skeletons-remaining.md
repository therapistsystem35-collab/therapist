# Dark Theme Recon: Modals, Skeletons, Remaining White Surfaces

Date: 2026-08-23
Scope: Physio panel only, read-only recon findings for dark-theme gaps on modals, loading/skeleton states, and remaining white page surfaces.

## Executive Summary

The dark-theme issues split into three different root-cause classes rather than one:

1. Theme reach is **not** the only modal problem.
   `theme-bootstrap.blade.php` already sets `data-theme` on `<html>`, which means teleported DOM can see the active theme. Some Physio overlays are teleported, but several of the reported white modals are not teleported at all.

2. The biggest modal issue is shared modal CSS.
   The shared modal shell in `resources/views/components/form-modal.blade.php` is styled by `public/css/filament/form-modal.css`, and that stylesheet still hardcodes light backgrounds, borders, text, and help-panel surfaces. That alone explains why `Add patient`, `New appointment`, `Appointment legends`, and `Create exercise` stay white in dark mode even though the theme selector is working.

3. The loading/skeleton and remaining-surface issues are mixed:
   some are coming from shared loading primitives that still key off `.dark`,
   some are page-local light literals,
   and one settings dark block is aimed at stale class names rather than the current `tm-settings-*` markup.

## 1. Modal Root Cause

### Theme bootstrap and DOM reach

Current theme bootstrap lives in:

- `resources/views/filament/physio/theme-bootstrap.blade.php`
- injected through the Physio panel head hook

Current behavior:

- writes `data-theme="{colored|white|dark}"` to `document.documentElement`
- writes `colorScheme` on `document.documentElement`
- also mirrors `data-theme` onto `[data-physio-laralcn-shell]`
- re-applies on `livewire:navigated`

Implication:

- Teleported content does **not** depend on the shell wrapper for theme detection anymore.
- `<html data-theme="dark">` is already the shared ancestor for both normal panel content and `x-teleport="body"` content.
- Setting `data-theme` on `<body>` is not required for selector reach if the CSS keys off `html[data-theme='dark'] ...`.

### Which reported modals are teleported vs. not

#### Not teleported; use shared in-page modal shell

These use `<x-form-modal>` and stay in the page DOM:

- `resources/views/filament/physio/pages/partials/add-patient-modal.blade.php`
- `resources/views/filament/physio/pages/partials/appointment-form-modal.blade.php`
- `resources/views/filament/physio/pages/partials/create-exercise-modal.blade.php`
- `resources/views/filament/physio/pages/appointments.blade.php`
  - Appointment Legends modal via `<x-form-modal modal-class="appt-legends-modal">`

So for these, the white-modal bug is **not** caused by teleport escaping the shell.

#### Teleported

Confirmed teleported Physio overlays:

- `resources/views/filament/physio/pages/partials/appointment-detail-modal.blade.php`
  - `<template x-teleport="body">`
- `resources/views/filament/physio/pages/templates.blade.php`
  - template action modal
- several patient/detail overlays under `resources/views/filament/physio/patients/**`

Implication:

- Teleport matters for some Physio overlays, but the reported modal breakage is a mixed population.
- The shared fix point is still the modal CSS layer, because both teleported and non-teleported overlays use light literals.

### Shared modal wrapper and CSS

Shared wrapper:

- `resources/views/components/form-modal.blade.php`
- `resources/views/components/confirm-modal.blade.php`

Shared modal CSS:

- `public/css/filament/form-modal.css`

Observed root cause in `form-modal.css`:

- `.tm-modal` uses `background: #ffffff; border: 1px solid #e5e7eb;`
- `.tm-modal__header` uses `background: #f8fafc; border-bottom: 1px solid #f1f5f9;`
- `.tm-modal__title` uses `color: #111827;`
- `.tm-modal__subtitle` uses `color: #6b7280;`
- `.tm-modal__help-btn`, `.tm-modal__help-panel`, `.tm-practice-check`, `.tm-input`, file-input button chrome, divider, and many field labels/hints are all literal light colors
- dark support in this file is inconsistent and still uses `.dark ...` selectors in a few subparts instead of the Physio pilot selector pattern

Conclusion:

- `form-modal.css` is the primary root cause for white shared modals in dark theme.
- The fix point should be shared modal tokenization, not page-by-page modal recoloring.

### Appointment Detail and Appointment Legends specifics

File:

- `public/css/filament/Physio/Pages/appointments.css`

Findings:

- `Appointment Legends` modal body groups already have partial dark overrides:
  - `html[data-theme='dark'] .fi-panel-physio .appt-legends-dialog__group`
  - `html[data-theme='dark'] .fi-panel-physio .appt-legends-dialog .leg`
- But badge/chip colors are still light literals:
  - `.d-status-pill.*`
  - `.d-type-badge.*`
  - `.appt-loc-badge`
- `Appointment detail` overlay still hardcodes:
  - `.detail-overlay { background: rgba(0,0,0,0.4); }`
  - `.detail-card { background: #ffffff; }`

Conclusion:

- Appointment Legends is partially dark-themed but still has low-contrast literal chips.
- Appointment Detail is still fundamentally light-surfaced.

## 2. Skeleton / Loading Contrast Root Cause

### Shared loading primitives

Shared loading CSS:

- `public/css/filament/loading.css`
- included via `resources/views/filament/shared/loading-styles.blade.php`

Current token behavior:

- uses shared loading vars from `:root`
- dark overrides are tied to `.dark`, not `html[data-theme='dark']`
- examples:
  - `.dark { --tl-loading-dim: ... }`
  - `.dark .tl-loading-spinner { ... }`
  - `.dark .tl-loading-img__skeleton { ... }`

Important context:

- Physio’s pilot theme system uses `data-theme` on `<html>`, not Filament’s `.dark` class as its primary contract.
- Filament’s vendor base still manages `.dark` for its own dark-mode system, but the Physio theme pilot is parallel/custom.

Recon conclusion:

- Shared loading primitives are only partially aligned with the Physio theme system.
- If a loading state depends on `.dark` instead of `html[data-theme='dark']`, it can drift from the active Physio panel theme contract.

### Exercises loading state

Files:

- `resources/views/filament/physio/pages/exercises.blade.php`
- `public/css/filament/Physio/Pages/exercises.css`
- shared loading CSS in `public/css/filament/loading.css`

Markup:

- library list uses `<x-loading.section-overlay alpine-show="loadingList" variant="spinner" message="Loading exercises…">`
- image placeholders use `.exercise-card-image-placeholder`
- unloaded real images use `<x-loading.image>`

Observed causes:

1. Shared overlay styling is in `loading.css`, not tokenized to Physio theme selectors.
2. The no-image placeholder is hardcoded light:
   - `.exercise-card-image-placeholder { background: #f9fafb; }`
   - `.exercise-card-image-icon { background: #eef5fa; border: 1px solid #d6e8f2; }`
   - `.exercise-card-image-icon svg { fill: #1a6b9e; }`
   - `.exercise-card-image-placeholder > span { color: #334155; }`
3. Card surfaces are also still light by default in this file:
   - `.exercise-card { background: #fff; border: 1px solid #eee; }`
   - `.exercise-card-image { background: #f9fafb; border: 1px solid #e5e7eb; }`

Conclusion:

- Exercises has both shared-loading and page-local hardcoded-light issues.
- The “Exercise Demo” contrast problem comes from page CSS, not from the theme bootstrap.

### Templates loading/skeleton state

Files checked:

- `resources/views/filament/physio/pages/templates.blade.php`
- `public/css/filament/Physio/Pages/templates.css`
- shared loading CSS in `public/css/filament/loading.css`

Findings:

- No page-local templates skeleton component or explicit loading overlay is present in `templates.blade.php`.
- No `wire:loading`, `wire:loading.class`, or `x-loading.*` usage exists in the Templates page list.
- Template cards themselves are still light by default:
  - `.templates-toolbar { background: #ffffff; border: 1px solid #e2e8f0; }`
  - `.template-card { background: #ffffff; border: 1px solid #e2e8f0; }`
  - inactive cards use light gradients

Conclusion:

- There is no templates-specific skeleton implementation to patch in page Blade.
- The “Templates skeleton” seen during testing is likely coming from shared loading primitives / page transition loading rather than a templates-local skeleton component.
- The remaining visible problem inside the page CSS is still light card/toolbar surfaces.

### Income Statement loading state

Files:

- `resources/views/filament/physio/pages/finance/income-statement.blade.php`
- `public/css/filament/Physio/Pages/income-statement.css`

Observed cause:

- stats wrapper uses:
  - `wire:loading.class="opacity-60"`
  - on `.is-stat-grid`
- there is no dedicated dark loading treatment for the stat card values at that loading state
- the page CSS itself is still largely light-literal:
  - `.is-toolbar { background: #ffffff; border: 1px solid #e5e7eb; }`
  - `.is-stat-card { background: #ffffff; border: 1px solid #e5e7eb; }`
  - many pills, buttons, and chart containers are light-first

Conclusion:

- Income Statement “numbers invisible while loading” is not a skeleton token issue alone.
- The immediate trigger is the generic `opacity-60` loading dim on content that is already tuned for a light surface.
- This page needs both a better dark surface baseline and a better loading-state treatment than blanket opacity reduction.

## 3. Remaining White Surfaces

### Subscription page

Files:

- `resources/views/filament/physio/pages/subscription.blade.php`
- `resources/views/filament/physio/pages/partials/subscription-plan-card.blade.php`
- `resources/views/filament/physio/pages/partials/current-subscription-banner.blade.php`
- `public/css/filament/Physio/Pages/subscription.css`

Findings:

- The main plan shell and plan cards are light by default:
  - `.plans-view-mode__shell`
  - `.plans-view-mode__card`
- A dark block exists late in the file:
  - `html[data-theme='dark'] .fi-panel-physio .plans-view-mode ...`
- But that block only targets a subset of surfaces:
  - shell-like cards
  - billing toggle / feature-pill / summary-note
- Inline flash banner in Blade is still literal light:
  - `background:#fef2f2;color:#991b1b;border:1px solid #fecaca;`
  - `background:#ecfdf5;color:#065f46;border:1px solid #a7f3d0;`

Conclusion:

- Subscription already has partial dark coverage, but not enough to catch all visible white cards.
- The top-level flash banner is definitely still hardcoded light from inline Blade styles.

### Notifications list

Files:

- `resources/views/filament/shared/pages/notifications.blade.php`
- `resources/views/filament/shared/pages/partials/notification-item.blade.php`
- `public/css/filament/shared/notifications.css`

Findings:

- list rows are still light by default:
  - `.notif-item { background: var(--notif-surface); border-bottom: 1px solid #f3f4f6; }`
  - `.notif-item:hover { background: #f8fafc; }`
  - `.notif-item.unread { background: color-mix(in srgb, #dc2626 4%, white); }`
  - `.notif-item.unread:hover { background: color-mix(in srgb, #dc2626 8%, white); }`
- base card dark support exists only as:
  - `.dark .notif-card { ... }`
- several other dark selectors in this file also still use `.dark ...`

Conclusion:

- Notifications is still primarily keyed to Filament’s `.dark` class rather than the Physio `data-theme` contract.
- Unread pink row treatment is explicitly mixed with white, which explains the pale/white rows in dark mode.

### Settings page

Files:

- `resources/views/filament/physio/pages/settings.blade.php`
- `public/css/filament/Physio/Pages/settings.css`

Findings:

- current Blade uses:
  - `.tm-settings-page`
  - `.tm-settings-tabs`
  - `.tm-settings-tab`
  - `.tm-settings-card`
- older light classes still exist near the top of the CSS:
  - `.settings-page`
  - `.tab`
  - `.settings-card`
- dark override block near the bottom targets the old class names:
  - `html[data-theme='dark'] .fi-panel-physio .settings-page ...`
  - `:is(.tab, .settings-card, .settings-plan-card, .dev-device-row, .settings-theme-card)`

Conclusion:

- The current visible Settings markup and the current dark override selectors do not line up cleanly.
- This mismatch is the likely reason the Security tab button state, Currency card, and Storage card can still appear wrong in dark mode even though a dark block exists in the stylesheet.

## 4. File-by-File Fix Targets for Phase 2

### Shared / cross-cutting

- `resources/views/filament/physio/theme-bootstrap.blade.php`
  - recon confirms root theme placement is already on `<html>`; no root-cause bug found here
- `public/css/filament/form-modal.css`
  - primary shared modal fix point
- `public/css/filament/loading.css`
  - shared loading/skeleton fix point

### Physio modal-specific follow-up

- `public/css/filament/Physio/Pages/appointments.css`
  - appointment detail modal surfaces
  - legends chip/badge contrast

### Page-specific remaining surfaces

- `public/css/filament/Physio/Pages/exercises.css`
  - placeholder card/image states
- `public/css/filament/Physio/Pages/income-statement.css`
  - stat cards / toolbar / loading readability
- `public/css/filament/Physio/Pages/templates.css`
  - card/toolbar surfaces; no local skeleton component found
- `public/css/filament/Physio/Pages/subscription.css`
  - top shell, plan cards, billing toggle family, any missed plan surfaces
- `resources/views/filament/physio/pages/subscription.blade.php`
  - inline whish flash styles still light-literal
- `public/css/filament/shared/notifications.css`
  - row backgrounds, unread row treatment, empty states, shared dark selector conversion
- `public/css/filament/Physio/Pages/settings.css`
  - dark selectors need retargeting from legacy `.settings-*` to live `tm-settings-*`

## 5. Recon Conclusion

The most important implementation insight is this:

- Do **not** treat the modal issue as a pure teleport problem.
- `<html data-theme>` is already in place and is the right ancestor for teleported content.
- The highest-value fix is to tokenise the shared modal and shared loading CSS, then clean up page-local light literals and stale dark selectors.

Recommended Phase 2 order:

1. shared modal layer (`form-modal.css`)
2. shared loading layer (`loading.css`)
3. appointment-specific badge/detail modal polish
4. page-local remaining surfaces in subscription / notifications / settings / exercises / income / templates
