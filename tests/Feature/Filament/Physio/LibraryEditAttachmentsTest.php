<?php

declare(strict_types=1);

use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Models\ExerciseDocument;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Pages\Exercises;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\Livewire;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

function libraryEditPng(string $name): \Illuminate\Http\Testing\File
{
    $png = base64_decode(
        'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
        true,
    );

    return TemporaryUploadedFile::fake()->createWithContent($name, (string) $png, 'image/png');
}

/**
 * @return array{0: User, 1: Exercise}
 */
function libraryEditOwner(): array
{
    Storage::fake('local');
    Storage::fake('r2');
    config(['livewire.temporary_file_upload.disk' => 'local']);

    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
        'max_storage' => 100,
        'storage_used_bytes' => 0,
    ]);
    test()->actingAs($user);

    $exercise = Exercise::query()->create([
        'name' => 'Attachment Edit',
        'desc' => 'Original',
        'video_url' => 'https://example.com/keep',
        'body_area' => 'core',
        'difficulety_klevel' => 'beginner',
        'user_id' => $user->id,
        'is_default' => false,
        'is_active' => true,
    ]);

    return [$user, $exercise];
}

/** Adds one attachment through the edit modal, the way a user does. */
function libraryEditAttach(Exercise $exercise, string $name): void
{
    Livewire::test(Exercises::class)
        ->call('openEditExercise', (int) $exercise->id)
        ->set('editDocuments', [libraryEditPng($name)])
        ->call('saveEditExercise')
        ->assertHasNoErrors();
}

it('uploads new attachments from the library edit modal and keeps the other fields', function (): void {
    [, $exercise] = libraryEditOwner();

    libraryEditAttach($exercise, 'first.png');

    $document = ExerciseDocument::query()->where('exercise_id', $exercise->id)->firstOrFail();

    expect($document->file_name)->toBe('first.png')
        ->and($document->category)->toBe('image')
        ->and($exercise->fresh()->video_url)->toBe('https://example.com/keep')
        ->and($exercise->fresh()->desc)->toBe('Original');

    Storage::disk('r2')->assertExists((string) $document->file_path);
});

it('lists the saved attachments when the edit modal opens', function (): void {
    [, $exercise] = libraryEditOwner();
    libraryEditAttach($exercise, 'listed.png');

    $component = Livewire::test(Exercises::class)->call('openEditExercise', (int) $exercise->id);

    expect($component->get('editExistingDocuments'))->toHaveCount(1)
        ->and($component->get('editExistingDocuments.0.file_name'))->toBe('listed.png');

    $component->assertSee('listed.png')->assertSee('Remove');
});

it('keeps saved attachments when the edit is saved without new files', function (): void {
    [, $exercise] = libraryEditOwner();
    libraryEditAttach($exercise, 'stays.png');

    Livewire::test(Exercises::class)
        ->call('openEditExercise', (int) $exercise->id)
        ->set('editData.desc', 'Changed')
        ->call('saveEditExercise');

    expect(ExerciseDocument::query()->where('exercise_id', $exercise->id)->count())->toBe(1)
        ->and($exercise->fresh()->desc)->toBe('Changed');
});

it('removes one saved attachment from the library edit modal', function (): void {
    [, $exercise] = libraryEditOwner();
    libraryEditAttach($exercise, 'one.png');
    libraryEditAttach($exercise, 'two.png');

    $target = ExerciseDocument::query()->where('file_name', 'one.png')->firstOrFail();
    $other = ExerciseDocument::query()->where('file_name', 'two.png')->firstOrFail();

    Livewire::test(Exercises::class)
        ->call('openEditExercise', (int) $exercise->id)
        ->call('removeEditDocument', (int) $target->id)
        ->assertNotified()
        ->assertDispatched('exercise-attachments-changed')
        ->assertSet('editExistingDocuments.0.file_name', 'two.png');

    expect(ExerciseDocument::query()->whereKey($target->id)->exists())->toBeFalse()
        ->and(ExerciseDocument::query()->whereKey($other->id)->exists())->toBeTrue();
});

it('will not remove an attachment that belongs to another exercise', function (): void {
    [$user, $exercise] = libraryEditOwner();
    $second = Exercise::query()->create([
        'name' => 'Other Exercise',
        'user_id' => $user->id,
        'is_default' => false,
        'is_active' => true,
        'difficulety_klevel' => 'beginner',
    ]);
    libraryEditAttach($second, 'foreign.png');
    $foreign = ExerciseDocument::query()->where('exercise_id', $second->id)->firstOrFail();

    Livewire::test(Exercises::class)
        ->call('openEditExercise', (int) $exercise->id)
        ->call('removeEditDocument', (int) $foreign->id)
        ->assertNotFound();

    expect(ExerciseDocument::query()->whereKey($foreign->id)->exists())->toBeTrue();
});

it('will not remove an attachment without owning the exercise', function (): void {
    [, $exercise] = libraryEditOwner();
    libraryEditAttach($exercise, 'mine.png');
    $document = ExerciseDocument::query()->where('exercise_id', $exercise->id)->firstOrFail();

    $intruder = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $intruder->id]);
    $this->actingAs($intruder);

    Livewire::test(Exercises::class)
        ->call('removeEditDocument', (int) $document->id);

    expect(ExerciseDocument::query()->whereKey($document->id)->exists())->toBeTrue();
});

it('rejects new files over the five-attachment cap before saving anything', function (): void {
    [, $exercise] = libraryEditOwner();

    foreach (['a.png', 'b.png', 'c.png', 'd.png'] as $name) {
        libraryEditAttach($exercise, $name);
    }

    Livewire::test(Exercises::class)
        ->call('openEditExercise', (int) $exercise->id)
        ->set('editData.desc', 'Should not be saved')
        ->set('editDocuments', [libraryEditPng('e.png'), libraryEditPng('f.png')])
        ->call('saveEditExercise')
        ->assertHasErrors(['editDocuments']);

    expect(ExerciseDocument::query()->where('exercise_id', $exercise->id)->count())->toBe(4)
        ->and($exercise->fresh()->desc)->toBe('Original');
});

it('rejects a non-allowed file type from the library edit modal', function (): void {
    [, $exercise] = libraryEditOwner();

    Livewire::test(Exercises::class)
        ->call('openEditExercise', (int) $exercise->id)
        ->set('editDocuments', [TemporaryUploadedFile::fake()->createWithContent('bad.exe', 'MZ', 'application/octet-stream')])
        ->call('saveEditExercise')
        ->assertHasErrors(['editDocuments.0']);

    expect(ExerciseDocument::query()->where('exercise_id', $exercise->id)->count())->toBe(0);
});
