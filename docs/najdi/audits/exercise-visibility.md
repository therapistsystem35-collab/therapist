# Exercise Visibility Recon (Per-therapist default library)

Date: 2026-09-26
Branch: `dev`
Scope: Phase 1, read-only. No application code, schema, or test was modified.

## 0. Preconditions

| # | Check | Result |
|---|-------|--------|
| 1 | `git rev-parse --abbrev-ref HEAD` | `dev` (pass) |
| 2 | `git status --short` | Empty. The working tree is clean. The expected uncommitted timezone and reminder WIP is not present; that work appears to be committed (`debb9b55`, `35e6cfbd`, `4b4954fe`, `76a14099`). Recorded list of pre-existing modified files: none. |
| 3 | `docker exec myproject-app-1 php -v` | PHP 8.4.26 (pass) |

Note: `exercises-page-ux.md` is partly stale. It references branch `play` and container `therapist-app-1`, and several findings (EX-004 page size, EX-010 disabled Edit, EX-003 pin count query) have since been fixed. Line numbers below are from current `dev`.

## 1. The assign-exercise flow

The physio assigns library exercises to a patient's workout session. There is no exercise-template concept: `app/Domains/Templates` is clinical form templates and does not reference exercises.

Two Livewire entry points, one shared repository query:

| Layer | File | Detail |
|-------|------|--------|
| Component A | `app/Filament/Physio/Patients/Livewire/CaseSessionPanel.php` (uses trait) | via `app/Filament/Physio/Patients/Concerns/ManagesSessionPanelExercises.php:134` `availableExercisesForSelect()` |
| Component B | `app/Filament/Physio/Patients/Livewire/SessionExerciseLogModal.php:168` | `availableExercisesForSelect()`, `searchSessionExerciseOptions()` at :208, `getAvailableExercisesForCreateProperty()` at :159 |
| Repository | `app/Domains/Exercises/Repositories/ExerciseRepository.php:307` | `paginateOrSearchForPhysioSessionPicker($therapistUserId, $search, $limit)` |
| Base scope | `ExerciseRepository.php:522` | `physioLibraryBaseQuery()` |
| Write path | `app/Domains/Sessions/Services/SessionExerciseService.php:28` `add()`, `:53` `update()` -> `SessionExerciseRepository::add()` | |
| Validation | `app/Domains/Sessions/Requests/SessionFormRules.php:95` | `exists:exercise,id` only |

SQL today (one query, measured):

```sql
select "id", "name",
       exists(select * from therapist_exercise_pins
              where exercise.id = therapist_exercise_pins.exercise_id
                and therapist_user_id = ?) as is_pinned
from exercise
where ((is_default = true and is_active = true)
    or (is_default = false and user_id = ?))
  [and name ilike ?]
order by is_pinned desc, name, id
limit 40
```

Both components then remove already-assigned ids in PHP. When editing a row, they re-add the currently selected exercise with `findById($keepExerciseId)`, even if the picker query no longer returns it. This is the correct behaviour for decision 1 and must stay.

Findings that affect Phase 2:

- **F1. The picker currently includes the therapist's own inactive custom exercises.** `physioLibraryBaseQuery` only checks `is_active` for default rows. Resolution rule 1 ("custom: use its own `is_active`") therefore changes picker behaviour for custom exercises too: deactivated customs will stop appearing. I read that as intended; confirm.
- **F2. There is no server-side guard on assignment.** `SessionFormRules` validates only `exists:exercise,id`, and `SessionExerciseService::add()` does not check visibility. A tampered Livewire payload can assign a deactivated exercise, or another therapist's private custom exercise, which is a pre-existing cross-tenant gap. Hiding rows in the picker does not "block new assignment" on its own.
  - Proposal: add an `assertAssignable(therapistUserId, exerciseId)` check. It runs on `add`, and on `update` only when `exercise_id` changes, so editing an existing row that points at a now-deactivated exercise still works (decision 1).
  - Placement constraint: `tests/Unit/Architecture/CrossDomainImportTest.php` fails on new Sessions -> Exercises Service/Repository imports that are not on the frozen allowlist. So the guard should run in the two Filament components, which already import `ExerciseRepository`, before they build `AddExerciseToSessionData`. The Sessions domain stays untouched.

## 2. Every place exercises are listed or selected

| # | Path | Query | Physio-scoped? | Visibility resolver? |
|---|------|-------|----------------|----------------------|
| L1 | Physio library page SSR seed: `app/Filament/Physio/Pages/Exercises.php:108` `mount()` -> `ListExerciseLibraryAction` | `paginateForPhysioTherapist` (`ExerciseRepository.php:332`) | yes | **apply** (status filter becomes effective state) |
| L2 | Physio library JSON: `GET physio.api.exercises` `routes/web.php:105` -> `ExerciseLibraryJsonController` -> `ListExerciseLibraryAction` | same as L1 | yes | **apply** |
| L3 | Physio library stats | `physioLibraryStats` (`:351`) | yes | **apply** (new active-of-total counts) |
| L4 | Physio target-muscle option map | `physioTargetMuscleMap` (`:388`) | yes | **apply only when the status filter is not "all"**. Proposal: options follow the rows the therapist can reach, so it uses the same effective-active predicate as the default Status filter. |
| L5 | Assign picker (section 1) | `paginateOrSearchForPhysioSessionPicker` (`:307`) | yes | **apply, effective active only** |
| L6 | Assign keep-current row | `findById` in both components | n/a | **do not apply** (decision 1) |
| L7 | `listForPhysioTherapistPinAware` (`:287`) | base query | yes | No app callers; used only by `ExerciseRepositoryTest`. Proposal: apply for consistency. |
| L8 | `allOrderedByName` (`:198`) | `select ... from exercise order by name`, **unscoped** | **no** | No callers in `app/`, `routes/` or `resources/`. Dead code; see section 8. Leave alone. |
| L9 | Physio exercise details: `app/Filament/Physio/Pages/ExerciseDetails.php:107` `findForPhysioDetails` + `ExercisePolicy::view` | by id | policy | **Do not apply.** A deactivated default must still open from the library's "Inactive only" view. `ExercisePolicy::isVisibleToPhysioTherapist` keeps gating on the platform `is_active`. |
| L10 | Physio exercise session usage: `ExerciseSessionUsageJsonController` -> `SessionExerciseRepository` | existing session rows | yes | **do not apply** (assigned data) |
| L11 | Session exercise list: `SessionExerciseRepository::listForSession` (`:18`, `with('exercise')`) | assigned rows | n/a | **do not apply** (decision 1) |
| L12 | Patient portal: `PatientPortalRepository.php:84`, `:108` (`sessionExercises.exercise[.documents]`), `Filament/Patient/Pages/CaseDetail.php` | assigned rows | n/a | **do not apply** (decision 1) |
| L13 | Patient reports: `RenderPatientSessionReportAction.php:26`, `RenderPatientCaseReportAction.php:33` | assigned rows | n/a | **do not apply** (decision 1) |
| L14 | Admin library, admin details, admin import/wipe: `paginateForAdminCardList`, `adminLibraryStats`, `idsForAdminWipe`, `searchForAdminWipePicker`, `findForAdminDetails` | platform-wide | admin | **do not apply** (not therapist-scoped by design) |
| L15 | Pin/unpin actions | by id, own custom only | n/a | not affected (defaults cannot be pinned) |

No session copy or duplicate feature and no exercise-template feature exist, so there is no hidden second assignment path. The only `session_exercise` insert is `SessionExerciseRepository::add()` (`:27`).

## 3. Current `is_active` semantics

The task premise that `is_active` applies only to custom exercises is **not quite true today**:

- Custom rows: owner-controlled `is_active`, written by `CreateExerciseAction:42` and `UpdateExerciseAction:48`. The library shows inactive customs, and so does the picker (F1).
- Default rows: `is_active` is an **admin, platform-wide switch**. Admins can write it through the same `UpdateExerciseAction` on the admin panel. `physioLibraryBaseQuery` (`:526-529`), `applyPhysioFilters` (`:557`) and `ExercisePolicy::isVisibleToPhysioTherapist` (`:71-72`) all require `is_active = true` for defaults, so an admin-deactivated default never reaches any physio.
- The physio "Inactive only" filter (`:565`) is restricted to `is_default = false`.
- Local data: 9 default (all active), 3 custom (all active). Production has 1,096 defaults per the brief.

Proposal: keep the admin `is_active` on defaults as an outer gate that sits above the new per-therapist layer. The effective rule becomes:

```
custom  -> exercise.is_active                       (owner only)
default -> exercise.is_active                       (admin gate; false = invisible, never shown)
           AND COALESCE(override.is_visible, profile.default_library_enabled, true)
```

A therapist override cannot resurrect an admin-deactivated default. Physios never write `exercise.is_active` on defaults, per the model.

## 4. Therapist profile table and FK convention

- Table: `therapist_profiles` (`database/migrations/2026_04_29_000001_create_therapist_profiles_table.php`). `user_id` is `unique()` and FKs `users.id`, so a profile maps 1:1 to a user.
- Model: `app/Domains/Therapists/Models/TherapistProfile.php`. **This file is under the protected `app/Domains/Therapists/` path.**
- The codebase uses both FK styles:
  - `therapist_profile_id -> therapist_profiles.id`: `therapist_locations`, `subscription_expiry_whatsapp_deliveries`, `add_validity_days`.
  - `therapist_user_id` / `therapist_id -> users.id`: `therapist_exercise_pins`, `therapist_hidden_templates`, `monthly_neglected_cases_report_deliveries`.
- **Every exercise-scoped table uses `users.id`**, and every Exercises repository method takes `int $therapistUserId` (`auth()->id()`). Confirmed: the new table uses `therapist_user_id -> users.id`.

Proposal for the protected model: do not add `default_library_enabled` to `TherapistProfile::$fillable` or `casts()`. Read and write it through a new Exercises-domain repository with `DB::table('therapist_profiles')`. That follows the existing precedent at `app/Domains/Storage/Repositories/StorageRepository.php:29-91`, which reads and updates `therapist_profiles` the same way. The only new files outside `app/Domains/Exercises` would be the two migrations in `database/migrations/`.

## 5. Status filter default, server and client

The default is `'all'` ("Active + inactive") everywhere. Every location that needs changing:

| Where | File:line |
|-------|-----------|
| DTO default (shared by admin and physio) | `app/Domains/Exercises/DTO/ExerciseLibraryQueryData.php:23` |
| DTO "has filters" check (drives `includeStats`) | `ExerciseLibraryQueryData.php:35` |
| SSR seed (relies on DTO default) | `app/Filament/Physio/Pages/Exercises.php:117-120` |
| JSON controller, physio branch | `app/Http/Controllers/Exercises/ExerciseLibraryJsonController.php:68` |
| JSON controller `includeStats` rule | `ExerciseLibraryJsonController.php:76-77` |
| Alpine state default | `public/js/filament/filament/exercises.js:221` |
| Fetch URL builder | `exercises.js:165` |
| URL state read (fallback) | `exercises.js:578` |
| URL state write (omits default) | `exercises.js:600` |
| Filter chip visibility and label | `exercises.js:622` |
| Chip removal reset | `exercises.js:632` |
| `hasAdvancedFiltersExceptSource` | `exercises.js:853` |
| `clearFilters` | `exercises.js:869` |
| Select markup and option order | `resources/views/filament/physio/pages/partials/exercises-stats-filters.blade.php:40-43` |

Side effects to handle:

- `hasListFilters()` compares against `'all'`. With `'active'` as the new baseline, an unfiltered first page would count as filtered and **stop returning stats**. The physio baseline must be `'active'`; the admin panel must keep `'all'` (admin is out of scope).
- URL state: the default `'active'` is omitted from the URL. `'all'` must be written explicitly as `active_status=all`.
- The "my_inactive" quick filter (`exercises.js:879-880`) already sets `inactive` explicitly and needs no change.
- `tests/Unit/Filament/Physio/ExercisesPageJavascriptTest.php` asserts source strings only. None of them assert `'all'`.

## 6. `ExercisePinOrder` and the pin table shape (precedent)

- `ExercisePinOrder` (`app/Domains/Exercises/Support/ExercisePinOrder.php`) is a static helper with a count per `therapist_user_id` and an `isPinned` exists check. It does not do scoping itself.
- Scoping is done in the repository with `withExists(['pins as is_pinned' => fn ($q) => $q->where('therapist_user_id', $id)])` (`ExerciseRepository.php:542-549`). That produces a correlated `EXISTS` subquery per row, with no join and no N+1.
- Table `therapist_exercise_pins` (`2026_09_19_000003`): `id`, `foreignId('therapist_user_id')->constrained('users')->cascadeOnDelete()`, `foreignId('exercise_id')->constrained('exercise')->cascadeOnDelete()`, timestamps, named unique `therapist_exercise_pins_unique (therapist_user_id, exercise_id)`. It also has a named index on the same two columns, which duplicates the unique index and should not be copied.
- Model `TherapistExercisePin`: `$table`, `$fillable`, and `therapist()` / `exercise()` BelongsTo relations. `Exercise::pins()` is a HasMany.
- A second precedent, `therapist_hidden_templates` (`2026_08_23_000001`), is a per-therapist hide list with `therapist_id -> users` and a unique pair. It has no model and is accessed with `DB::table` in `TemplateRepository.php:203-233`.

The new table follows the pin table: `therapist_exercise_visibility` with `id`, `therapist_user_id -> users` (cascade), `exercise_id -> exercise` (cascade), `is_visible boolean`, timestamps, and named unique `therapist_exercise_visibility_unique (therapist_user_id, exercise_id)`. There is no redundant second index. It gets a `TherapistExerciseVisibility` model and an `Exercise::visibilityOverrides()` HasMany.

## 7. Existing Pest coverage

Assign flow:
- `tests/Unit/Domains/Exercises/Support/ExerciseLibraryResidualsTest.php:88`: picker limit and search, repository level.
- `tests/Feature/Filament/Physio/CaseSessionEmbedTest.php:322`: `availableExercisesForSelect` pin ordering on the `CaseSessionPanel` component.
- `tests/Unit/Domains/Sessions/Actions/AddExerciseToSessionActionTest.php`: 4 service tests. None cover visibility.
- `SessionExerciseLogModal` has no test of its picker. No test covers an assign attempt with a hidden or foreign exercise id.

`is_active` filtering:
- `ExercisesPageTest.php:243`: JSON excludes inactive defaults and other therapists' customs, includes the therapist's own inactive custom.
- `ExerciseRepositoryTest.php:10`: physio base query excludes inactive defaults.
- `ExerciseRepositoryTest.php:59`: physio stats in one query, including the my-inactive count.
- `ExerciseRepositoryTest.php:407`: admin active-status filter.
- `ExerciseLibraryQueryDataTest.php:7`: `activeStatus: 'active'` counts as a list filter. **This will need updating** once `'active'` becomes the physio baseline.

Tests likely to need adjusting in Phase 2 because behaviour intentionally changes:
- `ExercisesPageTest.php:243`: default response becomes active only, so "My Inactive Custom" leaves the default response.
- `ExerciseRepositoryTest.php:59`: stats shape gains default active and total counts.
- `ExerciseLibraryQueryDataTest.php:7`.
- `ExercisesPageTest.php:536`: seeded stats shape.

Architecture guards Phase 2 must satisfy: `CrossDomainImportTest`, `DomainStructureGuardTest`, `InlineStylesGuardTest` (no raw `style=""`), and `UnboundedListCallSiteGuardTest`.

## 8. Unscoped queries over all default exercises

- `ExerciseRepository::allOrderedByName()` (`:198`) loads every exercise row, unscoped. It has **no callers**. Nothing leaks today, but anyone reusing it later would bypass visibility. Proposal: leave it in place and mention it in the final report; delete it only if you approve.
- `adminLibraryStats`, `paginateForAdminCardList`, `idsForAdminWipe` and `searchForAdminWipePicker` are unscoped by design and are admin only.
- Every physio listing method goes through `physioLibraryBaseQuery`. That gives a single choke point, which is the main reason the resolver can live in one place.

## 9. Proposed query strategy

### Resolver

Add one Exercises-domain method that applies the effective-state expression to any `Builder<Exercise>`. It uses only correlated and uncorrelated subqueries, with no JOIN:

```sql
-- effective_active
CASE
  WHEN exercise.is_default = false THEN exercise.is_active
  ELSE COALESCE(
    (SELECT tev.is_visible
       FROM therapist_exercise_visibility tev
      WHERE tev.therapist_user_id = :tid
        AND tev.exercise_id = exercise.id),
    (SELECT tp.default_library_enabled
       FROM therapist_profiles tp
      WHERE tp.user_id = :tid),
    true)
END
```

- **Mode lookup:** the `therapist_profiles` subquery is uncorrelated, so PostgreSQL runs it once per statement as an InitPlan. That avoids a separate PHP round trip and an N+1.
- **Override lookup:** the `therapist_exercise_visibility` subquery is a single-row probe on the unique `(therapist_user_id, exercise_id)` index, the same pattern as the existing `is_pinned` `withExists`. Because the table holds exceptions only, a typical therapist has a handful of rows.
- **No 1,096-row join:** nothing joins the full library to anything per request. Only paginated rows (48) are selected; `COUNT` and stats scan the filtered `exercise` set with an index probe per row, no join.
- **Why not a LEFT JOIN:** a join would make every unqualified column in the existing code ambiguous (`id`, `created_at` used by the `recent` sort, `is_active`), so every select, where and order in the repository would need rewriting. The subquery form is additive.

Usage:

- `selectRaw(<expr> AS is_effectively_active)` on library rows. The presenter emits `is_active` from this value for default rows, so the existing card and `Inactive` badge wiring works.
- `whereRaw(<expr> = true/false)` for the Status filter and the picker.
- Stats: add `COUNT(*) FILTER (WHERE is_default AND <expr>) AS default_active` to the existing single aggregate query. It stays one query.
- `physioLibraryBaseQuery` stays the outer gate: admin-active defaults plus own customs.

I will verify with `EXPLAIN ANALYZE` in Phase 2 against the local DB after seeding about 1,100 defaults and a few overrides inside a rolled-back transaction.

### Writes

- **Single toggle:** upsert or delete one override row.
- **Keep exceptions only:** a row should exist only when `is_visible <> default_library_enabled`. Proposal: when a per-exercise write sets a value equal to the therapist's current mode, delete the override instead of inserting. That stops the table bloating toward one row per exercise.
- **Bulk "selected":** one `INSERT ... ON CONFLICT (therapist_user_id, exercise_id) DO UPDATE` for defaults whose target differs from the mode, plus one `DELETE ... WHERE exercise_id IN (...)` for those equal to it.
- **Bulk "all matching filters":** resolve ids server-side from the same `ExerciseLibraryQueryData` and base query, so the client never sends 1,096 ids and the count in the confirmation modal comes from the same query. Then run the same upsert and delete as `INSERT ... SELECT` over that query, in one transaction. Proposal: when the filter set is the entire default library (no taxonomy or search filter), flip `default_library_enabled` instead and delete conflicting overrides. With no filter applied that is one write, not 1,096.
- **Mode switch:** one `UPDATE therapist_profiles`. Existing overrides are left untouched, so explicit per-exercise choices survive toggling the mode.

### Query-count baseline (before)

Measured inside `myproject-app-1` in a rolled-back transaction, logged in as a local physio:

| Flow | Queries | Detail |
|------|---------|--------|
| Library page initial render (`Livewire::test(Exercises::class)`, component only, excludes Filament panel chrome) | **5** | paginate count, page rows, cover documents eager load, stats aggregate, target-muscle map |
| Assign picker (`paginateOrSearchForPhysioSessionPicker`) | **1** | single select with pin `EXISTS` |

Expected after: library **5** (the resolver is inline subqueries, and the default-active count joins the existing stats aggregate); picker **1**. The picker component's server-side assign guard adds **1** `exists` query per add or change-exercise submit only, not per render.

## 10. Conflicts and decisions needing approval before Phase 2

1. **The settings toggle conflicts with the protected paths.** The Phase 2 brief says to add the "Use the default exercise library" toggle to physio settings. Settings has four tabs (profile, locations, reminders, security), rendered by `resources/views/filament/physio/pages/settings.blade.php` and `physio-settings-*-tab.blade.php`, backed by `ManagesPhysioSettings*`. There is no exercise section. Every placement inside settings requires editing a protected settings view or concern. Options:
   - (a) You authorize a minimal edit to `settings.blade.php`: one new tab entry plus one `@livewire` line for a new, self-contained `PhysioSettingsExerciseLibraryTab` component. No `ManagesPhysioSettings*` or existing tab view changes.
   - (b) Place the toggle on the Exercises page next to the Default library stat card. No protected files are touched, but it is not in settings.

   My recommendation is (a).
2. **Protected `TherapistProfile` model.** I'll use `DB::table('therapist_profiles')` from an Exercises repository (Storage precedent) and not touch the model. The new column migration lives in `database/migrations/`, not under `app/Domains/Therapists/`.
3. **F1: inactive own customs will leave the assign picker.** This follows rule 1. Confirm.
4. **F2: server-side assign guard in the two Filament components.** It closes the tampered-payload gap, including the pre-existing cross-tenant case. Confirm it is in scope.
5. **Admin `is_active` on defaults stays an outer platform gate** (section 3).
6. **Bulk actions on custom rows.** When "Deactivate all matching filters" covers custom rows, write their own `is_active` and write override rows for defaults, so a single bulk action behaves per row type. The confirmation modal states both counts.
7. **"Exceptions only" normalisation** (section 9 writes), including turning a whole-library bulk action into a mode flip.
8. **Interface convention.** Use `app/Domains/Exercises/Interface/{Repositories,Services}/I*.php`, the majority convention (Appointments, Subscriptions, Automation, Core), bound in a new `app/Providers/ExercisesServiceProvider.php` registered in `bootstrap/providers.php`. That follows the dedicated-provider pattern of `CompanyExpensesServiceProvider` and keeps `AppServiceProvider` untouched. Existing `ExerciseRepository` consumers keep resolving the concrete class; only the new visibility pieces are interface-bound.
9. **Summary line under the new default.** Proposal: "Showing X on screen, Y match, Z active of T in library". Here Y is the paginator total for the current filters, Z is effective active (own active customs plus effective active defaults), and T is everything reachable (all own customs plus admin-active defaults).
10. **Test runs.** Your saved preference is to scope test runs to the changed feature, but this brief explicitly asks for two consecutive full-suite runs. I'll follow the brief for this task.
