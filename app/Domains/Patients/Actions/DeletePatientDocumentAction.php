<?php

declare(strict_types=1);

namespace App\Domains\Patients\Actions;

use App\Domains\Patients\Interface\Services\IPatientDocumentService;
use App\Domains\Patients\Models\PatientDocument;
use App\Domains\Storage\Actions\FinalizeDocumentDeletionAction;
use App\Domains\Storage\Services\R2ObjectCleanupService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

final class DeletePatientDocumentAction
{
    public function __construct(
        private readonly IPatientDocumentService $documentService,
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

        $this->objectCleanupService->deleteIfUnreferenced(
            storedPath: (string) $document->file_path,
            pendingDeleteIds: ['patient_document' => [(int) $document->id]],
            sourceType: $document->getMorphClass(),
            sourceId: (int) $document->id,
            actorId: $therapistUserId > 0 ? $therapistUserId : null,
        );

        $this->documentService->delete($document);

        $this->finalizeDocumentDeletionAction->execute(
            'patient_document',
            (int) $document->id,
            $therapistProfileId,
            (int) ($document->file_size ?? 0),
        );
    }
}
