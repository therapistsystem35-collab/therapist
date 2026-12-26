<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Actions;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Support\ByteFormatter;
use App\Domains\Injuries\DTO\UploadInjuryDocumentData;
use App\Domains\Injuries\DTO\UploadInjuryDocumentFileData;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Models\InjuryDocument;
use App\Domains\Injuries\Services\InjuryDocumentService;
use App\Domains\Storage\DTO\DocumentFileUsageSpec;
use App\Domains\Storage\DTO\DocumentUploadAudit;
use App\Domains\Storage\DTO\DocumentUploadPlan;
use App\Domains\Storage\DTO\HashedUploadBytes;
use App\Domains\Storage\Support\DocumentFileUploader;
use App\Domains\Storage\Support\R2PathBuilder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

/**
 * Owns the full "therapist uploads a case document" workflow.
 * PatientCaseDetail delegates here so Storage I/O never leaks into controllers.
 */
final class UploadInjuryDocumentFileAction
{
    public function __construct(
        private readonly InjuryDocumentService $injuryDocumentService,
        private readonly DocumentFileUploader $documentFileUploader,
    ) {}

    public function execute(UploadInjuryDocumentFileData $data): InjuryDocument
    {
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

        $document = $this->documentFileUploader->upload(
            $data->file,
            new DocumentUploadPlan(
                therapistProfileId: $therapistProfileId,
                uploaderIsAdmin: false,
                uploadedBy: $data->uploadedBy,
                existingPath: null,
                buildPath: fn (string $extension): string => R2PathBuilder::caseDocumentPath(
                    $therapistProfileId,
                    $patientId,
                    $caseId,
                    $extension,
                ),
            ),
            function (string $storagePath, HashedUploadBytes $bytes) use ($data): InjuryDocument {
                return $this->injuryDocumentService->upload(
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
            },
            new DocumentFileUsageSpec(
                userId: (int) $patient->user_id,
                sourceType: 'injury_document',
            ),
            new DocumentUploadAudit(
                action: AuditAction::InjuryDocumentUploaded,
                context: [
                    'injury_id' => $caseId,
                    'category' => $data->category,
                ],
            ),
            duplicatePathResolver: fn (HashedUploadBytes $bytes): ?string => $this->findDuplicatePath(
                $therapistUserId,
                $bytes->hash,
            ),
        );

        if (! $document instanceof InjuryDocument) {
            throw new RuntimeException('Expected InjuryDocument from upload pipeline.');
        }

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
