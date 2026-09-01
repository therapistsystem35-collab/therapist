<?php

declare(strict_types=1);

namespace App\Http\Controllers\Physio;

use App\Domains\Exercises\DTO\ExerciseLibraryQueryData;
use App\Domains\Exercises\Interface\Repositories\IExerciseRepository;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Presenters\ExerciseLibraryRowPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ExerciseLibraryJsonController
{
    public function __invoke(Request $request, IExerciseRepository $exerciseRepository): JsonResponse
    {
        Gate::authorize('viewAny', Exercise::class);

        $therapistUserId = (int) auth()->id();

        $query = new ExerciseLibraryQueryData(
            page: max(1, (int) $request->query('page', 1)),
            perPage: max(1, min(100, (int) $request->query('per_page', ExerciseLibraryQueryData::DEFAULT_PER_PAGE))),
            search: trim((string) $request->query('q', '')),
            bodyArea: trim((string) $request->query('body_area', '')),
            difficulty: trim((string) $request->query('difficulty', '')),
            librarySource: $this->normalizeChoice((string) $request->query('library_source', 'all'), ['all', 'default', 'mine']),
            activeStatus: $this->normalizeChoice((string) $request->query('active_status', 'all'), ['all', 'active', 'inactive']),
        );

        $paginator = $exerciseRepository->paginateForPhysioTherapist($therapistUserId, $query);

        $rows = $paginator
            ->getCollection()
            ->map(static fn (Exercise $exercise): array => ExerciseLibraryRowPresenter::toPhysioLibraryArray($exercise, $therapistUserId))
            ->values()
            ->all();

        $includeStats = $request->boolean('with_stats')
            || ($query->page === 1 && ! $query->hasListFilters());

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

        if ($includeStats) {
            $response['stats'] = $exerciseRepository->physioLibraryStats($therapistUserId);
        }

        return response()->json($response);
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
