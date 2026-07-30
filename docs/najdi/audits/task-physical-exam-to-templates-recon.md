# Task: Physical Examination To Templates Recon

Date: 2026-07-30

Scope: Phase 1 recon only. No implementation, no commits, no pushes.

## 1. Physical Examination Data Model

Physical Examination is currently stored in `injury_physical_assessments`, created by `database/migrations/2026_04_29_000019_create_injury_physical_assessments_table.php`.

Columns:
- `id`
- `injury_id` foreign key to `injuries`, cascade delete, indexed
- `pain_level` unsigned tiny integer nullable
- `inspection` text nullable
- `palpation` text nullable
- `rom_data` JSON nullable
- `strength_data` JSON nullable
- `medications_for_problem` text nullable
- `functional_limitations` text nullable
- `sensory_motor_reflexes` text nullable
- `ergo_gait` text nullable
- timestamps

Domain/model path:
- `app/Domains/Injuries/Models/InjuryPhysicalAssessment.php`
- `app/Domains/Injuries/Models/Injury.php` exposes `physicalAssessments(): HasMany`
- `app/Domains/Injuries/DTO/UpdatePhysicalAssessmentData.php`
- `app/Domains/Injuries/Requests/SavePhysicalAssessmentRequest.php`
- `app/Domains/Injuries/Support/PhysicalAssessmentMetrics.php`
- `app/Domains/Injuries/Actions/SavePhysicalAssessmentAction.php`
- `app/Domains/Injuries/Services/PhysicalAssessmentService.php`
- `app/Domains/Injuries/Repositories/PhysicalAssessmentRepository.php`
- UI entry point: `app/Filament/Physio/Patients/Concerns/ManagesPhysicalExamination.php`

Current casts in `InjuryPhysicalAssessment`:
- `pain_level` casts to integer.
- `inspection`, `palpation`, `medications_for_problem`, `functional_limitations`, `sensory_motor_reflexes`, and `ergo_gait` cast as encrypted strings.
- `rom_data` and `strength_data` cast as arrays and are stored as plaintext JSON.

Current fixed metric keys:
- ROM keys: `neck`, `shoulder`, `elbow`, `wrist`, `hip`, `knee`, `ankle`; values validate as 0-360.
- Strength keys: `deltoid`, `bicep`, `tricep`, `hamstring`, `quadricep`, `gastroc`, `abd`; values validate as 0-5.
- Both ROM and strength store left/right values under each metric key.

Business rules:
- `PhysicalAssessmentService` verifies therapist ownership through `IInjuryService->findForPatient(...)`.
- It checks the acting therapist matches the injury therapist.
- It blocks mutations on closed cases through `CaseMutationGuard::assertOpen(...)`.
- It validates ROM/strength payloads through `PhysicalAssessmentMetrics`.

Audit/logging notes:
- No `AuditLogService` usage exists on the physical-assessment save path.
- No inline `AuditLog::create(...)` was found in the searched app/resource/database/test surface; the issue is an audit omission, not an inline bypass.
- If Phase 2 moves Physical Examination into templates/form entries, new audit writes should go through `AuditLogService` and should avoid logging PHI-bearing answer values.

Redis/encryption notes:
- No Redis/cache usage was found for physical assessment records or fields.
- Existing text fields are encrypted at rest; `rom_data` and `strength_data` are not encrypted today.
- `app/Console/Commands/EncryptExistingPatientData.php` includes `InjuryPhysicalAssessment` encrypted text fields and would need revisiting if this table is retired.

Typo-column note:
- None of the intentional typo columns live on `injury_physical_assessments`.
- Related code elsewhere still references intentional schema spellings such as `reffered_by`, `medicationm_name`, `eequipment`, `target_munscle`, `difficulety_klevel`, `diagnose`, and `family_tel`. Do not rename these during this task.

## 2. Templates System Architecture

Template metadata lives in `templates`, fields in `template_fields`, assigned instances in `form_entries`, and submitted answers in `form_answers`.

Schema:
- `templates`: `user_id`, `name`, `desc`, `is_default`, `type`, `level`, timestamps, plus later `is_active`.
- `template_fields`: `template_id`, `label`, `field_key`, `type`, `required`, `option_json`, `order_indx`, timestamps, plus later `archived_at`.
- `form_entries`: `template_id`, `patient_user_id`, `injury_id`, `session_id`, `therapist_id`, `filled_at`, timestamps, plus later `assigned_at` and `is_active`.
- `form_answers`: `form_entry_id`, `template_field_id`, `value`, timestamps, unique per entry/field.

Model/cast behavior:
- `app/Domains/Templates/Models/Template.php` casts `is_default`, `is_active`, `type`, and `level`.
- `app/Domains/Templates/Models/TemplateField.php` casts `required`, `option_json`, `order_indx`, and `archived_at`.
- `app/Domains/Templates/Models/FormEntry.php` casts assignment/fill dates and `is_active`.
- `app/Domains/Templates/Models/FormAnswer.php` casts `value` as encrypted.

Field types:
- `app/Domains/Templates/Enums/TemplateFieldType.php` currently supports `text`, `number`, `textarea`, `select`, `boolean`, `date`, `multiselect`, `scale`, and `section`.
- `section` is non-answerable.
- Select/multiselect use `option_json`.
- Scale uses scale config in `option_json`.
- There is no grid/table field type yet.

System vs custom:
- `TemplateType` has `system` and `custom`.
- System templates are shared, active, and not therapist-owned.
- Custom templates are therapist-owned via `user_id`.
- `TemplateService` enforces owner/admin mutation rules.
- Used custom templates allow metadata edits but block field mutation.
- System templates cannot be hard-deleted through the normal service guard.
- Admins can toggle system template active state; non-admins cannot.

Builder/listing locations:
- Current physio catalog page: `app/Filament/Physio/Pages/TemplatesList.php`, view `resources/views/filament/physio/pages/templates.blade.php`.
- Current physio builder/details/preview surface: `app/Filament/Physio/Templates/EditTemplate.php`, `TemplateDetails.php`, `PreviewTemplate.php`, with views in `resources/views/filament/physio/templates/`.
- `app/Filament/Physio/Patients/Pages/PatientTemplates.php` is not present in the current tree.
- Admin templates page: `app/Filament/Admin/Pages/Templates.php`.

Admin builder PRD drift:
- The old "admin metadata-only" assumption is no longer fully true.
- Admin create now accepts optional fields and can create admin-owned system templates with fields.
- Admin update remains metadata-only.
- Physio builder and admin create both iterate `TemplateFieldType::cases()`. Adding a `grid` enum case naively would expose it everywhere unless the builder/admin UI filters or handles it intentionally.

Assignment/fill flow:
- `app/Filament/Physio/Patients/Concerns/ManagesAssignedTemplates.php` owns assign/fill modal state for case and session contexts.
- It is used from `PatientCaseDetail` and session detail surfaces.
- Assign actions call `AssignTemplateToCaseAction` / `AssignTemplateToSessionAction`.
- Fill actions call `SaveFormEntryAnswerAction` with `SaveFormEntryAnswerData`.
- Renderer: `resources/views/filament/physio/templates/partials/template-field-render.blade.php`.
- Fill modal: `resources/views/filament/physio/patients/partials/fill-template-modal.blade.php`.

Answer storage:
- Each answer is one encrypted `form_answers.value` string.
- Multiselect currently stores a JSON string inside encrypted `value`.
- A ROM/Strength grid could follow the same pattern by serializing grid JSON into `value`, but `FormEntryService::validateAnswerValue(...)`, fill-state serialization, preview rendering, and tests would need explicit grid support.

Audit/logging notes:
- Template update/delete/toggle paths use `AuditLogService`.
- Assignment activation/deactivation uses `AuditLogService`.
- Initial assignment and answer saves did not show audit logging in the recon path.
- No inline `AuditLog::create(...)` was found in searched areas.

## 3. Consumers Of Physical Examination Data

Primary case UI:
- `app/Filament/Physio/Patients/Pages/PatientCaseDetail.php` loads `physicalAssessments` and initializes the physical exam trait on mount.
- `resources/views/filament/physio/patients/cases/detail.blade.php` reads the first physical assessment, derives `isFilled()`, shows a diagnosis hint, and includes the physical examination card.
- `resources/views/filament/physio/patients/partials/cases-list-section.blade.php` uses `physicalAssessments->first()?->isFilled()` for a case completion indicator.

Current physical card:
- `resources/views/filament/physio/patients/partials/physical-examination-card.blade.php`
- `public/css/filament/Physio/Patient/physical-examination-card.css`
- Livewire state lives in `ManagesPhysicalExamination`.

Exports/PDFs:
- `app/Domains/Patients/Actions/ExportCaseReportAction.php` loads `physicalAssessments` and renders `resources/views/exports/case-report.blade.php`.
- `resources/views/exports/case-report.blade.php` renders a Physical assessment table with pain, inspection, palpation, a ROM/strength recorded summary, medications, and functional limits.
- `app/Domains/Exports/Actions/GenerateTherapistExportAction.php` eager loads `injuries.physicalAssessments` and delegates per-case PDFs to `RenderTherapistExportCaseReportAction`.
- `resources/views/exports/therapist-export-case-report.blade.php` renders physical assessment fields in the therapist export case PDF.
- `app/Domains/Patients/Actions/ExportPatientRecordAction.php` loads `injuries.physicalAssessments` and renders `resources/views/exports/patient-record.blade.php`, which includes Physical examination details in the clinical intake PDF.
- Patient portal case/session reports did not show direct physical-assessment table rendering during recon; session reports use session pain values.

Therapist ZIP/JSON:
- Therapist export CSVs cover patients, cases, and sessions.
- `buildPatientJsonData()` maps cases and sessions but does not include physical assessment data as JSON or a separate file.
- Physical exam data is included indirectly in generated PDFs.

Analytics/API:
- No analytics aggregate readers for `physicalAssessments`, `rom_data`, or `strength_data` were found.
- No API/JSON controller endpoint returning `InjuryPhysicalAssessment` was found.

Seeders/tests/scripts:
- Demo/test seeders create `InjuryPhysicalAssessment` rows.
- Tests cover physical-assessment validation, service behavior, encryption, and export-adjacent behavior.
- `EncryptExistingPatientDataCommandTest` creates physical assessment rows and expects encrypted text fields.

## 4. Rendering/UI Grid Design

Current hardcoded physical exam UI:
- The ROM/Strength grid is hardcoded in `physical-examination-card.blade.php`.
- ROM rows are `neck`, `shoulder`, `elbow`, `wrist`, `hip`, `knee`, `ankle`.
- Strength rows are `deltoid`, `bicep`, `tricep`, `hamstring`, `quadricep`, `gastroc`, `abd`.
- Columns are left/right.
- Inputs use `wire:model.live.debounce.600ms` into `romData.{key}.left/right` and `strengthData.{key}.left/right`.
- Pain and flat text fields are separate Livewire properties.

Existing template rendering:
- Template fill rendering is centralized in `resources/views/filament/physio/templates/partials/template-field-render.blade.php`.
- It already handles text, textarea, number, date, boolean, select, multiselect, scale, and section.
- The fill modal uses Alpine for modal state and Livewire for answer persistence.
- No `wire:ignore` is used in the physical exam card itself.

Likely grid integration points for Phase 2:
- Add a `grid` field type to `TemplateFieldType`, plus validation/render helpers.
- Store grid row/column/bounds/suffix config in `template_fields.option_json` or a code-defined config map for the static Physical Examination templates.
- Render grid answer controls in `template-field-render.blade.php`.
- Extend `ManagesAssignedTemplates` answer state serialization/deserialization for array-shaped grid values.
- Extend `FormEntryService` validation to validate JSON/array grid payloads before saving encrypted `form_answers.value`.
- Decide whether grid is code-defined/system-only. If yes, filter it out of admin create and physio builder type dropdowns or make those surfaces intentionally grid-aware.

Design constraint:
- The target layout should preserve a scannable two-axis grid for ROM and Strength while Pain and Inspection remain flat fields.
- Existing `.pex-*` styles can inform density and responsive behavior, but template rendering should avoid depending on a page-specific physical-exam stylesheet unless it is generalized or imported where template fill modals render.

## 5. Test Coverage Baseline

Scoped in-scope baseline command:

```bash
docker exec myproject-app-1 php artisan test tests/Unit/Domains/Injuries/PhysicalAssessmentTest.php tests/Unit/Domains/Injuries/Encryption/InjuryPhysicalAssessmentEncryptionTest.php tests/Unit/Domains/Templates tests/Feature/Filament/Admin/TemplatesPageTest.php tests/Feature/Filament/Admin/TemplatesBuilderTest.php tests/Feature/Filament/Physio/TemplatesListPageTest.php tests/Feature/Filament/Physio/TemplateDetailsPageTest.php tests/Feature/Filament/Physio/TemplatesBuilderPageTest.php tests/Feature/Filament/Physio/CaseTemplateFillTest.php tests/Feature/Filament/Physio/SessionTemplateFillTest.php --colors=never
```

Result:
- 133 passed.
- 417 assertions.
- Duration: 13.38s.
- Warnings: non-compound `LogicException` imports in `tests/Unit/Domains/Templates/Actions/CreateFormEntryActionTest.php` and `tests/Unit/Domains/Templates/Actions/SaveFormEntryAnswerActionTest.php`.

First full-suite baseline:
- Command: `docker exec myproject-app-1 php artisan test --colors=never`
- Result: 3 skipped, 2685 passed, 14820 assertions.
- Duration: 315.43s.
- Same `LogicException` import warnings.
- Skips were existing locked/feature-gated cases, including one Batch 3 storage quota case and two admin therapist storage adjust quota cases.

Second full-suite baseline:
- Command: `docker exec myproject-app-1 php artisan test --colors=never`
- Result: 3 skipped, 2685 passed, 14820 assertions.
- Duration: 332.43s.
- Same skip profile and warnings.

In-scope test files exercised by the scoped run:
- `tests/Unit/Domains/Injuries/PhysicalAssessmentTest.php`
- `tests/Unit/Domains/Injuries/Encryption/InjuryPhysicalAssessmentEncryptionTest.php`
- `tests/Unit/Domains/Templates/Actions/CreateCustomTemplateActionTest.php`
- `tests/Unit/Domains/Templates/Actions/CreateFormEntryActionTest.php`
- `tests/Unit/Domains/Templates/Actions/DeleteCustomTemplateActionTest.php`
- `tests/Unit/Domains/Templates/Actions/SaveFormEntryAnswerActionTest.php`
- `tests/Unit/Domains/Templates/DTO/CreateCustomTemplateDataTest.php`
- `tests/Unit/Domains/Templates/DTO/CreateFormEntryDataTest.php`
- `tests/Unit/Domains/Templates/Encryption/FormAnswerEncryptionTest.php`
- `tests/Unit/Domains/Templates/Enums/TemplateFieldTypeTest.php`
- `tests/Unit/Domains/Templates/Repositories/FormEntryRepositoryTest.php`
- `tests/Unit/Domains/Templates/Repositories/TemplateRepositoryTest.php`
- `tests/Unit/Domains/Templates/Services/FormEntryAssignmentTest.php`
- `tests/Unit/Domains/Templates/Services/FormEntryCaseUsageServiceTest.php`
- `tests/Unit/Domains/Templates/Services/TemplateServiceGuardTest.php`
- `tests/Feature/Filament/Admin/TemplatesPageTest.php`
- `tests/Feature/Filament/Admin/TemplatesBuilderTest.php`
- `tests/Feature/Filament/Physio/TemplatesListPageTest.php`
- `tests/Feature/Filament/Physio/TemplateDetailsPageTest.php`
- `tests/Feature/Filament/Physio/TemplatesBuilderPageTest.php`
- `tests/Feature/Filament/Physio/CaseTemplateFillTest.php`
- `tests/Feature/Filament/Physio/SessionTemplateFillTest.php`

Phase 2 likely needs focused tests for:
- New `grid` field enum behavior and validation.
- Grid answer save/reload/preview for case templates.
- Static Physical Examination system template creation/availability.
- Case detail replacement behavior and closed-case mutation guard parity.
- Export rendering parity after the hardcoded table is retired.
- Audit-log coverage through `AuditLogService` where Phase 2 introduces new mutation paths.
