# Task — Template Fill-Out Modal Redesign (Case Page): Phase 1 Recon

Date: 2026-07-30  
Scope: read-only recon before redesigning the Physio case/session **fill template** modal UX.  
Related prior work: [task-4-fill-screen-recon.md](./task-4-fill-screen-recon.md) (Phase 2 complete — functional fill UI shipped 2026-07-29).

**Hard stop:** Phase 2 is blocked until Najdi approves this recon.

---

## Executive summary

The fill-out modal is **implemented and working** (assign → fill → autosave → persist), but the **presentation layer is cramped and visually weaker than the Preview page**. Root causes are structural, not domain:

1. **No shared field-rendering partial** — fill modal and Preview page duplicate markup independently; Preview has better spacing/scale styling.
2. **`tm-modal--wide` is a no-op** — class is passed but has **zero CSS rules**; modal stays at default **680px** max-width.
3. **Missing body padding** — fill form uses bare `.tm-form-body` (padding `0`) and skips the `.tm-section` wrapper that assign modal uses; fields sit flush against modal edges.
4. **Unstyled footer class** — fill modal uses `.tm-form-footer`, but CSS only defines `.tm-footer` (different name).
5. **Scale buttons are small** — fill modal: 36×36px buttons, 6px gap; Preview: responsive grid with larger cells and min/max labels.
6. **No live save feedback** — subtitle is static “Changes save automatically.” with no per-field or modal-level saved indicator.
7. **Modal mount pattern differs from newer case modals** — fill modal is always in DOM (not `@if`-gated + `x-teleport="body"`); visibility is local Alpine `x-data`, not `Alpine.store()`.

Phase 2 should prioritize **layout/sizing + shared field partial + save feedback**, not persistence changes.

---

## 1. Modal component location

### Entry points (case page)

| Layer | Path |
|-------|------|
| Livewire page | `app/Filament/Physio/Patients/Pages/PatientCaseDetail.php` |
| Route slug | `patients/case` (query: `patient_id`, `case_id`) |
| Case detail view | `resources/views/filament/physio/patients/cases/detail.blade.php` |
| Assigned templates section | `resources/views/filament/physio/patients/partials/assigned-templates-section.blade.php` (included after Physical Examination, before Documents) |
| **Fill modal partial** | `resources/views/filament/physio/patients/partials/fill-template-modal.blade.php` |
| Modal shell component | `resources/views/components/form-modal.blade.php` |
| Fill/assign logic trait | `app/Filament/Physio/Patients/Concerns/ManagesAssignedTemplates.php` |
| Save queue (in-flight coalescing) | `app/Filament/Physio/Patients/Support/FormEntryAnswerSaveQueue.php` |
| Domain save | `SaveFormEntryAnswerAction` → `FormEntryService::saveAnswer()` |

### Also used on session detail

Same partials/trait on `PatientSessionDetail` (`patients/session`) via identical `@include` of `assigned-templates-section.blade.php`.

### Open flow

1. User clicks **Fill** / **Edit** on an assigned template row.
2. Button: `wire:click="openFillTemplateModal({{ $entry->id }})"` + `x-on:click="fillTemplateModalOpen = true"`.
3. Livewire sets `fillingEntryId`, seeds `fillAnswers` from existing answers, dispatches `open-fill-template-modal` (**no listener found** — dead event).
4. Alpine toggles `fillTemplateModalOpen` on page-root `x-data` (case detail line 25).

### Preview page (comparison target)

| Layer | Path |
|-------|------|
| Livewire page | `app/Filament/Physio/Templates/PreviewTemplate.php` (slug `templates/preview`) |
| View | `resources/views/filament/physio/templates/preview-template.blade.php` |
| CSS | `public/css/filament/Physio/Pages/templates.css` (`.template-preview`, `.field-group`, `.scale-options`) |

Preview is a **full page**, not a modal — inherently more breathing room.

---

## 2. Shared rendering with Preview?

**No.** Fill modal and Preview are **separate Blade implementations**.

| Concern | Fill modal | Preview page |
|---------|-----------|--------------|
| View file | `fill-template-modal.blade.php` | `preview-template.blade.php` |
| CSS | `form-modal.css` + `assigned-templates.css` (`tm-*`, `at-*`) | `templates.css` (`.template-preview`) |
| Inputs | Live, editable (`wire:model` / `wire:click`) | All `disabled` |
| Domain helpers | `selectOptionsForField()`, `scaleConfigForField()` on trait | `previewOptionsForField()`, `previewScaleForField()` on page |
| Field iteration | `displayFieldsForEntry($fillingEntry)` | `previewFields()` |

**Shared today:** `TemplateFieldType` enum, `FormEntryService::normalizeSelectOptions()` / `normalizeScaleConfig()`, field ordering via `order_indx`.

**Drift already present:**

| Type | Fill modal | Preview |
|------|-----------|---------|
| `boolean` | Yes/No `<select>` (`""` / `"1"` / `"0"`) | Disabled radio buttons |
| `multiselect` | Live checkbox group | Disabled checkbox cards (`.choice-item`) |
| `scale` | Small `.at-scale-btn` row, no min/max labels | Grid `.scale-options` + `.scale-labels` min/max |
| `section` | `.at-fill-section` (14px title + HR) | `.template-preview-section-label` (16px bold) |

**Phase 2 recommendation:** extract a shared **read-only vs editable** field partial (or Blade component) parameterized by `$mode = 'fill'|'preview'` and `$answers` binding — single styling source under `tpl-fillout-*` scoped CSS.

---

## 3. Current modal constraints

### Modal type

**Custom Pattern A modal** — `<x-form-modal>` (Alpine visibility + Livewire reset), **not** a native Filament `Action` modal.

### Sizing (confirmed)

```33:48:public/css/filament/form-modal.css
.tm-modal {
    width: 100%;
    max-width: 680px;
    ...
    max-height: calc(100dvh - 4rem);
    ...
}
```

Fill modal requests wider sizing:

```8:16:resources/views/filament/physio/patients/partials/fill-template-modal.blade.php
<x-form-modal
    ...
    modal-class="tm-modal--wide"
>
```

**Finding:** `tm-modal--wide` appears **only in this Blade file**. Grep across `public/css/` returns **no matching rule**. Effective max-width remains **680px**.

Other modal size modifiers that **do** exist: `.tm-modal--confirm` (`max-width: 28rem`).

### Body scroll

`.tm-modal__body` has `overflow-y: auto` and flex growth — internal scroll works **if content exceeds max-height**. Problem is horizontal padding and field density, not scroll mechanism.

### Padding gap (cramped feel)

| Element | Padding |
|---------|---------|
| `.tm-modal__body` | **none** (only overflow) |
| `.tm-section` (used by assign modal) | `1.1rem 1.5rem 0` |
| Fill modal `.tm-form-body` | `padding: 0` (explicit reset in CSS) |

Fill modal places fields directly in `.tm-form-body` **without** `.tm-section` — content lacks the 1.5rem horizontal inset assign modal has.

### Footer styling bug

Fill modal footer:

```151:158:resources/views/filament/physio/patients/partials/fill-template-modal.blade.php
        <div class="tm-form-footer">
            <button type="button" class="tm-btn tm-btn--primary" ...>Done</button>
        </div>
```

CSS defines `.tm-footer` (padding, border-top, background) — **not** `.tm-form-footer`. Footer is effectively unstyled. Same mismatch on `assign-template-modal.blade.php`.

### Alpine / teleport / Livewire boundary

**Current fill modal:**

- Visibility: page-root Alpine `x-data` → `fillTemplateModalOpen: false` (case detail line 25).
- **Not** `Alpine.store()` — local state on `.case-detail-page`.
- **Not** `x-teleport="body"` — modal HTML lives inline inside assigned-templates section (~line 392 of case detail), always mounted.
- Overlay: `.tm-overlay` with `position: fixed; z-index: 9999` (form-modal.css).

**Contrast — newer case modals (Log Session, Delete Case):**

```624:627:resources/views/filament/physio/patients/cases/detail.blade.php
    {{-- Mount only while open so Livewire binds wire:click / wire:model on  --}}
    {{-- the teleported tree (always-on + x-teleport leaves actions dead).  --}}
    @if ($showSessionModal)
    <template x-teleport="body">
```

Session/delete modals use **`@if` mount-while-open + `x-teleport="body"`** because always-on teleported trees break `wire:click` binding after Livewire morph.

Fill modal avoids this by staying **always mounted** in the page tree (wire directives remain bound). Trade-off: modal DOM always present; no teleport escape from transformed ancestors (lower risk today, but inconsistent with documented pattern in `modal-overlay.css`).

**Phase 2 note:** If redesign moves to slide-over or `@if`-gated teleport, follow the session-modal mount pattern **or** use `Alpine.store()` for visibility across remorph boundaries (notifications pattern). Project rules require `Alpine.store()` when crossing `x-teleport="body"` with state that must survive Livewire remorphs.

### Slide-over precedent (case creation)

`public/css/filament/Physio/Patient/patientCase.css` defines `.physio-case-drawer-backdrop` / `.physio-case-drawer-panel` — right-side slide-over, `max-width: 36rem`, full-height, scrollable body. Viable Phase 2 alternative to centered modal for long templates.

---

## 4. Auto-save behavior

### Trigger matrix (per field type)

| Field type | Livewire binding | Save trigger |
|------------|------------------|--------------|
| `text` | `wire:model.live.debounce.600ms` | ~600ms after last keystroke |
| `textarea` | `wire:model.live.debounce.600ms` | ~600ms after last keystroke |
| `number` | `wire:model.live.debounce.600ms` | ~600ms after last keystroke |
| `date` | `wire:model.live.debounce.600ms` | ~600ms after last change |
| `select` | `wire:model.live` | Immediate on change |
| `boolean` | `wire:model.live` | Immediate on change |
| `multiselect` | `wire:model.live` (checkbox array) | Immediate on each toggle |
| `scale` | `wire:click="setFillAnswer(...)"` | Immediate on button click |

**No blur-based save.** No batched multi-field save. Each field saves independently.

### Persistence chain

```
updatedFillAnswers() / setFillAnswer()
  → serializeFillAnswerValue()  (multiselect → JSON string)
  → persistFillAnswer()
  → FormEntryAnswerSaveQueue::persist()  (in-flight coalescing per fieldId)
  → SaveFormEntryAnswerAction → FormEntryService::saveAnswer()
```

Queue behavior (`FormEntryAnswerSaveQueue`):

- If save already in-flight for field X, new value stored in `$pending[X]` and flushed after current save completes.
- Ensures rapid typing / double-clicks coalesce to **last value** (tested in `CaseTemplateFillTest` + unit queue test).
- **Not** a timer debounce — debounce is Livewire-side only for text fields.

### Feedback today

| Signal | Behavior |
|--------|----------|
| Success | **Silent** — no toast, no “Saved” indicator |
| Validation failure | Inline `$fillFieldErrors[$fieldId]` → `.tm-error.at-fill-error` under field |
| Modal subtitle | Static string: “Changes save automatically.” |
| `filled_at` | Set on first successful answer write (domain) |

### Closed case

Fields `@disabled` when `$case->status === 'closed'`. `updatedFillAnswers()` and `persistFillAnswer()` no-op via `isCaseClosed()`.

### Phase 2 save-feedback options (UI only)

1. **Per-field** — transient “Saved” / checkmark after successful `persistFillAnswer` (requires Livewire state `$fillFieldSavedAt[$fieldId]` or Alpine hook — no domain change).
2. **Modal-level** — header status pill: “All changes saved” / “Saving…” / “Some fields need attention”.
3. **Wire loading** — `wire:loading` on debounced fields (may flicker on 600ms debounce).

Debounced fields have a **~600ms window** where closing the browser loses the last keystroke — documented accepted limitation from Task 4.

---

## 5. Field rendering per type (fill modal)

Supported types from `TemplateFieldType` enum (9 cases). Fill modal handles all 9.

### `section` (heading / divider)

- Renders: `.at-fill-section` → `<h3>` + `<hr>`.
- Not answerable — excluded from `fillAnswers` / save (`@continue` in Blade).
- Test: `CaseTemplateFillTest::it renders section headers without creating form answers`.

**Gap vs Preview:** smaller title (14px vs 16px bold), minimal vertical rhythm (`margin: 8px 0 16px`).

### `text`

- `<input type="text" class="tm-input">`, debounced 600ms.
- Label: `.tm-label` (0.78rem).

### `textarea`

- `<textarea rows="4" class="tm-input">`, debounced 600ms.
- No min-height beyond default textarea rules in `form-modal.css`.

### `number`

- `<input type="number" step="any">`, debounced 600ms.
- Domain validates on save (`FormEntryService`).

### `date`

- `<input type="date" class="tm-input">`, debounced 600ms.

### `select`

- `<select class="tm-input">` with options from `normalizeSelectOptions()`.
- Blank “— Select —” option when field not required.
- Immediate save.

### `boolean`

- **Yes/No `<select>`** (not radio/checkbox): `""`, `"1"`, `"0"`.
- Preview uses disabled radios — visual inconsistency.

### `multiselect`

- Checkbox group: `.at-checkbox-group` / `.at-checkbox-item`, 8px gap.
- Values stored as JSON array string via `serializeFillAnswerValue()`.
- Preview uses styled `.choice-item` cards — richer touch targets.

### `scale`

- Row of buttons: `.at-scale-row` + `.at-scale-btn`.
- CSS: `min-width: 36px; height: 36px; gap: 6px; border-radius: 8px`.
- Selected: `.is-selected` → physio primary `#207fbf`.
- Click → `setFillAnswer($fieldId, $level)` (immediate).
- **No min/max labels** (Preview shows `.scale-labels` above grid).
- Default config from field `option_json`: min 0, max 10, step 1.

**Primary UX pain point** for session use — small touch targets on 0–10 scale in a narrow modal.

---

## 6. Fill modal vs Preview — spacing comparison

| Aspect | Fill modal | Preview page |
|--------|-----------|--------------|
| Container width | max 680px modal | Full `fi-width-7xl` page column |
| Field vertical gap | `.tm-field` gap `0.3rem`; no `.field-group` margin | `.field-group { margin-bottom: 18px }` |
| Section header | 14px + HR | 16px bold label |
| Scale layout | Flex wrap, 36px buttons | CSS grid `repeat(auto-fill, minmax(2.75rem, 1fr))`, 8px gap |
| Choice/multiselect | Plain checkbox list | Card-style `.choice-item` (padding 12px 14px, border, hover) |
| Inputs | `.tm-input` (2.5rem height, 0.875rem) | `.template-preview` inputs (padding 10px 12px, 14px font) |

Preview reads cleaner because of **page real estate + field-group spacing + scale grid**, not because of different field types.

---

## 7. CSS inventory (current)

| File | Role |
|------|------|
| `public/css/filament/form-modal.css` | Modal shell, `tm-input`, `tm-field`, `tm-footer` |
| `public/css/filament/Physio/Patient/assigned-templates.css` | `at-fill-section`, `at-scale-*`, `at-checkbox-*`, list section |
| `public/css/filament/modal-overlay.css` | `tl-modal-overlay` (used by session/delete modals, **not** fill modal) |
| `public/css/filament/Physio/Pages/templates.css` | Preview-only styles |

**Missing for Phase 2:** dedicated `tpl-fillout-*` scoped stylesheet (per task rules — no Tailwind responsive utilities in panel CSS; raw `@media` only).

---

## 8. Tests (regression baseline for Phase 2)

Existing coverage — **do not break persistence behavior:**

| File | Relevant cases |
|------|----------------|
| `tests/Feature/Filament/Physio/CaseTemplateFillTest.php` | Assign/fill/reload, rapid edit queue, inline errors, multiselect JSON, scale bounds, section headers |
| `tests/Feature/Filament/Physio/SessionTemplateFillTest.php` | Session parity |
| `tests/Unit/Filament/Physio/Support/FormEntryAnswerSaveQueueTest.php` | In-flight coalescing |
| `tests/Unit/Domains/Templates/Actions/SaveFormEntryAnswerActionTest.php` | Domain save |

Phase 2 acceptance: **two consecutive clean full-suite runs** in Docker PHP 8.4 container (exact pass/fail/skip counts recorded).

---

## 9. Phase 2 direction (pending approval)

Proposed implementation order after Gate 2 approval:

### A. Modal shell / sizing

1. Implement `.tm-modal--wide` **or** new `.tpl-fillout-panel` with `max-width: 48rem–56rem` and taller usable height.
2. Evaluate **slide-over panel** (reuse `physio-case-drawer-*` pattern) vs widened centered modal — slide-over better for 15+ field templates during live sessions.
3. Fix padding: wrap fill body in section container or add `.tpl-fillout-body` with `1.25rem 1.5rem` padding.
4. Fix footer: rename to `.tm-footer` or add `.tm-form-footer` alias matching `.tm-footer` rules.

### B. Shared field rendering

1. Extract `resources/views/filament/physio/templates/partials/template-field-render.blade.php` (name TBD) accepting `$field`, `$mode`, optional `$wireModel` / `$value`.
2. Use from fill modal + preview page to stop drift.
3. Keep domain normalization in trait/page — partial is presentation only.

### C. Field polish (fill mode)

1. **Scale:** adopt Preview grid + min/max labels; increase touch targets to ≥44px on mobile (`@media` in `tpl-fillout-*`).
2. **Multiselect:** migrate toward Preview `.choice-item` card pattern (live checkboxes inside).
3. **Boolean:** consider radio/card pattern matching Preview (still storing `"1"`/`"0"`).
4. **Section:** stronger hierarchy — uppercase eyebrow or larger title, extra margin before first field in section.

### D. Save feedback (UI only)

1. Add `$fillFieldSaveState` map on trait: `idle | saving | saved | error` per fieldId.
2. Update on `persistFillAnswer` success/failure; clear “saved” after ~2s.
3. Modal header: replace static subtitle with live status when any field is saving.

### E. Alpine / mount consistency (if teleport adopted)

1. If moving to `@if ($fillingEntryId)` + `x-teleport="body"`, mirror session modal mount pattern.
2. Consider `Alpine.store('fillTemplateModal', { open: false })` if remorph closes modal unexpectedly.

### Out of scope (unless bug found)

- Changes to `SaveFormEntryAnswerAction` / validation rules
- Patient portal fill
- Admin builder
- Git commits (Najdi only)

---

## 10. Open questions for Najdi (Gate 2)

1. **Shell preference:** widened centered modal vs right slide-over panel (drawer)?
2. **Boolean control:** keep select or switch to Preview-style radios?
3. **Save feedback level:** per-field checkmarks, modal header status, or both?
4. **Preview unification:** full shared partial in Phase 2, or fill modal first then preview follow-up?

---

## STOP GATE

**Phase 2 is blocked** until Najdi approves:

1. Recon findings (this document).
2. Answers to §10 open questions (or defaults: slide-over if template >8 fields, shared partial yes, both save feedback levels).
3. Explicit go-ahead to implement.

Upon approval, implement Phase 2 and append **Phase 2 — Result** section with test counts from two consecutive full-suite runs.
