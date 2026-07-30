<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Interface\Repositories;

use App\Domains\Exercises\DTO\ExerciseLibraryQueryData;
use App\Domains\Exercises\Models\Exercise;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

interface IExerciseRepository
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): Exercise;

    public function findById(int $id): ?Exercise;

    public function findByIdForUpdate(int $id): ?Exercise;

    public function update(Exercise $exercise, array $attributes): Exercise;

    public function delete(Exercise $exercise): void;

    public function isReferencedBySessionExercise(int $exerciseId): bool;

    public function allOrderedByName(): Collection;

    /**
     * Physio library: active default stock exercises plus this therapist's custom exercises (any status).
     *
     * @return Collection<int, Exercise>
     */
    public function listForPhysioTherapistOrderedByName(int $therapistUserId): Collection;

    /**
     * Paginated physio library (defaults + own), with optional search/filters.
     *
     * @return LengthAwarePaginator<int, Exercise>
     */
    public function paginateForPhysioTherapist(int $therapistUserId, ExerciseLibraryQueryData $query): LengthAwarePaginator;

    /**
     * Aggregates for the physio exercises overview.
     *
     * @return array{
     *     total: int,
     *     defaultLibrary: int,
     *     myCustom: int,
     *     myActive: int,
     *     myInactive: int,
     * }
     */
    public function physioLibraryStats(int $therapistUserId): array;

    /**
     * Aggregates for the admin exercises overview (read-only reporting).
     *
     * @return array{
     *     total: int,
     *     active: int,
     *     inactive: int,
     *     default_library: int,
     *     with_images: int,
     * }
     */
    public function adminLibraryStats(): array;

    /**
     * Full library rows for admin cards, ordered by name, with image counts.
     *
     * @return Collection<int, Exercise>
     *
     * @deprecated Prefer paginateForAdminCardList() for list UIs.
     */
    public function allForAdminCardListOrderedByName(): Collection;

    /**
     * Paginated admin library cards with optional search/filters.
     *
     * @return LengthAwarePaginator<int, Exercise>
     */
    public function paginateForAdminCardList(ExerciseLibraryQueryData $query): LengthAwarePaginator;
}
