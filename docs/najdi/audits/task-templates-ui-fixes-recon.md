# Task: Templates UI Fixes — Recon

Date: 2026-07-30

Scope: `/physio-dashboard/templates` (list), `/physio-dashboard/templates/preview`, `/physio-dashboard/templates/details`.

No code changes made in this pass. This document is Phase 1 only.

Note on screenshots: the task description references "attached screenshots for current state," but no image attachments were present in the conversation that produced this document. Findings below are derived from reading the current (uncommitted, working-tree) source directly. If visual screenshots exist, they should be reviewed against these findings before Phase 2 starts — the dev server can be started to capture fresh screenshots if useful.

---

## 1. Templates list page

### Component and view

- Page class: [app/Filament/Physio/Pages/TemplatesList.php](/home/user/myproject/app/Filament/Physio/Pages/TemplatesList.php) — slug `templates`, view `filament.physio.pages.templates`.
- Blade view: [resources/views/filament/physio/pages/templates.blade.php](/home/user/myproject/resources/views/filament/physio/pages/templates.blade.php).
- CSS: [public/css/filament/Physio/Pages/templates.css](/home/user/myproject/public/css/filament/Physio/Pages/templates.css).

This is **not** a Filament native resource table. It's a custom `Filament\Pages\Page` with a plain Blade `@foreach`/`@forelse` loop over `$this->templates` (an Eloquent `Collection` loaded via `ITemplateService::listVisibleToTherapist()` in `mount()`/`loadTemplates()`). Client-side search filtering is done with an inline Alpine.js `x-data` block (`search`, `catalog`, `matches()`), not a Livewire property — confirmed at [templates.blade.php:19-36](/home/user/myproject/resources/views/filament/physio/pages/templates.blade.php#L19-L36). This part is already implemented against real data (not mock/dummy), which differs from the state described in the pre-existing task-8 recon doc — that doc was written against an older mock-data version of this page; it has since been replaced.

### Current card layout — already a CSS grid, but effectively single/double column in practice

The list container already uses `display: grid`, not `display: block`/flex-column:

```css
.templates-list {
    margin-top: 18px;
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(360px, 1fr));
    gap: 16px;
}
```

[public/css/filament/Physio/Pages/templates.css:180-185](/home/user/myproject/public/css/filament/Physio/Pages/templates.css#L180-L185) — this rule predates the current working-tree diff (confirmed via `git diff HEAD`, not part of any in-flight change).

The column count is **content-width-driven** (`auto-fit`/`minmax`), not breakpoint-driven, and the available content width is capped lower than expected:

- Sidebar width: `16rem` (256px) — [public/css/filament/Physio/laralcn-sidebar.css:4](/home/user/myproject/public/css/filament/Physio/laralcn-sidebar.css#L4).
- Page shell cap: `.physio-page-shell { max-width: 80rem; }` = 1280px — [public/css/filament/Physio/physio-panel.css:305-316](/home/user/myproject/public/css/filament/Physio/physio-panel.css#L305-L316).
- Page shell horizontal padding: `0.875rem` each side = 28px total — [public/css/filament/Physio/physio-panel.css:16-18](/home/user/myproject/public/css/filament/Physio/physio-panel.css#L16-L18).

Working through the numbers with card min-width 360px + 16px gaps:

| Effective content width | Columns rendered |
|---|---|
| < ~752px (e.g. narrow/split browser window, ~1030px total window width) | **1** |
| ~752–1111px (typical 1280–1366px laptop window) | **2** |
| ≥1112px, up to the 1280px shell cap | **3** |
| any width | **never 4** — the shell's own `max-width: 80rem` caps content at 1252px usable, and 4 columns need `4×360 + 3×16 = 1488px`, which is unreachable regardless of monitor size |

So "one card per row" is real at common laptop/narrow-window widths, 3 columns only shows up on wide desktop monitors, and 4 columns is structurally impossible under the current CSS no matter how wide the screen is. This matches the task's complaint and confirms a fixed, breakpoint-driven grid (rather than `auto-fit`) is needed to reliably hit "3–4 columns on desktop."

### CSS convention already in use

The file already uses scoped, non-Tailwind class names (`.templates-list`, `.template-card`, `.template-library-card`, etc.) with raw `@media (max-width: …)` queries at the bottom of the file (lines 1108–1165) — e.g. the existing mobile override already collapses `.templates-list` to `grid-template-columns: 1fr` under `@media (max-width: 768px)` ([templates.css:1135-1137](/home/user/myproject/public/css/filament/Physio/Pages/templates.css#L1135-L1137)). This matches the task's required convention already — Phase 2 does not need a new `tpl-list-` prefix; it can extend the existing `.templates-list` rule with explicit column-count breakpoints (e.g. `repeat(2, 1fr)` ≥640px, `repeat(3, 1fr)` ≥1024px, and optionally a wider breakpoint for 4-up) rather than introducing a new naming convention.

### Card content to preserve

Confirmed card content that must survive a layout-only change: icon, meta badges (owner label, level label, status label), title, description, stats row (question count, last updated), and the action row (`View` / `Edit` (conditional) / `Preview` / contextual `Delete`/`Deactivate` (conditional)) — [templates.blade.php:74-129](/home/user/myproject/resources/views/filament/physio/pages/templates.blade.php#L74-L129).

---

## 2. Preview page

### Component and view

- Page class: [app/Filament/Physio/Templates/PreviewTemplate.php](/home/user/myproject/app/Filament/Physio/Templates/PreviewTemplate.php) — slug `templates/preview`.
- Blade view: [resources/views/filament/physio/templates/preview-template.blade.php](/home/user/myproject/resources/views/filament/physio/templates/preview-template.blade.php).
- Shares `templates.css` plus `template-details.css`.

Handles two modes: a **saved template** preview (`?template={id}`, loads a real `Template` via `ITemplateService::findVisibleToTherapist()`) and a **draft** preview (`?draft=1`, reads unsaved builder state out of the session under key `physio.templates.builder_draft`). Both paths converge on `previewFields()` returning a uniform shape (`label`, `type`, `required`, `option_json`) so the Blade field-rendering switch is shared.

### Field-type rendering — [preview-template.blade.php:58-122](/home/user/myproject/resources/views/filament/physio/templates/preview-template.blade.php#L58-L122)

Renders each `TemplateFieldType`: `Text`, `Number`, `Textarea`, `Date`, `Boolean` (radio Yes/No), `Select`, `Multiselect` (checkboxes), `Scale`, `Section` (label-only divider), plus a `@default` fallback showing a disabled text input labeled "Unsupported field type." All inputs are rendered `disabled` — this is real (not template-driven) preview-only behavior baked directly into the Blade markup.

### Visual inconsistencies found versus the builder/edit view

1. **Inline styles bypass the CSS file's own convention.** The footer action row and the confirm modal elsewhere both hardcode presentational styles directly in Blade `style="..."` attributes instead of using scoped classes from `templates.css`:
   - Preview footer buttons wrapper: `style="display: flex; gap: 10px; flex-wrap: wrap;"` — [preview-template.blade.php:129](/home/user/myproject/resources/views/filament/physio/templates/preview-template.blade.php#L129).
   - Section-type field label: `style="margin: 0; font-size: 16px; font-weight: 700; color: #0f172a;"` — [preview-template.blade.php:45](/home/user/myproject/resources/views/filament/physio/templates/preview-template.blade.php#L45).
   - Scale caption on the *details* page (shared visual language) also inlines: `style="margin-top: 12px;"` — [template-details.blade.php:118](/home/user/myproject/resources/views/filament/physio/templates/template-details.blade.php#L118).
   - Contextual action modal on the *list* page inlines its entire dialog styling — [templates.blade.php:157-183](/home/user/myproject/resources/views/filament/physio/pages/templates.blade.php#L157-L183).
   This is the main "polish" gap: moving these into named, scoped classes in `templates.css` (or a shared partial) would bring the preview page in line with the rest of the file's convention and make spacing consistent/easier to tune.

2. **Scale field grid is hardcoded to 10 columns regardless of range.** `.template-preview .scale-options { grid-template-columns: repeat(10, minmax(0, 1fr)); }` — [templates.css:1056-1060](/home/user/myproject/public/css/filament/Physio/Pages/templates.css#L1056-L1060). The builder does **not** cap `scale_max`/`scale_step` — only a floor validation exists (`step ≥ 1`, `max ≥ min`) in `TemplateService::normalize…` (around [TemplateService.php:307-320](/home/user/myproject/app/Domains/Templates/Services/TemplateService.php#L307-L320)). A therapist can configure e.g. min 0 / max 100 / step 1, producing 101 buttons rendered into a fixed 10-column grid — this will visibly break (very short, oddly wrapped rows) rather than degrade gracefully. Preview polish should make this responsive (e.g. `repeat(auto-fill, minmax(2.5rem, 1fr))`) instead of a fixed count.

3. **"Submit is disabled in preview mode" is hardcoded**, confirming the task's suspicion: it's a literal string in Blade (`<p class="template-preview-note">Submit is disabled in preview mode.</p>` — [preview-template.blade.php:128](/home/user/myproject/resources/views/filament/physio/templates/preview-template.blade.php#L128)), not template-driven, and the submit button is unconditionally `disabled` — [preview-template.blade.php:131](/home/user/myproject/resources/views/filament/physio/templates/preview-template.blade.php#L131). No change needed here per the task's own constraint (submission stays disabled); noted only for completeness since the task asked to "confirm."

4. **Empty-state and section-field copy reuse `template-details-empty*` classes** cross-page ([preview-template.blade.php:31-34](/home/user/myproject/resources/views/filament/physio/templates/preview-template.blade.php#L31-L34)), which is fine, but means any spacing polish to preview's empty state should be checked against the details page too since they share the class.

---

## 3. Details/View page — Active/Inactive

### What "Active" currently refers to today

Confirmed: today's "Active"/"Inactive" on the Details page is **exclusively the template's own status field** — it is read-only display, not a toggle:

```blade
<div class="template-details-meta-row">
    <dt>Status</dt>
    <dd>{{ $template?->isActive() ? 'Active' : 'Inactive' }}</dd>
</div>
```

[template-details.blade.php:49-52](/home/user/myproject/resources/views/filament/physio/templates/template-details.blade.php#L49-L52), backed by `Template::isActive()` reading the `is_active` boolean column — [Template.php:40-42](/home/user/myproject/app/Domains/Templates/Models/Template.php#L40-L42) (cast at [Template.php:34](/home/user/myproject/app/Domains/Templates/Models/Template.php#L34), column added in migration `2026_07_29_000002_add_template_active_and_field_archive_columns.php`).

There is currently **no toggle control anywhere** for this value on the Details page — only the list page's contextual action (`Delete` when no answered data exists, otherwise `Deactivate`) can flip it, via `TemplateService::deactivateTemplate()` — [TemplatesList.php:112-143](/home/user/myproject/app/Filament/Physio/Pages/TemplatesList.php#L112-L143).

### Does a case-level "template usage" active/inactive concept already exist? No.

Templates are attached to a case (`Injury`) or session via a separate junction model, `FormEntry`:

```php
protected $fillable = [
    'template_id', 'patient_user_id', 'injury_id', 'session_id',
    'therapist_id', 'assigned_at', 'filled_at',
];
```

[FormEntry.php:19-25](/home/user/myproject/app/Domains/Templates/Models/FormEntry.php#L19-L25) — no `status` or `is_active` column exists on `form_entries` (confirmed against both `2026_04_29_000031_create_form_entries_table.php` and the later `2026_07_29_000003_fix_form_entries_assignment_schema.php` migrations — neither adds a status/active column).

The only per-assignment "state" currently surfaced anywhere in the UI is derived from `filled_at` (`null` → "Not yet filled" / non-null → "Last filled {date}"), via `ManagesAssignedTemplates::entryStatusLabel()` — [ManagesAssignedTemplates.php:291-294](/home/user/myproject/app/Filament/Physio/Patients/Concerns/ManagesAssignedTemplates.php#L291-L294). This is a fill-status label, not an active/inactive flag, and it is rendered on the **case detail page's** "Assigned Templates" section ([assigned-templates-section.blade.php](/home/user/myproject/resources/views/filament/physio/patients/partials/assigned-templates-section.blade.php)) — not on the Templates-domain Details/View page at all. The Templates Details page (`TemplateDetails.php`) has no concept of "which cases this template is attached to" today; it only shows the template's own metadata and question list.

**Conclusion: a case-level active/inactive concept for template usage does not exist in the schema or domain layer today.** Adding it means a new column (most likely `is_active` or `deactivated_at` on `form_entries`) plus service/action support — this is a materially different, net-new data model addition, not a UI-only change, and is a different concept from the template's own `is_active` flag.

### Case status field (for comparison — this is a separate, pre-existing concept)

`Injury.status` is a plain string column (not an enum class) with an authoritative 3-value set defined in the domain service and validated on write:

- `InjuryService::STATUSES = ['active', 'on_hold', 'closed']` — [InjuryService.php:33](/home/user/myproject/app/Domains/Injuries/Services/InjuryService.php#L33), also enforced via `InvalidCaseStateException` — [InjuryService.php:222](/home/user/myproject/app/Domains/Injuries/Services/InjuryService.php#L222).
- Validated the same way in the request layer: `'caseForm.status' => ['required', 'string', 'in:active,on_hold,closed']` — [UpdateCaseRequest.php:15](/home/user/myproject/app/Domains/Injuries/Requests/UpdateCaseRequest.php#L15).
- Rendered with all three states (`Active` / `On Hold` / `Closed`) in case detail views, e.g. [cases/detail.blade.php:136-139](/home/user/myproject/resources/views/filament/physio/patients/cases/detail.blade.php#L136-L139) and [case-info-meta.blade.php:11-14](/home/user/myproject/resources/views/filament/physio/patients/partials/case-info-meta.blade.php#L11-L14).
- Note (side observation, out of scope for this task): the case-edit form's own `<select>` only offers `active`/`closed` as options — `on_hold` is missing from that particular dropdown ([case-form-fields.blade.php:94-96](/home/user/myproject/resources/views/filament/physio/patients/partials/case-form-fields.blade.php#L94-L96)) even though the backend accepts and other views render it. Flagging only because it's adjacent territory; not part of this task unless Najdi wants it folded in.

This is a **Case-level workflow status** (active/on-hold/closed), semantically unrelated to "is this template active." It is not currently displayed or editable from the Templates Details/View page, and the task brief's own framing ("Active/On Hold/Closed") matches this field, not the template's binary `is_active` flag — which is further evidence the task is asking about a genuinely different, currently-nonexistent concept (case-level template-usage status), not a rendering gap of something that already exists.

### Open question for Najdi (hard stop — do not implement until answered)

The task explicitly asks to clarify before implementing. Two structurally different features are on the table:

1. **Template-level status, made editable.** Add a toggle on the Details page that calls the existing `TemplateService::deactivateTemplate()` (already implemented, already has the answered-data/hard-delete-vs-deactivate branching logic from the list page). This is a small, additive UI change — no schema change, no new Action needed beyond possibly a thin wrapper for symmetry.
2. **Case-usage-level status, net new.** A toggle representing whether a specific template *assignment* (a `FormEntry` tied to a specific `Injury`/case) is active, independent of the template's own global status. This requires a new column on `form_entries`, a new service/repository method, and a decision on semantics (e.g., does "inactive" hide it from the case's assigned-templates list? Block further fills? Does it need its own audit trail like template deactivation does?).

These are genuinely different data models and cannot be implemented interchangeably. Recommend confirming with Najdi which one — or whether both — before Phase 2 scoping.

---

## Summary for Phase 2 gate

1. **Grid layout**: straightforward — replace `auto-fit`/`minmax` on `.templates-list` with explicit breakpoint-driven column counts using the existing scoped-class + raw-`@media` convention already present in the file. No naming migration needed.
2. **Preview polish**: move inline `style="..."` attributes (preview footer, section-field label, details-page scale caption, list-page action modal) into named classes in `templates.css`; make `.scale-options` responsive instead of fixed 10-column. No field-type logic or submission-behavior changes needed.
3. **Active/Inactive toggle**: blocked on Najdi's answer to the open question above — template-level (small, additive) vs. case-usage-level (new column + new service surface). Do not start until this is resolved.

Stopped here per the recon gate. No files modified.
