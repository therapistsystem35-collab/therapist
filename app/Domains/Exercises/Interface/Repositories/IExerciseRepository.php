<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Interface\Repositories;

use App\Domains\Exercises\Models\Exercise;
use Illuminate\Database\Eloquent\Collection;

interface IExerciseRepository
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): Exercise;

    public function findById(int $id): ?Exercise;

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
     */
    public function allForAdminCardListOrderedByName(): Collection;
}
