<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Actions;

use App\Core\Support\ByteFormatter;
use App\Domains\Injuries\DTO\UploadInjuryDocumentData;
use App\Domains\Injuries\DTO\UploadInjuryDocumentFileData;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Models\InjuryDocument;
use App\Domains\Patients\Support\PatientDocumentStorage;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use App\Domains\Storage\DTO\RecordFileUsageData;
use App\Domains\Storage\DTO\StorageQuotaReservation;
use App\Domains\Storage\Interface\Repositories\IFileUsageRepository;
use App\Domains\Storage\Interface\Services\IStorageService;
use App\Domains\Storage\Support\DocumentUploadValidator;
use App\Domains\Storage\Support\R2PathBuilder;
use App\Domains\Storage\Support\UploadGuard;
use Illuminate\Support\Facades\DB;

/**
 * Owns the full "therapist uploads a case document" workflow.
 * PatientCaseDetail delegates here so Storage I/O never leaks into Filament.
 */
final class UploadInjuryDocumentFileAction
{
    public function __construct(
        private readonly IStorageService $storageService,
        private readonly UploadInjuryDocumentAction $uploadInjuryDocumentAction,
        private readonly IFileUsageRepository $fileUsageRepository,
        private readonly IAuditLogService $auditLogService,
    ) {}

    public function execute(UploadInjuryDocumentFileData $data): InjuryDocument
    {
        DocumentUploadValidator::validate($data->file);

        $injury = Injury::query()
            ->with('patient')
            ->findOrFail($data->injuryId);

        $patient = $injury->patient;
        if ($patient === null) {
            throw new \InvalidArgumentException('Case is not linked to a patient.');
        }

        $therapistUserId = (int) $patient->therapist_id;
        $therapistProfileId = (int) DB::table('therapist_profiles')
            ->where('user_id', $therapistUserId)
            ->value('id');
        $patientId = (int) $patient->id;
        $caseId = (int) $injury->id;

        $file = $data->file;
        $fileSize = (int) $file->getSize();
        $contents = (string) file_get_contents($file->getRealPath());
        $fileHash = hash('sha256', $contents);

        if ($fileSize <= 0) {
            $fileSize = strlen($contents);
        }

        $stats = $this->storageService->getStats($therapistProfileId);
        $previousStatus = $stats['status'];
        $previousPercent = $stats['used_percent'];

        $existingPath = $this->findDuplicatePath($therapistUserId, $fileHash);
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
                $storagePath = R2PathBuilder::caseDocumentPath(
                    $therapistProfileId,
                    $patientId,
                    $caseId,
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

            $document = $this->uploadInjuryDocumentAction->execute(
                new UploadInjuryDocumentData(
                    injuryId: $data->injuryId,
                    uploadedBy: $data->uploadedBy,
                    filePath: $storagePath,
                    fileName: $fileName,
                    fileType: $fileType,
                    category: $data->category,
                    fileSize: $fileSize,
                    formattedFileSize: ByteFormatter::format($fileSize),
                    fileHash: $fileHash,
                ),
            );

            $this->fileUsageRepository->record(
                new RecordFileUsageData(
                    userId: (int) $patient->user_id,
                    uploadedBy: $data->uploadedBy,
                    sourceType: 'injury_document',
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
                'injury.document_uploaded',
                $document,
                $data->uploadedBy,
                [],
                [
                    'injury_id' => $caseId,
                    'file_name' => $fileName,
                    'file_size' => $fileSize,
                    'category' => $data->category,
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
        $path = DB::table('injury_documents')
            ->join('injuries', 'injury_documents.injury_id', '=', 'injuries.id')
            ->join('patients', 'injuries.user_id', '=', 'patients.user_id')
            ->where('patients.therapist_id', $therapistUserId)
            ->where('injury_documents.file_hash', $fileHash)
            ->value('injury_documents.file_path');

        return is_string($path) && $path !== '' ? $path : null;
    }
}
