# Template question builder — add/delete/reorder + locked-state UX — Phase 1 Recon

Date: 2026-08-01
Scope: read-only recon. No code changed. This is the only file created by this recon.

---

## 1. Page identity, and reconciling the "dummy prototype" docs (STALE)

Confirmed by reading the class directly: `app/Filament/Physio/Templates/EditTemplate.php` (`Filament\Pages\Page`, slug `templates/create`, panel path `physio-dashboard` from `PhysioPanelProvider::path('physio-dashboard')`) → real URL `physio-dashboard/templates/create?template={id}`, exactly the route named in the task brief. View: `resources/views/filament/physio/templates/edit-template.blade.php`.

**This is the one and only "Custom Templates" question-builder feature.** There is no separate/newer implementation and no `/physio-dashboard/patient-templates` route in the current codebase — I grepped the whole app for a `patient-templates` slug and found nothing. The task brief's mention of that path refers to what is now a renamed/rebuilt page:

- Older recon docs (`task-2-delete-guard-recon.md`, `task-5-field-type-parity-recon.md`, `task-8-templates-ui-bugs-recon.md`, all dated 2026-07-29) correctly describe a state that existed **at that time**: a `PatientTemplates.php` page at slug `patient-templates`, and a separate `TemplatesList`/`EditTemplate`/`PreviewTemplate` set that was mock UI backed by `DummyPhysioTemplateCatalog::all()`, with zero DB persistence.
- That state no longer exists. Commit `6f2dc98d` "feat(templates): enhance template and form entry management" (2026-07-30 13:19:35 +0300) rebuilt `TemplatesList`, `EditTemplate`, `PreviewTemplate`, and `TemplateDetails` on top of the real `Template`/`TemplateField`/`FormEntry`/`FormAnswer` domain (`ITemplateService`, `CreateCustomTemplateAction`, `UpdateCustomTemplateAction`). I confirmed this directly by reading all four page classes end to end — none of them reference `DummyPhysioTemplateCatalog` anywhere; `TemplatesList::loadTemplates()` calls `$this->templateService->listVisibleToTherapist(...)`, and `EditTemplate::saveTemplate()` calls the real create/update actions.
- `docs/najdi/audits/task-templates-ui-fixes-recon.md` (also 2026-07-30, same day) already flagged this for the list page specifically ("this part is already implemented against real data ... which differs from the state described in the pre-existing task-8 recon doc — that doc was written against an older mock-data version of this page; it has since been replaced"). This recon confirms the same is true for `EditTemplate`/`PreviewTemplate`, not just the list page — they moved off dummy data in the same commit.
- **`app/Filament/Physio/Support/DummyPhysioTemplateCatalog.php` still exists as a file but is dead code.** I grepped the entire `app/` and `resources/` trees for `DummyPhysioTemplateCatalog` and the only hit is the class's own definition — nothing constructs or calls it anymore. Same for `public/js/filament/filament/edit-template.js` (Section 4) — it's a leftover static JS file from the old mock prototype, not enqueued or referenced by any current Blade/view/provider. Neither file is touched by the current page and neither should be assumed "live" by anyone reading old recon docs.

**Recommendation:** treat every "dummy/mock prototype" claim about `TemplatesList`/`EditTemplate`/`PreviewTemplate`/`TemplateDetails` in docs dated 2026-07-29 or earlier as stale. `DummyPhysioTemplateCatalog.php` and `public/js/filament/filament/edit-template.js` are candidates for deletion in a future cleanup pass, but that's out of scope here since the task didn't ask for it and deleting is a separate, low-risk-but-unrequested change.

---

## 2. The locking rule — confirmed template-wide, not per-question

Traced the full chain:

- Blade gate: `edit-template.blade.php:74,91,113,127,140,161,170,185,193,200,205` — every mutable control (Add Question button, field inputs, type select, required toggle, option add/remove, scale min/max/step, Delete button, "add question after" insert bar) is wrapped in `@unless ($this->fieldsAreLocked())`.
- `EditTemplate::fieldsAreLocked()` (`EditTemplate.php:278-291`): returns `false` if creating a new template (not editing); otherwise delegates to `ITemplateService::canMutateCustomTemplateFields($template, $therapistId)`.
- `TemplateService::canMutateCustomTemplateFields()` (`TemplateService.php:256-263`):
  ```php
  public function canMutateCustomTemplateFields(Template $template, int $actingUserId): bool
  {
      if (! $this->canEditCustomTemplateMetadata($template, $actingUserId)) {
          return false;
      }
      return ! $this->templateRepository->templateHasAnsweredData($template);
  }
  ```
- `TemplateRepository::templateHasAnsweredData()` (`TemplateRepository.php:135-142`):
  ```php
  return FormAnswer::query()
      ->whereHas('templateField', fn ($query) => $query->where('template_id', $templateId))
      ->exists();
  ```

**This confirms the first hypothesis in the task brief, not the narrower one.** The check is: *does this template have ≥1 `FormAnswer` row anywhere, for any patient, any case/session, tied to any of its fields* — a single boolean gate on the whole template. It is **not** per-question (a single answered question locks every field on the template, including ones nobody has ever answered) and it is **not** based on `FormEntry.filled_at`/assignment alone — merely assigning a template to a case (creating a `FormEntry` with `filled_at = null`) does **not** lock it, because `FormAnswer` rows are only written by the separate answer-save action (`FormEntryRepository::saveAnswer()` → `FormAnswer::updateOrCreate()`, confirmed at `FormEntryRepository.php:71`), not at assignment time. Locking only kicks in once a therapist/patient actually submits at least one answer.

`updateCustomTemplate()` (`TemplateService.php:121-173`) enforces the same rule server-side, independent of the Blade: if `canMutateCustomTemplateFields()` is false, submitted fields are only accepted if they exactly match the existing active fields (`fieldsMatchActiveTemplateFields()`); otherwise it throws a `ValidationException` on `newTemplate_fields`. So even a manipulated Livewire payload can't bypass the lock — this is a real server-side guard, not just a hidden button.

**Interesting adjacent finding — per-field granular delete already exists at the service layer, just unused:** `TemplateService::removeFieldFromTemplate(TemplateField $field)` and `archiveField(TemplateField $field)` (`TemplateService.php:265-279`) already implement "if this one field has answered data, soft-archive it (`archived_at`) instead of hard-deleting; otherwise hard-delete it." I grepped for callers and found none — no page, controller, or Livewire component calls either method. This is dead-but-correct code that models exactly the kind of per-field distinction a future "delete a single question from a used template, only if that specific question was never answered" feature would need, but it is not wired to `EditTemplate` today, and `EditTemplate`'s own field mutation model (Section 3) doesn't operate field-by-field against the DB at all — it diffs the whole submitted array on save.

---

## 3. "Add question" — already exists, correctly gated

Confirmed **not** missing. Three separate entry points in `edit-template.blade.php`, all wrapped in `@unless ($this->fieldsAreLocked())`:

- Header button, `+ Add Question` (line 75) → `wire:click="addField"`.
- Empty-state button when `$newTemplate_fields === []` (line 92) → same `addField`.
- Per-question inline "insert after this one" bar at the bottom of every question card (lines 205-215) → `wire:click="addFieldAfter({{ $index }})"`.

Backing methods exist and are tested: `EditTemplate::addField()` (appends an empty row) and `addFieldAfter(int $afterIndex)` (splices after a given index) — `EditTemplate.php:108-121`. `TemplatesBuilderPageTest.php` (`it inserts a new question after the selected index from the inline add bar`) exercises `addFieldAfter` directly. When locked, none of the three buttons render — confirmed by reading the `@unless` guards; there's no dead/hidden markup left over in the locked branch.

---

## 4. Drag-handle — pure decorative markup, no reorder logic anywhere

Confirmed the ⠿ handle (`edit-template.blade.php:103-106`) is inert:
```blade
<div class="drag-handle" aria-hidden="true">
    <span></span><span></span><span></span>
    <span></span><span></span><span></span>
</div>
```
`aria-hidden="true"`, no `wire:sortable`/Alpine `x-sortable`/`draggable` attribute, no `data-*` hook for JS to bind to.

- No JS anywhere wires it up. `public/js/filament/filament/edit-template.js` does contain drag-handle markup and a full in-memory mock question CRUD (`questions` array, `renderQuestionCard`, etc.) — but this file targets element IDs (`#questions-builder-list`, `#question-selector-backdrop`) that don't exist in the current Blade (`edit-template.blade.php` only has the `.questions-builder-list` **class**, no matching ID), and the file itself is not `@push`ed or enqueued by `edit-template.blade.php` or any provider (grepped for `edit-template.js` across `resources/` and `app/`, only self-references). It's an orphaned leftover from the old dummy-prototype JS (Section 1) — the drag handle it renders was never live for real data either. Do not treat this file as a reference implementation of intended drag behavior beyond "here's what the markup should look like."
- No reorder method exists on the backend. Grepped `app/` for `reorderField`/`moveField`/`updateFieldOrder`/`sortField` — the only near-matches are `removeField`/`removeFieldOption` (delete, not reorder). There is no Livewire method that accepts a new index ordering.
- Order is currently determined only by **array position at save time**, not by any explicit reorder action. `TemplateService::updateCustomTemplate()` (line 154-160), when fields are mutable, deletes every existing `TemplateField` row and calls `persistFields()` fresh; `persistFields()` (`TemplateService.php:381-408`) sets `order_indx: $index + 1` from the submitted array's PHP-array position. So **if** the `newTemplate_fields` Livewire array were reordered client-side (e.g. via Alpine + a sort library reordering the underlying array before save), the existing save path would already persist the new order correctly with zero backend changes — the only missing piece is the client-side drag interaction itself and, ideally, an immediate `wire:click`-free array-swap method so the on-screen "Question N" numbering and required-count stay live without a full save round trip.

---

## 5. Delete-question — exists and works, but with no confirmation step

Confirmed in code, working today, gated by lock:

- Blade: `edit-template.blade.php:199-203` → `<button type="button" wire:click="removeField({{ $index }})">Delete</button>`, inside `@unless ($this->fieldsAreLocked())`.
- Backing method: `EditTemplate::removeField(int $index)` (`EditTemplate.php:123-131`) — `unset()`s the array slot and re-indexes with `array_values()`.
- **This is a single click with zero confirmation** — no modal, no `wire:confirm`, no "are you sure" of any kind. It removes the row from the in-memory Livewire array immediately; the actual DB delete only happens later, on `saveTemplate()`, via the same delete-all/recreate-fresh path described in Section 4. So a misclick before saving is recoverable (just re-add it and hit Save), but a misclick immediately followed by (or already having) a Save click is not — the field and, if `saveTemplate()` succeeds, its `TemplateField` row are gone. `TemplatesBuilderPageTest.php` has no test at all exercising `removeField()` directly (the existing tests exercise `addField`/`addFieldAfter` and full-array `set()` calls, not the delete button's method) — this is a real, currently-untested code path, separate from the "add confirmation" UX gap.

---

## 6. Sticky footer vs. sidebar action duplication

Confirmed real duplication, and confirmed it is **not** an established pattern reused elsewhere — `builder-footer` (the sticky bottom bar) only appears in this one Blade file (grepped `resources/views/` for the class name).

- Sidebar "Actions" card (`edit-template.blade.php:245-258`): Preview Template + Save/Update button, stacked vertically. No Cancel button here.
- Page-wide sticky footer (`edit-template.blade.php:262-273`, `.builder-footer { position: sticky; ... }` per `templates.css:1134-1148`): Cancel + Preview Template + Save/Update button, in a row.

Both fire the same two Livewire actions (`previewTemplate`, `saveTemplate`); Cancel only exists in the footer. This reads as accidental duplication carried over from whatever redesign added the sticky footer, not an intentional two-tier action pattern (there's no other page with a matching sidebar-plus-sticky-footer action combo to justify it as "this app's convention").

---

## 7. Scope recommendation

### Safe to fix now (zero filled entries — `fieldsAreLocked() === false`)
These don't touch the answered-data protection at all, since the guard is already enforced server-side independent of the UI:
- **Add question**: already fully built (Section 3) — nothing to do here beyond polish (spacing/alignment, Section 8 below).
- **Delete question**: backend works today; add a confirmation step (modal or `wire:confirm`) purely as a UX safety net before `removeField()` fires, since it's a destructive, currently un-confirmed action even on an unlocked (never-answered) template. No service/repository change needed — this is Blade + a small Livewire modal-state property, same pattern already used for `TemplatesList`'s own delete/deactivate confirmation modal (`confirmTemplateAction`/`showActionModal` in `TemplatesList.php:93-142`), which is a ready-made reference for the confirm-dialog pattern already established elsewhere in this feature.
- **Reorder**: needs (a) a drag interaction added to the existing decorative handle (Alpine + a small sort library, or Livewire's built-in approach) that mutates `$newTemplate_fields`' PHP array order client-side, and (b) no backend change required — `persistFields()` already derives `order_indx` from array position on save (Section 4). If instant persistence (not just "reorders happen, then Save writes it") is wanted, add one Livewire method (e.g. `reorderFields(array $orderedIds)`) that reindexes the array — cheap, mirrors the existing `removeField`/`addFieldAfter` shape.

### Needs a product decision (templates with ≥1 `FormAnswer` — `fieldsAreLocked() === true`)
- **Whether to ever allow deleting/reordering a *specific* unanswered question on an otherwise-locked template.** Today the lock is all-or-nothing at the template level (Section 2) even though `TemplateService::removeFieldFromTemplate()`/`archiveField()` already exist and could support a narrower per-field rule (delete only if that specific field's `fieldHasAnsweredData()` is false, else archive it). Building that UI would require: exposing per-field lock state in the Blade (currently `fieldsAreLocked()` is one flag for the whole form, not indexed per field), wiring `removeFieldFromTemplate`/`archiveField` into `EditTemplate`, and deciding what "archived" means for existing `FormAnswer` history display (Section 2's `archived_at` column has no read-side UI anywhere today — not checked in this recon, worth a follow-up look before promising it). This is real, scoped work, not a quick add — flagging it as a decision rather than doing it.
- **What happens to existing answers if a question is later removed from a template that already has entries** — there's no existing product rule to point to; the current `archiveField()` behavior (soft-archive, keep the `FormAnswer` rows, `TemplateField.archived_at` set) is the only precedent in the codebase, but nothing surfaces an archived field's historical answers back to the therapist anywhere I found. Recommend explicitly deciding whether archived fields' past answers stay visible on `TemplateDetails`/case usage views before building any locked-template mutation.
- **Locked messaging copy** (task's ask: "X existing patient entries reference these questions" instead of the current generic line at `edit-template.blade.php:82-84`) is safe to change today — it's a pure copy/query change, no schema or guard logic involved. `TemplateDetails::loadCaseUsages()` (`TemplateDetails.php:70-76`, via `IFormEntryService::listCaseUsagesForTemplate`) already knows how to enumerate case usages for a template and would be the natural source for a real count; `EditTemplate` doesn't currently load that collection, so this needs a small addition (inject `IFormEntryService`, call the same listing method, count it) rather than a new domain method.

---

## 8. Polish scope (both locked and unlocked states)

- Question-card spacing/alignment: no code changes surfaced during recon that block this — purely CSS in `public/css/filament/Physio/Pages/templates.css`; happy to eyeball/tighten alongside Phase 2 implementation once scope is approved.
- Sticky-footer/sidebar duplication (Section 6): recommend collapsing to one action surface. Given the footer is sticky (always visible while scrolling a potentially long question list) and the sidebar duplicates it without Cancel, the sticky footer looks like the more complete/intentional one — suggest keeping the footer as the single action row and either removing the sidebar's redundant Preview/Save buttons or repurposing that sidebar card for summary-only content (it already shows question/required counts above the buttons). This is a call for Najdi to confirm before touching it, since removing sidebar buttons is a visible behavior change even though it's not destructive to data.

---

## Open questions for Najdi

1. Do you want per-field granular unlock (delete/reorder only never-answered questions on an otherwise-used template) in a later phase, given `removeFieldFromTemplate()`/`archiveField()` already exist unused at the service layer? Or should the template-wide lock stay all-or-nothing indefinitely?
2. For the sticky-footer/sidebar duplication (Section 6/8): OK to remove the sidebar's Preview/Save buttons and keep only the sticky footer, or is there a reason (e.g. a mobile/responsive breakpoint where the sticky footer is hidden and the sidebar becomes the only way to save) that I should check before proposing removal? I did not find such a breakpoint in `templates.css` but didn't do a full responsive audit as part of this recon.
3. Should `DummyPhysioTemplateCatalog.php` and `public/js/filament/filament/edit-template.js` be deleted as part of this task's cleanup, or tracked separately? Neither is referenced anywhere; leaving them creates exactly the kind of stale-doc confusion this recon had to untangle in Section 1.

---

## Stop gate

Per the task brief, this is the end of Phase 1. Waiting for approval before starting Phase 2 implementation.
