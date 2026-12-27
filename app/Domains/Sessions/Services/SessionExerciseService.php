<?php

declare(strict_types=1);

namespace App\Domains\Sessions\Services;

use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Support\CaseMutationGuard;
use App\Domains\Sessions\DTO\AddExerciseToSessionData;
use App\Domains\Sessions\Events\SessionExerciseRemoving;
use App\Domains\Sessions\Exceptions\InvalidSessionExerciseException;
use App\Domains\Sessions\Models\SessionExercise;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Sessions\Repositories\SessionExerciseRepository;
use App\Domains\Sessions\Support\SessionExerciseFieldGuard;
use Illuminate\Database\Eloquent\Collection;

class SessionExerciseService
{
    public function __construct(
        private readonly SessionExerciseRepository $sessionExerciseRepository,
    ) {}

    /**
     * @return Collection<int, SessionExercise>
     */
    public function listForSession(int $sessionId): Collection
    {
        return $this->sessionExerciseRepository->listForSession($sessionId);
    }

    public function add(AddExerciseToSessionData $data): SessionExercise
    {
        $this->assertCaseOpenForSession($data->sessionId);

        $this->assertValidExercisePayload(
            $data->sets,
            $data->reps,
            $data->weight,
            $data->durationSeconds,
            $data->timesPerDay,
            $data->daysPerWeek,
            $data->side,
        );

        $this->assertNoDuplicateExercise($data->sessionId, $data->exerciseId);

        return $this->sessionExerciseRepository->add([
            'session_id' => $data->sessionId,
            'exercise_id' => $data->exerciseId,
            'sets' => $data->sets,
            'reps' => $data->reps,
            'weight' => $data->weight,
            'duration_seconds' => $data->durationSeconds,
            'times_per_day' => $data->timesPerDay,
            'days_per_week' => $data->daysPerWeek,
            'side' => $data->side,
            'eequipment' => $data->equipment,
            'notes' => $data->notes,
            'is_homework' => $data->isHomework ?? true,
        ]);
    }

    public function update(
        SessionExercise $sessionExercise,
        AddExerciseToSessionData $data
    ): SessionExercise {
        $this->assertCaseOpenForSession($data->sessionId);

        $this->assertValidExercisePayload(
            $data->sets,
            $data->reps,
            $data->weight,
            $data->durationSeconds,
            $data->timesPerDay,
            $data->daysPerWeek,
            $data->side,
        );

        if ((int) $sessionExercise->exercise_id !== $data->exerciseId) {
            $this->assertNoDuplicateExercise($data->sessionId, $data->exerciseId);
        }

        return $this->sessionExerciseRepository->update($sessionExercise, [
            'exercise_id' => $data->exerciseId,
            'sets' => $data->sets,
            'reps' => $data->reps,
            'weight' => $data->weight,
            'duration_seconds' => $data->durationSeconds,
            'times_per_day' => $data->timesPerDay,
            'days_per_week' => $data->daysPerWeek,
            'side' => $data->side,
            'eequipment' => $data->equipment,
            'notes' => $data->notes,
            'is_homework' => $data->isHomework ?? (bool) $sessionExercise->is_homework,
        ]);
    }

    public function remove(SessionExercise $sessionExercise): void
    {
        $this->assertCaseOpenForSession((int) $sessionExercise->session_id);

        // Listeners clear what hangs off the row (the printed Play animation link) before it goes.
        event(new SessionExerciseRemoving((int) $sessionExercise->getKey()));
        $this->sessionExerciseRepository->remove($sessionExercise);
    }

    public function findById(int $id): ?SessionExercise
    {
        return $this->sessionExerciseRepository->findById($id);
    }

    private function assertValidExercisePayload(
        ?int $sets,
        ?int $reps,
        ?float $weight,
        ?int $durationSeconds,
        ?int $timesPerDay,
        ?int $daysPerWeek,
        ?string $side,
    ): void {
        SessionExerciseFieldGuard::assertBounds($sets, $reps, $weight, $durationSeconds, $timesPerDay, $daysPerWeek, $side);
    }

    private function assertNoDuplicateExercise(int $sessionId, int $exerciseId): void
    {
        $exists = SessionExercise::query()
            ->where('session_id', $sessionId)
            ->where('exercise_id', $exerciseId)
            ->exists();

        if ($exists) {
            throw new InvalidSessionExerciseException('This exercise is already assigned to the session.');
        }
    }

    private function assertCaseOpenForSession(int $sessionId): void
    {
        $session = WorkoutSession::query()->find($sessionId);

        if ($session === null) {
            throw new InvalidSessionExerciseException('Session not found.');
        }

        $case = Injury::query()->find((int) $session->injury_id);

        if ($case === null) {
            throw new InvalidSessionExerciseException('Case not found for session.');
        }

        CaseMutationGuard::assertOpen($case, 'Cannot modify exercises on a closed case.');
    }
}
