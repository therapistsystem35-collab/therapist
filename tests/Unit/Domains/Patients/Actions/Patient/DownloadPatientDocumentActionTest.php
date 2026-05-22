<?php

declare(strict_types=1);

use App\Domains\Patients\Actions\Patient\DownloadPatientDocumentAction;
use App\Domains\Patients\Exceptions\PatientDocumentFileNotFoundException;
use App\Domains\Patients\Models\PatientDocument;
use Illuminate\Support\Facades\Storage;

it('returns a temporary signed download url', function (): void {
    Storage::fake('r2');

    $document = PatientDocument::query()->create([
        'user_id' => makePatient()->user_id,
        'file_path' => 'patient-documents/test-file.pdf',
        'file_name' => 'WhatsApp.pdf',
        'file_type' => 'pdf',
        'file_size' => 106086,
        'formatted_file_size' => '103.60 KB',
        'category' => null,
        'uploaded_by' => makeTherapistProfile()->user_id,
    ]);

    Storage::disk('r2')->put($document->file_path, 'pdf-contents', 'private');

    $url = app(DownloadPatientDocumentAction::class)->execute($document);

    expect($url)->toBeString()->not->toBeEmpty();
});

it('throws when the file is missing from storage', function (): void {
    Storage::fake('r2');

    $document = PatientDocument::query()->create([
        'user_id' => makePatient()->user_id,
        'file_path' => 'patient-documents/missing.pdf',
        'file_name' => 'missing.pdf',
        'file_type' => 'pdf',
        'category' => null,
        'uploaded_by' => makeTherapistProfile()->user_id,
    ]);

    app(DownloadPatientDocumentAction::class)->execute($document);
})->throws(PatientDocumentFileNotFoundException::class);
