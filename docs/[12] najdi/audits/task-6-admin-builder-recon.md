# Task 6 — Admin Builder Parity: Phase 1 Recon

Date: 2026-07-29
Scope: read-only recon of Admin's Templates page vs. the therapist builder, to decide how Admin should gain field-building capability. No code was changed. This is the only file created/modified by this recon.

Prerequisites read in full before investigating further: `docs/najdi/audits/templates-unification-recon.md` (Task 1) and `docs/najdi/audits/task-5-field-type-parity-recon.md` (Task 5). Findings below build on those; discrepancies against them are called out explicitly where found.

---

## 1. Exact current Admin Templates page, end to end

**File:** `app/Filament/Admin/Pages/Templates.php` (413 lines as read). **View:** `resources/views/filament/admin/pages/templates.blade.php`. **Modals:** `resources/views/filament/admin/pages/partials/create-template-modal.blade.php` and `edit-template-modal.blade.php`.

### `createTemplate()` (lines 192–243)

1. `abort_unless(auth()->user()?->isAdmin(), 403)`.
2. `syncIsDefaultFromOwnerType()` — sets `createData['is_default']` to `'1'` if `owner_type === 'admin'`, else `'0'` (line 440–443). This coupling logic lives directly in the Livewire page class — a DDD violation (business rule in a Filament component, not a service) worth noting but not fixing here.
3. `$this->validate($this->createOnlyRules(), $this->messages())` — validates only `owner_type`, `therapist_user_id`, `name`, `desc`, `type` (`Rule::in(TemplateType::values())`), `level` (`Rule::in(TemplateLevel::values())`), `is_default`. **No field-array key exists in `$createData` or in these rules at all.**
4. Resolves `$userId` = admin's own id (if admin-owned) or the selected therapist's id.
5. Calls `CreateAdminTemplateAction::execute(new CreateAdminTemplateData(userId, name, description, type, level, isDefault))` → `TemplateService::createAdminTemplate()` (`app/Domains/Templates/Services/TemplateService.php:53-63`) → `TemplateRepository::createTemplate($attributes)` (`app/Domains/Templates/Repositories/TemplateRepository.php:65-68`), which is a bare `Template::query()->create($attributes)`. **Zero `TemplateField` rows are created.** `CreateAdminTemplateData` (`app/Domains/Templates/DTO/CreateAdminTemplateData.php`) has exactly six readonly properties — `userId, name, description, type, level, isDefault` — no `fields` property exists on this DTO at all.

### `updateTemplate()` (lines 245–307)

Same shape: `authorize('update', $template)` (→ `TemplatePolicy::update()`, admin-only), `syncEditIsDefaultFromOwnerType()`, validates `editOnlyRules()` (same six metadata fields), then `UpdateAdminTemplateAction::execute(new UpdateAdminTemplateData(...))` → `TemplateService::updateAdminTemplate()` (`TemplateService.php:65-77`) → `TemplateRepository::updateTemplate()` (`TemplateRepository.php:70-75`), a bare `$template->update($attributes); return $template->fresh(['user']);`. `UpdateAdminTemplateData` also has exactly the same six properties plus `templateId` — no `fields`. **No field is ever touched on update either.**

There is also `submitEditTemplateFromClient(int $templateId, array $clientEditData)` (lines 312–321) — an Alpine-driven client-side edit draft (`editTemplateDraft` object built in `templates.blade.php` lines 53–125) that gets posted back to `editData` and calls `updateTemplate()`. This is purely a UX mechanism for populating the edit modal from a card click (`openEditTemplateModalById()`); it does not add any field capability.

### Blade modals — confirmed content

- `create-template-modal.blade.php` (198 lines): sections are "Ownership" (owner_type radio, therapist select, is_default readonly display) and "Template details" (name, desc, type `<select>` over `TemplateType::cases()`, level `<select>` over `TemplateLevel::cases()`). **No field-row markup, no `wire:model="...fields..."` anywhere in this file.**
- `edit-template-modal.blade.php` (187 lines): identical shape, driven by Alpine `x-model="editTemplateDraft.*"` instead of `wire:model` (since the edit draft is client-side until submit). Same two sections, same absence of any field-builder markup.
- The card grid in `templates.blade.php` (lines 170–239) shows a "Fields" count per card (`{{ (int) ($template->fields_count ?? 0) }}`, line 220) sourced from `TemplateRepository::listAllForAdmin()`'s `withCount('fields')` (line 52) — this is a **read-only counter**, not a builder entry point. Since no field is ever created via this page, this count is always `0` for every template created here.

### Verdict — unchanged since Task 1, re-confirmed against current code

Task 1's finding ("Admin's page is genuinely 100% metadata-only CRUD... zero field-creation UI of any kind") is **still exactly true today**. Task 5 did not touch Admin's page or its Blade partials — the only Admin-side reference in Task 5's own inventory table was `Admin Templates.php create modal` marked **"Metadata only — Task 6 scope"**, and that holds. Also confirmed: `Template::casts()` now includes `is_active` (Task 2's work), and `TemplateRepository::listAllForAdmin()` (line 48–56) now shows **all** templates regardless of `is_active` (no `->active()` filter) — active/inactive filtering is not applied on the Admin list, unlike `getSystemTemplates()`/`getCustomTemplates()`, which now both call `->active()` (Task 2 changes, `TemplateRepository.php` lines 16-24 and 26-35). This is a pre-existing, orthogonal fact (not Task 6 scope) noted here only because it was re-verified against current code rather than assumed.

---

## 2. Admin's modal shape vs. `PatientTemplates.php`'s builder

**File:** `app/Filament/Physio/Patients/Pages/PatientTemplates.php` (271 lines). **View:** `resources/views/filament/physio/patients/patient-templates.blade.php` (331 lines).

This file has changed materially since Task 5's own recon table (which cited `PatientTemplates.php:133` for a hardcoded six-value `in:` rule). **Current state confirms Task 5's Phase 2 was actually implemented**, not just recommended:

- `saveTemplate()` (lines 140–165) validates `newTemplate_fields.*.type` with `TemplateFieldType::validationInRule()` (line 147) — the nine-case backed enum (`text, number, textarea, select, boolean, date, multiselect, scale, section`), not a raw string literal.
- Field normalization (label trim/length, required-forcing for `section`, option-list validation for `select`/`multiselect`, scale min/max/step validation) has moved out of the Livewire class entirely into `TemplateService::normalizeCustomTemplateFields()` (`TemplateService.php:149-239`) — called from `saveTemplate()` line 150. This is a real, live, importable domain method today, not a Task 5 recon aspiration.
- The Blade view's type dropdown (`patient-templates.blade.php:170-172`) iterates `TemplateFieldType::cases()`, not a hardcoded `<option>` list.
- Options sub-panel is gated on `TemplateFieldType::optionBearingValues()` (line 189, covers `select` + `multiselect`); scale sub-panel is gated on literal `'scale'` (line 213 — note this one spot still uses a raw string rather than `$type->bearsScaleConfig()`, a minor inconsistency, not a functional bug).
- `PatientTemplates` has **create, view-fields, and delete** — confirmed no `update`/edit-fields method exists anywhere in this class (full method list: `mount`, `loadMyTemplates`, `openCreateModal`, `closeCreateModal`, `addField`, `removeField`, `addFieldOption`, `removeFieldOption`, `updatedNewTemplateFields`, `saveTemplate`, `viewFields`, `closeViewFields`, `confirmDeleteTemplate`, `cancelDelete`, `deleteTemplate`, `getTitle`, `findOwnedTemplate`, `emptyFieldRow`, `resetCreateForm`). There is no "edit an existing template's fields" capability on the therapist side either — this matters for Section 5 below.

### Structural diff, Admin vs. therapist builder

| Concern | Admin (`Templates.php`) | Therapist (`PatientTemplates.php`) |
|---|---|---|
| Ownership (`user_id`) | Explicit radio: admin vs. specific therapist (`owner_type`, `therapist_user_id`) | Implicit — always `auth()->id()` (`saveTemplate()` line 153) |
| `type` | Explicit dropdown (`system`/`custom`), independently settable | Hardcoded `'custom'` in `TemplateService::createCustomTemplate()` (line 85) |
| `level` | Explicit dropdown (`patient`/`case`/`session`) | Explicit dropdown, same three values (`newTemplate_level`) |
| `is_default` | Derived from `owner_type` (`syncIsDefaultFromOwnerType()`) | Hardcoded `false` (`createCustomTemplate()` line 87) |
| Field-array builder (label/type/required, options sub-panel, scale sub-panel) | **Absent entirely** | Present: `addField`/`removeField`/`addFieldOption`/`removeFieldOption`/`updatedNewTemplateFields` + full Blade repeatable-row markup (lines 155–239 of the view) |
| Persistence of fields | Never (`CreateAdminTemplateData`/`UpdateAdminTemplateData` have no `fields` property) | `CreateCustomTemplateAction` → `TemplateService::createCustomTemplate()` (lines 79-109), loops `$data->fields` and calls `TemplateRepository::createField()` per row |
| Edit-fields (post-create) | N/A (no fields to edit) | **Also absent** — therapist builder is create + view + delete only |

**Conclusion:** the gap is exactly as Task 5 anticipated — Admin has the ownership/type/level metadata scaffolding the therapist builder lacks; the therapist builder has the entire field-array builder (rows, type dropdown, options panel, scale panel) that Admin lacks. Neither page has an edit-fields flow today.

---

## 3. Sharing approach — Option A vs. Option B

### Precedent search across the codebase

**Precedent for Option A (genuine cross-panel shared Livewire logic + shared view):** `app/Filament/Shared/Pages/BaseNotificationsPage.php` is a real, abstract Livewire page class extended by three thin panel-specific subclasses — `app/Filament/Admin/Pages/Notifications.php`, `app/Filament/Physio/Pages/Notifications.php`, `app/Filament/Patient/Pages/Notifications.php` — all rendering the **same** shared Blade view `resources/views/filament/shared/pages/notifications.blade.php`. Panel-specific differences (subtitle text, stat label) are handled *inside* the shared class via `filament()->getId()` matches (`BaseNotificationsPage.php` lines 140-155), not by duplicating markup. This is a strong, real precedent for Option A-style sharing **when the page shape (fields, behavior, layout) is nearly identical across panels** — which is true for Notifications (same list/filter/mark-read/bulk-delete behavior in every panel).

**Precedent for Option B (shared domain layer, independently duplicated view/Livewire per panel):** The Exercises domain is the closer analogue to Templates — both Admin and Physio manage the same `Exercise` model shape, each with its own Filament page and its own Livewire "handle payload" concern class (`app/Filament/Admin/Concerns/HandlesAdminExercisePayload.php` vs. `app/Filament/Physio/Concerns/HandlesPhysioExerciseWrite.php`) — fully independent, non-shared Livewire implementations. What **is** shared between them is the domain layer: both import `App\Domains\Exercises\Support\ExerciseDifficultyLevels` and `ExerciseTargetMuscles` (shared enum-like option-list classes), and Physio's concern also imports shared `Actions`/`DTO`/`Exceptions` classes from `App\Domains\Exercises`. Also: the low-level `x-form-modal` Blade **component** (`resources/views/components/form-modal.blade.php`) is reused as generic modal chrome by 25+ independent panel-specific modal partials across both Admin and Physio (including both Templates' own create/edit modals, and Physio's `fill-template-modal.blade.php`/`assign-template-modal.blade.php`) — but only the chrome (backdrop, dialog shell, submit-lock wiring) is shared; the actual form-field markup inside each is always hand-written per page, never a shared partial.

**Templates itself is already the Option-B pattern today for the domain layer:** `TemplateFieldType` (enum), `TemplateService::normalizeCustomTemplateFields()`, and `TemplateService::createCustomTemplate()`/`createAdminTemplate()` are the single domain source of truth Task 5 built precisely so a "third copy" of type/validation logic would not be needed (`task-5-field-type-parity-recon.md` line 109, confirmed literally implemented in current `TemplateService.php`).

### Recommendation: **Option B**

Reasoning:

1. **Convention fit.** The dominant pattern in this codebase for two panels managing the *same-shaped* domain data with *different page shapes* (Exercises: Admin vs. Physio) is independent panel-specific Livewire/Blade with a shared domain layer underneath — not a shared page class. Templates' Admin vs. Physio pages differ more than Notifications' three panels do: Admin has ownership/type/level/is_default metadata plus a click-to-edit Alpine-draft UX that the therapist page has no equivalent of, and the therapist page has view-fields/delete flows Admin has no equivalent of. This is much closer to the Exercises situation (different page shapes, same underlying data) than to the Notifications situation (identical page shape, different subtitle).
2. **DDD.** Regardless of which option wins for the view layer, shared logic must live in the service layer — this is already satisfied and does not need to be re-litigated. `TemplateService::normalizeCustomTemplateFields()` is public, interface-declared (`ITemplateService`), and framework-agnostic; Admin's `createTemplate()`/`updateTemplate()` can call it exactly as `PatientTemplates::saveTemplate()` does, with zero new domain code required to avoid a "third copy" of type/option/scale validation.
3. **Lower risk, smaller diff.** Option A would require either promoting `PatientTemplates`'s field-array Livewire behavior (`$newTemplate_fields`, `addField`/`removeField`/`addFieldOption`/`updatedNewTemplateFields`) into a new shared trait/component and rewiring both pages to it, or introducing a dedicated nested Livewire component — a larger, riskier refactor of an already-passing, tested page (`PatientTemplatesBuilderTest.php`, `CaseTemplateFillTest.php`, etc.) for a payoff (avoiding Blade duplication) that this codebase does not otherwise pursue for structurally-different panel pages.

**What Option B looks like concretely for Phase 2 (not to be implemented now):** Admin's `Templates.php` gains its own `$createData['fields']`/`$editData['fields']` array and its own `addField`/`removeField`/`addFieldOption`/`removeFieldOption` methods (duplicated Livewire glue, mirroring `PatientTemplates.php`'s), its own Blade field-row markup in `create-template-modal.blade.php`/`edit-template-modal.blade.php` (duplicated markup, styled to match Admin's existing `tm-*` CSS classes rather than the therapist page's inline-style table), but calls the **same** `TemplateService::normalizeCustomTemplateFields()` before persisting, and `CreateAdminTemplateData`/`UpdateAdminTemplateData` gain a `fields` property so `TemplateService::createAdminTemplate()`/`updateAdminTemplate()` can loop and call `TemplateRepository::createField()` exactly as `createCustomTemplate()` does today (lines 90-106) — that loop itself could be extracted into a small private helper on `TemplateService` shared by both `createAdminTemplate()` and `createCustomTemplate()` if Najdi wants to avoid duplicating even that seven-line loop; this is a Phase-2-scope micro-decision, flagged here only as a natural extension of Option B, not a recommendation to build now.

---

## 4. `is_default` and `type`/`level` interaction

Re-confirmed against current code (not cited from Task 1's doc):

- **Yes, an Admin can still create a `type = system` template attributed to a specific therapist's `user_id`, or a `type = custom` template attributed to the admin's own `user_id`.** `Templates.php::createTemplate()` (lines 192-243) resolves `$userId` purely from `owner_type` (admin vs. therapist radio) and resolves `type` purely from the independent `createData['type']` `<select>` — there is no validation rule, no service-layer check, and no policy check anywhere that couples these two. Confirmed directly in `TemplateService::createAdminTemplate()` (lines 53-63) and `TemplateRepository::createTemplate()` (lines 65-68): both accept `user_id` and `type` as independent, unrelated array keys with no cross-field constraint. This is proven at the test level too: `TemplatesPageTest.php`, test `'creates a therapist-owned template with is_default false'` (lines 71-91) explicitly sets `type = 'custom'` with a therapist owner and `is_default = false` as a **passing, intentional** test case — and the reverse combination (system type + therapist owner) is not blocked by anything in the code path, just not separately tested.
- **`getSystemTemplates()` still ignores `user_id` in current code** — confirmed at `TemplateRepository.php` lines 16-24: `Template::query()->active()->where('type', TemplateType::System->value)->where('level', $level)->orderBy('name')->get()`. The only change since Task 1 is the added `->active()` scope (Task 2's `is_active` column) — the `user_id`-blindness Task 1 flagged is completely unchanged. So the scenario Task 1 raised as an open question — an admin sets `type=system` on a template whose `user_id` points at one specific therapist, and it still shows up for every therapist via `getSystemTemplates()` — remains fully reproducible today.
- **Does adding real fields change the risk?** No new risk is introduced by Task 6 itself: field-building only adds `TemplateField` rows under a `Template`, it does not touch `type`/`user_id`/`is_default` at all. However, the *consequence* of the existing gap becomes more visible once Admin templates have real fields: today a mis-attributed `system`+`user_id=therapist_X` template is inert (no fields, so no functional difference to any therapist); once Task 6 lets admins add fields, a `system` template with fields, deliberately or accidentally attributed to one therapist's `user_id` in the ownership UI, would behave identically to a correctly-attributed one from every therapist's point of view (because `getSystemTemplates()` never reads `user_id`) — the coupling gap doesn't get worse, but it becomes a source of confusing-but-harmless UI state (the card would say "Owner: Dr. X" while every therapist can use the template's fields) rather than a source of any actual data risk.
- **Recommendation: leave as-is.** No new functional risk is introduced by Task 6, and tightening this coupling (e.g., forcing `is_default`/`type=system` to imply `user_id = NULL` or "admin-only", or blocking `type=system` + specific-therapist ownership in validation) is a scope expansion beyond "add field-building capability" that Task 1 already flagged as an open question for Najdi, not something Task 6 was asked to resolve. Making the choice explicit per the brief: **do not tighten this in Task 6; it is an independent, pre-existing, low-risk cosmetic ambiguity in the ownership UI, not a Task 6 blocker.**

---

## 5. Update path — create-only vs. create+edit-fields

- Task 5's create-side field normalization is real and live (Section 2 above; `TemplateService::normalizeCustomTemplateFields()`, called from `PatientTemplates::saveTemplate()`). Confirmed by reading the actual current code, not just Task 5's recon narrative.
- **The therapist side itself has no edit-fields flow.** `PatientTemplates.php`'s full method list (Section 2) has no `update`/`editFields`/`saveFieldEdits` method of any kind — only create, view-fields (read-only), and delete. There is nothing on the therapist side to "mirror" for an edit-fields flow because it does not exist there either.
- **`TemplateService::updateAdminTemplate()` (lines 65-77) has zero guard on answered data or field state.** It does a bare `Template::query()->findOrFail(...)` then `TemplateRepository::updateTemplate()` (`$template->update($attributes)`), with no check equivalent to `deleteCustomTemplate()`'s `templateHasAnsweredData()` guard (line 117) or `deactivateTemplate()`'s ownership/role guard (`assertCanDeactivate()`, lines 241-261). **An admin can freely edit `name`/`desc`/`type`/`level`/`user_id`/`is_default` on a template that already has filled `FormAnswer` rows across many patients, at any time, today** — confirmed directly in code, and exercised (for the no-answers case) by `TemplatesPageTest.php`'s `'updates a template through the domain action'` test (lines 143-175), which reassigns `user_id`, flips `type`/`level`/`is_default` all at once with no guard tripping.
- **This creates a real inconsistency if Task 6 ships create-only field support:** metadata (name/desc/type/level/owner) would stay freely editable forever, including on templates with live answered data, while fields would become permanently frozen the instant a template is created (no add/remove/archive-field capability from Admin at all). That is an asymmetric, arguably confusing admin experience — flagging this explicitly per the brief's instruction, even though fully resolving it (e.g. building an edit-fields flow with the same archive-if-answered semantics `TemplateService::removeFieldFromTemplate()` already implements at lines 138-147) is more than "add field-building capability, not change visibility" calls for.
- **Recommendation: create-only for Task 6, edit-fields explicitly deferred as a labeled follow-up.** Rationale: (a) the therapist side — the thing Task 6 is asked to reach parity with — itself has no edit-fields capability, so "parity" does not require Admin to have more than the therapist builder has; (b) the field-removal/archive machinery already exists in the domain layer (`TemplateService::archiveField()`, `removeFieldFromTemplate()`, both already interface-declared on `ITemplateService`) and is fully unit-tested (`TemplateServiceGuardTest.php`) — so a future "Task 7: admin edit-fields" (or a Task 6 Phase 3) is a comparatively small lift once create-side parity ships, reusing that machinery rather than building it from scratch. Shipping create-only now, with this inconsistency named for Najdi rather than silently left implicit, satisfies the brief's instruction not to silently expand scope.

---

## 6. Test inventory

### Admin Templates tests today

**File:** `tests/Feature/Filament/Admin/TemplatesPageTest.php` — exactly 8 test methods, all metadata-only:

1. `it renders the admin templates page with create button`
2. `it returns templates page over HTTP at admin-dashboard/templates`
3. `it forbids non-admin users from the templates page`
4. `it lists template cards and creates an admin-owned template`
5. `it creates a therapist-owned template with is_default false`
6. `it shows edit control on template cards`
7. `it updates a template through submitEditTemplateFromClient`
8. `it updates a template through the domain action`

None of these construct, assert, or reference a `TemplateField` row, a field type, options, or scale config in any way. No other Admin-Templates-specific test file exists (confirmed via `find`/`grep` across `tests/`).

### Therapist-side pattern to mirror

**File:** `tests/Feature/Filament/Physio/PatientTemplatesBuilderTest.php` (Task 5's baseline builder test, confirmed current) — exactly 4 test methods:

1. `it creates a custom template with normalized field definitions` (covers `section`, `scale`, `multiselect` in one template, asserting `option_json` shapes)
2. `it rejects an invalid field type during saveTemplate validation`
3. `it rejects select fields without options through domain normalization`
4. `it rejects missing field labels through domain normalization`

Full field-builder coverage for Admin (Phase 2, not built now) would need Admin-side counterparts to all four of these patterns, at minimum: create-with-mixed-field-types, invalid-type rejection, missing-options rejection, missing-label rejection — plus an Admin-specific case Task 5's therapist test doesn't need: verifying fields persist correctly regardless of `owner_type`/`type`/`level` combination (since Admin's create flow has more independent metadata axes than the therapist's).

### Baseline test run (exact counts)

Ran inside Docker (`docker compose exec -T app php artisan test --env=testing <paths>`):

```
tests/Feature/Filament/Admin/TemplatesPageTest.php
tests/Feature/Filament/Physio/PatientTemplatesBuilderTest.php
```
**Result: 12 passed, 0 failed, 0 skipped (50 assertions), duration 2.55s.** (8 Admin + 4 therapist-builder tests.)

Broader targeted run for full current Templates-domain context (Admin + therapist builder + all Templates unit tests + fill-screen feature tests):

```
tests/Feature/Filament/Admin/TemplatesPageTest.php
tests/Feature/Filament/Physio/PatientTemplatesBuilderTest.php
tests/Unit/Domains/Templates/
tests/Feature/Filament/Physio/TemplatesListPageTest.php
tests/Feature/Filament/Physio/CaseTemplateFillTest.php
tests/Feature/Filament/Physio/SessionTemplateFillTest.php
```
**Result: 91 passed, 0 failed, 0 skipped (235 assertions), duration 9.57s.**

No failures, no skips in either run — this is a clean, stable baseline to diff against once Phase 2 adds Admin field-builder tests.

---

## Recommendation summary (for Najdi's approval before Phase 2)

1. **Sharing approach: Option B.** Duplicate the field-array-builder Blade markup and Livewire glue methods (`addField`/`removeField`/`addFieldOption`/`removeFieldOption`/etc.) independently in Admin's `Templates.php` and its two modal partials, but have Admin's create/update flow call the same `TemplateService::normalizeCustomTemplateFields()` (and extend `CreateAdminTemplateData`/`UpdateAdminTemplateData` with a `fields` property so `TemplateService::createAdminTemplate()`/`updateAdminTemplate()` can persist them via the same `TemplateRepository::createField()` call `createCustomTemplate()` already uses). Justified by: (a) this codebase's actual convention for two panels managing same-shaped domain data with structurally different page shapes (Exercises: separate Livewire per panel, shared domain Support/Action/DTO classes) rather than the Notifications precedent (shared Livewire base class), which only fits when the page shape is nearly identical across panels — Templates' Admin vs. Physio pages are not; (b) DDD — the shared source of truth already lives in the service layer (`TemplateFieldType` enum, `normalizeCustomTemplateFields()`), so Option B introduces no logic duplication, only view-layer duplication, consistent with the rest of the app.
2. **`is_default`/`type`/`level` coupling: leave as-is.** Confirmed today an admin can still freely mismatch `type=system` against a specific therapist's `user_id` (or vice versa), and `getSystemTemplates()` still ignores `user_id` entirely. No new risk from adding fields — a mis-attributed template becomes "confusing but harmless" rather than "confusing and inert." Tightening this is an independent decision already flagged as an open question in Task 1's doc; Task 6 should not silently fold it in.
3. **Scope: create-only for Task 6; edit-fields is a labeled follow-up.** The therapist builder itself has no edit-fields flow to reach parity with, so create-only fully satisfies "bring Admin up to the same field-building capability as the therapist side." Flagging explicitly (per the brief) that `TemplateService::updateAdminTemplate()` has zero guard and lets admins freely edit metadata (including on templates with live answered data) forever, while fields would be frozen at creation-time under this recommendation — a real inconsistency, but resolving it needs new machinery beyond "add field-building capability," so it's named here rather than silently expanded into Task 6's scope. The domain-layer building blocks for a future edit-fields flow (`archiveField()`, `removeFieldFromTemplate()`) already exist and are tested, so that follow-up would be comparatively cheap once this task ships.

---

## Phase 2 — Result

**Status:** Complete — all three recommendations approved and implemented exactly as scoped. Create-only. Edit-fields untouched. `is_default`/`type`/`level` coupling untouched. `getSystemTemplates()` untouched.

### Files created / modified

| Path | Change |
|---|---|
| `app/Domains/Templates/DTO/CreateAdminTemplateData.php` | Added `public array $fields = []` (default empty — keeps metadata-only create working unchanged). |
| `app/Domains/Templates/Services/TemplateService.php` | Extracted the `template_fields` persistence loop into a new `private persistFields(Template $template, array $fields): void`; `createCustomTemplate()` now calls it (behavior-identical to before); `createAdminTemplate()` now also calls it and returns `$template->fresh(['fields'])`. `updateAdminTemplate()` left byte-for-byte unchanged. |
| `app/Filament/Admin/Pages/Templates.php` | Added a `fields` key to `$createData` (default `[]`); added `addField()`, `removeField()`, `addFieldOption()`, `removeFieldOption()`, `emptyFieldRow()` (mirroring `PatientTemplates.php`'s equivalents); extended the existing `updated()` hook with `applyFieldTypeSideEffects()` (mirrors `updatedNewTemplateFields()` — forces `required=false` for `section`, seeds a first empty option for option-bearing types); added a light `createData.fields => ['array']` rule; `createTemplate()` now normalizes non-empty field rows via the shared `TemplateService::normalizeCustomTemplateFields()` before building `CreateAdminTemplateData` with a `fields` argument. `updateTemplate()` and `submitEditTemplateFromClient()` left byte-for-byte unchanged. |
| `resources/views/filament/admin/pages/partials/create-template-modal.blade.php` | Added a new "Fields" section: repeatable field rows (label, type dropdown over `TemplateFieldType::cases()`, required checkbox, remove button), an options sub-panel gated on `TemplateFieldType::optionBearingValues()`, and a scale sub-panel gated on `TemplateFieldType::tryFrom(...)?->bearsScaleConfig()`, all styled with Admin's existing `tm-*` classes (no inline styles, no shared-component edits). `edit-template-modal.blade.php` was **not touched**. |
| `public/css/filament/Admin/Pages/templates.css` | Added new classes backing the field-row markup (`.tm-field-row`, `.tm-field-row__grid`, `.tm-field-row__remove`, `.tm-checkbox-label`, `.tm-options`, `.tm-options__row`, `.tm-scale-grid`, `.tm-add-field-btn`, `.tm-btn--compact`, `.tm-btn--secondary`), plus one raw `@media (max-width: 640px)` block for the row grid — no Tailwind responsive utility classes added to this file, consistent with the file's existing convention. |
| `resources/views/filament/physio/patients/patient-templates.blade.php` | One-line fix at the scale sub-panel gate: replaced the raw string-literal comparison `@if (($field['type'] ?? '') === 'scale')` with `@if (TemplateFieldType::tryFrom($field['type'] ?? '')?->bearsScaleConfig())`, matching how the options sub-panel already uses `TemplateFieldType::optionBearingValues()`. Nothing else in this file was touched (the enum was already imported at the top of the file). |
| `tests/Feature/Filament/Admin/TemplatesBuilderTest.php` | **New** — Admin-side field-builder test file (see exact test names below). |
| `docs/najdi/audits/task-6-admin-builder-recon.md` | This section appended. |

`tests/Feature/Filament/Admin/TemplatesPageTest.php` was **not modified** — confirmed via `git diff` showing zero changes to that file; all 8 of its existing tests still pass, unchanged.

### Confirmation of the two additional approved changes

1. **Shared `persistFields()` helper** — implemented as `private function persistFields(Template $template, array $fields): void` on `TemplateService`, called by both `createCustomTemplate()` and `createAdminTemplate()`. The `template_fields` persistence loop now exists in exactly one place.
2. **`patient-templates.blade.php` enum-consistency fix** — the scale sub-panel gate at (now) line 213 uses `TemplateFieldType::tryFrom($field['type'] ?? '')?->bearsScaleConfig()` instead of the raw `'scale'` string literal. Confirmed this is the only change made to that file in this task; the pre-existing options-panel gate on `TemplateFieldType::optionBearingValues()` a few lines above was left as-is (already correct).

### Confirmation edit-fields was not touched

- `UpdateAdminTemplateData` — verified unchanged: still exactly `templateId, userId, name, description, type, level, isDefault`, no `fields` property.
- `TemplateService::updateAdminTemplate()` — verified unchanged: still a bare `Template::query()->findOrFail(...)` + `TemplateRepository::updateTemplate()` call, no `persistFields()` call, no field handling of any kind.
- `Templates.php::updateTemplate()` and `::submitEditTemplateFromClient()` — verified unchanged (same validation, same DTO construction, same flow as Phase 1).
- `edit-template-modal.blade.php` — verified unchanged: no `fields` references anywhere in the file.
- `TemplateRepository::getSystemTemplates()` — verified unchanged: still `Template::query()->active()->where('type', TemplateType::System->value)->where('level', $level)->orderBy('name')->get()`, still ignores `user_id`.

### Deviation from the literal approved sketch (explained, not silent)

The recon's Section 3 sketch described Admin's fields as `required`-style (mirroring `PatientTemplates::saveTemplate()`'s `'newTemplate_fields' => ['required', 'array', 'min:1']`, i.e. at least one field mandatory). Implementing that literally would have **broken existing, must-stay-unchanged tests** in `TemplatesPageTest.php` (e.g. `'lists template cards and creates an admin-owned template'`), which call `createTemplate()` without ever touching a fields array and assert the template is created successfully. Since the brief was explicit that those 8 tests "must still pass completely unchanged," fields were implemented as **optional** on Admin's create flow instead: `$this->createData['fields']` defaults to `[]`, and `TemplateService::normalizeCustomTemplateFields()` is only invoked when the admin has actually added at least one row. An empty fields array skips normalization entirely and creates a pure metadata-only template exactly as before Task 6 — a template created with fields still goes through the exact same full validation (type/label/options/scale) as the therapist builder. This is an additive, backward-compatible interpretation of "gains a `fields` array/property," not a functional gap: every one of the four rejection behaviors requested (invalid type, missing select options, missing multiselect options, missing label) is still fully enforced whenever fields are present.

One related, pre-existing quirk (not introduced by this task) worth naming: `normalizeCustomTemplateFields()`'s `ValidationException`s use the hardcoded error-bag key `newTemplate_fields.*` (baked in from Task 5, written only for `PatientTemplates`'s own property name). Admin's Livewire property is `createData.fields.*`, not `newTemplate_fields.*`. Rather than modify the shared domain method's contract (out of scope — the brief says not to write a second normalization implementation, and changing its error-key shape would be a second, subtler kind of divergence), Admin's Blade `@error()` directives for field-level domain errors (label/options/scale) intentionally reference the literal `newTemplate_fields.*` key so validation feedback still displays correctly in the UI. This is verified working end-to-end by the new rejection tests below (`assertHasErrors(['newTemplate_fields.0.type'])` etc., passing against Admin's own component).

### Tests added

**File:** `tests/Feature/Filament/Admin/TemplatesBuilderTest.php` (new, 8 tests):

1. `it creates an admin-owned system template with fields of every supported type` — all nine `TemplateFieldType` cases in one template; asserts `option_json` shapes for `select`, `multiselect`, `scale`, and `required=false` forced on `section`.
2. `it creates a therapist-owned custom template with fields` — covers the "either ownership" requirement with a therapist-owned/custom template carrying two fields.
3. `it still creates a metadata-only template with zero fields when none are added` — backward-compatibility guard for the optional-fields deviation above.
4. `it rejects an invalid field type during Admin create validation`
5. `it rejects a select field without options through domain normalization`
6. `it rejects a multiselect field without options through domain normalization`
7. `it rejects missing field labels through domain normalization`
8. `it round trips fields from an admin-created system template through case assignment and fill` — the integration test: an admin creates a `type=system` template with a `number` and a `multiselect` field via `Templates::class`; a different (non-creating) therapist assigns it to a `Case` via `PatientCaseDetail::assignSelectedTemplate()` (reusing Task 3's `AssignTemplateToCaseAction`), fills both fields via `openFillTemplateModal()`/`persistFillAnswer()` (reusing Task 4's fill mechanism and `SaveFormEntryAnswerAction`), and asserts the resulting `FormAnswer` rows hold the correct values (`'7'` for the number field, `'["Swelling"]'` JSON for the multiselect field) and that `FormEntry.filled_at` is set.

### Targeted test run (exact counts)

Ran inside Docker (`docker compose exec -T app php artisan test --env=testing <paths>`):

```
tests/Feature/Filament/Admin/TemplatesPageTest.php
tests/Feature/Filament/Physio/PatientTemplatesBuilderTest.php
tests/Unit/Domains/Templates/
tests/Feature/Filament/Physio/TemplatesListPageTest.php
tests/Feature/Filament/Physio/CaseTemplateFillTest.php
tests/Feature/Filament/Physio/SessionTemplateFillTest.php
tests/Feature/Filament/Admin/TemplatesBuilderTest.php
```

**Result: 99 passed, 0 failed, 0 skipped (282 assertions), duration 8.62s–8.87s across repeated runs.**

(Baseline before Phase 2 was 91 passed, 0 failed, 0 skipped, 235 assertions — the delta is exactly the 8 new tests added above, 47 new assertions, with zero regressions to any of the 91 pre-existing tests.)

The full, unfiltered suite was **not** run, per the STOP GATE instruction — that remains deferred to a separate, explicit decision after this task closes.
