<?php

declare(strict_types=1);

namespace App\Domains\Patients\Actions;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Support\ByteFormatter;
use App\Domains\Patients\DTO\UploadPatientDocumentData;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Models\PatientDocument;
use App\Domains\Patients\Services\PatientDocumentService;
use App\Domains\Storage\DTO\DocumentFileUsageSpec;
use App\Domains\Storage\DTO\DocumentUploadAudit;
use App\Domains\Storage\DTO\DocumentUploadPlan;
use App\Domains\Storage\DTO\HashedUploadBytes;
use App\Domains\Storage\Support\DocumentFileUploader;
use App\Domains\Storage\Support\R2PathBuilder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class UploadPatientDocumentFileAction
{
    public function __construct(
        private readonly PatientDocumentService $patientDocumentService,
        private readonly DocumentFileUploader $documentFileUploader,
    ) {}

    public function execute(
        UploadedFile $file,
        int $therapistProfileId,
        int $patientId,
        string $category,
        int $uploadedBy,
    ): PatientDocument {
        $patient = Patient::query()->findOrFail($patientId);
        $therapistUserId = (int) $patient->therapist_id;

        $document = $this->documentFileUploader->upload(
            $file,
            new DocumentUploadPlan(
                therapistProfileId: $therapistProfileId,
                uploaderIsAdmin: false,
                uploadedBy: $uploadedBy,
                existingPath: null,
                buildPath: fn (string $extension): string => R2PathBuilder::patientDocumentPath(
                    $therapistProfileId,
                    $patientId,
                    $extension,
                ),
            ),
            function (string $storagePath, HashedUploadBytes $bytes) use ($patient, $uploadedBy, $category): PatientDocument {
                return $this->patientDocumentService->upload(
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
            },
            new DocumentFileUsageSpec(
                userId: (int) $patient->user_id,
                sourceType: 'patient_document',
            ),
            new DocumentUploadAudit(
                action: AuditAction::PatientDocumentUploaded,
                context: [
                    'patient_id' => $patientId,
                    'category' => $category !== '' ? $category : null,
                ],
            ),
            duplicatePathResolver: fn (HashedUploadBytes $bytes): ?string => $this->findDuplicatePath(
                $therapistUserId,
                $bytes->hash,
            ),
        );

        if (! $document instanceof PatientDocument) {
            throw new RuntimeException('Expected PatientDocument from upload pipeline.');
        }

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
