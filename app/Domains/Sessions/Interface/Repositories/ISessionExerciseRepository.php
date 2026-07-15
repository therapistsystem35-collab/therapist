<?php

declare(strict_types=1);

namespace App\Domains\Sessions\Interface\Repositories;

use App\Domains\Sessions\DTO\ListExerciseSessionUsageData;
use App\Domains\Sessions\Models\SessionExercise;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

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

    public function paginateForExerciseWithSessionContext(ListExerciseSessionUsageData $data): LengthAwarePaginator;

    /**
     * @return array{
     *     total: int,
     *     full_total: int,
     *     unique_patients: int,
     *     unique_sessions: int,
     *     earliest_date: string|null,
     *     latest_date: string|null,
     *     capped: bool,
     * }
     */
    public function statsForExerciseWithSessionContext(ListExerciseSessionUsageData $data): array;

    /**
     * @return list<array{user_id: int, label: string}>
     */
    public function therapistFilterOptionsForExercise(int $exerciseId): array;

    /**
     * @return list<array{user_id: int, label: string}>
     */
    public function patientFilterOptionsForPhysioExercise(int $exerciseId, int $therapistUserId): array;

    /**
     * @return list<array{injury_id: int, label: string}>
     */
    public function injuryFilterOptionsForPhysioExercise(int $exerciseId, int $therapistUserId): array;

    /**
     * Session usage for one exercise scoped to a physio therapist (injury.therapist_id).
     *
     * @return Collection<int, SessionExercise>
     */
    public function listForPhysioTherapistExerciseUsage(int $exerciseId, int $therapistUserId): Collection;
}
