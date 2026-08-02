# Task 1 — Templates Unification Cleanup: Phase 1 Recon

Date: 2026-07-29  
Scope: read-only confirmation recon before removing `injuries.template_id` and the `PatientAssessments` page stack.  
Baseline reference (from prior recon): full suite **2589 passed, 0 failed, 3 skipped**.

---

## A. `injuries.template_id` — exhaustive usage search

Search method: ripgrep across the entire repo for `template_id`, `->template(`, `Injury::template`, `Template::injuries`, `$injury->template`, and manual reads of DTOs, repositories, seeders, factories, migrations, Filament pages, jobs, and console commands.

### Schema definition (incidental — not runtime usage)

| File | Line(s) | Classification |
|---|---|---|
| `database/migrations/2026_04_29_000013_create_injuries_table.php` | 17, 32 | **Schema only** — column + composite index `(template_id, status)` created in `up()`; referenced again in `down()` via `dropIfExists('injuries')`. Not app behavior. |

No later migration alters or references `injuries.template_id`.

### Model / Eloquent surface (declarations only — never invoked)

| File | Line(s) | Classification |
|---|---|---|
| `app/Domains/Injuries/Models/Injury.php` | 30 | **Fillable declaration** — `'template_id'` listed; no code assigns a non-null value through mass assignment in production paths (see write-path analysis below). |
| `app/Domains/Injuries/Models/Injury.php` | 76–79 | **Relationship definition** — `template(): BelongsTo` → `Template::class`. **Zero call sites** anywhere in `app/`, `tests/`, `database/seeders/`, `routes/`, or `app/Console/`. |
| `app/Domains/Templates/Models/Template.php` | 48–51 | **Inverse relationship** — `injuries(): HasMany`. **Zero call sites** (`$template->injuries`, `with('injuries')`, etc.) anywhere in the codebase. |

### Factory (explicit null — not a write path)

| File | Line(s) | Classification |
|---|---|---|
| `database/factories/InjuryFactory.php` | 29 | **Incidental default** — `'template_id' => null` in `definition()`. Never overridden by a factory state; all tests/seeders that use `InjuryFactory` inherit `null`. |

### DTOs / Actions / Repositories / Services (confirmed absent)

| File | Result |
|---|---|
| `app/Domains/Injuries/DTO/CreateCaseData.php` | No `template_id` property. |
| `app/Domains/Injuries/DTO/UpdateCaseData.php` | No `template_id` property. |
| `app/Domains/Injuries/Repositories/InjuryRepository.php` | `createForPatient()` (lines 16–28) and `updateCase()` never include `template_id`. |
| `app/Domains/Injuries/Services/InjuryService.php` | No reference to `template_id`. |
| `app/Domains/Injuries/Actions/*` | No reference to `template_id`. |
| `app/Filament/Admin/Pages/Templates.php` | `template_id` keys refer to **Admin template edit form state** (which Template row is being edited), not `injuries.template_id`. |
| `app/Console/Commands/*` | No `template_id` references. |
| `app/Jobs/*` | No `template_id` or Injury-template references. |

### Seeders — Injury creates never set `template_id`

All `Injury::query()->create([...])` / `InjuryFactory` usages checked. **None** pass `template_id`:

- `database/seeders/DemoAnalyticsSeeder.php` (152–167)
- `database/seeders/AnalyticsTestSeeder.php` (215–229)
- `database/seeders/FullDemoDatasetSeeder.php` (741–755)
- `database/seeders/DemoClinicalSeeder.php` (646–661)
- `database/seeders/PatientSeeder.php` (178–193, 195+)
- `database/seeders/FilterTestDataSeeder.php` (via `InjuryFactory`, inherits null)

### Seeders / tests using `template_id` on **other tables** (not `injuries`)

These hits are **unrelated** to `injuries.template_id`:

| File | Line(s) | Table |
|---|---|---|
| `database/seeders/DemoClinicalSeeder.php` | 495, 527, 562 | `form_entries.template_id` |
| `database/seeders/DemoLibrarySeeder.php` | 226, 265, 274 | `template_fields.template_id` |
| `app/Domains/Templates/Services/TemplateService.php` | 86 | `template_fields.template_id` |
| `app/Domains/Templates/Services/FormEntryService.php` | 43 | `form_entries.template_id` |
| All `tests/Unit/Domains/Templates/*` and `PatientAssessmentsPageTest.php` | various | `form_entries` / `template_fields` |

### Tests — Injuries domain

`tests/Unit/Domains/Injuries/` — **zero** references to `template_id` or `->template()`.

### Documentation hits (non-runtime)

- `docs/najdi/audits/templates-unification-recon.md`
- `docs/[08] Sweid/[03] Database/[02] 2026-06-30-tables-with-columns.md`

### Read-path summary

No production or test code reads `$injury->template`, eager-loads `injury.template`, or queries `injuries.template_id`. The only `->template()` eager-loads in the app are on **`FormEntry`** (`FormEntryRepository`, `ExportPatientRecordAction`, `PatientAssessments`).

### Write-path summary

**No write path sets a non-null `injuries.template_id`.** The column has been nullable since creation; all Injury creates omit it (defaulting to SQL `NULL`).

### Phase 1A conclusion — **GO**

It is safe to drop `injuries.template_id`, its composite index `(template_id, status)`, and the two Eloquent relationship methods (`Injury::template()`, `Template::injuries()`) with **zero expected behavior change** in the running app.

Phase 2 edits required (for Najdi approval):

1. New migration: drop FK + index + column on `injuries`.
2. `app/Domains/Injuries/Models/Injury.php` — remove `'template_id'` from `$fillable`, remove `template()` method, remove unused `Template` import.
3. `app/Domains/Templates/Models/Template.php` — remove `injuries()` method, remove unused `Injury` import.
4. `database/factories/InjuryFactory.php` — remove `'template_id' => null` line (optional hygiene).

**Do not touch:** `form_entries.template_id`, `template_fields.template_id`, or any Templates-domain write/read paths.

---

## B. `PatientAssessments.php` — dependent surface search

### Naming discrepancy resolution (recon Section 3 vs Section 5)

Two **distinct** Filament pages exist under `app/Filament/Physio/Patients/Pages/`:

| Class | Slug | View | Purpose | Phase 2 |
|---|---|---|---|---|
| **`PatientAssessments`** | `patients/assessments` | `filament.physio.patients.folders.assessments` | Clinical Notes / template fill (dead UI) | **Remove** |
| **`PatientTemplates`** | `patient-templates` | `filament.physio.patients.patient-templates` | Therapist custom template library builder | **Keep** |

Prior recon Section 3 describes **`PatientTemplates`** (`patient-templates`). Section 5 describes **`PatientAssessments`** (`patients/assessments`). They are not the same page.

### Actual route / slug / view triplet today

| Property | Value |
|---|---|
| Class | `App\Filament\Physio\Patients\Pages\PatientAssessments` |
| Filament slug | `patients/assessments` |
| Full URL (physio panel) | `/physio-dashboard/patients/assessments?patient_id={encrypted}` |
| Blade view | `resources/views/filament/physio/patients/folders/assessments.blade.php` |
| Navigation | `protected static bool $shouldRegisterNavigation = false` — **no sidebar nav item** |
| Route registration | Auto-discovered via `PhysioPanelProvider` → `discoverPages(..., 'Filament/Physio/Patients/Pages')`. No explicit entry in `routes/*.php`. |

### UI state — backend logic with no wired front-end

The main view (`folders/assessments.blade.php`, 24 lines) is a **static placeholder** empty state. It does **not** `@include` the assessment partials or bind any `wire:click` / modal flags (`$showTemplatePickerModal`, `$showFillFormModal`, etc.).

Five orphaned partials exist under `resources/views/filament/physio/partials/assessments/` (`section.blade.php` bundles all four modals + card). **None of these partials are `@include`d from any live Blade file** — only `section.blade.php` references the others, and nothing references `section.blade.php`.

### Nav / link audit

| Location | Reference? |
|---|---|
| `resources/views/filament/physio/patients/profile.blade.php` | **No link** to `PatientAssessments`. Links exist for medical history, surgical history, rehabilitation, files, cases — not assessments. |
| Filament navigation / menu config | **None** (`shouldRegisterNavigation = false`). |
| `routes/*.php` | **None** (Filament discovery only). |

The page is reachable only by direct URL or programmatic `PatientAssessments::getUrl(...)`. No in-app navigation link found.

### Non-exclusive references (edit, do not delete)

| File | Line(s) | Why it stays |
|---|---|---|
| `app/Livewire/AiAssistantWidget.php` | 10, 36 | Remove `PatientAssessments::class` from `PATIENT_SCOPED_PAGES` constant only. |
| `app/Filament/Physio/Patients/Pages/PatientProfile.php` | 79, 266–268 | `$assessmentsCount` counts `FormEntry` rows — **not** tied to the page; keep (may serve future UI). |
| `app/Domains/Patients/Actions/ExportPatientRecordAction.php` | 58–63 | Exports `FormEntry` data — shared; **keep**. |
| `app/Domains/Templates/Actions/CreateFormEntryAction.php` | — | Used by tests, seeders, and (today) only `PatientAssessments` in Filament — **keep** (future fill flow). |
| `app/Domains/Templates/Services/FormEntryService.php` | — | Shared domain service — **keep**. |
| `app/Domains/Templates/Repositories/FormEntryRepository.php` | — | Shared — **keep**. |
| `IFormEntryService::findWithAnswers()` | — | Only production caller is `PatientAssessments`; repository has unit test coverage. **Keep method** — needed for future read UI. |

### Dedicated test file

| File | Scope |
|---|---|
| `tests/Feature/Filament/Physio/PatientAssessmentsPageTest.php` | Tests `viewEntry()` authorization on `PatientAssessments` Livewire component. **Delete with page.** |

### CSS assets (exclusive to this dead feature)

| File | Used by |
|---|---|
| `public/css/filament/Physio/Patient/patientAssessments.css` | `folders/assessments.blade.php` only |
| `public/css/filament/Physio/assessments.css` | `partials/assessments/*.blade.php` only |

### Phase 2B — exact removal list (exclusive files)

**Delete entirely:**

1. `app/Filament/Physio/Patients/Pages/PatientAssessments.php`
2. `resources/views/filament/physio/patients/folders/assessments.blade.php`
3. `resources/views/filament/physio/partials/assessments/section.blade.php`
4. `resources/views/filament/physio/partials/assessments/card.blade.php`
5. `resources/views/filament/physio/partials/assessments/template-picker-modal.blade.php`
6. `resources/views/filament/physio/partials/assessments/fill-form-modal.blade.php`
7. `resources/views/filament/physio/partials/assessments/view-entry-modal.blade.php`
8. `public/css/filament/Physio/Patient/patientAssessments.css`
9. `public/css/filament/Physio/assessments.css`
10. `tests/Feature/Filament/Physio/PatientAssessmentsPageTest.php`

**Edit (not delete):**

11. `app/Livewire/AiAssistantWidget.php` — remove `use PatientAssessments` import and drop class from `PATIENT_SCOPED_PAGES`.

**Explicitly NOT in removal list (shared / different feature):**

- `PatientTemplates.php` + `patient-templates.blade.php` (template builder — stays)
- Entire `app/Domains/Templates/*` stack (`CreateFormEntryAction`, `FormEntryService`, repositories, models)
- `DemoClinicalSeeder` form-entry seeding
- `PatientProfile::$assessmentsCount` (unused in Blade today but independent of the page)

### Phase 1B conclusion — **GO**

Clean removal is well-bounded: 10 files deleted, 1 file edited. No DTO/Action/Service exists solely for this page beyond the Filament class itself; all Templates-domain code is shared and must remain.

---

## STOP GATE 1

**Phase 2 is blocked** until Najdi reviews this document and explicitly approves the removal lists above.

Upon approval, Phase 2 will:

1. Add migration to drop `injuries.template_id` (+ index).
2. Remove relationship methods and factory fillable entry.
3. Delete the 10 exclusive `PatientAssessments` files and edit `AiAssistantWidget.php`.
4. Run two consecutive full-suite test runs in Docker PHP 8.4 and append exact pass/fail/skip counts as **Phase 2 — Result** below.

---

## Phase 2 — Result

Completed: 2026-07-29  
Full-suite runs: **not executed** (per Najdi — targeted tests only for updated features).

### A. `injuries.template_id` — applied

| Change | File |
|---|---|
| **Added** migration | `database/migrations/2026_07_29_000001_drop_template_id_from_injuries_table.php` — drops FK, composite index `(template_id, status)`, and column |
| Removed `'template_id'` from `$fillable` | `app/Domains/Injuries/Models/Injury.php` |
| Removed `template()` relationship + unused `Template` import | `app/Domains/Injuries/Models/Injury.php` |
| Removed `injuries()` relationship + unused `Injury` import | `app/Domains/Templates/Models/Template.php` |
| Removed `'template_id' => null` factory default | `database/factories/InjuryFactory.php` |

Migration applied in Docker testing env: `2026_07_29_000001_drop_template_id_from_injuries_table` — DONE.

### B. `PatientAssessments` — applied

**Deleted (10 files):**

1. `app/Filament/Physio/Patients/Pages/PatientAssessments.php`
2. `resources/views/filament/physio/patients/folders/assessments.blade.php`
3. `resources/views/filament/physio/partials/assessments/section.blade.php`
4. `resources/views/filament/physio/partials/assessments/card.blade.php`
5. `resources/views/filament/physio/partials/assessments/template-picker-modal.blade.php`
6. `resources/views/filament/physio/partials/assessments/fill-form-modal.blade.php`
7. `resources/views/filament/physio/partials/assessments/view-entry-modal.blade.php`
8. `public/css/filament/Physio/Patient/patientAssessments.css`
9. `public/css/filament/Physio/assessments.css`
10. `tests/Feature/Filament/Physio/PatientAssessmentsPageTest.php`

**Edited:**

- `app/Livewire/AiAssistantWidget.php` — removed `PatientAssessments` import and dropped class from `PATIENT_SCOPED_PAGES`.

**Confirmed untouched:** `PatientTemplates.php`, all of `app/Domains/Templates/*`, `DemoClinicalSeeder`, `PatientProfile::$assessmentsCount`.

### Targeted test run (Docker PHP 8.4)

Command:

```bash
docker compose exec -T app php artisan test --env=testing \
  tests/Unit/Domains/Injuries/ \
  tests/Feature/Livewire/AiAssistantWidgetAccessTest.php \
  tests/Unit/Domains/Templates/ \
  tests/Feature/Filament/Physio/TemplatesListPageTest.php \
  tests/Feature/Filament/Admin/TemplatesPageTest.php
```

| Run | Passed | Failed | Skipped |
|---|---|---|---|
| 1 (targeted) | **72** | **0** | **0** |

Duration: 9.03s (218 assertions).

Coverage rationale: Injuries unit suite (migration + model/factory), Templates domain (unchanged but `Template::injuries()` removed), AiAssistantWidget access, Physio/Admin template pages (confirm `PatientTemplates` and admin templates unaffected).

### STOP GATE 2

No commits. Awaiting Najdi review before Task 2 (data-integrity guard).
