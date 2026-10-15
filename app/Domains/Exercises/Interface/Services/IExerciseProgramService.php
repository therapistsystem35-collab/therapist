<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Interface\Services;

use App\Domains\Exercises\Exceptions\ExerciseProgramTooLargeException;

interface IExerciseProgramService
{
    public const int MAX_EXERCISES = 60;

    /**
     * One display row per exercise assigned to the session, ready for the PDF view.
     * Every row printed gets its public share token here if it has none yet.
     *
     * @return list<array<string, mixed>>
     *
     * @throws ExerciseProgramTooLargeException
     */
    public function cardsForSession(int $sessionId): array;
}
