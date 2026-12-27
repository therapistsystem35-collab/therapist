<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Exercises;

use App\Http\Data\Shared\Exercises\ExerciseUsageOptionData;
use App\Http\Data\Shared\Exercises\ExerciseUsagePaginationData;
use Illuminate\Http\Request;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** GET /api/admin/exercises/{exercise}/usage: the sessions that used the exercise. */
#[MapOutputName(SnakeCaseMapper::class)]
final class AdminExerciseUsageData extends Data
{
    /**
     * @param  list<AdminExerciseUsageRowData>  $rows
     * @param  list<ExerciseUsageOptionData>  $therapistFilterOptions
     */
    public function __construct(
        public bool $ok,
        public array $rows,
        public AdminExerciseUsageStatsData $stats,
        public array $therapistFilterOptions,
        public ExerciseUsagePaginationData $pagination,
    ) {}

    /** @param  array<string, mixed>  $result  ListExerciseSessionUsageAction::execute() */
    public static function forResult(array $result, Request $request): self
    {
        return new self(
            ok: (bool) $result['ok'],
            rows: array_map(static fn (array $row): AdminExerciseUsageRowData => new AdminExerciseUsageRowData($row['patient_user_id'] ?? null, (string) $row['therapist_name'], $row['date']), $result['rows']),
            stats: AdminExerciseUsageStatsData::from($result['stats']),
            therapistFilterOptions: array_map(
                static fn (array $option): ExerciseUsageOptionData => ExerciseUsageOptionData::forId($request, 'therapist_id', (int) $option['user_id'], (string) $option['label']),
                $result['therapist_filter_options'] ?? [],
            ),
            pagination: ExerciseUsagePaginationData::forPage($result['page'], (bool) $result['capped'], (int) $result['full_total']),
        );
    }
}
