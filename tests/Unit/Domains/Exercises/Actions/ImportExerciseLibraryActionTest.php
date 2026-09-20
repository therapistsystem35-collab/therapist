<?php

declare(strict_types=1);

use App\Domains\Exercises\Actions\ImportExerciseLibraryAction;
use App\Domains\Exercises\DTO\ImportExerciseLibraryData;
use App\Domains\Exercises\Jobs\ImportExerciseLibraryChunkJob;
use App\Domains\Exercises\Support\ExerciseXlsxReader;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Bus;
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
                && $batch->jobs->every(fn ($job) => $job instanceof ImportExerciseLibraryChunkJob);
        });
    } finally {
        @unlink($path);
    }
});
