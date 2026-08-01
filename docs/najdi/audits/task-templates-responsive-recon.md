# Templates Responsive Recon

Date: 2026-08-01

## Inventory

- Admin page/controller: `app/Filament/Admin/Pages/Templates.php`
- Admin view: `resources/views/filament/admin/pages/templates.blade.php`
- Admin modals: `resources/views/filament/admin/pages/partials/create-template-modal.blade.php`, `resources/views/filament/admin/pages/partials/edit-template-modal.blade.php`
- Admin CSS: `public/css/filament/Admin/Pages/templates.css`, shared modal chrome in `public/css/filament/form-modal.css`
- Physio list/controller: `app/Filament/Physio/Pages/TemplatesList.php`
- Physio builder/controller: `app/Filament/Physio/Templates/EditTemplate.php`
- Physio details/controller: `app/Filament/Physio/Templates/TemplateDetails.php`
- Physio preview/controller: `app/Filament/Physio/Templates/PreviewTemplate.php`
- Physio views: `resources/views/filament/physio/pages/templates.blade.php`, `resources/views/filament/physio/templates/edit-template.blade.php`, `resources/views/filament/physio/templates/template-details.blade.php`, `resources/views/filament/physio/templates/preview-template.blade.php`
- Physio CSS: `public/css/filament/Physio/Pages/templates.css`, `public/css/filament/Physio/Pages/template-details.css`
- Assign/fill flow: `app/Filament/Physio/Patients/Concerns/ManagesAssignedTemplates.php`, `resources/views/filament/physio/patients/partials/assigned-templates-section.blade.php`, `resources/views/filament/physio/patients/partials/assign-template-modal.blade.php`, `resources/views/filament/physio/patients/partials/fill-template-modal.blade.php`, `resources/views/filament/physio/templates/partials/template-field-render.blade.php`
- Assign/fill CSS: `public/css/filament/Physio/Patient/assigned-templates.css`, `public/css/filament/Physio/Patient/template-fillout.css`

## Existing Responsive Conventions

- Filament sidebar chrome uses `max-width: 1023px` / `min-width: 1024px`, with mobile sidebar behavior also keyed around `767px`.
- Existing panel/page CSS commonly uses raw `@media` at `1024px`, `768px` or `767px`, `640px`, and smaller phone refinements around `480px`.
- For this task, the responsive ranges are: phone below `768px`, narrow phone below `480px`, tablet through `1024px`, laptop/desktop above `1024px`.
- Templates-flow changes use raw `@media` queries only. A scoped scan of the Templates files found no `sm:`, `md:`, `lg:`, `xl:`, or `2xl:` responsive Tailwind classes.

## Failure Points

- Admin create-template field rows used a fixed four-column grid, likely to squeeze the label/type/required/remove controls before phone width.
- Admin create/edit modal grid relied on shared two-column modal CSS without a near-full-width phone treatment.
- Physio list cards were card-based already, but toolbar/search/action rows could crowd or create narrow action buttons on phones.
- Physio builder collapsed its main/sidebar columns at `1024px`, but sidebar cards, question header, inline options, action groups, and the sticky footer still needed stronger phone stacking.
- The drag handle in the physio builder is visual only in the inspected Template builder markup. I did not find sortable/touch-drag implementation for questions in this flow, so no drag fallback was required in this pass.
- Details/preview pages had a constrained max width and mostly flexible content, but header actions, case-usage actions, and footer actions could compress at phone width.
- Assigned-template rows already stacked below `767px`, but row/toolbar buttons and the custom assign combobox dropdown needed phone-specific behavior.
- Fill/preview grid fields were rendered as tables with horizontal overflow. That was acceptable as a fallback but not a clean phone experience for ROM/Strength-style row x column fields.

## Sidebar/Panel Chrome

Filament sidebar behavior is already handled by the app shell at the panel level, with mobile breakpoints around `767px` and desktop around `1024px`. The Templates changes stay inside page/modal content and do not duplicate or override sidebar behavior.
