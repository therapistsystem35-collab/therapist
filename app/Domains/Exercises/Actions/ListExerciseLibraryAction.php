<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Actions;

use App\Domains\Exercises\DTO\ListExerciseLibraryData;
use App\Domains\Exercises\Enums\ExerciseApiPanel;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Presenters\ExerciseLibraryRowPresenter;
use App\Domains\Exercises\Repositories\ExerciseRepository;
use App\Domains\Exercises\Support\ExerciseBodyAreas;
use App\Domains\Exercises\Support\ExerciseDifficultyLevels;
use App\Domains\Exercises\Support\ExerciseTargetMuscles;
use InvalidArgumentException;

final class ListExerciseLibraryAction
{
    public function __construct(
        private readonly ExerciseRepository $exerciseRepository,
    ) {}

    /**
     * @return array{
     *     data: list<array<string, mixed>>,
     *     meta: array{current_page: int, last_page: int, per_page: int, total: int, has_more: bool},
     *     stats?: array<string, mixed>,
     *     filterOptions?: array{body_areas: list<string>, difficulties: list<string>, target_muscles: list<string>, target_muscles_by_body_area?: array<string, list<string>>}
     * }
     */
    public function execute(ListExerciseLibraryData $data): array
    {
        if ($data->panel === ExerciseApiPanel::Physio && ($data->therapistUserId === null || $data->therapistUserId < 1)) {
            throw new InvalidArgumentException('Physio exercise library requires a therapist user id.');
        }

        $paginator = match ($data->panel) {
            ExerciseApiPanel::Admin => $this->exerciseRepository->paginateForAdminCardList($data->query),
            ExerciseApiPanel::Physio => $this->exerciseRepository->paginateForPhysioTherapist(
                (int) $data->therapistUserId,
                $data->query,
            ),
        };

        $therapistUserId = (int) ($data->therapistUserId ?? 0);

        $rows = $paginator
            ->getCollection()
            ->map(static function (Exercise $exercise) use ($data, $therapistUserId): array {
                return match ($data->panel) {
                    ExerciseApiPanel::Admin => ExerciseLibraryRowPresenter::toAdminLibraryArray($exercise),
                    ExerciseApiPanel::Physio => ExerciseLibraryRowPresenter::toPhysioLibraryArray($exercise, $therapistUserId),
                };
            })
            ->values()
            ->all();

        $response = [
            'data' => $rows,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'has_more' => $paginator->hasMorePages(),
            ],
        ];

        if ($data->panel === ExerciseApiPanel::Admin) {
            if ($data->includeStats) {
                $response['stats'] = $this->exerciseRepository->adminLibraryStats();
            }
            $response['filterOptions'] = [
                'body_areas' => ExerciseBodyAreas::values(),
                'difficulties' => ExerciseDifficultyLevels::values(),
                'target_muscles' => ExerciseTargetMuscles::values(),
            ];

            return $response;
        }

        if ($data->includeStats) {
            $response['stats'] = $this->exerciseRepository->physioLibraryStats($therapistUserId);
        }

        $response['filterOptions'] = [
            'body_areas' => ExerciseBodyAreas::values(),
            'difficulties' => ExerciseDifficultyLevels::values(),
            'target_muscles' => ExerciseTargetMuscles::values(),
            'target_muscles_by_body_area' => $this->exerciseRepository->physioTargetMuscleMap(
                $therapistUserId,
                $data->query->activeStatus,
            ),
        ];

        return $response;
    }
}
