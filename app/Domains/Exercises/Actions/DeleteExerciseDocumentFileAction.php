<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Actions;

use App\Domains\Exercises\DTO\DeleteExerciseDocumentData;
use App\Domains\Exercises\Interface\Services\IExerciseDocumentService;
use App\Domains\Storage\Actions\FinalizeDocumentDeletionAction;
use App\Domains\Storage\Services\R2ObjectCleanupService;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

final class DeleteExerciseDocumentFileAction
{
    public function __construct(
        private readonly IExerciseDocumentService $documentService,
        private readonly IAuditLogService $auditLogService,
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

        $this->objectCleanupService->deleteIfUnreferenced(
            storedPath: (string) $document->file_path,
            pendingDeleteIds: ['exercise_documents' => [(int) $document->id]],
            sourceType: $document->getMorphClass(),
            sourceId: (int) $document->id,
            actorId: $data->deletedBy,
        );

        DB::transaction(function () use ($document): void {
            $this->documentService->delete($document);
        });

        $this->finalizeDocumentDeletionAction->execute(
            'exercise_document',
            (int) $document->id,
            $therapistProfileId > 0 ? $therapistProfileId : null,
            (int) ($document->file_size ?? 0),
        );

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
