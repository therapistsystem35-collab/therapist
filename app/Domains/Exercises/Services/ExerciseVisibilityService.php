<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Services;

use App\Domains\Exercises\DTO\ExerciseLibraryQueryData;
use App\Domains\Exercises\DTO\ExerciseVisibilityChangeData;
use App\Domains\Exercises\DTO\SetDefaultLibraryModeData;
use App\Domains\Exercises\DTO\SetExerciseVisibilityData;
use App\Domains\Exercises\DTO\SetExerciseVisibilityForFilterData;
use App\Domains\Exercises\DTO\SetExerciseVisibilityForManyData;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Repositories\ExerciseRepository;
use App\Domains\Exercises\Repositories\ExerciseVisibilityRepository;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Per-therapist exercise visibility. Physios never write is_active on default
 * exercises; defaults are hidden or shown per therapist through the library
 * mode and exception-only overrides.
 *
 * Write rules:
 * - Custom exercises: the owner's own is_active.
 * - Default exercises, single write: store an override only when the target
 *   differs from the therapist's library mode; otherwise remove that one override.
 * - Default exercises, bulk write: upsert overrides when the target differs from
 *   the mode; when it matches, remove only overrides that contradict the target.
 *   Overrides that already agree are never swept.
 * - Whole default library in one bulk write: flip the library mode instead of
 *   writing a row per exercise, removing only the contradicting overrides.
 * - Library mode switch: one column update; overrides are never touched.
 */
final class ExerciseVisibilityService
{
    public const int MAX_SELECTED_IDS = 1000;

    public function __construct(
        private readonly ExerciseRepository $exerciseRepository,
        private readonly ExerciseVisibilityRepository $visibilityRepository,
    ) {}

    /**
     * Whether the therapist may newly assign this exercise to a session.
     */
    public function isAssignable(int $therapistUserId, int $exerciseId): bool
    {
        if ($therapistUserId < 1 || $exerciseId < 1) {
            return false;
        }

        return $this->exerciseRepository->isAssignableByPhysio($therapistUserId, $exerciseId);
    }

    public function isDefaultLibraryEnabled(int $therapistUserId): bool
    {
        return $this->visibilityRepository->isDefaultLibraryEnabled($therapistUserId);
    }

    public function setVisibility(SetExerciseVisibilityData $data): ExerciseVisibilityChangeData
    {
        return DB::transaction(function () use ($data): ExerciseVisibilityChangeData {
            $scope = $this->exerciseRepository->physioQueryForIds($data->therapistUserId, [$data->exerciseId]);

            /** @var Exercise|null $exercise */
            $exercise = (clone $scope)->first(['id', 'is_default', 'user_id', 'is_active']);
            if ($exercise === null) {
                throw new AuthorizationException('This exercise is not available in your library.');
            }

            $change = $this->countChanges($scope, $data->therapistUserId, $data->isActive);

            if (! (bool) $exercise->is_default) {
                $this->exerciseRepository->setActiveForOwnCustomIn($scope, $data->therapistUserId, $data->isActive);

                return $change;
            }

            $mode = $this->visibilityRepository->isDefaultLibraryEnabled($data->therapistUserId);
            if ($data->isActive === $mode) {
                $this->visibilityRepository->deleteOverride($data->therapistUserId, $data->exerciseId);
            } else {
                $this->visibilityRepository->upsertOverride($data->therapistUserId, $data->exerciseId, $data->isActive);
            }

            return $change;
        });
    }

    public function setVisibilityForMany(SetExerciseVisibilityForManyData $data): ExerciseVisibilityChangeData
    {
        $ids = array_values(array_unique(array_filter(
            array_map('intval', $data->exerciseIds),
            static fn (int $id): bool => $id > 0,
        )));

        if ($ids === []) {
            return new ExerciseVisibilityChangeData(0, 0);
        }

        if (count($ids) > self::MAX_SELECTED_IDS) {
            throw new InvalidArgumentException(
                'Select at most '.self::MAX_SELECTED_IDS.' exercises, or use the action for all matching filters.',
            );
        }

        return DB::transaction(function () use ($data, $ids): ExerciseVisibilityChangeData {
            $scope = $this->exerciseRepository->physioQueryForIds($data->therapistUserId, $ids);
            $change = $this->countChanges($scope, $data->therapistUserId, $data->isActive);

            $this->writeDefaultsIn($scope, $data->therapistUserId, $data->isActive);
            $this->exerciseRepository->setActiveForOwnCustomIn($scope, $data->therapistUserId, $data->isActive);

            return $change;
        });
    }

    /**
     * Counts what setVisibilityForFilter() would change, without writing.
     */
    public function previewForFilter(int $therapistUserId, ExerciseLibraryQueryData $query, bool $isActive): ExerciseVisibilityChangeData
    {
        $scope = $this->exerciseRepository->physioFilteredQuery($therapistUserId, $query);
        $change = $this->countChanges($scope, $therapistUserId, $isActive);

        if (! $this->coversWholeDefaultLibrary($query, $isActive)) {
            return $change;
        }

        return new ExerciseVisibilityChangeData(
            $change->defaultCount,
            $change->customCount,
            $this->visibilityRepository->isDefaultLibraryEnabled($therapistUserId) !== $isActive,
        );
    }

    public function setVisibilityForFilter(SetExerciseVisibilityForFilterData $data): ExerciseVisibilityChangeData
    {
        return DB::transaction(function () use ($data): ExerciseVisibilityChangeData {
            $therapistUserId = $data->therapistUserId;
            $scope = $this->exerciseRepository->physioFilteredQuery($therapistUserId, $data->query);
            $change = $this->countChanges($scope, $therapistUserId, $data->isActive);

            // Custom rows first: the scope's Status predicate reads their is_active,
            // and defaults below are filtered by is_default, so order is independent.
            $this->exerciseRepository->setActiveForOwnCustomIn($scope, $therapistUserId, $data->isActive);

            if (! $this->coversWholeDefaultLibrary($data->query, $data->isActive)) {
                $this->writeDefaultsIn($scope, $therapistUserId, $data->isActive);

                return $change;
            }

            // Remove contradicting overrides while the scope still evaluates against
            // the old mode, then flip the mode once instead of writing a row per exercise.
            $this->visibilityRepository->deleteContradictingOverridesIn($scope, $therapistUserId, $data->isActive);
            $modeChanged = $this->visibilityRepository->setDefaultLibraryEnabled($therapistUserId, $data->isActive);

            return new ExerciseVisibilityChangeData($change->defaultCount, $change->customCount, $modeChanged);
        });
    }

    public function setDefaultLibraryMode(SetDefaultLibraryModeData $data): bool
    {
        return $this->visibilityRepository->setDefaultLibraryEnabled($data->therapistUserId, $data->enabled);
    }

    /**
     * @param  Builder<Exercise>  $scope
     */
    private function writeDefaultsIn(Builder $scope, int $therapistUserId, bool $isActive): void
    {
        if ($isActive === $this->visibilityRepository->isDefaultLibraryEnabled($therapistUserId)) {
            $this->visibilityRepository->deleteContradictingOverridesIn($scope, $therapistUserId, $isActive);

            return;
        }

        $this->visibilityRepository->upsertOverridesForDefaultsIn($scope, $therapistUserId, $isActive);
    }

    /**
     * @param  Builder<Exercise>  $scope
     */
    private function countChanges(Builder $scope, int $therapistUserId, bool $isActive): ExerciseVisibilityChangeData
    {
        return new ExerciseVisibilityChangeData(
            $this->visibilityRepository->countDefaultsChangingIn($scope, $therapistUserId, $isActive),
            $this->visibilityRepository->countOwnCustomsChangingIn($scope, $therapistUserId, $isActive),
        );
    }

    /**
     * True when the filtered defaults, together with defaults already in the target
     * state, are the entire default library, so a mode flip is equivalent to
     * writing every matching row.
     */
    private function coversWholeDefaultLibrary(ExerciseLibraryQueryData $query, bool $isActive): bool
    {
        if (strlen(trim($query->search)) >= 2
            || trim($query->bodyArea) !== ''
            || trim($query->targetMuscle) !== ''
            || trim($query->difficulty) !== '') {
            return false;
        }

        if (! in_array($query->librarySource, ['all', 'default'], true)) {
            return false;
        }

        return in_array($query->activeStatus, ['all', $isActive ? 'inactive' : 'active'], true);
    }
}
