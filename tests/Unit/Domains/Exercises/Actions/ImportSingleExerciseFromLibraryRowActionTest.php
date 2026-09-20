<?php

declare(strict_types=1);

use App\Domains\Exercises\Actions\ImportSingleExerciseFromLibraryRowAction;
use App\Domains\Exercises\DTO\ExerciseLibraryImportRowData;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Models\ExerciseDocument;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Storage;

it('skips import when source_exercise_id already exists', function (): void {
    $admin = User::factory()->admin()->create();

    Exercise::query()->create([
        'source_exercise_id' => 42,
        'name' => 'Existing',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => 'abs',
        'body_area' => 'waist',
        'difficulety_klevel' => 'intermediate',
        'equipment_needed' => null,
        'is_active' => true,
        'is_default' => true,
    ]);

    $result = app(ImportSingleExerciseFromLibraryRowAction::class)->execute(
        new ExerciseLibraryImportRowData(
            sourceExerciseId: 42,
            name: 'Duplicate attempt',
            bodyPart: 'waist',
            equipment: 'body weight',
            target: 'abs',
            secondaryMuscles: 'obliques',
            instructions: 'Do it.',
        ),
        (int) $admin->getKey(),
    );

    expect($result['status'])->toBe('skipped')
        ->and(Exercise::query()->where('source_exercise_id', 42)->count())->toBe(1);
});

it('creates a default library exercise and appends secondary muscles into desc', function (): void {
    Storage::fake('r2');

    $admin = User::factory()->admin()->create();
    $imagesDir = sys_get_temp_dir().'/theralink-ex-images-'.uniqid('', true);
    mkdir($imagesDir);
    $sourceWebp = public_path('data/exercises/images_animated_webp/0001.webp');
    $targetWebp = $imagesDir.'/0099.webp';

    if (is_readable($sourceWebp)) {
        copy($sourceWebp, $targetWebp);
    } else {
        file_put_contents($targetWebp, base64_decode(
            'UklGRiQAAABXRUJQVlA4IBgAAAAwAQCdASoBAAEAAwA0JaQAA3AA/vuUAAA=',
            true,
        ));
    }

    try {
        $result = app(ImportSingleExerciseFromLibraryRowAction::class)->execute(
            new ExerciseLibraryImportRowData(
                sourceExerciseId: 99,
                name: 'Side plank',
                bodyPart: 'waist',
                equipment: 'body weight',
                target: 'abs',
                secondaryMuscles: 'obliques, glutes',
                instructions: 'Hold the plank.',
            ),
            (int) $admin->getKey(),
            $imagesDir,
        );

        expect($result['status'])->toBe('created');

        $exercise = Exercise::query()->where('source_exercise_id', 99)->first();

        expect($exercise)->not->toBeNull()
            ->and($exercise->is_default)->toBeTrue()
            ->and($exercise->is_active)->toBeTrue()
            ->and($exercise->user_id)->toBeNull()
            ->and($exercise->body_area)->toBe('waist')
            ->and($exercise->target_munscle)->toBe('abs')
            ->and($exercise->equipment_needed)->toBe('body weight')
            ->and($exercise->desc)->toBe('Also works: obliques, glutes')
            ->and($exercise->video_url)->toBeNull()
            ->and(ExerciseDocument::query()->where('exercise_id', $exercise->id)->count())->toBe(1);
    } finally {
        @unlink($targetWebp);
        @rmdir($imagesDir);
    }
});
