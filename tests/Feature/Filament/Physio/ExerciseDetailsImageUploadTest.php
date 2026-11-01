<?php

declare(strict_types=1);

use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Models\ExerciseDocument;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Pages\ExerciseDetails;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\Livewire;

beforeEach(function (): void {
    config(['theralink.react_preview' => false]);
});

/**
 * Minimal PNG (1x1) so mime sniffing works without GD jpeg/webp extensions.
 */
function fakeExerciseDetailsPng(string $name = 'pose.png'): \Illuminate\Http\Testing\File
{
    $png = base64_decode(
        'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
        true,
    );

    return TemporaryUploadedFile::fake()->createWithContent($name, (string) $png, 'image/png');
}

it('uploads an image from exercise details for an owned custom exercise', function (): void {
    Storage::fake('local');
    Storage::fake('r2');
    config(['livewire.temporary_file_upload.disk' => 'local']);

    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
        'max_storage' => 100,
        'storage_used_bytes' => 0,
    ]);

    $exercise = Exercise::query()->create([
        'name' => 'Gallery Upload',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => 'shoulder',
        'difficulety_klevel' => 'beginner',
        'equipment_needed' => null,
        'user_id' => $user->getKey(),
        'is_default' => false,
        'is_active' => true,
    ]);

    $this->actingAs($user);

    Livewire::withQueryParams(['exercise' => (string) $exercise->getKey()])
        ->test(ExerciseDetails::class)
        ->set('uploadDocument', fakeExerciseDetailsPng())
        ->call('uploadExerciseDocument')
        ->assertHasNoErrors()
        ->assertNotified()
        ->assertDispatched('close-upload-exercise-document-modal')
        ->assertDispatched('close-upload-exercise-image-modal');

    $row = ExerciseDocument::query()->where('exercise_id', $exercise->getKey())->first();

    expect($row)->not->toBeNull()
        ->and($row->file_path)->toStartWith('exercises/'.$user->getKey().'/'.$exercise->getKey().'/')
        ->and($row->category)->toBe('image')
        ->and($row->uploaded_by)->toBe((int) $user->getKey());

    Storage::disk('r2')->assertExists((string) $row->file_path);
});

it('returns 404 when another therapist opens exercise details', function (): void {
    $owner = User::factory()->therapist()->create();
    $intruder = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $intruder->id,
        'max_storage' => 100,
        'storage_used_bytes' => 0,
    ]);

    $exercise = Exercise::query()->create([
        'name' => 'Not Yours',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => 'knee',
        'difficulety_klevel' => 'beginner',
        'equipment_needed' => null,
        'user_id' => $owner->getKey(),
        'is_default' => false,
        'is_active' => true,
    ]);

    $url = ExerciseDetails::getUrl(['exercise' => (int) $exercise->getKey()], panel: 'physio');

    $this->actingAs($intruder)->get($url)->assertNotFound();
});

it('forbids image upload on default library exercises from details', function (): void {
    Storage::fake('local');
    Storage::fake('r2');
    config(['livewire.temporary_file_upload.disk' => 'local']);

    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
        'max_storage' => 100,
        'storage_used_bytes' => 0,
    ]);

    $exercise = Exercise::query()->create([
        'name' => 'Default Pose',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => 'core',
        'difficulety_klevel' => 'beginner',
        'equipment_needed' => null,
        'user_id' => null,
        'is_default' => true,
        'is_active' => true,
    ]);

    $this->actingAs($user);

    Livewire::withQueryParams(['exercise' => (string) $exercise->getKey()])
        ->test(ExerciseDetails::class)
        ->set('uploadImage', fakeExerciseDetailsPng())
        ->call('uploadExerciseImage')
        ->assertForbidden();
});

it('rejects non-image files on exercise details upload', function (): void {
    Storage::fake('local');
    Storage::fake('r2');
    config(['livewire.temporary_file_upload.disk' => 'local']);

    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
        'max_storage' => 100,
        'storage_used_bytes' => 0,
    ]);

    $exercise = Exercise::query()->create([
        'name' => 'Validation Target',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => 'hip',
        'difficulety_klevel' => 'beginner',
        'equipment_needed' => null,
        'user_id' => $user->getKey(),
        'is_default' => false,
        'is_active' => true,
    ]);

    $this->actingAs($user);

    Livewire::withQueryParams(['exercise' => (string) $exercise->getKey()])
        ->test(ExerciseDetails::class)
        ->set('uploadDocument', TemporaryUploadedFile::fake()->create('notes.txt', 100, 'text/plain'))
        ->call('uploadExerciseDocument')
        ->assertHasErrors(['uploadDocument']);

    expect(ExerciseDocument::query()->where('exercise_id', $exercise->getKey())->exists())->toBeFalse();
});

it('loads signed image urls on the exercise details page', function (): void {
    Storage::fake('r2');

    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
        'max_storage' => 100,
        'storage_used_bytes' => 0,
    ]);

    $exercise = Exercise::query()->create([
        'name' => 'Has Images',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => 'ankle',
        'difficulety_klevel' => 'beginner',
        'equipment_needed' => null,
        'user_id' => $user->getKey(),
        'is_default' => false,
        'is_active' => true,
    ]);

    $path = 'exercises/'.$user->getKey().'/'.$exercise->getKey().'/demo.jpg';
    Storage::disk('r2')->put($path, 'fake-image-bytes', 'private');

    ExerciseDocument::query()->create([
        'exercise_id' => $exercise->getKey(),
        'file_path' => $path,
        'file_name' => 'demo.jpg',
        'file_type' => 'jpg',
        'file_size' => strlen('fake-image-bytes'),
        'formatted_file_size' => '16 B',
        'file_hash' => hash('sha256', 'fake-image-bytes'),
        'category' => 'image',
        'uploaded_by' => $user->getKey(),
    ]);

    $this->actingAs($user);

    $component = Livewire::withQueryParams(['exercise' => (string) $exercise->getKey()])
        ->test(ExerciseDetails::class);

    $documents = $component->get('documents');

    expect($documents)->toBeArray()
        ->and($documents)->toHaveCount(1)
        ->and($documents[0]['url'] ?? '')->toContain($path)
        ->and($documents[0]['file_name'] ?? '')->toBe('demo.jpg')
        ->and($documents[0]['category'] ?? '')->toBe('image')
        ->and($documents[0]['is_image'] ?? false)->toBeTrue();

    $component->assertSee('Attachments', false);
});
