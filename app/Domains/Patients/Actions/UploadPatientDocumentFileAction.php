<?php

declare(strict_types=1);

namespace App\Domains\Patients\Actions;

use App\Core\Support\ByteFormatter;
use App\Domains\Patients\Actions\UploadPatientDocumentAction;
use App\Domains\Patients\DTO\UploadPatientDocumentData;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Models\PatientDocument;
use App\Domains\Patients\Support\PatientDocumentStorage;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use App\Domains\Storage\DTO\RecordFileUsageData;
use App\Domains\Storage\DTO\StorageQuotaReservation;
use App\Domains\Storage\Interface\Repositories\IFileUsageRepository;
use App\Domains\Storage\Interface\Services\IStorageService;
use App\Domains\Storage\Support\DocumentUploadValidator;
use App\Domains\Storage\Support\R2PathBuilder;
use App\Domains\Storage\Support\UploadGuard;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

final class UploadPatientDocumentFileAction
{
    public function __construct(
        private readonly IStorageService $storageService,
        private readonly UploadPatientDocumentAction $uploadPatientDocumentAction,
        private readonly IFileUsageRepository $fileUsageRepository,
        private readonly IAuditLogService $auditLogService,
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

        $fileSize = (int) $file->getSize();
        $contents = (string) file_get_contents($file->getRealPath());
        $fileHash = hash('sha256', $contents);

        if ($fileSize <= 0) {
            $fileSize = strlen($contents);
        }

        $stats = $this->storageService->getStats($therapistProfileId);
        $previousStatus = $stats['status'];
        $previousPercent = $stats['used_percent'];

        $existingPath = $this->findDuplicatePath((int) $patient->therapist_id, $fileHash);
        $isDuplicate = $existingPath !== null;

        $reservation = null;
        $completed = false;

        try {
            $reservation = UploadGuard::guard(
                $therapistProfileId,
                $fileSize,
                reserveQuota: ! $isDuplicate,
            );

            if ($isDuplicate) {
                $storagePath = $existingPath;
            } else {
                $extension = strtolower($file->getClientOriginalExtension());
                $storagePath = R2PathBuilder::patientDocumentPath(
                    $therapistProfileId,
                    $patientId,
                    $extension,
                );

                PatientDocumentStorage::disk()->put(
                    $storagePath,
                    $contents,
                    'private',
                );
            }

            $fileName = $file->getClientOriginalName();
            $fileType = strtolower($file->getClientOriginalExtension());

            $document = $this->uploadPatientDocumentAction->execute(
                new UploadPatientDocumentData(
                    patientUserId: (int) $patient->user_id,
                    uploadedBy: $uploadedBy,
                    filePath: $storagePath,
                    fileName: $fileName,
                    fileType: $fileType,
                    category: $category !== '' ? $category : null,
                    fileSize: $fileSize,
                    formattedFileSize: ByteFormatter::format($fileSize),
                    fileHash: $fileHash,
                ),
            );

            $this->fileUsageRepository->record(
                new RecordFileUsageData(
                    userId: (int) $patient->user_id,
                    uploadedBy: $uploadedBy,
                    sourceType: 'patient_document',
                    sourceId: (int) $document->id,
                    fileName: $fileName,
                    fileSize: $fileSize,
                    filePath: $storagePath,
                ),
            );

            if ($reservation instanceof StorageQuotaReservation) {
                UploadGuard::clearReservationPending($therapistProfileId);
            }

            if (! $isDuplicate) {
                cache()->forget("therapist:{$therapistProfileId}:storage_used_bytes");
                cache()->forget('admin:storage:stats');

                $this->storageService->notifyAfterUpload(
                    $therapistProfileId,
                    $previousStatus,
                    $previousPercent,
                );
            }

            $this->auditLogService->log(
                'patient.document_uploaded',
                $document,
                $uploadedBy,
                [],
                [
                    'patient_id' => $patientId,
                    'file_name' => $fileName,
                    'file_size' => $fileSize,
                    'category' => $category !== '' ? $category : null,
                ],
            );

            $completed = true;

            return $document;
        } finally {
            if (! $completed && $reservation instanceof StorageQuotaReservation) {
                UploadGuard::release($reservation);
            }
        }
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
