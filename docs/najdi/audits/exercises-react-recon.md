# Exercises page: React recon (`main` features, React card design)

Phase 1, read-only. Date: 2026-11-20. Branch: `work/from-play`.
Sources: `main` read through `git archive main` into a scratch copy; nothing checked out. React and the API read from the working tree.

**Summary for approval:** every feature you listed from `main` can be built on the existing physio API, with no backend change. The only things not supported are features `main` doesn't have either: a Name Z–A sort, bulk pin, bulk delete, and tab counts that follow the active filters. Open questions are in §9.

---

## 1. `main`: physio exercises page

| Piece | Path on `main` |
|---|---|
| Page class | `app/Filament/Physio/Pages/Exercises.php` (+ `Concerns/HandlesPhysioExerciseWrite.php`) |
| Blade | `resources/views/filament/physio/pages/exercises.blade.php`; partials `exercises-stats-filters`, `exercises-bulk-confirm`, `create-exercise-modal`, `exercise-form-modal`; `physio/partials/exercises-js.blade.php` |
| JS | `public/js/filament/filament/exercises.js`, `public/js/filament/shared/exercise-library-list.js` |
| CSS | `public/css/filament/Physio/Pages/exercises.css`, `public/css/filament/shared/exercises-library.css` |
| Data | `ExerciseLibraryJsonController`, `ListExerciseLibraryAction`, `ExerciseRepository`, `ExerciseLibraryQueryData`, `ExerciseLibraryRowPresenter` |
| Strings | Hard-coded English; no lang keys |

### Controls

| Control | Options / default | Behaviour |
|---|---|---|
| H1 "Exercises" + intro "Manage your exercise library and assign to patients." | — | — |
| "New exercise" (primary) | — | Opens create **modal** (draft autosave) |
| Kebab "Exercise actions" | "Manage library" | Links to Settings `?section=exercises` |
| Source tabs (`role=tablist`) | All · N / My exercises · N / Default library · N; default `all` | Sets `library_source`, refetches. Counts are library-wide (see §5) |
| Grid / Table icon buttons | default grid | Client only, not persisted |
| "Filters" toggle | dot when advanced filters set | Only visible ≤1024px; form collapsed there |
| Search | placeholder "Search exercises"; 200ms + 350ms debounce | Server matches `name` or `equipment_needed`, min 2 chars |
| Body area | placeholder "Body area", "" = all | Clears an invalid target muscle |
| Target muscle | placeholder "Target muscle", narrowed by body area | — |
| Difficulty | placeholder "Difficulty" | Options sorted alphabetically by slug |
| Status | **Active only** (default) / Active + inactive / Inactive only | `active_status` |
| Sort | **Name A–Z** (default) / Difficulty / Recently added | Pinned rows always first. "Difficulty" sorts the slug alphabetically (advanced < beginner < expert < intermediate), not by rank |
| "Select" / "Done selecting" | — | Cosmetic: checkboxes are always visible on cards the user can toggle; turning it off clears the selection |
| Active filter chips + "Clear all" | — | Each chip removes its filter |
| Bulk toolbar (fixed bottom end, when ≥1 selected) | "Activate" (if any selected is inactive), "Deactivate" (if any active) | No confirmation; toast "N exercises activated/deactivated." |
| Bulk "… all matching filters" | modal with preview count | **Unreachable on `main`**: nothing calls `openFilterBulkConfirm` |
| Card | cover or play glyph; badge Library/Mine; target muscle (click filters) · body area; name; **5 dots + difficulty label**; "Inactive" text | — |
| Card actions | Default card: footer "Deactivate/Activate" button + eye "View". Own card: "Edit" + eye "View" + ⋯ menu (Pin/Unpin, Activate/Deactivate) | Delete only on the details page |
| Table view | same data; status column "Active/Inactive"; `min-width:52rem`, scrolls sideways | — |
| Pagination | 48 per page, IntersectionObserver infinite scroll **and** a "Load more" button | — |
| URL state | **Yes**: `q`, `library_source`, `active_status`, `body_area`, `target_muscle`, `difficulty`, `sort` via `replaceState`, defaults omitted | View mode and selection not in URL |
| View / create / edit | View = details page; create and edit = modals | — |

Difficulty dots: five 7px dots, gap 4px, off `#d0d5dd`, on `#1a6b9e`; rank map `beginner 1, easy 2, intermediate 3, advanced 4, expert 5`; unknown = 0 lit, label still shown; dots `aria-hidden`.

Inactive cards: solid border, bg `#f8fafc`, image/text opacity 0.72. "Inactive" is text, not a badge.

States: loading overlay "Loading exercises…"; no matches "No exercises found" / "Try changing your search or filters to see more exercises." + "Reset filters"; empty library "No exercises found" / "Create your first exercise using the New Exercise button."

Responsive: grid 1 → 2 cols at 720px → 4 at 1100px; filters collapse behind "Filters" ≤1024px; table scrolls sideways.

`main` bugs noted, for context only: pin count isn't seeded on load, so the limit hint is wrong until the first toggle; and a rejected pin isn't rolled back on the client.

## 2. React: current page

| Piece | Path |
|---|---|
| Route | `resources/js/spa/router.tsx:147` `/physio-dashboard/exercises` (details `:146`; admin `:100`) |
| Page | `pages/physio/Exercises.tsx` → `pages/shared/exercises/ExercisesPage.tsx` (636 lines, `panel="physio"`). **Shared with admin** (`pages/admin/Exercises.tsx`, `panel="admin"`) |
| Children | `Page`/`PageHeader`, `FilterBar`, `FilterSelect`, `SegmentedControl`, `MediaCard`, `DataTable`, `DropdownMenu`, `ConfirmModal`, `FormModal` + `ExerciseFormFields.tsx`, `HoverPlayCover`, `ExerciseCoverPlaceholder`, `EmptyState`, `ErrorState`, `PageSkeleton`, `Tooltip`, `Badge`, `Checkbox` |
| Hooks / API | `lib/api/physio/exercises.ts`: `usePhysioExercises` :113, `useTogglePhysioExercisePin` :189, `useSetPhysioExercisesActive` :242, `usePreviewPhysioExercisesActive` :257, `useSetMatchingPhysioExercisesActive` :267; `lib/api/shared/exercises.ts` `useFetchExercise`; `useDebouncedValue` (300ms) |
| Translations | `lang/{en,ar}/physio.php` `physio.exercises.*` (en :267-326), `physio.exercise_visibility.*`, `kit.filter_bar.*`. Unused keys already present: `sort`, `name_a_z`, `recently_added` |
| State | All `useState`. **Nothing in the URL** except `?exercise=` on the View link |

Controls today (physio):
- "New exercise" → create `FormModal`. Kebab "Exercise actions" → "Manage library".
- Search (FilterBar, 300ms debounce).
- "Library source" `FilterSelect`: All · N / My exercises · N / Default library · N.
- "Body area" (also clears muscle) and "Target muscle" (narrowed by body area). These have **static labels** above the select that repeat the placeholder; they aren't floating.
- "Clear" when filtered.
- Grid/Table `SegmentedControl` ("Exercise layout", radios).
- Card checkbox (always visible when `can_toggle_active`). Bulk toolbar "Selected exercises": "Deactivate" and "Deactivate all matching filters" (with preview count + confirm). Bulk **activate exists in the modal code but nothing opens it**.
- "Load more" pagination.
- Empty state with "Reset filters".
- Difficulty, Status and Sort controls exist **only for admin**. Physio sends `difficulty: ''`, `active_status: 'active'`, `sort: 'name'` on every request.

## 3. Side by side

| `main` feature | React | Missing / different |
|---|---|---|
| Source tabs with counts | Select "Library source" with counts | Tabs; counts read 0 when filtered (bug, §5) |
| Search | Yes | — |
| Body area / Target muscle | Yes | Drop the duplicate labels |
| Difficulty filter | No (admin only) | Add |
| Status filter (Active only default) | No (locked to active) | Add |
| Sort (Name A–Z / Difficulty / Recently added) | No | Add |
| Filter state in URL | No | Add |
| Active filter chips | No ("Clear" only) | Brief asks for "Clear filters" link only; chips not requested |
| Select mode | Checkboxes always on | Gate checkboxes behind "Select" (brief), Cancel/Escape |
| Bulk Activate / Deactivate selected | Deactivate only | Add Activate |
| Bulk "all matching filters" | React has Deactivate (reachable) | `main` can't reach it. Keep React's (rule 7) |
| Difficulty 5 dots + label | No (difficulty only inside the meta line) | Add |
| Labelled Deactivate/Activate button | Icon only (Ban / CircleCheck) | Labelled button |
| Pin | Corner **and** footer | One, in the corner |
| Inactive look | "Inactive" warning badge | Add muting |
| View / Edit | Icon buttons in footer | Keep, with labels/tooltips |
| Table view | `DataTable` | See §9 Q1 (`RecordTable`) |
| Infinite scroll + Load more | Load more | Infinite scroll not requested; keep Load more |
| Loading / empty / no results / error | Skeleton, EmptyState, ErrorState | Copy per brief |

## 4. API support per missing feature

All under `GET /api/physio/exercises` (`PhysioExerciseController@index`, no FormRequest; unknown values fall back silently):

| Feature | Endpoint / params / fields | Verdict |
|---|---|---|
| Source tabs | `library_source=all\|mine\|default`. **The URL value is `default`, not `library`**: the brief's `?source=library` must map to API `default` | supported |
| Tab counts | `stats {total, myCustom, defaultLibrary, …}`; sent on unfiltered page 1 **or when `with_stats=1`** | supported (send `with_stats=1`) |
| Difficulty filter | `difficulty=<slug>`; options in `catalog.difficulties` / `filterOptions.difficulties` | supported |
| Status filter | `active_status=active\|all\|inactive` (default active) | supported |
| Sort | `sort=name\|difficulty\|recent` (default name, pinned first) | supported. Name Z–A: **not supported** (and not on `main`) |
| URL state | client only | supported |
| Difficulty dots | card field `difficulety_klevel` (sic); rank map client side, as on `main` | supported |
| Labelled activate/deactivate | `POST /exercises/{id}/active {is_active}`; `can_toggle_active` | supported |
| Pin | `POST /exercises/{id}/pin` (toggle, max 15, 422 at limit); `can_pin`, `is_pinned`, `pinned_count` | supported |
| Bulk activate/deactivate selected | `POST /exercises/active {ids[], is_active}` (max 1000) | supported |
| Bulk all matching filters | `POST /exercises/active/preview` + `/active/filter` | supported (already used) |
| Bulk pin / bulk delete | none | not supported without backend change. `main` doesn't have them either |
| Inactive state | `is_active` (effective for this therapist) | supported |
| Pagination | `page`, `meta.has_more` (48/page) | supported |
| Edit / View visibility | `can_edit`; View is navigation | supported |

Search matches name and equipment only, on both `main` and React. That's unchanged.

## 5. Tab counts

- Source: `ExerciseRepository::physioLibraryStats()`. `total` = admin-active defaults + all own rows. `defaultLibrary` = admin-active defaults (ignores this therapist's hide overrides). `myCustom` = own rows, any status.
- **Library-wide on `main` too**: they ignore search, filters, status and source.
- API: returned only when `page=1` with no list filters, **or** when `with_stats=1` is sent (controller :82-83). React never sends `with_stats`, and `ExercisesPage.tsx:408-410` falls back to `|| 0`. From reading the code (not run), any filter seems to make the select read "All · 0 / My exercises · 0 / Default library · 0". **Fix in Phase 2 (client only):** keep the last stats received and send `with_stats=1` on page 1 so the counts are always present.

## 6. Card footer today (`ExercisesPage.tsx:214-292`, `MediaCard.tsx`)

| Icon | Shown when | Does |
|---|---|---|
| Eye (View) | always | `ButtonLink` to `/physio-dashboard/exercises/details?exercise=<id>` |
| SquarePen (Edit) | `can_edit` | `GET /api/physio/exercises/{id}` → edit `FormModal` → `PUT /api/physio/exercises/{id}` |
| Pin / PinSolid | `can_pin` | `POST /api/physio/exercises/{id}/pin` (optimistic reorder) |
| Ban / CircleCheck | `can_toggle_active` | `POST /api/physio/exercises/{id}/active {is_active}`; label "hide/show" for library rows |

The footer is hidden while anything is selected.

**Why pin appears twice:** the corner pin is `overlayEnd={pinCorner(own)}` (:294-321, :510) and the footer pin is in `rowActions` (:255-271). Both call `togglePin`. No comment or doc explains the duplication. Most likely the footer pin came first, because the **table view's actions column reuses `rowActions`** and needs it; the corner was added later. Phase 2 removes the footer pin from the grid and keeps it in the table row actions (the table has no image corner).

## 7. Placeholder image

`components/common/ExerciseCoverPlaceholder.tsx:3`: a single static asset `/Images/exercise-cover-placeholder.jpg` (`public/Images/exercise-cover-placeholder.jpg`). No hashing, no per-body-area choice. Alt text "No cover image". Real covers use `cover_url` (presenter, `ExerciseImageStorage::cachedListCoverUrl`) through `HoverPlayCover`.

## 8. Tests pinning the current React layout

`resources/js/spa/pages/shared/exercises/ExercisesPage.test.tsx`:
- :64 exact params `{page, q, library_source, body_area, target_muscle, difficulty, active_status, sort}`. Breaks when `with_stats` is added.
- :65, :82-83, :92 `byLabel('Library source')`. Breaks with tabs.
- :66-68 meta text 'Quadriceps · Knee · Easy', 'Mine', 'Library'.
- :74-76 placeholder `img[src=…]` count 2.
- :85-87 `byLabel('Body area')`. :90-93 `/^Clear( filters)?$/`. :99 'Load more'.
- :109-113 create; :136-140 `button 'Edit Wall squat'`.
- :152 `button 'Deactivate Bridge'`.
- :156 `button 'Pin exercise: Wall squat'` (matches the corner first; survives).
- :168-178 checkbox 'Select Wall squat', toolbar 'Selected exercises', 'Deactivate', 'Deactivate all matching filters', preview body. Breaks if checkboxes need "Select" first.
- :184 `radio 'Table'`. :189 empty copy.
- :226-259 admin assertions. **Must keep passing**: the page is shared.

Other affected code: `ExercisePicker.tsx` and `CreateExerciseModal.tsx` (session) reuse `PhysioExerciseFilters` and the same endpoint, so the type must stay compatible. `/home/user/playwright-verify/exercise-edit-click.mjs` clicks `button:has-text("Edit")`.

Pest (backend, unchanged): `PhysioSubscriptionAndExercisesTest`, `PhysioExerciseFilterVisibilityTest`, `AdminExercisesTest`, `ExerciseRateLimitTest`.

## 9. Risks and open questions

1. **Table component**: the brief says "use the existing `RecordTable`, so it becomes cards below 1024". The exercises table is `DataTable`. `RecordTable` is the health-profile records table (`components/common/RecordTable.tsx`), built for that data. Switch to `RecordTable`, or keep `DataTable` and add the below-1024 card fallback? Proposal: keep `DataTable` and show the grid cards below 1024.
2. **`?source=library`** vs API `library_source=default`: map in the client. Fine?
3. **Meta line already contains difficulty** ("Quadriceps · Knee · Easy"). With the new dots line, difficulty shows twice. Brief D1 says keep the meta line exactly; D2 adds the line. Proposal: drop difficulty from the meta line (muscle · body area, as on `main`).
4. **Difficulty sort is alphabetical by slug** on the server (advanced, beginner, expert, intermediate). Shown as is; fixing it is backend.
5. **Pin is only for own exercises** (`can_pin`). Library cards get no pin control, as today.
6. **Admin shares `ExercisesPage.tsx`.** All changes are scoped to `panel="physio"`. Admin's Difficulty/Status/Library type selects and summary strip stay as they are. Alternative: split the physio page into its own component. Proposal: split only if the shared file goes past ~700 lines.
7. **Grid breakpoints**: the brief says 1/2/3/4/5 at 640/1024/1280/1536; `main` uses 1/2/4 at 720/1100. Following the brief.
8. **Filters sheet**: no common `Sheet` wrapper. `FilterBar` already opens a bottom `Drawer` on phones. Reuse it, below 768.
9. **Filter chips** from `main` are not in the brief. Proposal: leave them out ("Clear filters" link only).
10. **Infinite scroll** from `main` is not in the brief. Keep "Load more".
11. **"Deactivate all matching filters"** stays (existing React feature); bulk "Activate all matching" would be new UI on an existing endpoint. Add it next to it? Proposal: yes, shown when Status is Inactive or All.
12. **Debounce**: React 300ms vs `main` 200+350ms. Keep 300ms.
13. Pin limit: show the 422 "at most 15" error as a toast and roll back the optimistic flip (React's `useTogglePhysioExercisePin` already reorders optimistically; verify the rollback in Phase 2).
14. The `main` difficulty catalog JSON (`database/data/exercise-difficulty-levels.json`) was not in the extracted paths. React uses the API `catalog.difficulties`, so no impact.

## 10. Follow-ups logged (decided 2026-11-20, out of scope for this port)

| # | Kind | Item |
|---|---|---|
| F1 | Backend follow-up | `sort=difficulty` orders by the raw slug alphabetically (`NULLIF(difficulety_klevel,'') ASC`), so "advanced" sorts before "beginner". The Difficulty sort option is left out of the React page until the server sorts by rank. |
| F2 | Verification | "Counts read 0 when filtered": result of running it is recorded below in §11. |

## 11. Phase 2 decisions (approved 2026-11-20)

Table stays `DataTable`, with grid only below 1024 (switch hidden). URL uses the API names, with `source=all|mine|default` and defaults omitted. Difficulty is removed from the meta line. "Activate all matching filters" is added, shown only when Status is Inactive or All. The physio page is split from the shared page, and admin is untouched. Sort is Name A–Z and Recently added only. Status is Active only (default), All or Inactive only. Checkboxes appear only in Select mode. Pin is in the grid card's corner only (it stays in the table row actions), with rollback on 422. "Activate" and "Deactivate" wording is used on every card. Filter chips and infinite scroll are out. Debounce stays at 300ms.
