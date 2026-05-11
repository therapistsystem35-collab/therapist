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

    public function allOrderedByName(): Collection;
}
