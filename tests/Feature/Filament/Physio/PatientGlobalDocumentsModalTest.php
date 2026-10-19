<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Models\InjuryDocument;
use App\Domains\Patients\Models\PatientDocument;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Patients\Livewire\PatientGlobalDocumentsModal;
use App\Filament\Physio\Patients\Pages\PatientProfile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\Livewire;

function globalDocsPatient(): array
{
    $profile = makeTherapistProfile();
    $user = User::query()->findOrFail($profile->user_id);
    $patient = makePatient((int) $user->id);

    return [$user, $patient];
}

it('offers global documents on the patient profile menu', function (): void {
    [$user, $patient] = globalDocsPatient();
    $this->actingAs($user);

    Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
        ->test(PatientProfile::class)
        ->assertSee('Global documents')
        ->assertSee('All files')
        ->assertSee('Upload to')
        ->assertSee('Choose files and upload');
});

it('groups general files and case files, including an empty open case and a closed case', function (): void {
    [$user, $patient] = globalDocsPatient();

    PatientDocument::query()->create([
        'user_id' => $patient->user_id,
        'file_path' => 'patient-documents/general.pdf',
        'file_name' => 'Consent form.pdf',
        'file_type' => 'pdf',
        'file_size' => 1200,
        'formatted_file_size' => '1.2 KB',
        'category' => 'Consent form',
        'uploaded_by' => $user->id,
    ]);

    $open = Injury::factory()->forPatient($patient)->create(['title' => 'Knee sprain', 'status' => 'active']);
    $closed = Injury::factory()->forPatient($patient)->closed()->create(['title' => 'Old ankle']);

    InjuryDocument::query()->create([
        'injury_id' => $closed->id,
        'uploaded_by' => $user->id,
        'file_path' => 'injuries/closed.pdf',
        'file_name' => 'Old scan.pdf',
        'file_type' => 'pdf',
        'file_size' => 200,
    ]);

    $this->actingAs($user);

    Livewire::test(PatientGlobalDocumentsModal::class, [
        'encryptedPatientId' => EncryptedId::encode((int) $patient->id),
    ])
        ->assertSee('General')
        ->assertSee('Consent form.pdf')
        ->assertSee('Knee sprain')
        ->assertSee('Old ankle')
        ->assertSee('Old scan.pdf')
        ->assertSee('Closed')
        ->assertSee('No files yet')
        ->assertSee('value="case:'.$open->id.'"', false)
        ->assertDontSee('value="case:'.$closed->id.'"', false);
});

it('uploads into the general group and into an open case', function (): void {
    Storage::fake('local');
    Storage::fake('r2');
    config(['livewire.temporary_file_upload.disk' => 'local']);

    [$user, $patient] = globalDocsPatient();
    $case = Injury::factory()->forPatient($patient)->create(['title' => 'Shoulder', 'status' => 'active']);

    $this->actingAs($user);

    $component = Livewire::test(PatientGlobalDocumentsModal::class, [
        'encryptedPatientId' => EncryptedId::encode((int) $patient->id),
    ]);

    $component
        ->set('uploadGroup', 'general')
        ->set('globalUploadFiles', [TemporaryUploadedFile::fake()->create('note.pdf', 80, 'application/pdf')])
        ->assertHasNoErrors()
        ->assertSee('note.pdf');

    expect(PatientDocument::query()->where('user_id', $patient->user_id)->where('file_name', 'note.pdf')->exists())->toBeTrue();

    $component
        ->set('uploadGroup', 'case:'.$case->id)
        ->set('globalUploadFiles', [TemporaryUploadedFile::fake()->create('shoulder.jpg', 90, 'image/jpeg')])
        ->assertHasNoErrors()
        ->assertSee('shoulder.jpg');

    expect(InjuryDocument::query()->where('injury_id', $case->id)->where('file_name', 'shoulder.jpg')->exists())->toBeTrue();
});

it('refuses uploads and deletes on a closed case', function (): void {
    Storage::fake('local');
    Storage::fake('r2');
    config(['livewire.temporary_file_upload.disk' => 'local']);

    [$user, $patient] = globalDocsPatient();
    $case = Injury::factory()->forPatient($patient)->closed()->create(['title' => 'Closed knee']);
    $document = InjuryDocument::query()->create([
        'injury_id' => $case->id,
        'uploaded_by' => $user->id,
        'file_path' => 'injuries/keep.pdf',
        'file_name' => 'Keep.pdf',
        'file_type' => 'pdf',
        'file_size' => 200,
    ]);
    Storage::disk('r2')->put($document->file_path, 'keep', 'private');

    $this->actingAs($user);

    Livewire::test(PatientGlobalDocumentsModal::class, [
        'encryptedPatientId' => EncryptedId::encode((int) $patient->id),
    ])
        ->set('uploadGroup', 'case:'.$case->id)
        ->set('globalUploadFiles', [TemporaryUploadedFile::fake()->create('new.pdf', 40, 'application/pdf')])
        ->call('deleteGlobalDocument', 'case', $document->id);

    expect(InjuryDocument::query()->whereKey($document->id)->exists())->toBeTrue()
        ->and(InjuryDocument::query()->where('file_name', 'new.pdf')->exists())->toBeFalse();
});

it('deletes a general document and downloads it for the owning therapist', function (): void {
    Storage::fake('r2');

    [$user, $patient] = globalDocsPatient();
    $document = PatientDocument::query()->create([
        'user_id' => $patient->user_id,
        'file_path' => 'patient-documents/drop.pdf',
        'file_name' => 'Drop me.pdf',
        'file_type' => 'pdf',
        'file_size' => 100,
        'formatted_file_size' => '100 B',
        'uploaded_by' => $user->id,
    ]);
    Storage::disk('r2')->put($document->file_path, 'secret', 'private');

    $this->actingAs($user);

    Livewire::test(PatientGlobalDocumentsModal::class, [
        'encryptedPatientId' => EncryptedId::encode((int) $patient->id),
    ])
        ->call('downloadGlobalDocument', 'general', $document->id)
        ->assertDispatched('global-document-download')
        ->call('deleteGlobalDocument', 'general', $document->id)
        ->assertDontSee('Drop me.pdf');

    expect(PatientDocument::query()->whereKey($document->id)->exists())->toBeFalse();
});
