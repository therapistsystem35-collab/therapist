# Templates Unification — Phase 1 Recon

Date: 2026-07-29
Scope: read-only recon of the current Templates (Clinical Forms) feature vs. the target unified flow described in the task brief. No code was changed. This is the only file created/modified by this recon.

---

## 1. Current Templates domain shape

### What exists today

**Schema — pulled directly from migrations (no later ALTER migrations exist for any of these four tables; each table's shape below is exactly as originally created):**

`templates` (`database/migrations/2026_04_29_000011_create_templates_table.php`):
- `id` bigint PK
- `user_id` FK → `users.id`, nullable, `nullOnDelete()`
- `name` string
- `desc` text, nullable
- `is_default` boolean, default `false`
- `type` enum(`system`,`custom`), default `custom`
- `level` enum(`patient`,`case`,`session`), default `case`
- `timestamps`
- index: `(user_id, is_default)`
- No `is_active`, `deactivated_at`, `archived_at`, or any soft-delete column of any kind.

`template_fields` (`.../2026_04_29_000012_create_template_fields_table.php`):
- `id` bigint PK
- `template_id` FK → `templates.id`, **`cascadeOnDelete()`**
- `label` string
- `field_key` string
- `type` string (free-form string, not DB-enum-constrained)
- `required` boolean, default `false`
- `option_json` json, nullable
- `order_indx` unsigned int, default `0`
- `timestamps`
- unique: `(template_id, field_key)`
- index: `(template_id, order_indx)`
- No `archived_at`/`is_archived` column.

`form_entries` (`.../2026_04_29_000031_create_form_entries_table.php`):
- `id` bigint PK
- `template_id` FK → `templates.id`, nullable, `nullOnDelete()`
- `patient_user_id` FK → `users.id`, nullable, `nullOnDelete()`
- `injury_id` FK → `injuries.id`, nullable, **`cascadeOnDelete()`**
- `session_id` FK → `workout_sessions.id`, nullable, `nullOnDelete()`
- `therapist_id` FK → `users.id`, nullable, `nullOnDelete()`
- `filled_at` timestamp, nullable
- `timestamps`
- **unique constraint: `injury_id` alone** (not a composite key with `template_id`). No unique constraint on `session_id` at all.

`form_answers` (`.../2026_04_29_000032_create_form_answers_table.php`):
- `id` bigint PK
- `form_entry_id` FK → `form_entries.id`, **`cascadeOnDelete()`**
- `template_field_id` FK → `template_fields.id`, **`cascadeOnDelete()`**
- `value` longText, nullable
- `timestamps`
- unique: `(form_entry_id, template_field_id)`

**Models** — `app/Domains/Templates/Models/{Template,TemplateField,FormEntry,FormAnswer}.php`:
- `Template`: `belongsTo(User)`, `hasMany(TemplateField)` as `fields()`, `hasMany(FormEntry)` as `formEntries()`, and **`hasMany(Injury)` as `injuries()`** (see below). Casts `type`/`level` to their enums.
- `TemplateField`: `belongsTo(Template)`, `hasMany(FormAnswer)` as `answers()`.
- `FormEntry`: `belongsTo(Template)`, `belongsTo(User)` as `patient()`, `belongsTo(Injury)` as `injury()`, `belongsTo(WorkoutSession, 'session_id')` as `session()`, `belongsTo(User)` as `therapist()`, `hasMany(FormAnswer)` as `answers()`.
- `FormAnswer`: `belongsTo(FormEntry)`, `belongsTo(TemplateField)`. **`value` is cast `'encrypted'`** (Laravel encrypted cast) — noted for completeness, not asked for but relevant to any future migration/backfill work.

**Link between templates and Case/Session — two separate, independent mechanisms exist, not one polymorphic pair:**

1. `injuries.template_id` — a **direct, single, nullable FK from `injuries` (Case) straight to `templates`**, defined in `database/migrations/2026_04_29_000013_create_injuries_table.php` line 17 (`$table->foreignId('template_id')->nullable()->constrained('templates')->nullOnDelete();`), with index `(template_id, status)`. On the model side, `Injury::template()` (`app/Domains/Injuries/Models/Injury.php` line 76-79) is a `belongsTo(Template)`, and `Template::injuries()` (line 48-51) is the inverse `hasMany`. This means **one Injury can reference at most one Template, ever**, via this column — there is no join/pivot table here, just a single FK column on the Injury row itself.
2. `form_entries.injury_id` / `form_entries.session_id` — two **separate nullable FK columns on the same table** (not a `*_type`/`*_id` polymorphic pair). A `FormEntry` can point at an Injury OR a WorkoutSession OR neither (patient-level) via these two independent columns.

There is **no `is_recurring` column, no `assigned_at` column, and no polymorphic `assignable_type`/`assignable_id` pair** anywhere in this domain. Nothing like that exists today.

### Gap vs. target flow

- **Target says**: "Templates are assigned to either a Case or a Session — polymorphic, not case-only." **Reality**: there are two disconnected linkage mechanisms (`injuries.template_id` single-FK, and `form_entries.injury_id`/`session_id` dual nullable FKs), neither of which is a true polymorphic `*_type`/`*_id` pair. The `injuries.template_id` column in particular is case-only by construction (no equivalent column exists on `workout_sessions`).
- **Target says**: "One template can be assigned many times across different cases/sessions (reuse gives trend history)." **Reality — this is the single biggest schema conflict found**: `form_entries` has a **unique constraint on `injury_id` alone**. This means a given Injury (Case) can have **at most one `FormEntry` row, ever, period** — regardless of which template, and regardless of how many times you'd want to re-fill the same or different templates against that case. There is no unique constraint on `session_id`, so sessions don't have this restriction, but the asymmetry itself is worth flagging: cases are hard-capped at one form entry total; sessions are unrestricted. Achieving "repeated pain check-ins on a case" under the current schema is not possible without a migration to change this constraint to something like a composite/non-unique key.
- **Target says nothing about `injuries.template_id`**, but it exists today and is a completely separate, undocumented linkage that would need to be reconciled with (or deprecated in favor of) the `form_entries`-based model. Nothing in the DDD layer (service/repository) currently writes to `injuries.template_id` from any code path I found — it's a schema column with a model relationship but I found no `CreateCaseAction`/`UpdateCaseAction` code path that ever sets it (confirmed by reading `tests/Unit/Domains/Injuries/Actions/CreateCaseActionTest.php` and `CreateCaseAction`-related DTOs, neither of which reference `template_id`). It appears to be vestigial/unused in practice today, but it is live schema and a live Eloquent relationship.
- No `is_active`/deactivation column exists on `templates` at all — the entire "deactivate instead of delete" mechanism described in the target flow has zero schema support today (see Section 4).
- No `archived_at`/`is_archived` column exists on `template_fields` — the "archive a field instead of hard-deleting it" mechanism also has zero schema support today (see Section 4).

---

## 2. Admin side (Templates page)

### What exists today

- File: `app/Filament/Admin/Pages/Templates.php` (Livewire/Filament page, slug `templates`, route `admin-dashboard/templates`).
- Confirmed by reading the full class: `createTemplate()` (line 192) and `updateTemplate()` (line 245) only ever call `CreateAdminTemplateAction`/`UpdateAdminTemplateAction`, which call through to `TemplateService::createAdminTemplate()`/`updateAdminTemplate()` (`app/Domains/Templates/Services/TemplateService.php` lines 47-71). Both only ever write to the `templates` table (`user_id`, `name`, `desc`, `type`, `level`, `is_default`). **No `TemplateField` row is ever created or touched from the Admin page** — confirmed by reading `TemplateRepository::createTemplate()`/`updateTemplate()` (`app/Domains/Templates/Repositories/TemplateRepository.php` lines 62-72), which never call `createField()`.
- Confirmed the same by reading the actual Blade partials: `resources/views/filament/admin/pages/partials/create-template-modal.blade.php` and `edit-template-modal.blade.php` contain only name/description/type/level/owner/is_default inputs — the `tm-field` CSS class name in those files is just a form-layout wrapper class, not a field-type builder. There is **no field-creation UI of any kind** on the Admin Templates page — it is genuinely 100% metadata-only CRUD, exactly as assumed in the brief.
- "Visible to all therapists" is enforced today via the `type` enum column, not a dedicated scope/policy class: `TemplateRepository::getSystemTemplates(string $level)` (line 15-22) queries `where('type', 'system')->where('level', $level)` with **no `user_id` filter at all** — so any template with `type = system` is returned to every therapist regardless of who is recorded in its `user_id` column. Custom (therapist-owned) templates are always created with `type = 'custom'` (hardcoded in `TemplateService::createCustomTemplate()` line 79) and are always filtered by `user_id` in `getCustomTemplates()` (line 24-32). So "admin templates visible to all" = `type === 'system'`, enforced only inside this one repository method's query — there's no `TemplatePolicy::viewAny`-style scope for this specific "system template" visibility rule, and no query scope defined on the `Template` model itself.
- `TemplatePolicy` (`app/Domains/Templates/Policies/TemplatePolicy.php`) exists and gates `viewAny`/`view`/`create`/`update`/`delete` to `$user->isAdmin()` only — i.e., it governs **Admin's own CRUD authorization**, not the therapist-side "which templates can I see" visibility rule described above (that's handled purely by the repository query, not the policy).
- Note: the Admin page lets an admin attribute a template's `user_id` to a *specific* therapist while independently choosing `type` (system or custom) — these two concepts (ownership `user_id` vs. `type` enum) are not coupled to each other in validation or in the service layer. An admin could create a `type=system` template attributed to one therapist's `user_id`, and it would still show up for every therapist via `getSystemTemplates()` because that query ignores `user_id`.

### Gap vs. target flow

- Confirmed exactly as suspected in the brief: Admin cannot build fields at all today. The unified builder ("one template builder used by both Admin and Therapist... same field types") does not exist — Admin's page and the Therapist's page (`PatientTemplates.php`, Section 3) are two entirely separate, non-shared Livewire implementations with different form shapes, different field-type option lists (Admin has none at all), and no shared component.
- "Visible to all therapists" today is implicit in the `type='system'` query filter, not an explicit, intentional visibility rule tied to `is_default` or ownership — the target's "Admin templates visible to all therapists" concept would need to be formalized (today it's an accidental byproduct of an enum filter that ignores `user_id`).

---

## 3. Therapist side (patient-templates builder)

### What exists today

- Route/page: `app/Filament/Physio/Patients/Pages/PatientTemplates.php`, slug `patient-templates`, view `filament.physio.patients.patient-templates` (`resources/views/filament/physio/patients/patient-templates.blade.php`). This lives under the `Patients/Pages` namespace and the route slug is `patient-templates`, but **this is a naming artifact only — there is no patient scoping in the actual data model or query**.
- Confirmed by reading the full class and view: `mount()` calls `loadMyTemplates()`, which calls `ITemplateService::getAllCustomTemplates((int) auth()->id())` (line 68-69) — scoped **only by the logged-in therapist's `user_id`**, with zero reference anywhere in this file to any specific patient ID. `TemplateRepository::getAllCustomTemplates()` (line 34-43) confirms: `where('type', 'custom')->where('user_id', $therapistId)` — again, no `patient_id` filter, and there is **no `patient_id` column on the `templates` table** at all (see Section 1 schema). **This page is, in fact, already a reusable per-therapist template library, not a per-patient one** — contrary to what the brief assumed needed verifying. This is a genuinely reusable-library data model already, which is closer to the target than expected. (The page is simply *reached* via a patient's URL context in the sidebar/nav, but its list, create, view, and delete operations are all scoped to `therapist_user_id`, never to a specific patient.)
- Field types wired end-to-end in this builder: confirmed in `saveTemplate()` validation (line 133: `Rule::in` equivalent inline `'in:text,number,textarea,select,boolean,date'`) and in the create-modal Blade `<select>` (lines 166-172 of the blade file) — exactly **six** types are wired through builder UI → `TemplateService::createCustomTemplate()` → `TemplateField` rows: `text`, `number`, `textarea`, `select`, `boolean`, `date`. The "View Fields" modal (same blade, lines 262-281) renders these back out.
- **None of the target's eight field types are fully named/matched**: target wants short text, paragraph, number, date, single-select, multi-select, scale, section header/divider. Today's six are a different, overlapping-but-not-identical set (`textarea`≈paragraph, `select`≈single-select, `boolean` has no direct target equivalent, and there is **no multi-select, no scale, and no section header/divider type anywhere in real (non-dummy) code**).
- No active/inactive toggle exists on `Template` at all (confirmed again here — same finding as Section 1/4). There is nothing to toggle; delete is the only lifecycle action offered in this UI (`confirmDeleteTemplate()`/`deleteTemplate()`, lines 191-224).

### Gap vs. target flow

- The brief's framing that this page "matters because the target flow needs templates reusable across many patients/cases, not recreated per patient" turned out to already be satisfied by the current data model — there is no `patient_id` FK on `templates`, and the list/create/delete flow is therapist-scoped, not patient-scoped. This is worth flagging explicitly as a place where the current reality is *better* than assumed, not worse.
- Field type coverage is a real gap: 6 of ~8 target types exist, with no multi-select, no scale, no section header/divider, and `boolean` exists in the current model with no equivalent in the target list.
- No deactivation concept exists in this UI (only hard delete, discussed further in Section 4).

---

## 4. Delete/deactivate guard

### What exists today

- **Template hard-delete — confirmed no guard against existing answers.** `TemplateService::deleteCustomTemplate()` (`app/Domains/Templates/Services/TemplateService.php` lines 99-106) only checks `if ($template->type !== TemplateType::Custom) { throw new Exception('Cannot delete system templates.'); }` — **that is the entire guard**. It does not check `FormEntry`/`FormAnswer` existence at all. `TemplateRepository::deleteTemplate()` (line 79-82) then calls `$template->delete()` directly — a real hard delete, no soft-delete trait on the model.
- **What actually happens today if you delete a Template with existing FormAnswer rows** (traced via the FK `onDelete` behavior in the migrations, Section 1):
  1. `templates` row is hard-deleted.
  2. `template_fields.template_id` has `cascadeOnDelete()` → **every `TemplateField` row for that template is hard-deleted too**.
  3. `form_answers.template_field_id` has `cascadeOnDelete()` → because step 2 deleted the `TemplateField` rows, **every `FormAnswer` row referencing those fields is also hard-deleted**, cascading transitively.
  4. `form_entries.template_id` has `nullOnDelete()` → the `FormEntry` row itself is **not** deleted; its `template_id` is just set to `NULL`.
  - Net effect: the `FormEntry` survives as an orphaned row (now with `template_id = NULL` and zero `FormAnswer` children), while **all of the actual filled-in clinical data for it is silently, irrecoverably hard-deleted** via cascading FKs. There is no exception thrown, no soft-delete, no warning — this happens silently today for a custom template with any amount of filled history.
- **Confirmed at the test level**: `tests/Unit/Domains/Templates/Actions/DeleteCustomTemplateActionTest.php` — the passing test `'it removes a custom template from the database'` (lines 10-24) creates a bare `Template` with **no fields and no answers** and asserts it is fully gone from the `templates` table afterward. No test in this file (or anywhere else I found) creates a template *with* answered `FormAnswer` rows and then asserts deletion is blocked — there is no such guard to test.
- **Field archive vs. delete**: no such distinction exists in code today. There is no `archived_at`/`is_archived` column on `template_fields` (Section 1), no separate "archive field" action anywhere in `app/Domains/Templates`, and no soft-delete trait on `TemplateField`. "Archive a field" is purely a target-flow concept with zero code today.

### Gap vs. target flow

- This is the most consequential gap found in the whole recon: the target's hard non-negotiable rule ("A Template can NEVER be hard-deleted once it has at least one filled entry anywhere") is **currently violated by design** — the only existing guard blocks deleting `type=system` templates, and says nothing about answered data. A therapist can today hard-delete a custom template that has been filled in dozens of times, silently destroying all of that history via FK cascade, with the app reporting success.
- The existing passing test (`'it removes a custom template from the database'`) encodes the *opposite* of the target behavior and would need a new counterpart test (e.g., "does not delete a template with existing filled entries") under the target flow — this is a real pre-existing test that documents current (undesired, per the target) behavior; I am not asserting it's a "failure," it passes today exactly as written and exercises no answered-data scenario.
- Field archiving has zero groundwork in schema or code — this would be new column(s) + new action + new UI state, not a refinement of something partially built.

---

## 5. Fill/autosave behavior

### What exists today

- The only Livewire page found that constructs a "fill a template" flow is `app/Filament/Physio/Patients/Pages/PatientAssessments.php` (slug `patients/assessments`, view `filament.physio.patients.folders.assessments`). It has `openTemplatePicker()`, `selectTemplate()`, and `submitAssessment()` methods, backed by `CreateFormEntryAction` → `FormEntryService::createEntry()` → `FormEntryRepository::createWithAnswers()` (`app/Domains/Templates/Repositories/FormEntryRepository.php` lines 52-67), which wraps `FormEntry::create()` + a loop of `FormAnswer::create()` calls in a single DB transaction.
- **Save mechanism**: `submitAssessment()` (lines 199-219) is an explicit, one-shot Livewire method invoked on a button click — **not** `wire:model.live` autosave-on-change. It creates the `FormEntry` and all its `FormAnswer` rows together, exactly once, inside `createWithAnswers()`.
- **Critically: I read the actual rendered Blade view for this page** — `resources/views/filament/physio/patients/folders/assessments.blade.php` (24 lines total) — and **it contains none of the template-picker/fill-form/view-entry markup that the PHP class implements**. The view is a static placeholder card ("No clinical notes yet. Add a note to record important observations about this patient.") with no `wire:click`, no `$showTemplatePickerModal`/`$showFillFormModal` conditional blocks, nothing. **The entire template-picker → fill-form → submit flow implemented in `PatientAssessments.php` is currently unreachable from the UI** — it is backend logic with no corresponding front-end. This is the single most surprising finding in this recon and materially changes the scope: there is currently no live, user-facing "fill out a template" screen anywhere in the app.
- **No update/edit path exists for an already-created `FormEntry` or its `FormAnswer` rows anywhere in the codebase.** Confirmed by reading both interfaces end to end: `IFormEntryRepository` (`app/Domains/Templates/Interface/Repositories/IFormEntryRepository.php`) declares only `listForPatient`, `listForCase`, `listForSession`, `findWithAnswers`, `createWithAnswers` — no `update*` method. `IFormEntryService` mirrors this exactly. `FormEntryRepository`'s only write method is `createWithAnswers()`. `PatientAssessments::viewEntry()` (lines 138-150) only ever calls `findWithAnswers()` for **read-only display** in a modal (`$this->viewingEntry`) — there is no corresponding "edit this entry" method anywhere.
- **Bug/gap found in the same file, worth flagging separately**: `openTemplatePicker(string $level = 'patient')` (lines 157-167) accepts a `$level` param and filters available templates by level (patient/case/session), and the page loads `patientLevelEntries`/`caseLevelEntries`/`sessionLevelEntries` separately for display (lines 112-136) — implying case- and session-scoped fill-ins are intended. But `submitAssessment()` (lines 199-219) **always hardcodes `injuryId: null, sessionId: null`** regardless of `$this->fillLevel` — so even if this page's view were wired up, there is currently no code path that could ever produce a `FormEntry` linked to a real Injury or WorkoutSession through this flow. Only patient-level entries can actually be created here.

### Gap vs. target flow

- Target: "a single autosaving, editable record (no snapshot/versioning of the entry itself)." Reality: not autosaving (explicit one-time submit), and **not editable after creation at all** — there is no update code path, so a `FormEntry` is de facto write-once/read-only today, not because of an enforced guard, but because no edit capability was ever built. There is no PRD claim I found asserting "read-only after saving" as an intentional guard (no policy, no disabled-state check) — it's simply absent functionality, not an enforced design decision.
- Given the view file is a static placeholder with none of the fill-form markup, the entire "fill screen" is non-functional today from a user's perspective — this is a bigger gap than "needs autosave added," it needs the UI built from scratch to expose logic that already exists in the Livewire class.
- The case/session-level fill path is doubly gapped: not just unbuilt in the UI, but actively hardcoded to `null` in the one write method that exists, even though the read-side (list-for-case/list-for-session) is fully built and tested (Section 7).

---

## 6. Case and Session model surface

### What exists today

- `Injury` (`app/Domains/Injuries/Models/Injury.php`) relationship methods (full list): `patient()`, `user()`, `therapist()`, **`template()`** (`belongsTo(Template)`, line 76-79), **`formEntries()`** (`hasMany(FormEntry)`, line 81-84), `workoutSessions()`, `documents()`, `physicalAssessments()`, `lifestyles()`, `psychologicalRecords()`. So `Injury` **does** reference Templates/FormEntry directly today, via both the vestigial `template_id` single-FK (Section 1) and the `formEntries()` relation.
- `WorkoutSession` (`app/Domains/Sessions/Models/WorkoutSession.php`) relationship methods (full list): `injury()`, `therapist()`, `documents()`, `sessionExercises()`, `exercises()`. **`WorkoutSession` has zero relationship methods referencing `Template` or `FormEntry`** — confirmed by reading the entire file (84 lines) — despite `form_entries.session_id` existing as a live FK column pointing at `workout_sessions`. The relationship exists only from the `FormEntry` side (`FormEntry::session()`), not from `WorkoutSession` back to its entries.
- UI real estate: I searched `PatientCaseDetail.php` (Case Detail) and `PatientSessionDetail.php` (Session Detail, 827 lines) for any template/assessment reference. `PatientCaseDetail.php` has exactly one hit, `'physicalAssessments'` (line 213) — that is the unrelated `InjuryPhysicalAssessment` model/domain, not Templates. `PatientSessionDetail.php` has **zero** hits for Template/Assessment/FormEntry of any kind across its full method list (25+ public methods covering session edit, payments, exercises, delete). I found **no placeholder panels, no commented-out sections, no empty tabs, and no unused routes** referencing templates on either detail page.

### Gap vs. target flow

- `WorkoutSession` model is missing a `formEntries()` relation entirely — a small, mechanical gap (the FK already exists), but currently absent.
- **I could not find any UI real estate on Case Detail or Session Detail that looks intended for template assignment** — this is stated plainly rather than guessed at, per the instructions: I looked and found nothing, not even a vestigial placeholder. The only template-related patient-facing surface at all is the disconnected `PatientAssessments.php`/blade pair described in Section 5, which lives under a separate "Clinical Notes" page reached from the patient's folder navigation, not from within a specific Case or Session's own detail view.
- This means assigning a template to a specific Case or Session, from within that Case's or Session's own detail screen, is not a "partially wired, needs finishing" gap — it is fully unbuilt, with no existing scaffold to build on top of.

---

## 7. Test coverage

### What exists today

Docker environment was already up (`docker compose ps` showed `app`, `postgres`, `nginx`, `queue`, `redis`, `scheduler` all healthy/running) — no container start was needed.

**Templates/Injuries/Sessions-relevant test run** (ran the exact files/directories below via `docker compose exec -T app php artisan test --env=testing <paths>`):
- `tests/Feature/Filament/Admin/TemplatesPageTest.php`
- `tests/Feature/Filament/Physio/TemplatesListPageTest.php`
- `tests/Unit/Domains/Templates/` (all: Actions/CreateCustomTemplateActionTest, Actions/CreateFormEntryActionTest, Actions/DeleteCustomTemplateActionTest, DTO/CreateCustomTemplateDataTest, DTO/CreateFormEntryDataTest, Encryption/FormAnswerEncryptionTest, Repositories/FormEntryRepositoryTest, Repositories/TemplateRepositoryTest)
- `tests/Unit/Domains/Injuries/` (all: Actions/{CloseCaseAction,CreateCaseAction,DeleteCaseAction,DeleteInjuryDocumentAction,UpdateCaseAction,UploadInjuryDocumentAction}Test, DTO/{CreateCaseData,UpdateCaseData}Test, Encryption/{Injury,InjuryPhysicalAssessment}EncryptionTest, PhysicalAssessmentTest, Repositories/{InjuryDocumentRepository,InjuryRepository}Test)
- `tests/Unit/Domains/Sessions/` (all: Actions/{AddExerciseToSessionAction,CreateSessionAction,DeleteSessionAction,RemoveExerciseFromSessionAction,UpdateExerciseInSessionAction,UpdateSessionAction}Test, DTO/CreateSessionDataTest, Encryption/WorkoutSessionEncryptionTest, Repositories/{SessionExerciseRepository,SessionRepository}Test)
- `tests/Feature/Domains/ClosedCaseMutationGuardTest.php`

Result: **104 passed, 0 failed, 0 skipped** (293 assertions, 8.06s).

**Full unfiltered suite** (`docker compose exec -T app php artisan test --env=testing`, no path/filter args, provided for context only per the instructions): **2589 passed, 0 failed, 3 skipped** (14511 assertions, 322.12s).

Note on an apparent failure that turned out not to reproduce: an earlier, separate run using a broad `--filter="Template|FormEntry|FormAnswer|Injury|Injuries|Session|Case"` (which is NOT the 104-test number reported above — that filter also swept in unrelated tests whose names merely contain the word "Case", e.g. `CspAndAssetUrlFixesTest`) showed one failure: `tests/Feature/Security/CspAndAssetUrlFixesTest.php`, test `it uses json payload nodes instead of executable inline scripts on admin templates page`, error `Property [$injury] not found on component: [app.filament.patient.pages.case-detail]`. That test is in `tests/Feature/Security/`, outside the Templates/Injuries/Sessions scope of this recon, so I did not investigate it further at first. However, the full unfiltered suite run above (2589 passed, 0 failed) **includes this same test and it passed** — so whatever caused the failure under the broad `--filter` flag did not reproduce when the suite runs normally. Per the hard rules, I am not asserting this was ever a genuine "pre-existing failure": the full-suite run is direct evidence it isn't one under normal execution, and I have not bisected the `--filter`-specific circumstance since it falls outside this recon's requested scope and does not appear to affect real test results.

**Tests whose assertions would need to change under the target flow:**
- `tests/Unit/Domains/Templates/Actions/DeleteCustomTemplateActionTest.php`, test `it removes a custom template from the database` (lines 10-24): asserts `DB::table('templates')->where('id', $template->id)->exists()` is `false` after calling `DeleteCustomTemplateAction` on a bare custom template. This encodes today's hard-delete-always-succeeds-for-custom-templates behavior. It does not use a template with answers, so it doesn't directly contradict the target rule as written, but a **new** test enforcing "cannot hard-delete a template with filled entries" does not exist today and this test's premise (no answer-guard at all) would sit alongside it awkwardly once such a guard exists.
- No test asserts `FormEntry` immutability after save (there is no such behavior to assert, per Section 5), and no test asserts templates are patient-scoped (per Section 3, they already aren't) — so, contrary to what the brief anticipated might be found, **no existing test needs to change to accommodate reusable-library templates or editable entries**, because no test currently encodes the opposite of either.

### Gap vs. target flow

- Coverage is solid for what exists (create/list/delete templates and form entries, encryption, scoping-by-owner), but there is **no test at all** for: template deactivation (doesn't exist), field archiving (doesn't exist), form entry editing (doesn't exist), or case-/session-linked form entry creation via the UI (the write path is hardcoded to null, Section 5) — all of these are simply absent, not failing.

---

## Open questions for Najdi

1. `tests/Feature/Security/CspAndAssetUrlFixesTest.php` has a test that hits `/admin-dashboard/templates` and, when run together with a broad `--filter` keyword match spanning unrelated suites, surfaced an error (`Property [$injury] not found on component: [app.filament.patient.pages.case-detail]`) that did not reproduce in the full, normal suite run (2589 passed, 0 failed, includes this test passing). This smells like `--filter`-induced test-order/state bleed rather than a real bug, but I have not root-caused it since it's outside this recon's scope — flagging so it isn't a surprise if you ever see it under a similarly broad filter.
2. `injuries.template_id` (Section 1) is live schema and a live Eloquent relationship (`Injury::template()` / `Template::injuries()`), but I found no current write path that ever sets it. Is this column considered dead/vestigial and safe to deprecate, or is there a code path I missed (e.g. a seeder, an admin action, a queued job) that populates it?
3. The Admin Templates page lets an admin set `type` (system/custom) independently of `owner_type`/`user_id` (Section 2) — is that intentional flexibility, or should "system" always imply "admin-owned, no specific `user_id`"?
4. Given `PatientAssessments.php`'s fill-form logic has no corresponding UI (Section 5), is this dead/abandoned code that should be considered separately from the unification effort, or was a front-end for it planned and just not yet connected?
