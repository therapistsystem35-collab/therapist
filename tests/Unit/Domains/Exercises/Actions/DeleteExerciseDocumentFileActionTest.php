<?php

declare(strict_types=1);

use App\Domains\Exercises\Actions\DeleteExerciseDocumentFileAction;
use App\Domains\Exercises\DTO\DeleteExerciseDocumentData;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Models\ExerciseDocument;
use App\Domains\Exercises\Models\ExerciseImage;
use Illuminate\Support\Facades\Storage;

it('deletes an unreferenced exercise document object', function (): void {
    Storage::fake('r2');

    $therapist = makeTherapistProfile();
    $exercise = Exercise::query()->create([
        'user_id' => $therapist->user_id,
        'name' => 'Cleanup Exercise',
        'is_default' => false,
        'is_active' => true,
    ]);
    $path = 'exercises/'.$therapist->user_id.'/'.$exercise->id.'/cleanup.pdf';
    Storage::disk('r2')->put($path, 'exercise-document', 'private');

    $document = ExerciseDocument::query()->create([
        'exercise_id' => $exercise->id,
        'uploaded_by' => $therapist->user_id,
        'file_path' => $path,
        'file_name' => 'cleanup.pdf',
        'file_type' => 'pdf',
        'file_size' => 17,
        'category' => 'pdf',
    ]);

    app(DeleteExerciseDocumentFileAction::class)->execute(new DeleteExerciseDocumentData(
        documentId: (int) $document->id,
        deletedBy: (int) $therapist->user_id,
    ));

    expect(ExerciseDocument::query()->find($document->id))->toBeNull();
    Storage::disk('r2')->assertMissing($path);
});

it('keeps an exercise document object while the legacy image table references its path', function (): void {
    Storage::fake('r2');

    $therapist = makeTherapistProfile();
    $exercise = Exercise::query()->create([
        'user_id' => $therapist->user_id,
        'name' => 'Migrated Exercise Image',
        'is_default' => false,
        'is_active' => true,
    ]);
    $path = 'exercises/'.$therapist->user_id.'/'.$exercise->id.'/shared.png';
    Storage::disk('r2')->put($path, 'shared-image', 'private');

    $document = ExerciseDocument::query()->create([
        'exercise_id' => $exercise->id,
        'uploaded_by' => $therapist->user_id,
        'file_path' => $path,
        'file_name' => 'shared.png',
        'file_type' => 'png',
        'file_size' => 12,
        'category' => 'image',
    ]);
    $legacyImage = ExerciseImage::query()->create([
        'exercise_id' => $exercise->id,
        'image_url' => $path,
        'order_idx' => 1,
    ]);

    app(DeleteExerciseDocumentFileAction::class)->execute(new DeleteExerciseDocumentData(
        documentId: (int) $document->id,
        deletedBy: (int) $therapist->user_id,
    ));

    expect(ExerciseDocument::query()->find($document->id))->toBeNull()
        ->and(ExerciseImage::query()->find($legacyImage->id))->not->toBeNull();
    Storage::disk('r2')->assertExists($path);
});
