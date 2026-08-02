# R2 Orphan Cleanup Recon

Date: 2026-07-22  
Scope: Phase 1 recon only. No application code or tests were changed or run. This report builds on `docs/najdi/audits/therapist-add-delete-recon.md`; it does not repeat that broader add/delete investigation.

## Executive summary

- Database cascades never delete Cloudflare R2 objects. None of the five document models has a deleting/deleted model hook or observer, and PostgreSQL FK cascades do not invoke Laravel Actions, Services, repositories, or Eloquent model events.
- The normal explicit delete actions for `patient_document`, `injury_documents`, and `exercise_documents` do delete the R2 object when their same-table reference count says the path is no longer shared. `DeleteCaseAction` also explicitly deletes injury-document objects before deleting an injury.
- `session_documents` has no upload/delete Action or Service of its own. Deleting a session, deleting its injury, or hard-deleting its uploader deletes the metadata through an FK cascade but leaves the R2 object.
- The retained `exercises_image` legacy table has a model and legacy upload action, but no delete action. The current UI has moved to `exercise_documents`; no production caller of `UploadExerciseImageFileAction` or production reader of `Exercise::images()` was found. The table and code are nevertheless still present, tests still exercise them, and deleting an exercise cascades its legacy rows without deleting their R2 objects.
- The current therapist hard-delete path has the TOCTOU transaction/lock fix in the worktree: `TherapistService::deleteTherapist()` opens a transaction, locks the `users` row, reruns the guard, audits, then calls `forceDelete()`. It does not enumerate or delete any R2 objects inside that structure.
- `User::forceDelete()` directly cascades all four current document tables through their user FKs (at least `uploaded_by`; `patient_document` also has `user_id`). Some can also disappear through parent cascades. Those database deletes bypass every explicit storage-cleanup action and leave objects behind.
- The legacy exercise-image rows intentionally survive therapist hard-delete because `exercise.user_id` is `SET NULL`; `exercises_image` only cascades when the exercise itself is deleted. This is the requested `SET NULL` survivor and must not be swept as therapist-owned data.
- The R2 disk has `'throw' => true`. Existing explicit cleanup actions do not catch storage exceptions or log/audit cleanup failures, so a network/storage exception currently prevents the subsequent DB deletion. They also do not report a false return from `delete()`.
- Existing cleanup tests seed real objects on a faked R2 disk only for explicit patient-document and injury-document deletion. The therapist hard-delete test starts with an empty fake disk and merely asserts it remains empty, so it proves no storage cleanup.

## Current deletion behavior by model/table

| Table/model | Normal explicit delete path | Does that path delete R2? | Direct row delete / FK cascade | Current gap |
|---|---|---|---|---|
| `patient_document` / `PatientDocument` | Filament `PatientFiles::deleteDocument()` -> `DeletePatientDocumentAction` -> `IPatientDocumentService::delete()` -> repository -> Eloquent `delete()` | **Yes**, before the row delete, when the normalized path is nonblank and the action's therapist-scoped same-table reference count is `<= 1` | **No** R2 deletion | Direct service/repository/model deletion and user-FK cascades orphan the object. A thrown R2 exception blocks the row deletion and is not logged/audited. |
| `injury_documents` / `InjuryDocument` | Single document: `PatientCaseDetail` -> `DeleteInjuryDocumentAction` -> service -> repository. Whole case: `DeleteCaseAction` enumerates injury documents, deletes unshared objects, then deletes rows/injury. | **Yes** in both explicit flows, before DB deletion | **No** R2 deletion | Direct service/repository/model deletion and cascades from `injuries` or `users` orphan the object. Storage exceptions block the explicit delete and are not logged/audited. |
| `session_documents` / `SessionDocument` | No document-specific Action, Service, or repository exists. `DeleteSessionAction` detaches exercises and calls `SessionService`/`SessionRepository` to delete the parent `WorkoutSession`. `DeleteCaseAction` also deletes sessions after detaching exercises. | **No** | **No** R2 deletion | Every metadata deletion is cascade-only (`session_id` or `uploaded_by`), so every stored object becomes orphaned. No current application writer for this table was found, but existing/seeded rows remain vulnerable. |
| `exercise_documents` / `ExerciseDocument` | Single attachment: Filament -> `DeleteExerciseDocumentFileAction` -> service -> repository. Whole exercise: `DeleteExerciseAction` enumerates unified documents and invokes that same file action before deleting the exercise. | **Yes**, before the row delete, when a global `exercise_documents` reference count is `<= 1` | **No** R2 deletion | `uploaded_by` user cascades bypass the action. Storage exceptions block the explicit delete and are not logged/audited. Reference counting is limited to this table, which matters for paths duplicated in legacy `exercises_image`. |
| `exercises_image` / `ExerciseImage` (legacy) | No delete Action/Service. `UploadExerciseImageFileAction` still writes it, but no production caller was found. Current Exercise Details upload/read/delete uses unified `exercise_documents`. | **No** | **No** R2 deletion | Direct legacy-row deletion and exercise-FK cascade orphan the object. Therapist hard-delete does not delete these rows because their parent exercise survives via `exercise.user_id SET NULL`. |

### Details and edge behavior

`DeletePatientDocumentAction` and `DeleteInjuryDocumentAction` count path references only within documents associated with the supplied therapist. They can therefore delete an object that is referenced by another therapist's row if cross-therapist metadata ever shares a path. That is a dangling-reference risk rather than an orphan risk, but any shared cleanup implementation should use a cross-owner/global reference check.

`DeleteExerciseDocumentFileAction` counts references globally, but only in `exercise_documents`. Migration `2026_07_21_000004_migrate_exercises_image_to_exercise_documents.php` copied legacy `exercises_image.image_url` values into `exercise_documents.file_path` without removing the legacy rows. A single R2 object can therefore be referenced by both tables. Deleting the unified row must not delete the object while the surviving legacy row still references it, especially during therapist deletion where the exercise/legacy row intentionally survives through `SET NULL`.

None of the document models contains `booted()`, `deleting`, `deleted`, or `forceDeleted` storage logic, and no document observer is registered. Calling `PatientDocument::delete()`, `InjuryDocument::delete()`, `SessionDocument::delete()`, `ExerciseDocument::delete()`, or `ExerciseImage::delete()` therefore removes only metadata.

The only R2 abstraction used by these paths is `PatientDocumentStorage`, whose `DISK` is `r2` and whose path normalizer handles stored URLs as well as object keys. `ExerciseImageStorage` only creates temporary URLs; it has no delete behavior. `config/filesystems.php` maps `r2` to the S3 driver and defaults the bucket to `theralink-documents` with exceptions enabled.

## Therapist `User::forceDelete()` cascade analysis

The currently edited flow is:

`DeleteTherapistAction::execute()` -> `TherapistService::deleteTherapist()` -> `DB::transaction()` -> load profile -> lock therapist `users` row with `lockForUpdate()` -> rerun `ITherapistDeletionGuardRepository::getBlockingReasons()` -> write `therapist.deleted` through `AuditLogService` -> `User::forceDelete()`.

Storage cleanup is absent before, during, and after `forceDelete()`. The transaction and row lock protect the guard/delete TOCTOU boundary, but a PostgreSQL transaction does not itself coordinate or roll back R2 operations.

| Table | How therapist hard-delete can delete the row | Does R2 cleanup run? | Normal guarded-path relevance |
|---|---|---|---|
| `patient_document` | Direct FK cascade from `uploaded_by`; also direct from `user_id` if the deleted user is the document subject | **No** | Uploader-owned documents for another patient are not a guard blocker and can be cascaded on an allowed delete. A patient profile on the therapist user is blocked, but the FK still exists. |
| `injury_documents` | Direct FK cascade from `uploaded_by`; transitively through `injuries -> injury_documents` | **No** | The guard blocks injuries whose `therapist_id` is this user, but uploader-owned documents on another therapist's injury are not blocked and are directly cascaded. |
| `session_documents` | Direct FK cascade from `uploaded_by`; transitively through `workout_sessions -> session_documents` | **No** | Uploaded documents are not guarded. Workout sessions are not themselves a listed guard check, although ordinary therapist-owned injury records generally block the common branch. |
| `exercise_documents` | Direct FK cascade from `uploaded_by`; transitively if an exercise is separately deleted | **No** | Direct uploader cascade is reachable on a zero-footprint therapist. The related exercise survives therapist deletion because `exercise.user_id` is `SET NULL`. |
| `exercises_image` | Only through `exercise_id -> exercise`; there is no user/uploader FK | **No** | **Does not cascade on therapist hard-delete.** The exercise and image row intentionally survive after `exercise.user_id` becomes null. |

Because database-level cascades operate inside `forceDelete()` without hydrating the document models, they cannot invoke `DeletePatientDocumentAction`, `DeleteInjuryDocumentAction`, `DeleteExerciseDocumentFileAction`, `DeleteCaseAction`, or any repository method. No R2 cleanup currently runs as part of the therapist cascade.

The same observation applies to `file_usage`: its `user_id` cascades and `uploaded_by` is set null, but it is usage/accounting metadata rather than an additional authoritative object table. Only `DeleteExerciseDocumentFileAction` currently removes a matching `file_usage` source row explicitly. This does not alter which R2 paths need cleanup, but Phase 2 should avoid treating `file_usage` as a second object owner.

## Existing tests

### Tests that prove explicit storage cleanup

- `tests/Unit/Domains/Patients/Actions/DeletePatientDocumentActionTest.php`
  - Seeds a real object with `Storage::disk('r2')->put(...)`, invokes `DeletePatientDocumentAction`, asserts the object is missing, and asserts the row is gone.
  - Separately seeds a shared object and asserts it remains while another metadata row references it.
  - The storage-accounting test also seeds an object, but its assertion is limited to `storage_used_bytes`.
- `tests/Unit/Domains/Injuries/Actions/DeleteInjuryDocumentActionTest.php`
  - Seeds a real object, invokes `DeleteInjuryDocumentAction`, asserts the row is gone and the object is missing.
  - Separately seeds a shared object and asserts it remains.

These tests cover only successful explicit action calls. They do not cover FK cascades, parent deletions, or storage exceptions.

### Deletion tests that do not prove storage cleanup

- `tests/Feature/Filament/Admin/AdminTherapistDeleteGuardTest.php` fakes `r2` in the successful hard-delete case but never puts an object on it. Its final `allFiles() === []` assertion begins and ends with an empty disk, exactly as noted in the prior recon.
- `tests/Unit/Domains/Exercises/DeleteExerciseActionTest.php` proves an unreferenced exercise row and its audit can be deleted, but creates no `ExerciseDocument` or R2 object.
- The Admin and Physio Exercise Details feature tests delete exercises without attachments and make no storage assertion.
- `tests/Feature/Domains/ClosedCaseMutationGuardTest.php` tests that closed cases reject session/document deletion; it is not a successful storage-cleanup test.

### Missing coverage

- no real-object therapist hard-delete test for any current document type;
- no storage cleanup test for `exercise_documents`, either single-attachment or parent-exercise deletion;
- no storage cleanup test for `session_documents` through session, injury, uploader, or therapist deletion;
- no deletion/storage test for legacy `exercises_image`;
- no test for cross-table shared paths between `exercises_image` and migrated `exercise_documents`;
- no storage cleanup assertion for `DeleteCaseAction`;
- no simulated R2 exception/failed delete test proving DB deletion continues and the failure is logged/audited;
- no assertion that therapist cleanup occurs inside the existing transaction/lock structure before `forceDelete()`.

Legacy exercise-image tests are upload/read tests only. `tests/Unit/Domains/Exercises/Actions/UploadExerciseImageFileActionTest.php` directly exercises the legacy action, while `tests/Feature/Filament/Physio/ExerciseDetailsImageUploadTest.php` still expects legacy `ExerciseImage` rows even though the current compatibility UI method delegates to unified `exercise_documents`. That stale expectation is further evidence that the retained legacy surface needs care, but it does not provide deletion coverage.

## Phase 2 constraints exposed by recon

- Reuse the current `TherapistService::deleteTherapist()` transaction, user row lock, and in-transaction guard; do not add a second unlocked hard-delete path.
- Enumerate rows/paths before `forceDelete()` because the FK cascade removes the metadata needed for cleanup.
- Catch and report storage failures per object without aborting the DB deletion. The current `r2` disk throws exceptions, so this requires an explicit boundary rather than relying on the filesystem configuration.
- Route audit records through `AuditLogService`, and redact any log context through `LogRedactor`. Object paths and filenames can contain PHI and must not be written raw to logs.
- Reference checks need to account for every surviving authoritative metadata table, not just the current table. In particular, a migrated `exercise_documents.file_path` may still be referenced by `exercises_image.image_url` on an exercise that must survive therapist deletion.
- Do not delete legacy image objects merely because the exercise creator is the therapist: `exercise.user_id` is `SET NULL`, so those exercise/image rows and files intentionally survive. Clean a legacy object only when its metadata row is actually being deleted, such as an explicit exercise deletion.
- Cleanup failure auditing must not reintroduce a failure that blocks DB deletion. Logging/auditing should therefore be best-effort and isolated from the guarded delete transaction's ability to commit.

## Stop gate

Phase 1 is complete. No Phase 2 code or test changes have been made, and no test suite was run during recon. Explicit approval is required before implementation.
