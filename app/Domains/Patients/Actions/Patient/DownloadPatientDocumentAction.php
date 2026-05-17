<?php

declare(strict_types=1);

namespace App\Domains\Patients\Actions\Patient;

use App\Domains\Patients\Exceptions\PatientDocumentFileNotFoundException;
use App\Domains\Patients\Interface\Services\IPatientDocumentService;
use App\Domains\Patients\Models\PatientDocument;

class DownloadPatientDocumentAction
{
    public function __construct(
        private readonly IPatientDocumentService $patientDocumentService,
    ) {}

    public function execute(PatientDocument $document): string
    {
        return $this->patientDocumentService->temporaryDownloadUrl($document);
    }
}
