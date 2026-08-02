# Task 5 — Field Type Parity: Phase 1 Recon

Date: 2026-07-29  
Scope: read-only recon before extending template field types (multi-select, scale, section header) and deciding the fate of `boolean`.  
Prerequisites: Task 4 fill screen live on physio case/session detail; Task 2 field archive active; Task 3 assignment API complete.

Baseline reference (Task 4 targeted run): **139 passed, 0 failed, 0 skipped**.

---

## 1. Current builder validation and field-type list (end to end)

### Authoritative six-type set today

| DB / code value | Builder label | Answerable |
|---|---|---|
| `text` | Text | Yes |
| `number` | Number | Yes (free-entry numeric; no min/max) |
| `textarea` | Textarea | Yes |
| `select` | Select | Yes (single value) |
| `boolean` | Boolean | Yes (Yes/No select in fill UI) |
| `date` | Date | Yes |

There is **no** `TemplateFieldType` enum or shared constant class. The six strings are duplicated as raw literals across layers.

### Builder — create flow (only live custom-template builder)

**Page:** `App\Filament\Physio\Patients\Pages\PatientTemplates.php`  
**View:** `resources/views/filament/physio/patients/patient-templates.blade.php`

Validation (Livewire — **not** yet in Service/Action):

```php
// PatientTemplates.php:133
'newTemplate_fields.*.type' => ['required', 'in:text,number,textarea,select,boolean,date'],
```

Post-validation shaping in the same method:

- `select` requires at least one non-empty option (lines 144–148).
- Only `select` persists `options` into `option_json`; all other types store `options: null` (lines 150–155).

Blade type dropdown (hardcoded `<option>` list, lines 166–171):

```html
<option value="text">Text</option>
<option value="number">Number</option>
<option value="textarea">Textarea</option>
<option value="select">Select</option>
<option value="boolean">Boolean</option>
<option value="date">Date</option>
```

Options editor UI is gated on `@if (($field['type'] ?? '') === 'select')` only (line 186). View-fields modal shows options for `select` only (line 273).

**Persistence path:** `PatientTemplates::saveTemplate()` → `CreateCustomTemplateAction` → `TemplateService::createCustomTemplate()` → `TemplateRepository::createField()`. The service passes `type` through unchanged; **no domain-level type validation exists** on create today.

### Fill screen — Task 4 rendering switch (live)

**File:** `resources/views/filament/physio/patients/partials/fill-template-modal.blade.php`

`@switch($field->type)` with cases: `textarea`, `number`, `date`, `select`, `boolean`, `@default` → `text`.

**Pre-fill / autosave:** `ManagesAssignedTemplates::openFillTemplateModal()` iterates `activeFieldsForEntry()` and seeds `fillAnswers[fieldId]`. `updatedFillAnswers()` casts every value to `(string)` before `persistFillAnswer()`. `SaveFormEntryAnswerAction` → `FormEntryService::saveAnswer()` → `validateAnswerValue()` `match` on type.

### Domain validation on save (live)

**File:** `app/Domains/Templates/Services/FormEntryService.php`

```php
match ($field->type) {
    'number' => $this->validateNumberValue(...),      // is_numeric only
    'date' => $this->validateDateValue(...),          // Y-m-d
    'boolean' => $this->validateBooleanValue(...),    // '0' | '1'
    'select' => $this->validateSelectValue(...),      // normalizeSelectOptions + in_array
    'text', 'textarea' => null,
    default => throw FormEntryAnswerCannotBeSavedException::invalidValue(...),
};
```

`normalizeSelectOptions()` (lines 262–281) handles both `option_json` shapes (Task 4): flat string array **or** `{options: [...]}`.

### Complete inventory of six-type hardcoding (current repo)

| # | Location | Role | Update required in Phase 2? |
|---|---|---|---|
| 1 | `PatientTemplates.php:133` | Builder validation rule | **Yes** |
| 2 | `patient-templates.blade.php:166–171` | Builder dropdown | **Yes** |
| 3 | `patient-templates.blade.php:186` | Options UI (`select` only) | **Yes** — extend to `multiselect` |
| 4 | `patient-templates.blade.php:273` | View-fields options display | **Yes** |
| 5 | `PatientTemplates.php:144–154` | Options required / persisted | **Yes** — service layer + multiselect/scale/section rules |
| 6 | `fill-template-modal.blade.php:31–100` | Fill rendering switch | **Yes** |
| 7 | `FormEntryService::validateAnswerValue()` | Save-time validation | **Yes** |
| 8 | `ManagesAssignedTemplates::updatedFillAnswers()` | Autosave wire hook | **Yes** — multiselect array encoding |
| 9 | `ManagesAssignedTemplates::activeFieldsForEntry()` | Pre-fill loop | **Yes** — split answerable vs display-only for `section` |

**No fifth/sixth hidden copy** of the six-type validation list was found in live code.

### Not part of the live six-type list (do not confuse with builder)

| Artifact | Status | Notes |
|---|---|---|
| `resources/views/filament/physio/partials/assessments/fill-form-modal.blade.php` | **Deleted** (Task 1) | Had a parallel six-type `@if` chain; directory is empty |
| `EditTemplate.php` + `edit-template.blade.php` + `edit-template.js` | **Mock/prototype** | Uses unrelated type slugs (`short_text`, `pain_scale`, `checkbox`, …); no DB persistence; Task 6 scope |
| `preview-template.blade.php` | **Static mock** | Hardcoded HTML demo (scale buttons, checkbox group); not driven by `TemplateField` rows |
| `DummyPhysioTemplateCatalog.php` | **Display-only catalog** | Human labels like "Scale (1–10)", "Yes / No" — not DB `type` values |
| Admin `Templates.php` create modal | **Metadata only** | No field builder yet (Task 6) |

**Phase 2 recommendation:** introduce a single domain source of truth (e.g. `App\Domains\Templates\Enums\TemplateFieldType` backed enum + `answerableTypes()` / `optionBearingTypes()` helpers) consumed by validation, builder dropdown, and fill/save logic — so Task 6 admin builder can import the same list without a third copy.

---

## 2. Multi-select — storage shape recommendation

### Option list (`option_json`)

Reuse the **same option-list semantics as `select`**:

- **Canonical write shape (recommended for new builder output):** `{ "options": ["Option A", "Option B", …] }` — matches `DemoLibrarySeeder` system templates.
- **Read compatibility:** continue supporting flat array `["Option A", "Option B"]` via existing `normalizeSelectOptions()` (custom templates created through `PatientTemplates` today persist a flat array because `TemplateService::createCustomTemplate()` assigns `'option_json' => $field['options']` directly).

Proposed new DB type string: **`multiselect`** (single token, consistent with `textarea` naming).

### Selected values (`FormAnswer.value`)

**Recommendation:** JSON-encode the ordered list of selected option strings into the existing encrypted `value` text column.

Example stored plaintext (before encryption):

```json
["Improved","Swelling"]
```

**Why this shape:**

- No schema change to `form_answers`.
- Works with the existing `encrypted` cast — Laravel encrypts opaque strings; JSON is just a string payload (confirmed below).
- Distinct from single-select (`select` stores one plain string, not JSON).
- Empty selection: `[]` for non-required; reject `[]` when `required === true` at validation time.

### Encryption compatibility (verified, not assumed)

`FormAnswer.value` uses Laravel's `'encrypted'` cast (`FormAnswer.php:24`). Existing tests prove round-trip for arbitrary plaintext strings (`FormAnswerEncryptionTest.php`). Encrypting `["a","b"]` is identical to encrypting `"hello"` — the cast does not parse JSON. **Phase 2 must add one explicit test:** save multiselect JSON → assert decrypted PHP value equals the selected array (after decode at the presentation boundary).

### Livewire / autosave implications

Today:

- `fillAnswers` is documented as `array<int, string>`.
- `updatedFillAnswers()` forces `(string) $value`.

Phase 2 must:

1. Bind multiselect checkboxes to `wire:model.live` on an **array** value for that field id.
2. In `updatedFillAnswers()` (or a dedicated hook), `json_encode` the array (stable key order) before calling `persistFillAnswer()`.
3. On modal open, `json_decode` existing answers back into an array for checkbox binding.
4. Add `validateMultiselectValue()` in `FormEntryService`: decode JSON, assert array of strings, each member ∈ allowed options, enforce required/non-empty.

---

## 3. Scale — storage shape recommendation

### How scale differs from today's `number`

| | `number` (today) | `scale` (proposed) |
|---|---|---|
| UI | Free `<input type="number">` | Bounded control (stepper, segmented buttons, or range slider) |
| Validation | `is_numeric()` only | Integer (or stepped decimal) within `[min, max]` |
| Config | None | Min, max, optional step |
| Seed example | `DemoLibrarySeeder` "Pain level (0–10)" uses **`number`** with no bounds | Would become a proper bounded scale |

Proposed DB type string: **`scale`**.

### Where to store min/max

**Recommendation: reuse `option_json`** — no new columns in Phase 2.

```json
{ "min": 0, "max": 10, "step": 1 }
```

Defaults when keys absent: `min = 0`, `max = 10`, `step = 1` (document in enum/helper).

**Rationale:**

- `template_fields` already has nullable `option_json` (`2026_04_29_000012_create_template_fields_table.php`).
- Avoids migration churn; same pattern as select/multiselect option lists.
- Keeps scale config co-located with the field row.

Alternative (not recommended unless Gate 1 rejects JSON config): dedicated `scale_min` / `scale_max` unsigned tinyint columns — clearer queries, but migration + builder + fill + test surface for little gain at current scale.

### Stored answer value

Store the selected numeric value as a **plain string** in `FormAnswer.value` (e.g. `"7"`) — same as `number`. Validation enforces integer/step and `[min, max]`.

### Existing scale-like UI elsewhere — reuse assessment

**Physical examination pain scale** (`resources/views/filament/physio/patients/partials/physical-examination-card.blade.php`):

- 0–10 segmented buttons + optional `<input type="range" wire:model.live="examPainLevel">`.
- Wired to `ManagesPhysicalExamination::$examPainLevel` → `SavePhysicalAssessmentAction` → `injury_physical_assessments.pain_level` (integer column, **not** `FormAnswer`).

**Verdict: not reusable as-is.** Tightly coupled to the injury physical-assessment domain, edit-tab state, and `pex-scale` CSS. Copying the **visual pattern** (segmented 0–10 buttons) into the fill modal is reasonable; extracting shared component is optional and out of minimal-scope Phase 2.

**`preview-template.blade.php` / `edit-template.js`:** static/mock only; `pain_scale` slug does not map to DB types. Inspiration only.

**Phase 2 UI recommendation:** segmented button row (matches physio exam UX) with `wire:click` or `wire:model.live` on a string/int value; fall back to `<input type="number" min max step>` for accessibility. Skip range slider unless Gate 1 prefers it.

---

## 4. Section header / divider — non-answerable pseudo-field

Proposed DB type string: **`section`**.

### Behavior

| Concern | Recommendation |
|---|---|
| `FormAnswer` rows | **Never** created, updated, or pre-filled |
| `required` | **Forced `false`** in builder validation and in `TemplateService` on create — reject `required: true` for `section` |
| Display text | **`TemplateField.label` alone** is sufficient — no separate `heading` column |
| `field_key` | Still generated via `Str::slug($label)` for uniqueness; not used for answers |
| `option_json` | `null` |
| Fill modal | Render as non-interactive heading/divider (e.g. `<h3>` + horizontal rule); no wire:model |
| Autosave | **Excluded** from answerable field loops |

### Minimal implementation shape

Split today's single `activeFieldsForEntry()` into two concepts:

1. **`displayFieldsForEntry()`** — active fields including `section`, sorted by `order_indx` (drives Blade loop).
2. **`answerableFieldsForEntry()`** — active fields where type ∉ `{section}`, sorted by `order_indx` (drives pre-fill, autosave, and `filled_at` relevance).

`openFillTemplateModal()` should seed `fillAnswers` only from answerable fields. Section rows appear in the modal but never enter `fillAnswers` or `persistFillAnswer()`.

### Builder UX

- Type dropdown entry: "Section header" (value `section`).
- Hide the "Required" checkbox when type is `section` (or disable + force false).

---

## 5. `boolean` — evidence and recommendation (Gate 1 decision)

### Seed / demo data search (current repo)

```bash
rg "'boolean'|\"boolean\"" database/seeders database/migrations tests --glob '*.php'
# → zero template field type hits
```

**System templates** (`DemoLibrarySeeder::SYSTEM_TEMPLATES`): only `text`, `textarea`, `number`, `select`.  
**Custom demo template** (`seedPhysioCustomTemplate`): `number`, `select`.  
**No seeder, factory, or test** creates a `TemplateField` with `type = 'boolean'`.

Yes/No appears in `DummyPhysioTemplateCatalog` as a **display label**, not a DB type.

### What exists today for `boolean`

| Layer | Support |
|---|---|
| Builder dropdown + validation | Yes |
| Fill modal | Yes — Yes/No `<select>`, stores `'1'` / `'0'` |
| `FormEntryService` save validation | Yes — `validateBooleanValue()` |
| Tests | **None** — no feature or unit test covers boolean fill/save |

### Trade-off

| Option | Pros | Cons |
|---|---|---|
| **A — Keep `boolean`** | Already implemented in fill + save; zero migration; trivial Phase 2 cost; any manually created custom templates keep working | Not in original product brief; overlaps with 2-option `select`; builder label "Boolean" is jargon |
| **B — Fold into `select`** | Fewer types; aligns with brief; one rendering/validation path for discrete choices | Must keep fill/save support for existing `boolean` rows if any exist in production DB outside seed data; migration/backfill if rows found |
| **C — Deprecate (keep read-only)** | Clean target type set for new templates | Still need fill rendering for legacy rows; builder removes type; awkward long tail |

### If fold/deprecate were chosen (backfill plan sketch)

Only needed **if production DB contains `template_fields.type = 'boolean'`** (not found in repo seeders):

1. Data migration: `UPDATE template_fields SET type = 'select', option_json = '{"options":["Yes","No"]}'::json WHERE type = 'boolean'`.
2. Answer migration: `UPDATE form_answers SET value = CASE WHEN value = '1' THEN 'Yes' WHEN value = '0' THEN 'No' ELSE value END WHERE template_field_id IN (…)`.
3. Keep temporary read path in fill modal for unmigrated rows OR run migration before deploy.

Because **repo evidence shows zero boolean fields**, backfill is likely a no-op — but production should be confirmed before executing.

### Recon recommendation (Gate 1 — not decided)

**Lean toward Option A (keep `boolean`)** for Phase 2: already wired, no migration risk, no seeded rows to convert. Optionally relabel builder option to "Yes / No" for therapist clarity.

**If Najdi prefers type minimalism:** Option B is safe given zero seed usage; fold is a small migration + remove builder option + keep `validateBooleanValue` as legacy read path until backfill confirmed.

---

## 6. Task 2 interaction — archived fields and new types

Archiving is **type-agnostic** today:

- Column: `template_fields.archived_at` (migration `2026_07_29_000002_add_template_active_and_field_archive_columns.php`).
- Model: `TemplateField::scopeActive()`, `isArchived()`.
- Archive action: `TemplateRepository::archiveField()` sets timestamp; `removeFieldFromTemplate()` archives when answers exist.
- Fill: `activeFieldsForEntry()` filters `archived_at === null`; save rejects archived fields (`FormEntryService::saveAnswer()` + test in `SaveFormEntryAnswerActionTest`).
- `findWithFields()` loads **all** fields (including archived) for historical answer joins — unchanged.

**Confirming:** no Task 2 changes are **required** for new types. Archiving a `multiselect`, `scale`, or `section` field uses the same path. 

**Phase 2 nuance for `section`:** archived section headers should disappear from the fill modal like any archived field (already handled by the `archived_at` filter on the display loop).

---

## 7. Test inventory

Tests that construct `TemplateField` with an explicit type and/or assert type-specific behavior. Phase 2 needs **new counterparts** for each new type; existing tests should remain passing for unchanged types.

### Unit — Templates domain

| File | Types used | Phase 2 notes |
|---|---|---|
| `tests/Unit/Domains/Templates/Actions/CreateCustomTemplateActionTest.php` | `select`, `textarea`, `number` | Add create cases for new types |
| `tests/Unit/Domains/Templates/DTO/CreateCustomTemplateDataTest.php` | `number`, `text` | Extend DTO fixtures if needed |
| `tests/Unit/Domains/Templates/Actions/CreateFormEntryActionTest.php` | `text`, `number` | Unchanged (patient-level path) |
| `tests/Unit/Domains/Templates/Actions/SaveFormEntryAnswerActionTest.php` | `text`, `number`; archived `text`; `normalizeSelectOptions` | Add multiselect JSON, scale bounds, boolean if kept |
| `tests/Unit/Domains/Templates/Actions/DeleteCustomTemplateActionTest.php` | `number` | Unchanged |
| `tests/Unit/Domains/Templates/Encryption/FormAnswerEncryptionTest.php` | `text`, `number` | Add multiselect JSON ciphertext test |
| `tests/Unit/Domains/Templates/Repositories/TemplateRepositoryTest.php` | `text` | Unchanged |
| `tests/Unit/Domains/Templates/Services/TemplateServiceGuardTest.php` | `text` | Add archive tests per new type (optional smoke) |
| `tests/Unit/Domains/Templates/Services/FormEntryAssignmentTest.php` | (templates only, no field types) | Unchanged |

### Feature — fill screen (Task 4)

| File | Types used | Phase 2 notes |
|---|---|---|
| `tests/Feature/Filament/Physio/CaseTemplateFillTest.php` | `number`, `text` | Add multiselect round-trip, scale bounds, section no-op, boolean if kept |
| `tests/Feature/Filament/Physio/SessionTemplateFillTest.php` | `select` | Extend for new types as needed |
| `tests/Feature/Filament/Physio/ClosedCaseReadOnlyTest.php` | (no field types) | Unchanged |

### Other

| File | Types used | Phase 2 notes |
|---|---|---|
| `tests/Feature/Console/EncryptExistingPatientDataCommandTest.php` | `text` | Unchanged |

### Missing today (gap Phase 2 should close)

- No test hits **`PatientTemplates::saveTemplate()`** validation (including the six-type rule).
- No test covers **`boolean`** fill or save.
- No test covers **`date`** or **`select`** in the Task 4 fill feature tests (only unit-level select normalization).

---

## Phase 2 preview (blocked until Gate 1)

Upon approval of storage shapes and boolean decision:

1. **Domain:** `TemplateFieldType` enum (or equivalent) + move type validation from Livewire into `TemplateService` / `CreateCustomTemplateAction` (+ new update path if needed).
2. **Builder:** extend `PatientTemplates` + Blade dropdown/options panels for `multiselect`, `scale`, `section`; scale min/max/step inputs; section hides required.
3. **Fill:** extend `fill-template-modal.blade.php` + `ManagesAssignedTemplates` (display vs answerable split, multiselect JSON wire handling).
4. **Save:** extend `FormEntryService::validateAnswerValue()` for `multiselect`, `scale`; skip save for `section`.
5. **Migration:** only if Gate 1 rejects `option_json` for scale config (unlikely).
6. **Boolean:** implement approved option (keep / fold / deprecate).
7. **Tests:** builder accepts each type; fill renders + autosaves; section never creates `FormAnswer`; multiselect JSON round-trip; scale min/max enforcement; archiving smoke for new types.
8. **Targeted test command:**

```bash
docker compose exec -T app php artisan test --env=testing \
  tests/Unit/Domains/Templates/ \
  tests/Feature/Filament/Physio/CaseTemplateFillTest.php \
  tests/Feature/Filament/Physio/SessionTemplateFillTest.php \
  tests/Unit/Filament/Physio/Support/FormEntryAnswerSaveQueueTest.php
```

9. Append **Phase 2 — Result** with exact pass/fail/skip counts.

**Out of scope:** Task 6 admin builder parity, `EditTemplate` mock wiring, git commits.

---

## STOP GATE 1

**Phase 2 is blocked** until Najdi approves:

1. **Multi-select storage:** type string `multiselect`; option list in `option_json` (same shapes as `select`); selected values as JSON array string in encrypted `FormAnswer.value`.
2. **Scale storage:** type string `scale`; bounds in `option_json` `{min, max, step}`; answer as plain numeric string with bounded validation.
3. **Section header:** type string `section`; label-only; non-answerable; `required` forced false; split display vs answerable field loops in fill UI.
4. **`boolean` decision:** keep as-is (recommended) **or** fold into 2-option `select` with backfill plan **or** deprecate for new templates only.

Upon approval, implement Phase 2 and append **Phase 2 — Result** to this file.

---

## Phase 2 — Result

**Status:** Complete — Gate 1 approved with boolean keep (Option A), builder relabel, baseline test coverage, and `TemplateFieldType` enum.

### Gate 1 decisions implemented

| Decision | Implementation |
|---|---|
| **Multi-select** | Type `multiselect`; options in `option_json` (`{options: [...]}` canonical on create); values JSON-encoded in `FormAnswer.value` |
| **Scale** | Type `scale`; bounds in `option_json` `{min, max, step}`; plain numeric string answer with bounded/step validation |
| **Section header** | Type `section`; label-only; `required` forced false; `displayFieldsForEntry()` vs `answerableFieldsForEntry()` split |
| **Boolean** | Kept (Option A); builder label **"Yes / No"** via `TemplateFieldType::Boolean->label()` |

### Single source of truth — `TemplateFieldType` enum

**File:** `app/Domains/Templates/Enums/TemplateFieldType.php`

Nine cases: `text`, `number`, `textarea`, `select`, `boolean`, `date`, `multiselect`, `scale`, `section`.

Helpers: `values()`, `answerableValues()`, `optionBearingValues()`, `validationInRule()`, `label()`, `isAnswerable()`, `bearsOptions()`, `bearsScaleConfig()`.

Consumed by: `PatientTemplates` validation, builder Blade dropdown, `TemplateService::normalizeCustomTemplateFields()`, `FormEntryService::validateAnswerValue()`.

### Files added / updated

| Path | Change |
|---|---|
| `app/Domains/Templates/Enums/TemplateFieldType.php` | **New** — type enum + helpers |
| `app/Domains/Templates/Services/TemplateService.php` | `normalizeCustomTemplateFields()`; canonical `option_json` on create |
| `app/Domains/Templates/Services/FormEntryService.php` | Multiselect/scale validation; `decodeMultiselectValue()`, `normalizeScaleConfig()`; section blocked at save |
| `app/Domains/Templates/Interface/Services/ITemplateService.php` | Interface for field normalization |
| `app/Filament/Physio/Patients/Pages/PatientTemplates.php` | Enum validation; delegates normalization to service |
| `resources/views/filament/physio/patients/patient-templates.blade.php` | Enum-driven dropdown; multiselect options + scale min/max/step UI |
| `app/Filament/Physio/Patients/Concerns/ManagesAssignedTemplates.php` | Display/answerable split; multiselect JSON wire handling; `setFillAnswer()` for scale |
| `resources/views/filament/physio/patients/partials/fill-template-modal.blade.php` | Section, multiselect, scale rendering |
| `public/css/filament/Physio/Patient/assigned-templates.css` | Section, checkbox group, scale button styles |

### Tests added / extended

| File | New coverage |
|---|---|
| `tests/Unit/Domains/Templates/Enums/TemplateFieldTypeTest.php` | Enum helpers + Yes/No label |
| `tests/Feature/Filament/Physio/PatientTemplatesBuilderTest.php` | **Baseline:** `saveTemplate()` validation, domain normalization errors, new types create |
| `tests/Feature/Filament/Physio/CaseTemplateFillTest.php` | **Baseline:** boolean fill/save; multiselect JSON; scale bounds; section no `FormAnswer` |
| `tests/Unit/Domains/Templates/Actions/SaveFormEntryAnswerActionTest.php` | Multiselect invalid option; section save rejected; decode helper |
| `tests/Unit/Domains/Templates/Encryption/FormAnswerEncryptionTest.php` | Multiselect JSON encrypt/decrypt round-trip |

### Targeted test run

```bash
docker compose exec -T app php artisan test --env=testing \
  tests/Unit/Domains/Templates/ \
  tests/Feature/Filament/Physio/CaseTemplateFillTest.php \
  tests/Feature/Filament/Physio/SessionTemplateFillTest.php \
  tests/Feature/Filament/Physio/PatientTemplatesBuilderTest.php \
  tests/Unit/Filament/Physio/Support/FormEntryAnswerSaveQueueTest.php
```

**Result: 83 passed, 0 failed, 0 skipped (195 assertions). Duration: ~8.4s.**

### Out of scope (unchanged)

Task 6 admin builder parity, git commits, full suite.
