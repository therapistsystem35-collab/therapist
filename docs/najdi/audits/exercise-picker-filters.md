# Add exercise picker: body area + target muscle filters (Phase 1 recon)

Status: read-only. No code changed. DB access was SELECT only, in a read-only transaction, on the local DB. No staging access.

Scope: the "Add exercise" combobox in `resources/views/filament/physio/patients/sessions/partials/add-session-exercise-modal.blade.php`, backed by `SessionExerciseLogModal`. Filters combine with the existing text search. The column name `target_munscle` stays as is.

## 1. Where the filters plug in

### Current chain

| Step | File:lines | What it does |
|---|---|---|
| Client search | `add-session-exercise-modal.blade.php` `queueSearch()` → `loadOptions(q)` (Phase 2 code) | Debounced 300 ms, request sequence number, calls `$wire.searchSessionExerciseOptions(q)` |
| Livewire entry | `SessionExerciseLogModal.php:211-222` `searchSessionExerciseOptions(string $search)` | Stores `$this->exercisePickerSearch`, returns `[{id, name}]` |
| Assigned exclusion + "keep" | `SessionExerciseLogModal.php:171-206` `availableExercisesForSelect()` | Calls the repo, then filters out ids already in the session **in PHP, after the query** |
| Initial render | `:162-165` `getAvailableExercisesForCreateProperty()` | Same method; feeds the `@js(...)` initial `options` |
| Query | `ExerciseRepository.php:286-310` `paginateOrSearchForPhysioSessionPicker($therapistUserId, $search, $limit)` | `physioLibraryBaseQuery` (therapist scope) → `whereEffectiveActive` → pinned flag → `name ilike` when `strlen >= 2` → `orderByDesc(is_pinned)`, `name`, `id` → `limit` (40, clamped 1-100) |

### Proposal

**Repository.** Add two optional string params to `paginateOrSearchForPhysioSessionPicker`: `$bodyArea = ''` and `$targetMuscle = ''`. Apply them **after** `physioLibraryBaseQuery` + `whereEffectiveActive` and **before** the order/limit, as plain `where` clauses:

```
if ($bodyArea !== '')     $builder->where('body_area', $bodyArea);
if ($targetMuscle !== '') $builder->where('target_munscle', $targetMuscle);
```

This keeps every existing guarantee:
- **Therapist scoping:** the filters only narrow the scoped base query (`:294`). They add no `orWhere` at the top level, so they cannot widen it. (The base query wraps its own OR in a closure, `:589-599`.)
- **Effective-active:** unchanged (`:297`).
- **Pinned ordering and the 40 cap:** unchanged (`:304-309`). The filters run inside the same `limit`, so the cap applies to the filtered set. That is the point: the filtered list reaches exercises beyond the unfiltered top 40.
- **`isAssignableByPhysio`:** shares the same base + active scope (`:457-462`), so anything the filtered picker offers still passes the server guard on save.

Do **not** reuse `applySharedSearchAndTaxonomyFilters` (`:647-673`). It takes an `ExerciseLibraryQueryData`, also searches `equipment_needed` (the picker searches `name` only), and adds a difficulty filter. Copy only its two exact-match lines, so the picker's search semantics don't change.

**Component.** Add two public string props, `exercisePickerBodyArea` and `exercisePickerTargetMuscle` (default `''`), next to `exercisePickerSearch` (`SessionExerciseLogModal.php:70`). Then:
- `searchSessionExerciseOptions(string $search = '', string $bodyArea = '', string $targetMuscle = '')` stores all three.
- `availableExercisesForSelect()` passes the two new props to the repo.
- `resetCreateExerciseForm()` (`:287-298`) clears the two props along with `exercisePickerSearch`.
- **Validate inputs:** accept a value only if it is in the option lists from §1 (Filter option source below); otherwise treat it as `''`. This stops a forged value from causing anything worse than an empty list, but it is still cheap and keeps the props clean.

**Assigned-exercise exclusion.** Unchanged, but note a **pre-existing gap the filters make more visible**. The exclusion runs in PHP after `limit 40` (`:186-193`), so the picker shows `40 − (assigned ones inside the top 40)` rows, and assigned rows still consume the cap. With a narrow filter this can leave a short or empty list even though more matching exercises exist. Recommendation: move the exclusion into SQL (`whereNotIn('exercise.id', $assignedIds)` before the limit) as part of the same change. This is low risk and keeps the "keep this id" branch for edit mode intact.

**Client (Phase 2 code).**
- `loadOptions(q)` sends `(q, bodyArea, targetMuscle)`. A filter change calls `cancelPendingSearch()` then `loadOptions(this.query)` directly (no debounce needed for a select).
- The existing sequence number already drops stale responses.
- The `session-exercises-changed` reload should keep the current filters.
- The selection keeps surviving a filter change: Phase 2 stores the label apart from `options`, so filtering away the selected exercise does not clear it.

**Filter option source.** Build the options from the therapist's **actual** data, not from the JSON catalogs. The data contains values that are not in the catalogs (§2), and an exact-match filter on catalog values would hide those rows. `ExerciseRepository::physioTargetMuscleMap($therapistUserId, $activeStatus)` (`:390-…`) already returns a distinct, therapist-scoped `body_area → [target_munscle…]` map. The Exercises page uses it for its dependent filters (`ListExerciseLibraryAction.php:90-93`, `Exercises.php:142`). Call it with the "active" status so the options match what the picker can return.
- **To confirm in Phase 2:** that `applyPhysioActiveStatus(…, 'active')` is the same predicate as `whereEffectiveActive`.
- Labels: `ExerciseBodyAreas::label()` / `ExerciseTargetMuscles::label()` (`ExerciseJsonCatalog.php:25-34`), so `lower_back` shows as "Lower Back" and `jaw_tmj` as "Jaw / TMJ".
- Compute the map once, on mount or as a computed property. It is small (distinct pairs), and it does not depend on the search text.

## 2. Values in the DB (local, SELECT only)

Local `exercise` table: **17 rows** (8 default, 9 custom). The JSON catalogs hold 36 body areas (`database/data/exercise-body-areas.json`) and 70 target muscles (`database/data/exercise-target-muscles.json`).

`body_area` (8 distinct):

| value | rows | in catalog |
|---|---|---|
| lower_back | 4 | yes |
| shoulder | 4 | yes |
| core | 2 | yes |
| hip | 2 | yes |
| knee | 2 | yes |
| **Shoulder** | 1 | **no** (case variant of `shoulder`) |
| ankle | 1 | yes |
| **thoracic** | 1 | **no** |

`target_munscle` (14 distinct): quadriceps 2, rotator_cuff 2, transverse_abdominis 2, then 1 each of **Rhomboids** (not in catalog; case variant), calves, erector_spinae, glutes, gluteus_maximus, gluteus_medius, hamstrings, obliques, rhomboids, **shoulders** (not in catalog), upper back.

**"Not specified": 0 rows for both columns, and 0 NULL or blank.** The form option "Not specified" (`ExerciseFormRules::NOT_SPECIFIED`, `:36`) is stored as **NULL** by `ExercisePayloadNormalizer` (`:41`, `:67`), never as text. In a filter, "Not specified" therefore means `IS NULL`. I found no literal `'Not specified'` rows (case-insensitive check).

The non-catalog values come from the "Query Measure Default…" test row (`Shoulder`, `Rhomboids`) and the "Demo Analytics" seed rows (`thoracic`, `shoulders`).

### Are the filters useful with this data?

**Locally, no.** All 17 exercises fit inside the 40 cap, most filter values match 1-2 rows, and the text search already finds everything.

**The feature pays off only with a library bigger than 40**, where it is the only way to browse past the cap without knowing a name. Before building, run the same two `GROUP BY` queries on staging to see:
- the size of the library;
- how many rows are NULL. Those rows disappear under any filter; consider a "Not specified" option mapped to `IS NULL`.
- how many case/legacy variants exist (`Shoulder` vs `shoulder`).

If staging has variants, do one of these:
- (a) match case-insensitively: `lower(trim(col)) = lower(?)`, with options de-duplicated the same way; or
- (b) clean the data in a separate, reviewed migration.

(a) is safer for this feature. (b) touches real data and needs its own approval.

## 3. Smallest UI

Two native `<select>`s in one row, inside the existing search block (`.at-template-combobox__search`), above the search input:

```
[ All body areas ▾ ] [ All muscles ▾ ]
[ Search exercises by name…        ]
  - list -
```

- **Native `<select>`** gives the best mobile behaviour: OS picker, no extra Alpine dropdown inside the dropdown. It is styled with the existing `tm-input` class, like the other modal fields.
- **Dependent muscles:** when a body area is chosen, the muscle select lists only that area's muscles from the map. If the chosen muscle is no longer valid it resets to "All muscles". With no area chosen, it lists all muscles (de-duplicated).
- **Clear:** a small text button "Clear filters" (`tm-btn tm-btn--ghost`-style) shown only while a filter is active. The empty-state text (`add-session-exercise-modal.blade.php` "No exercises match that name.") becomes "No exercises match these filters." when a filter is set.
- **Keyboard:** the selects stay inside the combobox root, so the existing `click.outside` and `keydown.escape.window` handlers keep working. Phase 2's `keydown.enter.prevent` sits on the search input only; Enter on a select does not submit in browsers.
- **Draft:** the fieldset's `x-on:change` draft save (`:21-22`) will fire on filter changes. That is harmless, since the draft field list does not include the filters. Do not add them to the draft.

CSS: add to `public/css/filament/Physio/Patient/assigned-templates.css`, the file that already owns `.at-template-combobox__*` and is loaded by the case page (`cases/detail.blade.php:19`). Use BEM children of the existing block, no Tailwind utilities:

```
.at-template-combobox__filters        { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; margin-bottom: 8px; }
.at-template-combobox__filter         { min-width: 0; }               /* lets long labels truncate */
.at-template-combobox__filters-clear  { grid-column: 1 / -1; justify-self: start; }
@media (max-width: 480px) { .at-template-combobox__filters { grid-template-columns: 1fr; } }
```

Plus dark-mode rules next to the existing ones (`:485-540`), if `tm-input` does not already cover selects in dark mode (to check visually).

Mobile: at ≤767px the panel is already a fixed bottom sheet capped at `min(24rem, 100dvh − 8rem)`, with a flexible list (`:452-466`). The filters add one row (two rows at ≤480px), taking about 50-100px from the list. Acceptable, but verify on a 360×640 viewport that at least 3 options stay visible. If not, collapse the filters behind a "Filters" toggle at ≤480px.

## 4. Open points for Phase 2

1. Do you want a "Not specified" option (`IS NULL`)?
2. Case-insensitive matching (a) now, or exact match and a separate data cleanup?
3. Move the assigned-exercise exclusion into SQL in the same change? (Recommended.)
4. Tests to add: filter narrows within therapist scope and never shows another therapist's private exercise; filter + search combine (AND); filters reach an exercise beyond the unfiltered top 40; assigned exercises excluded under a filter; forged filter value yields an empty or unfiltered list, not an error; `resetCreateExerciseForm` clears the filters.
