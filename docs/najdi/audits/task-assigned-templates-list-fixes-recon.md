# Task Recon: Assigned Templates Section Fixes

Date: July 30, 2026

Scope for this note:
- Recon only
- No behavior changes implemented
- Hard stop before Phase 2 pending approval

## Summary

I confirmed the requested work touches the shared assigned-templates list on both case and session detail pages, the assign-template modal, and the newer fill-template slide-over.

Two suspected bugs were also confirmed as real:
- The template-name issue is not a missing Blade binding. The name is bound correctly, but the UI falls back to the literal string `Template` whenever `$entry->template` is null.
- The stray `8` is not leaked debug output. It is the current preview-text behavior rendering the first non-empty raw answer value for a filled entry.

## 1. Template name rendering bug

### Findings

The assigned templates row title is rendered here:
- [resources/views/filament/physio/patients/partials/assigned-templates-section.blade.php](/home/user/myproject/resources/views/filament/physio/patients/partials/assigned-templates-section.blade.php:28)

Current code:
- `{{ $entry->template?->name ?? 'Template' }}`

The list data is supplied through:
- [app/Filament/Physio/Patients/Concerns/ManagesAssignedTemplates.php](/home/user/myproject/app/Filament/Physio/Patients/Concerns/ManagesAssignedTemplates.php:9)
- [app/Filament/Physio/Patients/Pages/PatientCaseDetail.php](/home/user/myproject/app/Filament/Physio/Patients/Pages/PatientCaseDetail.php:16)
- [app/Filament/Physio/Patients/Pages/PatientSessionDetail.php](/home/user/myproject/app/Filament/Physio/Patients/Pages/PatientSessionDetail.php:7)
- [app/Domains/Templates/Repositories/FormEntryRepository.php](/home/user/myproject/app/Domains/Templates/Repositories/FormEntryRepository.php:28)

The relation is already eager-loaded twice:
- `listForCase()` / `listForSession()` both use `with('template')`
- `getAssignedTemplatesProperty()` also does `loadMissing(['template', 'answers'])`

That means this is not an eager-loading omission and not a missing `{{ $template->name }}` binding. The fallback is hiding a null relation.

### Likely root cause

The strongest code-level explanation is data loss at the relation level:
- `form_entries.template_id` is nullable and uses `nullOnDelete()`
- [database/migrations/2026_04_29_000031_create_form_entries_table.php](/home/user/myproject/database/migrations/2026_04_29_000031_create_form_entries_table.php:15)

So if a template record is deleted, existing assigned rows can remain while `template_id` becomes `null`, which would produce the exact observed fallback behavior.

### Conclusion

Confirmed bug:
- The UI currently masks null template relations by rendering `Template`.

Not yet proven from local code alone:
- Which exact historical path caused the null relations in the reported data set.

Recommendation:
- Treat this as a real bug.
- In Phase 2, fix the display behavior and, if possible, verify whether existing rows have null `template_id` values or whether another data path is clearing the relation.

## 2. Stray `8` text under the Physical Assessment row

### Findings

The list renders a preview line for filled entries here:
- [resources/views/filament/physio/patients/partials/assigned-templates-section.blade.php](/home/user/myproject/resources/views/filament/physio/patients/partials/assigned-templates-section.blade.php:31)

That preview text comes from:
- [app/Filament/Physio/Patients/Concerns/ManagesAssignedTemplates.php](/home/user/myproject/app/Filament/Physio/Patients/Concerns/ManagesAssignedTemplates.php:19)

Current behavior:
- It grabs the first answer whose value is non-empty
- It returns the raw stored value, truncated to 40 chars

So if the first answered field is a scale response, the list will show a bare value like `8`.

### Conclusion

Confirmed bug:
- This is not debug output.
- It is a UX issue caused by the current raw preview strategy.

Recommendation:
- If kept in scope for Phase 2, replace the raw preview line with either:
  - a labeled summary, or
  - a safer generic status snippet such as `Filled answer available`, or
  - a structured preview using field labels instead of raw values

## 3. Assign Template modal: current implementation

### Findings

Current modal:
- [resources/views/filament/physio/patients/partials/assign-template-modal.blade.php](/home/user/myproject/resources/views/filament/physio/patients/partials/assign-template-modal.blade.php:1)

Shared wrapper:
- [resources/views/components/form-modal.blade.php](/home/user/myproject/resources/views/components/form-modal.blade.php:1)

Page Alpine state:
- [resources/views/filament/physio/patients/cases/detail.blade.php](/home/user/myproject/resources/views/filament/physio/patients/cases/detail.blade.php:5)
- [resources/views/filament/physio/patients/sessions/detail.blade.php](/home/user/myproject/resources/views/filament/physio/patients/sessions/detail.blade.php:1)

The modal is a native `<select>` inside the shared `.tm-section` / `.tm-field` shell:
- no searchable control
- no grouped options
- no extra helper text beyond the subtitle

Filtering is already active-only:
- `getAssignPickerTemplatesProperty()` calls `ITemplateService::getAvailableTemplates()`
- repository methods `getSystemTemplates()` and `getCustomTemplates()` both use `->active()`
- [app/Filament/Physio/Patients/Concerns/ManagesAssignedTemplates.php](/home/user/myproject/app/Filament/Physio/Patients/Concerns/ManagesAssignedTemplates.php:15)
- [app/Domains/Templates/Repositories/TemplateRepository.php](/home/user/myproject/app/Domains/Templates/Repositories/TemplateRepository.php:16)

### Close button bug

Confirmed root cause:
- `assign-template-modal.blade.php` passes `alpine-close-method="assignTemplateModalOpen = false"`
- [resources/views/filament/physio/patients/partials/assign-template-modal.blade.php](/home/user/myproject/resources/views/filament/physio/patients/partials/assign-template-modal.blade.php:7)

But the shared component always appends `()` when `alpineCloseMethod` is provided:
- [resources/views/components/form-modal.blade.php](/home/user/myproject/resources/views/components/form-modal.blade.php:16)

That produces an invalid Alpine expression equivalent to:
- `assignTemplateModalOpen = false()`

Impact:
- The close `X` is broken
- The same shared close path likely also affects overlay-click and Escape for this modal
- The explicit Cancel button still works because it bypasses the shared `alpine-close-method` path and uses its own inline handler

### UX state

The report of “bare dropdown + Cancel/Assign with minimal styling/spacing” matches the current markup. It is functional but sparse relative to the rest of the patient detail UI.

## 4. Delete action for assigned templates

### Findings

Current row actions only expose Fill/Edit:
- [resources/views/filament/physio/patients/partials/assigned-templates-section.blade.php](/home/user/myproject/resources/views/filament/physio/patients/partials/assigned-templates-section.blade.php:36)

Data model observations:
- Assigned rows are `FormEntry` records
- The reusable template definition is `Template`
- `FormEntry` already has its own `is_active` flag plus repository/service methods to toggle it
- [app/Domains/Templates/Models/FormEntry.php](/home/user/myproject/app/Domains/Templates/Models/FormEntry.php:15)
- [database/migrations/2026_07_30_000001_add_is_active_to_form_entries_table.php](/home/user/myproject/database/migrations/2026_07_30_000001_add_is_active_to_form_entries_table.php:13)
- [app/Domains/Templates/Repositories/FormEntryRepository.php](/home/user/myproject/app/Domains/Templates/Repositories/FormEntryRepository.php:122)
- [app/Domains/Templates/Services/FormEntryService.php](/home/user/myproject/app/Domains/Templates/Services/FormEntryService.php:212)

This strongly suggests the intended action should be unassign/deactivate the case/session usage, not delete the reusable template definition itself.

### Existing confirmation patterns

Higher-risk destructive action:
- session delete uses typed `DELETE`
- [resources/views/filament/physio/patients/sessions/detail.blade.php](/home/user/myproject/resources/views/filament/physio/patients/sessions/detail.blade.php:633)

Lower-risk patterns also exist:
- `wire:confirm` is used elsewhere for simpler deletion flows

### Audit logging

I did not find an existing assigned-template delete/unassign action yet, but the task rule is consistent with the codebase:
- destructive state changes should go through Action -> Service -> Repository
- audit writes should go through `AuditLogService`

Recommendation:
- Model this as unassign/deactivate of the `FormEntry` record, not deletion of `Template`
- Because filled clinical answers may become inaccessible, use an explicit confirmation modal rather than a silent click
- Typed `DELETE` may be heavier than needed, but a modal warning should likely be mandatory

## 5. View toggle for filled data

### Findings

Current list behavior:
- rows show `Fill` when `filled_at` is null
- rows show `Edit` when `filled_at` is set
- both go straight to `openFillTemplateModal(...)`
- [resources/views/filament/physio/patients/partials/assigned-templates-section.blade.php](/home/user/myproject/resources/views/filament/physio/patients/partials/assigned-templates-section.blade.php:39)

That method opens the editable fill slide-over directly:
- [app/Filament/Physio/Patients/Concerns/ManagesAssignedTemplates.php](/home/user/myproject/app/Filament/Physio/Patients/Concerns/ManagesAssignedTemplates.php:37)

So yes, current behavior is edit-first with no read-only intermediate state.

### Reuse potential

There is already a shared field-render partial with `mode` support:
- [resources/views/filament/physio/templates/partials/template-field-render.blade.php](/home/user/myproject/resources/views/filament/physio/templates/partials/template-field-render.blade.php:1)

However, its current preview branch only renders disabled empty controls. It does not yet bind stored answers into preview mode. So it is a good structural base, but not a drop-in read-only solution yet.

### Recommendation

Preferred interaction:
- add a distinct `View` action for filled rows
- keep `Edit` for the existing fill/save flow

Why:
- easiest mental model for therapists
- least surprising behavior change
- avoids burying edit mode behind a second toggle inside the slide-over

## Recommended Phase 2 scope

If approved, the cleanest implementation path looks like:

1. Fix the template-name fallback behavior and verify whether null template relations exist in current data.
2. Replace raw preview text so filled rows do not show unlabeled values like `8`.
3. Fix assign-modal close wiring by using the shared component correctly.
4. Improve assign-modal layout and selection UX.
5. Add a `View` action for filled rows and keep `Edit` as a separate action.
6. Add a delete/unassign action that deactivates or removes the `FormEntry` usage through Action -> Service -> Repository with audit logging.

## Hard stop / approval gate

Phase 1 recon is complete.

I have not started Phase 2 implementation. Approval is still needed before changing code for:
- the template-name bug
- the stray preview-value issue
- modal UX and close behavior
- the new view action
- the delete/unassign action
