<?php

declare(strict_types=1);

use App\Domains\Patients\Actions\Patient\UpdatePatientDocumentAction;
use App\Domains\Patients\Models\PatientDocument;

it('updates file_name and category on the document', function (): void {
    $patient = makePatient();

    $document = PatientDocument::query()->create([
        'user_id' => $patient->user_id,
        'file_path' => 'patient-documents/original.pdf',
        'file_name' => 'original.pdf',
        'file_type' => 'pdf',
        'category' => 'MRI',
        'uploaded_by' => makeTherapistProfile()->user_id,
    ]);

    $updated = app(UpdatePatientDocumentAction::class)->execute(
        documentId: $document->id,
        fileName: 'renamed.pdf',
        category: 'X-Ray',
    );

    expect($updated->file_name)->toBe('renamed.pdf')
        ->and($updated->category)->toBe('X-Ray');
});

it('allows setting category to null', function (): void {
    $patient = makePatient();

    $document = PatientDocument::query()->create([
        'user_id' => $patient->user_id,
        'file_path' => 'patient-documents/file.pdf',
        'file_name' => 'file.pdf',
        'file_type' => 'pdf',
        'category' => 'MRI',
        'uploaded_by' => makeTherapistProfile()->user_id,
    ]);

    $updated = app(UpdatePatientDocumentAction::class)->execute(
        documentId: $document->id,
        fileName: 'file.pdf',
        category: null,
    );

    expect($updated->category)->toBeNull();
});

it('preserves the file extension when saving', function (): void {
    $patient = makePatient();

    $document = PatientDocument::query()->create([
        'user_id' => $patient->user_id,
        'file_path' => 'patient-documents/original.pdf',
        'file_name' => 'original_name.pdf',
        'file_type' => 'pdf',
        'category' => null,
        'uploaded_by' => makeTherapistProfile()->user_id,
    ]);

    $pathInfo = pathinfo($document->file_name);
    $extension = '.'.$pathInfo['extension'];
    $newName = 'renamed_by_user'.$extension;

    $updated = app(UpdatePatientDocumentAction::class)->execute(
        documentId: $document->id,
        fileName: $newName,
        category: null,
    );

    expect($updated->file_name)->toBe('renamed_by_user.pdf')
        ->and($updated->file_name)->toEndWith('.pdf');
});
