<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Interface\Services;

interface IExerciseFrameExtractor
{
    /**
     * JPEG bytes for an exercise picture: first, middle and last frame of an
     * animation, or the single frame of a still image. Null when the bytes
     * cannot be decoded. The source bytes are never modified.
     *
     * @return list<string>|null
     */
    public function extract(string $bytes): ?array;
}
