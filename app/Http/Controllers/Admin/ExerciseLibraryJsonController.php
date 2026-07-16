<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domains\Exercises\DTO\ExerciseLibraryQueryData;
use App\Domains\Exercises\Interface\Repositories\IExerciseRepository;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Presenters\ExerciseLibraryRowPresenter;
use App\Domains\Exercises\Support\ExerciseBodyAreas;
use App\Domains\Exercises\Support\ExerciseDifficultyLevels;
use App\Domains\Exercises\Support\ExerciseTargetMuscles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class ExerciseLibraryJsonController
{
    public function __invoke(Request $request, IExerciseRepository $exerciseRepository): JsonResponse
    {
        Gate::authorize('viewAny', Exercise::class);

        $query = new ExerciseLibraryQueryData(
            page: max(1, (int) $request->query('page', 1)),
            perPage: max(1, min(100, (int) $request->query('per_page', ExerciseLibraryQueryData::DEFAULT_PER_PAGE))),
            search: trim((string) $request->query('q', $request->query('search', ''))),
            bodyArea: trim((string) $request->query('body_area', '')),
            difficulty: trim((string) $request->query('difficulty', '')),
            activeStatus: $this->normalizeChoice(
                (string) $request->query('active_status', $request->query('active_filter', 'all')),
                ['all', 'active', 'inactive'],
            ),
            defaultFilter: $this->normalizeChoice(
                (string) $request->query('default_filter', 'all'),
                ['all', 'default', 'custom'],
            ),
        );

        $paginator = $exerciseRepository->paginateForAdminCardList($query);

        $rows = $paginator
            ->getCollection()
            ->map(static fn (Exercise $exercise): array => ExerciseLibraryRowPresenter::toAdminLibraryArray($exercise))
            ->values()
            ->all();

        return response()->json([
            'data' => $rows,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'has_more' => $paginator->hasMorePages(),
            ],
            'stats' => $exerciseRepository->adminLibraryStats(),
            'filterOptions' => [
                'body_areas' => ExerciseBodyAreas::values(),
                'difficulties' => ExerciseDifficultyLevels::values(),
                'target_muscles' => ExerciseTargetMuscles::values(),
            ],
        ]);
    }

    /**
     * @param  list<string>  $allowed
     */
    private function normalizeChoice(string $value, array $allowed): string
    {
        $value = trim($value);

        return in_array($value, $allowed, true) ? $value : $allowed[0];
    }
}
