# 2026-08-23 Health Profile Add Row + Dark Theme Round 4 Recon

## Scope

- Bug 1: Health Profile add-row inconsistency across tabs, especially `Chronic Conditions` vs `Rehabilitation`.
- Bug 2: Remaining light/white surfaces in dark theme on patient/case sub-pages and related modals.
- Phase covered here: read-only recon only. No implementation in this pass.

## Files Reviewed

- `app/Filament/Physio/Patients/Pages/PatientMedicalHistory.php`
- `resources/views/filament/physio/patients/folders/medical-history.blade.php`
- `tests/Feature/Filament/Physio/PatientMedicalHistoryClinicalSectionsTest.php`
- `resources/views/filament/physio/patients/partials/booking-appointment-form-modal.blade.php`
- `public/css/filament/form-modal.css`
- `resources/views/components/form-modal.blade.php`
- `resources/views/filament/physio/patients/folders/appointments-chain.blade.php`
- `public/css/filament/Physio/Patient/patientAppointmentsChain.css`
- `resources/views/filament/physio/patients/partials/upload-case-document-modal.blade.php`
- `resources/views/filament/physio/patients/cases/detail.blade.php`
- `public/css/filament/Physio/Patient/patientCaseDetail.css`

## Bug 1 Findings: Health Profile Add Row

### Verdict

This is **not** a missing Rehabilitation implementation. The Rehabilitation tab already has both:

- a top-right add button: `wire:click="showAdd('rehab')"` in `medical-history.blade.php`
- an inline add row: `@if ($showAddForm && $activeSection === 'rehab')`

The likely failure is a **cross-tab UI state bug**, not a missing feature.

### What exists today

`resources/views/filament/physio/patients/folders/medical-history.blade.php`

- Chronic add button: around lines `109-111`
- Chronic inline add row: around lines `220-252`
- Rehab add button: around lines `480-483`
- Rehab inline add row: around lines `612-652`
- Surgical add button and row also exist with the same pattern.

`app/Filament/Physio/Patients/Pages/PatientMedicalHistory.php`

- Global add state is shared across all sections:
  - `public bool $showAddForm = false;`
  - `public string $activeSection = 'chronic';`
- `showAdd(string $section)` sets:
  - `$this->activeSection = $section;`
  - `$this->showAddForm = true;`
- `showAdd('rehab')` and `showAdd('surgical')` are valid and implemented.

### Actual root cause

The add/edit lockout flag in the Blade is global:

- `$mhQuickAddBlocked = $showAddForm || $editingId || $rehabEditingId || ...`

Each tab only renders its own add row when both are true:

- `$showAddForm`
- `$activeSection === '<that-tab>'`

This creates a bad cross-tab state:

1. User clicks `+ Add condition` on `Chronic Conditions`.
2. Livewire state becomes:
   - `showAddForm = true`
   - `activeSection = 'chronic'`
3. User switches tabs client-side via Alpine `goToTab('rehab')`.
4. Rehabilitation tab opens, but:
   - Rehab add button is hidden because `$mhQuickAddBlocked` is still true.
   - Rehab add row is not shown because `activeSection !== 'rehab'`.
5. Result: the Rehabilitation tab shows existing rows only, with no visible way to add.

This exactly matches the reported screenshot behavior.

### Important clarification on “state loss”

The in-progress Chronic add state is **not actually lost on tab switch** at the component level. It is still present in Livewire:

- `showAddForm` remains `true`
- `activeSection` remains `'chronic'`
- form values remain in the Chronic form properties until cancelled or saved

What is lost is **visibility/actionability** on the destination tab, not the underlying unsaved state.

### Why this is easy to misread as “Rehabilitation missing add”

Because Alpine tab state is local in the browser:

- `activeTab` lives in `x-data` in the Blade

But add/edit state is global on the Livewire component:

- `showAddForm`
- `activeSection`

Those two state systems are currently not coordinated. The user can navigate away from the section that owns the active add row, and the destination tab becomes blocked without any warning.

### Related lazy-load note

Rehab and Surgical are lazy-loaded:

- `loadSection('rehab')` in `PatientMedicalHistory.php`
- Blade only renders the rehab table body when `($loadedSections['rehab'] ?? false)` is true

This is **not** the core cause of the reported missing add capability. Even after load, the button can still be hidden by the global blocker described above.

### Test coverage gap

`tests/Feature/Filament/Physio/PatientMedicalHistoryClinicalSectionsTest.php` confirms:

- rehab add exists and saves after `loadSection('rehab')`
- surgical add exists and saves after `loadSection('surgical')`

But there is no test for:

- starting an add on one tab
- switching to another tab without saving/cancelling
- confirming destination-tab add capability remains available or is intentionally guarded with a warning

### Recommended implementation direction for Phase 2

Implement based on the confirmed root cause above, not as “missing rehab row.”

Safe options:

1. Make add/edit state tab-scoped instead of globally blocking unrelated tabs.
2. Or, when switching tabs with unsaved add/edit state, explicitly cancel it or warn the user before switching.
3. Or, allow destination-tab add buttons to remain available and switch `activeSection` cleanly when clicked.

The current behavior is confusing because it silently blocks the destination tab while preserving hidden unsaved state.

## Bug 2 Findings: Dark Theme White Surfaces

### 1. New appointment modal from patient page: pre-filled patient card stays light

Responsible files:

- `resources/views/filament/physio/patients/partials/booking-appointment-form-modal.blade.php`
- `public/css/filament/form-modal.css`

Root cause:

- The modal uses shared `x-form-modal` and shared `tm-*` styling.
- The patient card uses `.tm-prefill-card`, `.tm-prefill-card__name`, `.tm-prefill-card__meta`.
- Base styles are light-only:
  - `.tm-prefill-card { background: #f9fafb; border: 1px solid #e5e7eb; }`
  - `.tm-prefill-card__name { color: #111827; }`
  - `.tm-prefill-card__meta { color: #9ca3af; }`
- There is **no dark override** for `.tm-prefill-card*` in `form-modal.css`.

Conclusion:

- The modal shell itself is covered by shared dark tokens.
- The embedded pre-filled patient card is not.

### 2. Appointment chain empty state: dark selector targets the wrong class

Responsible files:

- `resources/views/filament/physio/patients/folders/appointments-chain.blade.php`
- `public/css/filament/Physio/Patient/patientAppointmentsChain.css`

Markup uses:

- `.pac-empty`

Base light styles:

- `.pac-empty { background: #fcfcfd; border: 1px dashed #e5e7eb; }`
- `.pac-empty__icon { background: #f3f4f6; }`

Dark override currently targets:

- `.pac-empty-state`

Specifically:

- `html[data-theme='dark'] .fi-panel-physio .pac-page :is(.pac-card, .pac-filter-shell, .pac-modal, .pac-empty-state) { ... }`

There is no `.pac-empty-state` in the Blade. The actual class is `.pac-empty`.

Conclusion:

- This is a straightforward selector mismatch.
- The empty-state card remains on its light surface because the dark rule never matches it.

### 3. Upload document modal: shared dark modal exists, but native file input may still be browser-limited

Responsible files:

- `resources/views/filament/physio/patients/partials/upload-case-document-modal.blade.php`
- `public/css/filament/form-modal.css`

What exists:

- The modal uses shared `x-form-modal`.
- The file input uses `class="tm-input"` and `type="file"`.
- Shared CSS already includes:
  - base `input[type="file"].tm-input`
  - `::file-selector-button` styling
  - dark overrides for `::file-selector-button`

Conclusion from code:

- This modal is **not missing** file-input theming code.
- If QA still sees a white/native “Browse…” button, the most likely causes are:
  - browser-specific native file-input rendering limits
  - inconsistent support for `::file-selector-button` / `::-webkit-file-upload-button`
  - partial styling where the input shell is dark but the browser-native button still leaks platform styling

Implementation implication:

- A CSS-only tweak may or may not be enough.
- The user’s note about replacing this with a custom file picker pattern is valid: a hidden native input plus a styled trigger/label is the more robust approach if consistent dark rendering is required across browsers.

### 4. New Session modal: separate legacy modal, and dark selectors miss it after teleport

Responsible files:

- `resources/views/filament/physio/patients/cases/detail.blade.php`
- `public/css/filament/Physio/Patient/patientCaseDetail.css`

What the code does:

- The “Log Session” / “New Session” modal is **not** using shared `x-form-modal`.
- It is a separate modal block using:
  - `.pcd-modal-dialog`
  - `.pcd-input`
  - `.pcd-textarea`
  - `.pcd-session-payment`
- The modal is rendered inside:
  - `<template x-teleport="body">`

Why dark mode regresses:

- Dark selectors in `patientCaseDetail.css` are scoped under:
  - `html[data-theme='dark'] .fi-panel-physio .case-detail-page ...`
- But the modal is teleported to `body`, outside `.case-detail-page`.
- Once teleported, selectors like:
  - `.case-detail-page .pcd-modal-dialog`
  - `.case-detail-page .pcd-modal-footer`
  - `.case-detail-page .pcd-session-payment`
  no longer match the rendered modal.

This explains why:

- the modal shell
- its form fields
- the session payment area

can revert to light/white styling in dark mode even though dark rules exist in the CSS file.

Conclusion:

- This is not just a partial missed token.
- It is primarily a **selector scope problem caused by teleported DOM**.

## Summary of Confirmed Root Causes

### Bug 1

- Rehabilitation add capability is implemented.
- The visible “missing add” state is caused by a global `showAddForm` / `activeSection` lockout combined with client-side tab switching.
- Unsaved add state is hidden, not lost.

### Bug 2

- Patient booking modal card: missing dark overrides for `.tm-prefill-card*`.
- Appointment chain empty state: dark CSS targets `.pac-empty-state`, but markup uses `.pac-empty`.
- Upload document modal file input: shared theming exists, but native file-input rendering may require a custom control for reliable cross-browser dark styling.
- New Session modal: separate legacy modal teleported to `body`; dark selectors are scoped to `.case-detail-page`, so they miss the teleported modal entirely.

## Phase 2 Notes

Suggested change split remains clean:

- Commit 1: Bug 1 state/UX fix for Health Profile tab switching and add-row behavior.
- Commit 2: Dark-theme fixes for remaining surfaces, including:
  - `.tm-prefill-card` dark tokens
  - `.pac-empty` dark selector fix
  - New Session modal dark selector strategy for teleported DOM
  - file-input decision: keep CSS-only if verified, otherwise move to a custom file picker control

## Stop Gate

Recon complete. No implementation performed in this phase.
