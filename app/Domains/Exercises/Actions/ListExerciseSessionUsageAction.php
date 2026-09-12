<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Actions;

use App\Domains\Exercises\DTO\ListExerciseSessionUsagePayloadData;
use App\Domains\Exercises\Enums\ExerciseApiPanel;
use App\Domains\Exercises\Presenters\AdminExerciseSessionUsageRowPresenter;
use App\Domains\Exercises\Presenters\AdminExerciseSessionUsageStatsPresenter;
use App\Domains\Exercises\Presenters\PhysioExerciseSessionUsageRowPresenter;
use App\Domains\Sessions\Interface\Repositories\ISessionExerciseRepository;
use App\Domains\Sessions\Models\SessionExercise;

final class ListExerciseSessionUsageAction
{
    public function __construct(
        private readonly ISessionExerciseRepository $sessionExerciseRepository,
    ) {}

    /**
     * @return array{
     *     ok: true,
     *     rows: list<array<string, mixed>>,
     *     pagination: array<string, mixed>,
     *     stats: array<string, mixed>,
     *     therapist_filter_options?: list<array<string, mixed>>,
     *     patient_filter_options?: list<array<string, mixed>>,
     *     injury_filter_options?: list<array<string, mixed>>
     * }
     */
    public function execute(ListExerciseSessionUsagePayloadData $data): array
    {
        $query = $data->query;

        if ($data->panel === ExerciseApiPanel::Physio && ($query->injuryTherapistUserId === null || $query->injuryTherapistUserId < 1)) {
            throw new \InvalidArgumentException('Physio session usage requires injuryTherapistUserId scoping.');
        }

        $paginator = $this->sessionExerciseRepository->paginateForExerciseWithSessionContext($query);
        $rawStats = $this->sessionExerciseRepository->statsForExerciseWithSessionContext($query);

        $rows = $paginator->getCollection()
            ->map(static function (SessionExercise $sessionExercise) use ($data): array {
                return match ($data->panel) {
                    ExerciseApiPanel::Admin => AdminExerciseSessionUsageRowPresenter::toArray($sessionExercise),
                    ExerciseApiPanel::Physio => PhysioExerciseSessionUsageRowPresenter::toArray($sessionExercise),
                };
            })
            ->values()
            ->all();

        $response = [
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
            'stats' => match ($data->panel) {
                ExerciseApiPanel::Admin => AdminExerciseSessionUsageStatsPresenter::toArray($rawStats),
                ExerciseApiPanel::Physio => [
                    'total' => (int) ($rawStats['total'] ?? 0),
                    'unique_patients' => (int) ($rawStats['unique_patients'] ?? 0),
                    'unique_sessions' => (int) ($rawStats['unique_sessions'] ?? 0),
                    'date_from' => $rawStats['earliest_date'] ?? null,
                    'date_to' => $rawStats['latest_date'] ?? null,
                ],
            },
        ];

        if ($data->panel === ExerciseApiPanel::Admin) {
            $response['therapist_filter_options'] = $this->sessionExerciseRepository
                ->therapistFilterOptionsForExercise($query->exerciseId);

            return $response;
        }

        $therapistUserId = (int) $query->injuryTherapistUserId;
        $response['patient_filter_options'] = $this->sessionExerciseRepository
            ->patientFilterOptionsForPhysioExercise($query->exerciseId, $therapistUserId);
        $response['injury_filter_options'] = $this->sessionExerciseRepository
            ->injuryFilterOptionsForPhysioExercise($query->exerciseId, $therapistUserId);

        return $response;
    }
}
