# Referral & Assessment merge — Phase 1 recon

**Date:** 2026-08-31  
**Scope:** Read-only audit of the case-page Referral & Assessment section and the standalone case Templates list, for a planned unified 4-column layout (Referral Source / Clinical Background / Activities / Assessment Templates). No application code, CSS, or tests were changed. This document is the only file written.

**Stop gate:** Await review. Do not write a Phase 2 implementation prompt until this recon is approved.

---

## Executive summary

1. **Referral & Assessment is a 2-column presentational grid**, not a categorized data model. The case page shows **Reason For Referral** | **Activities**. “Referral Source” vs “Clinical Background” is **not** stored as a field group on `TemplateField` / `FormAnswer`. Referral/clinical fields live on **`patients`**. Activities live on **`injuries`**. Assessment fills live on **`form_entries` / `form_answers`**.
2. **Assessment Templates are not on the case page.** They live on a dedicated **Templates** page (`PatientCaseTemplates`) using `assigned-templates-section.blade.php` — a **status-row list** (`Not yet filled` / `Last filled [date]` + View/Edit/Delete). Case detail only has Assign-template shortcuts and fill modals. A test explicitly asserts case detail does **not** render `Assigned Templates`.
3. **`filled-template-card.blade.php` does not exist in this tree.** Phase 2 / 2b (latest-fill-only, grid-as-table, unanswered filtered, fill-history toggle) was designed in `docs/najdi/audits/template-display-audit.md` and implemented in a prior chat, then **reverted**. Current list rendering is still `.at-row` rows. There is **no compact/narrow card mode** to reuse.
4. **Duplicate fills are first-class.** Assigning the same template twice creates two independent `FormEntry` rows. The list stacks them with equal weight. There is **no “N earlier fills” UI**. The only related surface is template-builder **case usages** (across patients), which is the wrong scope.
5. **A 4th wider column (`1fr 1fr 1fr 1.5fr`) is feasible only at a new large breakpoint** (reuse existing `1100px`). The current grid collapses 1→2 columns at `640px`. ROM grid tables will not fit even at `1.5fr`. **Recommendation:** equal-width or slightly wider 4th column with **status-only rows** at this size; do not inline field-value / grid-table preview until a compact card exists.

---

## 1. Referral & Assessment section

### File path(s)

| Piece | Path | Role |
|---|---|---|
| Livewire page | `app/Filament/Physio/Patients/Pages/PatientCaseDetail.php` | Owner; `ManagesAssignedTemplates` for assign/fill **modals only** |
| Case Blade | `resources/views/filament/physio/patients/cases/detail.blade.php` | Collapsible section + 2-column cards |
| Display helpers | `PatientCaseDetail::combinedReferralDisplay()` / `combinedReferralFields()` | Flat patient field list |
| Referral edit modal | `resources/views/filament/physio/patients/partials/edit-case-referral-modal.blade.php` | One form, all patient referral fields |
| Activities edit modal | `resources/views/filament/physio/patients/partials/edit-case-activities-modal.blade.php` | Case-scoped `activities_*` |
| Preview overlay | `resources/views/filament/physio/patients/partials/case-text-preview-modal.blade.php` | Eye icon, concatenated text |
| CSS | `public/css/filament/Physio/Patient/patientCaseDetail.css` | `.pcd-case-notes-grid`, `.pcd-case-block`, `.pcd-case-field-*` |
| Allow-list | `app/Domains/Patients/Support/PatientProfileSectionAttributes.php` | `REFERRAL_REASON` (patient columns) |
| Prior recon | `docs/najdi/audits/referral-assessment-recon-2026-08-29.md`, `docs/najdi/audits/template-display-audit.md` | Field-to-column map; earlier “Case assessments” proposal |

### Current behavior

Collapsible section heading **Referral & Assessment** (`detail.blade.php` ~683–801). Inner layout is `.pcd-case-notes-grid` with **two** `.pcd-case-block`s:

1. **Reason For Referral** — pencil → `openEditCaseReferralModal()`; eye → combined preview.
2. **Activities** — pencil → `openEditCaseActivitiesModal()`; eye → activities preview.

Each card is a vertical label/value list (`.pcd-case-field`), empty fields filtered out.

**Not a Livewire child component.** Markup is inline in the case-detail Blade. `PatientCaseDetail` already includes fill/assign/remove template modals and uses `ManagesAssignedTemplates`, but the Assigned Templates **list is not rendered here**.

### Field grouping vs `Template → TemplateField → FormEntry → FormAnswer`

**Verdict: grouping is purely presentational, and it is not even split in the current view.**

The Templates domain (`Template` → `TemplateField` → `FormEntry` → `FormAnswer`) stores **assessment fills**, not referral/activities. `TemplateField` has `label`, `field_key`, `type`, `required`, `option_json`, `order_indx`, `archived_at` — **no category / group / column flag**.

Referral + clinical background are **patient columns**, flattened in one card:

| Proposed UI column | Current card | Storage | Encrypted? |
|---|---|---|---|
| Referral Source | Same “Reason For Referral” card | `patients.reffered_by`, `patients.referred_date` | No |
| Clinical Background | Same card (below source fields) | `patients.note` (CC), `pmh`, `family_history`, `general_health_status`, `referral_medication`, `diagnosis` | `note`/`pmh`/`family_history`/`referral_medication`/`diagnosis` yes; GHS no |
| Activities | Separate “Activities” card | `injuries.activities_personal`, `activities_work`, `activities_leisure`, `activities_devices` | Yes (Injury casts) |
| Assessment Templates | **Not in this section** | `form_entries` + `form_answers.value` | Answers encrypted |

`combinedReferralFields()` returns a **flat** `list<{label, value}>` with no group key. `combinedReferralDisplay()` concatenates source lines then clinical blocks for the eye preview only — that is the only implicit split, and it is string assembly, not a model.

The edit modal is also **one section** titled “Reason for Referral” containing referred-by/date **and** the clinical textareas. Splitting the display into Referral Source vs Clinical Background does **not** require a schema change, but it **does** require new view grouping (and likely two headings inside the existing modal, or two pencils that still hit one save). Persistence can stay `saveCaseReferral()` + `UpdatePatientProfileDetailsAction` for patient fields, and `saveCaseActivities()` + `UpdateCaseReferralBackgroundAction` for activities.

**Do not** fold referral/clinical fields into `FormAnswer`. That would be a domain migration, not a UI merge.

### Reuse / modify / new

| Piece | Verdict |
|---|---|
| `.pcd-case-block` + `.pcd-case-field-list` | **Reuse** for the three text columns |
| `.pcd-case-notes-grid` | **Modify** — today 1 col → 2 cols at 640px; needs a 4-col variant and a new large breakpoint |
| `combinedReferralFields()` | **Modify** — split into source vs clinical arrays (or add a `group` key). No schema change |
| Referral / Activities modals + Actions | **Reuse as-is** for persistence |
| Assessment column | **New** (or relocate the templates-page list). Not in this section today |

### Risk flags

- Test `PatientCaseDetailReferralSaveTest` asserts a **single** “Reason for Referral” string and one edit/view pair. Splitting card titles to “Referral Source” / “Clinical Background” will break those HTML counts.
- Test `CaseDocumentsAndTemplatesPagesTest` asserts case detail `assertDontSee('Assigned Templates')`. A 4th column titled **Assessment Templates** is fine; copying the partial’s current heading **Assigned Templates** is not.
- Dormant `injuries.referred_by_dr` / `chief_complaint` / etc. still exist from the 2026-08-20 migration. Case-detail referral save still writes **patients** only. Do not revive injury referral columns in this merge.
- `PatientCaseDetail` already loads `assignedTemplates` via the trait (`listForCase`). Inlining the list does **not** need a new query path, but `getAssignedTemplatesForAssessmentProperty()` is a **second** `listForCase()` call used only for physical-exam completion. Prefer one shared list if the section starts rendering entries.
- Shared `.pcd-case-notes-grid` is **also** used for Notes / Discharge in the case-info card (`detail.blade.php` ~612). Changing the base 2-col rule without a new class (e.g. `.pcd-case-notes-grid--referral`) would break that row.

---

## 2. Assessment Templates list page

### File path(s)

| Piece | Path | Role |
|---|---|---|
| Livewire page | `app/Filament/Physio/Patients/Pages/PatientCaseTemplates.php` | Context `'case'`; slug `patients/case-templates` |
| Page Blade | `resources/views/filament/physio/patients/cases/templates.blade.php` | Header “Templates” + include with `pageMode => true` |
| Shared list partial | `resources/views/filament/physio/patients/partials/assigned-templates-section.blade.php` | Row loop: name, status, badge, actions |
| Session include | `resources/views/filament/physio/patients/livewire/case-session-panel.blade.php` ~954 | **Same partial**, `pageMode` false, theme `psd-templates-card` |
| Trait | `app/Filament/Physio/Patients/Concerns/ManagesAssignedTemplates.php` | List, assign, fill, unassign, status helpers |
| List query | `FormEntryRepository::listForCase()` / `listForSession()` | Active entries, `with('template')`, `orderByDesc('assigned_at')` |
| CSS | `public/css/filament/Physio/Patient/assigned-templates.css` | `.at-row`, `.at-badge--pending` / `--filled` |
| Case-detail entry | Overflow menu “Templates” + header “Assign template” | `detail.blade.php` ~399–442 |

### Current behavior

Standalone page title **Templates**, subtitle “Assessments linked to {case}”. Body is `assigned-templates-section` in **page mode** (no accordion chrome).

Each assignment is an `.at-row`:

- Title: `entryDisplayName()` → `template.name` or `Deleted template`
- Meta: `entryStatusLabel()` → `Not yet filled` **or** `Last filled M d, Y g:i A`
- Badge: `Not yet filled` only when `filled_at === null` (`.at-badge--pending`). **Filled badge class `.at-badge--filled` exists in CSS but is unused in Blade.**
- Actions: View (if filled) → `openViewTemplateModal`; Fill/Edit → `openFillTemplateModal`; Delete → `confirmRemoveAssignedTemplate`

**This does not reuse `filled-template-card.blade.php`.** There is no such file. Rendering path is the `.at-row` loop only. No inline field values, no chips, no grid table.

Empty copy: `No templates assigned yet.`

`listForCase()` eager-loads **`template` only**, not `template.fields` or `answers.templateField`. The trait then `loadMissing(['template', 'answers.templateField'])` on the computed `assignedTemplates` property. **Template field definitions are still not eager-loaded** for the list — fine for status-only rows; insufficient if Phase 2 starts rendering answers inline.

### Reuse / modify / new

| Piece | Verdict |
|---|---|
| `PatientCaseTemplates` page | **Keep for now** as a deep-link / overflow target, or retire after merge (product decision). Assign/fill/delete wiring can stay on `PatientCaseDetail` which already has the trait + modals |
| `assigned-templates-section.blade.php` | **Needs modification** if inlined: accordion chrome + “Assigned Templates” heading are wrong inside Referral & Assessment. Session panel **must keep** the current partial behavior |
| `.at-row` status row | **Reusable as-is** for a compact 4th column (status-only). Best fit for the merge at this size |
| Trait helpers `entryStatusLabel()` / `entryDisplayName()` | **Reuse as-is** |

### Risk flags

- **Shared partial.** `assigned-templates-section` is used by (1) case Templates page and (2) **session** panel. Restyling it for a narrow case-page column will shrink session assessments unless parameterized (`compact`, `pageMode`, `sectionThemeClass` already exist — add a new flag, do not overload `pageMode`).
- Heading/subtitle are hardcoded “Assigned Templates” / “Assessments linked to this case” even in session context (known cosmetic drift).
- Closing the standalone page without a replacement would break overflow “Templates”, `autoOpenAssign` (`?action=assign`), and tests in `CaseDocumentsAndTemplatesPagesTest`, `CaseTemplateFillTest`, `ClosedCaseReadOnlyTest`, `PhysicalExamTemplatesFlowTest`.

---

## 3. `filled-template-card.blade.php`

### File path(s)

**Current tree: file not present.**

Searched `resources/views`, `app/`, `public/css`, and tests for `filled-template-card`, `ftc-card`, `keyFieldsForEntry`, `gridAnsweredFieldsForEntry`, `formattedFieldDisplay`. No matches except:

- Design spec: `docs/najdi/audits/template-display-audit.md` (2026-08-30) — proposed the partial; stated it did **not** exist yet
- Prior chat [Template display recon](f49a4baa-ab3c-4d02-a283-0cc93798dbc0) implemented Phase 2 then Phase 2b, then recorded a **workspace revert to pre-Phase-2**. Those files did not land in the current worktree
- No `FilledTemplateCardTest`

### Current behavior (what exists instead)

Display of filled answers is **modal-only**:

- `resources/views/filament/physio/patients/partials/fill-template-modal.blade.php`
- `resources/views/filament/physio/templates/partials/template-field-render.blade.php` — grid type **does** render as `<table class="tpl-fillout-grid-table">` in fill/preview **modal** mode
- `FormEntryService::displayValue()` — human-readable string, including grid as `Row: Col val / Col val; …` (not a table)

`ManagesAssignedTemplates` today has assign/fill/unassign + `entryStatusLabel` / `entryPreviewText` / `activeFieldsForEntry`. It does **not** have Phase 2 helpers (`keyFieldsForEntry`, unanswered filter, grid-answered-fields, grouped-by-template).

`entryPreviewText()` still exists (first non-empty answer, truncated) and is **unused in views** — leftover from a removed preview line (see `docs/[12] najdi/audits/task-assigned-templates-list-fixes-recon.md`). Do not revive it for the 4th column.

### Phase 2b status vs this prompt’s assumptions

| Assumption | Current tree |
|---|---|
| Latest-fill-only card | **No** — every `FormEntry` is its own `.at-row` |
| Grid fields as table | **Only in fill modal** (`tpl-fillout-grid-table`). List/card: none |
| Unanswered fields filtered | **N/A** — list does not render fields. Expansion of unanswered fields was a Phase 2b bug that is not in this tree |
| Driven by `ManagesAssignedTemplates` | List **is** driven by the trait; a filled-template **card** is not |
| Compact / narrow display mode | **No**. `.at-row` is a full-width horizontal row. `.ftc-card` never existed here. No `compact` prop |

### Reuse / modify / new

**Needs a new compact variant — after (or instead of) re-landing the full card.**

Do **not** treat Phase 2b as done. For *this* merge:

- **Status-only 4th column** can ship without the card (reuse `.at-row` or a slimmer sibling).
- **Field-value preview / ROM table** requires either re-implementing `filled-template-card` **plus** a `compact` mode, or accepting that grid tables cannot live in a ~1.5fr column.

If the full card is re-landed later, a resize of `.ftc-card` would also hit:

- Case Templates page (if switched to cards)
- Session assigned-templates section (if switched to cards)

Parameterize `compact` / `showActions` / `showTitle` rather than shrinking the shared default.

### Risk flags

- Re-implementing Phase 2b *and* this 4-column merge in one pass is a large UI+CSS+test surface (shared partial, session panel, N+1 on `template.fields`, grouping logic). Prefer status-only for the merge unless Phase 2b is explicitly in scope again.
- `listForCase()` does not eager-load `template.fields`. Any inline field render without `with(['template.fields', 'answers.templateField'])` will N+1.

---

## 4. Duplicate-fill handling

### File path(s)

| Piece | Path | Role |
|---|---|---|
| Assign | `FormEntryService::assignToCase()` | Always `createAssignment()` — **no uniqueness check** |
| Schema | `database/migrations/2026_07_29_000003_fix_form_entries_assignment_schema.php` | Dropped unique `injury_id`; added **non-unique** index `(injury_id, template_id)` |
| Test | `tests/Feature/Filament/Physio/CaseTemplateFillTest.php` | `creates two independently fillable entries when assigning the same template twice` |
| List order | `FormEntryRepository::listForCase()` | `orderByDesc('assigned_at')` — newest first, ungrouped |
| Template-builder usages | `TemplateDetails::caseUsageFillLabel()` | Cross-patient case usages, not per-case fill history |
| Unassign | `UnassignTemplateAssignmentAction` | Soft-deactivates `is_active`; list filters `is_active = true` |

### Current behavior

Duplicate fills are **intentional product behavior**, covered by test. Each assign creates a new `FormEntry` with its own `filled_at` and `form_answers`.

How history is surfaced **today:** it isn’t.

- Templates page: two rows both titled e.g. `ROM & Strength Assessment`, each with its own `Last filled …` / `Not yet filled` and View/Edit/Delete.
- `entryStatusLabel()` says **“Last filled”** per row, which reads as “latest fill of this template” but is actually **that entry’s** `filled_at`.
- No “N earlier fills” toggle, no grouping by `template_id`, no link from a latest card to older fills.
- Template Details “case usages” lists assignments of one template **across cases/patients** (`listCaseUsagesForTemplate`). Wrong grain for “earlier fills on this case.”
- Inactive (`is_active = false`) entries are omitted from `listForCase`, so unassigned fills disappear from the list rather than becoming history.

Phase 2b’s planned grouping (`display_entry` = latest filled or latest assigned; `previous_fills`; Alpine `historyOpen`) **is not in the tree**. The merged section cannot “link to existing history UI”; that UI must be **new** if duplicate cards are unacceptable.

### Reuse / modify / new

| Piece | Verdict |
|---|---|
| Multiple `FormEntry` rows per template | **Reuse** — do not add a unique constraint; tests depend on independent fills |
| Group-by-`template_id` + “N earlier fills” | **New** (trait helper + Blade). Not present |
| Status-only stacked rows | Acceptable short-term if the 4th column stays a list; still looks like duplication |

### Risk flags

- Grouping in the 4th column but not on the Templates page / session list would make the same data look different on three surfaces.
- “Latest” definition needs an explicit rule: latest `filled_at`, or latest `assigned_at` if none filled? Phase 2b used a display-entry vs action-entry split (unfilled latest assignment can still be the Fill target while showing the last filled body).
- Delete/unassign on a grouped card must target a specific `FormEntry` id, not the template.

---

## 5. CSS constraints

### File path(s)

| Piece | Path |
|---|---|
| Theme tokens (colored / white / dark) | `public/css/filament/Physio/theme-tokens.css` (`--tl-panel-*`) |
| Physio aliases | `public/css/filament/Physio/physio-panel.css` (`--physio-*` → `--tl-panel-*`) |
| Case section / grid | `public/css/filament/Physio/Patient/patientCaseDetail.css` |
| Templates list | `public/css/filament/Physio/Patient/assigned-templates.css` |
| Session templates theme | `public/css/filament/Physio/Patient/patientSessionDetail.css` (`.psd-templates-card`) |

### Current `--tl-panel-*` usage

**Referral section (case page):** mostly **hardcoded** chrome, not tokens.

- `.pcd-section-card` sets `--pcd-section-head-bg: #f8fafc`, `--pcd-section-accent: #1a6b9e` (colored-theme blue).
- `.pcd-case-info-section` (Notes/Discharge grid sibling) uses `--pcd-ci-*` hardcoded `#ffffff` / `#e5e7eb` / `#1a6b9e`. The referral blocks reuse `.pcd-case-block` / `--pcd-ci-*` for labels/borders.
- **Dark:** `html[data-theme='dark'] .fi-panel-physio .case-detail-page …` remaps surfaces to `var(--physio-surface)` / `var(--physio-border)` / `var(--tl-panel-accent)` / `var(--tl-panel-bg)`.
- **White:** almost no case-detail overrides (one pain-chart rule). White theme therefore keeps `#1a6b9e` section accent instead of `--tl-panel-accent` (`#3e6ab3`). Pre-existing drift.

**Templates list:** `.at-section` / `.at-row` use hardcoded `#ffffff`, `#e5e7eb`, `#1a6b9e`, `#fef3c7`. Dark-only overrides use `var(--tl-panel-border-strong)` and `--physio-*`. No `html[data-theme='white']` block.

**Implication for the unified section:** new column CSS should use `--tl-panel-surface`, `--tl-panel-border`, `--tl-panel-text`, `--tl-panel-text-muted`, `--tl-panel-accent` (and `--pcd-ci-*` only if the referral grid stays visually tied to case-info). Do not copy `#1a6b9e` / `#ffffff` literals into a 4th column.

### Tailwind responsive utilities in Filament panel CSS

**None in `patientCaseDetail.css` or `assigned-templates.css`.** Both use raw `@media`.

Blade **does** use Tailwind responsive utilities on page titles (`text-xl! md:text-2xl!` in `detail.blade.php` and `templates.blade.php`). That is existing page-header practice, not the section grid. New grid breakpoints belong in scoped CSS with raw `@media`, not `md:grid-cols-4`.

### Nearby breakpoints to reuse

| File | Query | What it does |
|---|---|---|
| `patientCaseDetail.css` | `@media (min-width: 640px)` | `.pcd-case-notes-grid` → `repeat(2, minmax(0, 1fr))`; sibling border becomes left instead of top |
| `patientCaseDetail.css` | `@media (min-width: 768px)` | Case-info row + facts go horizontal; section head padding |
| `patientCaseDetail.css` | `@media (min-width: 1100px)` | Case-fact padding/font only — **widest existing “desktop” hook on this page** |
| `patientCaseDetail.css` | `@media (max-width: 900px)`, `768px`, `640px`, `520px` | Other page chrome |
| `assigned-templates.css` | `@media (max-width: 767px)` | `.at-row` stacks; actions full-width |
| `assigned-templates.css` | `@media (max-width: 480px)` | Toolbar column; buttons 100% width |
| `patientDetails.css` | `@container pp-patient-info (max-width: 900px / 560px / 380px)` | **Patient profile only** — not used on case detail |

**No `@container` on the case page.** Prefer matching `640px` / `768px` / `1100px` rather than inventing `1024px`.

### Reuse / modify / new

- **Modify** `.pcd-case-notes-grid` via a **new modifier class** so Notes/Discharge stay 2-col.
- **New** dark (and ideally token-based white) rules for the 4th column; do not rely on `.at-section` page chrome inside the accordion.
- Session `.psd-templates-card` indigo header (`#6366f1`) must **not** leak into the case Referral section.

---

## 6. Column width feasibility

### Current collapse behavior

```
default:     .pcd-case-notes-grid { grid-template-columns: 1fr; }
≥ 640px:     grid-template-columns: repeat(2, minmax(0, 1fr));
```

Two equal columns. No 3rd/4th cell. A third `.pcd-case-block` inside the same grid would wrap under the first column at `sm+` (already noted in `template-display-audit.md`).

`.pcd-case-block` has `min-width: 0` (good for grid overflow). Field values use `white-space: pre-wrap; word-break: break-word`.

### Can the 4th column be `1.5fr`?

**At ≥ 1100px: yes, without breaking the 640px 2-col collapse**, if the 4-col rule is a **new** min-width query and the 640px rule stays 2-col (or becomes 2×2). Example:

```css
.pcd-case-notes-grid--referral { grid-template-columns: 1fr; }
@media (min-width: 640px) {
  .pcd-case-notes-grid--referral { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
@media (min-width: 1100px) {
  .pcd-case-notes-grid--referral { grid-template-columns: 1fr 1fr 1fr 1.5fr; }
}
```

That preserves today’s 1→2 collapse for the first two cards and only adds 4-col on the existing 1100px hook.

**Content-wise, `1.5fr` is still too narrow for field-value preview of assessments:**

- Physio content width after sidebar is often ~900–1200px. At 1100px, `1.5fr` ≈ 330–400px.
- ROM & Strength is a multi-column grid table (`tpl-fillout-grid-table`). That table is designed for the fill **modal**, not a card column.
- Clinical textareas (CC, PMH) in columns 1–3 are already long; four columns at 1100px will clamp each text column to ~200–250px. Acceptable for short source fields; tight for PMH.

**Between 640px and 1099px:** four columns would be unusable. Keep 2-col (Referral+Clinical | Activities+Templates, or 2×2 stacked pairs) or stay 1-col until 1100px. Do not put 4 columns on the 640px breakpoint.

### Recommendation

**Equal-width or `1fr 1fr 1fr 1.5fr` at ≥ 1100px, status-only in the Assessment Templates column.** Do not render grid tables or “show all fields” in that column in this merge.

| Viewport | Layout |
|---|---|
| &lt; 640px | 1 column, four blocks stacked (existing pattern) |
| 640–1099px | 2×2: Source \| Clinical / Activities \| Templates **or** keep Referral+Activities as today and stack Templates full-width (`grid-column: 1 / -1`) |
| ≥ 1100px | 4 columns; 4th optionally `1.5fr`; templates = name + status + compact actions (icon or overflow), not field preview |

Full-width “Case assessments” under the 2-col grid (the 2026-08-30 audit recommendation) remains the safer layout if ROM tables must be visible without opening the modal. That is a **different** merge than four equal clinical columns.

### Risk flags

- `.pcd-case-notes-grid > .pcd-case-block + .pcd-case-block` draws a left border from 640px. Four columns need per-cell borders (column 2/3/4), not “second child only.”
- `.at-row` actions wrap and go full-width below 767px. In a 4th column on desktop they will overflow unless actions become icon-only / overflow menu.
- Inlining the templates list on case detail changes `assertDontSee('Assigned Templates')` if that string is reused, and increases case-detail HTML/Livewire payload (answers already `loadMissing` on the trait).

---

## Surface map (current vs proposed)

```
TODAY
PatientCaseDetail / detail.blade.php
  Referral & Assessment
    Reason For Referral   (patients.*, flat)
    Activities            (injuries.activities_*)
  [no assessment list]
  overflow → PatientCaseTemplates
                assigned-templates-section (.at-row)
CaseSessionPanel
  assigned-templates-section (.at-row)   ← shared partial, out of merge scope

PROPOSED (this recon’s feasible slice)
PatientCaseDetail / Referral & Assessment
  Referral Source         (presentational split of patients.*)
  Clinical Background     (presentational split of patients.*)
  Activities              (unchanged injuries.*)
  Assessment Templates    (status rows from listForCase / .at-row compact)
  fill/assign/delete      (already on PatientCaseDetail via trait)
```

---

## Tests that will move if Phase 2 proceeds

| Test | Why |
|---|---|
| `tests/Feature/Filament/Physio/PatientCaseDetailReferralSaveTest.php` | Section labels, single “Reason for Referral”, field HTML |
| `tests/Feature/Filament/Physio/CaseDocumentsAndTemplatesPagesTest.php` | `assertDontSee('Assigned Templates')` on case detail; templates page empty state |
| `tests/Feature/Filament/Physio/CaseTemplateFillTest.php` | Duplicate assign; fill/view from `PatientCaseTemplates` |
| `tests/Feature/Filament/Physio/ClosedCaseReadOnlyTest.php` | Assigned-template list lives on Templates page today |

No `FilledTemplateCardTest` exists to extend.

---

## Related docs

| Doc | Relevance |
|---|---|
| `docs/najdi/audits/template-display-audit.md` | 2026-08-30 recon; proposed filled-template-card + full-width Case assessments (not implemented in this tree) |
| `docs/najdi/audits/referral-assessment-recon-2026-08-29.md` | Patient vs injury storage; Activities separate |
| `docs/najdi/audits/referral-reason-merge-recon.md` | Why Referral + Reason are one modal |
| `docs/[12] najdi/audits/task-assigned-templates-list-fixes-recon.md` | Removed preview line; unused `.at-row__preview` CSS |

---

## Stop gate

Phase 1 complete. **No implementation.** Waiting for review before any Phase 2 prompt, including:

- Confirm 4-column split (presentational) vs full-width assessments under the existing 2-col grid
- Confirm status-only 4th column vs re-landing Phase 2b card + compact mode
- Confirm whether `PatientCaseTemplates` stays as overflow destination after the list is inlined
- Confirm grouping of duplicate fills (“N earlier fills”) as in-scope or deferred
