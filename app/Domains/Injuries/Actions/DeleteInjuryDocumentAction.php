<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Actions;

use App\Domains\Injuries\Interface\Services\IInjuryDocumentService;
use App\Domains\Injuries\Models\InjuryDocument;
use App\Domains\Patients\Support\PatientDocumentStorage;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

final class DeleteInjuryDocumentAction
{
    public function __construct(
        private readonly IInjuryDocumentService $injuryDocumentService,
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

        $filePath = PatientDocumentStorage::normalizePath((string) $document->file_path);

        if ($filePath !== '') {
            $referenceCount = $this->countPathReferences($therapistUserId, $filePath);

            if ($referenceCount <= 1) {
                PatientDocumentStorage::disk()->delete($filePath);
                $this->decrementStorageUsed($therapistProfileId, (int) ($document->file_size ?? 0));
            }
        }

        $this->injuryDocumentService->delete($document);
    }

    private function countPathReferences(int $therapistUserId, string $filePath): int
    {
        return (int) DB::table('injury_documents')
            ->join('injuries', 'injury_documents.injury_id', '=', 'injuries.id')
            ->join('patients', 'injuries.user_id', '=', 'patients.user_id')
            ->where('patients.therapist_id', $therapistUserId)
            ->where('injury_documents.file_path', $filePath)
            ->count();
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
