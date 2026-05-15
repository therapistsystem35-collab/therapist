<?php

declare(strict_types=1);

namespace App\Domains\Patients\Actions;

use App\Domains\Patients\DTO\UploadPatientDocumentData;
use App\Domains\Patients\Interface\Services\IPatientDocumentService;
use App\Domains\Patients\Models\PatientDocument;

class UploadPatientDocumentAction
{
    public function __construct(
        private readonly IPatientDocumentService $service,
    ) {}

    public function execute(UploadPatientDocumentData $data): PatientDocument
    {
        return $this->service->upload($data);
    }
}
