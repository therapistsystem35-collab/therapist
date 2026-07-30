<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Storage\Support\DocumentUploadValidator;
use App\Filament\Physio\Patients\Pages\PatientMedicalHistory;
use App\Domains\Users\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\Livewire;

it('rejects svg uploads at the document validator layer', function (): void {
    $svg = <<<'SVG'
<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)">
  <script>alert('xss')</script>
</svg>
SVG;

    $file = UploadedFile::fake()->createWithContent('malicious.svg', $svg, 'image/svg+xml');

    expect(fn () => DocumentUploadValidator::validate($file))
        ->toThrow(InvalidArgumentException::class, 'File type not allowed');
});

it('rejects svg uploads from the physio patient documents livewire form', function (): void {
    Storage::fake('local');
    Storage::fake('r2');
    config(['livewire.temporary_file_upload.disk' => 'local']);

    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);

    $svg = <<<'SVG'
<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)">
  <script>alert('xss')</script>
</svg>
SVG;

    $this->actingAs(User::query()->findOrFail($therapist->user_id));

    Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
        ->test(PatientMedicalHistory::class)
        ->call('openUploadForm')
        ->set('uploadCategory', 'Other')
        ->set('uploadFile', TemporaryUploadedFile::fake()->createWithContent('malicious.svg', $svg, 'image/svg+xml'))
        ->call('uploadDocument')
        ->assertHasErrors(['uploadFile']);
});

it('still accepts standard clinical document uploads after svg hardening audit', function (): void {
    Storage::fake('local');
    Storage::fake('r2');
    config(['livewire.temporary_file_upload.disk' => 'local']);

    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);

    $this->actingAs(User::query()->findOrFail($therapist->user_id));

    Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
        ->test(PatientMedicalHistory::class)
        ->call('openUploadForm')
        ->set('uploadCategory', 'X-ray')
        ->set('uploadFile', TemporaryUploadedFile::fake()->create('scan.pdf', 100, 'application/pdf'))
        ->call('uploadDocument')
        ->assertHasNoErrors()
        ->assertNotified();
});
