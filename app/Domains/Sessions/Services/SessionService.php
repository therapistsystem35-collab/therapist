<?php

declare(strict_types=1);

namespace App\Domains\Sessions\Services;

use App\Domains\Sessions\DTO\CreateSessionData;
use App\Domains\Sessions\DTO\UpdateSessionData;
use App\Domains\Sessions\Interface\Repositories\ISessionRepository;
use App\Domains\Sessions\Interface\Services\ISessionService;
use App\Domains\Sessions\Models\WorkoutSession;
use Illuminate\Database\Eloquent\Collection;

class SessionService implements ISessionService
{
    public function __construct(
        private readonly ISessionRepository $sessionRepository,
    ) {}

    public function listForCase(int $injuryId): Collection
    {
        return $this->sessionRepository->listForCase($injuryId);
    }

    public function findById(int $id): ?WorkoutSession
    {
        return $this->sessionRepository->findById($id);
    }

    public function createForCase(CreateSessionData $data): WorkoutSession
    {
        return $this->sessionRepository->createForCase([
            'injury_id' => $data->injuryId,
            'therapist_id' => $data->therapistId,
            'session_date' => $data->sessionDate,
            'duration_minutes' => $data->durationMinutes,
            'pain_level_before' => $data->painLevelBefore,
            'pain_level_after' => $data->painLevelAfter,
            'progression_evaluation' => $data->progressionEvaluation,
            'notes' => $data->notes,
        ]);
    }

    public function updateSession(
        WorkoutSession $session,
        UpdateSessionData $data
    ): WorkoutSession {
        return $this->sessionRepository->updateSession($session, [
            'session_date' => $data->sessionDate,
            'duration_minutes' => $data->durationMinutes,
            'pain_level_before' => $data->painLevelBefore,
            'pain_level_after' => $data->painLevelAfter,
            'progression_evaluation' => $data->progressionEvaluation,
            'notes' => $data->notes,
        ]);
    }

    public function deleteSession(WorkoutSession $session): void
    {
        $this->sessionRepository->deleteSession($session);
    }
}
