<?php

declare(strict_types=1);

use App\Domains\Exercises\Jobs\BackfillExerciseLibraryImagesChunkJob;
use App\Domains\Exercises\Jobs\ImportExerciseLibraryChunkJob;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Support\ExerciseRateLimiter;
use App\Domains\Exercises\Support\ExerciseXlsxReader;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\ExerciseLibraryImport;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

it('queues exercise library import all from library import page', function (): void {
    Bus::fake();

    $path = sys_get_temp_dir().'/theralink-library-import-'.uniqid('', true).'.xlsx';
    $spreadsheet = new Spreadsheet;
    $spreadsheet->getActiveSheet()->fromArray([
        ['exerciseId', 'name', 'bodyPart', 'equipment', 'target', 'secondaryMuscles', 'instructions'],
        [1, 'Sit-up', 'waist', 'body weight', 'abs', 'hip flexors', 'Lie down.'],
        [2, 'Push-up', 'chest', 'body weight', 'pectorals', null, 'Lower.'],
    ]);
    (new Xlsx($spreadsheet))->save($path);

    try {
        $this->app->instance(ExerciseXlsxReader::class, new ExerciseXlsxReader($path));

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        ExerciseRateLimiter::clearLivewire((int) $admin->getKey(), ExerciseRateLimiter::LIBRARY_IMPORT_OPS_METHOD);

        Livewire::test(ExerciseLibraryImport::class)
            ->call('importExerciseLibrary')
            ->assertNotified()
            ->assertSet('exerciseLibraryQueueProgress.active', true)
            ->assertSet('exerciseLibraryQueueProgress.kind', 'import');

        Bus::assertBatched(function ($batch) {
            return $batch->jobs->count() === 1
                && $batch->jobs->first() instanceof ImportExerciseLibraryChunkJob;
        });
    } finally {
        @unlink($path);
    }
});

it('queues exercise library import for a validated range', function (): void {
    Bus::fake();

    $path = sys_get_temp_dir().'/theralink-library-import-range-'.uniqid('', true).'.xlsx';
    $spreadsheet = new Spreadsheet;
    $spreadsheet->getActiveSheet()->fromArray([
        ['exerciseId', 'name', 'bodyPart', 'equipment', 'target', 'secondaryMuscles', 'instructions'],
        [1, 'Sit-up', 'waist', 'body weight', 'abs', null, 'Lie down.'],
        [5, 'Push-up', 'chest', 'body weight', 'pectorals', null, 'Lower.'],
        [10, 'Curl', 'upper arms', 'dumbbell', 'biceps', null, 'Curl.'],
    ]);
    (new Xlsx($spreadsheet))->save($path);

    try {
        $this->app->instance(ExerciseXlsxReader::class, new ExerciseXlsxReader($path));

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        ExerciseRateLimiter::clearLivewire((int) $admin->getKey(), ExerciseRateLimiter::LIBRARY_IMPORT_OPS_METHOD);

        Livewire::test(ExerciseLibraryImport::class)
            ->set('formImportRange.from_source_id', '5')
            ->set('formImportRange.to_source_id', '10')
            ->call('importExerciseLibraryRange')
            ->assertHasNoErrors()
            ->assertNotified()
            ->assertSet('exerciseLibraryQueueProgress.active', true)
            ->assertSet('exerciseLibraryQueueProgress.kind', 'import');

        Bus::assertBatched(function ($batch) {
            $job = $batch->jobs->first();

            return $batch->jobs->count() === 1
                && $job instanceof ImportExerciseLibraryChunkJob
                && $job->sourceExerciseIds === [5, 10];
        });
    } finally {
        @unlink($path);
    }
});

it('queues missing cover backfill from library import page', function (): void {
    Bus::fake();

    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);
    ExerciseRateLimiter::clearLivewire((int) $admin->getKey(), ExerciseRateLimiter::LIBRARY_IMPORT_OPS_METHOD);

    Exercise::query()->create([
        'source_exercise_id' => 201,
        'name' => 'Needs cover from import page',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => 'abs',
        'body_area' => 'waist',
        'difficulety_klevel' => 'intermediate',
        'equipment_needed' => null,
        'is_active' => true,
        'is_default' => true,
    ]);

    Livewire::test(ExerciseLibraryImport::class)
        ->call('backfillExerciseLibraryImages')
        ->assertNotified()
        ->assertSet('exerciseLibraryQueueProgress.active', true)
        ->assertSet('exerciseLibraryQueueProgress.kind', 'backfill');

    Bus::assertBatched(function ($batch) {
        return $batch->jobs->count() === 1
            && $batch->jobs->first() instanceof BackfillExerciseLibraryImagesChunkJob;
    });
});

it('shows and clears exercise library queue progress from job_batches', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $batchId = (string) Str::uuid();

    DB::table('job_batches')->insert([
        'id' => $batchId,
        'name' => 'exercise-library-images-backfill-'.$admin->id,
        'total_jobs' => 10,
        'pending_jobs' => 4,
        'failed_jobs' => 0,
        'failed_job_ids' => '[]',
        'options' => serialize([]),
        'cancelled_at' => null,
        'created_at' => now()->getTimestamp(),
        'finished_at' => null,
    ]);

    $component = Livewire::test(ExerciseLibraryImport::class)
        ->assertSet('exerciseLibraryQueueProgress.active', true)
        ->assertSet('exerciseLibraryQueueProgress.percent', 60)
        ->assertSet('exerciseLibraryQueueProgress.kind', 'backfill')
        ->assertSeeHtml('wire:poll.5s.keep-alive="refreshExerciseLibraryQueueProgress"')
        ->assertSee('Attaching missing covers');

    DB::table('job_batches')->where('id', $batchId)->update([
        'pending_jobs' => 0,
        'finished_at' => now()->getTimestamp(),
    ]);

    $component
        ->call('refreshExerciseLibraryQueueProgress')
        ->assertSet('exerciseLibraryQueueProgress.active', false)
        ->assertSet('exerciseLibraryBatchId', null);
});

it('notifies when import is blocked by an unfinished library batch', function (): void {
    Bus::fake();

    $path = sys_get_temp_dir().'/theralink-library-import-busy-'.uniqid('', true).'.xlsx';
    $spreadsheet = new Spreadsheet;
    $spreadsheet->getActiveSheet()->fromArray([
        ['exerciseId', 'name', 'bodyPart', 'equipment', 'target', 'secondaryMuscles', 'instructions'],
        [1, 'Sit-up', 'waist', 'body weight', 'abs', null, 'Lie down.'],
    ]);
    (new Xlsx($spreadsheet))->save($path);

    try {
        $this->app->instance(ExerciseXlsxReader::class, new ExerciseXlsxReader($path));

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        ExerciseRateLimiter::clearLivewire((int) $admin->getKey(), ExerciseRateLimiter::LIBRARY_IMPORT_OPS_METHOD);

        DB::table('job_batches')->insert([
            'id' => (string) Str::uuid(),
            'name' => 'exercise-library-images-backfill-'.$admin->id,
            'total_jobs' => 2,
            'pending_jobs' => 1,
            'failed_jobs' => 0,
            'failed_job_ids' => '[]',
            'options' => serialize([]),
            'cancelled_at' => null,
            'created_at' => now()->getTimestamp(),
            'finished_at' => null,
        ]);

        Livewire::test(ExerciseLibraryImport::class)
            ->call('importExerciseLibrary')
            ->assertNotified();

        Bus::assertNothingBatched();
    } finally {
        @unlink($path);
    }
});

it('throttles a second library import queue within the same minute', function (): void {
    Bus::fake();

    $path = sys_get_temp_dir().'/theralink-library-import-throttle-'.uniqid('', true).'.xlsx';
    $spreadsheet = new Spreadsheet;
    $spreadsheet->getActiveSheet()->fromArray([
        ['exerciseId', 'name', 'bodyPart', 'equipment', 'target', 'secondaryMuscles', 'instructions'],
        [1, 'Sit-up', 'waist', 'body weight', 'abs', null, 'Lie down.'],
        [2, 'Push-up', 'chest', 'body weight', 'pectorals', null, 'Lower.'],
    ]);
    (new Xlsx($spreadsheet))->save($path);

    try {
        $this->app->instance(ExerciseXlsxReader::class, new ExerciseXlsxReader($path));

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        ExerciseRateLimiter::clearLivewire((int) $admin->getKey(), ExerciseRateLimiter::LIBRARY_IMPORT_OPS_METHOD);

        Livewire::test(ExerciseLibraryImport::class)
            ->call('importExerciseLibrary')
            ->assertNotified();

        expect(Bus::batched(fn () => true))->toHaveCount(1);

        Livewire::test(ExerciseLibraryImport::class)
            ->call('importExerciseLibrary')
            ->assertNotified();

        expect(Bus::batched(fn () => true))->toHaveCount(1);
    } finally {
        @unlink($path);
    }
});
