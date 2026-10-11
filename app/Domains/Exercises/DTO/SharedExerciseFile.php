<?php

declare(strict_types=1);

namespace App\Domains\Exercises\DTO;

/**
 * A file served on the public play page: an open read stream plus what the
 * response needs to describe it.
 */
final readonly class SharedExerciseFile
{
    /**
     * @param  resource  $stream
     */
    public function __construct(
        public mixed $stream,
        public string $mimeType,
        public string $extension,
        public ?int $size,
    ) {}
}
