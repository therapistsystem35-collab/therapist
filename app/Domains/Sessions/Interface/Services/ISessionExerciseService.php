<?php

declare(strict_types=1);

namespace App\Domains\Sessions\Interface\Services;

use App\Domains\Sessions\DTO\AddExerciseToSessionData;
use App\Domains\Sessions\Models\SessionExercise;
use Illuminate\Database\Eloquent\Collection;

interface ISessionExerciseService
{
    /**
     * @return Collection<int, SessionExercise>
     */
    public function listForSession(int $sessionId): Collection;

    public function add(AddExerciseToSessionData $data): SessionExercise;

    public function update(SessionExercise $sessionExercise, AddExerciseToSessionData $data): SessionExercise;

    public function remove(SessionExercise $sessionExercise): void;

    public function findById(int $id): ?SessionExercise;
}
