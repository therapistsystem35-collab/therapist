<?php

declare(strict_types=1);

use App\Domains\Patients\Actions\DeletePatientDocumentAction;
use App\Domains\Patients\Models\PatientDocument;
use App\Domains\Therapists\Models\TherapistProfile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

it('deletes the R2 file when no other document shares the file_path', function (): void {
    Storage::fake('r2');

    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);

    $path = 'patients/'.$therapist->id.'/'.$patient->id.'/unique.pdf';
    Storage::disk('r2')->put($path, 'content', 'private');

    DB::table('therapist_profiles')
        ->where('id', $therapist->id)
        ->update(['storage_used_bytes' => 1024]);

    $document = PatientDocument::query()->create([
        'user_id' => $patient->user_id,
        'uploaded_by' => $therapist->user_id,
        'file_path' => $path,
        'file_name' => 'unique.pdf',
        'file_type' => 'pdf',
        'file_size' => 1024,
        'formatted_file_size' => '1.00 KB',
        'file_hash' => hash('sha256', 'content'),
        'category' => null,
    ]);

    app(DeletePatientDocumentAction::class)->execute(
        documentId: (int) $document->id,
        therapistProfileId: (int) $therapist->id,
    );

    Storage::disk('r2')->assertMissing($path);
    expect(PatientDocument::query()->find($document->id))->toBeNull();
});

it('does not delete the R2 file when another document shares the file_path', function (): void {
    Storage::fake('r2');

    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);

    $path = 'patients/'.$therapist->id.'/'.$patient->id.'/shared.pdf';
    Storage::disk('r2')->put($path, 'shared-content', 'private');

    $sharedAttributes = [
        'user_id' => $patient->user_id,
        'uploaded_by' => $therapist->user_id,
        'file_path' => $path,
        'file_type' => 'pdf',
        'file_size' => 512,
        'formatted_file_size' => '512 B',
        'file_hash' => hash('sha256', 'shared-content'),
        'category' => null,
    ];

    $first = PatientDocument::query()->create([
        ...$sharedAttributes,
        'file_name' => 'first.pdf',
    ]);

    $second = PatientDocument::query()->create([
        ...$sharedAttributes,
        'file_name' => 'second.pdf',
    ]);

    app(DeletePatientDocumentAction::class)->execute(
        documentId: (int) $first->id,
        therapistProfileId: (int) $therapist->id,
    );

    Storage::disk('r2')->assertExists($path);
    expect(PatientDocument::query()->find($second->id))->not->toBeNull();
});

it('decrements storage_used_bytes after deleting the R2 file', function (): void {
    Storage::fake('r2');

    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);

    $path = 'patients/'.$therapist->id.'/'.$patient->id.'/quota.pdf';
    Storage::disk('r2')->put($path, 'quota-content', 'private');

    TherapistProfile::query()
        ->where('id', $therapist->id)
        ->update(['storage_used_bytes' => 2048]);

    $document = PatientDocument::query()->create([
        'user_id' => $patient->user_id,
        'uploaded_by' => $therapist->user_id,
        'file_path' => $path,
        'file_name' => 'quota.pdf',
        'file_type' => 'pdf',
        'file_size' => 1024,
        'formatted_file_size' => '1.00 KB',
        'file_hash' => hash('sha256', 'quota-content'),
        'category' => null,
    ]);

    app(DeletePatientDocumentAction::class)->execute(
        documentId: (int) $document->id,
        therapistProfileId: (int) $therapist->id,
    );

    expect((int) TherapistProfile::query()->where('id', $therapist->id)->value('storage_used_bytes'))
        ->toBe(1024);
});
