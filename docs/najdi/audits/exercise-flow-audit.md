# Exercise Flow Audit (Library, session Create, Add Exercise, edit/view)

Date: 2026-10-05
Branch: `booking-appointment`
Scope: Phase 1, read-only. No application code, schema, test or record was modified.

Method notes (so the findings can be weighed):

- Static trace of every entry point, plus read-only SQL against the dev DB (`SELECT` only).
- One throwaway Livewire test (written under `tests/`, run on the test DB through `artisan test`, then deleted) to check what the server does with a given payload.
- One Playwright probe (script and screenshots in the session scratchpad, outside the repo) that drove the real session "Create exercise" modal as the seeded demo therapist (user 4). Every `/livewire/update` request was aborted client-side, so nothing reached the server. The probe only creates a login session; it writes no exercise rows.

## 1. Summary

| Bug | Verdict |
|-----|---------|
| 2. Library "Edit exercise" modal shows empty Video URL, and saving wipes the stored URL | **Confirmed.** Root cause is in the physio library JS, not the backend. A save permanently nulls `video_url`. |
| 1. Session "Create exercise" does not persist Video URL | **Not reproduced.** The client sends `createData.video_url` and the server stores it (details in section 4). The most likely explanation is that the exercise was judged by the library Edit modal, which cannot show the URL because of bug 2. This is an inference, not a proof. |
| 3. Other fields empty in the View tab | **No mapping gap found** for any field except `video_url`, and only in the library edit path. The View tab reads every field from `ExerciseLibraryRowPresenter::toPhysioDetailsArray()`. An empty cell there means the DB value is empty or null. Check the specific row with the query in section 9. |

The whole defect is a front-end gap in one file plus a backend that silently treats "key absent" as "set to null".

## 2. Data model (item 5)

One `exercise` table, plus a per-session assignment row in `session_exercise`.

| Table | Holds | Written by |
|-------|-------|------------|
| `exercise` ([migration](../../../database/migrations/2026_04_29_000022_create_exercise_table.php), [video_url migration](../../../database/migrations/2026_07_21_000001_add_video_url_to_exercise_table.php)) | name, `desc`, instructions, `video_url`, `target_munscle`, `body_area`, `difficulety_klevel`, `equipment_needed`, `is_active`, `is_default`, `user_id` (owner), `source_exercise_id` (import) | `CreateExerciseAction`, `UpdateExerciseAction` |
| `session_exercise` ([migration](../../../database/migrations/2026_04_29_000024_create_session_exercise_table.php)) | `session_id`, `exercise_id`, sets, reps, weight, `duration_seconds`, `eequipment`, notes. Unique on (`session_id`, `exercise_id`). | `SessionExerciseService::add/update/remove` |

Consequences:

- The session "Create exercise" modal writes **only** to `exercise`, owned by the therapist (`user_id` = therapist, `is_default = false`). It never writes `session_exercise` directly. After saving, it closes and reopens the Add Exercise modal with the new id preselected ([SessionExerciseLogModal.php:287-307](../../../app/Filament/Physio/Patients/Livewire/SessionExerciseLogModal.php#L287-L307)). So a session-created exercise **is** in the therapist library, and uses the same Action as the library page. That part is consistent.
- The **pencil on a session exercise row edits the assignment only** (sets, reps, weight, duration, `eequipment`, notes, or swap to another library exercise). It does not edit library fields ([ManagesSessionPanelExercises.php:183-260](../../../app/Filament/Physio/Patients/Concerns/ManagesSessionPanelExercises.php#L183-L260)). `session_exercise.eequipment` is a separate column from `exercise.equipment_needed`. This is by design but easy to mistake for one field. There is no "edit the library exercise" path from a session row.
- No soft deletes. `Exercise` has no `SoftDeletes`; delete is a hard delete guarded by `ExerciseCannotBeDeleted` when sessions reference it.
- Templates do not create or copy exercises. `app/Domains/Templates` is clinical form templates (also stated in [exercise-visibility.md](exercise-visibility.md)).

## 3. Entry point map (item 1)

All library writes go through `CreateExerciseAction` / `UpdateExerciseAction` (domain `Exercises`), table `exercise`. The Action, DTO and Repository are shared. **The divergence is entirely in the UI layer.**

| # | Entry point | Class / view | Form schema | Calls | DTO | Service/Repo | Table |
|---|-------------|--------------|-------------|-------|-----|--------------|-------|
| E1 | Physio Library: list | `Physio\Pages\Exercises::mount` | n/a | `ListExerciseLibraryAction` | `ListExerciseLibraryData`, `ExerciseLibraryQueryData` | `ExerciseRepository::paginateForPhysioTherapist` | `exercise` |
| E2 | Physio Library: create | `Exercises::submitCreateExercise` ([Exercises.php:165](../../../app/Filament/Physio/Pages/Exercises.php#L165)), trait `ManagesPhysioExerciseCreateForm` | [create-exercise-modal.blade.php](../../../resources/views/filament/physio/pages/partials/create-exercise-modal.blade.php) (wire:model, `createData.*`) | `CreateExerciseAction` | `CreateExerciseData` via `ExercisePayloadNormalizer::toCreateData` | `ExerciseRepository::create` | `exercise` |
| E2b | Physio Library: create (JSON/array variant) | `Exercises::createExercise(array)` ([Exercises.php:186](../../../app/Filament/Physio/Pages/Exercises.php#L186)) | caller-supplied array | `CreateExerciseAction` | same | same | `exercise` |
| E3 | Physio Library: edit | Alpine in [public/js/filament/filament/exercises.js](../../../public/js/filament/filament/exercises.js) + `Exercises::loadExerciseEditFields` / `updateExercise` (via trait `HandlesPhysioExerciseWrite`) | [physio-exercise-edit-form-fields-alpine.blade.php](../../../resources/views/filament/physio/pages/partials/physio-exercise-edit-form-fields-alpine.blade.php) (`editDraft.*`) | `UpdateExerciseAction` | `UpdateExerciseData` via `toUpdateData` | `ExerciseRepository::update` | `exercise` |
| E4 | Physio exercise details: view | `Physio\Pages\ExerciseDetails::mount` | [exercise-details.blade.php:312-335](../../../resources/views/filament/physio/pages/exercise-details.blade.php#L312-L335) | n/a | `ExerciseLibraryRowPresenter::toPhysioDetailsArray` | `findForPhysioDetails` | `exercise` |
| E5 | Physio exercise details: edit | `ExerciseDetails::updateExercise` / `resetEditForm` | [exercise-details-edit-modal.blade.php](../../../resources/views/filament/physio/pages/partials/exercise-details-edit-modal.blade.php) (`editData.*`, Livewire) | `UpdateExerciseAction` | same | same | `exercise` |
| S1 | Session "Create exercise" | `SessionExerciseLogModal::submitCreateExercise` (same trait as E2) | **same** `create-exercise-modal` partial, included with `session-physio-exercise` id prefix ([session-exercise-log-modal.blade.php:143-153](../../../resources/views/filament/physio/patients/livewire/session-exercise-log-modal.blade.php#L143-L153)) | `CreateExerciseAction` | same | same | `exercise` |
| S2 | Session "Add Exercise" picker | `SessionExerciseLogModal::saveExercise` ([:322-365](../../../app/Filament/Physio/Patients/Livewire/SessionExerciseLogModal.php#L322-L365)) | [add-session-exercise-modal.blade.php](../../../resources/views/filament/physio/patients/sessions/partials/add-session-exercise-modal.blade.php), `exerciseForm_*` | `SessionExerciseService::add` | `AddExerciseToSessionData` | `SessionExerciseRepository::add` | `session_exercise` |
| S3 | Session row edit (pencil) | `CaseSessionPanel` via trait `ManagesSessionPanelExercises::editExercise/updateExercise` | inline row, `exerciseEditForm_*` | `SessionExerciseService::update` | `AddExerciseToSessionData` (reused for update) | `SessionExerciseRepository::update` | `session_exercise` |
| S4 | Session row delete | `ManagesSessionPanelExercises::confirmRemoveExercise/removeExercise` | confirm row | `SessionExerciseService::remove` | n/a | `SessionExerciseRepository::remove` | `session_exercise` |
| A1 | Admin library create/edit/details | `Admin\Pages\Exercises`, `ExerciseDetails`, trait `HandlesAdminExercisePayload` | `admin-exercise-form-fields` (wraps `shared/exercises/clinical-form-fields`), `admin-exercise-edit-form-fields-alpine` | same two Actions | same DTOs | same | `exercise` |
| P1 | Patient portal display | `PatientPortalRepository` loads `sessionExercises.exercise` relation; [case-detail.blade.php:408](../../../resources/views/filament/patient/pages/case-detail.blade.php#L408) reads `video_url` | n/a | n/a | n/a | n/a | reads `exercise` |

Admin and physio share the Action layer and the `ExerciseFormRules` class, but use different rule sets and different markup.

## 4. Root cause, bug 1 (session "Create exercise" does not save Video URL)

**Not reproduced.** Evidence at each hop:

1. Form field: input `#session-physio-exercise-video-url`, `wire:model.blur="createData.video_url"` ([create-exercise-modal.blade.php:154-165](../../../resources/views/filament/physio/pages/partials/create-exercise-modal.blade.php#L154-L165)). Field name, Livewire property (`createData.video_url`), DTO property (`videoUrl`) and column (`video_url`) all line up. The sync map at [:10-20](../../../resources/views/filament/physio/pages/partials/create-exercise-modal.blade.php#L10-L20) includes it.
2. Client: the Playwright probe filled the real session modal and submitted. The final Livewire request (aborted before reaching the server) carried `calls: submitCreateExercise` and `updates` containing `createData.video_url = "https://example.com/probe"`, plus `body_area`, `difficulety_klevel`, `desc`, `instructions`, `equipment_needed`. `theralinkSyncMappedFormToWire` ([modal-draft.js:370](../../../public/js/filament/filament/modal-draft.js#L370)) works.
3. Server: a throwaway Livewire test set `createData` with a `video_url` and called `SessionExerciseLogModal::submitCreateExercise`. The row stored `video_url`, `equipment_needed`, `body_area`, `desc`, `instructions` correctly.
4. Same Action, not a different one: `persistPhysioExerciseFromCreateForm()` ([ManagesPhysioExerciseCreateForm.php:95-114](../../../app/Filament/Physio/Concerns/ManagesPhysioExerciseCreateForm.php#L95-L114)) is shared by the library page and the session modal. `Exercise::$fillable` includes `video_url` ([Exercise.php:30](../../../app/Domains/Exercises/Models/Exercise.php#L30)); no cast interferes; the repository does not whitelist columns.

Most likely explanation for the report: the exercise was created correctly, then opened in the library **Edit** modal, where Video URL is always blank (bug 2), so it looked unsaved. Unproven alternatives that I could not exclude:

- A stale draft in the Alpine `formDrafts` store. `sessionCreateExercise` draft restore writes Livewire state ([modal-draft.js applyDraft](../../../public/js/filament/filament/modal-draft.js)), and the submit then re-syncs from the DOM. I did not test restore-then-submit.
- The reporter's real session may have had JS errors that the probe session did not.

Ask for the exercise id if bug 1 is still seen after Phase 2; section 9 shows how to check that row.

## 5. Root cause, bug 2 (library Edit modal empty, and save wipes the URL)

Confirmed, in [public/js/filament/filament/exercises.js](../../../public/js/filament/filament/exercises.js), which has **zero** references to `video_url`. Admin's equivalent file, `public/js/filament/admin/admin-exercises-list.js`, handles it at lines 39, 222 and 313.

| Where | Problem |
|-------|---------|
| `emptyEditDraft()` [exercises.js:119-129](../../../public/js/filament/filament/exercises.js#L119-L129) | No `video_url` key. The bound input `x-model="editDraft.video_url"` ([physio-exercise-edit-form-fields-alpine.blade.php:108-115](../../../resources/views/filament/physio/pages/partials/physio-exercise-edit-form-fields-alpine.blade.php#L108-L115)) therefore starts `undefined` and renders empty. |
| `openEditModal()` draft build [exercises.js:1164-1173](../../../public/js/filament/filament/exercises.js#L1164-L1173) | Builds `editDraft` without `video_url`. |
| `openEditModal()` server fetch [exercises.js:1183-1191](../../../public/js/filament/filament/exercises.js#L1183-L1191) | Copies only `fields.desc` and `fields.instructions`. The server **already returns** `video_url` ([Exercises.php:375-390](../../../app/Filament/Physio/Pages/Exercises.php#L375-L390)); the client ignores it. |
| `editDraftPayload()` [exercises.js:1217-1237](../../../public/js/filament/filament/exercises.js#L1217-L1237) | The payload sent to `wire.updateExercise` has no `video_url` key. |

Why the card list does not carry it: `toPhysioLibraryArray()` unsets `desc` and `instructions` ([ExerciseLibraryRowPresenter.php:45](../../../app/Domains/Exercises/Presenters/ExerciseLibraryRowPresenter.php#L45)), and `loadExerciseEditFields` is the lazy fetch for them. `video_url` stays on the list row but the edit draft never reads it either.

**Does saving wipe the URL? Yes.** Backend chain:

1. `updatePhysioExercise()` validates the payload; with no `video_url` key, `validate()` returns no such key ([HandlesPhysioExerciseWrite.php:93-102](../../../app/Filament/Physio/Concerns/HandlesPhysioExerciseWrite.php#L93-L102)).
2. `ExercisePayloadNormalizer::toUpdateData` reads it through `stringOrNull`, which returns `null` for an absent key ([ExercisePayloadNormalizer.php:122, 129-136](../../../app/Domains/Exercises/Support/ExercisePayloadNormalizer.php#L122)).
3. `UpdateExerciseAction` writes `'video_url' => filled(...) ? ... : null` unconditionally ([UpdateExerciseAction.php:42](../../../app/Domains/Exercises/Actions/UpdateExerciseAction.php#L42)).

Verified by running the exact key set `editDraftPayload()` sends today against a row with `video_url = https://example.com/keep`: after `updateExercise`, `video_url` was `null`. Every library edit save, even one that only changes the description, silently destroys the URL.

The other fields are not affected by this bug: `desc`, `instructions`, `target_munscle`, `body_area`, `difficulety_klevel`, `equipment_needed`, `is_active` are all in the draft and the payload.

The details page edit (E5) is **not** affected: `ExerciseDetails::$editData` and `resetEditForm()` include `video_url` ([ExerciseDetails.php:85-95, 364-380](../../../app/Filament/Physio/Pages/ExerciseDetails.php#L85-L95)).

Existing tests encode the gap: the physio update tests ([ExercisesPageTest.php:166, 401](../../../tests/Feature/Filament/Physio/ExercisesPageTest.php#L401)) never send or assert `video_url`.

## 6. Field trace table (item 2)

Legend: **Y** present and working. **n/a** not applicable. **GAP** missing. "Read back on edit" is how the edit form is prefilled. "View" is the details page E4 (admin details and portal noted where different).

Library columns shared by all rows: `$fillable` contains every field, no `$guarded`, no mutating casts (only booleans and `source_exercise_id`). The repository does not whitelist writes.

| Field (column) | E2 Library create | S1 Session create | E3 Library edit (Alpine) | E5 Details edit | In DTO (Create / Update) | Mapped in Action | Written to DB | E3 read-back | E5 read-back | View (E4) |
|---|---|---|---|---|---|---|---|---|---|---|
| name | Y | Y | Y | Y | Y / Y | Y (re-cased via `NameCasing`) | Y | Y list row | Y | Y |
| `desc` | Y | Y | Y, lazy via `loadExerciseEditFields` | Y | Y / Y | Y | Y | Y (fetched) | Y | Y |
| instructions | Y | Y | Y, lazy | Y | Y / Y | Y | Y | Y (fetched) | Y | Y ("Exercise flow") |
| **video_url** | Y | Y | **GAP** (input exists, no draft key, not in payload) | Y | Y / Y (`videoUrl`) | Y | Y on create; **nulled on E3 save** | **GAP** (server returns it, JS drops it) | Y | Y ("Watch exercise video") |
| `target_munscle` | Y | Y | Y | Y | Y / Y | Y | Y | Y (list row) | Y | Y |
| `body_area` | Y | Y | Y | Y | Y / Y | Y | Y | Y (list row) | Y | Y |
| `difficulety_klevel` | Y | Y | Y | Y | Y / Y | Y | Y | Y (list row) | Y | Y |
| `equipment_needed` | Y | Y | Y | Y | Y / Y | Y | Y | Y (list row) | Y | Y |
| `is_active` | Y | Y | Y | Y | Y / Y | Y | Y | Y | Y | Y |
| `is_default` | n/a (forced false) | n/a (forced false) | n/a (preserved from row) | n/a | Y / Y | Y | Y | n/a | n/a | n/a |
| `user_id` | from auth | from auth | from auth (admin keeps owner) | same | Y / Y | Y | Y | n/a | n/a | n/a |
| `source_exercise_id` | n/a (import only) | n/a | n/a | n/a | Create only | Create only | Y | n/a | n/a | n/a |
| Attachments (`exercise_documents`) | Y (upload after create) | Y | separate path | separate path | `UploadExerciseDocumentFileData` | separate Action | Y | n/a | n/a | Y gallery |

Other surfaces: admin details/list JS handles all fields including `video_url`; patient portal case detail reads `video_url` ([case-detail.blade.php:408](../../../resources/views/filament/patient/pages/case-detail.blade.php#L408)); the session row only shows body area ([case-session-panel.blade.php:587](../../../resources/views/filament/physio/patients/livewire/case-session-panel.blade.php#L587)).

Bug 3 conclusion: for an exercise whose View tab shows Body area, Target muscle, Equipment, Description and Exercise flow all empty, there is no mapping fault on the read side. Those columns are empty in the DB (or the row came from an import with sparse data; imports set `video_url = null`, see `ImportSingleExerciseFromLibraryRowActionTest`). Run the section 9 query on that exercise id before assuming otherwise. In the dev DB the 17 seeded rows have body area and target muscle filled; 9 lack equipment.

## 7. Inconsistencies, ranked (item 6)

### High

1. **Library edit drops `video_url` end to end** (section 5). Silent data loss on every library edit save.
2. **Backend treats an absent key as "set to null".** `toUpdateData` + `UpdateExerciseAction` have no concept of "field not provided", so any caller that omits a key wipes it. This turns any future front-end omission into data loss. It is the defense-in-depth half of finding 1.

### Medium

3. **Physio vs admin validation drift** ([ExerciseFormRules.php:43-77](../../../app/Domains/Exercises/Requests/ExerciseFormRules.php#L43-L77)). Physio: `body_area` must be in the catalog, `difficulety_klevel` is `required`. Admin: `body_area` is free text (max 255), difficulty optional, plus `is_default` required. Video URL is validated the same way in both (`url`, max 2048).
4. **"Required" difficulty is not actually enforced for physio.** `physioValidationValues()` appends `'Not specified'` ([ExerciseJsonCatalog.php:67-70](../../../app/Domains/Exercises/Support/ExerciseJsonCatalog.php#L67-L70)), so the default placeholder passes `required|in`, then `choiceOrNull` maps it to `null`. The UI shows `*` Required (create modal [:126](../../../resources/views/filament/physio/pages/partials/create-exercise-modal.blade.php#L126)) but a null difficulty can be saved.
5. **Domain guard is narrower than the form rules.** `ExerciseFieldGuard::assertValid` checks name, target muscle, difficulty and video URL, but not `body_area`, field lengths of desc/instructions/equipment, or booleans ([ExerciseFieldGuard.php:11-35](../../../app/Domains/Exercises/Support/ExerciseFieldGuard.php#L11-L35)). Rules and guard use different URL checks (Laravel `url` vs `FILTER_VALIDATE_URL`). Anything that calls the Action without the form (import, a future API) skips the form rules.
6. **Form schemas are duplicated by hand, five variants:** [create-exercise-modal](../../../resources/views/filament/physio/pages/partials/create-exercise-modal.blade.php), [physio-exercise-edit-form-fields-alpine](../../../resources/views/filament/physio/pages/partials/physio-exercise-edit-form-fields-alpine.blade.php), [exercise-details-edit-modal](../../../resources/views/filament/physio/pages/partials/exercise-details-edit-modal.blade.php), [shared/exercises/clinical-form-fields](../../../resources/views/filament/shared/exercises/clinical-form-fields.blade.php) (admin only), and the two admin Alpine/modal partials. They have already drifted: labels ("Equipment" vs "Equipment needed", "Difficulty" vs "Difficulty level"), required markers, hints. The shared partial is used only by admin.
7. **Two client-state models for the same record:** Livewire `createData` / `editData` (E2, S1, E5) versus Alpine `editDraft` plus a hand-built payload (E3). The E3 model is the one that diverged.
8. **Validation messages are duplicated** in `ManagesPhysioExerciseCreateForm::createExerciseFormMessages()` ([:173-193](../../../app/Filament/Physio/Concerns/ManagesPhysioExerciseCreateForm.php#L173-L193)) and `ExerciseDetails::messages()` ([:391-420](../../../app/Filament/Physio/Pages/ExerciseDetails.php#L391-L420)).

### Low

9. **Two picker implementations** for the same query: `SessionExerciseLogModal::availableExercisesForSelect` (search + body area + target muscle filters, [:149-167](../../../app/Filament/Physio/Patients/Livewire/SessionExerciseLogModal.php#L149-L167)) and `ManagesSessionPanelExercises::availableExercisesForSelect` (search + `keepExerciseId`, no filters, [:136-169](../../../app/Filament/Physio/Patients/Concerns/ManagesSessionPanelExercises.php#L136-L169)). Both call `paginateOrSearchForPhysioSessionPicker`, so scoping is identical, but the signatures and behavior have already drifted.
10. **Add Exercise picker visibility is consistent where it matters.** It uses the same predicate as `isAssignableByPhysio`: active defaults plus the therapist's own custom exercises, filtered by per-therapist effective visibility ([ExerciseRepository.php:292-326, 498-503, 627-641](../../../app/Domains/Exercises/Repositories/ExerciseRepository.php#L627-L641)). Inactive exercises are hidden from new assignment but a row already assigned keeps working through the pencil (`keepExerciseId`, and the guard that only re-checks assignability on swap). The picker returns only 4 columns, which is fine for a name list. No soft-delete handling is needed.
11. **Session rows give no way to edit the library exercise itself** and use `eequipment`, a different column from `equipment_needed`. Confusing, not a bug.
12. **`createExercise(array)` (E2b) is a second public create endpoint** with a rate limiter, next to `submitCreateExercise`. Confirm it still has a caller before Phase 2.
13. **Unverified:** draft restore into a `wire:ignore` create form followed by re-sync from the DOM (section 4). Needs a browser test, not a code read.

## 8. Test coverage per entry point (item 7)

| Entry point | Existing | Missing |
|-------------|----------|---------|
| E2 Library create | `ExercisesPageTest` (create, attachments, validation failure, 17 tests in file); `CreateExerciseActionTest` | Create **with a non-empty `video_url`** and assert persisted (the file only sends `''`). Invalid-URL rejection. |
| S1 Session create | none (`submitCreateExercise` is only called on `Exercises::class`, never `SessionExerciseLogModal`) | Whole flow: create from session with video URL and every field, row owned by therapist, `is_default=false`, new id preselected, closed-case guard, validation errors. |
| S2 Add Exercise picker | `SessionExerciseAddComboboxTest`, `SessionExercisePickerFiltersTest`, `ExerciseAssignGuardTest`, `AddExerciseToSessionActionTest` | Newly created exercise appears in the picker (library and session create). Inactive and other-therapist exclusion is partly covered; confirm. |
| S3 pencil edit | `ExerciseAssignGuardTest` (swap guard), `UpdateExerciseInSessionActionTest`, `PatientMobileFlowTest` | Assignment-only fields round trip; confirm it does not touch library fields. |
| S4 delete | `RemoveExerciseFromSessionActionTest` | none material |
| E3 Library edit | `ExercisesPageTest:367, 401` (call `updateExercise` with a handcrafted payload) | **Any assertion that `video_url` is prefilled and preserved.** A test of the JS payload shape. `ExercisesPageJavascriptTest` only checks URL-state chips and infinite loading and does not execute Alpine. |
| E4 View | only indirect | View tab shows every saved field including video link. |
| E5 Details edit | `ExercisesPageTest:150-175` | Prefill of `video_url`; save keeps it; invalid URL. |
| Action / DTO | `UpdateExerciseActionTest` (3), `CreateExerciseActionTest` (4); neither mentions `video` | Update preserves an unchanged `video_url`; update with omitted field leaves it intact (after the Phase 2 semantics change). |
| P1 Portal | `CaseDetailExerciseAttachmentsTest` sets `video_url` | OK |

Pest never executes Alpine or the physio `exercises.js` (see memory note on the jsdom harness), which is why bug 2 shipped with a green suite. Any Phase 2 test for E3 needs either a jsdom run of the draft/payload functions or an assertion on a server-built payload rather than a JS-built one.

## 9. Data risk and read-only detection (item 8 of the brief)

**Risk:** any non-default exercise that had a `video_url` and was later saved from the library Edit modal now has `video_url = NULL`. The audit log does not help recovery: `UpdateExerciseAction` logs `exercise.updated` with no old or new values ([UpdateExerciseAction.php:52-56](../../../app/Domains/Exercises/Actions/UpdateExerciseAction.php#L52-L56)), so the lost URL is not in `audit_logs` (columns `old_values` / `new_values` exist but are empty for this event).

**Dev DB, measured today (read-only):** 17 exercises, 0 with a `video_url`, 8 non-default custom exercises, 0 rows where `created_at <> updated_at` for custom exercises, 0 `exercise.*` rows in `audit_logs`. So nothing has been lost locally and there is nothing to recover here. Production and staging are unknown.

Run these `SELECT`s on each real environment. They modify nothing.

```sql
-- 1. Rows that were edited after creation and have no URL: candidates for a lost URL.
--    Cannot distinguish "never had one", so treat as suspects, not as proof.
SELECT id, user_id, name, created_at, updated_at
FROM exercise
WHERE is_default = false
  AND video_url IS NULL
  AND updated_at > created_at + interval '1 second'
ORDER BY updated_at DESC;

-- 2. Were any edited through the app (audit trail of exercise.updated)?
SELECT a.entity_id AS exercise_id, count(*) AS edits, max(a.created_at) AS last_edit
FROM audit_logs a
WHERE a.action = 'exercise.updated'
GROUP BY a.entity_id
ORDER BY last_edit DESC;

-- 3. Recovery compare against a restored backup (load the dump into a scratch DB,
--    never into the live one), then diff:
--    SELECT b.id, b.video_url
--    FROM backup.exercise b JOIN exercise e ON e.id = b.id
--    WHERE b.video_url IS NOT NULL AND e.video_url IS NULL;
```

Rows from query 1 that also appear in query 2 are the likeliest victims. The only reliable source of the original URL is a pre-edit backup or the therapist.

Also ask the user for the exercise id behind the screenshot (bug 3) and run:

```sql
SELECT id, user_id, name, is_default, "desc", instructions, video_url, target_munscle,
       body_area, equipment_needed, difficulety_klevel, source_exercise_id, created_at, updated_at
FROM exercise WHERE id = :id;
```

If `source_exercise_id` is set the row is an import and sparse data is expected.

## 10. Proposed Phase 2 scope (for approval)

Goal: one definition of the exercise field set, one create path, one update path, one set of rules, same behavior in every entry point. Keep the existing DDD layout; do not change the schema.

**P2-1. Fix the data loss first (smallest, highest value).**
- `exercises.js`: add `video_url` to `emptyEditDraft`, the draft built in `openEditModal`, the `loadExerciseEditFields` copy, and `editDraftPayload`.
- Make the update path safe against omitted keys: `UpdateExerciseData` / `toUpdateData` / `UpdateExerciseAction` write only the fields that were provided, so a missing key never nulls a column. An explicit empty string still clears it. (Needs your decision, see questions.)

**P2-2. One shared rule and field definition.**
- Single source of truth for the exercise field list (keys, labels, limits) used by rules, messages, DTO mapping and views. Extend `ExerciseFormRules` rather than adding a class, and move the duplicated messages into it.
- Align physio and admin rules where they should match; keep deliberate differences (admin `is_default`, admin free-text `body_area`) explicit and documented.
- Make "required difficulty" honest: either enforce it (reject `Not specified`) or remove the required marker.
- Have `ExerciseFieldGuard` cover the same field limits as the rules so the Action is safe when called without the form.

**P2-3. One form schema for the physio surfaces.**
- Replace the hand-copied create, library edit and details edit markup with one shared partial parameterised by the Livewire/Alpine prefix, the way `shared/exercises/clinical-form-fields` already is for admin. Decide in P2-3 whether library edit moves from `editDraft` to Livewire `editData` (removes the second state model) or keeps Alpine but builds its payload from the shared field list.

**P2-4. One picker query entry.** Collapse the two `availableExercisesForSelect` implementations behind one method (filters optional, `keepExerciseId` optional).

**P2-5. Dead code removal within the change.** The duplicated physio edit markup and messages, `createExercise(array)` if it has no caller, and any helper made unused by P2-2/P2-3.

**P2-6. Pest tests** (from the brief, plus what the audit found):
1. Create from library with video URL (persisted, invalid URL rejected).
2. Create from session with video URL and all fields; owned by therapist; new id preselected.
3. Edit from library keeps all fields prefilled, including `video_url`, and a save without touching the URL preserves it.
4. Edit from session row (assignment fields only; library fields untouched).
5. View tab shows every saved field, including the video link.
6. Add Exercise picker shows the newly created exercise (and still hides inactive and other-therapist ones).
7. Action-level: update with an omitted field leaves it intact.
8. A jsdom check of the library edit draft and payload against the shared field list, so the JS and the field list cannot drift again.

Then run the full suite twice and report both counts, per the brief. No staging, no commit.

**Out of scope unless you ask:** any schema change; renaming the `eequipment` / `target_munscle` / `difficulety_klevel` columns; changing admin product rules; a "recover lost URLs" script (not possible without a backup).

**Questions for you before Phase 2:**
1. Update semantics: should an absent key be left unchanged (my recommendation), with only an explicit empty value clearing a field?
2. Required difficulty: enforce it for physio (reject `Not specified`), or drop the `*`?
3. Library edit: move it to Livewire `editData` (one state model, more server round trips) or keep Alpine and generate the payload from the shared field list?
4. Do you want me to chase bug 1 further? If you can give the exercise id and a console/network capture, the draft-restore theory in section 4 is the one to test.
