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
