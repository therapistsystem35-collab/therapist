<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Patients\Models\PatientDocument;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Patients\Pages\PatientFiles;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\Livewire;

function physioTherapistUser(): User
{
    $profile = makeTherapistProfile();

    return User::query()->findOrFail($profile->user_id);
}

it('uploads a patient document and refreshes the list', function (): void {
    Storage::fake('local');
    Storage::fake('r2');
    config(['livewire.temporary_file_upload.disk' => 'local']);

    $user = physioTherapistUser();
    $patient = makePatient((int) $user->id);

    $this->actingAs($user);

    Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
        ->test(PatientFiles::class)
        ->call('openUploadForm')
        ->set('uploadCategory', 'MRI / CT scan')
        ->set('uploadFile', TemporaryUploadedFile::fake()->create('scan.pdf', 100, 'application/pdf'))
        ->call('uploadDocument')
        ->assertHasNoErrors()
        ->assertSet('showUploadForm', false)
        ->assertNotified()
        ->assertSee('scan.pdf')
        ->assertSee('MRI / CT scan');

    expect(PatientDocument::query()->where('user_id', $patient->user_id)->count())->toBe(1);
    Storage::disk('r2')->assertExists(
        (string) PatientDocument::query()->where('user_id', $patient->user_id)->value('file_path'),
    );
});

it('closes the upload form when cancel is triggered', function (): void {
    $user = physioTherapistUser();
    $patient = makePatient((int) $user->id);

    $this->actingAs($user);

    Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
        ->test(PatientFiles::class)
        ->call('openUploadForm')
        ->assertSet('showUploadForm', true)
        ->set('uploadCategory', 'X-ray')
        ->call('cancelUpload')
        ->assertSet('showUploadForm', false)
        ->assertSet('uploadCategory', null)
        ->assertSet('uploadFile', null);
});

it('redirects to a signed url when the owning therapist downloads via livewire', function (): void {
    Storage::fake('r2');

    $user = physioTherapistUser();
    $patient = makePatient((int) $user->id);

    $document = PatientDocument::query()->create([
        'user_id' => $patient->user_id,
        'file_path' => 'patient-documents/secure.pdf',
        'file_name' => 'WhatsApp.pdf',
        'file_type' => 'pdf',
        'file_size' => 106086,
        'formatted_file_size' => '103.60 KB',
        'category' => 'Scan',
        'uploaded_by' => $user->id,
    ]);

    Storage::disk('r2')->put($document->file_path, 'secret', 'private');

    $this->actingAs($user);

    Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
        ->test(PatientFiles::class)
        ->call('downloadDocument', $document->id)
        ->assertRedirect();
});

it('forbids download when the therapist does not own the patient', function (): void {
    Storage::fake('r2');

    $owner = physioTherapistUser();
    $intruder = physioTherapistUser();
    $patient = makePatient((int) $owner->id);

    $document = PatientDocument::query()->create([
        'user_id' => $patient->user_id,
        'file_path' => 'patient-documents/other.pdf',
        'file_name' => 'other.pdf',
        'file_type' => 'pdf',
        'category' => null,
        'uploaded_by' => $owner->id,
    ]);

    Storage::disk('r2')->put($document->file_path, 'secret', 'private');

    $this->actingAs($intruder);

    Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
        ->test(PatientFiles::class)
        ->assertForbidden();
});

it('notifies when the file is missing from storage', function (): void {
    Storage::fake('r2');

    $user = physioTherapistUser();
    $patient = makePatient((int) $user->id);

    $document = PatientDocument::query()->create([
        'user_id' => $patient->user_id,
        'file_path' => 'patient-documents/missing.pdf',
        'file_name' => 'missing.pdf',
        'file_type' => 'pdf',
        'category' => null,
        'uploaded_by' => $user->id,
    ]);

    $this->actingAs($user);

    Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
        ->test(PatientFiles::class)
        ->call('downloadDocument', $document->id)
        ->assertNotified();
});

it('shows formatted file size in the documents table', function (): void {
    $user = physioTherapistUser();
    $patient = makePatient((int) $user->id);

    PatientDocument::query()->create([
        'user_id' => $patient->user_id,
        'file_path' => 'patient-documents/scan.pdf',
        'file_name' => 'scan.pdf',
        'file_type' => 'pdf',
        'file_size' => 106086,
        'formatted_file_size' => '103.60 KB',
        'category' => 'Scan',
        'uploaded_by' => $user->id,
    ]);

    $this->actingAs($user);

    Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
        ->test(PatientFiles::class)
        ->assertSee('103.60 KB')
        ->assertDontSee('Uploaded by');
});

it('allows inline edit of file name and category', function (): void {
    $user = physioTherapistUser();
    $patient = makePatient((int) $user->id);

    $this->actingAs($user);

    $document = PatientDocument::query()->create([
        'user_id' => $patient->user_id,
        'file_path' => 'patient-documents/tree.pdf',
        'file_name' => 'file_tree.pdf',
        'file_type' => 'pdf',
        'file_size' => 1024,
        'formatted_file_size' => '1.00 KB',
        'category' => 'MRI / CT scan',
        'uploaded_by' => $user->id,
    ]);

    Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
        ->test(PatientFiles::class)
        ->call('startEditDocument', $document->id)
        ->assertSet('editingDocumentId', $document->id)
        ->assertSet('editFileName', 'file_tree')
        ->assertSet('editFileExtension', '.pdf')
        ->assertSet('editCategory', 'MRI / CT scan')
        ->set('editFileName', 'renamed_tree')
        ->set('editCategory', 'X-ray')
        ->call('saveDocumentEdit')
        ->assertSet('editingDocumentId', null)
        ->assertNotified()
        ->assertSee('renamed_tree.pdf')
        ->assertSee('X-ray');

    $document->refresh();
    expect($document->file_name)->toBe('renamed_tree.pdf')
        ->and($document->category)->toBe('X-ray');
});

it('cancels inline edit without saving changes', function (): void {
    $user = physioTherapistUser();
    $patient = makePatient((int) $user->id);

    $this->actingAs($user);

    $document = PatientDocument::query()->create([
        'user_id' => $patient->user_id,
        'file_path' => 'patient-documents/keep.pdf',
        'file_name' => 'keep_name.pdf',
        'file_type' => 'pdf',
        'category' => 'Scan',
        'uploaded_by' => $user->id,
    ]);

    Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
        ->test(PatientFiles::class)
        ->call('startEditDocument', $document->id)
        ->set('editFileName', 'changed')
        ->call('cancelEditDocument')
        ->assertSet('editingDocumentId', null);

    expect($document->fresh()->file_name)->toBe('keep_name.pdf');
});

it('rejects invalid file names during inline edit', function (): void {
    $user = physioTherapistUser();
    $patient = makePatient((int) $user->id);

    $this->actingAs($user);

    $document = PatientDocument::query()->create([
        'user_id' => $patient->user_id,
        'file_path' => 'patient-documents/bad.pdf',
        'file_name' => 'valid.pdf',
        'file_type' => 'pdf',
        'category' => null,
        'uploaded_by' => $user->id,
    ]);

    Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
        ->test(PatientFiles::class)
        ->call('startEditDocument', $document->id)
        ->set('editFileName', 'bad.name')
        ->call('saveDocumentEdit')
        ->assertHasErrors(['editFileName']);

    expect($document->fresh()->file_name)->toBe('valid.pdf');
});

it('rejects upload when therapist storage quota would be exceeded', function (): void {
    Storage::fake('local');
    Storage::fake('r2');
    config(['livewire.temporary_file_upload.disk' => 'local']);

    $user = physioTherapistUser();
    $profile = $user->therapistProfile;
    $profile->forceFill(['max_storage' => 1])->saveQuietly();

    $patient = makePatient((int) $user->id);

    \App\Domains\Storage\Models\FileUsage::query()->create([
        'user_id' => $patient->user_id,
        'uploaded_by' => $user->id,
        'source_type' => 'patient_document',
        'source_id' => 1,
        'file_name' => 'existing.bin',
        'file_size' => 1024 * 1024,
        'file_path' => 'patients/'.$user->id.'/'.$patient->id.'/existing.bin',
    ]);

    cache()->forget('therapist:'.$profile->id.':storage_used_bytes');

    $this->actingAs($user);

    Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
        ->test(PatientFiles::class)
        ->call('openUploadForm')
        ->set('uploadFile', TemporaryUploadedFile::fake()->create('scan.pdf', 100, 'application/pdf'))
        ->call('uploadDocument')
        ->assertNotified()
        ->assertSet('showUploadForm', true);

    expect(PatientDocument::query()->where('user_id', $patient->user_id)->count())->toBe(0);
});

it('forbids inline edit for a therapist who does not own the patient', function (): void {
    $owner = physioTherapistUser();
    $intruder = physioTherapistUser();
    $patient = makePatient((int) $owner->id);

    $document = PatientDocument::query()->create([
        'user_id' => $patient->user_id,
        'file_path' => 'patient-documents/private.pdf',
        'file_name' => 'private.pdf',
        'file_type' => 'pdf',
        'category' => null,
        'uploaded_by' => $owner->id,
    ]);

    $this->actingAs($intruder);

    Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
        ->test(PatientFiles::class)
        ->assertForbidden();
});
