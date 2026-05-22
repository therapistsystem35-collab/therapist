<?php

declare(strict_types=1);

namespace App\Domains\Patients\Actions\Patient;

use App\Domains\Patients\Models\PatientDocument;

final class UpdatePatientDocumentAction
{
    public function execute(
        int $documentId,
        string $fileName,
        ?string $category,
    ): PatientDocument {
        $document = PatientDocument::query()->findOrFail($documentId);

        $document->update([
            'file_name' => $fileName,
            'category' => $category,
        ]);

        return $document->fresh();
    }
}
