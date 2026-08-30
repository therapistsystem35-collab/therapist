# Template Display & Case Assessments — Phase 1 Recon

**Date:** 2026-08-30  
**Scope:** Read-only recon for compact filled-template display and surfacing case-level assessments inside Referral & Assessment. No application code was changed in this pass.

---

## Executive summary

1. **Assigned Templates list is minimal today** — each row shows template name, fill-status meta, optional “Not yet filled” badge, and View/Fill/Edit/Delete actions. No inline field content is rendered (a prior preview line was removed; CSS hooks remain unused).
2. **Case-level templates live on a dedicated page**, not inline on case detail. Case detail only exposes header shortcuts (Assign template, overflow → Templates link) plus fill modals via `ManagesAssignedTemplates`.
3. **Case and session assignments share one stack** — same `FormEntry` / `FormAnswer` models, same `ManagesAssignedTemplates` trait, same `assigned-templates-section.blade.php` partial, same fill modal.
4. **No “key field” flag exists** on `template_fields`. Phase 2 must use the approved fallback: first N **answerable** fields by `order_indx` (excluding `section` type).
5. **Referral & Assessment** is the right place for a read-only “Case assessments” subsection; recommended insertion is **after Activities**, as a **full-width** block (not a third half-width grid cell).

---

## 1. Rendering locations

### 1.1 Referral & Assessment (case detail)

| File | Lines | Role |
|------|-------|------|
| `resources/views/filament/physio/patients/cases/detail.blade.php` | 673–792 | Collapsible section shell; heading **Referral & Assessment** |
| Same | 710–748 | **Reason For Referral** card — flat label/value list via `$referralFields` |
| Same | 750–788 | **Activities** card — flat label/value list via `$activitiesFields` |
| Same | 535–549 | `@php` prep for referral/activities display arrays |
| `app/Filament/Physio/Patients/Pages/PatientCaseDetail.php` | 978–1028 | `combinedReferralDisplay()`, `combinedReferralFields()` |
| `resources/views/filament/physio/patients/partials/edit-case-referral-modal.blade.php` | — | Edit modal (patient-scoped fields) |
| `resources/views/filament/physio/patients/partials/edit-case-activities-modal.blade.php` | — | Edit modal (case-scoped `activities_*`) |
| `resources/views/filament/physio/patients/partials/case-text-preview-modal.blade.php` | — | Read-only full-text preview for Referral / Activities |

**Livewire owner:** `PatientCaseDetail` (`$view = 'filament.physio.patients.cases.detail'`).

**Display pattern:** Inline markup — no Blade component. Each field is:

```blade
<div class="pcd-case-field">
    <p class="pcd-case-field__label">{{ $field['label'] }}</p>
    <p class="pcd-case-field__value">{{ $field['value'] }}</p>
</div>
```

CSS: `public/css/filament/Physio/Patient/patientCaseDetail.css` (`.pcd-case-field-list`, `.pcd-case-field__label`, `.pcd-case-field__value` ~1216–1230).

**Note:** There is no column named `reason_for_referral`. The UI label “Reason For Referral” maps to patient fields (`note`, `pmh`, `diagnosis`, etc.) via `combinedReferralFields()`. Prior recon: `docs/najdi/audits/referral-assessment-recon-2026-08-29.md`.

**`ManagesPatientSubjectiveSections` is not used** on the case page; that trait powers patient-level subjective info, not case detail.

---

### 1.2 Assigned Templates — case-level

| File | Lines | Role |
|------|-------|------|
| `resources/views/filament/physio/patients/partials/assigned-templates-section.blade.php` | 1–160 | Shared list partial — **Assigned Templates** / **Assessments linked to this case** |
| Same | 99–145 | Row loop: name, status meta, badge, View/Fill/Edit/Delete |
| `resources/views/filament/physio/patients/cases/templates.blade.php` | 1–82 | Dedicated **Templates** page; includes partial with `'pageMode' => true` |
| `app/Filament/Physio/Patients/Pages/PatientCaseTemplates.php` | — | Page Livewire owner; context `'case'` |
| `resources/views/filament/physio/patients/cases/detail.blade.php` | 389–396 | Header **Assign template** button (modals only; no inline list) |
| Same | 425–431 | Overflow menu **Templates** link → `PatientCaseTemplates` URL |
| Same | 1176–1188 | Assign / remove / fill modals |

**Architecture split (confirmed by test):** Case detail does **not** render the Assigned Templates section inline.

```php
// tests/Feature/Filament/Physio/CaseDocumentsAndTemplatesPagesTest.php:47
->assertDontSee('Assigned Templates')
```

Therapists manage case templates on `/physio-dashboard/patients/case-templates` (`PatientCaseTemplates`).

**Current row markup (no field content):**

```104:110:resources/views/filament/physio/patients/partials/assigned-templates-section.blade.php
                        <div class="at-row" wire:key="assigned-template-{{ $entry->id }}">
                            <div class="at-row__main">
                                <p class="at-row__title">{{ $this->entryDisplayName($entry) }}</p>
                                <p class="at-row__meta">{{ $this->entryStatusLabel($entry) }}</p>
                                @if ($entry->filled_at === null)
                                    <span class="at-badge at-badge--pending">Not yet filled</span>
```

Status helpers: `ManagesAssignedTemplates::entryDisplayName()`, `entryStatusLabel()` (lines 456–466).

**Unused preview infrastructure:** CSS classes `.at-row__preview`, `.at-row__preview-wrap`, `.at-preview-hide`, `.at-badge--filled` exist in `assigned-templates.css` but are **not referenced** in current Blade. `entryPreviewText()` still exists on the trait (lines 433–454) but is unused in views — remnant of a removed preview line documented in `docs/[12] najdi/audits/task-assigned-templates-list-fixes-recon.md`.

---

### 1.3 Session-level assessments

| File | Lines | Role |
|------|-------|------|
| `resources/views/filament/physio/patients/livewire/case-session-panel.blade.php` | 930–934 | `@include('…assigned-templates-section')` with session theme/anchor |
| `app/Filament/Physio/Patients/Livewire/CaseSessionPanel.php` | 32, 47 | Uses `ManagesAssignedTemplates`; context `'session'` |
| `resources/views/filament/physio/patients/cases/detail.blade.php` | ~918–923 | Embeds `<livewire:…CaseSessionPanel>` per cached session |

**Session panel section order:** Session Info → Exercises → **Assigned Templates**.

The session partial reuses the same `assigned-templates-section.blade.php` with `$sectionThemeClass = 'psd-templates-card'` and `anchorId = 'session-assigned-templates'`. Subtitle text still reads “Assessments linked to this case” (hardcoded in partial line 57) even in session context — cosmetic inconsistency, out of scope unless touched during Phase 2.

---

### 1.4 Fill / view answers (modal only — not inline list display)

| File | Role |
|------|------|
| `resources/views/filament/physio/patients/partials/fill-template-modal.blade.php` | Slide-over; loops `displayFieldsForEntry()` |
| `resources/views/filament/physio/templates/partials/template-field-render.blade.php` | Per-field render in `fill` or `preview` mode |
| `resources/views/filament/physio/patients/partials/fill-template-modal-store.blade.php` | Alpine store `fillTemplateModal.open` |

Filled data is only visible inline today by opening View/Fill modals — not in the list rows or Referral section.

---

### 1.5 Export surfaces (read-only, flat)

| File | Lines | Notes |
|------|-------|-------|
| `resources/views/exports/case-report.blade.php` | 309–334 | Assigned templates table: name + last filled only |
| `resources/views/exports/patient-record.blade.php` | ~747 | Uses `FormEntryService::displayValue()` per answer |

Exports are out of Phase 2 scope unless explicitly requested later.

---

## 2. Data model

### 2.1 Domain models (Templates domain — not `app/Models/`)

| Model | Path | Purpose |
|-------|------|---------|
| `Template` | `app/Domains/Templates/Models/Template.php` | Template definition |
| `TemplateField` | `app/Domains/Templates/Models/TemplateField.php` | Field definition |
| `FormEntry` | `app/Domains/Templates/Models/FormEntry.php` | Assignment + fill container |
| `FormAnswer` | `app/Domains/Templates/Models/FormAnswer.php` | Per-field stored value (encrypted) |

### 2.2 Schema summary

**`templates`:** `name`, `desc`, `type` (`system`|`custom`), `applies_to_case`, `applies_to_session`, `is_active`, `is_default`, `user_id`.

**`template_fields`:** `label`, `field_key` (stable slug, unique per template), `type`, `required`, `option_json`, `order_indx`, `archived_at`.

**`form_entries`:** `template_id`, `injury_id` (case) XOR `session_id` (session), `patient_user_id`, `therapist_id`, `assigned_at`, `filled_at`, `is_active`.

**`form_answers`:** `form_entry_id`, `template_field_id`, `value` (encrypted longText). Unique on `(form_entry_id, template_field_id)`.

Migrations: `database/migrations/2026_04_29_000012_create_template_fields_table.php`, `2026_04_29_000031_create_form_entries_table.php`, `2026_04_29_000032_create_form_answers_table.php`.

### 2.3 Field definition details

**Field types** (`TemplateFieldType`): `text`, `number`, `textarea`, `select`, `boolean`, `date`, `multiselect`, `scale`, `section`, `grid`.

- `section` — layout header only (`isAnswerable() === false`)
- `grid` — ROM/strength tables; options in `option_json`
- Display order: `order_indx` (1-based in seeder)

**Seeded system case templates** (`PhysicalExamTemplateSeeder`): ROM & Strength Assessment, Pain Assessment, Inspection & Palpation. Constants in `PhysicalExamSystemTemplates`.

Example Pain Assessment field order:

| order_indx | label | field_key | type |
|------------|-------|-----------|------|
| 1 | Worst pain level — past couple of days | `pain_level` | scale |
| 2 | Medications for this problem? | `medications_for_problem` | textarea |
| 3 | Unable to perform any function? | `functional_limitations` | textarea |
| … | (additional fields) | … | … |

### 2.4 Key-field / highlight flag — **does not exist**

Searched `app/Domains/Templates/`, all template migrations, and template Blade/PHP — **no** `is_key`, `key_field`, `highlight`, `featured`, `primary`, or `is_primary` column or attribute.

Existing field-level flags only:

- `required` (boolean)
- `archived_at` (soft hide from fill UI)
- `order_indx` (display order)
- `field_key` (stable slug for export/summarize — **not** a UI prominence flag)

### 2.5 Phase 2 fallback (approved)

When no schema flag exists, use **first 3 answerable fields** (`TemplateFieldType::isAnswerable()`, i.e. exclude `section`) sorted by `order_indx`. Document as a known limitation in this audit; do not add admin UI or migrations in Phase 2.

For Pain Assessment, fallback chips would likely be: pain level (scale), medications, functional limitations.

**Grid fields:** `FormEntryService::displayValue()` already produces human-readable grid summaries (row/column labels + values). Use this for chip and expanded display rather than raw JSON.

### 2.6 Read / write paths

**List assignments:**

- Case: `FormEntryRepository::listForCase($injuryId)` — `injury_id` set, `session_id` null, `is_active = true`, eager-loads `template` only
- Session: `FormEntryRepository::listForSession($sessionId)` — same pattern with `session_id`

**Trait enrichment:** `getAssignedTemplatesProperty()` adds `loadMissing(['template', 'answers.templateField'])` — answers are available on the Livewire side but **not rendered** in the list partial today. Template **fields** definition is **not** eager-loaded in list queries; Phase 2 must load `template.fields` (or call `activeFieldsForEntry()`) for chip/expand display.

**Display value formatting:** `FormEntryService::displayValue(TemplateField $field, string $rawValue)` (line 569) — handles boolean, multiselect, grid, and empty states. `ManagesAssignedTemplates::fieldAnswerValue()` decodes multiselect/grid for the fill modal.

**Physical exam aggregation (special case):** `PhysicalExamSystemTemplates::summarize()` maps the three system templates into a legacy export shape by `field_key`. This is **export/completion-specific**, not a general inline display component. Do not reuse as the primary display path for arbitrary custom templates.

---

## 3. Case vs session — shared or separate?

**Verdict: one shared implementation.** Differences are scope columns and abstract trait methods only.

| Concern | Case | Session |
|---------|------|---------|
| Action | `AssignTemplateToCaseAction` | `AssignTemplateToSessionAction` |
| Scope | `form_entries.injury_id`, `session_id = null` | `form_entries.session_id`, `injury_id = null` |
| Template filter | `applies_to_case = true` | `applies_to_session = true` |
| List query | `listForCase()` | `listForSession()` |

**Shared trait:** `app/Filament/Physio/Patients/Concerns/ManagesAssignedTemplates.php`

**Consumers:**

| Class | Context |
|-------|---------|
| `PatientCaseDetail` | `'case'` — modals + data for future Case assessments subsection |
| `PatientCaseTemplates` | `'case'` — full list page |
| `CaseSessionPanel` | `'session'` — inline list in session panel |

**One shared Blade component for “filled template card” can serve all three surfaces**, parameterized by:

- `$showActions` (true in Assigned Templates block, false in Referral Case assessments)
- `$entry` (`FormEntry` with loaded relations)
- Optional `$wire` / Livewire method bindings for View/Edit when actions shown

---

## 4. Existing reusable components

| Component / partial | Reusable for this task? | Notes |
|---------------------|-------------------------|-------|
| `template-field-render.blade.php` | **Partial** | Full form controls + preview blocks; too heavy for compact chips/grid. Preview mode renders one field at a time with `.tpl-fillout-preview` styling — wrong visual weight for inline cards. |
| `pcd-case-field` markup in `detail.blade.php` | **Pattern only** | Label-above, value-below flat list — same “wall of text” problem we're fixing for referral; not suitable for template chips. |
| `components/ui/truncated-notes.blade.php` | **Pattern reference** | Alpine expand/collapse for long text; different domain but shows established expand-toggle UX elsewhere in the app. |
| `assigned-templates.css` (`.at-row__preview`, `.at-badge--*`) | **Extend** | Dormant preview/badge styles can be revived or replaced with new scoped classes (`ftc-*` prefix suggested). |
| `.case-assessment-grid` / `.case-assessment-card` in `public/css/filament/Physio/Pages/patients.css` | **Unused orphan** | Lines 2641–2670; no Blade references. Could inspire layout but prefer new scoped CSS per task constraints. |
| `FormEntryService::displayValue()` | **Yes — PHP helper** | Use for formatted chip values and expanded grid. |
| `ManagesAssignedTemplates::activeFieldsForEntry()` | **Yes — field ordering** | Already filters archived + sorts by `order_indx`. |
| `entryPreviewText()` | **No — replace** | Returns first non-empty raw answer truncated; caused prior “stray 8” UX bug. Do not revive for chips. |

**No existing Blade component** renders compact template answer summaries. Phase 2 should create one (e.g. `resources/views/filament/physio/patients/partials/filled-template-card.blade.php` or `resources/views/components/physio/filled-template-card.blade.php`).

---

## 5. Proposed “Case assessments” insertion point

### 5.1 Location

**File:** `resources/views/filament/physio/patients/cases/detail.blade.php`  
**Insert after:** Activities `pcd-case-block` closing tag (line ~788)  
**Insert before:** `pcd-case-notes-grid` closing tag (line ~789) — **or** close the grid after Activities and place Case assessments **outside** the 2-column grid for full width.

**Recommended structure:**

```
pcd-section-collapse__inner
  pcd-case-notes-grid
    pcd-case-block  ← Reason For Referral
    pcd-case-block  ← Activities
  /pcd-case-notes-grid
  [NEW] div.pcd-case-block.pcd-case-block--full  ← Case assessments (read-only)
/pcd-section-collapse__inner
```

### 5.2 Rationale

- Keeps clinical context together: referral background + activities + filled assessment data in one accordion.
- Sits **before** Discharge summary card and Sessions (lines 794+).
- Data already on page: `PatientCaseDetail` uses `ManagesAssignedTemplates` and exposes `$this->assignedTemplates` / `$this->assignedTemplatesForAssessment` (same `listForCase()` source).

### 5.3 Layout constraints

**`.pcd-case-notes-grid` becomes 2 columns at md+** (`patientCaseDetail.css` ~1346–1353). Reason and Activities sit side-by-side. A third `pcd-case-block` inside the grid would occupy only the left column on wide screens — **undesirable** for multi-template cards.

**Mitigation:** Add a scoped class (e.g. `.pcd-case-block--full { grid-column: 1 / -1; }`) using raw `@media` in a scoped `<style>` block (first child inside `<x-filament::page>` per task constraints — note current detail page uses `@push('styles')` link tags; Phase 2 should follow the stated scoped-`<style>` rule for new responsive rules).

**Empty state:** Subsection heading “Case assessments” visible; body shows empty copy only when **no filled** case templates exist (unfilled assignments stay in Templates page / assign flow only — per decision).

**Filter:** `$this->assignedTemplates->filter(fn ($e) => $e->filled_at !== null)`.

**Actions:** Read-only in this subsection — no Assign/Fill/Edit/Delete. Link to Templates page optional (overflow already has Templates link).

### 5.4 Data loading note

`listForCase()` does not eager-load `template.fields`. Phase 2 should either:

- Extend repository `with(['template.fields'])` for list queries, or
- Add `loadMissing('template.fields')` in a new computed property / helper used only by display components.

Avoid N+1 when rendering multiple filled entries with expand grids.

---

## 6. Phase 2 implementation checklist (pending approval)

### 6.1 New shared component: filled template card

- Status badge: **Filled** / **Not yet filled** (reuse/extend `.at-badge--filled` / `.at-badge--pending`)
- 2–3 key-field chips (fallback: first 3 answerable by `order_indx`)
- “Show all fields” / “Show less” toggle (Alpine `x-data`, collapsed by default)
- Expanded: 2-column compact grid — muted small label above, formatted value below
- Last-filled timestamp (from `entryStatusLabel()` or `filled_at` format)
- `$showActions` prop to keep management buttons in Assigned Templates block only

### 6.2 PHP helpers (trait or service)

Suggested additions to `ManagesAssignedTemplates` or `FormEntryService`:

- `keyFieldsForEntry(FormEntry $entry, int $limit = 3): Collection`
- `remainingDisplayFieldsForEntry(FormEntry $entry, int $keyLimit = 3): Collection`
- `formattedFieldDisplay(FormEntry $entry, TemplateField $field): string` — wraps `displayValue()`

### 6.3 Apply component to

1. `assigned-templates-section.blade.php` — case page (`PatientCaseTemplates`) and session panel (`CaseSessionPanel`)
2. New Referral & Assessment subsection in `detail.blade.php`

### 6.4 CSS

- New scoped file or scoped `<style>` block with prefixed classes (e.g. `ftc-`)
- Raw `@media` / `@container` — no Tailwind responsive utilities in panel views
- Reuse design tokens from `assigned-templates.css` and Filament physio CSS variables

### 6.5 Do not change

- Assign / Fill / Edit / Delete action placement or wiring
- Intentional typo column names (`reffered_by`, etc.)
- Template builder admin UI
- Export PDFs (unless follow-up)

### 6.6 Tests (Verification section)

- Manual QA: case with filled Pain Assessment — chips, toggle, data parity with Fill modal
- Assigned Templates actions unchanged
- Unfilled templates not duplicated in Referral & Assessment
- Pest: two consecutive identical runs inside `app` container, no `--parallel`

---

## 7. Architecture diagram

```mermaid
flowchart TB
    subgraph CaseDetail["PatientCaseDetail / detail.blade.php"]
        RA["Referral & Assessment"]
        RF["Reason For Referral"]
        AC["Activities"]
        CA["Case assessments — NEW read-only"]
        RA --> RF
        RA --> AC
        RA --> CA
    end

    subgraph TemplatesPage["PatientCaseTemplates / templates.blade.php"]
        AT["assigned-templates-section pageMode=true"]
    end

    subgraph SessionPanel["CaseSessionPanel"]
        ST["assigned-templates-section"]
    end

    MAT["ManagesAssignedTemplates"]
    FTC["filled-template-card — NEW shared partial"]
    FES["FormEntryService::displayValue()"]

    PatientCaseDetail --> MAT
    PatientCaseTemplates --> MAT
    CaseSessionPanel --> MAT
    MAT --> FES
    AT --> FTC
    ST --> FTC
    CA --> FTC
    FTC --> FES
```

---

## 8. Related prior docs

| Doc | Relevance |
|-----|-----------|
| `docs/najdi/audits/referral-assessment-recon-2026-08-29.md` | Referral field-to-column map; section was renamed Referral & Assessment |
| `docs/[12] najdi/audits/task-assigned-templates-list-fixes-recon.md` | Prior preview-line bug; unused CSS |
| `docs/[12] najdi/audits/task-4-fill-screen-recon.md` | Original placement decisions for Assigned Templates sections |
| `docs/[01] Database/theralink.dbml` | Schema reference (~lines 648–717) |

---

## Stop gate

Phase 1 complete. **Await review before Phase 2 implementation.**
