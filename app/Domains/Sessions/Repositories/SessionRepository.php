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
