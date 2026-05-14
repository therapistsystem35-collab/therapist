<?php

declare(strict_types=1);

namespace App\Domains\Sessions\Services;

use App\Domains\Sessions\DTO\AddExerciseToSessionData;
use App\Domains\Sessions\Interface\Repositories\ISessionExerciseRepository;
use App\Domains\Sessions\Interface\Services\ISessionExerciseService;
use App\Domains\Sessions\Models\SessionExercise;
use Illuminate\Database\Eloquent\Collection;

class SessionExerciseService implements ISessionExerciseService
{
    public function __construct(
        private readonly ISessionExerciseRepository $sessionExerciseRepository,
    ) {}

    public function listForSession(int $sessionId): Collection
    {
        return $this->sessionExerciseRepository->listForSession($sessionId);
    }

    public function add(AddExerciseToSessionData $data): SessionExercise
    {
        return $this->sessionExerciseRepository->add([
            'session_id' => $data->sessionId,
            'exercise_id' => $data->exerciseId,
            'sets' => $data->sets,
            'reps' => $data->reps,
            'weight' => $data->weight,
            'duration_seconds' => $data->durationSeconds,
            'eequipment' => $data->equipment,
            'notes' => $data->notes,
        ]);
    }

    public function update(
        SessionExercise $sessionExercise,
        AddExerciseToSessionData $data
    ): SessionExercise {
        return $this->sessionExerciseRepository->update($sessionExercise, [
            'exercise_id' => $data->exerciseId,
            'sets' => $data->sets,
            'reps' => $data->reps,
            'weight' => $data->weight,
            'duration_seconds' => $data->durationSeconds,
            'eequipment' => $data->equipment,
            'notes' => $data->notes,
        ]);
    }

    public function remove(SessionExercise $sessionExercise): void
    {
        $this->sessionExerciseRepository->remove($sessionExercise);
    }

    public function findById(int $id): ?SessionExercise
    {
        return $this->sessionExerciseRepository->findById($id);
    }
}
