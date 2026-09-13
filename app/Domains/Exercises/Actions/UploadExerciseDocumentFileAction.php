<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Actions;

use App\Core\Audit\Services\AuditLogService;
use App\Core\Support\ByteFormatter;
use App\Domains\Exercises\DTO\CreateExerciseDocumentData;
use App\Domains\Exercises\DTO\UploadExerciseDocumentFileData;
use App\Domains\Exercises\Models\ExerciseDocument;
use App\Domains\Exercises\Services\ExerciseDocumentService;
use App\Domains\Storage\DTO\DocumentUploadPlan;
use App\Domains\Storage\DTO\HashedUploadBytes;
use App\Domains\Storage\DTO\RecordFileUsageData;
use App\Domains\Storage\Repositories\FileUsageRepository;
use App\Domains\Storage\Services\StorageService;
use App\Domains\Storage\Support\DocumentUploadPipeline;
use App\Domains\Storage\Support\DocumentUploadValidator;
use App\Domains\Storage\Support\R2PathBuilder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class UploadExerciseDocumentFileAction
{
    public function __construct(
        private readonly ExerciseDocumentService $documentService,
        private readonly FileUsageRepository $fileUsageRepository,
        private readonly StorageService $storageService,
        private readonly DocumentUploadPipeline $uploadPipeline,
        private readonly AuditLogService $auditLogService,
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

        $bytes = HashedUploadBytes::fromUploadedFile(
            $data->file,
            static function (UploadedFile $file): string {
                $extension = strtolower((string) $file->getClientOriginalExtension());
                if ($extension !== '') {
                    return $extension;
                }

                return match ((string) $file->getMimeType()) {
                    'application/pdf' => 'pdf',
                    'image/png' => 'png',
                    'image/webp' => 'webp',
                    default => 'jpg',
                };
            },
        );

        $therapistProfileId = $data->therapistProfileId;
        $previousStatus = null;
        $previousPercent = null;
        if (! $data->uploaderIsAdmin) {
            $stats = $this->storageService->getStats((int) $therapistProfileId);
            $previousStatus = $stats['status'];
            $previousPercent = (float) $stats['used_percent'];
        }

        $existingPath = $data->uploaderIsAdmin
            ? null
            : $this->documentService->findDuplicatePath($data->uploadedBy, $bytes->hash);

        $document = $this->uploadPipeline->run(
            new DocumentUploadPlan(
                therapistProfileId: $therapistProfileId,
                uploaderIsAdmin: $data->uploaderIsAdmin,
                uploadedBy: $data->uploadedBy,
                existingPath: $existingPath,
                buildPath: function (string $extension) use ($data, $exercise): string {
                    return $exercise->user_id === null || $exercise->is_default
                        ? R2PathBuilder::exerciseLibraryDocumentPath($data->exerciseId, $extension)
                        : R2PathBuilder::exerciseDocumentPath((int) $exercise->user_id, $data->exerciseId, $extension);
                },
                previousStatus: $previousStatus,
                previousPercent: $previousPercent,
            ),
            $bytes,
            function (string $storagePath, HashedUploadBytes $bytes) use ($data, $exercise): ExerciseDocument {
                return DB::transaction(function () use ($data, $storagePath, $bytes, $exercise): ExerciseDocument {
                    $document = $this->documentService->create(new CreateExerciseDocumentData(
                        exerciseId: $data->exerciseId,
                        uploadedBy: $data->uploadedBy,
                        filePath: $storagePath,
                        fileName: $bytes->originalName,
                        fileType: $bytes->extension,
                        fileSize: $bytes->size,
                        formattedFileSize: ByteFormatter::format($bytes->size),
                        fileHash: $bytes->hash,
                        category: $data->category,
                    ));

                    $this->fileUsageRepository->record(new RecordFileUsageData(
                        userId: (int) ($exercise->user_id ?? $data->uploadedBy),
                        uploadedBy: $data->uploadedBy,
                        sourceType: 'exercise_document',
                        sourceId: (int) $document->id,
                        fileName: $bytes->originalName,
                        fileSize: $bytes->size,
                        filePath: $storagePath,
                    ));

                    return $document;
                });
            },
        );

        $this->auditLogService->log(
            'exercise.document_uploaded',
            $document,
            $data->uploadedBy,
            [],
            [
                'exercise_id' => $data->exerciseId,
                'file_name' => $bytes->originalName,
                'file_size' => $bytes->size,
                'category' => $data->category,
            ],
        );

        return $document;
    }
}
