<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Actions;

use App\Core\Support\ByteFormatter;
use App\Domains\Exercises\DTO\CreateExerciseDocumentData;
use App\Domains\Exercises\DTO\UploadExerciseDocumentFileData;
use App\Domains\Exercises\Interface\Services\IExerciseDocumentService;
use App\Domains\Exercises\Models\ExerciseDocument;
use App\Domains\Patients\Support\PatientDocumentStorage;
use App\Domains\Storage\DTO\RecordFileUsageData;
use App\Domains\Storage\DTO\StorageQuotaReservation;
use App\Domains\Storage\Interface\Repositories\IFileUsageRepository;
use App\Domains\Storage\Interface\Services\IStorageService;
use App\Domains\Storage\Support\DocumentUploadValidator;
use App\Domains\Storage\Support\R2PathBuilder;
use App\Domains\Storage\Support\UploadGuard;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class UploadExerciseDocumentFileAction
{
    public function __construct(
        private readonly IExerciseDocumentService $documentService,
        private readonly IFileUsageRepository $fileUsageRepository,
        private readonly IStorageService $storageService,
        private readonly IAuditLogService $auditLogService,
    ) {}

    public function execute(UploadExerciseDocumentFileData $data): ExerciseDocument
    {
        DocumentUploadValidator::validate($data->file);

        $exercise = $this->documentService->exerciseForUpload(
            $data->exerciseId,
            $data->uploadedBy,
            $data->uploaderIsAdmin,
        );

        if (! in_array($data->category, ExerciseDocument::CATEGORIES, true)) {
            throw new InvalidArgumentException('Invalid exercise attachment category.');
        }

        if (! $data->uploaderIsAdmin && ($data->therapistProfileId === null || $data->therapistProfileId <= 0)) {
            throw new InvalidArgumentException('A therapist profile is required for therapist uploads.');
        }

        $file = $data->file;
        $contents = (string) file_get_contents($file->getRealPath());
        $fileSize = (int) $file->getSize();
        if ($fileSize <= 0) {
            $fileSize = strlen($contents);
        }

        $fileHash = hash('sha256', $contents);
        $fileName = $file->getClientOriginalName();
        $extension = strtolower((string) $file->getClientOriginalExtension());
        if ($extension === '') {
            $extension = match ((string) $file->getMimeType()) {
                'application/pdf' => 'pdf',
                'image/png' => 'png',
                'image/webp' => 'webp',
                default => 'jpg',
            };
        }

        $therapistProfileId = $data->therapistProfileId;
        $previousStatus = null;
        $previousPercent = null;
        if (! $data->uploaderIsAdmin) {
            $stats = $this->storageService->getStats((int) $therapistProfileId);
            $previousStatus = $stats['status'];
            $previousPercent = $stats['used_percent'];
        }

        $existingPath = $data->uploaderIsAdmin
            ? null
            : $this->documentService->findDuplicatePath($data->uploadedBy, $fileHash);
        $isDuplicate = $existingPath !== null;
        $reservation = null;
        $storedNewObject = false;
        $storagePath = '';
        $completed = false;

        try {
            if ($data->uploaderIsAdmin) {
                UploadGuard::assertWithinAdminRateLimit($data->uploadedBy);
            } else {
                $reservation = UploadGuard::guard(
                    (int) $therapistProfileId,
                    $fileSize,
                    reserveQuota: ! $isDuplicate,
                );
            }

            if ($isDuplicate) {
                $storagePath = (string) $existingPath;
            } else {
                $storagePath = $exercise->user_id === null || $exercise->is_default
                    ? R2PathBuilder::exerciseLibraryDocumentPath($data->exerciseId, $extension)
                    : R2PathBuilder::exerciseDocumentPath((int) $exercise->user_id, $data->exerciseId, $extension);

                PatientDocumentStorage::disk()->put($storagePath, $contents, 'private');
                $storedNewObject = true;
            }

            $document = DB::transaction(function () use ($data, $storagePath, $fileName, $extension, $fileSize, $fileHash, $exercise): ExerciseDocument {
                $document = $this->documentService->create(new CreateExerciseDocumentData(
                    exerciseId: $data->exerciseId,
                    uploadedBy: $data->uploadedBy,
                    filePath: $storagePath,
                    fileName: $fileName,
                    fileType: $extension,
                    fileSize: $fileSize,
                    formattedFileSize: ByteFormatter::format($fileSize),
                    fileHash: $fileHash,
                    category: $data->category,
                ));

                $this->fileUsageRepository->record(new RecordFileUsageData(
                    userId: (int) ($exercise->user_id ?? $data->uploadedBy),
                    uploadedBy: $data->uploadedBy,
                    sourceType: 'exercise_document',
                    sourceId: (int) $document->id,
                    fileName: $fileName,
                    fileSize: $fileSize,
                    filePath: $storagePath,
                ));

                return $document;
            });

            if ($reservation instanceof StorageQuotaReservation) {
                UploadGuard::clearReservationPending((int) $therapistProfileId);
            }

            if (! $data->uploaderIsAdmin && ! $isDuplicate) {
                cache()->forget("therapist:{$therapistProfileId}:storage_used_bytes");
                cache()->forget('admin:storage:stats');
                $this->storageService->notifyAfterUpload(
                    (int) $therapistProfileId,
                    (string) $previousStatus,
                    (float) $previousPercent,
                );
            }

            $this->auditLogService->log(
                'exercise.document_uploaded',
                $document,
                $data->uploadedBy,
                [],
                [
                    'exercise_id' => $data->exerciseId,
                    'file_name' => $fileName,
                    'file_size' => $fileSize,
                    'category' => $data->category,
                ],
            );

            $completed = true;

            return $document;
        } finally {
            if (! $completed) {
                if ($reservation instanceof StorageQuotaReservation) {
                    UploadGuard::release($reservation);
                }

                if ($storedNewObject && $storagePath !== '') {
                    PatientDocumentStorage::disk()->delete($storagePath);
                }
            }
        }
    }
}
