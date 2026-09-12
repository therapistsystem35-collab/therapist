<?php

declare(strict_types=1);

namespace App\Domains\Sessions\Interface\Repositories;

use App\Domains\Sessions\Models\WorkoutSession;
use Illuminate\Database\Eloquent\Collection;

interface ISessionRepository
{
    /**
     * @return Collection<int, WorkoutSession>
     */
    public function listForCase(int $injuryId): Collection;

    public function findById(int $id): ?WorkoutSession;

    /**
     * @return Collection<int, WorkoutSession>
     */
    public function findDaySessionsForPatient(
        int $therapistId,
        int $patientUserId,
        string $date,
    ): Collection;

    public function findLastSessionForPatient(int $patientUserId): ?WorkoutSession;

    public function sessionBelongsToCase(int $sessionId, int $injuryId): bool;

    public function createForCase(array $attributes): WorkoutSession;

    public function updateSession(
        WorkoutSession $session,
        array $attributes
    ): WorkoutSession;

    public function deleteSession(WorkoutSession $session): void;
}
