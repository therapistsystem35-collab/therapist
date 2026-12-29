<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Actions;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Support\ByteFormatter;
use App\Domains\Exercises\DTO\CreateExerciseDocumentData;
use App\Domains\Exercises\DTO\UploadExerciseDocumentFileData;
use App\Domains\Exercises\Models\ExerciseDocument;
use App\Domains\Exercises\Services\ExerciseDocumentService;
use App\Domains\Exercises\Support\AdminExerciseLibraryStatsCache;
use App\Domains\Storage\DTO\DocumentFileUsageSpec;
use App\Domains\Storage\DTO\DocumentUploadAudit;
use App\Domains\Storage\DTO\DocumentUploadPlan;
use App\Domains\Storage\DTO\HashedUploadBytes;
use App\Domains\Storage\Support\DocumentFileUploader;
use App\Domains\Storage\Support\R2PathBuilder;
use Illuminate\Http\UploadedFile;
use InvalidArgumentException;
use RuntimeException;

final class UploadExerciseDocumentFileAction
{
    public function __construct(
        private readonly ExerciseDocumentService $documentService,
        private readonly DocumentFileUploader $documentFileUploader,
    ) {}

    /**
     * Interactive / panel uploads — always subject to upload rate limits.
     */
    public function execute(UploadExerciseDocumentFileData $data): ExerciseDocument
    {
        return $this->upload($data, bypassRateLimit: false);
    }

    /**
     * Library import/backfill image attach only. Hardcodes admin rate-limit bypass;
     * must not be called from interactive upload paths.
     */
    public function executeForLibraryImport(UploadExerciseDocumentFileData $data): ExerciseDocument
    {
        if (! $data->uploaderIsAdmin) {
            throw new InvalidArgumentException('Library import uploads require an admin uploader.');
        }

        return $this->upload($data, bypassRateLimit: true);
    }

    private function upload(UploadExerciseDocumentFileData $data, bool $bypassRateLimit): ExerciseDocument
    {
        if (! in_array($data->category, ExerciseDocument::CATEGORIES, true)) {
            throw new InvalidArgumentException('Invalid exercise attachment category.');
        }

        if (! $data->uploaderIsAdmin && ($data->therapistProfileId === null || $data->therapistProfileId <= 0)) {
            throw new InvalidArgumentException('A therapist profile is required for therapist uploads.');
        }

        $exercise = $this->documentService->exerciseForUpload(
            $data->exerciseId,
            $data->uploadedBy,
            $data->uploaderIsAdmin,
        );

        $document = $this->documentFileUploader->upload(
            $data->file,
            new DocumentUploadPlan(
                therapistProfileId: $data->therapistProfileId,
                uploaderIsAdmin: $data->uploaderIsAdmin,
                uploadedBy: $data->uploadedBy,
                existingPath: null,
                buildPath: function (string $extension) use ($data, $exercise): string {
                    return $exercise->user_id === null || $exercise->is_default
                        ? R2PathBuilder::exerciseLibraryDocumentPath($data->exerciseId, $extension)
                        : R2PathBuilder::exerciseDocumentPath((int) $exercise->user_id, $data->exerciseId, $extension);
                },
                bypassRateLimit: $bypassRateLimit,
            ),
            function (string $storagePath, HashedUploadBytes $bytes) use ($data): ExerciseDocument {
                return $this->documentService->create(new CreateExerciseDocumentData(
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
            },
            new DocumentFileUsageSpec(
                userId: (int) ($exercise->user_id ?? $data->uploadedBy),
                sourceType: 'exercise_document',
            ),
            new DocumentUploadAudit(
                action: AuditAction::ExerciseDocumentUploaded,
                context: [
                    'exercise_id' => $data->exerciseId,
                    'category' => $data->category,
                ],
            ),
            duplicatePathResolver: $data->uploaderIsAdmin
                ? null
                : fn (HashedUploadBytes $bytes): ?string => $this->documentService->findDuplicatePath(
                    $data->uploadedBy,
                    $bytes->hash,
                ),
            extensionResolver: static function (UploadedFile $file): string {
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

        if (! $document instanceof ExerciseDocument) {
            throw new RuntimeException('Expected ExerciseDocument from upload pipeline.');
        }

        AdminExerciseLibraryStatsCache::forget();

        return $document;
    }
}
