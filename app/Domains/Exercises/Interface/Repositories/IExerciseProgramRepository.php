<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Interface\Repositories;

use App\Domains\Exercises\Models\ExerciseDocument;
use App\Domains\Sessions\Models\SessionExercise;
use Illuminate\Database\Eloquent\Collection;

interface IExerciseProgramRepository
{
    /**
     * @return Collection<int, SessionExercise>
     */
    public function assignmentsForSession(int $sessionId): Collection;

    /**
     * Raw bytes of an exercise document, or null when the file is missing or too large to decode.
     */
    public function documentBytes(ExerciseDocument $document, int $maxBytes): ?string;
}
