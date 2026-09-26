<?php

declare(strict_types=1);

use App\Domains\Exercises\Support\ExerciseXlsxReader;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

function writeExerciseImportFixtureXlsx(string $path, array $rows): void
{
    $spreadsheet = new Spreadsheet;
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->fromArray([
        ['exerciseId', 'name', 'bodyPart', 'equipment', 'target', 'secondaryMuscles', 'instructions'],
        ...$rows,
    ]);

    (new Xlsx($spreadsheet))->save($path);
}

it('reads exercise rows and filters by source id range', function (): void {
    $path = sys_get_temp_dir().'/theralink-exercise-import-'.uniqid('', true).'.xlsx';

    writeExerciseImportFixtureXlsx($path, [
        [1, 'Sit-up', 'waist', 'body weight', 'abs', 'hip flexors', 'Lie down.'],
        [5, 'Push-up', 'chest', 'body weight', 'pectorals', null, 'Lower chest.'],
        [10, 'Curl', 'upper arms', 'dumbbell', 'biceps', 'forearms', 'Curl up.'],
    ]);

    try {
        $reader = new ExerciseXlsxReader($path);

        $all = $reader->rows();
        expect($all)->toHaveCount(3)
            ->and($all[0]->sourceExerciseId)->toBe(1)
            ->and($all[0]->name)->toBe('Sit-up')
            ->and($all[0]->bodyPart)->toBe('waist')
            ->and($all[0]->secondaryMuscles)->toBe('hip flexors');

        $ranged = $reader->rows(5, 10);
        expect($ranged)->toHaveCount(2)
            ->and($ranged[0]->sourceExerciseId)->toBe(5)
            ->and($ranged[1]->sourceExerciseId)->toBe(10);

        expect($reader->sourceIdsInRange(1, 5))->toBe([1, 5]);
    } finally {
        @unlink($path);
    }
});
