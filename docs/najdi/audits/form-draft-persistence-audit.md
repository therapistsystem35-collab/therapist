# Form Draft Persistence Audit

Date: 2026-08-20

## Scope

Phase 1 recon only. No implementation changes were made.

## Summary

Current in-scope therapist-facing forms with the exact `Unsaved changes / Discard / Save changes` bar are all on the Filament physio `Subjective Info` SPA page:

1. `Overview` tab, `Identity & Contact` form
2. `Clinical Intake` tab
3. `Insurance & Referral` tab

I did not find any other therapist-facing Livewire/Filament page using this same dirty-state bar pattern today.

The current Referral/Reason for referral/Activities/Insurance restructure described in the prompt does **not** appear to be implemented yet as of 2026-08-20. Those sections still live on the `Subjective Info` page, so any later relocation should carry the same draft-persistence wrapper with them.

## Files Reviewed

- `resources/views/filament/physio/patients/folders/subjective-info.blade.php`
- `app/Filament/Physio/Patients/Pages/PatientSubjectiveInfo.php`
- `app/Filament/Physio/Patients/Concerns/ManagesPatientSubjectiveSections.php`
- `resources/views/filament/physio/patients/_portal-identity-fields.blade.php`
- `app/Providers/Filament/PhysioPanelProvider.php`
- `resources/views/filament/shared/pages/notifications.blade.php`
- `resources/views/filament/physio/patients/partials/fill-template-modal-store.blade.php`
- `app/Domains/Patients/Models/Patient.php`
- `app/Domains/Users/Models/User.php`

## In-Scope Forms

### 1. Overview: Identity & Contact

Location:
- `resources/views/filament/physio/patients/folders/subjective-info.blade.php`

Behavior:
- Local Alpine `x-data` holds `dirty` and `overviewSubmitting`
- Any `input` or `change` event marks the form dirty
- Save calls Livewire `$wire.saveOverviewDetails()`
- Discard calls Livewire `$wire.cancelPatientInfo()`
- Successful save dispatches `overview-form-saved`, which resets Alpine dirty state

Fields:
- Portal/shared identity fields from `_portal-identity-fields`
- Emergency contact name
- Emergency contact relation
- Family tel.

Notes:
- This form also includes conditionally locked/read-only identity fields depending on therapist edit permissions.
- `profileForm_email` can be editable here only if the identity service allows it; otherwise the DOM renders a locked read-only input with no binding.

### 2. Clinical Intake

Location:
- `resources/views/filament/physio/patients/folders/subjective-info.blade.php`

Behavior:
- Local Alpine `x-data` holds `dirty` and `clinicalSubmitting`
- Any `input` or `change` event marks the form dirty
- Save calls Livewire `$wire.saveClinicalIntakeDetails()`
- Discard calls Livewire `$wire.cancelPatientInfo()`
- Successful save dispatches `clinical-intake-form-saved`, which resets Alpine dirty state

Fields:
- Profession
- Education level
- Social status
- No. of children
- Mother name
- Father name
- Date of 1st visit
- Workplace / Employer
- Work phone
- Patient email read-only display
- Activities: personal / work / devices
- Clinical note

Notes:
- The `Patient email` field in this tab is explicitly read-only and must not be drafted.

### 3. Insurance & Referral

Location:
- `resources/views/filament/physio/patients/folders/subjective-info.blade.php`

Behavior:
- Local Alpine `x-data` holds `dirty` and `insuranceSubmitting`
- Any `input` or `change` event marks the form dirty
- Save calls Livewire `$wire.saveInsuranceReferralDetails()`
- Discard calls Livewire `$wire.cancelPatientInfo()`
- Successful save dispatches `insurance-referral-form-saved`, which resets Alpine dirty state

Fields:
- Insurance provider
- Holder name
- Insurance tel.
- Referred by Dr.
- Date of referral
- Chief complaint
- Past medical history
- Family history
- General health status
- Diagnosis

## Dirty-State Tracking Today

Dirty state is **not** tracked by Livewire.

Current pattern:
- Livewire owns the actual field values through many flat public properties such as `profileForm_profession`, `profileForm_note`, `profileForm_insurance_provider`, etc.
- Blade inputs bind directly with `wire:model`
- Alpine only tracks transient UI state per form block:
  - `dirty: false`
  - `*Submitting: false`
  - `markDirty()`
  - `resetDirty()`
- The form root listens to `x-on:input="markDirty()"` and `x-on:change="markDirty()"`

This means:
- The user sees the unsaved bar because Alpine knows the local form has changed.
- But the actual unsaved values still live only inside the current Livewire component instance.
- When Filament SPA navigation swaps the page component, those Livewire properties are destroyed and remounted from database state, so drafts disappear.

## Save / Discard Logic Today

Save and discard logic lives in `ManagesPatientSubjectiveSections`.

### Shared discard path

All three forms call:
- `cancelPatientInfo()`

Current behavior:
- Reloads all `profileForm_*` properties from the database via `fillProfileFormFromPatient($patient)`
- Clears section-specific validation errors for patient info rules
- Does not use any browser storage

Operationally, this means discard is already a "reset to last-saved DB state" action for the whole page model, even when triggered from the Clinical Intake or Insurance & Referral tabs.

### Save paths

- Overview: `saveOverviewDetails()` -> `executeOverviewSave()`
- Clinical Intake: `saveClinicalIntakeDetails()`
- Insurance & Referral: `saveInsuranceReferralDetails()`

Successful saves dispatch browser events:
- `overview-form-saved`
- `clinical-intake-form-saved`
- `insurance-referral-form-saved`

The Blade Alpine blocks listen for those events and flip `dirty` back to `false`.

## Existing Draft Storage Check

I found **no existing use of `localStorage` or `sessionStorage` for therapist form drafts** in the current codebase.

I did find unrelated storage usage:
- `public/js/filament/physio-ui-prefs.js` uses `localStorage` for therapist UI preferences
- `resources/views/filament/shared/laralcn/collapsed-groups-script.blade.php` uses `localStorage` for collapsed nav groups
- `public/js/login.js` uses `sessionStorage` for duplicate-submit protection

Those are unrelated to patient-form draft persistence and do not conflict with an in-memory Alpine store approach.

## Existing Alpine Store Registration Patterns

Two relevant precedents exist:

### Global/panel-level script injection

The physio panel already registers shared scripts through:
- `app/Providers/Filament/PhysioPanelProvider.php`
- especially `PanelsRenderHook::SCRIPTS_AFTER`
- currently rendering `resources/views/filament/physio/panel-scripts.blade.php`

This is the cleanest current panel-wide insertion point for a global `formDrafts` store.

### Store bootstrap style

Current store-registration pattern in the codebase:
- guard against double registration with a window flag
- register immediately if `window.Alpine` exists
- otherwise attach to `alpine:init`

Examples:
- `resources/views/filament/shared/pages/notifications.blade.php`
- `resources/views/filament/physio/patients/partials/fill-template-modal-store.blade.php`

That pattern is compatible with Filament SPA navigation and does not depend on `DOMContentLoaded`.

## Proposed Store Shape

Recommended store:

```js
Alpine.store('formDrafts', {
  drafts: {},

  save(key, data) {
    this.drafts[key] = data
  },

  get(key) {
    return this.drafts[key] ?? null
  },

  clear(key) {
    delete this.drafts[key]
  },
})
```

Recommended key strategy:

```text
subjective-overview:{patientId}
subjective-clinical-intake:{patientId}
subjective-insurance-referral:{patientId}
```

If the planned restructure moves sections to case-scoped pages later, use:

```text
{formIdentifier}:{patientId}
```

or, if truly case-specific:

```text
{formIdentifier}:{caseId}
```

Use the narrowest real record owner for the form being edited.

## Keying / Multi-Tab Safety

This design is safe for the prompt requirement.

Why:
- `Alpine.store()` is in-memory JavaScript state for the current browser tab/window runtime
- It survives Filament SPA in-app navigation in that runtime
- It is naturally cleared on hard refresh or tab close
- Separate browser tabs do not share JS memory, so two different patients open in two tabs do not cross-contaminate
- Separate popped-out windows also have separate JS runtimes, so they do not share drafts either

Within one tab:
- distinct keys prevent switching between patient A and patient B from showing the wrong draft
- separate keys per form prevent one tab section from overwriting another section's draft

## Field Inclusion / Exclusion Guidance

Draft only editable user-entered fields for the active form.

Explicit exclusions:
- Clinical Intake `Patient email` read-only field
- Any other read-only/locked DOM field rendered without edit permission

Practical rule:
- Do not serialize from generic DOM text content
- Do not scrape read-only display inputs
- Persist only the form values that map to editable Livewire properties for the current form

This is important on the Overview tab because some identity fields are editable only when `canTherapistEditIdentityField()` allows them. The locked version of those fields is rendered as read-only display markup and should never be written into the draft store.

## Sensitive / Encrypted Fields

Several in-scope fields are encrypted at rest on the server, including:
- `insurance_provider`
- `insurance_holder_name`
- `insurance_phone`
- `diagnosis`
- `note`
- `clinical_note`
- `pmh`
- `family_history`
- `emergency_contact_name`
- `emergency_contact_relation`
- user `address`

Assessment:
- I do **not** see a blocker to client-side in-memory drafting for these fields under the prompt's stated requirement.
- This is not Redis caching or server-side decrypted-data persistence.
- It is only the therapist's own plaintext input already present in the current browser during active editing.
- The data disappears on hard refresh / tab close, which matches the requested lifetime.

Tradeoff to note:
- Sensitive values will remain in tab memory until refresh or close, rather than disappearing immediately on in-app navigation.

Conclusion:
- Acceptable fit for this requirement, provided the project is comfortable with transient browser-memory retention inside the therapist's active tab session.
- No form in current scope is a clear "do not apply this pattern" outlier.

## Recon Conclusion

Approved implementation target for Phase 2, subject to review:

1. Add one global physio-panel `Alpine.store('formDrafts', ...)` using the existing `alpine:init` + window-guard pattern.
2. Apply it to all three current `Subjective Info` forms:
   - Overview
   - Clinical Intake
   - Insurance & Referral
3. Scope keys per form + patient id.
4. Restore drafts on mount/navigation return.
5. Clear drafts on successful save and on discard.
6. Exclude `Patient email` and any other read-only/locked field from drafting.
7. If Referral/Insurance/Activities move to another page later, carry the same wrapper there with updated keys; do not leave those relocated sections uncovered.

## Phase 2 Notes For Review

Recommended implementation posture:
- Treat this as a pure client-side wrapper around existing Livewire save/discard methods.
- Do not change validation, actions, services, or persistence rules.
- Reuse current browser events (`overview-form-saved`, `clinical-intake-form-saved`, `insurance-referral-form-saved`) to clear drafts after successful save.
- Hook store registration in a panel-level render hook or shared script view, not inside page-local `DOMContentLoaded` logic.
