# Task 2 — Templates Data-Integrity Guard: Phase 1 Recon

Date: 2026-07-29  
Scope: read-only recon of current template/field deletion behavior before adding
deactivate/archive guards. Task 1 cleanup is applied (`Template::injuries()` removed;
`PatientAssessments` deleted — `getAvailableTemplates()` has no live Filament caller
today, but the service method remains).

Baseline reference (Task 1 targeted run): **72 passed, 0 failed, 0 skipped**.

---

## 1. Exact current call chain — template deletion

Verified post–Task 1. Only **custom template hard-delete** exists in the app; Admin has
**no delete UI** for templates.

### End-to-end chain (Physio therapist library)

| Step | File | Lines | What happens |
|---|---|---|---|
| 1 — UI trigger | `app/Filament/Physio/Patients/Pages/PatientTemplates.php` | 191–198 | `confirmDeleteTemplate($id)` sets `$deletingTemplateId` after ownership check via `findOwnedTemplate()`. |
| 2 — UI action | `PatientTemplates.php` | 205–224 | `deleteTemplate()` resolves owned template, calls action, reloads list, notifies success. |
| 3 — Action | `app/Domains/Templates/Actions/DeleteCustomTemplateAction.php` | 16–19 | `execute(Template $template)` delegates to service. |
| 4 — Service guard | `app/Domains/Templates/Services/TemplateService.php` | 99–106 | **Only guard today:** `if ($template->type !== TemplateType::Custom) throw new Exception(...)`. No answered-data check. |
| 5 — Repository | `app/Domains/Templates/Repositories/TemplateRepository.php` | 79–82 | `deleteTemplate()` → `$template->delete()` (hard delete). |
| 6 — DB cascade | migrations | see §1.1 | FK cascades destroy fields + answers (see below). |

**Line-number confirmation:** Recon-cited `TemplateService::deleteCustomTemplate()` 99–106
and `TemplateRepository::deleteTemplate()` 79–82 are **still accurate** after Task 1.

Task 1 removed `Template::injuries()` only; it did not touch this delete chain.

### 1.1 Cascade behavior on hard delete (why data loss is silent today)

| FK | On delete template |
|---|---|
| `template_fields.template_id` → `templates.id` | **`cascadeOnDelete()`** — all fields deleted |
| `form_answers.template_field_id` → `template_fields.id` | **`cascadeOnDelete()`** — all answers deleted when fields go |
| `form_entries.template_id` → `templates.id` | **`nullOnDelete()`** — entries survive with `template_id = NULL` |

Source migrations:
- `database/migrations/2026_04_29_000012_create_template_fields_table.php` line 16
- `database/migrations/2026_04_29_000032_create_form_answers_table.php` line 16
- `database/migrations/2026_04_29_000031_create_form_entries_table.php` line 15

### Admin panel

| Capability | Status |
|---|---|
| Create template | `Templates.php` → `CreateAdminTemplateAction` → `TemplateService::createAdminTemplate()` |
| Update template **metadata** | `Templates.php` → `UpdateAdminTemplateAction` → `TemplateService::updateAdminTemplate()` (lines 59–71) — **templates row only**, never touches `template_fields` |
| Delete template | **Does not exist** — no `delete*` method on Admin `Templates.php` |

---

## 2. Detecting "has answered data" for a Template

### Relationship graph (relevant paths)

```
Template → hasMany TemplateField → hasMany FormAnswer
Template → hasMany FormEntry (entry exists even if answers wiped; not sufficient alone)
```

"Answered data" means at least one row in **`form_answers`** linked to any
**`template_field`** belonging to the template. A bare `FormEntry` with zero
`FormAnswer` rows does not count as answered clinical data.

### Options considered

| Approach | Example | Pros | Cons |
|---|---|---|---|
| **A — Eloquent `whereHas` on Template** | `$template->fields()->whereHas('answers')->exists()` | Readable; uses existing relations | Nested subquery; loads relation metadata |
| **B — Eloquent via FormAnswer** | `FormAnswer::whereHas('templateField', fn ($q) => $q->where('template_id', $id))->exists()` | Directly queries the protected entity | Slightly less obvious template-centric naming |
| **C — Raw join** | `form_answers` ⋈ `template_fields` WHERE `template_id = ?` LIMIT 1 | Single flat query | Bypasses repository; duplicates join logic |

### Recommendation — **Option B via repository**

Add to `ITemplateRepository` / `TemplateRepository`:

```php
public function templateHasAnsweredData(Template|int $template): bool
{
    $templateId = $template instanceof Template ? (int) $template->id : $template;

    return FormAnswer::query()
        ->whereHas('templateField', fn ($query) => $query->where('template_id', $templateId))
        ->exists();
}
```

**Justification:**
- `FormAnswer` is the invariant being protected — query starts at the row we refuse to destroy.
- `exists()` is O(1) index-friendly; no eager-load or collection hydration.
- Belongs in the **repository** as pure data access; the service decides *what to do* when true (throw / refuse delete).
- Field-level equivalent on the same class:

```php
public function fieldHasAnsweredData(TemplateField|int $field): bool
{
    $fieldId = $field instanceof TemplateField ? (int) $field->id : $field;

    return FormAnswer::query()->where('template_field_id', $fieldId)->exists();
}
```

(Equivalent to `$field->answers()->exists()` but keeps query logic centralized in the repository.)

---

## 3. Field-delete action in UI today

### Individual `TemplateField` deletion

**Not possible anywhere in the current UI or domain layer.**

| Surface | Field removal behavior |
|---|---|
| **Physio `PatientTemplates` create modal** | `removeField(int $index)` (lines 94–102) removes a row from **`$newTemplate_fields` Livewire array only** — pre-save, in-memory. No DB `TemplateField` row exists yet. |
| **Physio `PatientTemplates` delete template** | Deletes entire `Template` → cascade deletes **all** fields + answers. No per-field choice. |
| **Admin `Templates` page** | Metadata CRUD only — **no field builder, no field delete**. |
| **Physio `TemplatesList` / `EditTemplate` / `PreviewTemplate`** | Uses `DummyPhysioTemplateCatalog` — **not backed by `Template` / `TemplateField` models**. |
| **Repository** | `createField()` exists; **`deleteField()` does not exist**. |

**Conclusion:** There is no separate "delete this field" button or action to guard today.
The only destructive path for persisted fields is **whole-template hard delete** (cascade).

`archiveField()` in Phase 2 is **new capability** — not a guard on an existing action.

---

## 4. Update-custom-template / "remove field from edit payload" path

### Does `updateCustomTemplate` exist?

**No.** Full search of `app/Domains/Templates/` and Filament Physio pages finds:

- `createCustomTemplate()` — yes (`TemplateService` lines 73–97)
- `updateAdminTemplate()` — yes, **admin metadata only** (lines 59–71)
- `updateCustomTemplate()` — **does not exist**
- No `UpdateCustomTemplateAction`, no DTO, no Filament edit-save method on `PatientTemplates`

### What happens when a therapist "removes a field" today?

| Scenario | Current behavior |
|---|---|
| Remove field **before first save** (create modal) | Array splice in Livewire — **no DB impact**. |
| Remove field **after template exists** | **Not possible** — no edit UI for custom templates. Template is create → view fields (read-only modal) → delete whole template. |
| Admin edits template | `updateAdminTemplate()` updates `name`, `desc`, `type`, `level`, `user_id`, `is_default` on **`templates` row only** — **`template_fields` untouched**. |

**Conclusion for Phase 2:** The task brief's "remove a field from the template during edit"
intercept **has no existing code path to hook**. Phase 2 should:

1. Implement `archiveField()` + `fieldHasAnsweredData()` in service/repository (ready API).
2. **Defer wiring** the archive-vs-hard-delete branch until an `updateCustomTemplate` /
   field-sync action is introduced (likely a later Templates Unification task), **unless**
   Najdi wants that update flow built in the same Phase 2 slice.

No silent delete, no orphaned fields, and no rejection — the edit-save path simply
**does not exist yet**.

---

## 5. Existing tests — delete & update coverage

### Files directly relevant

| File | What it covers today | Phase 2 impact |
|---|---|---|
| `tests/Unit/Domains/Templates/Actions/DeleteCustomTemplateActionTest.php` | 3 tests: (1) custom template hard-deletes successfully with **zero fields/answers**; (2) system template throws `Exception`; (3) rejected delete leaves row | **Keep (1)(2)(3) valid.** Add new tests for answered-data guard. Test (1) must still pass — bare template delete must not regress. |
| `tests/Unit/Domains/Templates/Actions/CreateCustomTemplateActionTest.php` | Create with fields; persistence; eager-loaded fields | **Unchanged** — no delete/update assertions. |
| `tests/Feature/Filament/Admin/TemplatesPageTest.php` | Admin create; **`UpdateAdminTemplateAction`** via Livewire + direct action (lines 112–175) | **Unchanged** for delete guard (admin has no delete). Metadata update tests remain valid. |
| `tests/Feature/Filament/Physio/TemplatesListPageTest.php` | Dummy catalog list page smoke | **Unchanged** — not wired to real delete. |
| `tests/Unit/Domains/Templates/Repositories/TemplateRepositoryTest.php` | Scoping queries for system/custom/fields ordering | **Extend** with `templateHasAnsweredData` / `fieldHasAnsweredData` repository tests. |
| `tests/Unit/Domains/Templates/Repositories/FormEntryRepositoryTest.php` | Form entry CRUD scoping | **Unchanged** — useful fixture source for answered-data setup. |
| `tests/Unit/Domains/Templates/Actions/CreateFormEntryActionTest.php` | Creates entries + answers | **Use as pattern** for seeding answered templates in new guard tests. |

### No dedicated test file exists for

- `UpdateAdminTemplateAction` as a standalone unit file (only covered inside `TemplatesPageTest.php`).
- Any custom-template update or field-removal flow (does not exist).
- Deactivate / archive behavior (does not exist).

### New counterpart tests required in Phase 2

| Scenario | Expected assertion |
|---|---|
| Delete custom template, **zero** `FormAnswer` rows | Still succeeds; `templates` row gone (regression guard). |
| Delete custom template, **≥1** `FormAnswer` via any field | Throws domain exception; **`templates`, `template_fields`, `form_answers` rows all still present**. |
| `deactivateTemplate()` with answered data | Succeeds; `is_active = false`; still loadable by ID. |
| Picker query (`getSystemTemplates` / `getCustomTemplates`) | Deactivated template **excluded**. |
| `findWithFields($id)` | Deactivated template **still returned** by ID. |
| Archive field with answers | `archived_at` set; hidden from active-fields scope; `FormAnswer` rows intact + `templateField` relation still resolves. |
| Remove unanswered field (when update/sync exists) | Hard-delete field row — **test can call service method directly even before Filament edit UI exists**. |

### Existing assertions that remain valid as-is

- `DeleteCustomTemplateActionTest` "throws when attempting to delete a system template" — system guard stays; answered-data guard is **additional** for custom type.
- `DeleteCustomTemplateActionTest` "removes a custom template from the database" — remains valid for never-answered templates.
- All `CreateCustomTemplateActionTest` and admin update tests — unaffected.

---

## Recommended Phase 2 implementation approach (for Gate 1 approval)

### Schema

| Table | Column | Purpose |
|---|---|---|
| `templates` | `is_active` boolean, default `true` | Deactivation flag (not Laravel soft-delete) |
| `template_fields` | `archived_at` nullable timestamp | Field archival |

### Model

- `Template`: cast `is_active`; optional `scopeActive()` where `is_active = true`; optional `isActive(): bool`.
- `TemplateField`: cast `archived_at`; `scopeActive()` where `archived_at IS NULL`.
- **`findWithFields()` / answer resolution**: load **all** fields (including archived) so historical `FormAnswer → templateField` joins never break.
- **Builder/list fields for editing**: use `fields()` constrained with `active()` scope.

### Service (guard decisions here, not Filament)

| Method | Behavior |
|---|---|
| `deleteCustomTemplate()` | Existing system-type guard **plus** `templateHasAnsweredData()` → throw new domain exception (e.g. `TemplateHasAnsweredDataException`), **do not** auto-deactivate. |
| `deactivateTemplate()` | Set `is_active = false`. Always allowed. |
| `archiveField(TemplateField $field)` | Set `archived_at = now()`. For fields with answers. |
| `removeFieldFromTemplate(TemplateField $field)` *(new)* | If `fieldHasAnsweredData()` → `archiveField()`; else hard-delete field row. Callable from future update sync. |

### Repository additions

- `templateHasAnsweredData(Template|int): bool`
- `fieldHasAnsweredData(TemplateField|int): bool`
- Optional: `deactivateTemplate`, `archiveField`, `deleteField` as thin persistence helpers

### Picker vs management queries

| Method | `is_active` filter in Phase 2? |
|---|---|
| `getSystemTemplates()` | **Yes** — assignment picker |
| `getCustomTemplates()` | **Yes** — assignment picker |
| `getAvailableTemplates()` | **Yes** (via above) |
| `getAllCustomTemplates()` | **Recommend: no filter** — therapist library should still list deactivated templates (with UI badge later); only assignment pickers hide them |
| `findWithFields()` | **No filter** — direct ID load for existing entries |
| `listAllForAdmin()` | **Recommend: no filter** — admin needs to see/manage inactive |

### Exception

Replace generic `Exception` for system-template delete with a domain exception if desired;
add **`TemplateHasAnsweredDataException`** (or `TemplateCannotBeDeleted`) following
patterns like `ExerciseCannotBeDeleted` in the Exercises domain.

### Explicit Phase 2 deferral (unless Najdi expands scope)

- **No Filament edit UI** for custom templates exists — field archive wiring on
  "edit save" is **API-only** in Phase 2 unless update flow is added in the same task.

---

## STOP GATE 1

**Phase 2 is blocked** until Najdi reviews this document and approves the implementation
approach above (especially: picker vs library query split, and deferring edit-save field
sync until update flow exists).

Upon approval, Phase 2 will implement schema + service/repository guards, add tests,
run targeted Templates-domain test paths, and append **Phase 2 — Result** to this file.

---

## Phase 2 — Result

Completed: 2026-07-29  
Full-suite runs: **not executed** (per Najdi — targeted Templates-domain tests only).

### Schema

| Migration | Change |
|---|---|
| `database/migrations/2026_07_29_000002_add_template_active_and_field_archive_columns.php` | `templates.is_active` boolean default `true`; `template_fields.archived_at` nullable timestamp |

### Files changed / added

| File | Change |
|---|---|
| `app/Domains/Templates/Models/Template.php` | `is_active` fillable + cast; `isActive()`; `scopeActive()` |
| `app/Domains/Templates/Models/TemplateField.php` | `declare(strict_types=1)`; `archived_at` fillable + cast; `isArchived()`; `scopeActive()` |
| `app/Domains/Templates/Exceptions/TemplateHasAnsweredDataException.php` | **Added** — thrown when hard-delete blocked |
| `app/Domains/Templates/Exceptions/TemplateCannotBeDeactivatedException.php` | **Added** — ownership / system-template guard |
| `app/Domains/Templates/Repositories/TemplateRepository.php` | `templateHasAnsweredData`, `fieldHasAnsweredData`, `deactivateTemplate`, `archiveField`, `deleteField`; picker queries use `->active()` |
| `app/Domains/Templates/Interface/Repositories/ITemplateRepository.php` | Interface methods for above |
| `app/Domains/Templates/Services/TemplateService.php` | Answered-data guard on delete; `deactivateTemplate()` with ownership guard; `archiveField()`; `removeFieldFromTemplate()` |
| `app/Domains/Templates/Interface/Services/ITemplateService.php` | Interface methods for above |
| `tests/Unit/Domains/Templates/Services/TemplateServiceGuardTest.php` | **Added** — 11 guard/deactivate/archive tests |
| `tests/Unit/Domains/Templates/Actions/DeleteCustomTemplateActionTest.php` | Added answered-data rejection test |
| `tests/Unit/Domains/Templates/Repositories/TemplateRepositoryTest.php` | Added inactive system picker exclusion test |

### Service behavior summary

| Method | Behavior |
|---|---|
| `deleteCustomTemplate()` | Existing system-type guard + `templateHasAnsweredData()` → `TemplateHasAnsweredDataException` (does not auto-deactivate) |
| `deactivateTemplate($template, $actingUserId)` | **Custom:** owner or admin may deactivate. **System:** admin user only (`User::isAdmin()`). Otherwise `TemplateCannotBeDeactivatedException`. Always safe regardless of answered data. |
| `archiveField()` | Sets `archived_at = now()` |
| `removeFieldFromTemplate()` | Archives if field has answers; hard-deletes if not |

### Picker vs library query split (implemented)

| Query | `is_active` filter |
|---|---|
| `getSystemTemplates()` | Yes |
| `getCustomTemplates()` | Yes |
| `getAllCustomTemplates()` | No (library management) |
| `listAllForAdmin()` | No |
| `findWithFields()` | No; loads **all** fields (including archived) for answer resolution |

### Targeted test run (Docker PHP 8.4)

```bash
docker compose exec -T app php artisan test --env=testing \
  tests/Unit/Domains/Templates/ \
  tests/Feature/Filament/Physio/TemplatesListPageTest.php \
  tests/Feature/Filament/Admin/TemplatesPageTest.php
```

| Run | Passed | Failed | Skipped |
|---|---|---|---|
| 1 (targeted) | **46** | **0** | **0** |

Duration: 4.29s (130 assertions).

New coverage includes: answered-data delete refusal (rows intact), deactivate ownership guard, system-template admin-only deactivate, picker/library split, field archive vs hard-delete via `removeFieldFromTemplate()`.

### Open items (not blocking Task 3)

1. **No UI exposes deactivate yet** — `PatientTemplates::deleteTemplate()` still calls hard-delete; answered templates will now throw and should surface an error notification when wired. A separate "Deactivate" action/UI is deferred.
2. **System-template deactivation needs an Admin action later** — service guard resolves admin via `User::isAdmin()` (see Task 2 — Fix Result); no Admin Filament caller yet.
3. **Field archive on edit-save is API-only** — `removeFieldFromTemplate()` is ready; no `updateCustomTemplate` / therapist edit flow exists to call it yet.

### STOP GATE 2

No commits. Awaiting Najdi review before Task 3 (`form_entries.injury_id` unique constraint / assignment mechanism).

---

## Task 2 — Fix Result

Completed: 2026-07-29  
Scope: remove caller-supplied `$actingAsAdmin` from `deactivateTemplate()`; resolve admin status from the acting `User` model.

### New method signature

```php
public function deactivateTemplate(Template $template, int $actingUserId): void
```

(`ITemplateService` updated to match.)

Implementation loads `User::query()->findOrFail($actingUserId)` and passes `$actingUser->isAdmin()` into the private guard — same pattern as `TemplatePolicy`.

### Call-site audit

Searched the codebase for `deactivateTemplate(` and `actingAsAdmin` in Templates domain: **only** `TemplateServiceGuardTest.php` called the method (no Filament/Action callers yet). All test call sites updated to the two-argument signature.

### Test changes (`TemplateServiceGuardTest.php`)

| Test | Change |
|---|---|
| `it deactivates an owned custom template regardless of answered data` | Dropped `actingAsAdmin: false`; asserts via `$template->fresh()->is_active` (void return) |
| `it throws when deactivating a template the caller does not own…` | Two-argument call only |
| `it forbids non-admin users from deactivating system templates` | Renamed/clarified; therapist `$actingUserId` only — no boolean to bypass |
| `it allows an admin user to deactivate system templates` | **Rewritten:** `$admin = User::factory()->admin()->create()` (same convention as `TemplatesPageTest.php`); passes `(int) $admin->id` |

No separate third-argument call sites remained; the renamed non-admin system test confirms admin status cannot be faked by callers.

### Targeted test run (Docker PHP 8.4)

Same paths as Task 2 Phase 2.

| Run | Passed | Failed | Skipped |
|---|---|---|---|
| 1 (targeted) | **46** | **0** | **0** |

Duration: 7.18s (130 assertions).

### STOP GATE (fix)

No commits. Awaiting Najdi confirmation this fix is closed before Task 3.
