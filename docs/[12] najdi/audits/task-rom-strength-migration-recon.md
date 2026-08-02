# ROM & Strength — Migration-Off-Grid-Template Recon (Phase 1)

Read-only recon. No files modified, no migrations/seeders run, no writes issued — all DB findings
below came from `SELECT`-only Tinker queries against the current dev/testing database.

## 1. Current `grid` field type and ROM/Strength template — exact state

**`TemplateFieldType` enum** — `app/Domains/Templates/Enums/TemplateFieldType.php:9-18`. Cases:
`Text`, `Number`, `Textarea`, `Select`, `Boolean`, `Date`, `Multiselect`, `Scale`, `Section`,
`Grid`. `Grid` still exists and is fully wired (validation, persistence, rendering).

It's excluded from both builder pickers via a dedicated `creatable()` method
(`TemplateFieldType.php:64-77`):
```php
public static function creatable(): array
{
    return array_values(array_filter(
        self::cases(),
        static fn (self $case): bool => $case !== self::Grid,
    ));
}
```
Consumed by `TemplateFieldType::creatable()` in both
`resources/views/filament/admin/pages/partials/create-template-modal.blade.php:204` and
`resources/views/filament/physio/templates/edit-template.blade.php:133`. So: real enum case, but
structurally impossible to hand-create — code/seed-only, exactly as originally scoped.

**The template row** (id `10`), via `PhysicalExamTemplateSeeder`
(`database/seeders/PhysicalExamTemplateSeeder.php:156-168`): `type = system`, `level = case`,
`is_active = true`, `is_default = true`, `user_id = null`. Confirmed live in the DB with the same
values.

**Two `grid` fields**, `option_json` confirmed directly from the DB (matches the seeder source):
- `range_of_motion` (order 1): rows = 7 joints (neck, shoulder, elbow, wrist, hip, knee, ankle) ×
  columns (left, right), input `{type: number, min: 0, max: 360, suffix: "°"}`.
- `muscle_strength` (order 2): rows = 7 muscles (deltoid, bicep, tricep, hamstring, quadricep,
  gastroc, abd) × columns (left, right), input `{type: number, min: 0, max: 5, suffix: "/5"}`.

Row/column keys and bounds are a JSON re-encoding of the old hardcoded `InjuryPhysicalAssessment`
field set (confirmed against the prior `task-physical-exam-to-templates-recon.md`). Grid answers
persist as a single JSON-encoded, encrypted string in `form_answers.value`
(`FormEntryService::decodeGridValue()`/`normalizeGridConfig()`/`validateGridValue()`, lines 352,
472, 503).

**Rendering path** — `resources/views/filament/physio/templates/partials/template-field-render.blade.php`,
`@case(TemplateFieldType::Grid)` at lines 195-241. This is a **generic, shared partial** used for
every field type in both fill and read-only/preview modes — not a ROM/Strength-specific view.

**`physical-examination-card.blade.php` no longer exists** — deleted in `e11b5260` along with its
CSS (`public/css/filament/Physio/Patient/physical-examination-card.css`). The grid rendering
**diverged**, it did not reuse that markup: the old card used bespoke `.pex-*` classes, a tabbed
ROM/Strength UI, and separate `romData`/`strengthData` Livewire properties. The new grid case uses
the same generic `tpl-fillout-*` naming convention as every other field type in that partial
(`tpl-fillout-grid-wrap`, `tpl-fillout-grid-table`, `tpl-fillout-grid-input`), styled in
`public/css/filament/Physio/Patient/template-fillout.css:515-590`. No tabs — both grid fields
render as two sequential generic grids.

**Divergence from the original Phase 2 prompt's assumption:** the original prompt apparently
expected the grid renderer to reuse `physical-examination-card.blade.php`'s markup/CSS. That file
is gone; the actual implementation is a fresh, generic, non-ROM-specific partial. This doesn't
block a migration, but a rebuilt hardcoded ROM/Strength UI has no existing markup to lift from —
it would be new UI work, same as the pain-map's SVG editor was.

## 2. Real data footprint — is this disposable or not

**Verdict: still safe to drop.** Full detail below.

- `templates`: `ROM & Strength Assessment` (id 10), `Pain Assessment` (id 11),
  `Inspection & Palpation` (id 12) — all three seeded system templates, `is_active = true`.
- `form_entries` grouped by `template_id` (all rows, not just filled):

  | template_id | name | total | filled |
  |---|---|---|---|
  | 10 | ROM & Strength Assessment | 1 | 1 |
  | 11 | Pain Assessment | 0 | 0 |
  | 12 | Inspection & Palpation | 0 | 0 |
  | 8 | Physical Assessment (custom, unrelated — see below) | 2 | 2 |
  | NULL | (no template — unrelated) | 5 | 4 |

  **Pain Assessment and Inspection & Palpation have zero form_entries — never filled by anyone,
  ever, in this database.** ROM & Strength has exactly one.

- The single ROM & Strength `form_entries` row (id 8): `patient_user_id = 5`, `therapist_id = 4`,
  `injury_id = 2` ("Lower Back Rehabilitation", status `active`), `filled_at = 2026-07-30 17:07:45`
  (the day before this recon; "today" per session context is 2026-07-31).
- Patient user 5 = `patient1@example.com`, therapist user 4 = `physio@example.com` — both created
  `2026-07-25 12:36:59`/`:37:00`, i.e. seeded baseline accounts, not organically registered users.
- **Every other `form_entries` row in the entire table that has a real target — the 5 NULL-template
  rows and the 2 rows under the unrelated custom "Physical Assessment" template (id 8, `type =
  custom`, created by user 4, nothing to do with the removed `InjuryPhysicalAssessment` model) —
  belongs to this exact same patient/therapist/case triple** (`patient_user_id=5`,
  `therapist_id=4`, `injury_id=2`). There is no `form_entries` activity anywhere else in the
  database. This is one person's (evidently Najdi's) manual QA pass on one seeded demo case, not
  accumulated real usage.
- Broader DB scan for context: 64 users total, 39 patients, 17 therapist profiles, 23 injuries
  (cases). Every user email sampled is `@example.com`/`.org`/`.net` — the baseline QA accounts
  (`admin@example.com`, `physio@example.com`, `patient1-3@example.com`), a block of
  `demo-analytics-N@example.com` synthetic seed accounts (bulk-generated for analytics dashboards,
  dated back to 2026-01-01), and Faker-style names (`soledad.wisozk@example.org`,
  `kub.fredy@example.net`) — i.e. **there is no real production data in this database at all**,
  for anything, not just ROM/Strength.
- This confirms and does not change the earlier "safe to drop, no migration needed" decision. No
  real usage has accumulated since that decision was made.

## 3. Consumers currently reading ROM/Strength via the template path

All four non-case-detail consumers route through one class,
`app/Domains/Templates/Support/PhysicalExamSystemTemplates.php` (holds `ROM_STRENGTH_NAME`,
`PAIN_ASSESSMENT_NAME`, `INSPECTION_PALPATION_NAME` constants, plus `names()`, `isCompleted()`,
`summarize()`) — this is the single rewiring surface for a migration, not four separate call
sites to hunt down independently.

- **`ExportCaseReportAction` / `resources/views/exports/case-report.blade.php`** — line 33 calls
  `PhysicalExamSystemTemplates::summarize($case->formEntries)`; lines 279-311 render only a
  boolean: `ROM & strength recorded` vs `—`. **No grid detail (joint/muscle values) is rendered.**
- **`GenerateTherapistExportAction` → `RenderTherapistExportCaseReportAction` /
  `resources/views/exports/therapist-export-case-report.blade.php`** — also computes `$physical`
  (line 30) but **the table's columns (lines 238-262) omit ROM/Strength entirely** — Pain,
  Inspection, Palpation, Medications, and Functional limits are shown; ROM & Strength is not,
  even as the boolean flag. This is a pre-existing gap in the current template-based
  implementation, not something the migration introduces — worth fixing either way, and easiest to
  fix as part of the rewiring rather than separately.
- **`ExportPatientRecordAction` / `resources/views/exports/patient-record.blade.php`** — line 460
  computes `$physical` per case, lines 562-600 render the same boolean-only line. Separately,
  lines 688-732 render a **generic, template-agnostic** "Clinical notes & assessment forms"
  section that dumps every `FormEntry`/answer via `FormEntryService::displayValue()` regardless of
  template — this is the *only* place the actual ROM/Strength grid values could currently surface
  in any export, and only generically (labeled by template name, not specially formatted).
- **`cases-list-section.blade.php`** (line 87-93) — the "Assessment" column calls
  `PhysicalExamSystemTemplates::isCompleted($case->formEntries)`, which is **an OR across all
  three system templates**, not ROM/Strength-specific. Same generic call is reused on the case
  detail page itself (`cases/detail.blade.php:122`, `$caseHasAssessment` — out of scope per this
  task, but shares identical logic).
- **Full-repo grep** for any other reference (`PhysicalExamSystemTemplates`, `ROM_STRENGTH`,
  `rom_strength`, `ROM &`) turns up exactly 9 files, all already covered above or immaterial:
  the support class itself, `FormEntryService.php` (closed-case guard, item 4 below), the
  historical `drop_injury_physical_assessments_table` migration (dead reference, no active code
  path), the seeder, the three export views, and the two case-list/case-detail views. No
  dashboards, PDFs, mail templates, or other seeders reference it. (Checked and ruled out
  specifically: `mail/patient-case-report*.blade.php`, `exports/patient-case-report.blade.php`.)

**Rewiring implication for Phase 2:** a migration needs to replace
`PhysicalExamSystemTemplates::summarize()`/`isCompleted()` call sites in exactly these 4 files
(`case-report.blade.php`, `therapist-export-case-report.blade.php`, `patient-record.blade.php`,
`cases-list-section.blade.php`), decide whether `isCompleted()`'s three-way OR needs to split once
ROM & Strength has its own dedicated completion state (Pain Assessment and Inspection & Palpation
are untouched and still template-based), and decide whether the generic form-entries dump in
`patient-record.blade.php` should keep including ROM & Strength once it's no longer a
`Template`/`FormEntry` row (it won't be, once dropped — so that dump will simply stop mentioning
it, which is correct).

## 4. Ownership/closed-case guard parity check

**Resolved — the guard is applied.** `FormEntryService::saveAnswer()`
(`app/Domains/Templates/Services/FormEntryService.php:156-224`), inside the `injury_id !== null`
branch (170-185):
```php
$templateName = $entry->template?->name;

if (
    $templateName !== null
    && in_array($templateName, PhysicalExamSystemTemplates::names(), true)
    && CaseMutationGuard::isClosed($injury)
) {
    throw FormEntryAnswerCannotBeSavedException::closedCase();
}
```
`PhysicalExamSystemTemplates::names()` returns all three constants including
`ROM_STRENGTH_NAME` — so ROM & Strength submissions **are** gated by the closed-case guard today.
This was an open question in the original Phase 2 prompt; it is now resolved: not a gap.

**Test coverage gap found, though:** `tests/Feature/Domains/ClosedCaseMutationGuardTest.php`'s
only closed-case + form-entry-answer test builds the template as
`PhysicalExamSystemTemplates::INSPECTION_PALPATION_NAME` with a `textarea` field — never ROM &
Strength, never a `grid` field. No test in the repo exercises the closed-case guard against the
`grid` value path (`validateGridValue()`) specifically. The guard logic itself looks correctly
wired by inspection, but this exact combination is untested. Worth adding coverage for
regardless of which direction the migration goes, but especially relevant since Phase 2 will
delete this code path — any replacement needs equivalent coverage from day one (the pain-map
work added exactly this kind of test to `ClosedCaseMutationGuardTest.php` for its own guard).

## 5. Precedent to copy (pain body map)

Confirmed as the literal template — file-for-file mapping for a ROM/Strength equivalent (schema
adjusted to joint/muscle × left/right values instead of x/y points):

| Pain map (built) | ROM/Strength equivalent (to build) |
|---|---|
| `Models/PainPoint.php` | `Models/RomStrengthEntry.php` (or similar — schema TBD in Phase 2) |
| `DTO/SavePainMapData.php` | `DTO/SaveRomStrengthData.php` |
| `Exceptions/PainMapCannotBeSavedException.php` (static factories: `notOwned()`, `closedCase()`, `invalidPoint()`, `tooManyPoints()`) | `Exceptions/RomStrengthCannotBeSavedException.php`, same static-factory shape |
| `Interface/Repositories/IPainPointRepository.php` + `Repositories/PainPointRepository.php` (`replaceForInjury()`, transactional delete+insert) | Same replace-all shape, keyed by injury |
| `Interface/Services/IPainMapService.php` + `Services/PainMapService.php` | Same shape |
| `Actions/SavePainMapAction.php` (owns audit logging via `IAuditLogService`, service stays audit-free) | Same shape |
| `Providers/InjuryServiceProvider.php` bindings | Same provider, two more bindings |

**The ownership-guard fix is confirmed as the pattern to use, not `IInjuryService::findForPatient()`.**
This was proven necessary during pain-map implementation, not assumed: `InjuryService::findForPatient()`
resolves ownership internally against `auth()->id()` rather than its own arguments, which silently
breaks any service that calls it with an explicit `therapistUserId`/`patientUserId` outside a
request context matching the current auth session (surfaced by two failing unit tests). The fix —
query `Injury::query()->find($injuryId)` directly and compare `therapist_id`/`user_id` explicitly
— is also what the *live* `FormEntryService` convention already does (see item 4's snippet), so
this is doubly confirmed as the correct pattern, not a one-off pain-map workaround.

---

## Summary verdict

- **Clean migration, safe to drop.** One filled ROM & Strength entry exists, on one seeded demo
  case, alongside every other piece of `form_entries` test activity in the database, all under the
  same single patient/therapist pair. No data-preservation step is needed.
- **Pain Assessment and Inspection & Palpation are unaffected and correctly out of scope** — both
  have zero real usage anyway, but more importantly nothing in this recon suggests touching them;
  they stay as templates.
- **Grid rendering already diverged from the original Phase 2 assumption** (no
  `physical-examination-card.blade.php` to reuse — it's gone). A rebuilt UI is new work, not a
  markup port.
- **Closed-case guard parity is already correct today** — resolves the open question from the
  original prompt. The only actual gap is test coverage for the grid+closed-case combination,
  which will become moot once the grid path is deleted, but the replacement needs its own
  equivalent coverage.
- **One pre-existing, unrelated bug surfaced incidentally:** the therapist bulk export
  (`therapist-export-case-report.blade.php`) never rendered ROM & Strength at all (not even the
  boolean flag) — a gap in the current implementation, worth fixing as part of the Phase 2
  rewiring rather than filing separately.
- Recon does not proceed to implementation. Awaiting explicit approval for Phase 2.
