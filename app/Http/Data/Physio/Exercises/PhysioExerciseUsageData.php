<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Exercises;

use App\Http\Data\Shared\Exercises\ExerciseUsageOptionData;
use App\Http\Data\Shared\Exercises\ExerciseUsagePaginationData;
use Illuminate\Http\Request;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** GET /api/physio/exercises/{exercise}/usage: this therapist's sessions that used the exercise. */
#[MapOutputName(SnakeCaseMapper::class)]
final class PhysioExerciseUsageData extends Data
{
    /**
     * @param  list<PhysioExerciseUsageRowData>  $rows
     * @param  list<ExerciseUsageOptionData>  $patientFilterOptions
     * @param  list<ExerciseUsageOptionData>  $injuryFilterOptions
     */
    public function __construct(
        public bool $ok,
        public array $rows,
        public PhysioExerciseUsageStatsData $stats,
        public array $patientFilterOptions,
        public array $injuryFilterOptions,
        public ExerciseUsagePaginationData $pagination,
    ) {}

    /** @param  array<string, mixed>  $result  ListExerciseSessionUsageAction::execute() */
    public static function forResult(array $result, Request $request): self
    {
        return new self(
            ok: (bool) $result['ok'],
            rows: array_map(PhysioExerciseUsageRowData::forRow(...), $result['rows']),
            stats: PhysioExerciseUsageStatsData::from($result['stats']),
            patientFilterOptions: array_map(
                static fn (array $option): ExerciseUsageOptionData => ExerciseUsageOptionData::forId($request, 'patient_id', (int) $option['user_id'], (string) $option['label']),
                $result['patient_filter_options'] ?? [],
            ),
            injuryFilterOptions: array_map(
                static fn (array $option): ExerciseUsageOptionData => ExerciseUsageOptionData::forId($request, 'injury_id', (int) $option['injury_id'], (string) $option['label']),
                $result['injury_filter_options'] ?? [],
            ),
            pagination: ExerciseUsagePaginationData::forPage($result['page'], (bool) $result['capped'], (int) $result['full_total']),
        );
    }
}
