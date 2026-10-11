<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Interface\Services;

use App\Domains\Exercises\DTO\SharedExerciseFile;
use App\Domains\Exercises\Models\ExerciseDocument;

interface IExerciseShareMediaService
{
    /** The stored original, to show inline. Null when it cannot be read. */
    public function original(ExerciseDocument $document): ?SharedExerciseFile;

    /**
     * The file a patient saves: an animated GIF for webp (converted once, then served
     * from the local cache), the original for jpg and png. Null when it cannot be produced.
     */
    public function download(ExerciseDocument $document): ?SharedExerciseFile;
}
