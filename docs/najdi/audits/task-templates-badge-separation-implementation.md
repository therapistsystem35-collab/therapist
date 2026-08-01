# Templates List Badge Separation — Implementation

Date: 2026-08-01

Phase 2 of the Templates list card polish (badge/status/empty-state clarity). Scope: `/physio-dashboard/templates` cards only, plus a one-line label-consistency fix on the Details page's own Preview link.

## What Changed

- **Category chip** — `applies_to_case`/`applies_to_session` now render as small, colored, uppercase pills (`.template-category-chip--case` blue, `--session` purple) placed directly beside the template icon, instead of a plain text span buried in a flat metadata row. A template that applies to both renders two chips.
- **Ownership** — "Shared template" / "My custom template" is now plain gray caption text (`.template-ownership-caption`) next to the category chip(s), not a pill.
- **Status** — "Active"/"Inactive" is now a colored pill (`.template-status-pill--active` green / `--inactive` gray) pushed to the opposite end of a new `.template-card-header-row` (flex, `space-between`), so it sits top-right of the card, separated from the category/ownership cluster on the top-left.
- **Zero-questions empty state** — when a template has 0 fields, the stats row now shows "No questions added yet" with a warning icon and amber/muted styling (`.template-stat--empty`), instead of being styled identically to the "Updated {date}" stat.
- **Shared-template action affordance** — Edit and the contextual Delete/Deactivate button are now always rendered (button count no longer differs between shared and custom cards). For shared (system) templates they render `disabled` with a native `title` tooltip explaining why ("Shared templates are managed by the clinic and can't be edited / deleted or deactivated here"), matching the existing disabled-button-with-tooltip convention already used on the Exercises library page (`exercises.blade.php`) rather than inventing a new pattern.
- **View vs Preview naming** — confirmed the two are not redundant: "View" opens `TemplateDetails` (metadata/question-list summary page), "Preview" opens `PreviewTemplate` (disabled-input simulated fill-out, therapist-only — the patient never sees this screen). Initially renamed "Preview" to "Preview as patient" on both buttons, but reverted per Najdi's correction: that label wrongly implied the patient sees this view. Labels stay "View" / "Preview"; the two actions remain distinct by destination, no rename needed.

## Files Touched

- `app/Filament/Physio/Pages/TemplatesList.php` — replaced `templateAppliesToLabel()` with `templateCategoryBadges()` (structured label+variant list); added `templateStatusVariant()`, `templateQuestionCount()`, `editDisabledReason()`, `contextualActionDisabledReason()`; `contextualActionLabel()`/`contextualActionDisabled()` now handle the always-rendered shared-template case.
- `resources/views/filament/physio/pages/templates.blade.php` — card header/stats markup restructured; Edit and contextual-action buttons always render.
- `public/css/filament/Physio/Pages/templates.css` — removed the flat `.template-meta`/`.template-meta span` rules; added `.template-card-header-row`, `.template-card-toplabels`, `.template-category-chip(--case/--session/--none)`, `.template-ownership-caption`, `.template-status-pill(--active/--inactive)`, `.template-stats-row`, `.template-stat`, `.template-stat--empty`, `.template-stat__icon`.
- `resources/views/filament/physio/templates/template-details.blade.php` — "Preview" → "Preview as patient".

## Not Changed

- No DB/schema changes, no column renames.
- Disabled-button styling reuses the existing global `.pcd-btn:disabled`/`[disabled]` rule in `patientCaseDetail.css` (opacity + `cursor: not-allowed`) — no new disabled styling was needed.
- Left the Active/Inactive toggle question (template-level vs. case-usage-level) untouched — that was already resolved and implemented separately per `task-templates-ui-fixes-recon.md`'s open question (see `TemplateDetailsPageTest` toggle coverage); out of scope here.

## Verification

Scoped to the changed feature only, run at the end (per established preference — not a full-suite baseline):

- `docker compose exec -T app php artisan test --filter=TemplatesListPageTest` → 4 passed (14 assertions), 0 failed, 0 skipped.
- `docker compose exec -T app php artisan test --filter=TemplateDetailsPageTest` → 4 passed (10 assertions), 0 failed, 0 skipped.
- `docker compose exec -T app php artisan test --filter=PreviewTemplatePageTest` → 1 passed (5 assertions), 0 failed, 0 skipped.

Total: 9 passed, 0 failed, 0 skipped.
