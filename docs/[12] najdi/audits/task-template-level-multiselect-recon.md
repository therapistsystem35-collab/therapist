# Template Level Multi-Select Recon

Date: 2026-08-01

## Current Schema And Enum

- `templates.level` was created in `database/migrations/2026_04_29_000011_create_templates_table.php` as `enum('level', ['patient', 'case', 'session'])->default('case')`.
- The current PostgreSQL runtime column is `character varying`, nullable `NO`, default `'case'::character varying`.
- Runtime constraints on `templates` include `templates_level_check`: `CHECK (((level)::text = ANY ((ARRAY['patient'::character varying, 'case'::character varying, 'session'::character varying])::text[])))`.
- `database/migrations/2026_07_29_000002_add_template_active_and_field_archive_columns.php` adds `templates.is_active` after `level`.
- `app/Domains/Templates/Enums/TemplateLevel.php` has cases `Patient = 'patient'`, `Case = 'case'`, `Session = 'session'`, plus `label()` and `values()`.
- `app/Domains/Templates/Models/Template.php` has `level` in `$fillable` and casts it to `TemplateLevel::class`.

## Runtime Data Footprint

Current runtime template counts:

| level | count |
| --- | ---: |
| patient | 0 |
| case | 6 |
| session | 0 |

Current runtime templates:

| id | name | type | level | active |
| ---: | --- | --- | --- | --- |
| 12 | Inspection & Palpation | system | case | yes |
| 11 | Pain Assessment | system | case | yes |
| 8 | Physical Assessment | custom | case | yes |
| 10 | ROM & Strength Assessment | system | case | yes |
| 13 | lifestyle | custom | case | yes |
| 14 | test case level | custom | case | yes |

The flagged `lifestyle` template is actually stored as `case`, not `patient`.

Removing `patient` from `templates.level` is a clean removal for current template rows: there are no patient-level templates to reassign. Separate note: runtime `form_entries` has one patient-only row (`injury_id` null, `session_id` null) whose `template_id` no longer resolves to an existing template. That does not require a `templates.level` data migration decision, but Phase 2 should avoid assuming all patient-only entries have live patient-level templates.

Current runtime `form_entries` scope counts:

| scope | count |
| --- | ---: |
| patient-only | 1 |
| case | 7 |
| session | 1 |
| both injury and session | 0 |

## Consumers Of `level`

### Domain DTOs, Actions, Service, Repository

- `CreateAdminTemplateData`, `UpdateAdminTemplateData`, `CreateCustomTemplateData`, and `UpdateCustomTemplateData` carry `public string $level`.
- Create/update actions pass those DTOs through to `TemplateService`.
- `TemplateService::createAdminTemplate()`, `updateAdminTemplate()`, `createCustomTemplate()`, and `updateCustomTemplate()` persist `level`.
- `TemplateService::getAvailableTemplates(int $therapistId, string $level)` delegates level filtering to the repository.
- `TemplateService::templateAuditValues()` logs `level`; Phase 2 audit payloads should include the new applies-to flags.
- `ITemplateService` and `ITemplateRepository` expose level-based signatures.
- `TemplateRepository::getSystemTemplates()` and `getCustomTemplates()` filter with `where('level', $level)`.
- `TemplateRepository::getAllCustomTemplates()` and `listVisibleToTherapist()` order by `level`.

### Assignment And Fill

- `FormEntryService::assignToCase()` rejects any template whose `level !== TemplateLevel::Case`.
- `FormEntryService::assignToSession()` rejects any template whose `level !== TemplateLevel::Session`.
- `TemplateCannotBeAssignedException::levelMismatch()` accepts `TemplateLevel` values and emits level-specific messages.
- `ManagesAssignedTemplates` abstracts the target as `templateAssignmentLevel(): TemplateLevel`, calls `getAvailableTemplates(..., $this->templateAssignmentLevel()->value)`, and branches between case/session assignment by comparing to `TemplateLevel::Case`.
- `PatientCaseDetail::templateAssignmentLevel()` returns `TemplateLevel::Case`; its assigned list comes from `IFormEntryService::listForCase($caseId)`.
- `PatientSessionDetail::templateAssignmentLevel()` returns `TemplateLevel::Session`; its assigned list comes from `IFormEntryService::listForSession($sessionId)`.
- The assign-template modal text uses `$this->templateAssignmentLevel()->value` for copy/hints.

`form_entries` already structurally supports independent fills for the same template in different contexts: it has separate nullable `injury_id` and `session_id` columns, and `FormEntryRepository::createAssignment()` rejects rows where both are set. Migration `2026_07_29_000003_fix_form_entries_assignment_schema.php` removed the old unique index on `injury_id`, so multiple case-scoped template entries can exist for the same case. Answers are upserted by `form_entry_id` + `template_field_id`, so a case-scoped and session-scoped fill for the same template would not overwrite each other.

### Admin Builder

- `app/Filament/Admin/Pages/Templates.php` stores `createData.level` and `editData.level`.
- Admin validation uses `Rule::in(TemplateLevel::values())`.
- Admin create/update submits `level` into the DTOs.
- `resources/views/filament/admin/pages/partials/create-template-modal.blade.php` renders a required `Level` `<select>` over `TemplateLevel::cases()`.
- `resources/views/filament/admin/pages/partials/edit-template-modal.blade.php` renders the edit `Level` `<select>` over `TemplateLevel::cases()`.
- `resources/views/filament/admin/pages/templates.blade.php` serializes `level` into Alpine edit payloads and displays the card meta `Level` via `TemplateLevel::tryFrom()`.

### Physio Builder And Template Library

- `app/Filament/Physio/Templates/EditTemplate.php` stores `newTemplate_level`, defaults to `TemplateLevel::Case->value`, validates against `TemplateLevel::values()`, stores/restores it in the draft session, fills it from the model, and submits it through custom-template DTOs.
- `resources/views/filament/physio/templates/edit-template.blade.php` renders the `Template Level` dropdown over `TemplateLevel::cases()`.
- `app/Filament/Physio/Pages/TemplatesList.php` displays `templateLevelLabel()` and chooses icons by `TemplateLevel::Patient`, `Case`, or `Session`.
- `app/Filament/Physio/Templates/TemplateDetails.php` displays a single level label.
- `resources/views/filament/physio/templates/template-details.blade.php` labels the overview row as `Level`.
- `app/Filament/Physio/Templates/PreviewTemplate.php` stores draft metadata with a single `level` string, but preview rendering does not appear to branch on it.

### Patient-Level UI Surface

No patient-profile-level template listing or assignment UI was found. Patient profile/medical-history pages have domain-specific medical, medication, surgical, rehab, subjective, case, and document sections, but not a template picker/listing backed by `TemplateLevel::Patient`.

Patient-level template support exists in domain code and tests only:

- `FormEntryService::createEntry()` is explicitly patient-level only and rejects case/session IDs.
- `FormEntryRepository::listForPatient()` lists patient-only entries (`patient_user_id`, null `injury_id`, null `session_id`).
- `CreateFormEntryAction` exposes that path.
- Tests cover patient-level DTO/action/repository/service behavior.
- `DemoClinicalSeeder` looks up `TemplateLevel::Patient` to seed patient-only demo answers.

## Seeders And System Templates

- `PhysicalExamTemplateSeeder` seeds the three physical exam templates as system, active, default, and `TemplateLevel::Case`.
- Runtime values for the three prior-work templates:
  - `ROM & Strength Assessment`: `case`
  - `Pain Assessment`: `case`
  - `Inspection & Palpation`: `case`
- `ROM & Strength Assessment` is still template-based and grid-backed; it is not back on the old hardcoded physical assessment table.
- `DemoLibrarySeeder::SYSTEM_TEMPLATES` still includes `Patient Intake Form` with `level = patient`, plus `Case Assessment` and `Session Progress Note`.
- `DemoLibrarySeeder` also seeds `Physical Assessment` with `TemplateLevel::Case`.
- `DemoClinicalSeeder` seeds patient/case/session demo form entries by querying templates with `TemplateLevel::Patient`, `Case`, and `Session`.

## Implementation Implications For Phase 2

- Add booleans on `templates`: `applies_to_case`, `applies_to_session`, backfill from existing `level`, then drop `level` and its PostgreSQL check constraint/column.
- Because there are zero patient-level templates today, no live template reassignment is needed. Seeders that create patient-level templates must be changed or removed.
- Replace level DTO fields and service/repository signatures with booleans or a small context selector for query methods.
- Case assignment should check `applies_to_case`; session assignment should check `applies_to_session`.
- Admin and physio builders need two independent checkboxes and validation that at least one is selected.
- Template list/details should display applies-to labels such as `Case`, `Session`, or `Case, Session`, and no Patient icon/label.
- Patient-level domain APIs/tests (`createEntry()`, `listForPatient()`, `CreateFormEntryData`) are not backed by a visible UI. Phase 2 should decide whether to remove them fully or leave legacy read support for existing patient-only rows.
