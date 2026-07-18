<?php

declare(strict_types=1);

use App\Domains\Exercises\Actions\UploadExerciseImageFileAction;
use App\Domains\Exercises\DTO\UploadExerciseImageFileData;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Models\ExerciseImage;
use App\Domains\Storage\Support\R2PathBuilder;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Minimal PNG (1×1) so mime sniffing works without GD jpeg/webp extensions.
 */
function fakeExercisePng(string $name = 'pose.png'): UploadedFile
{
    $png = base64_decode(
        'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
        true,
    );

    return UploadedFile::fake()->createWithContent($name, (string) $png, 'image/png');
}

it('builds exercise image paths under exercises/{therapist}/{exercise}/{uuid}.{ext}', function (): void {
    $path = R2PathBuilder::exerciseImagePath(42, 7, 'png');

    expect($path)->toMatch('#^exercises/42/7/[0-9a-f-]{36}\.png$#');
});

it('uploads an exercise image to R2 and creates an exercises_image row', function (): void {
    Storage::fake('r2');

    $user = User::factory()->therapist()->create();
    $profile = TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
        'max_storage' => 100,
        'storage_used_bytes' => 0,
    ]);

    $exercise = Exercise::query()->create([
        'name' => 'Owned Upload Target',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => 'knee',
        'difficulety_klevel' => 'beginner',
        'equipment_needed' => null,
        'user_id' => $user->getKey(),
        'is_default' => false,
        'is_active' => true,
    ]);

    $image = app(UploadExerciseImageFileAction::class)->execute(
        new UploadExerciseImageFileData(
            exerciseId: (int) $exercise->getKey(),
            therapistUserId: (int) $user->getKey(),
            therapistProfileId: (int) $profile->id,
            file: fakeExercisePng(),
        ),
    );

    expect($image)->toBeInstanceOf(ExerciseImage::class)
        ->and((int) $image->exercise_id)->toBe((int) $exercise->getKey())
        ->and((int) $image->order_idx)->toBe(1)
        ->and($image->image_url)->toMatch('#^exercises/'.$user->getKey().'/'.$exercise->getKey().'/#');

    Storage::disk('r2')->assertExists((string) $image->image_url);
});

it('rejects uploads for default library exercises', function (): void {
    Storage::fake('r2');

    $user = User::factory()->therapist()->create();
    $profile = TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
        'max_storage' => 100,
        'storage_used_bytes' => 0,
    ]);

    $exercise = Exercise::query()->create([
        'name' => 'Default Library',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => 'shoulder',
        'difficulety_klevel' => 'beginner',
        'equipment_needed' => null,
        'user_id' => null,
        'is_default' => true,
        'is_active' => true,
    ]);

    expect(fn () => app(UploadExerciseImageFileAction::class)->execute(
        new UploadExerciseImageFileData(
            exerciseId: (int) $exercise->getKey(),
            therapistUserId: (int) $user->getKey(),
            therapistProfileId: (int) $profile->id,
            file: fakeExercisePng(),
        ),
    ))->toThrow(InvalidArgumentException::class, 'Default library exercises cannot receive custom images.');
});

it('rejects uploads when the therapist does not own the exercise', function (): void {
    Storage::fake('r2');

    $owner = User::factory()->therapist()->create();
    $intruder = User::factory()->therapist()->create();
    $profile = TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $intruder->id,
        'max_storage' => 100,
        'storage_used_bytes' => 0,
    ]);

    $exercise = Exercise::query()->create([
        'name' => 'Someone Else',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => 'core',
        'difficulety_klevel' => 'beginner',
        'equipment_needed' => null,
        'user_id' => $owner->getKey(),
        'is_default' => false,
        'is_active' => true,
    ]);

    expect(fn () => app(UploadExerciseImageFileAction::class)->execute(
        new UploadExerciseImageFileData(
            exerciseId: (int) $exercise->getKey(),
            therapistUserId: (int) $intruder->getKey(),
            therapistProfileId: (int) $profile->id,
            file: fakeExercisePng(),
        ),
    ))->toThrow(InvalidArgumentException::class, 'You can only upload images for your own exercises.');
});

it('rejects non-image uploads', function (): void {
    Storage::fake('r2');

    $user = User::factory()->therapist()->create();
    $profile = TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
        'max_storage' => 100,
        'storage_used_bytes' => 0,
    ]);

    $exercise = Exercise::query()->create([
        'name' => 'Pdf Reject',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => 'knee',
        'difficulety_klevel' => 'beginner',
        'equipment_needed' => null,
        'user_id' => $user->getKey(),
        'is_default' => false,
        'is_active' => true,
    ]);

    $file = UploadedFile::fake()->create('notes.pdf', 100, 'application/pdf');

    expect(fn () => app(UploadExerciseImageFileAction::class)->execute(
        new UploadExerciseImageFileData(
            exerciseId: (int) $exercise->getKey(),
            therapistUserId: (int) $user->getKey(),
            therapistProfileId: (int) $profile->id,
            file: $file,
        ),
    ))->toThrow(InvalidArgumentException::class, 'File type not allowed');
});
