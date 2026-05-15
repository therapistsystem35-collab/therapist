<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Repositories;

use App\Domains\Exercises\Interface\Repositories\IExerciseRepository;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Sessions\Models\SessionExercise;
use Illuminate\Database\Eloquent\Collection;

class ExerciseRepository implements IExerciseRepository
{
    /**
     * Columns needed for the physio library list (avoids loading unused attributes).
     *
     * @var list<string>
     */
    private const LIBRARY_COLUMNS = [
        'id',
        'name',
        'desc',
        'instructions',
        'target_munscle',
        'body_area',
        'difficulety_klevel',
        'equipment_needed',
    ];

    /**
     * @var list<string>
     */
    private const PHYSIO_LIBRARY_COLUMNS = [
        'id',
        'user_id',
        'name',
        'desc',
        'instructions',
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

    public function findById(int $id): ?Exercise
    {
        return Exercise::query()->find($id);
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

    public function allOrderedByName(): Collection
    {
        return Exercise::query()
            ->select(self::LIBRARY_COLUMNS)
            ->orderBy('name')
            ->get();
    }

    public function listForPhysioTherapistOrderedByName(int $therapistUserId): Collection
    {
        return Exercise::query()
            ->select(self::PHYSIO_LIBRARY_COLUMNS)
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
            })
            ->orderBy('name')
            ->get();
    }

    public function adminLibraryStats(): array
    {
        return [
            'total' => (int) Exercise::query()->count(),
            'active' => (int) Exercise::query()->where('is_active', true)->count(),
            'inactive' => (int) Exercise::query()->where('is_active', false)->count(),
            'default_library' => (int) Exercise::query()->where('is_default', true)->count(),
            'with_images' => (int) Exercise::query()->has('images')->count(),
        ];
    }

    public function allForAdminCardListOrderedByName(): Collection
    {
        return Exercise::query()
            ->select(self::ADMIN_CARD_COLUMNS)
            ->withCount('images')
            ->with([
                'createrUser:id,first_name,middle_name,last_name,email',
            ])
            ->orderBy('name')
            ->get();
    }
}
