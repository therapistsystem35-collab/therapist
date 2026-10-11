<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Interface\Services;

use App\Domains\Exercises\DTO\ExerciseProgramMedia;
use App\Domains\Exercises\Models\Exercise;

interface IExerciseProgramMediaService
{
    /**
     * Picture block for one exercise card, or null when there is no usable
     * media. Never throws: any failure is logged and the card goes without media.
     */
    public function mediaFor(Exercise $exercise): ?ExerciseProgramMedia;
}
