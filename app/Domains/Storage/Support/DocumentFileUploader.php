<?php

declare(strict_types=1);

namespace App\Domains\Storage\Support;

use App\Core\Audit\Services\AuditLogService;
use App\Domains\Storage\DTO\DocumentFileUsageSpec;
use App\Domains\Storage\DTO\DocumentUploadAudit;
use App\Domains\Storage\DTO\DocumentUploadPlan;
use App\Domains\Storage\DTO\HashedUploadBytes;
use App\Domains\Storage\DTO\RecordFileUsageData;
use App\Domains\Storage\Repositories\FileUsageRepository;
use App\Domains\Storage\Services\StorageService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Application upload pipeline: validate → hash → duplicate → quota/disk → persist → usage → audit.
 * Domain Actions supply ownership, duplicate lookup, path builder, and create-record callback.
 */
final class DocumentFileUploader
{
    public function __construct(
        private readonly DocumentUploadPipeline $uploadPipeline,
        private readonly StorageService $storageService,
        private readonly FileUsageRepository $fileUsageRepository,
        private readonly AuditLogService $auditLogService,
    ) {}

    /**
     * @param  callable(string $storagePath, HashedUploadBytes $bytes): Model  $persist
     * @param  (callable(HashedUploadBytes $bytes): ?string)|null  $duplicatePathResolver
     * @param  (callable(UploadedFile): string)|null  $extensionResolver
     */
    public function upload(
        UploadedFile $file,
        DocumentUploadPlan $plan,
        callable $persist,
        DocumentFileUsageSpec $usage,
        DocumentUploadAudit $audit,
        ?callable $duplicatePathResolver = null,
        ?callable $extensionResolver = null,
    ): Model {
        DocumentUploadValidator::validate($file);

        $bytes = HashedUploadBytes::fromUploadedFile($file, $extensionResolver);
        $existingPath = $duplicatePathResolver !== null
            ? $duplicatePathResolver($bytes)
            : $plan->existingPath;

        $plan = $this->withQuotaSnapshot(new DocumentUploadPlan(
            therapistProfileId: $plan->therapistProfileId,
            uploaderIsAdmin: $plan->uploaderIsAdmin,
            uploadedBy: $plan->uploadedBy,
            existingPath: $existingPath,
            buildPath: $plan->buildPath,
            previousStatus: $plan->previousStatus,
            previousPercent: $plan->previousPercent,
            bypassRateLimit: $plan->bypassRateLimit,
        ));

        $document = $this->uploadPipeline->run(
            $plan,
            $bytes,
            function (string $storagePath, HashedUploadBytes $bytes) use ($persist, $usage, $plan): Model {
                return DB::transaction(function () use ($persist, $usage, $plan, $storagePath, $bytes): Model {
                    $model = $persist($storagePath, $bytes);

                    $this->fileUsageRepository->record(new RecordFileUsageData(
                        userId: $usage->userId,
                        uploadedBy: $plan->uploadedBy,
                        sourceType: $usage->sourceType,
                        sourceId: (int) $model->getKey(),
                        fileName: $bytes->originalName,
                        fileSize: $bytes->size,
                        filePath: $storagePath,
                    ));

                    return $model;
                });
            },
        );

        if (! $document instanceof Model) {
            throw new RuntimeException('Document upload persist callback must return an Eloquent model.');
        }

        $this->auditLogService->log(
            $audit->action,
            $document,
            $plan->uploadedBy,
            [],
            [
                ...$audit->context,
                'file_name' => $bytes->originalName,
                'file_size' => $bytes->size,
            ],
        );

        return $document;
    }

    private function withQuotaSnapshot(DocumentUploadPlan $plan): DocumentUploadPlan
    {
        if ($plan->uploaderIsAdmin || $plan->therapistProfileId === null) {
            return $plan;
        }

        if ($plan->previousStatus !== null && $plan->previousPercent !== null) {
            return $plan;
        }

        $stats = $this->storageService->getStats((int) $plan->therapistProfileId);

        return new DocumentUploadPlan(
            therapistProfileId: $plan->therapistProfileId,
            uploaderIsAdmin: $plan->uploaderIsAdmin,
            uploadedBy: $plan->uploadedBy,
            existingPath: $plan->existingPath,
            buildPath: $plan->buildPath,
            previousStatus: $stats['status'],
            previousPercent: (float) $stats['used_percent'],
            bypassRateLimit: $plan->bypassRateLimit,
        );
    }
}
