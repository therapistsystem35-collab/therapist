<?php

declare(strict_types=1);

namespace App\Http\Controllers\Exercises;

use App\Domains\Exercises\Actions\ListExerciseSessionUsageAction;
use App\Domains\Exercises\DTO\ListExerciseSessionUsagePayloadData;
use App\Domains\Exercises\Enums\ExerciseApiPanel;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Support\ExerciseApiRequest;
use App\Domains\Sessions\DTO\ListExerciseSessionUsageData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Single exercise session-usage JSON surface for Admin and Physio (panel via route default).
 */
final class ExerciseSessionUsageJsonController
{
    private const int ADMIN_PER_PAGE = 50;

    private const int PHYSIO_PER_PAGE = 25;

    private const int MAX_PAGES = 100;

    public function __invoke(
        Request $request,
        int $exercise,
        ListExerciseSessionUsageAction $action,
        string $panel = 'physio',
    ): JsonResponse {
        $model = Exercise::query()->find($exercise);

        if ($model === null) {
            return response()->json(['ok' => false, 'error' => 'Exercise not found.'], 404);
        }

        Gate::authorize('view', $model);

        $apiPanel = ExerciseApiPanel::from($panel);
        $page = max(1, min((int) $request->query('page', 1), self::MAX_PAGES));
        $query = $this->buildQueryData($apiPanel, $exercise, $page, $request);

        return response()->json($action->execute(new ListExerciseSessionUsagePayloadData(
            panel: $apiPanel,
            query: $query,
        )));
    }

    private function buildQueryData(
        ExerciseApiPanel $panel,
        int $exerciseId,
        int $page,
        Request $request,
    ): ListExerciseSessionUsageData {
        $search = trim((string) $request->query('search', ''));
        $dateFrom = trim((string) $request->query('date_from', ''));
        $dateTo = trim((string) $request->query('date_to', ''));

        return match ($panel) {
            ExerciseApiPanel::Admin => new ListExerciseSessionUsageData(
                exerciseId: $exerciseId,
                page: $page,
                perPage: self::ADMIN_PER_PAGE,
                maxPages: self::MAX_PAGES,
                search: $search !== '' ? $search : null,
                patientUserId: ExerciseApiRequest::positiveIntOrNull($request->query('patient_user_id')),
                therapistId: ExerciseApiRequest::positiveIntOrNull($request->query('therapist_id')),
                injuryId: ExerciseApiRequest::positiveIntOrNull($request->query('injury_id')),
                sessionId: ExerciseApiRequest::positiveIntOrNull($request->query('session_id')),
                sessionExerciseId: ExerciseApiRequest::positiveIntOrNull($request->query('session_exercise_id')),
                datePreset: ExerciseApiRequest::datePreset($request->query('date_preset', 'all')),
                dateFrom: $dateFrom !== '' ? $dateFrom : null,
                dateTo: $dateTo !== '' ? $dateTo : null,
            ),
            ExerciseApiPanel::Physio => new ListExerciseSessionUsageData(
                exerciseId: $exerciseId,
                page: $page,
                perPage: self::PHYSIO_PER_PAGE,
                maxPages: self::MAX_PAGES,
                search: $search !== '' ? $search : null,
                patientUserId: ExerciseApiRequest::positiveIntOrNull($request->query('patient_user_id')),
                injuryId: ExerciseApiRequest::positiveIntOrNull($request->query('injury_id')),
                datePreset: ExerciseApiRequest::datePreset($request->query('date_preset', 'all')),
                dateFrom: $dateFrom !== '' ? $dateFrom : null,
                dateTo: $dateTo !== '' ? $dateTo : null,
                injuryTherapistUserId: (int) auth()->id(),
            ),
        };
    }
}
