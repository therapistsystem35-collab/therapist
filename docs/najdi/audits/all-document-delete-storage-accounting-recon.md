# All Document Delete Storage Accounting Recon

Date: 2026-08-10

Scope: read-only recon for document-delete paths that call `R2ObjectCleanupService`, with focus on two confirmed `DeleteInjuryDocumentAction` bugs:

1. Matching `file_usage` ledger row is not deleted.
2. Storage decrement/cache-bust is gated on R2 physical delete success rather than confirmed DB metadata deletion.

No implementation code, DB writes/deletes, R2 writes/deletes, cache clears, commits, or pushes were performed.

Environment used: local Docker only via `docker compose -f docker-compose.yml -f docker-compose.local.yml exec -T app ...`.

## Executive Summary

| Path | Ledger delete? | Source string match? | Storage decrement/cache gated on R2 success? | Forgets `admin:storage:therapists_usage`? |
| --- | --- | --- | --- | --- |
| `DeletePatientDocumentAction` | Missing | Would need `patient_document` | Yes, gated on `$objectDeleted` | No |
| `DeleteInjuryDocumentAction` | Missing | Would need `injury_document` | Yes, gated on `$objectDeleted` | No |
| `DeleteExerciseDocumentFileAction` | Present | Correct: `exercise_document` | Yes, gated on `$objectDeleted` | No |
| `SessionService::deleteSession()` | Not applicable; no `file_usage` upload found | No session ledger source found | No storage accounting at all | No |
| `DeleteCaseAction` | Missing for injury docs | Would need `injury_document` per document id | Decrement gated on `$objectDeleted`; cache forget is unconditional after loop | No |
| `TherapistService::cleanupTherapistDocumentObjects()` | Missing/mostly delegated to DB cascades during user force-delete | Multiple source strings if made explicit | No storage accounting in helper | No |

Confirmed upload ledger source strings:

- Patient documents: `patient_document`
- Case/injury documents: `injury_document`
- Exercise documents: `exercise_document`
- Session documents: no `FileUsageRepository::record()` path found; `SessionDocument` has no size column and appears out of scope for storage accounting Phase 1.

Best shared-fix shape: a new dedicated service/action, not `R2ObjectCleanupService` itself, because the accounting fix must run after metadata deletion succeeds and must not depend on R2 physical deletion success. A shape like `FinalizeDocumentDeletionAction` can take document accounting facts captured before deletion (`sourceType`, `sourceId`, `therapistProfileId`, `bytes`, maybe `cachePolicy`) and handle ledger deletion, counter release, and cache invalidation consistently.

## Upload Source Strings

Patient document upload records `file_usage` with `patient_document`:

```php
$this->fileUsageRepository->record(
    new RecordFileUsageData(
        userId: (int) $patient->user_id,
        uploadedBy: $uploadedBy,
        sourceType: 'patient_document',
        sourceId: (int) $document->id,
        fileName: $fileName,
        fileSize: $fileSize,
        filePath: $storagePath,
    ),
);
```

Injury/case document upload records `file_usage` with `injury_document`:

```php
$this->fileUsageRepository->record(
    new RecordFileUsageData(
        userId: (int) $patient->user_id,
        uploadedBy: $data->uploadedBy,
        sourceType: 'injury_document',
        sourceId: (int) $document->id,
        fileName: $fileName,
        fileSize: $fileSize,
        filePath: $storagePath,
    ),
);
```

Exercise document upload records `file_usage` with `exercise_document`:

```php
$this->fileUsageRepository->record(new RecordFileUsageData(
    userId: (int) ($exercise->user_id ?? $data->uploadedBy),
    uploadedBy: $data->uploadedBy,
    sourceType: 'exercise_document',
    sourceId: (int) $document->id,
    fileName: $fileName,
    fileSize: $fileSize,
    filePath: $storagePath,
));
```

Session document ledger status:

- No `RecordFileUsageData` / `fileUsageRepository->record()` usage exists under `app/Domains/Sessions`.
- `SessionDocument` fillable fields are `session_id`, `file_url`, `file_name`, `file_type`, `uploaded_by`; no `file_size`.
- Search found session document creation only in tests/seed-ish paths, not an app upload flow with storage quota accounting.

## DeletePatientDocumentAction

Full body as it exists today:

```php
<?php

declare(strict_types=1);

namespace App\Domains\Patients\Actions;

use App\Domains\Patients\Interface\Services\IPatientDocumentService;
use App\Domains\Patients\Models\PatientDocument;
use App\Domains\Storage\Services\R2ObjectCleanupService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

final class DeletePatientDocumentAction
{
    public function __construct(
        private readonly IPatientDocumentService $documentService,
        private readonly R2ObjectCleanupService $objectCleanupService,
    ) {}

    public function execute(int $documentId, int $therapistProfileId): void
    {
        $therapistUserId = (int) DB::table('therapist_profiles')
            ->where('id', $therapistProfileId)
            ->value('user_id');

        $document = PatientDocument::query()->find($documentId);

        if ($document === null) {
            throw new ModelNotFoundException;
        }

        $objectDeleted = $this->objectCleanupService->deleteIfUnreferenced(
            storedPath: (string) $document->file_path,
            pendingDeleteIds: ['patient_document' => [(int) $document->id]],
            sourceType: $document->getMorphClass(),
            sourceId: (int) $document->id,
            actorId: $therapistUserId > 0 ? $therapistUserId : null,
        );

        if ($objectDeleted) {
            $this->decrementStorageUsed($therapistProfileId, (int) ($document->file_size ?? 0));
        }

        $this->documentService->delete($document);
    }

    private function decrementStorageUsed(int $therapistProfileId, int $bytes): void
    {
        if ($bytes <= 0) {
            return;
        }

        DB::table('therapist_profiles')
            ->where('id', $therapistProfileId)
            ->decrement('storage_used_bytes', max(0, $bytes));

        cache()->forget("therapist:{$therapistProfileId}:storage_used_bytes");
        cache()->forget('admin:storage:stats');
    }
}
```

Checklist:

- a) `FileUsageRepository::deleteForSource()`: missing. Upload used `sourceType: 'patient_document'` and `sourceId: $document->id`, so the matching delete would need `deleteForSource('patient_document', (int) $document->id)`.
- b) Storage decrement/cache-bust: gated on `$objectDeleted === true`, before metadata deletion.
- c) `admin:storage:therapists_usage`: not forgotten.

## DeleteExerciseDocumentFileAction

Full body as it exists today:

```php
<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Actions;

use App\Domains\Exercises\DTO\DeleteExerciseDocumentData;
use App\Domains\Exercises\Interface\Services\IExerciseDocumentService;
use App\Domains\Storage\Interface\Repositories\IFileUsageRepository;
use App\Domains\Storage\Services\R2ObjectCleanupService;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

final class DeleteExerciseDocumentFileAction
{
    public function __construct(
        private readonly IExerciseDocumentService $documentService,
        private readonly IFileUsageRepository $fileUsageRepository,
        private readonly IAuditLogService $auditLogService,
        private readonly R2ObjectCleanupService $objectCleanupService,
    ) {}

    public function execute(DeleteExerciseDocumentData $data): void
    {
        $document = $this->documentService->findById($data->documentId);
        if ($document === null) {
            throw new ModelNotFoundException('Exercise attachment not found.');
        }

        $therapistProfileId = (int) DB::table('therapist_profiles')
            ->where('user_id', (int) $document->uploaded_by)
            ->value('id');

        $objectDeleted = $this->objectCleanupService->deleteIfUnreferenced(
            storedPath: (string) $document->file_path,
            pendingDeleteIds: ['exercise_documents' => [(int) $document->id]],
            sourceType: $document->getMorphClass(),
            sourceId: (int) $document->id,
            actorId: $data->deletedBy,
        );

        if ($objectDeleted) {
            if ($therapistProfileId > 0 && (int) ($document->file_size ?? 0) > 0) {
                DB::table('therapist_profiles')
                    ->where('id', $therapistProfileId)
                    ->decrement('storage_used_bytes', (int) $document->file_size);
                cache()->forget("therapist:{$therapistProfileId}:storage_used_bytes");
                cache()->forget('admin:storage:stats');
            }
        }

        DB::transaction(function () use ($document): void {
            $this->fileUsageRepository->deleteForSource('exercise_document', (int) $document->id);
            $this->documentService->delete($document);
        });

        $this->auditLogService->log(
            'exercise.document_deleted',
            $document,
            $data->deletedBy,
            [],
            [
                'exercise_id' => (int) $document->exercise_id,
                'file_name' => $document->file_name,
                'category' => $document->category,
            ],
        );
    }
}
```

Checklist:

- a) `FileUsageRepository::deleteForSource()`: present and correct. Upload uses `sourceType: 'exercise_document'`, delete uses `deleteForSource('exercise_document', (int) $document->id)`.
- b) Storage decrement/cache-bust: gated on `$objectDeleted === true`, before metadata deletion transaction.
- c) `admin:storage:therapists_usage`: not forgotten.

## SessionService::deleteSession()

Document-cleanup portion as it exists today:

```php
public function deleteSession(WorkoutSession $session): void
{
    $case = $this->resolveCase((int) $session->injury_id);

    SessionFieldGuard::assertCaseAllowsMutation($case, 'Cannot delete sessions on a closed case.');

    $documents = $session->documents()->get(['id', 'file_url']);
    $pendingDeleteIds = [
        'session_documents' => $documents->pluck('id')->map(static fn ($id): int => (int) $id)->all(),
    ];

    foreach ($documents->unique('file_url') as $document) {
        $this->objectCleanupService->deleteIfUnreferenced(
            storedPath: (string) $document->file_url,
            pendingDeleteIds: $pendingDeleteIds,
            sourceType: $session->getMorphClass(),
            sourceId: (int) $session->id,
            actorId: auth()->id() !== null ? (int) auth()->id() : null,
        );
    }

    $this->sessionRepository->deleteSession($session);
}
```

Checklist:

- a) Ledger delete: not applicable today. No app upload flow was found that records `file_usage` for `session_documents`.
- b) Storage decrement/cache-bust: none. This is consistent with no `file_usage` and no `file_size` on `SessionDocument`.
- c) `admin:storage:therapists_usage`: not forgotten.

Session document model:

```php
class SessionDocument extends Model
{
    use HasFactory;

    protected $fillable = [
        'session_id',
        'file_url',
        'file_name',
        'file_type',
        'uploaded_by',
    ];
}
```

## DeleteCaseAction

Injury + session document cleanup portion as it exists today:

```php
public function execute(int $caseId): void
{
    $injury = Injury::query()
        ->with('patient')
        ->findOrFail($caseId);

    $therapistUserId = $injury->patient !== null
        ? (int) $injury->patient->therapist_id
        : null;

    $therapistProfileId = $therapistUserId !== null
        ? (int) DB::table('therapist_profiles')->where('user_id', $therapistUserId)->value('id')
        : null;

    $documents = $injury->documents()->get(['id', 'file_path', 'file_size']);
    $sessionDocuments = DB::table('session_documents')
        ->join('workout_sessions', 'session_documents.session_id', '=', 'workout_sessions.id')
        ->where('workout_sessions.injury_id', $injury->id)
        ->get(['session_documents.id', 'session_documents.file_url']);
    $pendingDeleteIds = [
        'injury_documents' => $documents->pluck('id')->map(static fn ($id): int => (int) $id)->all(),
        'session_documents' => $sessionDocuments->pluck('id')->map(static fn ($id): int => (int) $id)->all(),
    ];
    $cleanupPaths = [];

    foreach ($documents->unique('file_path') as $document) {
        $storedPath = (string) $document->file_path;
        $normalizedPath = PatientDocumentStorage::normalizePath($storedPath);

        if ($normalizedPath !== '') {
            $cleanupPaths[$normalizedPath] = [
                'stored_path' => $storedPath,
                'file_size' => (int) ($document->file_size ?? 0),
            ];
        }
    }

    foreach ($sessionDocuments->unique('file_url') as $document) {
        $storedPath = (string) $document->file_url;
        $normalizedPath = PatientDocumentStorage::normalizePath($storedPath);

        if ($normalizedPath !== '') {
            $cleanupPaths[$normalizedPath] ??= [
                'stored_path' => $storedPath,
                'file_size' => 0,
            ];
        }
    }

    foreach ($cleanupPaths as $cleanupPath) {
        $objectDeleted = $this->objectCleanupService->deleteIfUnreferenced(
            storedPath: $cleanupPath['stored_path'],
            pendingDeleteIds: $pendingDeleteIds,
            sourceType: $injury->getMorphClass(),
            sourceId: (int) $injury->id,
            actorId: auth()->id() !== null ? (int) auth()->id() : null,
        );

        if ($objectDeleted && $therapistProfileId !== null && $therapistProfileId > 0 && $cleanupPath['file_size'] > 0) {
            DB::table('therapist_profiles')
                ->where('id', $therapistProfileId)
                ->decrement('storage_used_bytes', $cleanupPath['file_size']);
        }
    }

    if ($therapistProfileId !== null && $therapistProfileId > 0) {
        cache()->forget("therapist:{$therapistProfileId}:storage_used_bytes");
        cache()->forget('admin:storage:stats');
    }

    $injury->documents()->delete();

    $injury->workoutSessions()->each(function ($session): void {
        $session->exercises()->detach();
        $session->delete();
    });

    $injury->delete();
}
```

Checklist:

- a) Ledger delete: missing for injury documents. Because `UploadInjuryDocumentFileAction` records `sourceType: 'injury_document'`, this bulk path would need to delete `file_usage` for every deleted injury document id with `source_type = 'injury_document'`.
- a, session docs) Not applicable for session documents; no `file_usage` source found.
- b) Storage decrement: gated on `$objectDeleted === true`. Cache forgets are outside the `$objectDeleted` gate and run once if a therapist profile id exists, even if no decrement happened.
- c) `admin:storage:therapists_usage`: not forgotten.

Caller-specific wrinkle:

- `DeleteCaseAction` deduplicates by normalized path and stores one `file_size` per path. If duplicate injury documents share one path, this can undercount or otherwise couple accounting to object paths. Ledger cleanup/finalization should operate per metadata row/source id, not per unique R2 path.
- This action deletes multiple injury documents and multiple sessions, so a shared fix should support bulk finalization or loop over document accounting rows captured before deletion.

## TherapistService::cleanupTherapistDocumentObjects()

Full method as it exists today:

```php
private function cleanupTherapistDocumentObjects(
    TherapistProfile $profile,
    int $userId,
    ?int $actorId,
): void {
    $injuryIds = DB::table('injuries')
        ->where('user_id', $userId)
        ->orWhere('therapist_id', $userId)
        ->pluck('id')
        ->map(static fn ($id): int => (int) $id)
        ->all();

    $sessionIds = DB::table('workout_sessions')
        ->where('therapist_id', $userId)
        ->when(
            $injuryIds !== [],
            static fn ($query) => $query->orWhereIn('injury_id', $injuryIds),
        )
        ->pluck('id')
        ->map(static fn ($id): int => (int) $id)
        ->all();

    $rowsByTable = [
        'patient_document' => DB::table('patient_document')
            ->where('user_id', $userId)
            ->orWhere('uploaded_by', $userId)
            ->get(['id', 'file_path']),
        'injury_documents' => DB::table('injury_documents')
            ->where('uploaded_by', $userId)
            ->when(
                $injuryIds !== [],
                static fn ($query) => $query->orWhereIn('injury_id', $injuryIds),
            )
            ->get(['id', 'file_path']),
        'session_documents' => DB::table('session_documents')
            ->where('uploaded_by', $userId)
            ->when(
                $sessionIds !== [],
                static fn ($query) => $query->orWhereIn('session_id', $sessionIds),
            )
            ->get(['id', 'file_url']),
        'exercise_documents' => DB::table('exercise_documents')
            ->where('uploaded_by', $userId)
            ->get(['id', 'file_path']),
    ];

    $pendingDeleteIds = [];
    $paths = [];

    foreach ($rowsByTable as $table => $rows) {
        $pathColumn = $table === 'session_documents' ? 'file_url' : 'file_path';
        $pendingDeleteIds[$table] = [];

        foreach ($rows as $row) {
            $pendingDeleteIds[$table][] = (int) $row->id;
            $storedPath = (string) $row->{$pathColumn};
            $normalizedPath = PatientDocumentStorage::normalizePath($storedPath);

            if ($normalizedPath !== '') {
                $paths[$normalizedPath] ??= $storedPath;
            }
        }
    }

    foreach ($paths as $storedPath) {
        $this->objectCleanupService->deleteIfUnreferenced(
            storedPath: $storedPath,
            pendingDeleteIds: $pendingDeleteIds,
            sourceType: $profile->getMorphClass(),
            sourceId: (int) $profile->id,
            actorId: $actorId,
        );
    }
}
```

Surrounding hard-delete call:

```php
$this->cleanupTherapistDocumentObjects($profile, $userId, $actorId);

// Hard-delete so DB-level cascadeOnDelete() constraints actually fire.
$profile->user->forceDelete();
```

Checklist:

- a) Ledger delete: no explicit `FileUsageRepository::deleteForSource()` calls. On force-delete, `file_usage.user_id` has `cascadeOnDelete()` and `file_usage.uploaded_by` is `nullOnDelete()`, so some ledger cleanup is delegated to FK behavior rather than source-based cleanup. This is acceptable for hard-delete cleanup but differs from normal document-delete paths.
- b) Storage decrement/cache-bust: none inside the helper. Because the therapist/profile is being hard-deleted, widget decrement is likely not meaningful for that therapist, but aggregate admin caches may still be affected. `forgetStatsCache()` is called after the transaction, but that is therapist stats cache, not storage-specific cache.
- c) `admin:storage:therapists_usage`: not forgotten.

Caller-specific wrinkle:

- This method deduplicates paths across all document tables and only handles R2 object cleanup. It does not have `file_size` loaded and does not map rows to ledger source strings. A shared accounting finalizer would need more row data if this path should explicitly clean storage ledger/accounting before cascades.

## Ledger Consistency By Domain

| Domain | Upload creates `file_usage`? | Source type | Delete removes `file_usage` today? |
| --- | --- | --- | --- |
| Patient documents | Yes | `patient_document` | No |
| Case/injury documents | Yes | `injury_document` | No |
| Exercise documents | Yes | `exercise_document` | Yes |
| Session documents | No app ledger path found | None found | Not applicable |

Search result for app ledger delete calls:

```text
app/Domains/Exercises/Actions/DeleteExerciseDocumentFileAction.php:54:
    $this->fileUsageRepository->deleteForSource('exercise_document', (int) $document->id);
```

No `deleteForSource('patient_document', ...)` or `deleteForSource('injury_document', ...)` calls exist in `app/`.

## Shared Fix Feasibility

Feasible, but it should not live inside `R2ObjectCleanupService::deleteIfUnreferenced()` itself.

Reason:

- `R2ObjectCleanupService` answers a physical object question: "can this path be deleted from R2 without breaking another metadata reference?"
- The accounting bug is a metadata/ledger question: "once this metadata row is deleted, should the storage ledger/counter/cache reflect that deletion?"
- The accounting update must run even when R2 returns `object_missing`, `delete_failed`, or a silent `hasRemainingReference()` skip.

Recommended helper shape for implementation review:

```php
FinalizeDocumentDeletionAction::execute(
    sourceType: 'patient_document' | 'injury_document' | 'exercise_document',
    sourceId: $documentId,
    therapistProfileId: $therapistProfileId,
    bytes: $fileSize,
);
```

Responsibilities:

- `FileUsageRepository::deleteForSource($sourceType, $sourceId)`.
- Release/decrement `therapist_profiles.storage_used_bytes` by `bytes`, independent of R2 delete result, once metadata deletion succeeds.
- Forget:
  - `therapist:{id}:storage_used_bytes`
  - `admin:storage:stats`
  - `admin:storage:therapists_usage`
- Ideally run in the same transaction as metadata/ledger deletion where possible.

Bulk variant for `DeleteCaseAction`:

```php
FinalizeDocumentDeletionAction::executeMany([
    ['sourceType' => 'injury_document', 'sourceId' => $id, 'therapistProfileId' => $profileId, 'bytes' => $bytes],
    ...
]);
```

Why a separate helper is better than adding to R2 cleanup:

- Patient/exercise/injury delete actions already know document id, source string, therapist profile id, and bytes before metadata deletion.
- `R2ObjectCleanupService` receives path-level data and pending delete ids, not a reliable per-ledger accounting row list.
- `DeleteCaseAction` deduplicates by path for R2, but accounting must not deduplicate by path; it must finalize every metadata/ledger row.
- Therapist hard-delete already relies on cascades and path deduplication, so it may opt out or use a bulk helper only for explicit cache/ledger cleanup if desired.

## Proposed Scoping Notes

Minimum normal-delete fix candidates:

- `DeletePatientDocumentAction`: add ledger finalization for `patient_document`.
- `DeleteInjuryDocumentAction`: add ledger finalization for `injury_document`.
- `DeleteExerciseDocumentFileAction`: move existing ledger delete + storage decrement/cache invalidation into shared finalizer and remove R2-success gate.
- `DeleteCaseAction`: collect all injury document `(id, file_size)` rows before deleting the case, then bulk-finalize `injury_document` rows independent of R2 path deletion.

Session documents:

- No storage-accounting fix needed unless a future upload path starts recording them in `file_usage`.

Therapist hard-delete:

- Keep R2 cleanup path-focused.
- Consider explicit storage cache invalidation if admin storage screens can be stale after hard-delete.
- Explicit source-based ledger cleanup is optional if FK cascades are considered sufficient, but a shared helper could make this more deterministic before `forceDelete()`.
