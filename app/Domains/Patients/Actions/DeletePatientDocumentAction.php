<?php

declare(strict_types=1);

namespace App\Domains\Patients\Actions;

use App\Domains\Patients\Interface\Services\IPatientDocumentService;
use App\Domains\Patients\Models\PatientDocument;

class DeletePatientDocumentAction
{
    public function __construct(
        private readonly IPatientDocumentService $service,
    ) {}

    public function execute(PatientDocument $document): void
    {
        $this->service->delete($document);
    }
}
