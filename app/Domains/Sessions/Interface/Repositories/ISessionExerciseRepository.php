<?php

declare(strict_types=1);

namespace App\Domains\Sessions\Interface\Repositories;

use App\Domains\Sessions\Models\SessionExercise;
use Illuminate\Database\Eloquent\Collection;

interface ISessionExerciseRepository
{
    /**
     * @return Collection<int, SessionExercise>
     */
    public function listForSession(int $sessionId): Collection;

    public function add(array $attributes): SessionExercise;

    public function update(SessionExercise $sessionExercise, array $attributes): SessionExercise;

    public function remove(SessionExercise $sessionExercise): void;

    public function findById(int $id): ?SessionExercise;
}
