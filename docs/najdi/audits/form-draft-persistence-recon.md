# Form Draft Persistence Recon

## Summary

Recon result: all 5 target create forms are already custom Livewire/Alpine modals, not native Filament `Action::make()->modal()` actions, and all 5 already use the shared in-memory `Alpine.store('formDrafts')` draft pattern for accidental-close restore.

The main gap against the requested Phase 2 behavior is not accidental-close restore itself. The main gap is lifecycle scoping: the shared `formDrafts` store is global in the current SPA page shell and I did not find any global clear on `livewire:navigating` / `livewire:navigated`. That means drafts are in-memory only and will die on hard reload, but they currently appear able to survive same-tab SPA navigation until the browser page is fully reloaded.

## Shared Infrastructure

- Physio panel SPA mode is enabled in `app/Providers/Filament/PhysioPanelProvider.php` via `->spa()`.
- Shared draft store lives in `resources/views/filament/physio/panel-scripts.blade.php` as `Alpine.store('formDrafts', { drafts: {}, save(), get(), clear() })`.
- Shared draft helpers live in `public/js/filament/filament/modal-draft.js`.
- That helper cleanly distinguishes:
  - accidental close: `*DraftAccidentalClose()` flushes current values, closes the modal, and keeps the draft.
  - explicit cancel: `*DraftCancel()` clears the draft, calls the configured Livewire reset method, and closes the modal.
  - successful save: `*DraftHandleSaved()` clears the draft.
- I did not find a global `formDrafts.clear(...)`, `formDrafts.drafts = {}`, or equivalent tied to `livewire:navigating`, `livewire:navigated`, or `pagehide`.
- Existing cross-teleport Alpine store patterns already exist:
  - `formDrafts` in `resources/views/filament/physio/panel-scripts.blade.php`
  - `fillTemplateModal` in `resources/views/filament/physio/patients/partials/fill-template-modal-store.blade.php`

## 1. Create Exercise

### File locations

- Page class: `app/Filament/Physio/Pages/Exercises.php`
- Page view: `resources/views/filament/physio/pages/exercises.blade.php`
- Create modal view: `resources/views/filament/physio/pages/partials/create-exercise-modal.blade.php`
- Page JS helper: `public/js/filament/filament/exercises.js`

### Modal mechanism

- Custom Livewire page plus custom Alpine modal wrapper.
- Uses shared `<x-form-modal>`, not Filament native action modal.
- Open path is Alpine `openCreateExerciseModal()` in `public/js/filament/filament/exercises.js`.

### Close triggers

- Cancel button: `createExerciseDraftCancel($wire)`
- X button: shared `<x-form-modal>` close action -> `createExerciseDraftAccidentalClose($wire)`
- Backdrop click: shared `<x-form-modal>` close action -> `createExerciseDraftAccidentalClose($wire)`
- Escape key: shared `<x-form-modal>` close action -> `createExerciseDraftAccidentalClose($wire)`
- Successful submit: `submitCreateExercise()` dispatches `close-create-exercise-modal`

These are intentionally not all wired to the same action. Accidental closes preserve draft; Cancel clears it.

### Current data-loss behavior

- Accidental close does not reset `createData` or `createDocuments` immediately. The draft mixin flushes current field values into `Alpine.store('formDrafts')` and closes the modal.
- Reopen path calls `createExerciseDraftPrepareOpen(...)`; if a draft exists it restores it instead of calling `resetCreateForm()`.
- Explicit Cancel clears the stored draft and calls `resetCreateForm()`.
- Successful submit calls `resetCreateForm()` and then `close-create-exercise-modal`; page listener calls `createExerciseDraftHandleSaved($wire)` to clear the draft.
- Hard reload clears the draft because the store is in-memory only.
- SPA navigation does not appear to clear the draft store globally.
- Important exception: file attachments are not part of the draft snapshot and cannot be restored after close/reopen.

### Field inventory

- `createData.name`: text
- `createData.desc`: textarea
- `createData.target_munscle`: select
- `createData.equipment_needed`: text
- `createData.body_area`: select
- `createData.difficulety_klevel`: select
- `createData.instructions`: textarea
- `createData.video_url`: url/text
- `createDocuments`: multi-file upload
- `createData.is_active`: checkbox/toggle

### SPA navigation interaction

- Physio panel uses `->spa()`.
- Exercises JS already binds `livewire:navigated` in `public/js/filament/filament/exercises.js`, but that is for page boot/rebind behavior, not draft clearing.
- I did not find draft-store cleanup on navigation.

### Special handling notes

- `createDocuments` file uploads are inherently non-restorable after modal close/remount.

## 2. Create Case

### File locations

- Patient profile page view: `resources/views/filament/physio/patients/profile.blade.php`
- Case create modal: `resources/views/filament/physio/patients/partials/create-case-modal.blade.php`
- Shared case fields partial: `resources/views/filament/physio/patients/partials/case-form-fields.blade.php`
- Owning Livewire logic: `app/Filament/Physio/Patients/Concerns/ManagesPatientCasesList.php`
- Page class using the concern: `app/Filament/Physio/Patients/Pages/PatientProfile.php`

### Modal mechanism

- Custom Livewire page plus custom Alpine modal wrapper.
- Uses shared `<x-form-modal>`, not Filament native action modal.

### Close triggers

- Cancel button: `newCaseDraftCancel($wire)`
- X button: shared `<x-form-modal>` close action -> `newCaseDraftAccidentalClose($wire)`
- Backdrop click: shared `<x-form-modal>` close action -> `newCaseDraftAccidentalClose($wire)`
- Escape key: shared `<x-form-modal>` close action -> `newCaseDraftAccidentalClose($wire)`
- Successful submit: `createCase()` dispatches `close-create-case-modal`

Again, accidental close and explicit cancel are already separated.

### Current data-loss behavior

- Accidental close preserves draft in `formDrafts`.
- Reopen path in `profile.blade.php` calls `newCaseDraftPrepareOpen(...)`; if draft exists it restores instead of calling `resetCreateCaseForm()`.
- Explicit Cancel clears the draft and calls `resetCreateCaseForm()`.
- Successful submit calls `resetCreateCaseForm()`, dispatches `close-create-case-modal`, and the page listener clears the draft via `newCaseDraftHandleSaved($wire)`.
- Hard reload clears the draft because it is only in memory.
- SPA navigation does not appear to clear the draft store globally.

### Field inventory

- `caseForm.title`: text, wrapped in Alpine catalog typeahead
- `caseForm.cause`: text, wrapped in Alpine catalog typeahead
- `caseForm.body_area`: select
- `caseForm.injury_type`: text, wrapped in Alpine catalog typeahead
- `caseForm.injury_date`: date
- `caseForm.severity`: choice/toggle group
- `caseForm.diagnose`: textarea/text
- `caseForm.notes`: textarea

### SPA navigation interaction

- Physio panel uses `->spa()`.
- I did not find page-local `livewire:navigating` / `livewire:navigated` cleanup for case drafts.

### Special handling notes

- `caseForm.title`, `caseForm.cause`, and `caseForm.injury_type` use Alpine-only catalog typeahead wrappers around Livewire fields.
- Restore path already compensates for that by calling `theralinkSyncCatalogTypeaheads(...)` after draft restore.

## 3. Create Appointment

### File locations

- Page class: `app/Filament/Physio/Pages/Appointments.php`
- Page view: `resources/views/filament/physio/pages/appointments.blade.php`
- Modal view: `resources/views/filament/physio/pages/partials/appointment-form-modal.blade.php`
- Calendar SPA boot script: `resources/js/filament/appointments-calendar.js`

### Modal mechanism

- Custom Livewire page plus custom Alpine modal wrapper.
- Uses shared `<x-form-modal>`, not Filament native action modal.
- Same modal serves both create and edit; create path is the `! $isEditing` branch.

### Close triggers

- Cancel button: `appointmentDraftCancel($wire)`
- X button: shared `<x-form-modal>` close action -> `appointmentDraftAccidentalClose($wire)`
- Backdrop click: shared `<x-form-modal>` close action -> `appointmentDraftAccidentalClose($wire)`
- Escape key: shared `<x-form-modal>` close action -> `appointmentDraftAccidentalClose($wire)`
- Successful submit: `saveAppointment()` dispatches `close-appointment-modal`

Accidental close and explicit cancel are already distinguished.

### Current data-loss behavior

- Accidental close preserves draft in `formDrafts`.
- Reopen create path calls `appointmentDraftPrepareOpen(...)`; if no draft it calls `openSlideover()`, which resets all create fields to defaults.
- Reopen edit path also checks for a stored draft after `openEdit(...)`.
- Explicit Cancel clears the draft and calls `resetAppointmentForm()`, which calls `closeSlideover()` and resets validation.
- Successful create/edit calls `resetAppointmentForm()`, dispatches `close-appointment-modal`, and page listener clears the draft via `appointmentDraftHandleSaved($wire)`.
- Hard reload clears the draft because the store is in-memory only.
- SPA navigation does not appear to clear the draft store globally.

### Field inventory

- `newPatient`: text for walk-in name or search text
- `selectedPatientId`: hidden/support field for selected existing patient
- `selectedPatientLabel`: hidden/support field for selected existing patient label
- `newDate`: date
- `newTimeHour`: text/numeric
- `newTimeMinute`: text/numeric
- `newTimePeriod`: AM/PM toggle
- `newDuration`: duration choice/input
- `newType`: appointment type choice group
- `newLocationType`: location type choice group
- `newNotes`: textarea

### SPA navigation interaction

- Physio panel uses `->spa()`.
- Appointments calendar code already listens to `livewire:navigated` in `resources/js/filament/appointments-calendar.js` to re-install the calendar after SPA navigation.
- I did not find draft-store cleanup on navigation.

### Special handling notes

- Patient picker has Alpine-only UI state (`open`, local `draft`, dropdown filtering), but the durable values are Livewire-backed (`newPatient`, `selectedPatientId`, `selectedPatientLabel`).
- Rehydrating async picker options is mildly non-trivial but not a blocker; options are loaded by `openPatientPicker()` on focus, not stored in the draft.

## 4. Create Patient

### File locations

- Page class: `app/Filament/Physio/Pages/PatientsList.php`
- Page view: `resources/views/filament/physio/pages/patients.blade.php`
- Modal view: `resources/views/filament/physio/pages/partials/add-patient-modal.blade.php`
- Legacy unrelated page JS still present: `public/js/filament/filament/patients.js`

### Modal mechanism

- Custom Livewire page plus custom Alpine modal wrapper.
- Uses shared `<x-form-modal>`, not Filament native action modal.

### Close triggers

- Cancel button on the initial form branch: `addPatientDraftCancel($wire)`
- X button: shared `<x-form-modal>` close action -> `addPatientDraftAccidentalClose($wire)`
- Backdrop click: shared `<x-form-modal>` close action -> `addPatientDraftAccidentalClose($wire)`
- Escape key: shared `<x-form-modal>` close action -> `addPatientDraftAccidentalClose($wire)`
- Successful create/link paths: `closeAddModal()` dispatches `close-add-patient-modal`

Note: inside search-result branches there are also intra-flow buttons such as `resetPatientSearchState()` that change branch state without closing the modal.

### Current data-loss behavior

- Accidental close preserves draft in `formDrafts`.
- Reopen path calls `addPatientDraftPrepareOpen(...)`; if no draft it calls `resetAddModal()`.
- Explicit Cancel clears the draft and calls `resetAddModal()`.
- Successful create/link paths call `closeAddModal()`, which calls `resetAddModal()` and dispatches `close-add-patient-modal`; page listener then clears the draft via `addPatientDraftHandleSaved($wire)`.
- Draft snapshot also stores extra flow state: `searchState`, `searchResults`, and `tooManyResults`.
- Hard reload clears the draft because the store is in-memory only.
- SPA navigation does not appear to clear the draft store globally.

### Field inventory

- `addForm_phone`: phone input via custom phone component
- `addForm_firstName`: text
- `addForm_middleName`: text
- `addForm_lastName`: text
- `addForm_dob`: date
- `addForm_gender`: select
- `addForm_email`: email/text
- `addForm_isClinicPatient`: checkbox
- `addForm_isPrivatePatient`: checkbox
- `addForm_hasGuardian`: checkbox/toggle
- `addForm_guardianFirstName`: text
- `addForm_guardianLastName`: text
- `addForm_guardianPhone`: phone input via custom phone component
- `addForm_guardianRelationship`: select/text

Support state also persisted in the draft:

- `searchState`
- `searchResults`
- `tooManyResults`

### SPA navigation interaction

- Physio panel uses `->spa()`.
- I found a legacy `public/js/filament/filament/patients.js` listener on `livewire:navigated`, but it targets older DOM ids and is not the current modal implementation.
- I did not find draft-store cleanup on navigation.

### Special handling notes

- Phone fields are custom `x-phone-country-input` components, not plain native inputs.
- Submit helpers read phone values from DOM helpers such as `theralinkReadPhoneE164(...)`, so these fields deserve extra care if Phase 2 changes restore timing.
- Guardian subform visibility is driven by Alpine/entangled checkbox state rather than separate modal-local state.

## 5. Create Session

### File locations

- Page class: `app/Filament/Physio/Patients/Pages/PatientCaseDetail.php`
- Page view: `resources/views/filament/physio/patients/cases/detail.blade.php`

### Modal mechanism

- Custom Livewire page with custom teleported modal markup.
- Not a Filament action modal.
- Not even the shared `<x-form-modal>` wrapper; this one is a bespoke `@if ($showSessionModal)` + `x-teleport="body"` modal.

### Close triggers

- Cancel button: `newSessionDraftCancel($wire)`
- X button: `newSessionDraftAccidentalClose($wire)`
- Backdrop click: `newSessionDraftAccidentalClose($wire)`
- Escape key: `newSessionDraftAccidentalClose($wire)`
- Successful submit: `createSession()` sets `showSessionModal = false`; Alpine submit handler then calls `newSessionDraftHandleSaved($wire)` when it sees the modal closed successfully

This form also already distinguishes accidental close from explicit cancel.

### Current data-loss behavior

- Accidental close flushes the draft to `formDrafts`, then calls `wire.closeSessionModal()`.
- Reopen path checks for a stored draft first. If draft exists it does `set('showSessionModal', true)` and restores the draft without calling `openSessionModal()`. That avoids default-value reset.
- If no draft exists, reopen calls `openSessionModal()`, which resets all session fields to default values.
- Explicit Cancel clears the draft, reapplies default session values via `theralinkModalDraftApplySessionDefaults(wire)`, and then calls `closeSessionModal()`.
- Successful submit closes the modal server-side and the Alpine handler clears the draft.
- Hard reload clears the draft because the store is in-memory only.
- SPA navigation does not appear to clear the draft store globally.

### Field inventory

- `sessionForm_date`: date
- `sessionForm_duration`: number
- `sessionForm_progression`: select
- `sessionForm_pain_before`: range slider
- `sessionForm_pain_after`: range slider
- `sessionForm_notes`: textarea
- `sessionForm_paymentEnabled`: checkbox/toggle
- `sessionForm_paymentAmount`: number
- `sessionForm_paymentDate`: date

Display-only, not draft-backed:

- payment category badge: fixed “Session Fees”

### SPA navigation interaction

- Physio panel uses `->spa()`.
- Case detail page itself does not currently clear `formDrafts` on SPA navigation.
- This page already uses `x-teleport`, global Alpine stores, and several browser events, so a shared store-based solution is mechanically compatible here.

### Special handling notes

- This is the one target form that diverges from the `<x-form-modal>` wrapper, so any Phase 2 cleanup should keep its bespoke open/close flow in mind.

## Feasibility Notes

- Accidental-close vs explicit-close is already cleanly distinguishable for all 5 target forms. The current codebase already encodes that distinction in the draft mixin contract:
  - accidental close -> flush and keep draft
  - explicit cancel -> clear draft and reset Livewire state
  - successful submit -> clear draft
- I did not find a target form using a repeater or relationship field in the create flow. The closest non-trivial fields are:
  - Create Exercise file attachments: cannot be restored after close/reopen.
  - Create Patient phone inputs: custom phone component plus DOM-side normalization.
  - Create Appointment patient picker: hybrid Alpine/Livewire picker with support fields and lazy-loaded options.
  - Create Case typeaheads: Alpine wrappers already need post-restore sync.
- Recommended common pattern for Phase 2:
  - Keep the existing shared `Alpine.store('formDrafts')` plus `theralinkModalDraftMixin` pattern.
  - Do not invent five separate implementations; the codebase is already consistent enough for one shared approach.
  - Add one global cleanup hook for `formDrafts` on SPA navigation, ideally tied to `livewire:navigating` so drafts are wiped before the next page is activated.
  - Preserve the existing per-form accidental-close, cancel, and successful-save semantics.
  - Treat file uploads as explicitly non-restorable and, if needed, surface that limitation in UI copy rather than trying to fake file rehydration.

## Bottom Line

- Feasibility is high.
- The requested behavior is already mostly present for accidental-close restore on the same page.
- The real Phase 2 work is likely to be:
  - standardizing any minor outliers like Create Session's bespoke modal shell
  - adding guaranteed draft cleanup on SPA navigation
  - deciding how to message non-restorable file inputs

## Phase 2A Verification

### 1. Which event actually maps to SPA page-to-page navigation

- In this app's shipped Livewire bundle, `livewire:navigating` is not an app-defined custom event. It is forwarded from Livewire's internal `alpine:navigating` event in `vendor/livewire/livewire/dist/livewire.js`.
- The relevant chain is:
  - `document.addEventListener("alpine:navigating", (e) => forwardEvent("livewire:navigating", e));`
  - `alpine:navigating` is fired inside the real `navigateTo(...)` swap path, immediately before the old page is torn down and the new page HTML is swapped in.
- I verified the hover-prefetch path separately in the same Livewire bundle:
  - `wire:navigate.hover` starts `prefetchHtml(...)` after hover delay.
  - that prefetch path does not fire `alpine:navigating`.
  - `alpine:navigating` only fires once the link is actually activated and `navigateTo(...)` runs.
- I also did not find any evidence that ordinary Livewire component requests such as `wire:model.live`, validation re-renders, or regular commits emit `livewire:navigating`.
  - regular component traffic in the shipped bundle goes through Livewire request/commit hooks, not the navigate plugin.
  - the only local `livewire:navigating` usage I found in runtime code is tied to SPA-navigation concerns, not ordinary component updates.

### 2. Existing global listeners already using navigation events

- I confirmed there is no existing global listener already clearing `formDrafts`.
- There are existing global listeners for adjacent SPA lifecycle behavior:
  - `public/js/filament/filament/app.js`
    - Mousetrap cleanup listens once to `livewire:navigating` to unbind shortcuts before a page swap.
    - unsaved-data guard listens to `livewire:navigate`, not `livewire:navigating`.
  - `public/js/filament/loading-actions.js`
    - nav progress and CSS gating use `livewire:navigated` and `livewire:navigate-error`.
- There are also page-level `livewire:navigated` re-init listeners for things like Appointments calendar, Exercises page boot, Admin pages, and legacy Patients page JS.
- Net result: there is no conflicting global draft-clear handler today, and `livewire:navigating` already has precedent in the shipped panel runtime as a true SPA-navigation lifecycle hook.

### 3. Status of legacy `public/js/filament/filament/patients.js`

- It is not fully dead code.
  - It is still loaded on the current Patients page via:
    - `resources/views/filament/physio/pages/patients.blade.php`
    - `<script data-navigate-once src="{{ asset('js/filament/filament/patients.js') }}...">`
  - Its `livewire:navigated` listener therefore still executes.
- However, its modal-related selectors appear stale relative to the current implementation:
  - the script still looks for ids/selectors such as `#open-create-patient-btn`, `#patient-create-modal`, `#close-create-modal-btn`, `#patient-edit-modal`, and `#patient-delete-modal`.
  - current Patients page markup now uses Alpine-owned modal state plus the shared `<x-form-modal>` partial, and I did not find those old modal ids in the current Patients Blade files.
- One stale selector family still has leftover CSS references:
  - `public/css/filament/Physio/Pages/patients.css` still contains `#open-create-patient-btn` rules.
- Conclusion:
  - the file is not dead in the strict sense because it is still shipped and its row-navigation helpers can still run.
  - its create/edit/delete modal branches look genuinely stale against today's markup.
  - I did not find evidence that its `livewire:navigated` listener would conflict with a future global `formDrafts` cleanup listener; it currently appears unrelated.

### Verification conclusion

- `livewire:navigating` is the correct candidate event for SPA page-to-page cleanup.
- Based on local bundle inspection, it is tied to actual navigation and not to hover prefetch or normal Livewire component updates.
- No existing global draft-clear logic is present.
- The legacy Patients JS listener is still loaded, but it looks mostly stale rather than actively coupled to the current draft modal system.
