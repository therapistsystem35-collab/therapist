<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Actions;

use App\Domains\Injuries\Exceptions\InjuryDocumentFileNotFoundException;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Models\InjuryDocument;
use App\Domains\Injuries\Services\InjuryDocumentService;
use App\Domains\Injuries\Support\CaseMutationGuard;
use App\Domains\Storage\Actions\FinalizeDocumentDeletionAction;
use App\Domains\Storage\Services\R2ObjectCleanupService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

final class DeleteInjuryDocumentAction
{
    public function __construct(
        private readonly InjuryDocumentService $injuryDocumentService,
        private readonly R2ObjectCleanupService $objectCleanupService,
        private readonly FinalizeDocumentDeletionAction $finalizeDocumentDeletionAction,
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

        // One transaction: the row, its usage ledger entry and the counter go together, and the
        // object is only deleted once that commits (R2ObjectCleanupService defers it).
        DB::transaction(function () use ($document, $therapistProfileId, $therapistUserId): void {
            $this->injuryDocumentService->delete($document);

            $this->finalizeDocumentDeletionAction->execute(
                'injury_document',
                (int) $document->id,
                $therapistProfileId,
                (int) ($document->file_size ?? 0),
            );

            $this->objectCleanupService->deleteIfUnreferenced(
                storedPath: (string) $document->file_path,
                pendingDeleteIds: ['injury_documents' => [(int) $document->id]],
                sourceType: $document->getMorphClass(),
                sourceId: (int) $document->id,
                actorId: $therapistUserId > 0 ? $therapistUserId : null,
            );
        });
    }
}
