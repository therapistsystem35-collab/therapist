<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Support;

use App\Domains\Exercises\DTO\ExerciseLibraryImportRowData;
use PhpOffice\PhpSpreadsheet\IOFactory;
use RuntimeException;

final class ExerciseXlsxReader
{
    public const DEFAULT_XLSX_RELATIVE = 'data/exercises/exercises.xlsx';

    public function __construct(
        private readonly ?string $xlsxAbsolutePath = null,
    ) {}

    /**
     * @return list<int>
     */
    public function sourceIdsInRange(?int $fromSourceId = null, ?int $toSourceId = null): array
    {
        $ids = [];

        foreach ($this->rows($fromSourceId, $toSourceId) as $row) {
            $ids[] = $row->sourceExerciseId;
        }

        return $ids;
    }

    /**
     * @return list<ExerciseLibraryImportRowData>
     */
    public function rows(?int $fromSourceId = null, ?int $toSourceId = null): array
    {
        $path = $this->resolvePath();

        if (! is_readable($path)) {
            throw new RuntimeException('Exercise library Excel file is missing or unreadable: '.$path);
        }

        $workbook = IOFactory::load($path);
        $sheet = $workbook->getActiveSheet();
        $matrix = $sheet->toArray(null, true, true, false);

        if ($matrix === []) {
            return [];
        }

        $header = array_map(
            static fn (mixed $cell): string => strtolower(trim((string) $cell)),
            $matrix[0] ?? [],
        );

        $index = [
            'exerciseid' => array_search('exerciseid', $header, true),
            'name' => array_search('name', $header, true),
            'bodypart' => array_search('bodypart', $header, true),
            'equipment' => array_search('equipment', $header, true),
            'target' => array_search('target', $header, true),
            'secondarymuscles' => array_search('secondarymuscles', $header, true),
            'instructions' => array_search('instructions', $header, true),
        ];

        if ($index['exerciseid'] === false || $index['name'] === false) {
            throw new RuntimeException('Exercise library Excel is missing required columns exerciseId and name.');
        }

        $rows = [];

        for ($i = 1, $count = count($matrix); $i < $count; $i++) {
            $raw = $matrix[$i];
            $sourceId = (int) ($raw[$index['exerciseid']] ?? 0);

            if ($sourceId <= 0) {
                continue;
            }

            if ($fromSourceId !== null && $sourceId < $fromSourceId) {
                continue;
            }

            if ($toSourceId !== null && $sourceId > $toSourceId) {
                continue;
            }

            $name = trim((string) ($raw[$index['name']] ?? ''));
            if ($name === '') {
                continue;
            }

            $rows[] = new ExerciseLibraryImportRowData(
                sourceExerciseId: $sourceId,
                name: $name,
                bodyPart: $this->nullableCell($raw, $index['bodypart']),
                equipment: $this->nullableCell($raw, $index['equipment']),
                target: $this->nullableCell($raw, $index['target']),
                secondaryMuscles: $this->nullableCell($raw, $index['secondarymuscles']),
                instructions: $this->nullableCell($raw, $index['instructions']),
            );
        }

        return $rows;
    }

    public function findBySourceId(int $sourceExerciseId): ?ExerciseLibraryImportRowData
    {
        foreach ($this->rows($sourceExerciseId, $sourceExerciseId) as $row) {
            return $row;
        }

        return null;
    }

    /**
     * @param  array<int, mixed>  $raw
     */
    private function nullableCell(array $raw, int|false $index): ?string
    {
        if ($index === false) {
            return null;
        }

        $value = $raw[$index] ?? null;
        if ($value === null) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function resolvePath(): string
    {
        if ($this->xlsxAbsolutePath !== null) {
            return $this->xlsxAbsolutePath;
        }

        return public_path(self::DEFAULT_XLSX_RELATIVE);
    }
}
