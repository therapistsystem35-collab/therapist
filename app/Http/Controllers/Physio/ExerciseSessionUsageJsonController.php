<?php

declare(strict_types=1);

namespace App\Http\Controllers\Physio;

use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Presenters\PhysioExerciseSessionUsageRowPresenter;
use App\Domains\Sessions\DTO\ListExerciseSessionUsageData;
use App\Domains\Sessions\Interface\Repositories\ISessionExerciseRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class ExerciseSessionUsageJsonController
{
    private const int PER_PAGE = 25;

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

        $therapistUserId = (int) auth()->id();
        $page = max(1, min((int) $request->query('page', 1), self::MAX_PAGES));
        $data = $this->buildQueryData($exercise, $therapistUserId, $page, $request);

        $paginator = $repository->paginateForExerciseWithSessionContext($data);
        $rawStats = $repository->statsForExerciseWithSessionContext($data);

        $rows = $paginator->getCollection()
            ->map(static fn ($sessionExercise): array => PhysioExerciseSessionUsageRowPresenter::toArray($sessionExercise))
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
            'stats' => [
                'total' => (int) ($rawStats['total'] ?? 0),
                'unique_patients' => (int) ($rawStats['unique_patients'] ?? 0),
                'unique_sessions' => (int) ($rawStats['unique_sessions'] ?? 0),
                'date_from' => $rawStats['earliest_date'] ?? null,
                'date_to' => $rawStats['latest_date'] ?? null,
            ],
            'patient_filter_options' => $repository->patientFilterOptionsForPhysioExercise($exercise, $therapistUserId),
            'injury_filter_options' => $repository->injuryFilterOptionsForPhysioExercise($exercise, $therapistUserId),
        ]);
    }

    private function buildQueryData(
        int $exerciseId,
        int $therapistUserId,
        int $page,
        Request $request,
    ): ListExerciseSessionUsageData {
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
            injuryId: $this->positiveIntOrNull($request->query('injury_id')),
            datePreset: $datePreset,
            dateFrom: $dateFrom !== '' ? $dateFrom : null,
            dateTo: $dateTo !== '' ? $dateTo : null,
            injuryTherapistUserId: $therapistUserId,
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
