<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Actions;

use App\Domains\Injuries\DTO\UploadInjuryDocumentData;
use App\Domains\Injuries\DTO\UploadInjuryDocumentFileData;
use App\Domains\Injuries\Interface\Services\IInjuryDocumentService;
use App\Domains\Injuries\Models\InjuryDocument;

/**
 * Owns the full "therapist uploads a case document" workflow:
 *  1. Stream the file onto the R2 bucket via the Storage facade.
 *  2. Compose the public URL from AWS_URL + stored path.
 *  3. Hand off to IInjuryDocumentService to persist the DB row.
 *
 * Sits beside UploadInjuryDocumentAction (which takes an already-
 * built URL). PatientCaseDetail uses THIS action so the Storage
 * facade never leaks into the Filament presentation layer.
 */
class UploadInjuryDocumentFileAction
{
    public function __construct(
        private readonly IInjuryDocumentService $service,
    ) {}

    public function execute(UploadInjuryDocumentFileData $data): InjuryDocument
    {
        $file = $data->file;
        $fileName = $file->getClientOriginalName();
        $fileExt = strtolower($file->getClientOriginalExtension());

        $path = $file->store('case-documents', 'r2');
        $fileUrl = rtrim((string) env('AWS_URL'), '/').'/'.ltrim((string) $path, '/');

        return $this->service->upload(
            new UploadInjuryDocumentData(
                injuryId: $data->injuryId,
                uploadedBy: $data->uploadedBy,
                fileUrl: $fileUrl,
                fileName: $fileName,
                fileType: $fileExt,
                category: $data->category,
            ),
        );
    }
}
