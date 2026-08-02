# Template Applies-To Booleans Implementation

Date: 2026-08-01

## Summary

Phase 2 replaced the single `templates.level` enum with independent `applies_to_case` and `applies_to_session` booleans. Patient is no longer a template target, the old patient-only form-entry creation path was removed, and Case/Session assignment now checks the corresponding boolean.

The assigned-template row preview that exposed raw answer text such as `Range of Motion: {"elbow":{"left":"5"}}` is no longer rendered in the current assigned-template list markup.

## Migration

Added `database/migrations/2026_08_01_000001_replace_template_level_with_applies_to_flags.php`.

- Adds `applies_to_case` and `applies_to_session` with default `false`.
- Backfills old `level = case` to `applies_to_case = true`.
- Backfills old `level = session` to `applies_to_session = true`.
- Sets `Pain Assessment` to both Case and Session so it can be used in either workflow.
- Drops the legacy `level` column.
- Down migration restores a case/session-only `level` column; session-only rows become `session`, all other rows become `case`.

Current runtime before implementation had zero patient-level templates, so no live patient template reassignment was needed.

## Domain Changes

- Deleted `TemplateLevel`.
- Deleted `CreateFormEntryAction` and `CreateFormEntryData`.
- Removed patient-only `createEntry()` and `listForPatient()` from the template form-entry repository/service contracts and implementations.
- Updated template create/update DTOs to carry `appliesToCase` and `appliesToSession`.
- Updated `Template` fillable/casts for the new booleans.
- Updated `TemplateService` to require at least one applies-to flag and to audit the boolean flags instead of `level`.
- Updated `TemplateRepository` picker methods to accept a context string and filter on the matching boolean.
- Updated assignment guards:
  - Case assignment requires `applies_to_case`.
  - Session assignment requires `applies_to_session`.
  - A template with both flags can be assigned to Case and Session independently.

## UI Changes

- Admin template create/edit modals now show two checkboxes: Case and Session.
- Physio template builder now shows the same applies-to checkboxes.
- Template list/details display `Applies to` labels (`Case`, `Session`, `Case, Session`, or `None`) instead of a single Level label.
- Case/session assignment modals use `templateAssignmentContext()` instead of the removed enum.
- Patient is not rendered as an option in admin or physio template builders.

## Seeders

- `PhysicalExamTemplateSeeder` now seeds physical exam templates with Case applies-to, and `Pain Assessment` with Session also enabled.
- `DemoLibrarySeeder` no longer seeds `Patient Intake Form`; demo templates now use the boolean flags.
- `DemoClinicalSeeder` now queries Case/Session templates by the new flags and no longer seeds patient-level template entries.

## Tests

Added/updated coverage for:

- Creating/updating templates through admin and physio builders with applies-to flags.
- Rejecting templates when neither Case nor Session is selected.
- Ensuring Patient is absent from admin and physio builder markup.
- Case picker only offering Case-applicable templates.
- Session picker only offering Session-applicable templates.
- A dual Case/Session template assigning and filling independently for a case and a session with two distinct `form_entries`.
- Seeder behavior, including `Pain Assessment` applying to both Case and Session.
- Console encryption fixture updated to use a case-scoped form entry instead of a patient-level template entry.

Focused template run:

- `docker exec myproject-app-1 php artisan test tests/Unit/Domains/Templates tests/Feature/Filament/Admin/TemplatesPageTest.php tests/Feature/Filament/Admin/TemplatesBuilderTest.php tests/Feature/Filament/Physio/TemplatesBuilderPageTest.php tests/Feature/Filament/Physio/TemplatesListPageTest.php tests/Feature/Filament/Physio/CaseTemplateFillTest.php tests/Feature/Filament/Physio/SessionTemplateFillTest.php --colors=never`
- Result: `137 passed (427 assertions)`.

Full suite pass 1:

- `docker exec myproject-app-1 php artisan test --colors=never`
- Result: `3 skipped, 2743 passed (14973 assertions)`.

Full suite pass 2:

- `docker exec myproject-app-1 php artisan test --colors=never`
- Result: `53 failed, 3 skipped, 2690 passed (14822 assertions)`.
- The failing cluster was outside the template area and was dominated by test database/schema state errors (`users` table missing, then `users.name_metaphone` missing) in patient portal/patient access tests, plus one existing therapist export document assertion. Template-related suites still passed during this repeated full run, including `SessionTemplateFillTest`, `TemplatesBuilderPageTest`, `TemplatesListPageTest`, and `TemplateDetailsPageTest`.

Post-failure targeted check for unrelated stale assertions fixed during verification:

- `docker exec myproject-app-1 php artisan test tests/Feature/Filament/Admin/NotificationDetailModalTest.php tests/Feature/Filament/Patient/PatientDashboardTest.php --colors=never`
- Result: `32 passed (118 assertions)`.
