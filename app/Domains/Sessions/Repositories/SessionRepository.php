<?php

declare(strict_types=1);

namespace App\Domains\Sessions\Repositories;

use App\Domains\Sessions\Interface\Repositories\ISessionRepository;
use App\Domains\Sessions\Models\WorkoutSession;
use Illuminate\Database\Eloquent\Collection;

class SessionRepository implements ISessionRepository
{
    public function listForCase(int $injuryId): Collection
    {
        $sessions = WorkoutSession::query()
            ->where('injury_id', $injuryId)
            ->orderByDesc('session_date')
            ->orderByDesc('id')
            ->get();

        $chronologicalOrdinals = WorkoutSession::query()
            ->where('injury_id', $injuryId)
            ->orderBy('session_date')
            ->orderBy('id')
            ->get(['id'])
            ->values()
            ->mapWithKeys(
                static fn (WorkoutSession $session, int $index): array => [
                    (int) $session->id => $index + 1,
                ],
            );

        $sessions->each(function (WorkoutSession $session) use ($chronologicalOrdinals): void {
            $session->setAttribute(
                'case_ordinal',
                (int) ($chronologicalOrdinals->get((int) $session->id) ?? 0),
            );
        });

        return $sessions;
    }

    /**
     * Full session rows for a case (encrypted notes included). Documents are never loaded.
     */
    public function listFullDetailsForCase(int $injuryId, ?int $limit = null): Collection
    {
        $query = WorkoutSession::query()
            ->with(['sessionExercises.exercise'])
            ->where('injury_id', $injuryId);

        if ($limit !== null) {
            $latestIds = WorkoutSession::query()
                ->where('injury_id', $injuryId)
                ->orderByDesc('session_date')
                ->orderByDesc('id')
                ->limit($limit)
                ->pluck('id');

            if ($latestIds->isEmpty()) {
                return new Collection;
            }

            $query->whereIn('id', $latestIds);
        }

        return $query
            ->orderBy('session_date')
            ->orderBy('id')
            ->get();
    }

    public function findById(int $id): ?WorkoutSession
    {
        return WorkoutSession::query()->find($id);
    }

    public function createForCase(array $attributes): WorkoutSession
    {
        return WorkoutSession::create($attributes);
    }

    public function updateSession(
        WorkoutSession $session,
        array $attributes
    ): WorkoutSession {
        $session->update($attributes);

        return $session->fresh();
    }

    public function deleteSession(WorkoutSession $session): void
    {
        $session->delete();
    }
}
