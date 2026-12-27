<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Actions;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Exercises\DTO\DeleteExerciseDocumentData;
use App\Domains\Exercises\Services\ExerciseDocumentService;
use App\Domains\Exercises\Support\AdminExerciseLibraryStatsCache;
use App\Domains\Storage\Actions\FinalizeDocumentDeletionAction;
use App\Domains\Storage\Services\R2ObjectCleanupService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

final class DeleteExerciseDocumentFileAction
{
    public function __construct(
        private readonly ExerciseDocumentService $documentService,
        private readonly AuditLogService $auditLogService,
        private readonly R2ObjectCleanupService $objectCleanupService,
        private readonly FinalizeDocumentDeletionAction $finalizeDocumentDeletionAction,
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

        // One transaction: the row, its usage ledger entry and the counter go together, and the
        // object is only deleted once that commits (R2ObjectCleanupService defers it).
        DB::transaction(function () use ($document, $therapistProfileId, $data): void {
            $this->documentService->delete($document);

            $this->finalizeDocumentDeletionAction->execute(
                'exercise_document',
                (int) $document->id,
                $therapistProfileId > 0 ? $therapistProfileId : null,
                (int) ($document->file_size ?? 0),
            );

            $this->objectCleanupService->deleteIfUnreferenced(
                storedPath: (string) $document->file_path,
                pendingDeleteIds: ['exercise_documents' => [(int) $document->id]],
                sourceType: $document->getMorphClass(),
                sourceId: (int) $document->id,
                actorId: $data->deletedBy,
            );
        });

        $this->auditLogService->log(
            AuditAction::ExerciseDocumentDeleted,
            $document,
            $data->deletedBy,
            [],
            [
                'exercise_id' => (int) $document->exercise_id,
                'file_name' => $document->file_name,
                'category' => $document->category,
            ],
        );

        AdminExerciseLibraryStatsCache::forget();
    }
}
