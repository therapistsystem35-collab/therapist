<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Repositories;

use App\Domains\Exercises\DTO\ExerciseLibraryQueryData;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Support\AdminExerciseLibraryStatsCache;
use App\Domains\Exercises\Support\ExerciseDocumentCategoryResolver;
use App\Domains\Exercises\Support\ExercisePickerFilterOptions;
use App\Domains\Exercises\Support\ExerciseVisibilityResolver;
use App\Domains\Sessions\Models\SessionExercise;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class ExerciseRepository
{
    /**
     * @var list<string>
     */
    private const PHYSIO_LIBRARY_COLUMNS = [
        'id',
        'user_id',
        'name',
        'desc',
        'instructions',
        'video_url',
        'target_munscle',
        'body_area',
        'difficulety_klevel',
        'equipment_needed',
        'is_active',
        'is_default',
    ];

    /**
     * @var list<string>
     */
    private const ADMIN_CARD_COLUMNS = [
        'id',
        'user_id',
        'name',
        'desc',
        'instructions',
        'video_url',
        'target_munscle',
        'body_area',
        'difficulety_klevel',
        'equipment_needed',
        'is_active',
        'is_default',
    ];

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): Exercise
    {
        return Exercise::query()->create($attributes);
    }

    public function existsBySourceExerciseId(int $sourceExerciseId): bool
    {
        return Exercise::query()
            ->where('source_exercise_id', $sourceExerciseId)
            ->exists();
    }

    public function hasImageDocument(int $exerciseId): bool
    {
        $imageExtensions = ExerciseDocumentCategoryResolver::IMAGE_EXTENSIONS;

        return Exercise::query()
            ->whereKey($exerciseId)
            ->whereHas('documents', static function ($query) use ($imageExtensions): void {
                $query->where(function ($inner) use ($imageExtensions): void {
                    foreach ($imageExtensions as $extension) {
                        $inner->orWhereRaw('LOWER(file_type) = ?', [$extension]);
                    }
                });
            })
            ->exists();
    }

    /**
     * Imported library rows that still need a cover image attached.
     *
     * @return list<array{id: int, source_exercise_id: int}>
     */
    public function rowsNeedingImportImageBackfill(?int $fromSourceId = null, ?int $toSourceId = null): array
    {
        $imageExtensions = ExerciseDocumentCategoryResolver::IMAGE_EXTENSIONS;

        $builder = Exercise::query()
            ->select(['id', 'source_exercise_id'])
            ->whereNotNull('source_exercise_id')
            ->whereDoesntHave('documents', static function ($query) use ($imageExtensions): void {
                $query->where(function ($inner) use ($imageExtensions): void {
                    foreach ($imageExtensions as $extension) {
                        $inner->orWhereRaw('LOWER(file_type) = ?', [$extension]);
                    }
                });
            })
            ->orderBy('source_exercise_id');

        if ($fromSourceId !== null) {
            $builder->where('source_exercise_id', '>=', $fromSourceId);
        }

        if ($toSourceId !== null) {
            $builder->where('source_exercise_id', '<=', $toSourceId);
        }

        return $builder
            ->get()
            ->map(static fn (Exercise $exercise): array => [
                'id' => (int) $exercise->getKey(),
                'source_exercise_id' => (int) $exercise->source_exercise_id,
            ])
            ->all();
    }

    public function findById(int $id): ?Exercise
    {
        return Exercise::query()->find($id);
    }

    public function findByIdOrFail(int $id): Exercise
    {
        return Exercise::query()->findOrFail($id);
    }

    public function findByIdForUpdate(int $id): ?Exercise
    {
        return Exercise::query()->lockForUpdate()->find($id);
    }

    public function findForAdminDetails(int $id): ?Exercise
    {
        return Exercise::query()
            ->withCount(['images', 'documents', 'sessionExercises'])
            ->with([
                'createrUser:id,first_name,middle_name,last_name,email',
                'documents' => static fn ($query) => $query->orderByDesc('created_at')->orderByDesc('id'),
            ])
            ->find($id);
    }

    public function findForPhysioDetails(int $id): ?Exercise
    {
        return Exercise::query()
            ->with([
                'documents' => static fn ($query) => $query->orderByDesc('created_at')->orderByDesc('id'),
            ])
            ->withCount('sessionExercises')
            ->find($id);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(Exercise $exercise, array $attributes): Exercise
    {
        $exercise->update($attributes);

        return $exercise->refresh();
    }

    public function delete(Exercise $exercise): void
    {
        $exercise->delete();
    }

    public function isReferencedBySessionExercise(int $exerciseId): bool
    {
        return SessionExercise::query()
            ->where('exercise_id', $exerciseId)
            ->exists();
    }

    /**
     * Physio-visible exercises (defaults + own), pinned own first then name.
     *
     * @return Collection<int, Exercise>
     */
    /**
     * Ids eligible for admin library wipe (not linked to session exercises).
     *
     * @param  'active'|'inactive'|null  $activeStatus
     * @return list<int>
     */
    public function idsForAdminWipe(
        bool $wipeAll = false,
        ?string $activeStatus = null,
        ?string $bodyArea = null,
        ?string $targetMuscle = null,
    ): array {
        $builder = Exercise::query()
            ->select(['id'])
            ->whereDoesntHave('sessionExercises');

        if (! $wipeAll) {
            if ($activeStatus === 'active') {
                $builder->where('is_active', true);
            } elseif ($activeStatus === 'inactive') {
                $builder->where('is_active', false);
            }

            $bodyArea = trim((string) $bodyArea);
            if ($bodyArea !== '') {
                $builder->where('body_area', $bodyArea);
            }

            $targetMuscle = trim((string) $targetMuscle);
            if ($targetMuscle !== '') {
                $builder->where('target_munscle', $targetMuscle);
            }
        }

        /** @var list<int> $ids */
        $ids = $builder
            ->orderBy('id')
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->values()
            ->all();

        return $ids;
    }

    /**
     * Bounded name search for admin wipe-by-name picker.
     *
     * @return list<array{id: int, name: string}>
     */
    public function searchForAdminWipePicker(string $search = '', int $limit = 40): array
    {
        $limit = max(1, min(100, $limit));
        $search = trim($search);

        $builder = Exercise::query()
            ->select(['id', 'name'])
            ->whereDoesntHave('sessionExercises')
            ->orderBy('name')
            ->orderBy('id')
            ->limit($limit);

        if (strlen($search) >= 2) {
            $builder->where('name', 'ilike', '%'.$search.'%');
        }

        return $builder
            ->get()
            ->map(static fn (Exercise $exercise): array => [
                'id' => (int) $exercise->id,
                'name' => (string) $exercise->name,
            ])
            ->values()
            ->all();
    }

    public function listForPhysioTherapistPinAware(int $therapistUserId): Collection
    {
        $builder = $this->physioLibraryBaseQuery($therapistUserId)
            ->select(self::PHYSIO_LIBRARY_COLUMNS);

        ExerciseVisibilityResolver::selectEffectiveActive($builder, $therapistUserId);
        ExerciseVisibilityResolver::whereEffectiveActive($builder, $therapistUserId);
        $this->applyTherapistPinExists($builder, $therapistUserId);

        return $builder
            ->orderByDesc('is_pinned')
            ->orderBy('name')
            ->orderBy('id')
            ->get();
    }

    /**
     * Bounded picker for session add/edit: pinned first, name order, LIMIT.
     * Search under 2 characters is ignored (pins + first N by name).
     * Only exercises effectively active for this therapist are offered.
     *
     * Body area / target muscle filters and the excluded ids (exercises already
     * on the session) narrow the scoped query before the LIMIT, so the cap is
     * spent on rows the therapist can actually pick.
     *
     * @param  list<int>  $excludeIds
     * @return Collection<int, Exercise>
     */
    public function paginateOrSearchForPhysioSessionPicker(
        int $therapistUserId,
        string $search = '',
        int $limit = 40,
        string $bodyArea = '',
        string $targetMuscle = '',
        array $excludeIds = [],
    ): Collection {
        $limit = max(1, min(100, $limit));
        $search = trim($search);

        $builder = $this->physioLibraryBaseQuery($therapistUserId)
            ->select(['id', 'name', 'body_area', 'target_munscle']);

        ExerciseVisibilityResolver::whereEffectiveActive($builder, $therapistUserId);
        $this->applyTherapistPinExists($builder, $therapistUserId);

        if ($excludeIds !== []) {
            $builder->whereNotIn('exercise.id', $excludeIds);
        }

        $this->applyPickerTaxonomyFilter($builder, 'body_area', $bodyArea);
        $this->applyPickerTaxonomyFilter($builder, 'target_munscle', $targetMuscle);

        if (strlen($search) >= 2) {
            $builder->where('name', 'ilike', '%'.$search.'%');
        }

        return $builder
            ->orderByDesc('is_pinned')
            ->orderBy('name')
            ->orderBy('id')
            ->limit($limit)
            ->get();
    }

    public function paginateForPhysioTherapist(int $therapistUserId, ExerciseLibraryQueryData $query): LengthAwarePaginator
    {
        $builder = $this->physioLibraryBaseQuery($therapistUserId)
            ->select(self::PHYSIO_LIBRARY_COLUMNS);

        ExerciseVisibilityResolver::selectEffectiveActive($builder, $therapistUserId);
        $this->applyPhysioFilters($builder, $therapistUserId, $query);
        $this->applySharedSearchAndTaxonomyFilters($builder, $query);
        $this->applyTherapistPinExists($builder, $therapistUserId);

        return $builder
            ->with(['coverImageDocument'])
            ->withCount('sessionExercises')
            ->tap(fn (Builder $builder) => $this->applyLibrarySort($builder, $query, pinnedFirst: true))
            ->paginate(
                perPage: max(1, min(100, $query->perPage)),
                page: max(1, $query->page),
            );
    }

    /**
     * @return array{total: int, active: int, defaultLibrary: int, defaultActive: int, myCustom: int, myActive: int, myInactive: int}
     */
    public function physioLibraryStats(int $therapistUserId): array
    {
        $effective = ExerciseVisibilityResolver::effectiveActiveSql();

        /** @var object{total: int|string, active: int|string, default_library: int|string, default_active: int|string, my_custom: int|string, my_active: int|string, my_inactive: int|string}|null $row */
        $row = $this->physioLibraryBaseQuery($therapistUserId)
            ->toBase()
            ->selectRaw(
                "COUNT(*) AS total,
                COUNT(*) FILTER (WHERE {$effective}) AS active,
                COUNT(*) FILTER (WHERE is_default = true) AS default_library,
                COUNT(*) FILTER (WHERE is_default = true AND {$effective}) AS default_active,
                COUNT(*) FILTER (WHERE is_default = false AND user_id = ?) AS my_custom,
                COUNT(*) FILTER (WHERE is_default = false AND user_id = ? AND is_active = true) AS my_active,
                COUNT(*) FILTER (WHERE is_default = false AND user_id = ? AND is_active = false) AS my_inactive",
                [
                    ...ExerciseVisibilityResolver::bindings($therapistUserId),
                    ...ExerciseVisibilityResolver::bindings($therapistUserId),
                    $therapistUserId,
                    $therapistUserId,
                    $therapistUserId,
                ],
            )
            ->first();

        if ($row === null) {
            return [
                'total' => 0,
                'active' => 0,
                'defaultLibrary' => 0,
                'defaultActive' => 0,
                'myCustom' => 0,
                'myActive' => 0,
                'myInactive' => 0,
            ];
        }

        return [
            'total' => (int) $row->total,
            'active' => (int) $row->active,
            'defaultLibrary' => (int) $row->default_library,
            'defaultActive' => (int) $row->default_active,
            'myCustom' => (int) $row->my_custom,
            'myActive' => (int) $row->my_active,
            'myInactive' => (int) $row->my_inactive,
        ];
    }

    /**
     * Distinct (body_area, target_munscle) pairs among the exercises the session
     * picker can offer this therapist. Unlike physioTargetMuscleMap() it keeps
     * NULL / blank sides, which the picker exposes as "Not specified".
     *
     * @return list<array{body_area: ?string, target_munscle: ?string}>
     */
    public function physioSessionPickerTaxonomyPairs(int $therapistUserId): array
    {
        $builder = $this->physioLibraryBaseQuery($therapistUserId);
        ExerciseVisibilityResolver::whereEffectiveActive($builder, $therapistUserId);

        return $builder
            ->toBase()
            ->selectRaw('body_area, target_munscle')
            ->distinct()
            ->get()
            ->map(static fn (object $row): array => [
                'body_area' => $row->body_area,
                'target_munscle' => $row->target_munscle,
            ])
            ->values()
            ->all();
    }

    /**
     * Body area to target muscle options, following the same Status filter as the
     * card list so options only name muscles the therapist can reach.
     *
     * @param  'all'|'active'|'inactive'|string  $activeStatus
     * @return array<string, list<string>>
     */
    public function physioTargetMuscleMap(int $therapistUserId, string $activeStatus = 'all'): array
    {
        $builder = $this->physioLibraryBaseQuery($therapistUserId);
        $this->applyPhysioActiveStatus($builder, $therapistUserId, $activeStatus);

        $rows = $builder
            ->toBase()
            ->selectRaw('body_area, target_munscle')
            ->whereNotNull('body_area')
            ->whereNotNull('target_munscle')
            ->whereRaw("TRIM(body_area) <> ''")
            ->whereRaw("TRIM(target_munscle) <> ''")
            ->distinct()
            ->orderBy('body_area')
            ->orderBy('target_munscle')
            ->get();

        $map = [];
        foreach ($rows as $row) {
            $bodyArea = trim((string) $row->body_area);
            $targetMuscle = trim((string) $row->target_munscle);

            if ($bodyArea === '' || $targetMuscle === '') {
                continue;
            }

            $map[$bodyArea] ??= [];
            if (! in_array($targetMuscle, $map[$bodyArea], true)) {
                $map[$bodyArea][] = $targetMuscle;
            }
        }

        return $map;
    }

    /**
     * Physio library rows matching the given filters (no select, pin or sort),
     * for bulk visibility writes and their confirmation counts.
     *
     * @return Builder<Exercise>
     */
    public function physioFilteredQuery(int $therapistUserId, ExerciseLibraryQueryData $query): Builder
    {
        $builder = $this->physioLibraryBaseQuery($therapistUserId);

        $this->applyPhysioFilters($builder, $therapistUserId, $query);
        $this->applySharedSearchAndTaxonomyFilters($builder, $query);

        return $builder;
    }

    /**
     * Physio library rows limited to the given ids (visibility gate included).
     *
     * @param  list<int>  $exerciseIds
     * @return Builder<Exercise>
     */
    public function physioQueryForIds(int $therapistUserId, array $exerciseIds): Builder
    {
        return $this->physioLibraryBaseQuery($therapistUserId)
            ->whereIn('id', $exerciseIds);
    }

    /**
     * True when the therapist may newly assign this exercise to a session:
     * reachable (admin-active default or own custom) and effectively active.
     */
    public function isAssignableByPhysio(int $therapistUserId, int $exerciseId): bool
    {
        $builder = $this->physioLibraryBaseQuery($therapistUserId)->whereKey($exerciseId);

        return ExerciseVisibilityResolver::whereEffectiveActive($builder, $therapistUserId)->exists();
    }

    /**
     * Writes is_active on the therapist's own custom exercises inside the given query.
     * Default rows are never touched here.
     *
     * @param  Builder<Exercise>  $scope
     */
    public function setActiveForOwnCustomIn(Builder $scope, int $therapistUserId, bool $isActive): int
    {
        $ids = (clone $scope)
            ->toBase()
            ->select('exercise.id')
            ->where('exercise.is_default', false)
            ->where('exercise.user_id', $therapistUserId)
            ->where('exercise.is_active', '<>', $isActive);

        return Exercise::query()
            ->whereIn('id', $ids)
            ->update(['is_active' => $isActive, 'updated_at' => now()]);
    }

    public function adminLibraryStats(): array
    {
        return AdminExerciseLibraryStatsCache::remember(function (): array {
            $imageExtensions = ExerciseDocumentCategoryResolver::IMAGE_EXTENSIONS;
            $extensionPlaceholders = implode(', ', array_fill(0, count($imageExtensions), '?'));

            /** @var object{total: int|string, active: int|string, inactive: int|string, default_library: int|string, with_images: int|string}|null $row */
            $row = Exercise::query()
                ->toBase()
                ->selectRaw(
                    "COUNT(*) AS total,
                    COUNT(*) FILTER (WHERE is_active = true) AS active,
                    COUNT(*) FILTER (WHERE is_active = false) AS inactive,
                    COUNT(*) FILTER (WHERE is_default = true) AS default_library,
                    COUNT(*) FILTER (WHERE EXISTS (
                        SELECT 1 FROM exercise_documents ed
                        WHERE ed.exercise_id = exercise.id
                        AND LOWER(ed.file_type) IN ({$extensionPlaceholders})
                    )) AS with_images",
                    $imageExtensions,
                )
                ->first();

            if ($row === null) {
                return [
                    'total' => 0,
                    'active' => 0,
                    'inactive' => 0,
                    'default_library' => 0,
                    'with_images' => 0,
                    'without_images' => 0,
                ];
            }

            $total = (int) $row->total;
            $withImages = (int) $row->with_images;

            return [
                'total' => $total,
                'active' => (int) $row->active,
                'inactive' => (int) $row->inactive,
                'default_library' => (int) $row->default_library,
                'with_images' => $withImages,
                'without_images' => max(0, $total - $withImages),
            ];
        });
    }

    public function paginateForAdminCardList(ExerciseLibraryQueryData $query): LengthAwarePaginator
    {
        $builder = Exercise::query()
            ->select(self::ADMIN_CARD_COLUMNS)
            ->withCount($this->adminCardCountRelations())
            ->with([
                'coverImageDocument',
                'createrUser:id,first_name,middle_name,last_name,email',
            ]);

        $this->applySharedSearchAndTaxonomyFilters($builder, $query);

        if ($query->activeStatus === 'active') {
            $builder->where('is_active', true);
        } elseif ($query->activeStatus === 'inactive') {
            $builder->where('is_active', false);
        }

        if ($query->defaultFilter === 'default') {
            $builder->where('is_default', true);
        } elseif ($query->defaultFilter === 'custom') {
            $builder->where('is_default', false);
        }

        return $builder
            ->tap(fn (Builder $builder) => $this->applyLibrarySort($builder, $query, pinnedFirst: false))
            ->paginate(
                perPage: max(1, min(100, $query->perPage)),
                page: max(1, $query->page),
            );
    }

    /**
     * @return array<int|string, string|\Closure>
     */
    private function adminCardCountRelations(): array
    {
        $imageExtensions = ExerciseDocumentCategoryResolver::IMAGE_EXTENSIONS;

        return [
            'documents',
            'documents as images_count' => static function ($query) use ($imageExtensions): void {
                $query->where(function ($inner) use ($imageExtensions): void {
                    foreach ($imageExtensions as $extension) {
                        $inner->orWhereRaw('LOWER(file_type) = ?', [$extension]);
                    }
                });
            },
        ];
    }

    /**
     * @return Builder<Exercise>
     */
    private function physioLibraryBaseQuery(int $therapistUserId): Builder
    {
        return Exercise::query()
            ->where(function ($query) use ($therapistUserId): void {
                $query->where(function ($defaultQuery): void {
                    $defaultQuery
                        ->where('is_default', true)
                        ->where('is_active', true);
                })->orWhere(function ($ownQuery) use ($therapistUserId): void {
                    $ownQuery
                        ->where('is_default', false)
                        ->where('user_id', $therapistUserId);
                });
            });
    }

    /**
     * @param  Builder<Exercise>  $builder
     * @return Builder<Exercise>
     */
    private function applyTherapistPinExists(Builder $builder, int $therapistUserId): Builder
    {
        return $builder->withExists([
            'pins as is_pinned' => static function ($query) use ($therapistUserId): void {
                $query->where('therapist_user_id', $therapistUserId);
            },
        ]);
    }

    /**
     * @param  Builder<Exercise>  $builder
     */
    private function applyPhysioFilters(Builder $builder, int $therapistUserId, ExerciseLibraryQueryData $query): void
    {
        if ($query->librarySource === 'default') {
            $builder->where('is_default', true)->where('is_active', true);
        } elseif ($query->librarySource === 'mine') {
            $builder->where('is_default', false)->where('user_id', $therapistUserId);
        }

        $this->applyPhysioActiveStatus($builder, $therapistUserId, $query->activeStatus);
    }

    /**
     * Status filter on the per-therapist effective state (custom is_active,
     * default override, or default library mode).
     *
     * @param  Builder<Exercise>  $builder
     */
    private function applyPhysioActiveStatus(Builder $builder, int $therapistUserId, string $activeStatus): void
    {
        if ($activeStatus === 'active') {
            ExerciseVisibilityResolver::whereEffectiveActive($builder, $therapistUserId, true);
        } elseif ($activeStatus === 'inactive') {
            ExerciseVisibilityResolver::whereEffectiveActive($builder, $therapistUserId, false);
        }
    }

    /**
     * Case- and whitespace-insensitive match, so "Shoulder" and "shoulder" are one
     * option. The UNSPECIFIED key matches NULL or blank values.
     *
     * @param  Builder<Exercise>  $builder
     * @param  'body_area'|'target_munscle'  $column
     */
    private function applyPickerTaxonomyFilter(Builder $builder, string $column, string $value): void
    {
        if ($value === '') {
            return;
        }

        if ($value === ExercisePickerFilterOptions::UNSPECIFIED) {
            $builder->where(static function (Builder $query) use ($column): void {
                $query->whereNull($column)->orWhereRaw("TRIM({$column}) = ''");
            });

            return;
        }

        $builder->whereRaw("LOWER(TRIM({$column})) = ?", [ExercisePickerFilterOptions::key($value)]);
    }

    /**
     * @param  Builder<Exercise>  $builder
     */
    private function applySharedSearchAndTaxonomyFilters(Builder $builder, ExerciseLibraryQueryData $query): void
    {
        $search = trim($query->search);
        if (strlen($search) >= 2) {
            $like = '%'.$search.'%';
            $builder->where(function (Builder $searchQuery) use ($like): void {
                $searchQuery
                    ->where('name', 'ilike', $like)
                    ->orWhere('equipment_needed', 'ilike', $like);
            });
        }

        $bodyArea = trim($query->bodyArea);
        if ($bodyArea !== '') {
            $builder->where('body_area', $bodyArea);
        }

        $targetMuscle = trim($query->targetMuscle);
        if ($targetMuscle !== '') {
            $builder->where('target_munscle', $targetMuscle);
        }

        $difficulty = trim($query->difficulty);
        if ($difficulty !== '') {
            $builder->where('difficulety_klevel', $difficulty);
        }
    }

    /**
     * @param  Builder<Exercise>  $builder
     */
    private function applyLibrarySort(Builder $builder, ExerciseLibraryQueryData $query, bool $pinnedFirst): void
    {
        if ($pinnedFirst) {
            $builder->orderByDesc('is_pinned');
        }

        match ($query->sort) {
            'difficulty' => $builder
                ->orderByRaw("NULLIF(difficulety_klevel, '') ASC NULLS LAST")
                ->orderBy('name')
                ->orderBy('id'),
            'recent' => $builder
                ->orderByDesc('created_at')
                ->orderByDesc('id'),
            default => $builder
                ->orderBy('name')
                ->orderBy('id'),
        };
    }
}
