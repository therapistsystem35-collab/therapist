<?php

declare(strict_types=1);

namespace App\Http\Controllers\Exercises;

use App\Domains\Exercises\Actions\ListExerciseLibraryAction;
use App\Domains\Exercises\DTO\ExerciseLibraryQueryData;
use App\Domains\Exercises\DTO\ListExerciseLibraryData;
use App\Domains\Exercises\Enums\ExerciseApiPanel;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Support\ExerciseApiRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Single exercise-library JSON surface for Admin and Physio (panel via route default).
 */
final class ExerciseLibraryJsonController
{
    public function __invoke(
        Request $request,
        ListExerciseLibraryAction $action,
        string $panel = 'physio',
    ): JsonResponse {
        Gate::authorize('viewAny', Exercise::class);

        $apiPanel = ExerciseApiPanel::from($panel);

        $query = match ($apiPanel) {
            ExerciseApiPanel::Admin => new ExerciseLibraryQueryData(
                page: max(1, (int) $request->query('page', 1)),
                perPage: max(1, min(100, (int) $request->query('per_page', ExerciseLibraryQueryData::DEFAULT_PER_PAGE))),
                search: trim((string) $request->query('q', $request->query('search', ''))),
                bodyArea: trim((string) $request->query('body_area', '')),
                targetMuscle: trim((string) $request->query('target_muscle', '')),
                difficulty: trim((string) $request->query('difficulty', '')),
                sort: ExerciseApiRequest::normalizeChoice(
                    (string) $request->query('sort', 'name'),
                    ['name', 'difficulty', 'recent'],
                ),
                activeStatus: ExerciseApiRequest::normalizeChoice(
                    (string) $request->query('active_status', $request->query('active_filter', 'all')),
                    ['all', 'active', 'inactive'],
                ),
                defaultFilter: ExerciseApiRequest::normalizeChoice(
                    (string) $request->query('default_filter', 'all'),
                    ['all', 'default', 'custom'],
                ),
            ),
            ExerciseApiPanel::Physio => new ExerciseLibraryQueryData(
                page: max(1, (int) $request->query('page', 1)),
                perPage: max(1, min(100, (int) $request->query('per_page', ExerciseLibraryQueryData::DEFAULT_PER_PAGE))),
                search: trim((string) $request->query('q', '')),
                bodyArea: trim((string) $request->query('body_area', '')),
                targetMuscle: trim((string) $request->query('target_muscle', '')),
                difficulty: trim((string) $request->query('difficulty', '')),
                sort: ExerciseApiRequest::normalizeChoice(
                    (string) $request->query('sort', 'name'),
                    ['name', 'difficulty', 'recent'],
                ),
                librarySource: ExerciseApiRequest::normalizeChoice(
                    (string) $request->query('library_source', 'all'),
                    ['all', 'default', 'mine'],
                ),
                activeStatus: ExerciseApiRequest::normalizeChoice(
                    (string) $request->query('active_status', 'all'),
                    ['all', 'active', 'inactive'],
                ),
            ),
        };

        $therapistUserId = $apiPanel === ExerciseApiPanel::Physio ? (int) auth()->id() : null;

        $includeStats = $request->boolean('with_stats')
            || ($query->page === 1 && ! $query->hasListFilters());

        return response()->json($action->execute(new ListExerciseLibraryData(
            panel: $apiPanel,
            query: $query,
            therapistUserId: $therapistUserId,
            includeStats: $includeStats,
        )));
    }
}
