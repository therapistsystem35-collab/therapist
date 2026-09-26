# Exercises Page UX Recon

Date: 2026-09-26
Scope: Physio panel `/physio-dashboard/exercises` and `/physio-dashboard/exercises/details?exercise={id}`.

## Findings

### EX-001
Severity: high
File and line: `app/Filament/Physio/Pages/Exercises.php:105`, `resources/views/filament/physio/pages/exercises.blade.php:7`, `resources/views/filament/physio/pages/exercises.blade.php:114`, `resources/views/filament/physio/pages/exercises.blade.php:123`, `resources/views/filament/physio/pages/exercise-details.blade.php:28`, `app/Filament/Physio/Pages/ExerciseDetails.php:97`

What is happening: The index is a Filament `Page` Livewire component seeded by `ListExerciseLibraryAction`; the card grid is an Alpine island under `wire:ignore`. The backing view is `resources/views/filament/physio/pages/exercises.blade.php`, with stats/filters in `resources/views/filament/physio/pages/partials/exercises-stats-filters.blade.php`. The detail view is `app/Filament/Physio/Pages/ExerciseDetails.php` and `resources/views/filament/physio/pages/exercise-details.blade.php`, with attachments in `resources/views/filament/physio/pages/partials/exercise-details-gallery.blade.php`.

Why it is wrong: This is not wrong by itself, but it means Phase 2 fixes must update both the server seed/JSON path and the Alpine client; Livewire `#[Url]` attributes alone will not bind the current client-side filters because those filter properties live in Alpine, not the Livewire component.

Proposed fix: Add any new list state to the DTO/controller/repository and to `public/js/filament/filament/exercises.js`; for URL state, either promote filter state to Livewire properties or synchronize Alpine state with `history.replaceState` and initial URL parsing.

### EX-002
Severity: medium
File and line: `app/Domains/Exercises/Actions/ListExerciseLibraryAction.php:37`, `app/Domains/Exercises/Repositories/ExerciseRepository.php:333`, `app/Domains/Exercises/Repositories/ExerciseRepository.php:524`, `app/Domains/Exercises/Repositories/ExerciseRepository.php:542`, `app/Http/Controllers/Exercises/ExerciseLibraryJsonController.php:47`

What is happening: Listing flows controller/page -> `ListExerciseLibraryAction` -> `ExerciseRepository` -> Eloquent. Existing search, library source, status, body area, and difficulty filters are applied in SQL before pagination. The JSON endpoint builds the same DTO for append/refetch requests.

Why it is wrong: The current implementation is good for existing filters, but the target muscle badge is displayed without a matching filter parameter in `ExerciseLibraryQueryData`, controller parsing, or repository filtering.

Proposed fix: Add `targetMuscle` to `ExerciseLibraryQueryData`, parse `target_muscle` in `ExerciseLibraryJsonController`, and add `where('target_munscle', $targetMuscle)` to `applySharedSearchAndTaxonomyFilters()`.

### EX-003
Severity: medium
File and line: `resources/views/filament/physio/pages/partials/exercises-stats-filters.blade.php:11`, `app/Domains/Exercises/Repositories/ExerciseRepository.php:354`, `app/Domains/Exercises/Actions/ListExerciseLibraryAction.php:82`

What is happening: The four stat cards render from `libraryStats` plus `libraryMeta.total`. `physioLibraryStats()` uses one aggregate query for total/default/my active/my inactive, then `ExercisePinOrder::countForTherapist()` adds a second count query even though pinned count is not displayed in the four cards. The matching-filter count comes from the paginator total, which costs the normal pagination count query.

Why it is wrong: Three cards are redundant when there are no filters, and each initial render or first unfiltered JSON load with stats costs the list page query, pagination count, one aggregate stats query, and one pin count query.

Proposed fix: For P5, remove the redundant total/matching cards, stop requesting stats for counts that are no longer displayed, and keep the match count in the summary line from paginator metadata.

### EX-004
Severity: medium
File and line: `app/Domains/Exercises/DTO/ExerciseLibraryQueryData.php:12`, `app/Filament/Physio/Pages/Exercises.php:44`, `public/js/filament/filament/exercises.js:4`

What is happening: The per-page value is defined in the DTO as `36`, copied into the Livewire page constant, and duplicated in the physio JS as `EXERCISE_PAGE_SIZE = 36`.

Why it is wrong: Raising page size requires changing multiple locations or the initial seed and subsequent JSON requests can diverge.

Proposed fix: Change the DTO default to `48`, change the JS constant to `48`, and keep the page class using the DTO constant.

### EX-005
Severity: high
File and line: `resources/views/filament/physio/pages/exercises.blade.php:210`, `public/js/filament/filament/exercises.js:438`, `public/js/filament/shared/exercise-library-list.js:180`, `public/js/filament/shared/exercise-library-list.js:185`, `resources/views/filament/physio/pages/exercises.blade.php:124`

What is happening: The Load more control is a `<button type="button">`, not an anchor or `wire:navigate` link. The grid is inside `wire:ignore`, so Livewire is not morphing the card DOM. No page-changing key is present on the container. The append path fetches JSON, concatenates rows, then calls `sortExercisesByName()` over the full loaded list.

Why it is wrong: The likely confirmed contributor is client-side reordering after append: new rows are concatenated and then the entire list is reassigned in sorted order, causing Alpine's keyed `x-for` to move many existing card nodes while focus remains on the button below the grid. That can produce a browser scroll adjustment that looks like a jump. I did not find explicit `scrollTo(0, 0)` or navigation in the load-more path.

Proposed fix: Preserve append order from the server for load-more, or guard scroll position around append. Add a stable DOM key attribute on the rendered card as requested, even though Alpine already has `:key="exercise.id"`.

### EX-006
Severity: medium
File and line: `resources/views/filament/physio/pages/partials/exercises-stats-filters.blade.php:54`, `resources/views/filament/physio/pages/partials/exercises-stats-filters.blade.php:62`, `resources/views/filament/physio/pages/partials/exercises-stats-filters.blade.php:70`, `resources/views/filament/physio/pages/partials/exercises-stats-filters.blade.php:79`, `database/migrations/2026_04_29_000022_create_exercise_table.php:30`

What is happening: Wired filters are Library source (`is_default` plus therapist `user_id`), Status (`is_active`, with inactive scoped to custom rows), Body area (`body_area`), Difficulty (`difficulety_klevel`), and search over `name`/`equipment_needed`. `name` is indexed; `body_area,target_munscle` has a composite index; `difficulety_klevel`, `is_active`, `is_default`, `user_id`, and `equipment_needed` are not individually indexed in this migration.

Why it is wrong: Current target muscle filtering can use the existing composite index well when body area is also set, but target-only filtering may not use the composite index efficiently depending on PostgreSQL planning.

Proposed fix: If P1 includes target-only filtering at library scale, consider an index on `target_munscle` or a composite matching the final query predicates after checking `EXPLAIN`.

### EX-007
Severity: medium
File and line: `database/migrations/2026_04_29_000022_create_exercise_table.php:22`, `database/migrations/2026_04_29_000022_create_exercise_table.php:23`, `database/migrations/2026_04_29_000022_create_exercise_table.php:25`, `app/Domains/Exercises/Requests/ExerciseFormRules.php:50`, `app/Domains/Exercises/Support/ExerciseTargetMuscles.php:11`, `app/Domains/Exercises/Support/ExerciseBodyAreas.php:13`

What is happening: Target muscle, body area, and equipment are nullable strings on `exercise`. Target muscle and body area use JSON catalog helpers for validation/options, not relations or database enums. Equipment is free text and also searched with `ILIKE`.

Why it is wrong: There is no relational hierarchy between body area and target muscle in schema. A dependent target-muscle filter can only be derived from existing exercise rows or from a new mapping table/catalog.

Proposed fix: For P1, derive dependent target options from distinct visible rows in SQL, scoped by body area and physio visibility. Defer a formal hierarchy table unless product needs canonical body-area-to-muscle mapping independent of current records.

### EX-008
Severity: medium
File and line: `public/js/filament/filament/exercises.js:205`, `public/js/filament/filament/exercises.js:407`, `app/Filament/Physio/Pages/Exercises.php:73`

What is happening: Filter state is held in Alpine (`search`, `selectedBodyArea`, `selectedDifficulty`, `librarySource`, `activeStatus`) and is not bound to the query string. The Livewire page does not expose those as URL-bound properties.

Why it is wrong: Refresh, back/forward navigation, and share links lose the filtered state.

Proposed fix: Either move filter state into Livewire properties with `#[Url]` and let Livewire seed Alpine, or implement URL read/write in the Alpine component for the JSON-driven island.

### EX-009
Severity: low
File and line: `app/Domains/Exercises/Repositories/ExerciseRepository.php:39`, `app/Domains/Exercises/Presenters/ExerciseLibraryRowPresenter.php:20`, `resources/views/filament/physio/pages/exercises.blade.php:181`

What is happening: Cards already receive `difficulety_klevel`, `body_area`, `target_munscle`, `equipment_needed`, ownership flags, active/default state, session exercise count, pin state, and `cover_url`. Difficulty is available without an extra query.

Why it is wrong: The UI omits useful data already present in the row, while showing only the target-muscle chip.

Proposed fix: Add a difficulty pill client-side using `exercise.difficulety_klevel`; no repository change is required.

### EX-010
Severity: medium
File and line: `resources/views/filament/physio/pages/exercises.blade.php:187`, `resources/views/filament/physio/pages/exercises.blade.php:191`, `app/Domains/Exercises/Presenters/ExerciseLibraryRowPresenter.php:55`, `app/Domains/Exercises/Policies/ExercisePolicy.php:35`

What is happening: The Edit button is rendered for every card and disabled for default-library exercises. Authorization denies updates for default exercises and only allows therapist-owned custom exercises.

Why it is wrong: Disabled Edit competes with View and advertises an unavailable action on most stock library cards.

Proposed fix: Hide Edit when `!exercise.can_edit`; let View take the full row width for default-library cards.

### EX-011
Severity: medium
File and line: `app/Filament/Physio/Pages/ExerciseDetails.php:107`, `app/Domains/Exercises/Repositories/ExerciseRepository.php:167`, `app/Domains/Exercises/Models/Exercise.php:70`, `resources/views/filament/physio/pages/partials/exercise-details-gallery.blade.php:56`, `resources/views/filament/physio/pages/partials/exercise-details-gallery.blade.php:130`

What is happening: The detail page loads `documents`, and the card thumbnail uses `coverImageDocument`, which is the newest image document from the same `exercise_documents` table. Attachment tiles display `file_name`, so imported covers can show raw names such as `0001.webp`.

Why it is wrong: The thumbnail/demo image and attachments are currently the same asset concept for images; the Attachments section can look like a raw file browser instead of a clinical demonstration media section.

Proposed fix: Label image-only imported/default documents as demonstration images using the exercise name, and reserve the generic attachment treatment for supplementary uploads if the product wants that separation.

### EX-012
Severity: low
File and line: `resources/views/filament/physio/pages/exercises.blade.php:135`, `resources/views/filament/physio/pages/exercises.blade.php:138`, `resources/views/filament/physio/pages/partials/exercise-details-gallery.blade.php:109`, `resources/views/filament/physio/pages/partials/exercise-details-gallery.blade.php:112`

What is happening: Card images pass `exercise.name` as alt text. Detail gallery images pass the file name as alt text.

Why it is wrong: The card alt is present but generic; the detail alt can be poor for raw names like `0001.webp`.

Proposed fix: Use meaningful alt text such as "`{exercise name} demonstration image`" for image documents.

### EX-013
Severity: medium
File and line: `tests/Feature/Filament/Physio/ExercisesPageTest.php:31`, `tests/Feature/Filament/Physio/ExercisesPageTest.php:243`, `tests/Feature/Filament/Physio/ExercisesPageTest.php:310`, `tests/Feature/Filament/Physio/ExerciseDetailsImageUploadTest.php:27`, `tests/Unit/Domains/Exercises/Actions/ListExerciseLibraryActionTest.php:49`, `tests/Unit/Domains/Exercises/Repositories/ExerciseRepositoryTest.php:263`

What is happening: Existing tests cover create/update/delete, detail access, JSON visibility, JSON pagination, attachment upload/detail document mapping, action list scoping, and repository body-area pagination/filtering. I did not find coverage for target-muscle filtering, dependent target options, URL-bound filter state, sort controls, or the load-more scroll behavior.

Why it is wrong: The candidate Phase 2 UX changes would be mostly unprotected by current tests.

Proposed fix: Add feature/unit coverage for target-muscle SQL filtering, dependent options, URL-state initialization/synchronization, and sort query behavior. Browser coverage is the best fit for scroll and infinite-scroll behavior.

### EX-014
Severity: blocker
File and line: environment, `git status --short --branch`

What is happening: The required Docker app container `therapist-app-1` is not present, so Pest could not be run without violating the "inside container only" rule. The current branch is `play`, not `dev`.

Why it is wrong: Current pass/fail state cannot be verified from this environment, and Phase 2 should not proceed on the wrong branch.

Proposed fix: Start or provide the correct container and switch to `dev` before implementation; then run the relevant Pest files and later the full suite inside `therapist-app-1`.

## Load More Root Cause

Confirmed not cause 1: The control is a button at `resources/views/filament/physio/pages/exercises.blade.php:210`, not an anchor or `wire:navigate` link.

Confirmed not cause 2 as stated: The list is inside `wire:ignore` at `resources/views/filament/physio/pages/exercises.blade.php:96`, so Livewire is not replacing the whole grid on load more. Alpine already keys loop items with `:key="exercise.id"` at `resources/views/filament/physio/pages/exercises.blade.php:124`.

Confirmed not cause 3 by local code search: The load-more path in `public/js/filament/filament/exercises.js:438` delegates to `public/js/filament/shared/exercise-library-list.js:253`; that path fetches JSON and assigns arrays. I did not find an explicit scroll-to-top event or handler in that path.

Confirmed not cause 4: The results container is not keyed on changing render state.

Ranked cause: The strongest code-backed contributor is the append implementation re-sorting and reassigning the whole Alpine array after concatenation (`public/js/filament/shared/exercise-library-list.js:180` and `public/js/filament/shared/exercise-library-list.js:185`). That can move existing cards and the focused button, causing browser scroll anchoring/focus adjustment. A scroll-position guard is still recommended as a safety net.

## Phase 2 Scope

Recommended now:

- P1 Target muscle filter: 0.5-1 day. Add DTO/controller/repository/client query support, SQL filter, dependent options derived from visible rows, clickable card badge, and tests.
- P2 Load more scroll jump: 0.5-1 day. Preserve append scroll, add card `wire:key`/stable attribute, raise page size to 48, add sentinel, fallback button, and loading state.
- P3 URL filter state: 0.5 day if Alpine URL sync; 1 day if moving state to Livewire.
- P6 Card cleanup: 0.25-0.5 day. Hide unavailable Edit, add difficulty pill, improve image alt text.
- P7 Sort control: 0.5 day. Add DTO/controller/repository/client support and tests.

Defer:

- P4 Active filter chips: 0.5 day. Best after URL state shape is chosen.
- P5 Stat card consolidation: 0.25-0.5 day. Useful, but less urgent than filtering and scroll.
- P8 Detail page attachments: 0.5-1 day. Needs a product decision on whether imported demonstration images should be separated from supplementary uploads.

## Test State

Relevant existing tests:

- `tests/Feature/Filament/Physio/ExercisesPageTest.php`
- `tests/Feature/Filament/Physio/ExerciseDetailsImageUploadTest.php`
- `tests/Unit/Domains/Exercises/Actions/ListExerciseLibraryActionTest.php`
- `tests/Unit/Domains/Exercises/Repositories/ExerciseRepositoryTest.php`

Current pass/fail state: not run. `docker exec therapist-app-1 ...` failed because Docker reported `No such container: therapist-app-1`. Per the task rules, I did not run Pest on the host.
