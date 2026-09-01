<?php

declare(strict_types=1);

use App\Domains\Patients\Interface\Repositories\IPatientDocumentRepository;
use App\Domains\Patients\Models\PatientDocument;

it('counts and paginates documents for a patient', function (): void {
    $patient = makePatient();
    $repository = app(IPatientDocumentRepository::class);

    for ($i = 1; $i <= 5; $i++) {
        PatientDocument::query()->create([
            'user_id' => $patient->user_id,
            'file_path' => "patient-documents/scan-{$i}.pdf",
            'file_name' => "scan-{$i}.pdf",
            'file_type' => 'pdf',
            'file_size' => 1024,
            'formatted_file_size' => '1.00 KB',
            'category' => 'Scan',
            'uploaded_by' => $patient->user_id,
        ]);
    }

    expect($repository->countForPatient((int) $patient->user_id))->toBe(5)
        ->and($repository->paginateForPatient((int) $patient->user_id, 1, 2))->toHaveCount(2)
        ->and($repository->paginateForPatient((int) $patient->user_id, 3, 2))->toHaveCount(1);
});
