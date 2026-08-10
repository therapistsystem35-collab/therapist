# Case Document Delete Not Decrementing Storage Recon

Date: 2026-08-10

Scope: read-only diagnosis for therapist panel case-document deletion where the UI row disappears but storage widget and R2 object did not change. No implementation code, DB writes, R2 writes/deletes, cache clears, commits, or pushes were performed.

Environment used: local Docker only via `docker compose -f docker-compose.yml -f docker-compose.local.yml exec -T app ...`.

## Short Diagnosis

The trash icon on `/physio-dashboard/patients/case-documents` is wired to the case document Livewire flow in `ManagesCaseDocuments`. It ultimately calls `DeleteInjuryDocumentAction`, not `DeletePatientDocumentAction`.

Case documents are stored in `injury_documents`, not `patient_document`.

`DeleteInjuryDocumentAction`:

- Deletes the `injury_documents` metadata row through `InjuryDocumentService::delete()`.
- Calls `R2ObjectCleanupService::deleteIfUnreferenced()`.
- Decrements `therapist_profiles.storage_used_bytes` and forgets storage caches only when `$objectDeleted === true`.
- Does **not** call `FileUsageRepository::deleteForSource()` at all.

That missing `file_usage` deletion is enough to explain the storage widget staying unchanged when the widget is backed by the `file_usage` ledger. A separate R2 issue may also be present: if `deleteIfUnreferenced()` returns `false` because the object is missing, the path is still referenced elsewhere, or delete fails, then the current action intentionally skips the denormalized counter/cache decrement.

Current local DB state after the observed delete:

- `injury_documents` has no row for the case document.
- `patient_document` has no row for `Hussein_Najdi_CV.pdf`.
- `file_usage` currently has no row for `Hussein_Najdi_CV.pdf` and is empty overall.
- `StorageService::getStats()` currently returns `0 B` and `0 files` for local therapist profiles, so the previously observed `402 KB / 2 files` value is no longer present in DB/cache at recon time.

## Trash Icon Wiring

The case documents page is `app/Filament/Physio/Patients/Pages/PatientCaseDocuments.php`:

```php
class PatientCaseDocuments extends Page
{
    use AuthorizesPhysioPatientAccess;
    use BuildsPhysioPatientBreadcrumbs;
    use DecryptsRouteIds;
    use GuardsClosedPhysioCase;
    use ManagesCaseDocuments;
    use NotifiesWithFilament;
    use WithFileUploads;

    protected static ?string $slug = 'patients/case-documents';

    protected string $view = 'filament.physio.patients.cases.documents';
}
```

The trash icon in `resources/views/filament/physio/patients/partials/case-documents-section.blade.php` first opens a confirmation state:

```php
@unless ($isCaseClosed)
    <button type="button"
            wire:click="confirmDeleteDocument({{ $document->id }})"
            class="pcd-icon-btn pcd-icon-btn--danger"
            aria-label="Delete {{ $document->file_name ?? 'document' }}"
            title="Delete">
        <x-physio.icon name="trash" class="pcd-icon" aria-hidden="true" />
    </button>
@endunless
```

The confirmation button then fires the actual delete:

```php
<button type="button"
        wire:click="deleteCaseDocument"
        wire:loading.attr="disabled"
        wire:target="deleteCaseDocument"
        class="pcd-btn pcd-btn--danger-solid pcd-btn--compact flex-1! min-h-[44px]!">
    <x-loading.busy-button wire-target="deleteCaseDocument" idle-label="Delete" busy-label="Deleting…" />
</button>
```

## Livewire Methods

From `app/Filament/Physio/Patients/Concerns/ManagesCaseDocuments.php`:

```php
public function confirmDeleteDocument(int $id): void
{
    if (! $this->assertCaseOpenForMutation()) {
        return;
    }

    $document = app(IInjuryDocumentService::class)->findById($id);
    abort_unless(
        $document instanceof InjuryDocument
            && (int) $document->injury_id === $this->caseId,
        403
    );

    $this->deletingDocumentId = $id;
}
```

Actual delete method:

```php
public function deleteCaseDocument(): void
{
    if (! $this->assertCaseOpenForMutation()) {
        return;
    }

    if ($this->deletingDocumentId === null) {
        return;
    }

    $document = app(IInjuryDocumentService::class)
        ->findById((int) $this->deletingDocumentId);

    if (! $document instanceof InjuryDocument) {
        $this->deletingDocumentId = null;

        return;
    }

    abort_unless(
        (int) $document->injury_id === $this->caseId,
        403
    );

    if ($this->patient === null) {
        abort(404);
    }

    app(DeleteInjuryDocumentAction::class)->execute(
        documentId: (int) $this->deletingDocumentId,
        therapistProfileId: (int) (auth()->user()?->therapistProfile?->id ?? 0),
    );

    $this->deletingDocumentId = null;

    unset($this->case);

    $this->notifySuccess('Document deleted.');
}
```

Conclusion: the method calls `DeleteInjuryDocumentAction::execute()`.

## Delete Action Actually Running

Full body of `app/Domains/Injuries/Actions/DeleteInjuryDocumentAction.php`:

```php
<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Actions;

use App\Domains\Injuries\Exceptions\InjuryDocumentFileNotFoundException;
use App\Domains\Injuries\Interface\Services\IInjuryDocumentService;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Models\InjuryDocument;
use App\Domains\Injuries\Support\CaseMutationGuard;
use App\Domains\Storage\Services\R2ObjectCleanupService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

final class DeleteInjuryDocumentAction
{
    public function __construct(
        private readonly IInjuryDocumentService $injuryDocumentService,
        private readonly R2ObjectCleanupService $objectCleanupService,
    ) {}

    public function execute(int $documentId, int $therapistProfileId): void
    {
        $therapistUserId = (int) DB::table('therapist_profiles')
            ->where('id', $therapistProfileId)
            ->value('user_id');

        $document = InjuryDocument::query()->find($documentId);

        if ($document === null) {
            throw new ModelNotFoundException;
        }

        $injury = Injury::query()->find((int) $document->injury_id);

        if ($injury === null) {
            throw new InjuryDocumentFileNotFoundException('Case not found.');
        }

        CaseMutationGuard::assertOpen($injury, 'Cannot modify documents on a closed case.');

        $objectDeleted = $this->objectCleanupService->deleteIfUnreferenced(
            storedPath: (string) $document->file_path,
            pendingDeleteIds: ['injury_documents' => [(int) $document->id]],
            sourceType: $document->getMorphClass(),
            sourceId: (int) $document->id,
            actorId: $therapistUserId > 0 ? $therapistUserId : null,
        );

        if ($objectDeleted) {
            $this->decrementStorageUsed($therapistProfileId, (int) ($document->file_size ?? 0));
        }

        $this->injuryDocumentService->delete($document);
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

## Step-by-Step a-d

a) Deletes DB metadata row: **present and reached**.

`DeleteInjuryDocumentAction` calls:

```php
$this->injuryDocumentService->delete($document);
```

`InjuryDocumentService::delete()`:

```php
public function delete(InjuryDocument $document): void
{
    $this->assertCaseOpenForInjury((int) $document->injury_id);

    $this->injuryDocumentRepository->delete($document);
}
```

`InjuryDocumentRepository::delete()`:

```php
public function delete(InjuryDocument $document): void
{
    $document->delete();
}
```

b) Calls `FileUsageRepository::deleteForSource()`: **entirely missing**.

The delete action constructor does not inject `IFileUsageRepository`, and `execute()` never calls `deleteForSource()`.

c) Calls `R2ObjectCleanupService::deleteIfUnreferenced()`: **present**.

```php
$objectDeleted = $this->objectCleanupService->deleteIfUnreferenced(
    storedPath: (string) $document->file_path,
    pendingDeleteIds: ['injury_documents' => [(int) $document->id]],
    sourceType: $document->getMorphClass(),
    sourceId: (int) $document->id,
    actorId: $therapistUserId > 0 ? $therapistUserId : null,
);
```

Whether it is reached for the repro delete cannot be proven from the post-delete DB state alone, but the Livewire path and action body indicate it should be reached after these guards pass:

- case open guard passes,
- `$deletingDocumentId` is set,
- document still exists at method start,
- document belongs to current case,
- patient exists.

d) Forgets `therapist:{id}:storage_used_bytes` and `admin:storage:stats`: **present but conditional**.

Cache invalidation only happens inside `decrementStorageUsed()`, and that method is only called if `$objectDeleted` is true:

```php
if ($objectDeleted) {
    $this->decrementStorageUsed($therapistProfileId, (int) ($document->file_size ?? 0));
}
```

Therefore, if R2 cleanup returns `false`, the action still deletes the DB metadata row but does not decrement `storage_used_bytes` and does not forget either cache key.

## Upload Ledger Source Type / Source ID

The matching upload flow is `UploadInjuryDocumentFileAction::execute()`.

It creates the DB metadata row:

```php
$document = $this->uploadInjuryDocumentAction->execute(
    new UploadInjuryDocumentData(
        injuryId: $data->injuryId,
        uploadedBy: $data->uploadedBy,
        filePath: $storagePath,
        fileName: $fileName,
        fileType: $fileType,
        category: $data->category,
        fileSize: $fileSize,
        formattedFileSize: ByteFormatter::format($fileSize),
        fileHash: $fileHash,
    ),
);
```

Then records `file_usage`:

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

`FileUsageRepository::deleteForSource()` would match this if called with:

```php
deleteForSource('injury_document', (int) $document->id)
```

But that call does not exist in `DeleteInjuryDocumentAction`, so there is no sourceType/sourceId mismatch in the current delete path; it is a missing ledger-delete call.

`FileUsageRepository` methods:

```php
public function record(RecordFileUsageData $data): FileUsage
{
    return FileUsage::query()->create([
        'user_id' => $data->userId,
        'uploaded_by' => $data->uploadedBy,
        'source_type' => $data->sourceType,
        'source_id' => $data->sourceId,
        'file_name' => $data->fileName,
        'file_size' => $data->fileSize,
        'file_path' => $data->filePath,
    ]);
}

public function deleteForSource(string $sourceType, int $sourceId): void
{
    FileUsage::query()
        ->where('source_type', $sourceType)
        ->where('source_id', $sourceId)
        ->delete();
}
```

## R2 Cleanup Branch

Relevant `R2ObjectCleanupService::deleteIfUnreferenced()` branch:

```php
$path = PatientDocumentStorage::normalizePath($storedPath);

if ($path === '' || $this->hasRemainingReference($storedPath, $path, $pendingDeleteIds)) {
    return false;
}

try {
    $disk = PatientDocumentStorage::disk();

    if (! $disk->exists($path)) {
        $this->recordFailure(
            path: $path,
            reason: 'object_missing',
            sourceType: $sourceType,
            sourceId: $sourceId,
            actorId: $actorId,
        );

        return false;
    }

    if (! $disk->delete($path)) {
        throw new RuntimeException('The R2 adapter returned false while deleting an object.');
    }

    return true;
} catch (Throwable $exception) {
    $this->recordFailure(
        path: $path,
        reason: 'delete_failed',
        sourceType: $sourceType,
        sourceId: $sourceId,
        actorId: $actorId,
        exception: $exception,
    );

    return false;
}
```

Important implication: `hasRemainingReference(...)` returning true causes a silent `false` return without a `storage.r2_delete_failed` audit/log entry. That can happen if the same stored/normalized path exists in another table covered by `REFERENCE_COLUMNS`.

## Logs / LogBull / Audit

Read-only checks performed:

- Grep of app logs for `storage.r2_delete_failed`, `r2_delete_failed`, `object_missing`, `delete_failed`, and `Hussein_Najdi_CV`.
- Query of `audit_logs` for action `storage.r2_delete_failed`.

Results:

```text
recent_r2
[]
```

No local `audit_logs` rows were found for `storage.r2_delete_failed`.

No matching app-log entries were found beyond source-code references.

I did not perform a write or cache clear. I also did not inspect external/remote LogBull data outside the PHP container; the local DB audit fallback that `R2ObjectCleanupService::recordFailure()` writes to is empty.

## Current Local DB State

Filename-specific query after the observed delete:

```text
TABLE file_usage
[]
TABLE patient_document
[]
TABLE injury_documents
[]
```

Full relevant table inventory at recon time:

```text
TABLE file_usage
[]
TABLE patient_document
[
    {
        "id": 1,
        "user_id": 5,
        "file_path": "patients/5/lumbar-mri-report.pdf",
        "file_name": "lumbar-mri-report.pdf",
        "file_type": "pdf",
        "file_size": 245760,
        "formatted_file_size": "240.00 KB",
        "file_hash": "aebcf7293218bd10ce4bec62ff3aead26613341597d54a203e5643f774cd9a28",
        "category": "MRI",
        "uploaded_by": 4,
        "created_at": "2026-08-03 13:23:40",
        "updated_at": "2026-08-03 13:23:40"
    },
    {
        "id": 2,
        "user_id": 5,
        "file_path": "patients/5/shoulder-xray.jpg",
        "file_name": "shoulder-xray.jpg",
        "file_type": "jpg",
        "file_size": 512000,
        "formatted_file_size": "500.00 KB",
        "file_hash": "3168f045451a34c1ad24183918901c50cc7aad9c674bd8ee704008ad95247950",
        "category": "X-Ray",
        "uploaded_by": 4,
        "created_at": "2026-08-03 13:23:40",
        "updated_at": "2026-08-03 13:23:40"
    },
    {
        "id": 3,
        "user_id": 5,
        "file_path": "patients/5/gp-referral-letter.pdf",
        "file_name": "gp-referral-letter.pdf",
        "file_type": "pdf",
        "file_size": 98304,
        "formatted_file_size": "96.00 KB",
        "file_hash": "86ff17c0bc3ce9f04bb8c46a3e9f7aed4ddcf2f76cbcf5a62a99df449ccbd16f",
        "category": "Referral Letter",
        "uploaded_by": 4,
        "created_at": "2026-08-03 13:23:40",
        "updated_at": "2026-08-03 13:23:40"
    }
]
TABLE injury_documents
[]
TABLE exercise_documents
[]
```

Specific active `knee` case found:

```text
injuries
[
    {
        "id": 24,
        "user_id": 30,
        "therapist_id": 4,
        "title": "knee",
        "status": "active",
        "created_at": "2026-08-06 13:54:42",
        "updated_at": "2026-08-06 13:54:42"
    }
]
```

Current docs/ledger for that case:

```text
case 24 docs
[]
case 24 file_usage by source
[]
```

Current therapist profile counters/cache/stats:

```text
profiles
[
    {
        "id": 1,
        "user_id": 4,
        "storage_used_bytes": 0,
        "max_storage": 1024
    },
    {
        "id": 2,
        "user_id": 8,
        "storage_used_bytes": 0,
        "max_storage": null
    },
    {
        "id": 3,
        "user_id": 9,
        "storage_used_bytes": 0,
        "max_storage": null
    },
    {
        "id": 4,
        "user_id": 10,
        "storage_used_bytes": 0,
        "max_storage": null
    },
    {
        "id": 5,
        "user_id": 11,
        "storage_used_bytes": 0,
        "max_storage": null
    }
]
therapist:1:storage_used_bytes=null
therapist:2:storage_used_bytes=null
therapist:3:storage_used_bytes=null
therapist:4:storage_used_bytes=null
therapist:5:storage_used_bytes=null
admin:storage:stats=null
admin:storage:therapists_usage=absent
```

Direct `StorageService::getStats()` at recon time:

```text
stats profile 1
{
    "used_bytes": 0,
    "quota_mb": 1024,
    "quota_bytes": 1073741824,
    "file_count": 0,
    "used_percent": 0,
    "usage_label": "0 B",
    "quota_label": "1.0 GB",
    "used_label": "0 B / 1.0 GB",
    "status": "normal",
    "remaining_label": "1.0 GB"
}
```

## Status Matrix

| Required behavior | Status in actual case-document delete path |
| --- | --- |
| Delete `injury_documents` row | Present and reached; current DB confirms no case document rows remain. |
| Delete `patient_document` row | Not applicable; case documents use `injury_documents`. |
| Delete matching `file_usage` row | Entirely missing from `DeleteInjuryDocumentAction`. |
| R2 object cleanup | Present via `R2ObjectCleanupService::deleteIfUnreferenced()`, but result is not observable after the row is gone unless logs/audit recorded a failure. |
| Decrement `therapist_profiles.storage_used_bytes` | Present only if R2 object deletion returns true. |
| Forget `therapist:{id}:storage_used_bytes` | Present only if R2 object deletion returns true. |
| Forget `admin:storage:stats` | Present only if R2 object deletion returns true. |
| Forget `admin:storage:therapists_usage` | Missing, though not explicitly requested in the repro. |

## Likely Root Causes

Primary confirmed bug:

- `DeleteInjuryDocumentAction` does not remove the `file_usage` ledger row created by `UploadInjuryDocumentFileAction`. If a ledger row exists, storage stats that sum `file_usage` remain unchanged after the metadata row disappears.

Secondary design bug:

- Storage counter/cache decrement is coupled to successful R2 deletion. If R2 cleanup returns false for `object_missing`, `delete_failed`, or `hasRemainingReference`, the DB metadata row still gets deleted but storage accounting/cache is not corrected.

R2-specific uncertainty:

- No `storage.r2_delete_failed` audit/log entry exists locally. That rules out recorded `object_missing`/`delete_failed` in the local audit table, but it does not rule out the silent `hasRemainingReference()` branch.
- Because the deleted `injury_documents` row is gone and `file_usage` is empty at recon time, the exact deleted object path for `Hussein_Najdi_CV.pdf` is no longer recoverable from the current local DB snapshot.

## Implementation Notes For Later Review

No implementation was performed. For later, the likely fix surface is:

- Inject/use `IFileUsageRepository` in `DeleteInjuryDocumentAction`.
- Delete ledger row with `deleteForSource('injury_document', (int) $document->id)` to match upload.
- Decide whether storage accounting should decrement based on ledger/metadata deletion rather than R2 physical deletion success.
- Consider invalidating `admin:storage:therapists_usage` when file count/usage changes.
- Add test coverage for case document delete specifically, including R2 success, R2 missing/failure, and ledger cleanup.
