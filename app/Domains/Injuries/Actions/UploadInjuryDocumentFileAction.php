<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Actions;

use App\Core\Audit\Services\AuditLogService;
use App\Core\Support\ByteFormatter;
use App\Domains\Injuries\DTO\UploadInjuryDocumentData;
use App\Domains\Injuries\DTO\UploadInjuryDocumentFileData;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Models\InjuryDocument;
use App\Domains\Injuries\Services\InjuryDocumentService;
use App\Domains\Storage\DTO\DocumentUploadPlan;
use App\Domains\Storage\DTO\HashedUploadBytes;
use App\Domains\Storage\DTO\RecordFileUsageData;
use App\Domains\Storage\Repositories\FileUsageRepository;
use App\Domains\Storage\Services\StorageService;
use App\Domains\Storage\Support\DocumentUploadPipeline;
use App\Domains\Storage\Support\DocumentUploadValidator;
use App\Domains\Storage\Support\R2PathBuilder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Owns the full "therapist uploads a case document" workflow.
 * PatientCaseDetail delegates here so Storage I/O never leaks into Filament.
 */
final class UploadInjuryDocumentFileAction
{
    public function __construct(
        private readonly StorageService $storageService,
        private readonly InjuryDocumentService $injuryDocumentService,
        private readonly FileUsageRepository $fileUsageRepository,
        private readonly DocumentUploadPipeline $uploadPipeline,
        private readonly AuditLogService $auditLogService,
    ) {}

    public function execute(UploadInjuryDocumentFileData $data): InjuryDocument
    {
        DocumentUploadValidator::validate($data->file);

        $injury = Injury::query()
            ->with('patient')
            ->findOrFail($data->injuryId);

        $patient = $injury->patient;
        if ($patient === null) {
            throw new InvalidArgumentException('Case is not linked to a patient.');
        }

        $therapistUserId = (int) $patient->therapist_id;
        $therapistProfileId = (int) DB::table('therapist_profiles')
            ->where('user_id', $therapistUserId)
            ->value('id');
        $patientId = (int) $patient->id;
        $caseId = (int) $injury->id;

        $bytes = HashedUploadBytes::fromUploadedFile($data->file);
        $stats = $this->storageService->getStats($therapistProfileId);

        $document = $this->uploadPipeline->run(
            new DocumentUploadPlan(
                therapistProfileId: $therapistProfileId,
                uploaderIsAdmin: false,
                uploadedBy: $data->uploadedBy,
                existingPath: $this->findDuplicatePath($therapistUserId, $bytes->hash),
                buildPath: fn (string $extension): string => R2PathBuilder::caseDocumentPath(
                    $therapistProfileId,
                    $patientId,
                    $caseId,
                    $extension,
                ),
                previousStatus: $stats['status'],
                previousPercent: (float) $stats['used_percent'],
            ),
            $bytes,
            function (string $storagePath, HashedUploadBytes $bytes) use ($data, $patient): InjuryDocument {
                $document = $this->injuryDocumentService->upload(
                    new UploadInjuryDocumentData(
                        injuryId: $data->injuryId,
                        uploadedBy: $data->uploadedBy,
                        filePath: $storagePath,
                        fileName: $bytes->originalName,
                        fileType: $bytes->extension,
                        category: $data->category,
                        fileSize: $bytes->size,
                        formattedFileSize: ByteFormatter::format($bytes->size),
                        fileHash: $bytes->hash,
                    ),
                );

                $this->fileUsageRepository->record(
                    new RecordFileUsageData(
                        userId: (int) $patient->user_id,
                        uploadedBy: $data->uploadedBy,
                        sourceType: 'injury_document',
                        sourceId: (int) $document->id,
                        fileName: $bytes->originalName,
                        fileSize: $bytes->size,
                        filePath: $storagePath,
                    ),
                );

                return $document;
            },
        );

        $this->auditLogService->log(
            'injury.document_uploaded',
            $document,
            $data->uploadedBy,
            [],
            [
                'injury_id' => $caseId,
                'file_name' => $bytes->originalName,
                'file_size' => $bytes->size,
                'category' => $data->category,
            ],
        );

        return $document;
    }

    private function findDuplicatePath(int $therapistUserId, string $fileHash): ?string
    {
        $path = DB::table('injury_documents')
            ->join('injuries', 'injury_documents.injury_id', '=', 'injuries.id')
            ->join('patients', 'injuries.user_id', '=', 'patients.user_id')
            ->where('patients.therapist_id', $therapistUserId)
            ->where('injury_documents.file_hash', $fileHash)
            ->value('injury_documents.file_path');

        return is_string($path) && $path !== '' ? $path : null;
    }
}
