<?php

declare(strict_types=1);

use App\Domains\Exercises\Actions\AttachImportExerciseImageAction;
use App\Domains\Exercises\Actions\BackfillExerciseLibraryImagesAction;
use App\Domains\Exercises\DTO\BackfillExerciseLibraryImagesData;
use App\Domains\Exercises\Exceptions\ExerciseLibraryBatchAlreadyRunning;
use App\Domains\Exercises\Jobs\BackfillExerciseLibraryImagesChunkJob;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Models\ExerciseDocument;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

it('attaches a missing import image and skips when an image already exists', function (): void {
    Storage::fake('r2');

    $admin = User::factory()->admin()->create();
    $imagesDir = sys_get_temp_dir().'/theralink-backfill-images-'.uniqid('', true);
    mkdir($imagesDir);

    $sourceWebp = public_path('data/exercises/images_animated_webp/0001.webp');
    $targetWebp = $imagesDir.'/0055.webp';
    if (is_readable($sourceWebp)) {
        copy($sourceWebp, $targetWebp);
    } else {
        file_put_contents($targetWebp, base64_decode(
            'UklGRiQAAABXRUJQVlA4IBgAAAAwAQCdASoBAAEAAwA0JaQAA3AA/vuUAAA=',
            true,
        ));
    }

    try {
        $exercise = Exercise::query()->create([
            'source_exercise_id' => 55,
            'name' => 'Backfill target',
            'desc' => null,
            'instructions' => null,
            'target_munscle' => 'abs',
            'body_area' => 'waist',
            'difficulety_klevel' => 'intermediate',
            'equipment_needed' => 'body weight',
            'is_active' => true,
            'is_default' => true,
        ]);

        $action = app(AttachImportExerciseImageAction::class);

        $first = $action->execute(
            (int) $exercise->getKey(),
            55,
            (int) $admin->getKey(),
            $imagesDir,
        );
        expect($first['status'])->toBe('attached')
            ->and(ExerciseDocument::query()->where('exercise_id', $exercise->id)->count())->toBe(1);

        $second = $action->execute(
            (int) $exercise->getKey(),
            55,
            (int) $admin->getKey(),
            $imagesDir,
        );
        expect($second['status'])->toBe('skipped')
            ->and(ExerciseDocument::query()->where('exercise_id', $exercise->id)->count())->toBe(1);
    } finally {
        @unlink($targetWebp);
        @rmdir($imagesDir);
    }
});

it('queues backfill jobs only for imported exercises missing images', function (): void {
    Bus::fake();

    $admin = User::factory()->admin()->create();

    Exercise::query()->create([
        'source_exercise_id' => 101,
        'name' => 'Needs cover',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => 'abs',
        'body_area' => 'waist',
        'difficulety_klevel' => 'intermediate',
        'equipment_needed' => null,
        'is_active' => true,
        'is_default' => true,
    ]);

    $withImage = Exercise::query()->create([
        'source_exercise_id' => 102,
        'name' => 'Has cover',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => 'abs',
        'body_area' => 'waist',
        'difficulety_klevel' => 'intermediate',
        'equipment_needed' => null,
        'is_active' => true,
        'is_default' => true,
    ]);

    ExerciseDocument::query()->create([
        'exercise_id' => $withImage->id,
        'uploaded_by' => $admin->id,
        'file_path' => 'exercises/library/x/cover.webp',
        'file_name' => 'cover.webp',
        'file_type' => 'webp',
        'file_size' => 10,
        'formatted_file_size' => '10 B',
        'file_hash' => hash('sha256', 'cover'),
        'category' => 'image',
    ]);

    $result = app(BackfillExerciseLibraryImagesAction::class)->execute(new BackfillExerciseLibraryImagesData(
        adminUserId: (int) $admin->getKey(),
    ));

    expect($result['queued_exercise_ids'])->toBe(1)
        ->and($result['queued_jobs'])->toBe(1)
        ->and($result['batch_id'])->not->toBeNull();

    Bus::assertBatched(function ($batch) {
        $job = $batch->jobs->first();

        return $batch->jobs->count() === 1
            && $batch->connection() === 'long'
            && $batch->queue() === 'long-bulk'
            && $job instanceof BackfillExerciseLibraryImagesChunkJob
            && count($job->rows) === 1
            && (int) $job->rows[0]['source_exercise_id'] === 101;
    });
});

it('rejects backfill while an unfinished library batch exists', function (): void {
    Bus::fake();

    $admin = User::factory()->admin()->create();

    Exercise::query()->create([
        'source_exercise_id' => 202,
        'name' => 'Needs cover blocked',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => 'abs',
        'body_area' => 'waist',
        'difficulety_klevel' => 'intermediate',
        'equipment_needed' => null,
        'is_active' => true,
        'is_default' => true,
    ]);

    DB::table('job_batches')->insert([
        'id' => (string) Str::uuid(),
        'name' => 'exercise-library-import-'.$admin->id,
        'total_jobs' => 1,
        'pending_jobs' => 1,
        'failed_jobs' => 0,
        'failed_job_ids' => '[]',
        'options' => serialize([]),
        'cancelled_at' => null,
        'created_at' => now()->getTimestamp(),
        'finished_at' => null,
    ]);

    expect(fn () => app(BackfillExerciseLibraryImagesAction::class)->execute(new BackfillExerciseLibraryImagesData(
        adminUserId: (int) $admin->getKey(),
    )))->toThrow(ExerciseLibraryBatchAlreadyRunning::class);

    Bus::assertNothingBatched();
});
