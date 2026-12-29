<?php

declare(strict_types=1);

namespace App\Domains\Patients\Actions;

use App\Domains\Patients\Models\PatientDocument;
use App\Domains\Patients\Services\PatientDocumentService;
use App\Domains\Storage\Actions\FinalizeDocumentDeletionAction;
use App\Domains\Storage\Services\R2ObjectCleanupService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

final class DeletePatientDocumentAction
{
    public function __construct(
        private readonly PatientDocumentService $documentService,
        private readonly R2ObjectCleanupService $objectCleanupService,
        private readonly FinalizeDocumentDeletionAction $finalizeDocumentDeletionAction,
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

        // One transaction: the row, its usage ledger entry and the counter go together, and the
        // object is only deleted once that commits (R2ObjectCleanupService defers it).
        DB::transaction(function () use ($document, $therapistProfileId, $therapistUserId): void {
            $this->documentService->delete($document);

            $this->finalizeDocumentDeletionAction->execute(
                'patient_document',
                (int) $document->id,
                $therapistProfileId,
                (int) ($document->file_size ?? 0),
            );

            $this->objectCleanupService->deleteIfUnreferenced(
                storedPath: (string) $document->file_path,
                pendingDeleteIds: ['patient_document' => [(int) $document->id]],
                sourceType: $document->getMorphClass(),
                sourceId: (int) $document->id,
                actorId: $therapistUserId > 0 ? $therapistUserId : null,
            );
        });
    }
}
