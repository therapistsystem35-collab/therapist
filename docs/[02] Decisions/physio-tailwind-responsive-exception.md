# Decision: Tailwind responsive utilities — accepted exception for 11 physio patient-flow files

**Status:** Accepted

**Context:** The project convention for Filament panels is raw `@media`/`@container` queries only — no Tailwind responsive utility classes (`md:`, `lg:`, etc.). A UI/UX audit (`docs/najdi/audits/physio-panel-ui-ux-audit.md`, finding G-2) found that 11 physio-authored blade files already use real Tailwind responsive utilities (`md:hidden`, `xl:table-cell`, `md:min-h-0`, `md:w-auto!`, `md:text-2xl!`, `md:flex-row!`, `md:mx-0`, `md:p-8!`, `md:block`, `md:justify-between!`, `md:items-start!`), pre-dating this audit.

**Decision:** These 11 files are an accepted, documented exception — not migrated to raw `@media`/`@container`:

- `resources/views/filament/physio/patients/patient-folder.blade.php`
- `resources/views/filament/physio/patients/partials/cases-list-section.blade.php`
- `resources/views/filament/physio/patients/folders/medical-history.blade.php`
- `resources/views/filament/physio/patients/partials/medications-section.blade.php`
- `resources/views/filament/physio/patients/cases/detail.blade.php`
- `resources/views/filament/physio/pages/patients.blade.php`
- `resources/views/filament/physio/patients/livewire/case-session-panel.blade.php`
- `resources/views/filament/physio/patients/partials/case-documents-section.blade.php`
- `resources/views/filament/physio/patients/cases/templates.blade.php`
- `resources/views/filament/physio/patients/partials/pain-map-modal.blade.php`
- `resources/views/filament/physio/patients/cases/documents.blade.php`

**Why:** The utilities are pre-existing, already shipped, and working as-is. Migrating them carries real regression risk for low visible benefit, since these are dense, actively-used patient-management views.

**Scope:** This exception applies only to these 11 physio patient-flow files. It is **not** a project-wide convention change — new Filament panel views, and any other existing physio views, should continue to use raw `@media`/`@container` per the established convention. Do not cite this decision to justify adding Tailwind responsive utilities elsewhere.
