# Admin Panel — Page 7: Templates (Admin)

Metadata-only CRUD for static templates (name/description/type/level/owner) — field builder not yet exposed here; domain-level `TemplateService::createCustomTemplate()` supports fields, UI reachability unconfirmed.

## 🔒 Security

- Confirm a therapist cannot edit a static (admin-owned) template's metadata via a crafted request, since static templates are meant to be admin-controlled and non-editable by therapists.
- If any field-builder functionality *is* reachable (even partially) from a therapist-facing UI per the open Appendix C item, confirm it's correctly scoped to that therapist's own custom templates and can't be used to inject fields into an admin-owned static template.
- Confirm template `owner` field can't be spoofed/edited to reassign a static template's ownership away from Admin.

## 🎨 UI

- Confirm the metadata-only nature of this page is visually obvious — an admin expecting to build the actual form fields (short text, dropdown, scale, etc.) here should not be confused into thinking the field builder is missing/broken when it was never exposed on this specific page.
- Template `type`/`level` fields — confirm these use a controlled list (dropdown) rather than free text, since inconsistent values here would fragment any future filter-by-discipline-level feature.
- Confirm the list of existing static templates is easily distinguishable from any per-therapist custom templates that might ever surface in an admin oversight view (if one exists) — labeling should make "this is shared/static" unambiguous.

## ⚡ Performance

- Confirm template list loading doesn't join/load `FormEntry`/`FormAnswer` submission data unnecessarily just to show metadata — those are a different, potentially much larger dataset that shouldn't be pulled in for a simple metadata list.

## 🔀 Logic Flow

- Field builder reachability — the core open question (Appendix C item): confirm whether `TemplateService::createCustomTemplate()`'s field-based builder is reachable from *any* UI (admin or therapist), and document exactly what's found either way, since this affects whether "Templates" is a real usable feature or effectively metadata-only shelving right now.
- Admin edits a static template's metadata (e.g. renames it) after therapists have already used it to collect patient form submissions — confirm existing `FormEntry`/`FormAnswer` rows still correctly reference/display under the renamed template, rather than becoming orphaned or mislabeled.
- Admin deletes a static template that's already been used for submissions — confirm this is blocked (referential integrity) or handled with an explicit "template deleted, submissions preserved" state, not a silent cascade that destroys historical patient form answers.
- Confirm creating a brand-new static template with the same name as an existing therapist's custom template (different scope, different owner) doesn't cause any confusion in search/list views that might not fully distinguish scope.
