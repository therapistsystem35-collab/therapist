<?php

declare(strict_types=1);

use App\Domains\Exercises\Actions\ImportExerciseLibraryAction;
use App\Domains\Exercises\DTO\ImportExerciseLibraryData;
use App\Domains\Exercises\Exceptions\ExerciseLibraryBatchAlreadyRunning;
use App\Domains\Exercises\Jobs\ImportExerciseLibraryChunkJob;
use App\Domains\Exercises\Support\AdminExerciseLibraryStatsCache;
use App\Domains\Exercises\Support\ExerciseXlsxReader;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

it('dispatches a batched import of chunked queue jobs for matching source ids', function (): void {
    Bus::fake();

    $path = sys_get_temp_dir().'/theralink-exercise-import-dispatch-'.uniqid('', true).'.xlsx';
    $spreadsheet = new Spreadsheet;
    $sheet = $spreadsheet->getActiveSheet();
    $rows = [['exerciseId', 'name', 'bodyPart', 'equipment', 'target', 'secondaryMuscles', 'instructions']];
    for ($i = 1; $i <= 30; $i++) {
        $rows[] = [$i, "Exercise {$i}", 'waist', 'body weight', 'abs', null, 'Do it.'];
    }
    $sheet->fromArray($rows);
    (new Xlsx($spreadsheet))->save($path);

    try {
        $admin = User::factory()->admin()->create();
        $action = new ImportExerciseLibraryAction(new ExerciseXlsxReader($path));

        $result = $action->execute(new ImportExerciseLibraryData(
            adminUserId: (int) $admin->getKey(),
            fromSourceId: 1,
            toSourceId: 30,
        ));

        expect($result['queued_source_ids'])->toBe(30)
            ->and($result['queued_jobs'])->toBe(2)
            ->and($result['batch_id'])->not->toBeNull();

        Bus::assertBatched(function ($batch) {
            return $batch->jobs->count() === 2
                && $batch->connection() === 'long'
            && $batch->queue() === 'long-bulk'
                && $batch->jobs->every(fn ($job) => $job instanceof ImportExerciseLibraryChunkJob);
        });
    } finally {
        @unlink($path);
    }
});

it('rejects a second import while an unfinished library batch exists', function (): void {
    Bus::fake();

    $path = sys_get_temp_dir().'/theralink-exercise-import-guard-'.uniqid('', true).'.xlsx';
    $spreadsheet = new Spreadsheet;
    $spreadsheet->getActiveSheet()->fromArray([
        ['exerciseId', 'name', 'bodyPart', 'equipment', 'target', 'secondaryMuscles', 'instructions'],
        [1, 'Sit-up', 'waist', 'body weight', 'abs', null, 'Lie down.'],
    ]);
    (new Xlsx($spreadsheet))->save($path);

    try {
        $admin = User::factory()->admin()->create();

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

        $action = new ImportExerciseLibraryAction(new ExerciseXlsxReader($path));

        expect(fn () => $action->execute(new ImportExerciseLibraryData(
            adminUserId: (int) $admin->getKey(),
        )))->toThrow(ExerciseLibraryBatchAlreadyRunning::class);

        Bus::assertNothingBatched();
    } finally {
        @unlink($path);
    }
});

it('rejects import for a second admin while another admin batch is unfinished', function (): void {
    Bus::fake();

    $path = sys_get_temp_dir().'/theralink-exercise-import-global-guard-'.uniqid('', true).'.xlsx';
    $spreadsheet = new Spreadsheet;
    $spreadsheet->getActiveSheet()->fromArray([
        ['exerciseId', 'name', 'bodyPart', 'equipment', 'target', 'secondaryMuscles', 'instructions'],
        [1, 'Sit-up', 'waist', 'body weight', 'abs', null, 'Lie down.'],
    ]);
    (new Xlsx($spreadsheet))->save($path);

    try {
        $firstAdmin = User::factory()->admin()->create();
        $secondAdmin = User::factory()->admin()->create();

        DB::table('job_batches')->insert([
            'id' => (string) Str::uuid(),
            'name' => 'exercise-library-import-'.$firstAdmin->id,
            'total_jobs' => 1,
            'pending_jobs' => 1,
            'failed_jobs' => 0,
            'failed_job_ids' => '[]',
            'options' => serialize([]),
            'cancelled_at' => null,
            'created_at' => now()->getTimestamp(),
            'finished_at' => null,
        ]);

        $action = new ImportExerciseLibraryAction(new ExerciseXlsxReader($path));

        expect(fn () => $action->execute(new ImportExerciseLibraryData(
            adminUserId: (int) $secondAdmin->getKey(),
        )))->toThrow(ExerciseLibraryBatchAlreadyRunning::class);

        Bus::assertNothingBatched();
    } finally {
        @unlink($path);
    }
});

it('sets import-busy flag when dispatching an import batch', function (): void {
    Bus::fake();

    $path = sys_get_temp_dir().'/theralink-exercise-import-busy-flag-'.uniqid('', true).'.xlsx';
    $spreadsheet = new Spreadsheet;
    $spreadsheet->getActiveSheet()->fromArray([
        ['exerciseId', 'name', 'bodyPart', 'equipment', 'target', 'secondaryMuscles', 'instructions'],
        [1, 'Sit-up', 'waist', 'body weight', 'abs', null, 'Lie down.'],
    ]);
    (new Xlsx($spreadsheet))->save($path);

    try {
        Cache::forget(AdminExerciseLibraryStatsCache::IMPORT_BUSY_KEY);

        $admin = User::factory()->admin()->create();
        $action = new ImportExerciseLibraryAction(new ExerciseXlsxReader($path));

        $action->execute(new ImportExerciseLibraryData(
            adminUserId: (int) $admin->getKey(),
        ));

        expect(Cache::get(AdminExerciseLibraryStatsCache::IMPORT_BUSY_KEY))
            ->toBeTrue();
    } finally {
        Cache::forget(AdminExerciseLibraryStatsCache::IMPORT_BUSY_KEY);
        @unlink($path);
    }
});
