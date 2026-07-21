<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Actions;

use App\Domains\Exercises\DTO\DeleteExerciseDocumentData;
use App\Domains\Exercises\Interface\Services\IExerciseDocumentService;
use App\Domains\Patients\Support\PatientDocumentStorage;
use App\Domains\Storage\Interface\Repositories\IFileUsageRepository;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

final class DeleteExerciseDocumentFileAction
{
    public function __construct(
        private readonly IExerciseDocumentService $documentService,
        private readonly IFileUsageRepository $fileUsageRepository,
        private readonly IAuditLogService $auditLogService,
    ) {}

    public function execute(DeleteExerciseDocumentData $data): void
    {
        $document = $this->documentService->findById($data->documentId);
        if ($document === null) {
            throw new ModelNotFoundException('Exercise attachment not found.');
        }

        $path = PatientDocumentStorage::normalizePath((string) $document->file_path);
        $deleteObject = $path !== '' && $this->documentService->countPathReferences($path) <= 1;
        $therapistProfileId = (int) DB::table('therapist_profiles')
            ->where('user_id', (int) $document->uploaded_by)
            ->value('id');

        if ($deleteObject) {
            PatientDocumentStorage::disk()->delete($path);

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
