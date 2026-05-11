<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Repositories;

use App\Domains\Exercises\Interface\Repositories\IExerciseRepository;
use App\Domains\Exercises\Models\Exercise;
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

    public function allOrderedByName(): Collection
    {
        return Exercise::query()
            ->select(self::LIBRARY_COLUMNS)
            ->orderBy('name')
            ->get();
    }
}
