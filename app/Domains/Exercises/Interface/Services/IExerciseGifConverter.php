<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Interface\Services;

interface IExerciseGifConverter
{
    /**
     * GIF bytes with the same frames, timing and endless loop as the source, or null
     * when the bytes cannot be decoded. The source bytes are never modified.
     */
    public function toGif(string $bytes): ?string;
}
