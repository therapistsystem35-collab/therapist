## Admin Exercises / Details / Library import / Templates / Seeds: parity recon (read-only, nothing edited)

**Path key.** Filament reference = `M` = `origin/main:`. Branch = `B` = `(repo root)`. Codes below expand to these absolute paths.

| Code | Absolute path |
|---|---|
| FEx | `M/app/Filament/Admin/Pages/Exercises.php` |
| FEd | `M/app/Filament/Admin/Pages/ExerciseDetails.php` |
| FImp | `M/app/Filament/Admin/Pages/ExerciseLibraryImport.php` |
| FTpl | `M/app/Filament/Admin/Pages/Templates.php` |
| FSeed | `M/app/Filament/Admin/Pages/Seeds.php` |
| FConc | `M/app/Filament/Admin/Concerns/HandlesAdminExercisePayload.php` |
| VEx / VEd / VImp / VTpl / VSeed | `M/resources/views/filament/admin/pages/{exercises,exercise-details,exercise-library-import,templates,seeds}.blade.php` |
| VPart | `M/resources/views/filament/admin/pages/partials/` (add/edit/delete modals, `exercise-details-session-usage`, `create-template-modal`, `edit-template-modal`, `admin-exercise-form-fields`) |
| VClin | `M/resources/views/filament/shared/exercises/clinical-form-fields.blade.php` |
| BCtlEx / BCtlImp / BCtlTpl / BCtlSeed | `B/app/Http/Controllers/Api/Admin/Admin{ExerciseController,ExerciseLibraryImportController,TemplateController,SeedsController}.php` |
| BRoutes | `B/routes/api.php` (admin group 132-134; exercises/templates 182-200; seeds 254-255) |
| RSpa | `B/resources/js/spa/` (pages/admin/*.tsx, pages/shared/exercises/*, pages/shared/templates/*, lib/api/admin/*.ts, lib/api/shared/exercises.ts) |
| BPres | `B/app/Domains/Exercises/Presenters/ExerciseLibraryRowPresenter.php` |
| BRules | `B/app/Domains/Exercises/Requests/ExerciseFormRules.php`, `ExerciseLibraryRules.php`, `ExerciseLibraryImportRules.php` (same dir) |

Note: `M/public/js/...` is not in the scratchpad archive. Alpine JS for Exercises and Details was read from `B/.worktrees/booking-appointment/public/js/filament/...`, a different branch. Anything taken from it is marked UNVERIFIED.

---

## 1. Cross-cutting

- **Nav parity (OK).** `B/app/Core/Spa/SpaShellBuilder.php:282-284` (Library: Templates 12, Exercises 13, Library import 14) and `:300` (System: Seeds 36) match Filament's groups, sorts and icons.
- **Route/ID encoding.** Filament uses integer ids. The details URL is `?exercise_id=` (FEd:96; VEx:8). Branch uses encrypted ids (`ExerciseCardResource.php:34`) and `/admin-dashboard/exercise-details?exercise=` (RSpa `shared/exercises/ExercisesPage.tsx:108`, read by `ExerciseDetailsPage.tsx:65`). Old Filament links with `exercise_id` will not resolve.
- **Gating.**
  - All pages: `isAdmin()` abort in mount (FEx:97, FEd:91, FImp:107, FTpl:120), plus `authorize` (FSeed:53 `runCatalogSeeder`; FImp:109 `create`).
  - Seeds Gate: `isAdmin` only (`M/app/Providers/AppServiceProvider.php` ≈289-292; branch same at `B/app/Providers/AppServiceProvider.php:289-292`).
  - Branch API: `/api/admin` group uses `EnsureUserIsAdmin` (BRoutes 132-134).
  - `ExercisePolicy::create` and `viewAny` allow physio therapists as well (`B/app/Domains/Exercises/Policies/ExercisePolicy.php:12-14, 30-33`). So the import/wipe/backfill "admin-only" guarantee comes from the panel and middleware, not the policy.
  - No `environment()` or `isProduction` gate on Seeds, wipe or import in either tree (grepped).
- **Shared job throttle.** Import, backfill and wipe share one per-minute gate: `ExerciseRateLimiter::attemptLibraryImportOps` (FImp:521, message at FImp:525-529). Branch: `AdminExerciseLibraryImportController.php:169-174`.

---

## 2. Exercises (FEx, VEx; React `admin/Exercises.tsx` → `shared/exercises/ExercisesPage.tsx`)

**a. Meta.** Class `Exercises` (FEx:29). View `filament.admin.pages.exercises`. CSS `public/css/filament/Admin/Pages/exercises.css` (VEx:19). No `$slug`, so default `exercises`. Nav: group Library, sort 13, icon `heroicon-o-rectangle-stack`, label "Exercises", no badge (FEx:84-92). No ID in the list URL.

**b. Data inventory.**

| Label | Source | Type / format | Empty |
|---|---|---|---|
| Stats: Total exercises / Active / Inactive / Default library / With images / Without images | `ListExerciseLibraryAction` stats (FEx:397-419) | int, `formatCount` (Intl) | 0 |
| Captions per stat | Hard-coded: "All records in the library", "Available for assignment", "Hidden from active use", "Marked as default stock", "At least one image attachment", "No cover image yet" (VEx:50,55,60,65,70,75) | text | n/a |
| Card: name | `name` (VEx:182) | h2 | n/a |
| Card badges | `is_active` → "Active"/"Inactive"; `is_default` → "Default"/"Custom" (VEx:185-194). Custom badge is outline. | badge | n/a |
| Card tags | body_area, difficulty, target muscle as three chips, title-cased in JS (VEx:198-202) | chips | hidden |
| Card meta | Equipment (hidden if empty), Images = `images_count` (VEx:204-213) | dl | Equipment row hidden |
| Card cover | `cover_url` → `x-ui.animated-cover` (VEx:163-168). Else SVG + "No cover" (VEx:170-176). | img | "No cover" |
| Filter summary | "Showing X displayed · Y match filters · Z total in library" (VEx:143-151) | text | n/a |

**c. Tables / grids.**
- Card grid. No sorting; `sortExercisesByName` is a no-op (worktree JS:113). Default order is server order (UNVERIFIED).
- Search placeholder "Search name, area, muscle, equipment…" (VEx:90). Server search columns: UNVERIFIED.
- Debounce: Alpine `filterDebounceMs` = 350 (worktree JS `exercise-library-list.js:89`). Main JS not available, so UNVERIFIED.
- Filters: Body area (options from `filterOptions`, labels title-cased in JS), Difficulty, Status (all/active/inactive), Library type (all/default/custom) (VEx:96-133). No count source; "match filters" uses the filtered `meta.total`.
- Pagination: server 48 per page (`B/app/Domains/Exercises/DTO/ExerciseLibraryQueryData.php:14`), "Load more" only (VEx:239-248). No page-size selector.
- Row actions: View (link), Edit (opens modal after loading detail). No bulk actions.

**d. Forms.** The same partials serve create and edit.

- Create modal title "Add exercise" and subtitle "Create a platform-wide exercise for the library." (VPart `add-admin-exercise-modal`:2-3). Edit modal title "Edit exercise" and subtitle "Update library metadata, classification, and ownership." (VPart `edit-admin-exercise-modal`:2-3).
- Field order (VClin:7-80): Name\*, Description, Instructions, Video URL, Target muscle, Body area, Difficulty level, Equipment needed.
  - Name: "Required · max 255 characters", `x-name-capitalize` (VClin:13, 25).
  - Description hint "Optional · max 5000 characters".
  - Instructions hint "Optional · max 65000 characters".
  - Equipment hint "Optional · max 255 characters".
  - Video "Optional", type url, max 2048, placeholder "https://…".
  - Choices: `Not specified` first option.
- Creater section (admin-exercise-form-fields:30-109): radios Me / Therapist (create), plus "Keep current link" (edit only, shown when `creater_other_label` set). Therapist select appears when therapist is chosen; hint "No therapist accounts found. Add a therapist user first.".
- Visibility section: "Active" checkbox with hint "Exercise is available for use when enabled."; "Default library" auto-status Yes/No with hint "Auto: on for you, off for therapist." (admin-exercise-form-fields:114-146).
- Validation (BRules/ExerciseFormRules.php):
  - name: required, min 1, max 255.
  - desc: nullable, max 5000.
  - instructions: nullable, max 65000.
  - video_url: nullable, max `ExerciseVideoUrl::MAX_LENGTH`, plus `ExerciseVideoUrl` rule.
  - target_munscle / body_area / difficulety_klevel: nullable, string, max 255, `Rule::in(catalog + "Not specified" + legacy stored value)`. Body area is free text on admin (`adminPayloadRules`, :57).
  - equipment_needed: nullable, max 255.
  - is_active: required boolean.
  - is_default: required boolean (admin only).
  - creater_type: required, in `me|therapist` (create) or `me|therapist|other` (edit) (`B/app/Domains/Exercises/Support/AdminExerciseCreater.php`, `FConc`:54-73).
  - creater_therapist_user_id: required_if therapist, exists `therapist_profiles.user_id`.
- Messages: FEx and FEd define no `messages()`, so Laravel defaults apply, e.g. "The createData.name field is required." `ExerciseFormRules::messages()` is used only by physio paths (`B/app/Domains/Exercises/Requests/ExerciseLibraryRules.php:75`).
- Submit: Livewire `createExercise` / `updateExercise` (FEx:200, 293). Create checks rate limit 30/60 (FEx:204), then `authorize('create')`, `validate`, `prepareAdminExercisePayload`, validate again (FEx:223-226), resolve creater, DTO, `CreateExerciseAction` (FEx:252).

**e. Actions.**

| Action | Validation | Writes / service | Audit | Toast / result |
|---|---|---|---|---|
| Create (FEx:200-276) | rate limit 30/60 (message "Too many exercise create requests. Please wait a moment and try again.", FEx:206); rules above | `CreateExerciseAction` | Not read (UNVERIFIED) | "Exercise created successfully" (FEx:268); closes modal; refresh library |
| Update (FEx:293-375) | rate limit "Too many exercise update requests…" (FEx:303); `validateAdminExerciseUpdatePayload` | `UpdateExerciseAction` | Not read (UNVERIFIED) | "Exercise updated successfully" (FEx:368) |
| Validation failure | all | none | none | "Please fix the highlighted fields" + first 4 messages (FEx:385) |
| Unexpected error | all | none | none | `config('app.debug') ? $e->getMessage() : 'Something went wrong. Please try again.'` (FEx:257) |
| Load edit fields | `authorize('update')` | read only | none | none |

No confirm step on Exercises.

**f. States.**
- Empty, filtered: "No exercises match" / "Try clearing filters or changing your search." (VEx:251-263). Includes a "Reset filters" button (VEx:259).
- Empty, none in library: "No exercises yet" / "There are no exercises in the database yet." (VEx:264-270).
- Loading: "Loading…" on Load more and per-row Edit (VEx:232, 246).
- Cover missing: "No cover".

**g. Live.** No `wire:poll`. Filters use Alpine fetch with debounce (UNVERIFIED value, see c). Modal close is driven by window events.

**h. Files.** None on this page. The Edit modal has no attachment section. Attachments live on Details.

**i. Logic in page class.** FEx holds the create/update orchestration: rate-limit gate, double validation (FEx:213 and 223-226), `is_default` override (FEx:228-232), creater resolution (FEx:234-238), DTO build, notifications. Branch moved this into `BCtlEx:83-137` and `AdminExerciseCreater`, with the same logic. FEx also builds its own stats and filter-option arrays (FEx:395-426).

**j. Dead.** `loadExerciseEditFields` (FEx:186) is referenced by `AdminExercisesPageTest.php:386`. Whether the JS calls it is UNVERIFIED. `updateExercise` is reached only via `submitEditExerciseFromClient`.

**React (k-m).**
- **k. Endpoints.**
  - `GET /api/admin/exercises` (BCtlEx:52-74): exists, same `ListExerciseLibraryAction`, `stats`/`filterOptions` on page 1. Card fields present.
  - `GET /api/admin/exercises/options`: exists.
  - `POST /api/admin/exercises` (BCtlEx:83-96): exists, same CreateExerciseAction, same 30/60 limit.
  - `PUT /api/admin/exercises/{exercise}`: exists.
  - `DELETE` and `show`: exist.
  - Missing fields: none for the list.
- **l. Gaps.**
  - Filter option labels are raw slugs. `valueOptions` sets `label = value` (RSpa `lib/api/admin/exercises.ts:111`), and `labelOf` returns it (`ExercisesPage.tsx:140-144`). Filament uses title-casing and `jaw_tmj → Jaw / TMJ` (worktree JS:26-41). Catalog values are slugs (`B/database/data/exercise-body-areas.json`), e.g. `upper_back`, `full_body`, `jaw_tmj`.
  - Card tags are one joined line in order target · area · difficulty (`ExercisesPage.tsx:140-144`). Filament shows three chips in order area, difficulty, muscle (VEx:198-202).
  - No caption under each stat (`ExercisesPage.tsx:176-187`).
  - Extra "Exercise actions" dropdown linking to Library import (`ExercisesPage.tsx:162-171`). Filament has no such control on this page; the nav item covers it.
  - Modal subtitles missing for create and edit.
  - Detail link uses `?exercise=`.
  - "Clear filters" appears only when active, Filament always shows it.
  - No "Reset filters" in the empty state.
  - Cover placeholder: Filament shows SVG and "No cover" text. React shows `/Images/exercise-cover-placeholder.jpg` with alt "No cover image" (`ExerciseCoverPlaceholder.tsx:3-15`).
  - Hover cover: Filament focus-or-hover, `role=img`, `tabindex=0`, `aria-label` = name (animated-cover blade:20-29). React is pointer-only and decorative (`HoverPlayCover.tsx:53-57`). React adds reduced-motion handling (`HoverPlayCover.tsx:15-23, 40`). Filament reduced-motion: UNVERIFIED.
  - Form field order differs: React is Name, Description, Target muscle, Equipment, Body area, Difficulty, Instructions, Video (`ExerciseDetailFields.tsx:63-86`).
  - Form hints, name auto-capitalise, and the Active-checkbox hint are all missing (`ExerciseFormFields.tsx:194-198`; `ExerciseDetailFields.tsx`).
  - React `maxLength` values match the server (255 / 5000 / 65000 / 255 / 2048), so there is no limit drift.
- **m. Readability.** Thin wrappers (`pages/admin/Exercises.tsx:1-5`) delegate to a shared component typed `panel: Extract<ExercisePanel,'admin'>` (`ExercisesPage.tsx:48`), which makes the prop pointless. Modal IDs are legacy (`add-movement`, `edit-movement`, `ExercisesPage.tsx:276, 288`). `ExerciseFormFields.tsx` uses `h3`/`p` directly, not kit components.

---

## 3. Exercise Details (FEd, VEd, VPart `exercise-details-session-usage`; React `admin/ExerciseDetails.tsx` → `shared/exercises/ExerciseDetailsPage.tsx`)

**a. Meta.** Class `ExerciseDetails` (FEd:38). View `filament.admin.pages.exercise-details`. CSS (VEd:49-52): `exercises.css`, `subscription-plans.css`, `plan-details.css`, `admin-exercise-details.css`. Slug `exercise-details` (FEd:45). Hidden from nav (FEd:47). ID is an int in the query string (FEd:96).

**b. Data inventory.**

| Label | Source | Format | Empty |
|---|---|---|---|
| Header name | `exercise.name` (VEd:78) | text | "—" |
| Badges | Active/Inactive, Default library/Custom (VEd:83-91) | badge | n/a |
| Body area / Difficulty / Target muscle | `ExerciseBodyAreas::label`, `ExerciseDifficultyLevels::label`, `ExerciseTargetMuscles::label` (VEd:127-135) | label | "—" |
| Equipment | raw (VEd:139) | text | "—" |
| Status | "Active — available for assignment" / "Inactive — hidden from active use" (VEd:149) | text | n/a |
| Library type | "Default (built-in stock entry)" / "Custom entry" (VEd:153) | text | n/a |
| Attachments count | `documents_count` (VEd:157) | int | 0 |
| Exercise ID | `#N` (VEd:161) | text | n/a |
| Description | raw text (VEd:168) | text | "—" |
| Instructions | raw text, pre-wrap (VEd:173) | text | "—" |
| Video | raw URL as link, target _blank (VEd:178-182) | link | "—" |
| Created / Last updated | "M j, Y · H:i" (VEd:34) | date | "—" |

**c. Tables / grids.**
- Usage table, 50 rows per page (VEd:233). Columns: Patient ID `#id` (VEd:83, 91), Therapist, Date (VPart session-usage:83-93). Default sort is server (UNVERIFIED).
- Search "Search patient or therapist name…", debounce 300 ms (VPart session-usage:24).
- Therapist select with "All therapists" (VPart:29-33). Options from `therapist_filter_options`.
- "Reset filters" button (VPart:38). Filter summary "Filters active — page X of Y" (VPart:44-46).
- Caps: "Capped at 5,000 rows (100 pages)" (VPart:5); footer "(max 5,000 displayed)" (VPart:105).
- Pagination: arrows plus numbered pages, "Showing from–to of total" (VPart:100-119).
- Attachments grid: 3 columns on large screens, images with thumbnails (`h-36`), file name link, meta "CATEGORY · size", Delete with `wire:confirm="Delete this attachment?"` (VEd:213-224).

**d. Forms / modals.**
- Edit modal (VPart `edit-exercise-details-modal`): title "Edit exercise", subtitle "Update exercise #N metadata and library settings." (:2-3). Same fields as Exercises (see 2.d).
- Upload modal (VEd:245-275): title "Upload attachment", subtitle "Add a PDF, JPEG, PNG, or WebP file.", label "File", hint "PDF, JPEG, PNG, or WebP. Type is detected from the file.", submit "Upload". Input `accept` = `.pdf,.jpg,.jpeg,.png,.webp`.
- Upload validation (FEd:185-187): `required, file, mimes:pdf,jpg,jpeg,png,webp, max:20480`. Messages are Laravel defaults (no messages array in FEd).
- Delete modal (VPart delete-exercise-details-confirm): title "Delete exercise?", subtitle "This action cannot be undone.", body "This will permanently remove <name>.", hint "Deletion is only allowed when the exercise is not linked to any workout session.", button "Delete exercise".

**e. Actions.**

| Action | Validation | Writes | Audit | Toast |
|---|---|---|---|---|
| Upload (FEd:169-218) | rate 30/60 (msg "Too many upload requests. Please wait a moment and try again.", FEd:174-177); file rules | `UploadExerciseDocumentFileAction` with category from `ExerciseDocumentCategoryResolver` (FEd:196-207) | Not read | "Attachment uploaded successfully" (FEd:212). Failure: `addError` and toast with the raw exception message (FEd:213-216). |
| Delete attachment (FEd:220-246) | rate 30/60; ownership check `exercise_id` match → 404 (FEd:237) | `DeleteExerciseDocumentFileAction` | Not read | "Attachment deleted" (FEd:245) |
| Update (FEd:248-317) | `validate()` + `validateAdminExerciseUpdatePayload` | `UpdateExerciseAction` | Not read | "Exercise updated successfully" (FEd:311) |
| Delete exercise (FEd:319-375) | `authorize('delete')` | `DeleteExerciseAction`: blocked if session-linked (`B/app/Domains/Exercises/Actions/DeleteExerciseAction.php:32-34`), deletes each document, writes audit `exercise.deleted` (`DeleteExerciseAction.php:46-52`) | `exercise.deleted` | "Exercise deleted" (FEd:370), then redirect to Exercises (FEd:374). Blocked: exception message as title (FEd:341-344). |

**f. States.**
- No attachments: "No attachments yet." (VEd:211).
- No usage, unfiltered: "No session usage yet" / "This exercise is not assigned to any workout session yet." (VPart:70-76).
- No usage, filtered: "No rows match the current filters" / "Try adjusting or clearing your filters." (VPart:63-69).
- Loading: "Loading session usage…" (VPart:57).
- Delete disabled tooltip: "Cannot delete: this exercise is used in one or more workout sessions" (VEd:44).

**g. Live.** No polling. Session-usage search has a 300 ms debounce, and filter watchers reset to page 1 (worktree JS, UNVERIFIED for main). Usage loads via `route('admin.api.exercises.session-usage')` (VEd:11-13).

**h. Files.**
- Types: pdf, jpg, jpeg, png, webp. Max 20 MB (20480 KB) (`B/app/Core/Storage/DocumentUploadRules.php:15, 17, 36`).
- Max 5 attachments per exercise, enforced in `ExerciseDocumentService::create` (`B/app/Domains/Exercises/Services/ExerciseDocumentService.php:21, 53-54`). Upload button hidden at 5 (VEd:206).
- Storage: `PatientDocumentStorage::disk()`, which is the shared bucket. URLs are 5-minute temporary URLs (`ExerciseDocumentService.php:95-111`). Non-images are served as attachment downloads, images inline (`B/app/Http/Resources/Exercises/ExerciseDocumentResource.php:26-36`).
- Cleanup on exercise delete: `DeleteExerciseAction` deletes every document through `DeleteExerciseDocumentFileAction`, then the row (`DeleteExerciseAction.php:36-44`). Whether the storage object is removed depends on `DeleteExerciseDocumentFileAction`, which I did not read (UNVERIFIED).
- Dedupe by hash exists (`ExerciseDocumentService::findDuplicatePath`).

**i. Logic in page class.** Upload category resolution, ownership check, delete orchestration, update and redirect all sit in FEd (FEd:169-375). Branch moved them into `BCtlEx:162-198`.

**j. Dead.** `mergeCurrentValueWithPreset` (FEd:502-515) is private and has no callers (grepped all of `M`). `filterOptionsForExercise` (FEd:477) is the live path.

**React (k-m).**
- **k. Endpoints.**
  - `GET /api/admin/exercises/{exercise}` (BCtlEx:98-104): exists. `AdminExerciseDetailResource.php` returns `edit`, `options`, `documents`, `instruction_steps`, timestamps, `owner_label`.
  - Missing or wrong: `body_area`, `difficulety_klevel` and `target_munscle` come back raw (`BPres:29-31`). Filament labels them (VEd:127-135).
  - `owner_label` is returned but not rendered (`RSpa lib/api/admin/exercises.ts:74`). It appears unused in the pages read.
  - `GET /api/admin/exercises/{exercise}/usage` (BCtlEx:139-160): exists.
  - Missing field: `patient_user_id`. `AdminExerciseUsageResource.php:30-33` returns only `therapist_name` and `date`. Filament's presenter emits `patient_user_id` (`M/app/Domains/Exercises/Presenters/AdminExerciseSessionUsageRowPresenter.php:39`).
  - `capped` and `full_total` are returned (`AdminExerciseUsageResource.php:36-37`) but not rendered.
  - `POST /api/admin/exercises/{exercise}/documents` (BCtlEx:162-181): exists, same action, returns 201.
  - `DELETE .../documents/{document}` (BCtlEx:183-198): exists.
  - `DELETE /api/admin/exercises/{exercise}` (BCtlEx:123-137): exists. Session block returns 422 on key `exercise`.
- **l. Gaps.**
  1. No Patient ID column (`ExerciseDetailsPage.tsx:141-144`). Filament shows it (VPart:83, 91).
  2. Classification shows raw slugs (`ExerciseDetailsPage.tsx:137-139`). Filament labels them.
  3. Library status lacks the "Exercise ID" row (VEd:159-162).
  4. No separate Description, Instructions, Video or Audit cards. Description and instructions sit inside the Classification card (`ExerciseDetailsPage.tsx:207-241`). Instructions are split into an ordered list (`AdminExerciseDetailResource.php:45`), while Filament shows raw pre-wrapped text (VEd:173).
  5. Admin text uses physio i18n keys: `physio.exercise_details.body_area`, `.description`, `.exercise_flow`, `.no_description_provided`, `.no_instructions_provided`, `.watch_exercise_video` (`ExerciseDetailsPage.tsx:215-239`). Empty copy differs from Filament's "—".
  6. Video shows "Watch exercise video" as a link (`ExerciseDetailsPage.tsx:221-225`). Filament shows the URL and "—" when empty (VEd:178-182).
  7. Audit dates use `toLocaleString(intl)` (`ExerciseDetailsPage.tsx:397-401`), not "M j, Y · H:i".
  8. Attachments: no image thumbnails, and links lack `target="_blank"` (`FileList.tsx:27-30`; VEd:216-219). Layout is a list, not a grid.
  9. Attachment hint: React uses "PDF, JPEG, PNG, or WebP. Maximum 20 MB." (`B/resources/lang/en/portal.php:29`). Filament: "PDF, JPEG, PNG, or WebP. Type is detected from the file." (VEd:260).
  10. Upload error messages: Filament shows Laravel defaults. React shows `DocumentUploadRules::fileMessages` ("Only PDF, JPG, PNG, and WebP files are allowed." / "File size may not exceed 20 MB.") (`DocumentUploadRules.php:50-56`). Copy differs; the React rendering is UNVERIFIED.
  11. Session-usage capped notice missing (VPart:5, 105).
  12. "Filters active — page X of Y" line missing (VPart:44-46).
  13. Singular/plural "patient account" missing. React only has the plural key `across_value_patient_accounts` (`ExerciseDetailsPage.tsx:278`; `lang/en/admin.php:833`). Filament switches (VPart:12-13).
  14. Delete confirm: no "cannot be undone" subtitle, no session-link hint. React body: "Delete <name> and its attachments…" (`ExerciseDetailsPage.tsx:375-391`). Filament body: "This will permanently remove <name>." plus the hint (VPart delete-confirm:8-14).
  15. Edit modal subtitle missing ("Update exercise #N metadata and library settings.").
  16. Delete error: React uses a fixed failure "Cannot delete exercise" (`shared/exercises.ts:142`). Filament shows the domain message. Whether the server message surfaces is UNVERIFIED.
  17. Usage search debounce 300 ms: matches (`ExerciseDetailsPage.tsx:70`, `useDebouncedValue.ts:4`).
- **m. Readability.** `ExerciseDetailsPage.tsx` is about 400 lines with roughly 20 `admin ?` / `physio` ternaries mixing both panels' copy (`:62-63, 88-91, 120-121, 172-200, 207-209, 243-263, 272-322, 363-368, 376-391`). Physio i18n keys are used for admin copy (see l.5). `formatStamp` is at the bottom (`:397`). The hook-driven `remove` and `edit` are easy to follow.

---

## 4. Library import (FImp, VImp; React `admin/ExerciseLibraryImport.tsx`)

**a. Meta.** Class `ExerciseLibraryImport` (FImp:36). View `filament.admin.pages.exercise-library-import`. No page CSS pushed (uses shared `tm-*` and `pcd-*`). Slug `exercise-library-import`. Nav label "Library import", group Library, sort 14, icon `heroicon-o-arrow-down-tray`, no badge.

**b. Data inventory.**
- Progress: `exerciseLibraryQueueProgress` (label, percent, processed, total, kind). Labels: "Attaching missing covers", "Deleting exercises", "Importing exercise library" (FImp:448-452).
- Wipe filter options: Status (Any/Active/Inactive), Body area (`ExerciseBodyAreas::label` per value, VImp:275), Target muscle (raw, VImp:288-290).
- Delete-by-name picker: up to 40 matches, excludes session-linked rows (FImp:685-689).

**c. Tables / grids.** None. The delete-by-name picker is a select of up to 40 names, with search at VImp:498.

**d. Forms / modals.**
- Import range modal (VImp:326-403). Title "Import exercise range", subtitle "Use Excel exerciseId values (not backend ids). Matching WebP covers are attached automatically." Fields "From exercise id *" and "To exercise id *", number, min 1. Submit "Queue import".
  - Validation (FImp:537-559): from `required, integer, min:1`; to `required, integer, min:1, gte:from`. Attributes "from exercise id" / "to exercise id".
- Wipe-all confirm (VImp:405-441): title "Wipe all exercises?", body "Queue deletion of **N** exercise(s) that are not linked to sessions, including their images in storage. This cannot be undone." Button "Wipe all".
- Wipe-filtered confirm (VImp:443-479): title "Wipe matching exercises?", body "Queue deletion of **N** exercise(s) matching your status / body area / target muscle filters (session-linked rows stay). Attachments are removed from storage." Button "Wipe matching".
- Delete-by-name modal (VImp:481-546): title "Delete exercise by name", subtitle "Search and pick one exercise. Session-linked exercises are not listed.", search placeholder "Type at least 2 characters…" with `wire:model.live.debounce.300ms`, select "— Select exercise —", submit "Delete exercise".
- Wipe filter validation (FImp:639-646): `active_status in:active,inactive`, `body_area` and `target_muscle` max 120.

**e. Actions.**

| Action | Validation | Writes | Toast |
|---|---|---|---|
| Import all (FImp:294) | rate-limited (`assertLibraryImportOpsAllowed`) | `ImportExerciseLibraryAction` | "Exercise library import queued" + body "Queued N exercises across M job(s). Already imported rows will be skipped." or "No matching rows found for that selection." (FImp:561-570) |
| Import range (FImp:322) | range rules | same | "Invalid import range" on `InvalidArgumentException` (FImp:356-361) |
| Backfill (FImp:379) | rate | `BackfillExerciseLibraryImagesAction` | "Missing cover backfill queued" (FImp:594-600) |
| Wipe all (FImp:144) | rate | `WipeExercisesAction` (`wipeAll: true`) | "Exercise wipe queued" + body "Queued delete for N exercise(s) across M job(s). Attachments are removed from storage." (FImp:614-623) |
| Wipe filtered (FImp:174) | wipe filter rules | same | same |
| Delete by name (FImp:233) | `required, integer, min:1`, rate 30/60 | `DeleteExerciseAction` | "Exercise deleted" + "{name} and its attachments were removed." (FImp:271-275). Session-linked: "Cannot delete exercise" + message (FImp:277-281). |
| Busy | any | any | "Library job already running" (FImp:583-590) |
| Rate limit | any | none | "Please wait before starting another library job" + "Library import, backfill, and wipe can only be queued once per minute." (FImp:525-529) |

Audit log: none seen in these actions (UNVERIFIED for the Action classes).

**f. States.** Progress panel visible only while active. Empty and loading states are not used here.

**g. Live.** `wire:poll.5s.keep-alive="refreshExerciseLibraryQueueProgress"` only while a batch is active (VImp:166-168). Wipe filter selects use `wire:model.live` (no server call). Wipe counts are fetched on open via `previewWipeAllCount` / `previewWipeFilteredCount` (FImp:130-142).

**h. Files.** Import reads `public/data/exercises/exercises.xlsx` (VImp:201). Covers are attached as WebP. Wipe and delete remove attachments from storage (toast text, FImp:620). Chunk jobs are `ImportExerciseLibraryChunkJob` (chunk 25), `BackfillExerciseLibraryImagesChunkJob` (25), `WipeExercisesChunkJob` (10) (`B/app/Domains/Exercises/Actions/*.php`). Storage removal inside the wipe job is UNVERIFIED.

**i. Logic in page class.**
- Progress mapping (FImp:407-455) and kind detection by job-name substring (`images-backfill`, `wipe`). Branch moved this to `ExerciseLibraryBatchPresenter::progress` (`ExerciseLibraryImportResource.php:36`).
- Rate-limit gate and toast (FImp:519-532). Branch: `AdminExerciseLibraryImportController.php:169-174`.
- Range rules (FImp:537-559). Branch: `ExerciseLibraryImportRules.php:15-32`, with the same `gte`.
- Wipe filter normalisation (FImp:651-670). Branch: `AdminExerciseLibraryImportController.php:152-167`.

**j. Dead.** None found in FImp.

**React (k-m).**
- **k. Endpoints.**
  - `GET /api/admin/exercise-library-import?q=` (BCtlImp:40-49): exists. Returns `progress`, `body_areas`, `target_muscles`, `exercises` (encrypted ids).
  - Missing: `body_areas` are raw values (`ExerciseLibraryImportResource.php:37-38`), so the wipe select shows slugs.
  - `POST` import (202, 409 when running, 422 `from_source_id`, 500 with message): exists.
  - `POST /backfill` (202): exists.
  - `GET /wipe-preview`: exists.
  - `POST /wipe`: exists.
  - `DELETE /exercises`: exists, returns `{deleted, name}`.
  - Missing: none functional.
- **l. Gaps.**
  1. Wipe body-area select shows raw slugs (`ExerciseLibraryImport.tsx:127-135`). Filament shows labels (VImp:275-276).
  2. Delete-by-name search has no debounce. `setSearch` runs on every keystroke and each change refetches the page-level query (`ExerciseLibraryImport.tsx:31, 37, 191`; `exercises.ts:172-178`). Filament debounces 300 ms (VImp:500).
  3. Delete-by-name search and selection are not reset on open or close (`ExerciseLibraryImport.tsx:53-56`, `:191`). Filament resets both (FImp:225-231).
  4. Placeholder copy: React "Type part of the exercise name" (`B/resources/lang/en/admin.php:909`). Filament "Type at least 2 characters…" (VImp:498). Filament also enforces no 2-character minimum server-side; the 2-character rule is UI copy only (UNVERIFIED repository behaviour).
  5. Delete-by-name modal subtitle missing (VImp:483).
  6. Wipe-all confirm copy differs. React: "{N} exercises can be deleted. Session-linked rows are kept." plus "This queues a delete of every exercise that is not used in a workout session." (`admin.php:880, 897`). Filament: "Queue deletion of N exercise(s) that are not linked to sessions, including their images in storage. This cannot be undone." (VImp:413-418). React omits "cannot be undone".
  7. Wipe-filtered confirm copy differs. React: "{N} exercises match these filters." (`admin.php:900`). Filament says "Attachments are removed from storage." (VImp:451-456). React omits that line.
  8. Import range subtitle matches Filament.
  9. Progress and polling match: 5 s while active (`exercises.ts:176`). Progress copy and "— processed/total jobs" match (`admin.php:890`).
  10. Toasts match (`admin.php:902-906`).
- **m. Readability.** Page is clean. `removeByName` payload is derived from a second lookup (`ExerciseLibraryImport.tsx:54-56`). The shared `search` state drives both the picker and the page-level progress query, which couples unrelated concerns. `useLibraryJob` takes a `form` flag that is easy to miss.

---

## 5. Templates (FTpl, VTpl, VPart create/edit-template-modal; React `admin/Templates.tsx` → `shared/templates/TemplatesPage.tsx` + `AdminTemplateModal.tsx`)

**a. Meta.** Class `Templates` (FTpl:27). View `filament.admin.pages.templates`. CSS `templates.css` (VTpl:8). SurveyJS assets via `components.survey-js-assets` lazy (VTpl:11). Slug `templates`. Nav label "Templates", group Library, sort 12, icon `heroicon-o-clipboard-document-check`, no badge.

**b. Data inventory (card).**

| Label | Source | Format | Empty |
|---|---|---|---|
| Name | `name` | h2 | n/a |
| Default badge | `is_default` (VTpl:222-224) | badge | hidden |
| Description | `Str::limit(desc, 160)` (VTpl:227) | text | empty |
| Owner | `Owner`: "{name} (Admin)" or name; "Unassigned" if none (VTpl:205-210) | text | "Unassigned" |
| Type | `TemplateType::label()` or `ucfirst` (VTpl:211-236) | text | n/a |
| Applies to | "Case, Session" or "None" (VTpl:214-217, 240) | text | "None" |
| Fields | `fields_count` (VTpl:244) | int | 0 |

**c. Tables / grids.** Card grid. No search, sort or pagination. Default order is `listAllForAdmin` order (UNVERIFIED).

**d. Forms / modals.**
- Create modal (VPart create-template-modal): title "Create template", subtitle "Define ownership, type, and where this form template applies." Sections:
  - Ownership: "Assigned to *" radio "Me (administrator)" / "Therapist". Therapist select "Select an active therapist" (required when therapist, hint "Active accounts only"). Platform default readonly input: "Yes (platform default)" / "No (therapist-owned)" with hint "Set from owner selection" (:72-85).
  - Details: Name\* (placeholder "e.g. Initial assessment", hint "1-255 characters", `x-name-capitalize`, :93-112). Description\* (placeholder "Describe when therapists should use this template.", hint "1-5000 characters", :114-133). Type\* select (placeholder "Select type", :139-150). "Applies to *" toggles Case, Session (:156-179).
  - **Fields section (:183-214):** "Fields", "Optional — leave empty to create a metadata-only template. Drag questions from the toolbox." SurveyJS designer with toolbox of creatable types, canvas and properties.
- Edit modal (VPart edit-template-modal): title "Edit template", subtitle "Update ownership, type, and where this form template applies." Same fields, no designer. Submit "Save changes".
- Validation (`B/app/Domains/Templates/Requests/AdminTemplateRules.php:22-29`): owner_type required in admin|therapist; therapist_id required_if therapist; name required, min 1, max 255; desc required, min 1, max 5000; type required, in TemplateType values; applies_to_* boolean.
  - Messages (`:37-43`): "Please choose who owns this template.", "Please select an active therapist.", "Template name is required.", "Description is required.", "Please select a template type.".
  - Controller adds "Select at least one template context." on `applies_to_case` (`BCtlTpl:93-94`) and "Selected therapist is invalid or inactive." on `therapist_id` (`BCtlTpl:106-108`).
  - Filament messages (FTpl:505-529) also include `name.max` "Template name may not exceed 255 characters.", `desc.max` "Description may not exceed 5000 characters.", `type.in` "Invalid template type.", which the branch lacks. Branch returns Laravel defaults for those cases.

**e. Actions.**

| Action | Validation | Writes | Toast |
|---|---|---|---|
| Create (FTpl:245-314) | rules + `normalizeCustomTemplateFields` if fields present (FTpl:277-285) | `TemplateService::createAdminTemplate` with `fields` | "Template created" (FTpl:310) |
| Update (FTpl:316-379) | rules; `authorize('update')` | `updateAdminTemplate` (metadata only, no fields) | "Template updated" (FTpl:375) |
| Failure create | none | none | "Could not create template" + "Please correct the errors and try again." or "An unexpected error occurred…" (FTpl:636-643, 298-301) |
| Failure update | none | none | "Could not update template" + "An unexpected error occurred. Please try again." (FTpl:362-367) |
| Validation | rules | none | "Please fix the highlighted fields" (FTpl:629-633) |

No confirm step. Audit log: none seen (UNVERIFIED).

**f. States.**
- Empty: "No templates yet" / "Click Create template to add the first form template." (VTpl:195-199).
- "Loading editor…" on the Create button while SurveyJS loads (VTpl:188).
- Edit button shows "Loading…" while submitting (VTpl:256).

**g. Live.** No polling. SurveyJS lazy-loaded (VTpl:145). Alpine re-syncs the JSON row payload on `livewire:morph.updated` (VTpl:166-171).

**h. Files.** None on this page.

**i. Logic in page class.** FTpl holds the SurveyJS field normalisation (`createTemplateFromSurvey`, FTpl:239-243), field-type side effects (FTpl:421-449), the `is_default` sync (FTpl:568-576), and the create/update orchestration. Branch: `BCtlTpl:47-84` covers metadata only. The fields path has no equivalent (see l.1).

**j. Dead.** `therapistOptionsForSelect()` (FTpl:209-226) has no callers in `M` (grepped including blades and tests). `createDesignerSchema` is live.

**React (k-m).**
- **k. Endpoints.**
  - `GET /api/admin/templates` (BCtlTpl:33-38): exists. Card has `type_label`, `applies_to` ("None" fallback), `fields_count`, `owner_label` ("Unassigned" fallback), `edit` (`AdminTemplateCardResource.php:36-58`).
  - `GET /api/admin/templates/options`: exists, active therapists and types.
  - `POST /api/admin/templates` (BCtlTpl:47-63): exists, but **no `fields` input**. Controller calls `createAdminTemplate` without `fields` (`BCtlTpl:52-60`). `CreateAdminTemplateData` accepts fields and `TemplateService::createAdminTemplate` persists them (`B/app/Domains/Templates/Services/TemplateService.php:98`), so the plumbing exists but is not wired.
  - `PUT /api/admin/templates/{template}` (BCtlTpl:65-84): exists. Metadata-only, same as Filament (`TemplateService.php:103-118`).
- **l. Gaps.**
  1. **No fields designer.** The React create modal has no fields section (`AdminTemplateModal.tsx` in full). Filament's create supports up to N SurveyJS fields. Templates created in React have `fields_count` 0 and cannot be given fields. This is the largest functional gap.
  2. Owner: Filament's "Platform default" is a readonly input with hint "Set from owner selection" (VPart:72-85). React shows text: "Platform default: Yes (platform default)" or "…No (owned by clinician)" (`AdminTemplateModal.tsx:42`; `admin.php:1496, 1519`). Filament says "No (therapist-owned)" (VPart edit:69).
  3. Placeholders: name React "e.g. Knee intake form" (`admin.php:1521`) vs Filament "e.g. Initial assessment". Description React "What this template is for" (`admin.php:1520`) vs Filament "Describe when therapists should use this template." Type React "Select a type" (`admin.php:1501`) vs Filament "Select type".
  4. Hints "1-255 characters" and "1-5000 characters" missing (VPart create:95, 117).
  5. Create subtitle missing in React (`AdminTemplateModal.tsx:22-29` shows subtitle for both create and edit; wording matches `admin.php`). Verify.
  6. Error copy: branch `AdminTemplateRules::messages` lacks `name.max`, `desc.max`, `type.in` (see 5.d). Save-failure toast React "Could not save the template" (`admin.php:1507`) vs Filament "Could not create template" / "Could not update template".
  7. Card description is full text with clamp (`TemplatesPage.tsx:123`). Filament truncates to 160 chars (VTpl:227).
  8. Owner change: React clears `therapist_id` on switch to admin (`AdminTemplateModal.tsx:33`). Filament leaves the therapist id (no reset). Minor.
  9. Toasts "Template created" / "Template updated" match (`admin.php:1505-1506`).
- **m. Readability.** `TemplateLibrary` is a clean shared component (`TemplatesPage.tsx:61-138`). `AdminTemplates` is short. `AdminTemplateModal` uses the dialog id `${prefix}-form-blueprint` (`:25`), an odd name. The field name `therapist_id` in the form is the encrypted id, which is clear.

---

## 6. Seeds (FSeed, VSeed; React `admin/Seeds.tsx` + `lib/api/admin/system.ts:163-179`)

**a. Meta.** Class `Seeds` (final, FSeed:19). View `filament.admin.pages.seeds`. CSS `seeds.css` (VSeed:7). Slug `seeds`. Nav label "Seeds", group **System**, sort 36, icon `heroicon-o-circle-stack`, no badge.

**b. Data inventory.** Three catalog items from `CatalogSeederKey`, rendered from `CatalogSeederResource`: key, label, description, confirm_title, confirm_body, button_label. Copy:
- Subscription plans: "Seed Free Trial, Starter, and Basic plans (idempotent by name)." (`B/app/Core/Seeds/Enums/CatalogSeederKey.php:45`).
- ROM / physical exam templates.
- Admin accounts: "Seed admin@example.com (and admin2/admin3). Password: password." (`CatalogSeederKey.php:47`). Confirm body: "creates or updates admin@example.com, admin2@example.com, and admin3@example.com (password: password)." (`:65`).

**c. Tables / grids.** Card list, one card per seeder. Button label per item.

**d. Forms / modals.** Confirm modal "Run catalog seeder?" (VSeed:81). Body: bold `pendingTitle` and `pendingBody` (VSeed:87-90). Buttons: Cancel, "Run seeder" with busy "Seeding…" (VSeed:92-110).

**e. Actions.** `runCatalogSeeder($key)` (FSeed:64-93). Unknown key → `ValidationException` "Unknown catalog seeder." on key `key` (FSeed:68-73). Rate limit 10/60 per admin, message "Too many seed runs. Please wait a minute and try again." (FSeed:23-25, 78-79). Writes via `RunCatalogSeederAction`. Success "{label} seeded successfully." (FSeed:86). Failure "Could not run {label}. Check logs and try again." (FSeed:89). Audit: not read (UNVERIFIED). No env gate.

**f. States.** None beyond loading. No empty state.

**g. Live.** None.

**h. Files.** None.

**i. Logic in page class.** Rate limiter inline in the page (FSeed:76-82), duplicated in `BCtlSeed:52-58`. Otherwise thin.

**j. Dead / gating.** No dead code. Gated by `Gate runCatalogSeeder` = `isAdmin` (AppServiceProvider.php:289-292), plus `mount` authorize (FSeed:51-54), plus 10/min per admin. No environment gate. The admin-accounts seeder creates known-password accounts, and the page can run it in production with a confirm click. Flag for reviewers.

**React (k-m).**
- **k. Endpoints.** `GET /api/admin/seeds` (BCtlSeed:32-37): exists, same copy and keys as Filament. `POST /api/admin/seeds` (BCtlSeed:39-68): exists, same Gate, limiter (10/60), 500 "Could not run X. Check logs and try again.", 429 on rate. Missing: none.
- **l. Gaps.** Copy matches (subtitle `admin.php:1229` matches Filament). Confirm body matches. Failure toast: React uses generic "Seed run failed" (`admin.php:1233`; `system.ts:177`). Filament shows the specific message. Whether the server message surfaces is UNVERIFIED. Rate-limit message: UNVERIFIED on the React side.
- **m. Readability.** Clean and short. `confirmDisabled={run.isPending || pending === null}` is readable. Good example for the others.

---

## 7. Cross-check summary (React gaps by severity)

1. **Templates: no fields designer, and the API ignores `fields`** (`BCtlTpl:52-60`; `TemplateService.php:98`). Filament: `FTpl:239-243, 277-285`; `VPart create-template-modal:183-214`.
2. **Raw slug labels** for body area, difficulty and target muscle, in the list filter, card classification, detail classification, and wipe select. Source: `BPres:29-31` and `valueOptions` (`lib/api/admin/exercises.ts:111`). Filament: `VEd:127-135`, `VImp:275`, JS title-case.
3. **Session usage has no Patient ID column**, and drops the capped notice (`AdminExerciseUsageResource.php:30-33`; VPart session-usage:83, 91, 5, 105).
4. **Delete confirm copy and session-link hint missing** (`ExerciseDetailsPage.tsx:375-391`; VPart delete-confirm:2-14).
5. **Wipe confirm copy diverges** (`ExerciseLibraryImport.tsx:164-181`; VImp:405-479).
6. **Delete-by-name search: no debounce, no reset, different placeholder, no subtitle** (`ExerciseLibraryImport.tsx:31, 53-56, 183-204`; VImp:481-500).
7. **Detail page structure**: no Exercise ID row, no separate Description/Instructions/Video/Audit cards, physio i18n keys, "—" placeholders absent, audit date format differs (`ExerciseDetailsPage.tsx:207-263`; VEd:145-197).
8. **Attachments**: no thumbnails, no new-tab links, different hint copy (`ExerciseAttachments.tsx:56-62`; `FileList.tsx:27-30`; `portal.php:29`).
9. **Form field order and hints** (`ExerciseDetailFields.tsx:63-86`; VClin:7-80).
10. **Exercises stats captions, card tag order and chips, cover placeholder, hover-cover focus and keyboard** (`ExercisesPage.tsx:140-144, 176-187`; `ExerciseCoverPlaceholder.tsx`; `HoverPlayCover.tsx:53-57`; VEx:50-75, 170-202; animated-cover blade:20-29).
11. **Template placeholders, hints, platform-default copy, error messages, card truncation** (`admin.php:1496, 1501, 1519-1521`; VPart create/edit-template-modal).
12. **Detail URL param** `?exercise=` vs `exercise_id` (`ExercisesPage.tsx:108`; FEd:96).

Extra React-only: "Exercise actions" dropdown on Exercises (`ExercisesPage.tsx:162-171`).

---

## 8. UNVERIFIED list
- Main Alpine JS (`public/js/filament/...`): not in the scratchpad. Debounce (350 ms), title-case helpers, session-usage watchers and reduced-motion handling were taken from `B/.worktrees/booking-appointment/public/js/filament/...`, a different branch.
- Server default sort and search columns for `ListExerciseLibraryAction` / `ListExerciseSessionUsageAction` (not read).
- `DeleteExerciseDocumentFileAction` and `WipeExercisesChunkJob` storage cleanup (not read).
- Audit action names for create, update, document upload, template and seed actions (only `exercise.deleted` confirmed, `DeleteExerciseAction.php:46-52`).
- `ExerciseVideoUrl::MAX_LENGTH` (React hard-codes 2048 in `ExerciseDetailFields.tsx:85`; Filament uses the same constant).
- How `useApiMutation` surfaces 422/500 server messages in toasts (affects Seeds, Delete exercise and Upload errors).
- `TemplatePolicy` details; `x-name-capitalize` directive behaviour; Filament reduced-motion handling in `tmAnimatedCover`.
- `loadExerciseEditFields` call sites in main JS.
- Arabic strings: `B/lang/ar/admin.php` not compared.
- Filament nav active-state when on `exercise-details` (Exercises highlighted or not).