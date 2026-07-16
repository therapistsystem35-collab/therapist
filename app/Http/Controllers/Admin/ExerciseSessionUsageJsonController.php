<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Presenters\AdminExerciseSessionUsageRowPresenter;
use App\Domains\Exercises\Presenters\AdminExerciseSessionUsageStatsPresenter;
use App\Domains\Sessions\DTO\ListExerciseSessionUsageData;
use App\Domains\Sessions\Interface\Repositories\ISessionExerciseRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class ExerciseSessionUsageJsonController
{
    private const int PER_PAGE = 50;

    private const int MAX_PAGES = 100;

    public function __invoke(
        Request $request,
        int $exercise,
        ISessionExerciseRepository $repository,
    ): JsonResponse {
        $model = Exercise::query()->find($exercise);

        if ($model === null) {
            return response()->json(['ok' => false, 'error' => 'Exercise not found.'], 404);
        }

        Gate::authorize('view', $model);

        $page = max(1, min((int) $request->query('page', 1), self::MAX_PAGES));
        $data = $this->buildQueryData($exercise, $page, $request);

        $paginator = $repository->paginateForExerciseWithSessionContext($data);
        $rawStats = $repository->statsForExerciseWithSessionContext($data);

        $rows = $paginator->getCollection()
            ->map(static fn ($sessionExercise): array => AdminExerciseSessionUsageRowPresenter::toArray($sessionExercise))
            ->values()
            ->all();

        return response()->json([
            'ok' => true,
            'rows' => $rows,
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'from' => $paginator->firstItem() ?? 0,
                'to' => $paginator->lastItem() ?? 0,
                'has_more_pages' => $paginator->hasMorePages(),
                'capped' => (bool) ($rawStats['capped'] ?? false),
                'full_total' => (int) ($rawStats['full_total'] ?? $paginator->total()),
            ],
            'stats' => AdminExerciseSessionUsageStatsPresenter::toArray($rawStats),
            'therapist_filter_options' => $repository->therapistFilterOptionsForExercise($exercise),
        ]);
    }

    private function buildQueryData(int $exerciseId, int $page, Request $request): ListExerciseSessionUsageData
    {
        $search = trim((string) $request->query('search', ''));
        $datePreset = trim((string) $request->query('date_preset', 'all'));
        if (! in_array($datePreset, ['all', '7d', '30d', '90d', 'custom'], true)) {
            $datePreset = 'all';
        }

        $dateFrom = trim((string) $request->query('date_from', ''));
        $dateTo = trim((string) $request->query('date_to', ''));

        return new ListExerciseSessionUsageData(
            exerciseId: $exerciseId,
            page: $page,
            perPage: self::PER_PAGE,
            maxPages: self::MAX_PAGES,
            search: $search !== '' ? $search : null,
            patientUserId: $this->positiveIntOrNull($request->query('patient_user_id')),
            therapistId: $this->positiveIntOrNull($request->query('therapist_id')),
            injuryId: $this->positiveIntOrNull($request->query('injury_id')),
            sessionId: $this->positiveIntOrNull($request->query('session_id')),
            sessionExerciseId: $this->positiveIntOrNull($request->query('session_exercise_id')),
            datePreset: $datePreset,
            dateFrom: $dateFrom !== '' ? $dateFrom : null,
            dateTo: $dateTo !== '' ? $dateTo : null,
        );
    }

    private function positiveIntOrNull(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        $int = (int) $value;

        return $int > 0 ? $int : null;
    }
}
