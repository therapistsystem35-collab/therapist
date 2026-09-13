<?php

declare(strict_types=1);

namespace App\Domains\Patients\Actions;

use App\Core\Audit\Services\AuditLogService;
use App\Core\Support\ByteFormatter;
use App\Domains\Patients\DTO\UploadPatientDocumentData;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Models\PatientDocument;
use App\Domains\Patients\Services\PatientDocumentService;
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

final class UploadPatientDocumentFileAction
{
    public function __construct(
        private readonly StorageService $storageService,
        private readonly PatientDocumentService $patientDocumentService,
        private readonly FileUsageRepository $fileUsageRepository,
        private readonly DocumentUploadPipeline $uploadPipeline,
        private readonly AuditLogService $auditLogService,
    ) {}

    public function execute(
        UploadedFile $file,
        int $therapistProfileId,
        int $patientId,
        string $category,
        int $uploadedBy,
    ): PatientDocument {
        DocumentUploadValidator::validate($file);

        $patient = Patient::query()->findOrFail($patientId);
        $bytes = HashedUploadBytes::fromUploadedFile($file);

        $stats = $this->storageService->getStats($therapistProfileId);

        $document = $this->uploadPipeline->run(
            new DocumentUploadPlan(
                therapistProfileId: $therapistProfileId,
                uploaderIsAdmin: false,
                uploadedBy: $uploadedBy,
                existingPath: $this->findDuplicatePath((int) $patient->therapist_id, $bytes->hash),
                buildPath: fn (string $extension): string => R2PathBuilder::patientDocumentPath(
                    $therapistProfileId,
                    $patientId,
                    $extension,
                ),
                previousStatus: $stats['status'],
                previousPercent: (float) $stats['used_percent'],
            ),
            $bytes,
            function (string $storagePath, HashedUploadBytes $bytes) use ($patient, $uploadedBy, $category): PatientDocument {
                $document = $this->patientDocumentService->upload(
                    new UploadPatientDocumentData(
                        patientUserId: (int) $patient->user_id,
                        uploadedBy: $uploadedBy,
                        filePath: $storagePath,
                        fileName: $bytes->originalName,
                        fileType: $bytes->extension,
                        category: $category !== '' ? $category : null,
                        fileSize: $bytes->size,
                        formattedFileSize: ByteFormatter::format($bytes->size),
                        fileHash: $bytes->hash,
                    ),
                );

                $this->fileUsageRepository->record(
                    new RecordFileUsageData(
                        userId: (int) $patient->user_id,
                        uploadedBy: $uploadedBy,
                        sourceType: 'patient_document',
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
            'patient.document_uploaded',
            $document,
            $uploadedBy,
            [],
            [
                'patient_id' => $patientId,
                'file_name' => $bytes->originalName,
                'file_size' => $bytes->size,
                'category' => $category !== '' ? $category : null,
            ],
        );

        return $document;
    }

    private function findDuplicatePath(int $therapistUserId, string $fileHash): ?string
    {
        $path = DB::table('patient_document')
            ->join('patients', 'patient_document.user_id', '=', 'patients.user_id')
            ->where('patients.therapist_id', $therapistUserId)
            ->where('patient_document.file_hash', $fileHash)
            ->value('patient_document.file_path');

        return is_string($path) && $path !== '' ? $path : null;
    }
}
