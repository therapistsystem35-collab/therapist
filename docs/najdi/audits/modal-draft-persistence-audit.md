# Modal Draft Persistence Audit

Date: 2026-08-20  
Scope: Phase 1 recon only. No implementation changes were made.

## Summary

The existing `Alpine.store('formDrafts')` (registered in `resources/views/filament/physio/panel-scripts.blade.php`) covers the three **Subjective Info** page forms only. It does **not** cover any `<x-form-modal>` dialogs or the bespoke **New Session** overlay on Case Detail.

The reported gap on **New case** is confirmed by code review. The root cause is shared across almost all Pattern A modals:

1. **Open triggers** often call a Livewire reset/prefill method before showing the modal (e.g. `$wire.resetCreateCaseForm()` on “New case”).
2. **`<x-form-modal>`** wires backdrop click, Escape, and the X button to `{alpineShow} = false; $wire.{wireResetMethod}()` — the same reset path as intentional discard.
3. **Cancel buttons** duplicate that reset explicitly.

There is **no distinction today** between accidental dismissal and explicit Cancel. All close paths wipe Livewire form state.

The existing `formDrafts` store (`save` / `get` / `clear`) is **sufficient for modals as-is**. No second store is required. Modals need a lifecycle wrapper (analogous to `theralinkSubjectiveDraftForm` on Subjective Info) plus changes to open/close handlers so accidental dismiss **persists + hides** while Cancel/success **clears + resets**.

---

## New Case Modal — Detailed Findings

### Location

| Layer | File |
|-------|------|
| Modal shell | `resources/views/filament/physio/patients/partials/create-case-modal.blade.php` |
| Form fields | `resources/views/filament/physio/patients/partials/case-form-fields.blade.php` |
| Shared modal component | `resources/views/components/form-modal.blade.php` |
| Page host + Alpine scope | `resources/views/filament/physio/patients/profile.blade.php` |
| Open trigger | `resources/views/filament/physio/patients/partials/cases-list-section.blade.php` |
| Livewire state + actions | `app/Filament/Physio/Patients/Concerns/ManagesPatientCasesList.php` |

### Livewire form state

Single array property `$caseForm` with keys:

- `title`, `body_area`, `severity`, `injury_type`, `cause`, `injury_date`, `diagnose`, `notes`, `status`, `end_date`

Create flow uses the subset without `showStatus` in `case-form-fields` (no status/end_date/discharge on create).

### Open flow

“New case” button (`cases-list-section.blade.php:24`):

```blade
x-on:click="casesOpen = true; createCaseModalOpen = true; createCaseSubmitting = false; $wire.resetCreateCaseForm()"
```

`resetCreateCaseForm()` clears all fields and sets `injury_date` to today.

### Close / reset mechanisms

| Action | Mechanism | Calls `resetCreateCaseForm()`? | Data lost? |
|--------|-----------|-------------------------------|------------|
| Backdrop click | `form-modal` `x-on:click.self` | **Yes** | **Yes** |
| Escape | `form-modal` `x-on:keydown.escape.window` | **Yes** | **Yes** |
| X button | `form-modal` close button | **Yes** | **Yes** |
| Cancel | `create-case-modal` footer button | **Yes** | **Yes** (intentional) |
| Successful create | PHP `createCase()` → `resetCreateCaseForm()` + `close-create-case-modal` | **Yes** | **Yes** (correct) |
| Re-open after accidental close | Open trigger above | **Yes** | **Yes** |

**Conclusion:** All non-submit close paths wipe data. Re-opening always resets again. Matches the reported reproduction.

### Extra complexity: catalog typeahead

`case-form-fields` wraps title, cause, and injury type in Alpine `theralinkCatalogTypeahead` with a local `q` mirror of the input. Draft restore must re-sync both Livewire `caseForm.*` **and** each typeahead’s `q` / `catalogInput.value`, or the visible inputs will look empty while Livewire holds values.

---

## Shared `<x-form-modal>` Close Contract

File: `resources/views/components/form-modal.blade.php`

Default close expression (when `alpineCloseMethod` is **not** set):

```js
{alpineShow} = false; $wire.{wireResetMethod}()
```

Applied to:

- Backdrop (`x-on:click.self`)
- Escape (`x-on:keydown.escape.window`)
- X button

**Exception precedent:** `export-modal.blade.php` sets `alpine-close-method="closeExportModal"`, which hides without calling `$wire.reset*`. This is the hook Phase 2 should reuse for “accidental dismiss = hide only, keep draft.”

Cancel buttons in individual modals call the same reset explicitly and must be updated to also `clear()` the draft key.

---

## Existing `formDrafts` Store

File: `resources/views/filament/physio/panel-scripts.blade.php`

```js
Alpine.store('formDrafts', {
  drafts: {},
  save(key, data) { this.drafts[key] = data; },
  get(key) { return this.drafts[key] ?? null; },
  clear(key) { delete this.drafts[key]; },
});
```

Reference implementation for page forms: `theralinkSubjectiveDraftForm()` in `subjective-info.blade.php` — debounced 400ms persist, restore on init, clear on Discard/success.

### Reuse assessment

| Question | Answer |
|----------|--------|
| Need a second store? | **No** — same in-memory store, different key namespace |
| Need new store methods? | **No** — `save`/`get`/`clear` are enough |
| Need a new JS helper? | **Yes (recommended)** — e.g. `theralinkModalDraftForm(config)` encapsulating modal open/close/draft rules |
| Key format (per prompt) | `modal-{identifier}:{scopeId}` — scopeId = `patientId`, `caseId`, or `sessionId` as appropriate |

Subjective Info keys (`subjective-overview:{patientId}`, etc.) and modal keys (`modal-new-case:{patientId}`) coexist safely in the same store.

---

## Physio Panel Modal Sweep

All `<x-form-modal>` usages under `resources/views/filament/physio/` were inventoried. Below: multi-field input modals that **lose in-progress data** on accidental close today (code-review verdict; same class of bug as New case).

Legend:

- **Creation** — no DB record yet; key by patient/case/session parent
- **Edit** — pre-filled from DB on open; key by record id; restore = in-progress edits, not DB snapshot
- **Data loss today** — inferred from reset-on-close + reset-on-open patterns (not browser-tested in Phase 1)

### Tier A — Recommended in-scope (matches prompt intent)

| Modal | Partial | Host page(s) | Type | Fields (summary) | Open reset? | Accidental close resets? | Proposed draft key |
|-------|---------|--------------|------|------------------|-------------|--------------------------|-------------------|
| **New case** | `create-case-modal.blade.php` | Patient Profile | Creation | 9+ fields via `caseForm.*` + typeaheads | **Yes** (`resetCreateCaseForm`) | **Yes** | `modal-new-case:{patientId}` |
| **Edit case (profile)** | `edit-case-list-modal.blade.php` | Patient Profile | Edit | Same `caseForm.*` + status/end/discharge | Prefill via `openEditCase(id)` | **Yes** (`resetEditCaseForm`) | `modal-edit-case-list:{caseId}` |
| **Edit case (detail)** | `edit-case-modal.blade.php` | Case Detail | Edit | `caseEdit_*` classification + clinical | Prefill via `editCaseInfo()` | **Yes** (`cancelCaseInfo`) | `modal-edit-case:{caseId}` |
| **New appointment (patient)** | `booking-appointment-form-modal.blade.php` | Profile, Subjective Info, Appointments chain | Creation | date, time, duration, location, type, notes | **Yes** (`openBookingPanel`) | **Yes** (`resetBookingForm`) | `modal-booking:{patientId}` |
| **New / edit appointment (calendar)** | `appointment-form-modal.blade.php` | Appointments page | Create + edit | patient picker, schedule, type, notes | `openSlideover()` / edit prefill | **Yes** (`resetAppointmentForm`) | `modal-appointment:new` or `modal-appointment:{appointmentId}` |
| **Add patient** | `add-patient-modal.blade.php` | Patients list | Creation | 10+ fields + guardian block + search state | Opens fresh / reset on cancel | **Yes** (`resetAddModal`) | `modal-add-patient:global` |
| **New session** | inline in `cases/detail.blade.php` (`@if ($showSessionModal)`) | Case Detail | Creation | date, duration, progression, pain×2, notes, optional payment | **Yes** (`openSessionModal`) | No on close; **yes on reopen** | `modal-new-session:{caseId}` |
| **Edit session** | `edit-session-modal.blade.php` | Session panel (Livewire) | Edit | date, duration, progression, pain×2, notes | Prefill via `editSession()` | **Yes** (`resetEditSessionForm`) | `modal-edit-session:{sessionId}` |
| **Add exercise to session** | `add-session-exercise-modal.blade.php` | Session panel | Creation | exercise picker, sets/reps/duration/weight/equipment/notes | `resetCreateExerciseForm` on open | **Yes** | `modal-add-session-exercise:{sessionId}` |
| **Add session payment** | `add-session-payment-modal.blade.php` | Session panel | Creation | amount, date | `resetPaymentForm` on some opens | **Yes** | `modal-add-session-payment:{sessionId}` |
| **Assign template** | `assign-template-modal.blade.php` | Case Detail, Session panel | Creation | template picker (+ combobox search) | `openAssignTemplateModal` / reset | **Yes** | `modal-assign-template:{caseId}` or `{sessionId}` |
| **Upload document** | `upload-case-document-modal.blade.php` | Case Detail | Creation | file + category | `openDocumentUpload` / reset | **Yes** | `modal-upload-doc:{caseId}` (category only*) |
| **Edit referral & background** | `edit-case-referral-background-modal.blade.php` | Case Detail | Edit | referral + activity fields (~8+) | Prefill on open | **Yes** | `modal-edit-referral:{caseId}` |
| **Create exercise (library)** | `create-exercise-modal.blade.php` | Exercises page | Creation | name, desc, muscle, equipment, body, media | reset on open | **Yes** | `modal-create-exercise:global` |
| **Edit exercise (library)** | `exercise-form-modal.blade.php` / `exercise-details-edit-modal.blade.php` | Exercises page | Edit | multiple fields | Alpine draft variant on grid; modal close still resets server | **Yes** | `modal-edit-exercise:{exerciseId}` |

\*Upload document: **file inputs cannot be restored** from an in-memory store. Draft can preserve `caseUploadCategory` and show a hint that the file must be re-selected. Flag for product decision.

### Tier B — Lower field count; include if treating all edit modals uniformly

| Modal | Partial | Fields | Proposed key |
|-------|---------|--------|--------------|
| Edit case notes | `edit-case-notes-modal.blade.php` | 1 textarea | `modal-edit-case-notes:{caseId}` |
| Edit discharge summary | `edit-case-discharge-modal.blade.php` | 1 textarea | `modal-edit-discharge:{caseId}` |
| Close case | `close-case-modal.blade.php` | end date (+ copy) | `modal-close-case:{caseId}` |

These are single- or two-field modals but suffer the same accidental-close reset. **Defer or include** based on product preference.

### Tier C — Out of scope / different persistence model (needs your decision if any should be included)

| Modal / surface | Reason |
|-----------------|--------|
| **Fill template** (`fill-template-modal.blade.php`) | Answers auto-save to DB via `wire:model.live.debounce` on `fillAnswers.*`. Close calls `resetFillTemplateModal()` but re-open reloads from DB. Residual risk: last ~600ms debounce window before close. |
| **Export record** (`export-modal.blade.php`) | Section checkbox toggles for a GET export — not a create/edit workflow. Already uses custom `alpine-close-method` without wire reset. |
| **Confirm / delete dialogs** (`delete-patient-confirm-modal`, `activation-link-confirm-modal`, `remove-assigned-template-modal`, etc.) | Confirmation UX, not multi-field data entry. |
| **Success toasts-as-modals** (`upload-case-document-success-modal`, `assign-template-success-modal`) | Read-only acknowledgment. |
| **Preview / read-only** (`case-text-preview-modal`, template preview mode) | No editable draft. |
| **Finance modals** (`edit-transaction-modal`, `category-form-modal`) | Therapist-facing but finance domain, not patient/case workflow from the bug report. |
| **Subscribe / cancel subscription** | Billing confirmations, minimal input. |
| **Appointments legends modal** | Informational. |
| **Pain map modal** | Visual tool; separate interaction model. |
| **Add patient search sub-states** | Multi-step search (`idle` → `results` → `notfound`) intentionally preserves typed values **within** an open modal; loss happens only on full modal close. Draft wrapper must also persist `searchState` + `searchResults` if we want mid-flow recovery after accidental close during search. **Higher complexity** — call out explicitly. |

---

## New Session Modal — Non-`<x-form-modal>` Pattern

File: `resources/views/filament/physio/patients/cases/detail.blade.php` (~line 773)

| Aspect | Behavior |
|--------|----------|
| Visibility | Livewire `$showSessionModal` + `@if` mount (teleport to body) |
| Open | `wire:click="openSessionModal"` — **resets all** `sessionForm_*` to defaults |
| Backdrop / X | `wire:click="closeSessionModal"` — **only** sets `$showSessionModal = false`; Livewire values remain |
| Cancel | Same as close |
| Escape | **Not wired** on this overlay (unlike `<x-form-modal>`) |
| Re-open | Calls `openSessionModal` again → **wipes prior input** |

**Data loss today:** Yes, on re-open after accidental close (same user-visible symptom). Implementation will differ slightly from `<x-form-modal>` (custom close/open hooks on the Case Detail page / trait).

Livewire fields: `sessionForm_date`, `sessionForm_duration`, `sessionForm_progression`, `sessionForm_pain_before`, `sessionForm_pain_after`, `sessionForm_notes`, `sessionForm_paymentEnabled`, `sessionForm_paymentAmount`, `sessionForm_paymentDate`.

---

## Proposed Phase 2 Approach (per modal)

### 1. Reusable helper

Add `window.theralinkModalDraftForm(config)` (panel-scripts or `@script` block), modeled on `theralinkSubjectiveDraftForm`:

```js
{
  key: 'modal-new-case:42',
  fields: ['caseForm.title', 'caseForm.cause', ...],  // or flat prop names
  alpineShow: 'createCaseModalOpen',
  submitting: 'createCaseSubmitting',
  wireResetMethod: 'resetCreateCaseForm',
  submitEvent: 'close-create-case-modal',  // clear draft on success
  openMethod: null,  // optional: skip reset when restoring
}
```

Behaviors:

- **Debounced save** (300–500ms) on input/change from listed fields
- **On open:** if `get(key)` → rehydrate Livewire fields + show “Restored unsaved changes” banner; else run normal open/reset
- **Accidental close** (backdrop / Escape / X): `save` draft → set `alpineShow = false` → **do not** call `$wire.reset*`
- **Cancel:** `clear(key)` → `$wire.reset*()` → hide
- **Success:** listen for close/saved event → `clear(key)` (PHP already resets server state)

### 2. `<x-form-modal>` integration

Option A (minimal): each modal passes a custom `alpine-close-method` (e.g. `accidentalCloseNewCase()`) that hides without reset. Cancel keeps explicit reset + clear.

Option B (central): extend `form-modal` with optional draft-aware props. Higher blast radius; Option A matches existing export-modal precedent.

### 3. Open-trigger changes

Remove unconditional `$wire.reset*()` from open buttons when a draft exists, or always open then restore in `$nextTick` after a lightweight reset. **Preferred:** check store in Alpine open handler:

```js
openCreateCaseModal() {
  createCaseModalOpen = true;
  if (!Alpine.store('formDrafts').get(key)) {
    $wire.resetCreateCaseForm();
  }
  // draft helper init() restores if present
}
```

### 4. Edit modals

Edit modals prefill from DB on open. Draft layer sits **on top**:

- Open with draft → restore draft instead of DB prefill (user’s in-progress edits)
- Open without draft → existing `openEditCase` / `editCaseInfo` prefill
- Cancel → clear draft + reset (revert to DB on next open)
- Save success → clear draft

Key by **record id** (`caseId`, `sessionId`), not patient id.

### 5. Indicators

Reuse Subjective Info pattern: small inline banner inside modal body when `restored === true`.

---

## Key Namespace (proposed)

| Identifier | Key pattern | Scope id source |
|------------|-------------|-----------------|
| New case | `modal-new-case:{patientId}` | `$patient->id` |
| Edit case (profile list) | `modal-edit-case-list:{caseId}` | `$editingCaseId` |
| Edit case (detail) | `modal-edit-case:{caseId}` | case page id |
| Booking | `modal-booking:{patientId}` | patient |
| Calendar appointment (new) | `modal-appointment:new` | global per therapist session |
| Calendar appointment (edit) | `modal-appointment:{appointmentId}` | appointment id |
| Add patient | `modal-add-patient:global` | single list page |
| New session | `modal-new-session:{caseId}` | case |
| Edit session | `modal-edit-session:{sessionId}` | session |
| Add session exercise | `modal-add-session-exercise:{sessionId}` | session |
| Add session payment | `modal-add-session-payment:{sessionId}` | session |
| Assign template (case) | `modal-assign-template:case:{caseId}` | case |
| Assign template (session) | `modal-assign-template:session:{sessionId}` | session |
| Upload document | `modal-upload-doc:{caseId}` | case (category only) |
| Edit referral | `modal-edit-referral:{caseId}` | case |
| Create exercise | `modal-create-exercise:global` | exercises library |
| Edit exercise | `modal-edit-exercise:{exerciseId}` | exercise |

Use numeric internal ids (same as Subjective Info `subjective-overview:{patientId}`), not encrypted route ids.

---

## Decisions Needed Before Phase 2

1. **Confirm Tier A list** — Is the full table in scope, or start with New case + the explicitly named modals (Edit case, Assign template, Upload doc, New session)?
2. **Tier B** — Include single-field edit modals (notes, discharge, close case)?
3. **Upload document** — Category-only draft acceptable?
4. **Add patient** — Include search-state machine (`searchState`, results) in draft, or only the base form fields?
5. **Fill template** — Exclude (recommended) or add debounce-gap protection?
6. **Finance / subscription modals** — Explicitly out?

---

## Phase 2 Files Likely Touched (estimate)

| Area | Files |
|------|-------|
| Store / helper | `panel-scripts.blade.php` or new shared `@script` partial |
| Modal shell | `components/form-modal.blade.php` (optional prop only) |
| New case | `create-case-modal.blade.php`, `cases-list-section.blade.php`, `profile.blade.php` |
| Each in-scope modal | respective partial + host page Alpine scope |
| Case form typeahead | `case-form-fields.blade.php` (restore hook) |
| New session | `cases/detail.blade.php`, `PatientCaseDetail.php` (open/close only — no Action changes) |
| CSS | optional banner class in `form-modal.css` or patient CSS |

No changes to `CreateCaseAction`, `UpdateCaseAction`, or other domain Actions/Repositories.

---

## Verification Checklist (Phase 3 — for reference)

Per modal:

1. Type → backdrop close → reopen → restored + indicator
2. Type → Escape → reopen → restored
3. Type → X → reopen → restored
4. Type → Cancel → reopen → empty, no indicator
5. Type → successful submit → later reopen → empty
6. Patient/case A vs B isolation on creation modals

Global: Pest suite ×2 identical counts in Docker `app` container; no console errors; validation errors still display.

---

## STOP — Phase 1 Complete

Review the **Tier A / B / C** lists and **Decisions Needed** section before implementation. Do not wire drafts until the in-scope modal list is confirmed.
