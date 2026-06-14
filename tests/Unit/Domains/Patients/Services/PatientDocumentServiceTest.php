<?php

declare(strict_types=1);

use App\Domains\Patients\DTO\UploadPatientDocumentData;
use App\Domains\Patients\Services\PatientDocumentService;

it('persists file_path as a storage key not a full url', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);

    $document = app(PatientDocumentService::class)->upload(new UploadPatientDocumentData(
        patientUserId: (int) $patient->user_id,
        uploadedBy: (int) $therapist->user_id,
        filePath: 'patient-documents/abc123.pdf',
        fileName: 'scan.pdf',
        fileType: 'pdf',
        category: 'MRI',
        fileSize: 106086,
        formattedFileSize: '103.60 KB',
        fileHash: hash('sha256', 'scan-content'),
    ));

    expect($document->file_path)->toBe('patient-documents/abc123.pdf')
        ->and($document->file_path)->not->toStartWith('http')
        ->and($document->file_size)->toBe(106086)
        ->and($document->formatted_file_size)->toBe('103.60 KB');
});
