<?php

declare(strict_types=1);

namespace App\Domains\Sessions\Interface\Services;

use App\Domains\Sessions\DTO\CreateSessionData;
use App\Domains\Sessions\DTO\UpdateSessionData;
use App\Domains\Sessions\Models\WorkoutSession;
use Illuminate\Database\Eloquent\Collection;

interface ISessionService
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

    public function createForCase(CreateSessionData $data): WorkoutSession;

    public function updateSession(
        WorkoutSession $session,
        UpdateSessionData $data
    ): WorkoutSession;

    public function deleteSession(WorkoutSession $session): void;
}
