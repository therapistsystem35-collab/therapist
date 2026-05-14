<?php

declare(strict_types=1);

namespace App\Domains\Sessions\Repositories;

use App\Domains\Sessions\Interface\Repositories\ISessionExerciseRepository;
use App\Domains\Sessions\Models\SessionExercise;
use Illuminate\Database\Eloquent\Collection;

class SessionExerciseRepository implements ISessionExerciseRepository
{
    public function listForSession(int $sessionId): Collection
    {
        return SessionExercise::query()
            ->where('session_id', $sessionId)
            ->with('exercise')
            ->orderBy('id')
            ->get();
    }

    public function add(array $attributes): SessionExercise
    {
        return SessionExercise::create($attributes);
    }

    public function update(SessionExercise $sessionExercise, array $attributes): SessionExercise
    {
        $sessionExercise->update($attributes);

        return $sessionExercise->fresh();
    }

    public function remove(SessionExercise $sessionExercise): void
    {
        $sessionExercise->delete();
    }

    public function findById(int $id): ?SessionExercise
    {
        return SessionExercise::query()->find($id);
    }
}
